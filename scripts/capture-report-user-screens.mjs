// 截取「本轮整改页面」与「门店与达人发布」的用户端实拍（静态托管已构建的 H5 + 本地 API 反代）。
// 用法：确保 http://127.0.0.1:8000 可用，然后 node scripts/capture-report-user-screens.mjs
import { spawn } from 'node:child_process'
import { createServer } from 'node:http'
import { mkdir, mkdtemp, readFile, rm, stat, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { extname, join, resolve } from 'node:path'

const root = resolve(import.meta.dirname, '..')
const dist = join(root, 'apps', 'user-app', 'dist', 'build', 'h5')
const reportDir = join(root, 'reports', 'latest-design-comparison')
const chromePath = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
const staticPort = Number(process.env.USER_SHOT_PORT || 5203)
const debugPort = Number(process.env.USER_SHOT_CDP_PORT || 9405)
const apiTarget = process.env.LOCAL_API || 'http://127.0.0.1:8000'
const deviceId = 'shot-device-2026'
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
const mime = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8', '.png': 'image/png', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2' }

function startStatic() {
  const server = createServer(async (req, res) => {
    try {
      if (req.url.startsWith('/api/')) {
        const chunks = []
        for await (const chunk of req) chunks.push(chunk)
        const upstream = await fetch(apiTarget + req.url, {
          method: req.method,
          headers: { ...req.headers, host: new URL(apiTarget).host },
          body: ['GET', 'HEAD'].includes(req.method) ? undefined : Buffer.concat(chunks),
        })
        res.writeHead(upstream.status, { 'content-type': upstream.headers.get('content-type') || 'application/json' })
        res.end(Buffer.from(await upstream.arrayBuffer()))
        return
      }
      const path = decodeURIComponent(req.url.split('?')[0])
      let file = join(dist, path === '/' ? 'index.html' : path)
      try {
        const info = await stat(file)
        if (info.isDirectory()) file = join(file, 'index.html')
      } catch {
        file = join(dist, 'index.html')
      }
      const body = await readFile(file)
      res.writeHead(200, { 'content-type': mime[extname(file)] || 'application/octet-stream' })
      res.end(body)
    } catch (error) {
      res.writeHead(500, { 'content-type': 'text/plain; charset=utf-8' })
      res.end(String(error.message || error))
    }
  })
  return new Promise((res) => server.listen(staticPort, '127.0.0.1', () => res(server)))
}

class CdpClient {
  constructor(url) {
    this.socket = new WebSocket(url)
    this.nextId = 1
    this.pending = new Map()
  }
  async connect() {
    this.events = []
    await new Promise((res, rej) => {
      this.socket.addEventListener('open', res, { once: true })
      this.socket.addEventListener('error', rej, { once: true })
    })
    this.socket.addEventListener('message', (event) => {
      const message = JSON.parse(event.data)
      if (!message.id) {
        if (Array.isArray(this.events)) this.events.push(message)
        return
      }
      const pending = this.pending.get(message.id)
      if (!pending) return
      this.pending.delete(message.id)
      if (message.error) pending.reject(new Error(message.error.message))
      else pending.resolve(message.result)
    })
  }
  send(method, params = {}, sessionId) {
    const id = this.nextId++
    return new Promise((res, rej) => {
      this.pending.set(id, { resolve: res, reject: rej })
      this.socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }))
    })
  }
  close() { this.socket.close() }
}

async function waitForChrome() {
  for (let i = 0; i < 80; i += 1) {
    try {
      const res = await fetch(`http://127.0.0.1:${debugPort}/json/version`)
      if (res.ok) return res.json()
    } catch {
      // 继续等待
    }
    await sleep(250)
  }
  throw new Error('无法连接用于截图的 Chromium。')
}

// [文件名, 路由, 是否登录, 目录, 说明]
const shots = [
  ['01-not-found', 'pages/not-exist/index', false, 'fix1220', '无效路由兜底'],
  ['02-follows-guest', 'pages/follows/index', false, 'fix1220', '关注页游客态'],
  ['03-bank-cards', 'pages/bank-cards/index', true, 'fix1220', '银行卡管理'],
  ['04-withdraw', 'pages/withdraw/index', true, 'fix1220', '提现'],
  ['05-orders', 'pages/orders/index', true, 'fix1220', '我的订单'],
  ['06-order-detail', 'pages/order-detail/index', true, 'fix1220', '订单详情（取消入口）'],
  ['07-community', 'pages/community/index', true, 'fix1220', '校园墙（悬浮发布）'],
  ['08-community-compose', 'pages/community-compose/index', true, 'fix1220', '发布帖子（先选图）'],
  ['09-publisher', 'pages/publisher/index', true, 'fix1220', '发布任务（草稿与预算）'],
  ['10-task-claim', 'pages/task-claim/index', true, 'fix1220', '任务接单确认'],
  ['01', 'pages-store/index', true, 'store-talent', '校园门店'],
  ['02', 'pages-store/store-home', true, 'store-talent', '门店主页'],
  ['03', 'pages-store/stores', true, 'store-talent', '我的店铺'],
  ['04', 'pages-store/apply', true, 'store-talent', '申请开店'],
  ['05', 'pages-store/workbench', true, 'store-talent', '门店工作台'],
  ['06', 'pages/talent-publisher/index', true, 'store-talent', '达人发布身份'],
  ['07', 'pages/publisher/index', true, 'store-talent', '发布任务第一步'],
  ['08', 'pages/publisher/index', true, 'store-talent', '发布任务第二步'],
]

async function main() {
  await mkdir(join(reportDir, 'fix1220'), { recursive: true })
  await mkdir(join(reportDir, 'store-talent'), { recursive: true })
  const server = await startStatic()
  const profileDir = await mkdtemp(join(tmpdir(), 'task-mall-user-shots-'))
  const chrome = spawn(chromePath, [
    '--headless=new', `--remote-debugging-port=${debugPort}`, `--user-data-dir=${profileDir}`,
    '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
    '--disable-web-security', '--disable-features=IsolateOrigins,site-per-process',
  ], { stdio: 'ignore' })
  const logs = []
  try {
    const version = await waitForChrome()
    const client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()
    const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
    const { sessionId } = await client.send('Target.attachToTarget', { targetId, flatten: true })
    await client.send('Page.enable', {}, sessionId)
    await client.send('Runtime.enable', {}, sessionId)
    await client.send('Network.enable', {}, sessionId)
    await client.send('Emulation.setDeviceMetricsOverride', {
      width: 390, height: 844, deviceScaleFactor: 2, mobile: true, screenWidth: 390, screenHeight: 844,
    }, sessionId)
    const evaluate = async (expression) => {
      const result = await client.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true }, sessionId)
      if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || '页面脚本执行失败')
      return result.result.value
    }
    const goto = async (url, wait = 2500) => {
      await client.send('Page.navigate', { url }, sessionId)
      for (let i = 0; i < 120; i += 1) {
        if (await evaluate('document.readyState') === 'complete') break
        await sleep(150)
      }
      await sleep(wait)
    }
    const home = `http://127.0.0.1:${staticPort}/`
    await goto(home, 3000)
    // 用页面内的 uni.setStorageSync 写入会话，保证与 App 读取格式完全一致。
    const auth = await evaluate(`(async () => {
      const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Client-Platform': 'h5-browser', 'X-Device-Id': ${JSON.stringify(deviceId)} };
      const code = await fetch('/api/v1/auth/phone/verification-codes', { method: 'POST', headers, body: JSON.stringify({ phone: '13800000001', purpose: 'login' }) });
      if (!code.ok && code.status !== 429) return { ok: false, step: 'code', status: code.status };
      const res = await fetch('/api/v1/auth/phone/login', { method: 'POST', headers, body: JSON.stringify({ phone: '13800000001', verification_code: '246810' }) });
      if (!res.ok) return { ok: false, step: 'login', status: res.status };
      const data = (await res.json()).data;
      const session = { accessToken: data.access_token, refreshToken: data.refresh_token, expiresAt: Date.now() + (data.expires_in || 7200) * 1000, user: data.user };
      if (typeof uni !== 'undefined' && uni.setStorageSync) uni.setStorageSync('task_mall_auth', session);
      else localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: session }));
      const campusList = await fetch('/api/v1/campuses?limit=1', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + data.access_token } });
      const campus = (await campusList.json()).data?.items?.[0];
      if (campus?.id) {
        if (typeof uni !== 'undefined' && uni.setStorageSync) uni.setStorageSync('task_mall_selected_campus', campus);
        else localStorage.setItem('task_mall_selected_campus', JSON.stringify({ type: 'object', data: campus }));
      }
      if (typeof uni !== 'undefined' && uni.setStorageSync) uni.setStorageSync('task_mall_device_id', ${JSON.stringify(deviceId)});
      else localStorage.setItem('task_mall_device_id', ${JSON.stringify(deviceId)});
      const check = (typeof uni !== 'undefined' && uni.getStorageSync) ? uni.getStorageSync('task_mall_auth') : null;
      return { ok: true, campus: campus?.name || null, restored: Boolean(check && check.accessToken), phoneBound: Boolean(session.user && session.user.phone_bound) };
    })()`)
    const loginOk = Boolean(auth?.ok)
    const hasToken = Boolean(auth?.restored)
    const probe = loginOk ? await evaluate(`(async () => {
      const read = (key) => {
        const raw = localStorage.getItem(key);
        if (!raw) return null;
        try { const parsed = JSON.parse(raw); return parsed && parsed.data ? parsed.data : parsed } catch { return null }
      };
      const token = read('task_mall_auth')?.accessToken;
      if (!token) return { ok: false, reason: 'no-token' };
      try {
        const res = await fetch('/api/v1/me/task-publisher-session', {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Client-Platform': 'h5-browser', 'X-Device-Id': ${JSON.stringify(deviceId)}, Authorization: 'Bearer ' + token },
          body: '{}',
        });
        const text = await res.text();
        return { ok: res.ok, status: res.status, body: text.slice(0, 160) };
      } catch (error) {
        return { ok: false, reason: String(error && error.message || error) };
      }
    })()`).catch((error) => ({ ok: false, reason: String(error.message || error) })) : { ok: false, reason: 'login-failed' }
    console.log('POST 探针：', JSON.stringify(probe))
    const orders = loginOk ? await evaluate(`(async () => {
      const read = (key) => {
        const raw = localStorage.getItem(key);
        if (!raw) return null;
        try {
          const parsed = JSON.parse(raw);
          return parsed && parsed.data ? parsed.data : parsed;
        } catch { return null; }
      };
      const token = read('task_mall_auth')?.accessToken;
      if (!token) return [];
      const res = await fetch('/api/v1/orders?per_page=10', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } });
      if (!res.ok) return [];
      const payload = await res.json();
      return (payload.data?.items || []).map(item => ({ id: item.id, status: item.status }));
    })()`).catch(() => []) : []
    const pendingOrder = (orders || []).find((x) => ['pending_payment', 'pending', 'unpaid'].includes(String(x.status))) || (orders || [])[0]
    const tasks = loginOk ? await evaluate(`(async () => {
      const read = (key) => {
        const raw = localStorage.getItem(key);
        if (!raw) return null;
        try {
          const parsed = JSON.parse(raw);
          return parsed && parsed.data ? parsed.data : parsed;
        } catch { return null; }
      };
      const token = read('task_mall_auth')?.accessToken;
      if (!token) return [];
      const res = await fetch('/api/v1/tasks?per_page=5', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } });
      if (!res.ok) return [];
      const payload = await res.json();
      return (payload.data?.items || []).map(item => ({ id: item.id }));
    })()`).catch(() => []) : []
    for (const [name, route, needAuth, folder, label] of shots) {
      if (needAuth && !loginOk) {
        logs.push({ name, route, folder, label, status: 'skipped', note: '测试账号登录失败：' + JSON.stringify(auth) })
        continue
      }
      let target = route
      if (name === '06-order-detail') {
        if (!pendingOrder) {
          logs.push({ name, route, folder, label, status: 'skipped', note: '本地无订单数据' })
          continue
        }
        target = route + '?id=' + pendingOrder.id
      }
      if (name === '10-task-claim') {
        if (!tasks.length) {
          logs.push({ name, route, folder, label, status: 'skipped', note: '本地无任务数据' })
          continue
        }
        target = route + '?id=' + tasks[0].id
      }
      const file = join(reportDir, folder === 'fix1220' ? 'fix1220' : 'store-talent', (folder === 'fix1220' ? name : 'actual-' + name) + '.png')
      try {
        await goto('about:blank', 150)
        client.events.length = 0
        await goto(`${home}#/${target}`, name === '07-community' || name === '09-publisher' ? 7000 : 3500)
        if (name === '08') {
          await evaluate(`(() => {
            const node = [...document.querySelectorAll('button, uni-button, .btn, [class*=btn]')]
              .find(item => /下一步|继续/.test((item.textContent || '').trim()) && !item.disabled);
            if (node) node.click();
            return Boolean(node);
          })()`)
          await sleep(2500)
        }
        await evaluate('window.scrollTo(0,0)')
        const shot = await client.send('Page.captureScreenshot', { format: 'png', fromSurface: true, captureBeyondViewport: true }, sessionId)
        const buffer = Buffer.from(shot.data, 'base64')
        await writeFile(file, buffer)
        const info = await stat(file)
        logs.push({ name, route: target, folder, label, status: 'ok', bytes: info.size, note: '' })
        console.log('已生成', file, info.size)
        if (['07', '08', '09-publisher'].includes(name)) {
          const urls = new Map(client.events.filter((item) => item.method === 'Network.requestWillBeSent').map((item) => [item.params.requestId, item.params.request.url]))
          const bad = client.events
            .filter((item) => item.method === 'Network.loadingFailed' || (item.method === 'Network.responseReceived' && item.params.response.status >= 400))
            .map((item) => item.method === 'Network.loadingFailed'
              ? 'FAILED ' + item.params.errorText + ' ' + (urls.get(item.params.requestId) || '')
              : item.params.response.status + ' ' + item.params.response.url)
          console.log('网络异常记录(' + name + ')：', JSON.stringify(bad.slice(0, 6)))
        }
      } catch (error) {
        logs.push({ name, route: target, folder, label, status: 'error', bytes: 0, note: String(error.message || error) })
        console.log('失败', target, String(error.message || error))
      }
    }
    await writeFile(join(reportDir, 'fix1220', 'capture-log.json'), JSON.stringify({ auth, hasToken, orders: (orders || []).length, items: logs.filter(x => x.folder === 'fix1220') }, null, 2))
    await writeFile(join(reportDir, 'store-talent', 'capture-log.json'), JSON.stringify({ auth, hasToken, items: logs.filter(x => x.folder === 'store-talent') }, null, 2))
    client.close()
  } finally {
    chrome.kill()
    server.close()
    await sleep(400)
    await rm(profileDir, { recursive: true, force: true })
  }
}

main().then(() => console.log('用户端实拍完成')).catch((error) => {
  console.error(error.stack || error.message)
  process.exitCode = 1
})
