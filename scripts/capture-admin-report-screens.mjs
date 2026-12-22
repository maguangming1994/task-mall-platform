// 为「设计稿 vs 实际页面」对比报告批量截取新版后台（apps/admin-next）真实页面。
// 隔离 SQLite + 本地 PHP API + vite 开发服务器 + Chrome headless CDP，输出到 reports/latest-design-comparison/admin/。
import { spawn, execFileSync } from 'node:child_process'
import { mkdir, mkdtemp, rm, writeFile, stat } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { randomBytes } from 'node:crypto'
import { once } from 'node:events'
import { pathToFileURL } from 'node:url'

const root = resolve(import.meta.dirname, '..')
const apiDir = join(root, 'apps', 'api')
const adminNextDir = join(root, 'apps', 'admin-next')
const adminWebDir = join(root, 'apps', 'admin-web')
const outputRoot = join(root, 'reports', 'latest-design-comparison', 'admin')
const chromePath = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
const debugPort = Number(process.env.ADMIN_REPORT_DEBUG_PORT || 9401)
// 18976/5176 常被其他本地会话占用，这里改用独立端口避免冲突。
const apiPort = Number(process.env.ADMIN_REPORT_API_PORT || 19076)
const nextPort = Number(process.env.ADMIN_REPORT_NEXT_PORT || 5276)
const baseUrl = `http://127.0.0.1:${nextPort}/admin-next/`
const viewport = { width: 1440, height: 900, scale: 1 }

// 设计图名 → admin-next 路由；login 表示登录前截取，account-menu 表示点开右上角账号区。
const screens = [
  ['a01-login', 'login'],
  ['a02-dashboard', '/workbench'],
  ['a03-task-audit', '/tasks/audit'],
  ['a04-sh-audit', '/mall/second-hand'],
  ['a05-product', '/mall/products'],
  ['a06-order', '/orders'],
  ['a07-aftersale', '/after-sales'],
  ['a08-withdraw', '/finance/withdrawals'],
  ['a09-user', '/users'],
  ['a10-community', '/community'],
  ['a11-support', '/support/tickets'],
  ['a12-operations', '/operations/release-control'],
  ['a13-config', '/config'],
  ['a14-permissions', '/security/roles'],
  ['a15-task-list', '/tasks/list'],
  ['a16-task-template', '/tasks/templates'],
  ['a17-category', '/mall/categories'],
  ['a18-inventory', '/mall/inventory'],
  ['a19-points', '/finance/points'],
  ['a20-coupon', '/mall/coupons'],
  ['a21-reconcile', '/finance/saobei-splits'],
  ['a22-report', '/operations/data-board'],
  ['a23-notify', '/operations/notify'],
  ['a24-data', '/operations/data-screen'],
  ['a25-campus', '/security/campuses'],
  ['a26-auditlog', '/security/logs'],
  ['a27-material-audit', '/material/audit'],
  ['a28-material-category', '/material/categories'],
  ['a29-material-request', '/material/requests'],
  ['a30-pt-review', '/push/reviews'],
  ['a31-pt-teams', '/push/teams'],
  ['a32-pt-members', '/push/members'],
  ['a33-pt-rules', '/push/rules'],
  ['a34-pt-teams-error', '/push/teams'],
  ['a35-pt-task-config', '/push/tasks'],
  ['a36-pt-batches', '/push/settlements'],
  ['a37-pt-batches-empty', '/push/settlements'],
  // ci-a1「A1 学校库 · 隔离开关」/ ci-a2「A2 用户详情 · 强制改校」
  // ci-a3「A3 任务编辑 · 平台投放」/ ci-a4「A4 回填报告（校区归属回填）」
  ['a38-ci-a1', '/security/campuses'],
  ['a39-ci-a2', '/users'],
  ['a40-ci-a3', '/tasks/list'],
  ['a41-ci-a4', '/security/campus-backfill'],
  ['a42-poster', '/config/poster-templates'],
  ['a43-robot-forward', '/robot'],
  ['a44-release-review', '/operations/release-control'],
  ['a45-account-menu', 'account-menu'],
  ['a46-publish-options', '/tasks/publish-options'],
  ['a47-talent-task-categories', '/talent/task-categories'],
]

const sleep = ms => new Promise(done => setTimeout(done, ms))

class CdpClient {
  constructor(url) {
    this.socket = new WebSocket(url)
    this.nextId = 1
    this.pending = new Map()
  }
  async connect() {
    await new Promise((done, fail) => {
      this.socket.addEventListener('open', done, { once: true })
      this.socket.addEventListener('error', fail, { once: true })
    })
    this.socket.addEventListener('message', event => {
      const message = JSON.parse(event.data)
      if (!message.id) return
      const pending = this.pending.get(message.id)
      if (!pending) return
      this.pending.delete(message.id)
      if (message.error) pending.reject(new Error(message.error.message))
      else pending.resolve(message.result)
    })
  }
  send(method, params = {}, sessionId) {
    const id = this.nextId++
    return new Promise((done, fail) => {
      this.pending.set(id, { resolve: done, reject: fail })
      this.socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }))
    })
  }
  close() { this.socket.close() }
}

async function waitForChrome() {
  for (let attempt = 0; attempt < 120; attempt += 1) {
    try {
      const response = await fetch(`http://127.0.0.1:${debugPort}/json/version`)
      if (response.ok) return response.json()
    } catch { /* Chrome 仍在启动。 */ }
    await sleep(200)
  }
  throw new Error('无法连接用于管理端截图截图的 Chrome。')
}

async function evaluate(client, sessionId, expression) {
  const result = await client.send('Runtime.evaluate', {
    expression, awaitPromise: true, returnByValue: true, userGesture: true,
  }, sessionId)
  if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || '页面脚本执行失败。')
  return result.result.value
}

async function navigate(client, sessionId, url, waitMs = 1500) {
  await client.send('Page.navigate', { url }, sessionId)
  for (let attempt = 0; attempt < 150; attempt += 1) {
    if (await evaluate(client, sessionId, 'document.readyState') === 'complete') break
    await sleep(100)
  }
  await sleep(waitMs)
}

async function createPage(client) {
  const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
  const { sessionId } = await client.send('Target.attachToTarget', { targetId, flatten: true })
  await client.send('Page.enable', {}, sessionId)
  await client.send('Runtime.enable', {}, sessionId)
  await client.send('Emulation.setDeviceMetricsOverride', {
    width: viewport.width, height: viewport.height, deviceScaleFactor: viewport.scale,
    mobile: false, screenWidth: viewport.width, screenHeight: viewport.height,
  }, sessionId)
  await navigate(client, sessionId, baseUrl)
  return { targetId, sessionId }
}

// 只截视口，不整页。
async function screenshot(client, sessionId, file) {
  await evaluate(client, sessionId, `(() => {
    document.querySelectorAll('.ant-message, .ant-notification').forEach(node => node.remove());
    window.scrollTo(0, 0); return true;
  })()`)
  await sleep(250)
  const { data } = await client.send('Page.captureScreenshot', {
    format: 'png', fromSurface: true, captureBeyondViewport: false,
  }, sessionId)
  await writeFile(file, Buffer.from(data, 'base64'))
}

async function establishSession(client, sessionId, account, password) {
  const result = await evaluate(client, sessionId, `(async () => {
    sessionStorage.clear();
    const response = await fetch('/api/v1/admin/auth/login', {
      method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ account: ${JSON.stringify(account)}, password: ${JSON.stringify(password)} })
    });
    const payload = await response.json();
    if (!response.ok) return { ok: false, payload };
    const tokens = payload.data;
    if (tokens.mfa_required) return { ok: false, mfa: true, payload };
    sessionStorage.setItem('task_mall_admin_access', tokens.access_token);
    sessionStorage.setItem('task_mall_admin_refresh', tokens.refresh_token);
    return { ok: true };
  })()`)
  if (!result?.ok) throw new Error(`${account} 登录失败：${JSON.stringify(result?.payload)}`)
}

async function waitForLoginForm(client, sessionId) {
  for (let attempt = 0; attempt < 120; attempt += 1) {
    if (await evaluate(client, sessionId, `!!document.querySelector('[name=account]')`)) return
    await sleep(250)
  }
  throw new Error('登录表单未渲染。')
}

async function waitForShell(client, sessionId) {
  for (let attempt = 0; attempt < 150; attempt += 1) {
    const ready = await evaluate(client, sessionId, `(() => {
      const header = document.querySelector('.nx-body header strong');
      return !!document.querySelector('.nx-shell') && !!header && header.textContent.trim().length > 0;
    })()`)
    if (ready) return
    await sleep(250)
  }
  throw new Error('新版后台框架未就绪。')
}

// 判断当前页是否落到未授权 / 加载异常 / 空白。
async function pageState(client, sessionId) {
  return evaluate(client, sessionId, `(() => {
    const body = (document.body.innerText || '').replace(/\\s+/g, ' ').trim();
    const loading = !!document.querySelector('.ant-spin-spinning');
    if (!body) return { ok: false, note: '页面空白' };
    if (body.includes('页面不存在或当前账号未获授权')) return { ok: false, note: '未授权提示' };
    if (body.includes('页面加载异常')) return { ok: false, note: '页面加载异常' };
    if (body.includes('当前账号没有可用校区')) return { ok: false, note: '无可用校区' };
    if (loading) return { ok: true, note: '仍在加载' };
    return { ok: true, note: '' };
  })()`)
}

// 等数据加载完成（无 loading 遮罩），最多等 timeoutMs 毫秒。
async function waitSettled(client, sessionId, timeoutMs = 20000) {
  const deadline = Date.now() + timeoutMs
  let state = await pageState(client, sessionId)
  while (Date.now() < deadline && state.ok && state.note === '仍在加载') {
    await sleep(400)
    state = await pageState(client, sessionId)
  }
  if (state.ok && state.note === '仍在加载') state = { ok: true, note: `${timeoutMs / 1000} 秒内未加载完成` }
  return state
}

function runMigrate(db, env) {
  const opts = { cwd: apiDir, env, windowsHide: true }
  const bootstrap = String.raw`
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default')!=='sqlite' || DB::connection()->getDatabaseName()!==getenv('DB_DATABASE')) exit(8);
`
  const command = code => execFileSync('php', ['-d', 'memory_limit=512M', '-r', bootstrap + code], { ...opts, input: '', encoding: 'utf8' })
  command(String.raw`
DB::statement('PRAGMA synchronous = OFF');
if (Artisan::call('migrate',['--force'=>true,'--seed'=>true])!==0) exit(9);
`)
}

function createAccounts(password, env) {
  const opts = { cwd: apiDir, env, windowsHide: true }
  const bootstrap = String.raw`
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
`
  const code = String.raw`
$secret=trim(stream_get_contents(STDIN));
foreach(['super_admin'] as $role){
 $admin=App\Modules\Admin\Models\AdminUser::query()->create(['account'=>'trial-'.$role,'display_name'=>'验收账号','password'=>$secret,'status'=>'active','requires_mfa'=>false,'must_change_password'=>false]);
 $admin->roles()->attach(App\Modules\Admin\Models\Role::query()->where('code',$role)->firstOrFail()->id);
}
`
  execFileSync('php', ['-d', 'memory_limit=512M', '-r', bootstrap + code], { ...opts, input: password, encoding: 'utf8' })
}

async function waitForApi() {
  for (let attempt = 0; attempt < 150; attempt += 1) {
    try {
      const response = await fetch(`http://127.0.0.1:${apiPort}/api/v1/admin/auth/login`, { method: 'POST' })
      if (response.status > 0) return
    } catch { /* PHP 仍在启动。 */ }
    await sleep(200)
  }
  throw new Error('本地 PHP API 未就绪。')
}

async function waitForVite(url) {
  for (let attempt = 0; attempt < 150; attempt += 1) {
    try {
      const response = await fetch(url)
      if (response.ok) return
    } catch { /* vite 仍在启动。 */ }
    await sleep(200)
  }
  throw new Error('vite 开发服务器未就绪。')
}

async function run() {
  await mkdir(outputRoot, { recursive: true })
  const db = join(adminNextDir, '.vite', 'report-' + randomBytes(8).toString('hex') + '.sqlite')
  const configCache = db + '.config.php'
  await mkdir(join(adminNextDir, '.vite'), { recursive: true })
  await writeFile(db, '')
  const password = randomBytes(24).toString('hex')
  const env = {
    ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_CONFIG_CACHE: configCache,
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'), LOG_CHANNEL: 'null',
    DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '', CACHE_STORE: 'array', SESSION_DRIVER: 'array',
    MAIL_MAILER: 'array', QUEUE_CONNECTION: 'null', BCRYPT_ROUNDS: '4',
    WECHAT_AUTH_DRIVER: 'local', WECHAT_PAYMENT_DRIVER: 'local',
  }
  let php, chrome, client, profileDir
  const servers = []
  const log = []
  try {
    runMigrate(db, env)
    createAccounts(password, env)
    process.stdout.write('隔离库迁移与 trial-super_admin 账号已就绪\n')

    php = spawn('php', ['-S', `127.0.0.1:${apiPort}`, '-t', 'public', '../admin-next/test/local-router.php'],
      { cwd: apiDir, env, windowsHide: true, stdio: 'ignore' })
    await waitForApi()

    const { createServer } = await import(pathToFileURL(join(adminWebDir, 'node_modules', 'vite', 'dist', 'node', 'index.js')).href)
    const proxy = { '/api': { target: `http://127.0.0.1:${apiPort}`, changeOrigin: true } }
    const server = await createServer({
      root: adminNextDir, logLevel: 'error',
      server: { host: '127.0.0.1', port: nextPort, strictPort: true, proxy },
    })
    servers.push(server)
    await server.listen()
    await waitForVite(baseUrl)
    process.stdout.write(`vite 已启动：${baseUrl}\n`)

    const profile = await mkdtemp(join(tmpdir(), 'task-mall-admin-report-'))
    profileDir = profile
    chrome = spawn(chromePath, [
      '--headless=new', `--remote-debugging-port=${debugPort}`, `--user-data-dir=${profileDir}`,
      '--disable-gpu', '--disable-extensions', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
    ], { stdio: 'ignore' })
    const version = await waitForChrome()
    client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()

    const page = await createPage(client)
    const { sessionId, targetId } = page
    async function capture(name, route) {
      const file = join(outputRoot, `${name}.png`)
      const record = { name: `${name}.png`, route, status: 'ok', bytes: 0, note: '' }
      try {
        if (route === 'login') {
          await navigate(client, sessionId, baseUrl + '#/workbench', 1500)
          await waitForLoginForm(client, sessionId)
          await sleep(600)
        } else if (route === 'account-menu') {
          await navigate(client, sessionId, baseUrl + '#/workbench', 1500)
          await waitForShell(client, sessionId)
          const clicked = await evaluate(client, sessionId, `(() => {
            const header = document.querySelector('.nx-body header');
            if (!header) return false;
            const nodes = [...header.querySelectorAll('span, button, a')];
            const target = nodes.find(node => node.tagName === 'SPAN' && node.textContent.trim() && !node.closest('button'));
            if (!target) return false;
            target.click();
            return true;
          })()`)
          await sleep(900)
          if (!clicked) record.note = '未找到右上角账号区'
          else record.note = '当前实现头部仅有账号名称与退出按钮，无账号下拉菜单'
        } else {
          await navigate(client, sessionId, `${baseUrl}#${route}`, 1500)
          await waitForShell(client, sessionId)
          await sleep(1400)
          const state = await waitSettled(client, sessionId)
          if (!state.ok) {
            record.status = 'error'
            record.note = state.note
          } else if (state.note) {
            record.note = state.note
          }
        }
        await screenshot(client, sessionId, file)
      } catch (error) {
        record.status = 'error'
        record.note = String(error.message || error).slice(0, 300)
        try { await screenshot(client, sessionId, file) } catch { /* 连截图都失败时保留日志。 */ }
      }
      try { record.bytes = (await stat(file)).size } catch { record.bytes = 0 }
      log.push(record)
      process.stdout.write(`${record.status === 'ok' ? 'OK  ' : 'ERR '}${record.name} ${record.bytes}B ${record.route}${record.note ? ' · ' + record.note : ''}\n`)
    }

    await capture('a01-login', 'login')
    await establishSession(client, sessionId, 'trial-super_admin', password)
    // 会话写入 sessionStorage 后需重新加载页面，授权态才会重新初始化。
    await navigate(client, sessionId, 'about:blank', 200)
    await navigate(client, sessionId, baseUrl + '#/workbench', 1200)
    await waitForShell(client, sessionId)
    for (const [name, route] of screens) {
      if (route === 'login' || route === 'account-menu') continue
      await capture(name, route)
    }
    await capture('a45-account-menu', 'account-menu')
    await client.send('Target.closeTarget', { targetId })
  } finally {
    await writeFile(join(outputRoot, 'capture-log.json'), JSON.stringify(log, null, 2) + '\n')
    if (client) client.close()
    if (chrome) chrome.kill()
    for (const server of servers) { try { await server.close() } catch { /* 已关闭。 */ } }
    if (php) php.kill()
    await sleep(500)
    for (const file of [db, configCache]) await rm(file, { force: true })
    if (profileDir) await rm(profileDir, { recursive: true, force: true })
  }
  const ok = log.filter(item => item.status === 'ok').length
  process.stdout.write(`完成：${ok}/${log.length} 张成功，输出目录 ${outputRoot}\n`)
}

run().catch(error => {
  process.stderr.write(`${error.stack || error.message}\n`)
  process.exitCode = 1
})
