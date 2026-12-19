import { spawn } from 'node:child_process'
import { existsSync } from 'node:fs'
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

/**
 * 本地圈子功能端到端验证 + 录屏帧采集。
 * 录屏帧后续用 ffmpeg 编码为 mp4；脚本本身同时输出功能断言结果与截图。
 */

const root = resolve(import.meta.dirname, '..')
const outputRoot = join(root, '圈子功能测试录屏')
const framesDir = join(outputRoot, 'frames')
const shotsDir = join(root, '圈子功能测试截图')
const chromePath = [
  process.env.CHROME_PATH,
  join(root, '.local-tools', 'chrome-win64', 'chrome.exe'),
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
].filter(Boolean).find(candidate => existsSync(candidate))
if (!chromePath) throw new Error('未找到可用的 Chrome，可设置 CHROME_PATH 指定。')
const debugPort = 9336
const baseUrl = 'http://127.0.0.1:5173'
const apiBase = 'http://127.0.0.1:8000'
const circlePublicId = process.env.CIRCLE_PUBLIC_ID || '01M9QRR4NS1DMHXZKT19YXR6K4'
const circleName = '考研上岸自习室'
const viewport = { width: 390, height: 844, scale: 2, mobile: true }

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
  throw new Error('无法连接用于圈子录屏的 Chrome。')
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

async function navigate(client, sessionId, url, waitMs = 800) {
  await client.send('Page.navigate', { url }, sessionId)
  for (let attempt = 0; attempt < 150; attempt += 1) {
    if (await evaluate(client, sessionId, 'document.readyState') === 'complete') break
    await sleep(100)
  }
  await sleep(waitMs)
}

async function waitFor(client, sessionId, expression, timeoutMs = 20000) {
  const started = Date.now()
  while (Date.now() - started < timeoutMs) {
    try {
      if (await evaluate(client, sessionId, expression)) return true
    } catch { /* page may be navigating */ }
    await sleep(250)
  }
  return false
}

async function clickText(client, sessionId, text, selector = 'uni-view, uni-text, uni-button, button, view, text, span') {
  return evaluate(client, sessionId, `
    (() => {
      const target = ${JSON.stringify(text)};
      const nodes = [...document.querySelectorAll(${JSON.stringify(selector)})]
        .filter(node => node.textContent.trim() === target);
      const node = nodes[nodes.length - 1];
      if (!node) return false;
      node.click();
      return true;
    })()
  `)
}

async function clickWithin(client, sessionId, containerText, targetText) {
  return evaluate(client, sessionId, `
    (() => {
      const matchesTarget = node => [...node.querySelectorAll('uni-button, button, uni-view, view, uni-text, text, span')]
        .some(child => child.textContent.trim() === ${JSON.stringify(targetText)});
      const containers = [...document.querySelectorAll('uni-view, view')]
        .filter(node => node.textContent.includes(${JSON.stringify(containerText)}) && matchesTarget(node));
      const container = containers[containers.length - 1];
      if (!container) return false;
      const target = [...container.querySelectorAll('uni-button, button, uni-view, view, uni-text, text, span')]
        .filter(node => node.textContent.trim() === ${JSON.stringify(targetText)})
        .pop();
      if (!target) return false;
      target.click();
      return true;
    })()
  `)
}

async function setInput(client, sessionId, selector, value) {
  return evaluate(client, sessionId, `
    (() => {
      const node = document.querySelector(${JSON.stringify(selector)});
      if (!node) return false;
      const input = node.tagName === 'INPUT' || node.tagName === 'TEXTAREA' ? node : node.querySelector('input, textarea');
      if (!input) return false;
      const descriptor = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(input), 'value');
      descriptor?.set?.call(input, ${JSON.stringify(value)});
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      return true;
    })()
  `)
}

async function clickWithinEventually(client, sessionId, containerText, targetText, timeoutMs = 10000) {
  const started = Date.now()
  while (Date.now() - started < timeoutMs) {
    if (await clickWithin(client, sessionId, containerText, targetText)) return true
    await sleep(400)
  }
  return false
}

async function typeInto(client, sessionId, selector, text) {
  const focused = await evaluate(client, sessionId, `
    (() => {
      const node = document.querySelector(${JSON.stringify(selector)});
      if (!node) return false;
      const input = node.tagName === 'TEXTAREA' ? node : node.querySelector('textarea, input');
      if (!input) return false;
      input.focus();
      input.select?.();
      return true;
    })()
  `)
  if (!focused) return false
  await client.send('Input.insertText', { text }, sessionId)
  await sleep(400)
  return true
}

async function scrollBy(client, sessionId, delta, smooth = true) {
  await evaluate(client, sessionId, `window.scrollBy({ top: ${delta}, behavior: '${smooth ? 'smooth' : 'auto'}' }); true`)
  await sleep(smooth ? 700 : 200)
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
  await sleep(350)
}

function assert(condition, message) {
  if (!condition) throw new Error(message)
}

async function requestJson(url, options = {}) {
  const response = await fetch(url, options)
  const payload = await response.json().catch(() => null)
  return { ok: response.ok, status: response.status, payload }
}

async function issueLogin() {
  // 优先复用本地已登录令牌，避免频繁触发短信验证码限流
  const tokenFile = join(root, '.tmp_circle_token.txt')
  if (existsSync(tokenFile)) {
    const token = (await readFile(tokenFile, 'utf8')).trim()
    if (token) {
      const me = await requestJson(`${apiBase}/api/v1/me`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
      })
      if (me.ok && me.payload?.data?.phone_bound) {
        return { access_token: token, refresh_token: '', user: me.payload.data }
      }
    }
  }

  const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Client-Platform': 'h5-browser', 'X-Device-Id': 'circle-e2e-local' }
  const issued = await requestJson(`${apiBase}/api/v1/auth/phone/verification-codes`, {
    method: 'POST', headers, body: JSON.stringify({ phone: '13800000001', purpose: 'login' }),
  })
  if (!issued.ok && issued.status !== 429) throw new Error(`发放验证码失败：${JSON.stringify(issued.payload)}`)
  const login = await requestJson(`${apiBase}/api/v1/auth/phone/login`, {
    method: 'POST', headers, body: JSON.stringify({ phone: '13800000001', verification_code: '246810' }),
  })
  if (!login.ok) throw new Error(`登录失败：${JSON.stringify(login.payload)}`)
  await writeFile(tokenFile, login.payload.data.access_token)
  return login.payload.data
}

async function main() {
  await mkdir(framesDir, { recursive: true })
  await mkdir(shotsDir, { recursive: true })
  const userDataDir = await mkdtemp(join(tmpdir(), 'circle-e2e-'))
  const tokens = await issueLogin()

  const chrome = spawn(chromePath, [
    '--headless=new',
    `--remote-debugging-port=${debugPort}`,
    `--user-data-dir=${userDataDir}`,
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-extensions',
    '--hide-scrollbars',
    '--force-color-profile=srgb',
    '--window-size=430,932',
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
    await client.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 }, sessionId)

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
      format: 'jpeg', quality: 85, maxWidth: viewport.width * viewport.scale, maxHeight: viewport.height * viewport.scale, everyNthFrame: 1,
    }, sessionId)

    // 注入登录态与设备标识
    await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/join/index`, 2500)
    const injected = await evaluate(client, sessionId, `
      (() => {
        const auth = {
          accessToken: ${JSON.stringify(tokens.access_token)},
          refreshToken: ${JSON.stringify(tokens.refresh_token)},
          expiresAt: Date.now() + 3600 * 1000,
          user: ${JSON.stringify(tokens.user)},
        };
        localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: auth }));
        localStorage.setItem('task_mall_device_id', 'circle-e2e-local');
        return true;
      })()
    `)
    if (!injected) throw new Error('登录态写入失败')

    await step('口令入圈页加载', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/join/index`, 2500)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('口令入圈')`)
      assert(loaded, '入圈页未渲染')
      await screenshot(client, sessionId, '01-口令入圈页')
      await sleep(900)
    })

    await step('口令预览圈子信息', async () => {
      assert(await setInput(client, sessionId, '.code-input', 'CIRCLE2026'), '未找到口令输入框')
      await sleep(300)
      assert(await clickText(client, sessionId, '查询', '.query-btn'), '未找到查询按钮')
      const previewed = await waitFor(client, sessionId, `document.body.innerText.includes(${JSON.stringify(circleName)})`)
      assert(previewed, '口令预览未返回圈子')
      await scrollBy(client, sessionId, 500)
      await screenshot(client, sessionId, '02-口令预览')
      await sleep(700)
    })

    await step('进入圈子首页', async () => {
      assert(await clickText(client, sessionId, '直接进入圈子', 'uni-button, button'), '未找到进入圈子按钮')
      const entered = await waitFor(client, sessionId, `document.body.innerText.includes('圈子管理') && document.body.innerText.includes('圈公告')`, 25000)
      assert(entered, '未进入圈子首页')
      const stats = await evaluate(client, sessionId, `document.body.innerText`)
      assert(stats.includes('6'), '圈首页成员统计缺失')
      await screenshot(client, sessionId, '03-圈子首页')
      await sleep(1200)
    })

    await step('圈子首页滚动浏览动态与任务', async () => {
      await scrollBy(client, sessionId, 480)
      await sleep(800)
      await scrollBy(client, sessionId, 480)
      await screenshot(client, sessionId, '04-首页动态与任务')
      await sleep(1000)
    })

    await step('圈公告未读明细与一键提醒', async () => {
      await evaluate(client, sessionId, `window.scrollTo({ top: 0, behavior: 'auto' }); true`)
      await sleep(400)
      assert(await clickText(client, sessionId, '全部 ›', '.announce-more'), '未找到公告入口')
      const opened = await waitFor(client, sessionId, `document.body.innerText.includes('圈公告') && document.body.innerText.includes('模拟考')`)
      assert(opened, '公告页未加载')
      await screenshot(client, sessionId, '05A-圈公告历史')
      const readsOpened = await clickText(client, sessionId, '查看未读成员', 'uni-button, button')
      assert(readsOpened, '未找到未读成员入口')
      const readsLoaded = await waitFor(client, sessionId, `document.body.innerText.includes('已读 ') && !document.body.innerText.includes('加载中…')`, 20000)
      assert(readsLoaded, '未读成员明细未返回')
      const readsText = await evaluate(client, sessionId, 'document.body.innerText')
      assert(readsText.includes('未读'), '未读统计缺失')
      await screenshot(client, sessionId, '05B-公告未读成员')
      const reminded = await clickText(client, sessionId, '一键提醒', 'uni-button, button')
      assert(reminded, '未找到一键提醒按钮')
      const toastShown = await waitFor(client, sessionId, `document.body.innerText.includes('已提醒')`, 15000)
      assert(toastShown, '一键提醒未返回结果')
      await screenshot(client, sessionId, '05C-公告提醒已发送')
      await sleep(1200)
    })

    await step('圈动态列表与置顶/精华标识', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/posts/index`, 2400)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('本周模拟考安排与考场须知')`, 25000)
      assert(loaded, '圈动态列表未加载')
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('置顶'), '置顶标识缺失')
      assert(text.includes('精华'), '精华标识缺失')
      await screenshot(client, sessionId, '06-圈内动态列表')
      await sleep(900)
    })

    await step('动态点赞', async () => {
      const before = await evaluate(client, sessionId, `(() => {
        const node = [...document.querySelectorAll('uni-text, text')].find(item => item.textContent.trim().startsWith('赞 '));
        return node ? node.textContent.trim() : '';
      })()`)
      const clicked = await evaluate(client, sessionId, `(() => {
        const node = [...document.querySelectorAll('uni-text, text')].find(item => item.textContent.trim().startsWith('赞 '));
        if (!node) return false;
        node.click();
        return true;
      })()`)
      assert(clicked, '未找到点赞按钮')
      await sleep(1200)
      const after = await evaluate(client, sessionId, `(() => {
        const node = [...document.querySelectorAll('uni-text, text')].find(item => item.textContent.trim().startsWith('已赞 ') || item.textContent.trim().startsWith('赞 '));
        return node ? node.textContent.trim() : '';
      })()`)
      assert(after !== before && after.startsWith('已赞'), `点赞状态未更新（${before} -> ${after}）`)
      return { before, after }
    })

    await step('动态评论提交', async () => {
      const opened = await evaluate(client, sessionId, `(() => {
        const node = [...document.querySelectorAll('uni-text, text')].find(item => item.textContent.trim().startsWith('评论 '));
        if (!node) return false;
        node.click();
        return true;
      })()`)
      assert(opened, '未找到评论入口')
      const sheet = await waitFor(client, sessionId, `document.body.innerText.includes('友善评论，一起交流')`)
      assert(sheet, '评论面板未打开')
      assert(await setInput(client, sessionId, '.comment-input', '联调验证：打卡模板已收藏，感谢分享！'), '评论输入失败')
      await sleep(300)
      await screenshot(client, sessionId, '07-动态评论面板')
      assert(await clickText(client, sessionId, '发送', 'uni-button, button'), '未找到发送按钮')
      const posted = await waitFor(client, sessionId, `document.body.innerText.includes('联调验证：打卡模板已收藏') || document.body.innerText.includes('评论（')`)
      assert(posted, '评论未提交成功')
      await sleep(1000)
    })

    await step('取消置顶并重新置顶', async () => {
      assert(await clickText(client, sessionId, '关闭', 'uni-text, text'), '评论面板未关闭')
      await sleep(600)
      const unpinned = await clickWithinEventually(client, sessionId, '本周模拟考安排与考场须知', '取消置顶')
      assert(unpinned, '未找到取消置顶操作')
      await sleep(1200)
      const repinned = await clickWithinEventually(client, sessionId, '本周模拟考安排与考场须知', '置顶')
      assert(repinned, '未找到重新置顶操作')
      await sleep(1500)
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('置顶'), '重新置顶后标识丢失')
      await screenshot(client, sessionId, '08-置顶切换后')
    })

    await step('圈内任务广场', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/tasks/index`, 2400)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('圈内专属：完成一次学习打卡分享')`, 25000)
      assert(loaded, '圈内任务列表未加载')
      await screenshot(client, sessionId, '09-圈内任务')
      await scrollBy(client, sessionId, 300)
      await sleep(800)
    })

    await step('圈内课程列表', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/courses/index`, 2400)
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('课程'), '课程页未加载')
      await screenshot(client, sessionId, '10-圈内课程')
      await sleep(900)
    })

    await step('圈内资料列表', async () => {
      await evaluate(client, sessionId, `window.location.hash = '#/pages-circle/materials/index'; true`)
      await sleep(600)
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/materials/index`, 2200)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('考研英语真题合集')`, 25000)
      assert(loaded, '圈内资料未加载')
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('政治思维导图全科汇总'), '第二条资料缺失')
      await screenshot(client, sessionId, '11-圈内资料')
      await sleep(1000)
    })

    await step('圈成员列表', async () => {
      await evaluate(client, sessionId, `window.location.hash = '#/pages-circle/members/index'; true`)
      await sleep(500)
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/members/index`, 2200)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('一只橘座')`, 20000)
      assert(loaded, '圈成员列表未加载')
      await screenshot(client, sessionId, '12-圈成员列表')
      await sleep(900)
    })

    await step('圈主台概览与口令', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/mine/index`, 2400)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('圈主工作台')`, 25000)
      assert(loaded, '圈主工作台未加载')
      const text = await evaluate(client, sessionId, 'document.body.innerText')
      assert(text.includes('CIRCLE2026'), '入圈口令未展示')
      await screenshot(client, sessionId, '13-圈主工作台')
      await sleep(1000)
    })

    await step('圈主更新公告并保存', async () => {
      await scrollBy(client, sessionId, 420)
      const content = '【联调公告】本周模拟考调整为周六 20:30，答题卡请到圈资料下载，打卡任务同步延长一天。'
      assert(await waitFor(client, sessionId, `!!document.querySelector('.announce-input')`, 15000), '公告输入框未渲染')
      assert(await typeInto(client, sessionId, '.announce-input', content), '公告输入失败')
      const typed = await evaluate(client, sessionId, `document.querySelector('.announce-input')?.value || document.querySelector('.announce-input textarea')?.value || ''`)
      assert(typed.includes('20:30'), '公告输入未生效')
      assert(await clickText(client, sessionId, '保存公告', 'uni-button, button'), '未找到保存公告按钮')
      const savedToast = await waitFor(client, sessionId, `document.body.innerText.includes('公告已保存')`, 15000)
      assert(savedToast, '公告保存未返回成功提示')
      await screenshot(client, sessionId, '14-公告已更新')
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/home/index`, 2400)
      const saved = await waitFor(client, sessionId, `document.body.innerText.includes('本周模拟考调整为周六 20:30')`, 15000)
      assert(saved, '公告保存后未回显')
    })

    await step('成员禁言状态筛选', async () => {
      await evaluate(client, sessionId, `window.scrollTo({ top: 0, behavior: 'auto' }); true`)
      await sleep(400)
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/mine/index`, 2400)
      await waitFor(client, sessionId, `document.body.innerText.includes('圈主工作台')`, 20000)
      const filterClicked = await clickText(client, sessionId, '禁言中', '.filter-chip')
      assert(filterClicked, '未找到禁言筛选')
      const filtered = await waitFor(client, sessionId, `document.body.innerText.includes('阿澈')`, 20000)
      assert(filtered, '禁言筛选未返回阿澈')
      await screenshot(client, sessionId, '15-禁言成员筛选')
      await sleep(900)
    })

    await step('解除成员禁言', async () => {
      const opened = await clickWithinEventually(client, sessionId, '阿澈', '管理')
      assert(opened, '未找到成员管理入口')
      await sleep(900)
      const sheetClicked = await evaluate(client, sessionId, `
        (() => {
          const cells = [...document.querySelectorAll('uni-actionsheet .uni-actionsheet__cell, .uni-actionsheet__cell, uni-view')]
            .filter(node => node.textContent.trim() === '解除禁言');
          const node = cells[cells.length - 1];
          if (!node) return false;
          node.click();
          return true;
        })()
      `)
      assert(sheetClicked, '未找到解除禁言操作')
      const unmuted = await waitFor(client, sessionId, `document.body.innerText.includes('已解除禁言')`, 15000)
      assert(unmuted, '解除禁言未返回结果')
      await screenshot(client, sessionId, '16-已解除禁言')
      await sleep(600)
    })

    await step('再次禁言 1 天', async () => {
      await clickText(client, sessionId, '全部成员', '.filter-chip')
      await sleep(1500)
      const opened = await clickWithinEventually(client, sessionId, '阿澈', '管理')
      assert(opened, '未找到成员管理入口')
      await sleep(900)
      const sheetClicked = await evaluate(client, sessionId, `
        (() => {
          const cells = [...document.querySelectorAll('uni-actionsheet .uni-actionsheet__cell, .uni-actionsheet__cell, uni-view')]
            .filter(node => node.textContent.trim() === '禁言 1 天');
          const node = cells[cells.length - 1];
          if (!node) return false;
          node.click();
          return true;
        })()
      `)
      assert(sheetClicked, '未找到禁言操作')
      const muted = await waitFor(client, sessionId, `document.body.innerText.includes('禁言至')`, 15000)
      assert(muted, '禁言后状态未回显')
      await screenshot(client, sessionId, '17-禁言成功')
      await sleep(900)
    })

    await step('圈子消息聚合', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages/notifications/index?category=circle`, 2400)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('圈内新动态')`, 25000)
      assert(loaded, '圈子消息页未加载')
      await screenshot(client, sessionId, '18-圈子消息聚合')
      await sleep(1400)
    })

    await step('返回圈首页确认公告更新', async () => {
      await navigate(client, sessionId, `${baseUrl}/?circle-e2e=${Date.now()}#/pages-circle/home/index`, 2400)
      const loaded = await waitFor(client, sessionId, `document.body.innerText.includes('本周模拟考调整为周六 20:30')`, 20000)
      assert(loaded, '首页未展示最新公告')
      await screenshot(client, sessionId, '19-首页最新公告')
      await sleep(1500)
    })

    await client.send('Page.stopScreencast', {}, sessionId)
    await sleep(300)
  } finally {
    await writeFile(join(framesDir, 'manifest.json'), JSON.stringify(frameManifest))
    await writeFile(join(outputRoot, 'e2e-result.json'), JSON.stringify({ circle: circlePublicId, results }, null, 2))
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
