import { spawn } from 'node:child_process'
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

/**
 * 圈子模块 33 屏设计核对实拍。
 * 用法：node scripts/capture-circle-shots.mjs
 * 输出：reports/latest-design-comparison/signed/circle-ui-<序号>.png
 * 前置：本地 API(8000) 与 H5(5173) 已启动，Chrome 可用。
 */

const root = resolve(import.meta.dirname, '..')
const outDir = join(root, 'reports', 'latest-design-comparison', 'signed')
const baseUrl = 'http://127.0.0.1:5173'
const apiBase = 'http://127.0.0.1:8000/api/v1'
const chromePath = process.env.CHROME_PATH
  || 'C:\\Users\\Administrator\\AppData\\Local\\ms-playwright\\chromium-1259\\chrome-win64\\chrome.exe'
const debugPort = 9337
const viewport = { width: 390, height: 844 }
const deviceId = 'circle-shot-2026'
const sleep = ms => new Promise(r => setTimeout(r, ms))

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
    return new Promise((res, rej) => {
      this.pending.set(id, { resolve: res, reject: rej })
      this.socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }))
    })
  }
  close() { this.socket.close() }
}

async function waitForChrome() {
  for (let i = 0; i < 120; i += 1) {
    try {
      const res = await fetch(`http://127.0.0.1:${debugPort}/json/version`)
      if (res.ok) return res.json()
    } catch { /* 等待启动 */ }
    await sleep(250)
  }
  throw new Error('无法连接用于截图的 Chromium。')
}

async function evaluate(client, sessionId, expression) {
  const result = await client.send('Runtime.evaluate', {
    expression, awaitPromise: true, returnByValue: true, userGesture: true,
  }, sessionId)
  if (result.exceptionDetails) {
    throw new Error(result.exceptionDetails.exception?.description || '页面脚本执行失败')
  }
  return result.result.value
}

async function createPage(client) {
  const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
  const { sessionId } = await client.send('Target.attachToTarget', { targetId, flatten: true })
  await client.send('Page.enable', {}, sessionId)
  await client.send('Runtime.enable', {}, sessionId)
  await client.send('Emulation.setDeviceMetricsOverride', {
    width: viewport.width, height: viewport.height,
    deviceScaleFactor: 1, mobile: true,
    screenWidth: viewport.width, screenHeight: viewport.height,
  }, sessionId)
  await client.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 }, sessionId)
  return { targetId, sessionId }
}

async function navigate(client, sessionId, route) {
  await client.send('Page.navigate', { url: 'about:blank' }, sessionId)
  await sleep(150)
  await client.send('Page.navigate', { url: `${baseUrl}/#/${route}` }, sessionId)
  for (let i = 0; i < 150; i += 1) {
    const ready = await evaluate(client, sessionId, 'document.readyState').catch(() => 'loading')
    if (ready === 'complete') break
    await sleep(100)
  }
  await sleep(1400)
}

async function waitFor(client, sessionId, expression, timeoutMs = 20000) {
  const deadline = Date.now() + timeoutMs
  while (Date.now() < deadline) {
    try {
      if (await evaluate(client, sessionId, expression)) return true
    } catch { /* 页面切换中 */ }
    await sleep(250)
  }
  return false
}

async function waitText(client, sessionId, text, timeoutMs = 20000) {
  return waitFor(client, sessionId, `document.body.innerText.includes(${JSON.stringify(text)})`, timeoutMs)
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

async function click(client, sessionId, selector) {
  const ok = await evaluate(client, sessionId, `
    (() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.click(); return true; })()
  `)
  if (ok) await sleep(700)
  return ok
}

async function clickByText(client, sessionId, text, contains = false) {
  const ok = await evaluate(client, sessionId, `
    (() => {
      const target = ${JSON.stringify(text)};
      const nodes = [...document.querySelectorAll('button, uni-button, uni-view, view, text, span')];
      const node = nodes.find(n => (n.textContent || '').trim() === target)
        || nodes.find(n => ${contains} && (n.textContent || '').trim().includes(target));
      if (!node) return false;
      node.click();
      return true;
    })()
  `)
  if (ok) await sleep(700)
  return ok
}

async function scrollTo(client, sessionId, selector) {
  const ok = await evaluate(client, sessionId, `
    (() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.scrollIntoView({ block: 'start' }); return true; })()
  `)
  if (ok) await sleep(600)
  return ok
}

async function shot(client, sessionId, index) {
  const { data } = await client.send('Page.captureScreenshot', { format: 'png', fromSurface: true }, sessionId)
  const file = join(outDir, `circle-ui-${index}.png`)
  await writeFile(file, Buffer.from(data, 'base64'))
  process.stdout.write(`截图 ${index} -> ${file}\n`)
}

function clientHeaders(token) {
  return {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-Client-Platform': 'h5-browser',
    'X-Device-Id': deviceId,
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  }
}

async function request(path, { method = 'GET', token, body } = {}) {
  const res = await fetch(apiBase + path, {
    method,
    headers: clientHeaders(token),
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  })
  const payload = await res.json().catch(() => null)
  return { ok: res.ok, status: res.status, payload }
}

async function login(phone) {
  const body = { phone, verification_code: '246810' }
  const direct = await request('/auth/phone/login', { method: 'POST', body })
  if (direct.ok) return direct.payload.data
  const issued = await request('/auth/phone/verification-codes', { method: 'POST', body: { phone, purpose: 'login' } })
  if (!issued.ok && issued.status === 429) {
    const wait = Math.min(65, Number(issued.payload?.details?.retry_after_seconds) || 65)
    process.stdout.write(`验证码限流，等待 ${wait}s…\n`)
    await sleep(wait * 1000)
    await request('/auth/phone/verification-codes', { method: 'POST', body: { phone, purpose: 'login' } })
  }
  const retried = await request('/auth/phone/login', { method: 'POST', body })
  if (!retried.ok) throw new Error(`登录失败 ${retried.status}: ${JSON.stringify(retried.payload)}`)
  return retried.payload.data
}

async function injectSession(client, sessionId, { tokens, user, campus, circle }) {
  const auth = {
    accessToken: tokens.access_token,
    refreshToken: tokens.refresh_token,
    expiresAt: Date.now() + 7200 * 1000,
    user,
  }
  const source = `
    try {
      localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: ${JSON.stringify(auth)} }));
      localStorage.setItem('task_mall_device_id', ${JSON.stringify(deviceId)});
      ${campus?.id ? `localStorage.setItem('task_mall_selected_campus', JSON.stringify({ type: 'object', data: ${JSON.stringify(campus)} }));` : ''}
      localStorage.setItem('task_mall_active_circle', JSON.stringify({ type: 'object', data: ${JSON.stringify(circle)} }));
    } catch (e) {}
  `
  await client.send('Page.addScriptToEvaluateOnNewDocument', { source }, sessionId)
}

async function main() {
  await mkdir(outDir, { recursive: true })
  const tokens = await login('13800000001')
  const me = await request('/me', { token: tokens.access_token })
  if (!me.ok) throw new Error('读取 /me 失败')
  const user = me.payload.data
  const campus = user.campus

  const joined = await request('/circles?scope=joined&page_size=20', { token: tokens.access_token })
  const circle = joined.payload?.data?.items?.find(item => item.name === '考研上岸自习室') || joined.payload?.data?.items?.[0]
  if (!circle) throw new Error('账号未加入任何圈子')
  const circleId = circle.id
  const circleDetail = await request(`/circles/${circleId}`, { token: tokens.access_token })
  const myRole = circleDetail.payload?.data?.my_role || 'member'
  const circleCtx = {
    id: circle.id, name: circle.name, cover_url: circle.cover_url, category: circle.category,
    access_mode: circle.access_mode, role: myRole, member_count: circle.member_count,
  }

  const home = await request(`/circles/${circleId}/home?learning_stats=1`, { token: tokens.access_token })
  const posts = await request(`/circles/${circleId}/posts?page=1&page_size=10`, { token: tokens.access_token })
  const courses = await request(`/circles/${circleId}/courses?page=1&page_size=20`, { token: tokens.access_token })
  const materials = await request(`/circles/${circleId}/materials?page=1&page_size=10`, { token: tokens.access_token })
  const postId = posts.payload?.data?.items?.[0]?.id
  const course = courses.payload?.data?.items?.find(item => item.enrollment) || courses.payload?.data?.items?.[0]
  const courseId = course?.id
  const enrollmentId = course?.enrollment?.id
  const materialId = materials.payload?.data?.items?.[0]?.id
  if (!postId || !courseId || !materialId) throw new Error('圈子示例数据不足，无法截图')

  const userDataDir = await mkdtemp(join(tmpdir(), 'circle-shots-'))
  const chrome = spawn(chromePath, [
    '--headless=new',
    `--remote-debugging-port=${debugPort}`,
    `--user-data-dir=${userDataDir}`,
    '--disable-gpu',
    '--disable-extensions',
    '--hide-scrollbars',
    '--no-first-run',
    '--no-default-browser-check',
    '--force-device-scale-factor=1',
    'about:blank',
  ], { stdio: 'ignore' })

  let client
  try {
    const version = await waitForChrome()
    client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()
    const page = await createPage(client)
    const sid = page.sessionId
    await injectSession(client, sid, { tokens, user, campus, circle: circleCtx })

    // 01 探索圈子
    await navigate(client, sid, 'pages/circles/index')
    await waitText(client, sid, '口令入圈')
    await shot(client, sid, 1)

    // 02 查询结果
    await setInput(client, sid, '.code-input', 'CIRCLE2026')
    await sleep(300)
    await click(client, sid, '.code-btn')
    await waitText(client, sid, circle.name)
    await sleep(600)
    await shot(client, sid, 2)

    // 03 发现圈子列表
    await navigate(client, sid, 'pages/circles/index')
    await waitText(client, sid, '发现圈子')
    await scrollTo(client, sid, '.cu-list')
    await shot(client, sid, 3)

    // 04 圈子首页
    await navigate(client, sid, 'pages-circle/home/index')
    await waitText(client, sid, '圈子管理')
    await shot(client, sid, 4)

    // 05 圈子动态
    await navigate(client, sid, 'pages-circle/posts/index')
    await waitText(client, sid, '发动态')
    await shot(client, sid, 5)

    // 06 发布动态
    await navigate(client, sid, `pages-circle/compose/index?circle_name=${encodeURIComponent(circle.name)}`)
    await waitText(client, sid, '发布')
    await shot(client, sid, 6)

    // 07 动态详情
    await navigate(client, sid, `pages-circle/post-detail/index?id=${postId}`)
    await waitText(client, sid, '评论')
    await waitFor(client, sid, `!document.body.innerText.includes('正在加载评论')`, 15000)
    await sleep(1000)
    await shot(client, sid, 7)

    // 08 评论互动
    await navigate(client, sid, 'pages-circle/posts/index')
    await waitText(client, sid, '发动态')
    await evaluate(client, sid, `
      (() => {
        const post = document.querySelector('.cu-post');
        const acts = post ? [...post.querySelectorAll('.cu-post-act')] : [];
        (acts[1] || acts[0])?.click();
        return true;
      })()
    `)
    await waitFor(client, sid, `!!document.querySelector('.sheet-mask')`, 15000)
    await sleep(900)
    await shot(client, sid, 8)

    // 09 动态管理
    await navigate(client, sid, 'pages-circle/posts/index')
    await waitText(client, sid, '发动态')
    await click(client, sid, '.post-action-trigger')
    await waitFor(client, sid, `!!document.querySelector('.post-overlay')`, 15000)
    await sleep(800)
    await shot(client, sid, 9)

    // 10 圈内任务
    await navigate(client, sid, 'pages-circle/tasks/index')
    await waitText(client, sid, '圈内任务')
    await waitFor(client, sid, `document.body.innerText.includes('已完成记录')`)
    await waitFor(client, sid, `!document.body.innerText.includes('正在加载打卡记录')`, 20000)
    await sleep(1500)
    await shot(client, sid, 10)

    // 11 学习打卡
    await navigate(client, sid, 'pages-circle/checkin/index')
    await waitText(client, sid, '学习打卡')
    await sleep(600)
    await shot(client, sid, 11)

    // 12 打卡成功
    const alreadyChecked = await evaluate(client, sid, `document.body.innerText.includes('打卡成功！')`)
    let checkedIn = alreadyChecked
    for (let attempt = 1; attempt <= 3 && !checkedIn; attempt += 1) {
      await setInput(client, sid, '.field-textarea', '今天完成了高数第七章的复习，整理了错题并做了 20 道巩固练习题，接下来计划复习英语阅读真题。')
      await sleep(400)
      await click(client, sid, '.submit-btn')
      checkedIn = await waitText(client, sid, '打卡成功！', 20000)
      if (!checkedIn) {
        process.stdout.write(`打卡提交被限流，等待后重试（${attempt}/3）\n`)
        await clickByText(client, sid, '我知道了')
        await sleep(70000)
        await navigate(client, sid, 'pages-circle/checkin/index')
        await waitText(client, sid, '学习打卡')
        checkedIn = await evaluate(client, sid, `document.body.innerText.includes('打卡成功！')`)
      }
    }
    await sleep(800)
    await shot(client, sid, 12)

    // 13 圈内课程
    await navigate(client, sid, 'pages-circle/courses/index')
    await waitText(client, sid, '课程')
    await shot(client, sid, 13)

    // 14 课程详情
    await navigate(client, sid, `pages-circle/course-detail/index?id=${courseId}`)
    await waitText(client, sid, '课程')
    await sleep(900)
    await shot(client, sid, 14)

    // 15 课程学习
    if (enrollmentId) {
      await navigate(client, sid, `pages-circle/course-learn/index?enrollment=${enrollmentId}&course=${courseId}`)
      await waitText(client, sid, '课程')
      await sleep(1200)
      await shot(client, sid, 15)
    }

    // 16 圈内资料
    await navigate(client, sid, 'pages-circle/materials/index')
    await waitText(client, sid, '圈内资料')
    await shot(client, sid, 16)

    // 17 资料详情
    await navigate(client, sid, `pages-circle/material-detail/index?id=${materialId}`)
    await waitText(client, sid, '资料')
    await sleep(900)
    await shot(client, sid, 17)

    // 18 投喂资料
    await navigate(client, sid, 'pages-circle/material-post/index')
    await waitText(client, sid, '投喂资料')
    await shot(client, sid, 18)

    // 19 圈内考试（先完成考试流程，保证列表显示已通过与历史成绩）
    // 20/21 在线考试与考试结果：完成学习资料 → 开考 → 交卷
    let attemptId = ''
    try {
      const list = await request('/exam/requirements?history=1', { token: tokens.access_token })
      const requirement = list.payload?.data?.items?.find(item => item.history?.length) || list.payload?.data?.items?.[0]
      if (requirement?.id) {
        let detail = await request(`/exam/requirements/${requirement.id}`, { token: tokens.access_token })
        if (!detail.payload?.data?.can_start) {
          for (const material of detail.payload?.data?.materials || []) {
            await request(`/exam/materials/${material.id}/progress`, {
              method: 'PUT', token: tokens.access_token,
              body: {
                position_seconds: material.duration_seconds || 1,
                duration_seconds: material.duration_seconds || 1,
                scroll_percent: 100,
                dwell_seconds: material.duration_seconds || 1,
              },
            })
          }
          detail = await request(`/exam/requirements/${requirement.id}`, { token: tokens.access_token })
        }
        if (detail.payload?.data?.can_start) {
          const started = await request(`/exam/requirements/${requirement.id}/attempts`, { method: 'POST', token: tokens.access_token, body: {} })
          const paper = started.payload?.data
          attemptId = paper?.attempt_id || ''
          if (attemptId) {
            await navigate(client, sid, `pages-exam/exam?attempt=${attemptId}&from=circle`)
            await waitText(client, sid, '倒计时', 20000)
            await sleep(1000)
            await shot(client, sid, 20)
            const answers = {}
            for (const question of paper.questions || []) {
              answers[question.id] = question.options?.[0]?.key || 'T'
            }
            await request(`/exam/attempts/${attemptId}/submit`, { method: 'POST', token: tokens.access_token, body: { answers } })
            await navigate(client, sid, `pages-exam/result?attempt=${attemptId}&requirement=${requirement.id}&from=circle`)
            await waitText(client, sid, '本次考试得分', 20000)
            await sleep(900)
            await shot(client, sid, 21)
          }
        }
      }
    } catch (error) {
      process.stdout.write(`考试截图跳过：${error.message}\n`)
    }

    // 19 圈内考试（此时应显示已通过与历史成绩）
    await navigate(client, sid, 'pages-exam/index?from=circle')
    await waitText(client, sid, '圈内考试')
    await waitText(client, sid, '历史成绩')
    await sleep(1000)
    await shot(client, sid, 19)

    // 22 圈公告
    await navigate(client, sid, 'pages-circle/announcements/index')
    await waitText(client, sid, '圈公告')
    await waitText(client, sid, '最新公告')
    await sleep(700)
    await shot(client, sid, 22)

    // 23 公告已读
    await clickByText(client, sid, '查看已读与未读', true)
    await waitText(client, sid, '公告已读', 20000)
    await sleep(900)
    await shot(client, sid, 23)

    // 24 发布公告
    await navigate(client, sid, 'pages-circle/mine/index?section=publish')
    await waitText(client, sid, '发布公告')
    await shot(client, sid, 24)

    // 25 圈成员
    await navigate(client, sid, 'pages-circle/members/index')
    await waitText(client, sid, '圈成员')
    await shot(client, sid, 25)

    // 26 成员管理
    await navigate(client, sid, 'pages-circle/mine/index?section=members')
    await waitText(client, sid, '成员管理')
    await sleep(900)
    await shot(client, sid, 26)

    // 27 成员操作（优先普通成员，展示禁言/设为管理员/移出）
    const memberActionClicked = await evaluate(client, sid, `
      (() => {
        const items = [...document.querySelectorAll('.member-item')];
        const target = items.find(item => {
          const role = (item.querySelector('.member-role')?.textContent || '').trim();
          return item.querySelector('.member-action') && !role.includes('圈主') && !role.includes('管理员');
        });
        (target || items.find(item => item.querySelector('.member-action')))?.querySelector('.member-action')?.click();
        return Boolean(target);
      })()
    `)
    if (!memberActionClicked) process.stdout.write('未找到普通成员的「管理」按钮，沿用首位可操作成员。\n')
    await waitFor(client, sid, `!!document.querySelector('.member-sheet')`, 15000)
    await sleep(700)
    await shot(client, sid, 27)

    // 28 圈主工作台
    await navigate(client, sid, 'pages-circle/mine/index')
    await waitText(client, sid, '圈主工作台')
    await shot(client, sid, 28)

    // 29 圈子管理
    await navigate(client, sid, 'pages-circle/settings/index')
    await waitText(client, sid, '圈子管理')
    await waitFor(client, sid, `!document.body.innerText.includes('未命名圈子') && !document.body.innerText.includes('仅圈主可以修改圈子设置')`, 20000)
    await sleep(1200)
    await shot(client, sid, 29)

    // 30 邀请海报
    await navigate(client, sid, 'pages-circle/invite/index')
    await waitText(client, sid, '邀请')
    await sleep(900)
    await shot(client, sid, 30)

    // 31 消息中心
    await navigate(client, sid, 'pages/notifications/index?category=circle')
    await waitText(client, sid, '消息中心')
    await shot(client, sid, 31)

    // 32 消息设置
    await click(client, sid, '.open-alerts')
    await waitText(client, sid, '消息设置', 15000)
    await sleep(700)
    await shot(client, sid, 32)

    // 33 我的圈子（普通成员视角）
    try {
      const memberTokens = await login('13800000005')
      const memberMe = await request('/me', { token: memberTokens.access_token })
      const memberCircle = await request('/circles?scope=joined&page_size=20', { token: memberTokens.access_token })
      const joinedCircle = memberCircle.payload?.data?.items?.find(item => item.id === circleId)
      if (joinedCircle) {
        const memberDetail = await request(`/circles/${circleId}`, { token: memberTokens.access_token })
        const memberRole = memberDetail.payload?.data?.my_role || 'member'
        const memberPage = await createPage(client)
        await injectSession(client, memberPage.sessionId, {
          tokens: memberTokens,
          user: memberMe.payload.data,
          campus: memberMe.payload.data?.campus,
          circle: {
            id: joinedCircle.id, name: joinedCircle.name, cover_url: joinedCircle.cover_url,
            category: joinedCircle.category, access_mode: joinedCircle.access_mode,
            role: memberRole, member_count: joinedCircle.member_count,
          },
        })
        await navigate(client, memberPage.sessionId, 'pages-circle/mine/index')
        await waitText(client, memberPage.sessionId, '我的圈子')
        await sleep(900)
        await shot(client, memberPage.sessionId, 33)
      } else {
        process.stdout.write('成员账号未加入该圈子，跳过第 33 屏。\n')
      }
    } catch (error) {
      process.stdout.write(`第 33 屏跳过：${error.message}\n`)
    }

    process.stdout.write('圈子截图完成。\n')
  } finally {
    try { client?.close() } catch { /* ignore */ }
    chrome.kill()
    await sleep(400)
    await rm(userDataDir, { recursive: true, force: true }).catch(() => {})
  }
}

main().catch(error => {
  process.stderr.write(`${error.stack || error.message}\n`)
  process.exitCode = 1
})
