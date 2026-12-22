// 截取「校园门店与达人发布」设计稿的 8 个画面（design/最新设计稿/门店与达人发布.html）。
// 用法：node scripts/capture-store-talent-design.mjs
import { spawn } from 'node:child_process'
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

const root = resolve(import.meta.dirname, '..')
const html = join(root, 'design', '最新设计稿', '门店与达人发布.html')
const out = join(root, 'reports', 'latest-design-comparison', 'store-talent')
const chromePath = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
const debugPort = Number(process.env.STORE_TALENT_CDP_PORT || 9403)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

class CdpClient {
  constructor(url) {
    this.socket = new WebSocket(url)
    this.nextId = 1
    this.pending = new Map()
  }
  async connect() {
    await new Promise((res, rej) => {
      this.socket.addEventListener('open', res, { once: true })
      this.socket.addEventListener('error', rej, { once: true })
    })
    this.socket.addEventListener('message', (event) => {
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
    return new Promise((res, rej) => {
      this.pending.set(id, { resolve: res, reject: rej })
      this.socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }))
    })
  }
  close() {
    this.socket.close()
  }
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

async function main() {
  await mkdir(out, { recursive: true })
  const profileDir = await mkdtemp(join(tmpdir(), 'task-mall-store-talent-'))
  const chrome = spawn(chromePath, [
    '--headless=new', `--remote-debugging-port=${debugPort}`, `--user-data-dir=${profileDir}`,
    '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
  ], { stdio: 'ignore' })
  try {
    const version = await waitForChrome()
    const client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()
    const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
    const { sessionId } = await client.send('Target.attachToTarget', { targetId, flatten: true })
    await client.send('Page.enable', {}, sessionId)
    await client.send('Runtime.enable', {}, sessionId)
    await client.send('Emulation.setDeviceMetricsOverride', {
      width: 1540, height: 1200, deviceScaleFactor: 2, mobile: false, screenWidth: 1540, screenHeight: 1200,
    }, sessionId)
    await client.send('Page.navigate', { url: 'file:///' + html.replace(/\\/g, '/') }, sessionId)
    for (let i = 0; i < 100; i += 1) {
      const ready = await client.send('Runtime.evaluate', {
        expression: 'document.readyState + ":" + document.querySelectorAll("#screens section").length',
        returnByValue: true,
      }, sessionId)
      const value = ready.result.value || ''
      if (value.startsWith('complete:') && Number(value.split(':')[1]) >= 8) break
      await sleep(200)
    }
    await sleep(600)
    const boxes = await client.send('Runtime.evaluate', {
      expression: `[...document.querySelectorAll('#screens section')].map((node, i) => {
        const r = node.getBoundingClientRect();
        return { i: i + 1, x: r.x + window.scrollX, y: r.y + window.scrollY, width: r.width, height: r.height };
      })`,
      returnByValue: true,
    }, sessionId)
    const list = boxes.result.value || []
    if (list.length !== 8) throw new Error('设计稿画面数量异常：' + list.length)
    for (const box of list) {
      const { data } = await client.send('Page.captureScreenshot', {
        format: 'png', fromSurface: true, captureBeyondViewport: true,
        clip: { x: box.x, y: box.y, width: box.width, height: box.height, scale: 2 },
      }, sessionId)
      const file = join(out, 'design-' + String(box.i).padStart(2, '0') + '.png')
      await writeFile(file, Buffer.from(data, 'base64'))
      console.log('已生成', file, Math.round(box.width) + 'x' + Math.round(box.height))
    }
    client.close()
  } finally {
    chrome.kill()
    await sleep(400)
    await rm(profileDir, { recursive: true, force: true })
  }
}

main().then(() => console.log('设计稿截图完成：', out)).catch((error) => {
  console.error(error.stack || error.message)
  process.exitCode = 1
})
