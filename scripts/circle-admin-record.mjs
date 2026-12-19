import { spawn } from 'node:child_process'
import { existsSync } from 'node:fs'
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

/**
 * 后台圈子管理页端到端验证 + 录屏帧采集（桌面端 1440×900）。
 * 登录后台 → 圈子列表 → 工作台 / 成员治理 / 公告提醒 / 动态置顶精华 / 装修。
 */

const root = resolve(import.meta.dirname, '..')
const outputRoot = join(root, '圈子后台管理录屏')
const framesDir = join(outputRoot, 'frames')
const shotsDir = join(root, '圈子后台管理截图')
const chromePath = [
  process.env.CHROME_PATH,
  join(process.env.TEMP || tmpdir(), 'circle-admin-chrome', 'chrome-win64', 'chrome.exe'),
  join(root, '.local-tools', 'chrome-win64', 'chrome.exe'),
].filter(Boolean).find(candidate => existsSync(candidate))
if (!chromePath) throw new Error('未找到可用的 Chrome，可设置 CHROME_PATH 指定。')
const debugPort = 9338
const baseUrl = 'http://127.0.0.1:5174'
const adminAccount = 'preview_admin'
const adminPassword = 'TaskMall2026!Preview'
const circleName = '考研上岸自习室'
const memberName = '林小满'
const viewport = { width: 1440, height: 900, scale: 1, mobile: false }

const sleep = ms => new Promise(r => setTimeout(r, ms))
const results = []

class CdpClient {
  constructor(url) {
    this.socket = new WebSocket(url)
    this.nextId = 1
    this.pending = new Map()
    this.listeners = new Map()
  }

  async connect() {
    await new Promise((res, rej) => {
      this.socket.addEventListener('open', res, { once: true })
      this.socket.addEventListener('error', rej, { once: true })
    })
    this.socket.addEventListener('message', event => {
      const message = JSON.parse(event.data)
      if (message.id) {
        const pending = this.pending.get(message.id)
        if (!pending) return
        this.pending.delete(message.id)
        if (message.error) pending.reject(new Error(message.error.message))
        else pending.resolve(message.result)
        return
      }
      if (message.method) {
        const handlers = this.listeners.get(message.method) || []
        handlers.forEach(handler => handler(message.params))
      }
    })
  }

  send(method, params = {}, sessionId) {
    const id = this.nextId++
    return new Promise((res, rej) => {
      this.pending.set(id, { resolve: res, reject: rej })
      this.socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }))
    })
  }

  on(method, handler) {
    const handlers = this.listeners.get(method) || []
    handlers.push(handler)
    this.listeners.set(method, handlers)
  }

  close() { this.socket.close() }
}

async function waitForChrome() {
  for (let attempt = 0; attempt < 120; attempt += 1) {
    try {
      const response = await fetch(`http://127.0.0.1:${debugPort}/json/version`)
      if (response.ok) return response.json()
    } catch { /* still booting */ }
    await sleep(250)
  }
  throw new Error('无法连接用于后台录屏的 Chrome。')
}

async function evaluate(client, sessionId, expression) {
  const result = await client.send('Runtime.evaluate', {
    expression, awaitPromise: true, returnByValue: true, userGesture: true,
  }, sessionId)
  if (result.exceptionDetails) {
    throw new Error(result.exceptionDetails.exception?.description || '页面脚本执行失败。')
  }
  return result.result.value
}

async function navigate(client, sessionId, url, waitMs = 900) {
  await client.send('Page.navigate', { url }, sessionId)
  for (let attempt = 0; attempt < 200; attempt += 1) {
    if (await evaluate(client, sessionId, 'document.readyState') === 'complete') break
    await sleep(100)
  }
  await sleep(waitMs)
}

async function waitFor(client, sessionId, expression, timeoutMs = 30000) {
  const started = Date.now()
  while (Date.now() - started < timeoutMs) {
    try {
      if (await evaluate(client, sessionId, expression)) return true
    } catch { /* page may be navigating */ }
    await sleep(250)
  }
  return false
}

function assert(condition, message) {
  if (!condition) throw new Error(message)
}

async function setInputByPlaceholder(client, sessionId, placeholder, value) {
  return evaluate(client, sessionId, `
    (() => {
      const node = [...document.querySelectorAll('input, textarea')]
        .find(item => item.getAttribute('placeholder') === ${JSON.stringify(placeholder)});
      if (!node) return false;
      const descriptor = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(node), 'value');
      descriptor?.set?.call(node, ${JSON.stringify(value)});
      node.dispatchEvent(new Event('input', { bubbles: true }));
      node.dispatchEvent(new Event('change', { bubbles: true }));
      return true;
    })()
  `)
}

async function typeIntoSelector(client, sessionId, selector, text) {
  const focused = await evaluate(client, sessionId, `
    (() => {
      const node = document.querySelector(${JSON.stringify(selector)});
      if (!node) return false;
      node.focus();
      node.select?.();
      return true;
    })()
  `)
  if (!focused) return false
  await client.send('Input.insertText', { text }, sessionId)
  await sleep(350)
  return true
}

async function clickButtonByText(client, sessionId, text, selector = 'button') {
  return evaluate(client, sessionId, `
    (() => {
      const nodes = [...document.querySelectorAll(${JSON.stringify(selector)})]
        .filter(node => node.textContent.replace(/\\s+/g, '') === ${JSON.stringify(text)});
      const node = nodes[nodes.length - 1];
      if (!node) return false;
      node.click();
      return true;
    })()
  `)
}

async function clickRowButton(client, sessionId, rowText, buttonText, tableSelector = '.ant-table-row') {
  return evaluate(client, sessionId, `
    (() => {
      const rows = [...document.querySelectorAll(${JSON.stringify(tableSelector)})]
        .filter(row => row.textContent.includes(${JSON.stringify(rowText)}));
      const row = rows[rows.length - 1];
      if (!row) return false;
      const button = [...row.querySelectorAll('button')]
        .find(node => node.textContent.replace(/\\s+/g, '') === ${JSON.stringify(buttonText)});
      if (!button) return false;
      button.click();
      return true;
    })()
  `)
}

/** 抽屉内成员表需要横向滚动才能露出操作列 */
async function scrollDrawerTableToEnd(client, sessionId) {
  return evaluate(client, sessionId, `
    (() => {
      const nodes = [...document.querySelectorAll('.ant-drawer .ant-table-content, .ant-drawer .ant-table-body')];
      if (!nodes.length) return false;
      nodes.forEach(node => { node.scrollLeft = node.scrollWidth; });
      return true;
    })()
  `)
}

async function openSelectByPlaceholder(client, sessionId, placeholder, scope = '.ant-drawer') {
  return evaluate(client, sessionId, `
    (() => {
      const scope = document.querySelector(${JSON.stringify(scope)}) || document;
      const select = [...scope.querySelectorAll('.ant-select')]
        .find(node => node.textContent.includes(${JSON.stringify(placeholder)}));
      if (!select) return false;
      const target = select.querySelector('.ant-select-content') || select.querySelector('.ant-select-selector') || select;
      target.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
      target.click();
      return true;
    })()
  `)
}

async function chooseVisibleOption(client, sessionId, optionText) {
  return evaluate(client, sessionId, `
    (() => {
      const panels = [...document.querySelectorAll('.ant-select-dropdown')]
        .filter(node => !node.className.includes('hidden'));
      const panel = panels[panels.length - 1];
      if (!panel) return false;
      const options = [...panel.querySelectorAll('*')]
        .filter(node => node.textContent.replace(/\\s+/g, '') === ${JSON.stringify(optionText)});
      const option = options[options.length - 1];
      if (!option) return false;
      option.click();
      return true;
    })()
  `)
}

async function closeVisibleModal(client, sessionId) {
  return evaluate(client, sessionId, `
    (() => {
      const wraps = [...document.querySelectorAll('.ant-modal-wrap')]
        .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
      const wrap = wraps[wraps.length - 1];
      if (!wrap) return false;
      const close = wrap.querySelector('.ant-modal-close') || wrap.querySelector('[aria-label="Close"]');
      if (!close) return false;
      close.click();
      return true;
    })()
  `)
}

async function closeVisibleDrawer(client, sessionId) {
  return evaluate(client, sessionId, `
    (() => {
      const drawers = [...document.querySelectorAll('.ant-drawer')]
        .filter(node => node.className.includes('ant-drawer-open'));
      const drawer = drawers[drawers.length - 1];
      if (!drawer) return false;
      const close = drawer.querySelector('.ant-drawer-close') || drawer.querySelector('.ant-drawer-header button') || drawer.querySelector('[aria-label="Close"]');
      if (!close) return false;
      close.click();
      return true;
    })()
  `)
}

async function modalText(client, sessionId) {
  return evaluate(client, sessionId, `
    (() => {
      const wraps = [...document.querySelectorAll('.ant-modal-wrap')]
        .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
      return wraps.length ? wraps[wraps.length - 1].innerText : '';
    })()
  `)
}

async function screenshot(client, sessionId, name) {
  const { data } = await client.send('Page.captureScreenshot', { format: 'png', fromSurface: true }, sessionId)
  await writeFile(join(shotsDir, `${name}.png`), Buffer.from(data, 'base64'))
}

async function step(name, fn) {
  const started = Date.now()
  try {
    const detail = await fn()
    results.push({ name, status: 'PASS', detail: detail ?? null, ms: Date.now() - started })
    process.stdout.write(`PASS ${name}\n`)
  } catch (error) {
    results.push({ name, status: 'FAIL', error: error instanceof Error ? error.message : String(error), ms: Date.now() - started })
    process.stdout.write(`FAIL ${name}: ${error instanceof Error ? error.message : error}\n`)
  }
  await sleep(400)
}

async function main() {
  await mkdir(framesDir, { recursive: true })
  await mkdir(shotsDir, { recursive: true })
  const userDataDir = await mkdtemp(join(tmpdir(), 'circle-admin-'))

  const chrome = spawn(chromePath, [
    '--headless=new',
    `--remote-debugging-port=${debugPort}`,
    `--user-data-dir=${userDataDir}`,
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-extensions',
    '--hide-scrollbars',
    '--force-color-profile=srgb',
    '--window-size=1460,980',
    'about:blank',
  ], { stdio: 'ignore' })

  let client
  let sessionId
  let frameIndex = 0
  const frameManifest = []
  const startedAt = Date.now()

  try {
    const version = await waitForChrome()
    client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()
    const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
    const attached = await client.send('Target.attachToTarget', { targetId, flatten: true })
    sessionId = attached.sessionId
    await client.send('Page.enable', {}, sessionId)
    await client.send('Runtime.enable', {}, sessionId)
    await client.send('Emulation.setDeviceMetricsOverride', {
      width: viewport.width, height: viewport.height,
      deviceScaleFactor: viewport.scale, mobile: viewport.mobile,
      screenWidth: viewport.width, screenHeight: viewport.height,
    }, sessionId)

    client.on('Page.screencastFrame', async params => {
      const index = frameIndex++
      const file = `${String(index).padStart(5, '0')}.jpg`
      await writeFile(join(framesDir, file), Buffer.from(params.data, 'base64'))
      frameManifest.push({ file, t: Date.now() - startedAt })
      try {
        await client.send('Page.screencastFrameAck', { sessionId: params.sessionId }, sessionId)
      } catch { /* session closed */ }
    })
    await client.send('Page.startScreencast', {
      format: 'jpeg', quality: 80, maxWidth: viewport.width, maxHeight: viewport.height, everyNthFrame: 1,
    }, sessionId)

    await step('后台登录页加载', async () => {
      await navigate(client, sessionId, `${baseUrl}/#/workbench`, 1500)
      const loaded = await waitFor(client, sessionId, `!!document.querySelector('input[autocomplete="username"]')`, 30000)
      assert(loaded, '登录页未渲染')
      await screenshot(client, sessionId, '01-后台登录页')
      await sleep(900)
    })

    await step('管理员账号登录', async () => {
      assert(await typeIntoSelector(client, sessionId, 'input[autocomplete="username"]', adminAccount), '账号输入失败')
      assert(await typeIntoSelector(client, sessionId, 'input[autocomplete="current-password"]', adminPassword), '密码输入失败')
      await sleep(500)
      const submitted = await evaluate(client, sessionId, `
        (() => {
          const button = document.querySelector('.xq-login-form button[type="submit"]');
          if (!button) return false;
          button.click();
          return true;
        })()
      `)
      assert(submitted, '未找到登录按钮')
      const loggedIn = await waitFor(client, sessionId, `!document.querySelector('.xq-login') && document.body.innerText.includes('工作台')`, 30000)
      assert(loggedIn, '登录未成功进入后台')
      // 成员/装修抽屉内容较宽，录制时加宽抽屉避免横向滚动遮挡操作列
      await evaluate(client, sessionId, `
        (() => {
          const style = document.createElement('style');
          style.textContent = '.ant-drawer-content-wrapper{width:1280px !important;max-width:94vw !important;}';
          document.head.appendChild(style);
          return true;
        })()
      `)
      await sleep(1200)
      await screenshot(client, sessionId, '02-登录后工作台')
    })

    await step('进入校园圈子管理列表', async () => {
      await navigate(client, sessionId, `${baseUrl}/#/community/circles`, 1600)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('校园圈子管理') && document.body.innerText.includes(${JSON.stringify(circleName)})`, 30000)
      assert(loaded, '圈子管理列表未加载')
      await sleep(900)
      await screenshot(client, sessionId, '03-圈子列表')
    })

    await step('搜索演示圈子并查看行数据', async () => {
      assert(await setInputByPlaceholder(client, sessionId, '搜索圈子名称', '考研'), '圈子搜索输入失败')
      const filtered = await waitFor(client, sessionId, `(() => {
        const rows = [...document.querySelectorAll('.ant-table-row')];
        return rows.length === 1 && rows[0].textContent.includes('考研上岸自习室');
      })()`, 20000)
      assert(filtered, '圈子搜索未过滤出目标圈子')
      await sleep(900)
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('CIRCLE2026'), '入圈口令未展示')
      assert(text.includes('6 人'), '成员数未展示')
      await screenshot(client, sessionId, '04-搜索过滤结果')
    })

    await step('打开圈子工作台', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '工作台'), '未找到工作台入口')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('圈子工作台')`, 20000)
      assert(opened, '圈子工作台未打开')
      // 加宽工作台弹层，完整展示统计、口令与成员表
      await evaluate(client, sessionId, `
        (() => {
          const wraps = [...document.querySelectorAll('.ant-modal-wrap')]
            .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
          const modal = wraps[wraps.length - 1]?.querySelector('.ant-modal');
          if (!modal) return false;
          modal.style.width = '1200px';
          return true;
        })()
      `)
      await sleep(1200)
      const text = await modalText(client, sessionId)
      assert(text.includes('在圈成员') && text.includes('圈内任务'), '工作台统计缺失')
      await screenshot(client, sessionId, '05-圈子工作台')
      assert(await closeVisibleModal(client, sessionId), '工作台弹层未关闭')
      await sleep(700)
    })

    await step('打开成员列表与治理统计', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '成员'), '未找到成员入口')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('用户列表') && document.body.innerText.includes(${JSON.stringify(memberName)})`, 25000)
      assert(opened, '成员抽屉未加载')
      await sleep(1100)
      const text = await evaluate(client, sessionId, `document.querySelector('.ant-drawer')?.innerText ?? ''`)
      assert(text.includes('在圈'), '成员统计缺失')
      assert(text.includes('管理员'), '角色统计缺失')
      await scrollDrawerTableToEnd(client, sessionId)
      await sleep(500)
      await screenshot(client, sessionId, '06-成员列表')
    })

    await step('按发言状态筛选禁言成员', async () => {
      assert(await openSelectByPlaceholder(client, sessionId, '发言状态'), '未找到发言状态筛选')
      await sleep(500)
      assert(await chooseVisibleOption(client, sessionId, '禁言中'), '未找到禁言中选项')
      await sleep(400)
      assert(await clickButtonByText(client, sessionId, '查询'), '未找到查询按钮')
      const filtered = await waitFor(client, sessionId, `document.querySelector('.ant-drawer')?.innerText.includes('阿澈')`, 20000)
      assert(filtered, '禁言筛选未返回阿澈')
      await scrollDrawerTableToEnd(client, sessionId)
      await sleep(500)
      await screenshot(client, sessionId, '07-禁言成员筛选')
      assert(await clickButtonByText(client, sessionId, '重置'), '未找到重置按钮')
      await sleep(1400)
    })

    await step('后台禁言成员并填写原因', async () => {
      assert(await scrollDrawerTableToEnd(client, sessionId), '成员表横向滚动失败')
      await sleep(400)
      assert(await clickRowButton(client, sessionId, memberName, '禁言'), '未找到禁言按钮')
      const modalOpen = await waitFor(client, sessionId, `document.body.innerText.includes('禁言 ${memberName}')`, 15000)
      assert(modalOpen, '禁言弹窗未打开')
      assert(await setInputByPlaceholder(client, sessionId, '如：刷屏、广告、违规内容', '后台联调：演示成员禁言治理流程'), '禁言原因输入失败')
      await sleep(500)
      await screenshot(client, sessionId, '08-禁言弹窗')
      assert(await clickButtonByText(client, sessionId, '确认禁言'), '未找到确认禁言按钮')
      const muted = await waitFor(client, sessionId, `document.querySelector('.ant-drawer')?.innerText.includes('禁言至')`, 20000)
      assert(muted, '禁言后成员状态未回显')
      await scrollDrawerTableToEnd(client, sessionId)
      await sleep(500)
      await screenshot(client, sessionId, '09-禁言成功')
      return { member: memberName }
    })

    await step('解除成员禁言', async () => {
      assert(await scrollDrawerTableToEnd(client, sessionId), '成员表横向滚动失败')
      await sleep(400)
      assert(await clickRowButton(client, sessionId, memberName, '解禁'), '未找到解禁按钮')
      await sleep(600)
      const confirmed = await evaluate(client, sessionId, `
        (() => {
          const popovers = [...document.querySelectorAll('.ant-popover')]
            .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
          const popover = popovers[popovers.length - 1];
          if (!popover) return false;
          const button = popover.querySelector('.ant-btn-primary');
          if (!button) return false;
          button.click();
          return true;
        })()
      `)
      assert(confirmed, '未找到解禁确认按钮')
      const unmuted = await waitFor(client, sessionId, `document.body.innerText.includes('已解除禁言')`, 20000)
      assert(unmuted, '解除禁言未返回成功提示')
      await sleep(700)
      await scrollDrawerTableToEnd(client, sessionId)
      await screenshot(client, sessionId, '10-已解除禁言')
      assert(await closeVisibleDrawer(client, sessionId), '成员抽屉未关闭')
      await sleep(800)
    })

    await step('后台更新圈公告', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '编辑'), '未找到编辑按钮')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('编辑圈子')`, 15000)
      assert(opened, '编辑圈子弹窗未打开')
      await sleep(800)
      const announcement = '【后台联调】本周模拟考调整为周六 20:30，答题卡请到圈资料下载；未读同学可在圈消息收到后台提醒，请按时打卡。'
      assert(await setInputByPlaceholder(client, sessionId, '例如：本周六晚 8 点线上自习室，口令不变', announcement), '公告输入失败')
      await sleep(500)
      await screenshot(client, sessionId, '11-编辑圈子公告')
      const saved = await evaluate(client, sessionId, `
        (() => {
          const wraps = [...document.querySelectorAll('.ant-modal-wrap')]
            .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
          const wrap = wraps[wraps.length - 1];
          const button = wrap?.querySelector('.ant-modal-footer .ant-btn-primary');
          if (!button) return false;
          button.click();
          return true;
        })()
      `)
      assert(saved, '未找到保存按钮')
      const savedToast = await waitFor(client, sessionId, `document.body.innerText.includes('圈子已更新')`, 20000)
      assert(savedToast, '公告更新未返回成功提示')
      await sleep(1000)
      return { announcement }
    })

    await step('公告未读明细与一键提醒', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '公告'), '未找到公告入口')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('公告未读明细') && document.body.innerText.includes('一键提醒未读成员')`, 20000)
      assert(opened, '公告未读明细未打开')
      await sleep(1200)
      const text = await modalText(client, sessionId)
      const unreadMatch = text.match(/未读\s*(\d+)/)
      assert(unreadMatch, '未读统计缺失')
      await screenshot(client, sessionId, '12-公告未读明细')
      assert(await clickButtonByText(client, sessionId, '一键提醒未读成员'), '未找到一键提醒按钮')
      const reminded = await waitFor(client, sessionId, `document.body.innerText.includes('已提醒') || document.body.innerText.includes('没有需要提醒')`, 20000)
      assert(reminded, '一键提醒未返回结果')
      await sleep(600)
      await screenshot(client, sessionId, '13-一键提醒已发送')
      const toast = await evaluate(client, sessionId, `
        [...document.querySelectorAll('.ant-message-notice')].map(node => node.innerText.trim()).join(' | ')
      `)
      assert(await closeVisibleModal(client, sessionId), '公告弹层未关闭')
      await sleep(900)
      return { unread: unreadMatch[1], toast }
    })

    await step('圈内动态置顶与精华管理', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '动态'), '未找到动态入口')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('置顶排序') && document.body.innerText.includes('精华')`, 20000)
      assert(opened, '动态管理弹层未打开')
      // 加宽动态弹层并固定列宽，让置顶、排序、精华、有效期、状态列完整可见
      await evaluate(client, sessionId, `
        (() => {
          const style = document.createElement('style');
          style.textContent = '.ant-modal .ant-table table{table-layout:fixed !important;}.ant-modal .ant-table-cell{overflow:hidden;}';
          document.head.appendChild(style);
          const wraps = [...document.querySelectorAll('.ant-modal-wrap')]
            .filter(node => node.style.display !== 'none' && node.getBoundingClientRect().width > 0);
          const modal = wraps[wraps.length - 1]?.querySelector('.ant-modal');
          if (!modal) return false;
          modal.style.width = '1240px';
          return true;
        })()
      `)
      await sleep(1200)
      await screenshot(client, sessionId, '14-圈内动态管理')

      const readFeatured = () => evaluate(client, sessionId, `
        (() => {
          const rows = [...document.querySelectorAll('.ant-modal .ant-table-row')]
            .filter(row => row.textContent.includes('本周模拟考安排与考场须知'));
          const row = rows[rows.length - 1];
          const switches = row ? [...row.querySelectorAll('.ant-switch')] : [];
          return switches.length ? switches[switches.length - 1].getAttribute('aria-checked') : null;
        })()
      `)
      const clickFeatured = () => evaluate(client, sessionId, `
        (() => {
          const rows = [...document.querySelectorAll('.ant-modal .ant-table-row')]
            .filter(row => row.textContent.includes('本周模拟考安排与考场须知'));
          const row = rows[rows.length - 1];
          const switches = row ? [...row.querySelectorAll('.ant-switch')] : [];
          const target = switches[switches.length - 1];
          if (!target) return false;
          target.click();
          return true;
        })()
      `)

      const initial = await readFeatured()
      assert(initial !== null, '未找到精华开关')
      const turningOff = initial === 'true'
      assert(await clickFeatured(), '精华开关点击失败')
      const firstToast = await waitFor(client, sessionId, `document.body.innerText.includes(${JSON.stringify(turningOff ? '已取消精华' : '已设为精华')})`, 15000)
      assert(firstToast, turningOff ? '取消精华未返回结果' : '设为精华未返回结果')
      await sleep(600)
      await screenshot(client, sessionId, turningOff ? '15-取消精华' : '15-设为精华')
      const afterFirst = await readFeatured()
      assert(afterFirst === (turningOff ? 'false' : 'true'), '精华状态未切换')

      // 恢复原状态，避免演示数据被改动
      assert(await clickFeatured(), '精华开关恢复失败')
      const secondToast = await waitFor(client, sessionId, `document.body.innerText.includes(${JSON.stringify(turningOff ? '已设为精华' : '已取消精华')})`, 15000)
      assert(secondToast, '精华状态恢复未返回结果')
      await sleep(800)
      await screenshot(client, sessionId, '16-精华状态恢复')
      assert(await closeVisibleModal(client, sessionId), '动态弹层未关闭')
      await sleep(700)
    })

    await step('打开圈子装修工作台', async () => {
      assert(await clickRowButton(client, sessionId, circleName, '装修'), '未找到装修入口')
      const opened = await waitFor(client, sessionId, `document.querySelectorAll('.ant-drawer').length > 0 && document.body.innerText.includes('装修')`, 25000)
      assert(opened, '装修抽屉未打开')
      await sleep(1600)
      await screenshot(client, sessionId, '17-圈子装修')
      assert(await closeVisibleDrawer(client, sessionId), '装修抽屉未关闭')
      await sleep(900)
    })

    await step('圈子列表最终回显', async () => {
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes(circleName), '圈子列表未回显')
      assert(text.includes('展示中'), '圈子状态未展示')
      await screenshot(client, sessionId, '18-圈子列表总览')
      await sleep(1500)
    })

    await client.send('Page.stopScreencast', {}, sessionId)
    await sleep(300)
  } finally {
    await writeFile(join(framesDir, 'manifest.json'), JSON.stringify(frameManifest))
    await writeFile(join(outputRoot, 'e2e-result.json'), JSON.stringify({ circle: circleName, results }, null, 2))
    try { client?.close() } catch { /* ignore */ }
    chrome.kill('SIGKILL')
    await sleep(500)
    await rm(userDataDir, { recursive: true, force: true }).catch(() => {})
  }

  const failed = results.filter(item => item.status === 'FAIL')
  process.stdout.write(`\n共 ${results.length} 项，通过 ${results.length - failed.length} 项，失败 ${failed.length} 项，录屏帧 ${frameIndex} 张。\n`)
  if (failed.length) process.exitCode = 2
}

main().catch(error => {
  process.stderr.write(`运行失败：${error instanceof Error ? error.stack : error}\n`)
  process.exitCode = 1
})
