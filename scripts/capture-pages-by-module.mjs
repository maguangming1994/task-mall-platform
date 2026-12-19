import { spawn } from 'node:child_process'
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

/**
 * 按模块批量截取前端页面。
 * 用法：
 *   node scripts/capture-pages-by-module.mjs             # 默认截用户端
 *   SHOT_SCOPE=user node scripts/capture-pages-by-module.mjs
 *   SHOT_SCOPE=admin node scripts/capture-pages-by-module.mjs
 * 输出：design/ui/页面截图/<端>/<模块>/<序号>-<页面名>.png
 */

const root = resolve(import.meta.dirname, '..')
const outputRoot = join(root, 'design', 'ui', '页面截图')
const chromePath = process.env.CHROME_PATH
  || 'C:\\Users\\Administrator\\AppData\\Local\\ms-playwright\\chromium-1259\\chrome-win64\\chrome.exe'
const debugPort = 9334
const scope = process.env.SHOT_SCOPE || 'user'
const USER_BASE = 'http://127.0.0.1:5173/'
const ADMIN_BASE = 'http://127.0.0.1:5174/'
const DEVICE_ID = 'shot-device-2026'

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

class CdpClient {
  constructor(url) {
    this.socket = new WebSocket(url)
    this.nextId = 1
    this.pending = new Map()
    this.listeners = []
  }

  async connect() {
    await new Promise((res, rej) => {
      this.socket.addEventListener('open', res, { once: true })
      this.socket.addEventListener('error', rej, { once: true })
    })
    this.socket.addEventListener('message', (event) => {
      const message = JSON.parse(event.data)
      if (!message.id) {
        for (const listener of this.listeners) listener(message)
        return
      }
      const pending = this.pending.get(message.id)
      if (!pending) return
      this.pending.delete(message.id)
      if (message.error) pending.reject(new Error(message.error.message))
      else pending.resolve(message.result)
    })
  }

  onEvent(handler) {
    this.listeners.push(handler)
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

async function evaluate(client, sessionId, expression) {
  const result = await client.send('Runtime.evaluate', {
    expression, awaitPromise: true, returnByValue: true, userGesture: true,
  }, sessionId)
  if (result.exceptionDetails) {
    throw new Error(result.exceptionDetails.exception?.description || '页面脚本执行失败')
  }
  return result.result.value
}

async function createPage(client, url, viewport) {
  const { targetId } = await client.send('Target.createTarget', { url: 'about:blank' })
  const { sessionId } = await client.send('Target.attachToTarget', { targetId, flatten: true })
  await client.send('Page.enable', {}, sessionId)
  await client.send('Runtime.enable', {}, sessionId)
  await client.send('Network.enable', {}, sessionId)
  await client.send('Emulation.setDeviceMetricsOverride', {
    width: viewport.width,
    height: viewport.height,
    deviceScaleFactor: viewport.scale ?? 1,
    mobile: viewport.mobile ?? false,
    screenWidth: viewport.width,
    screenHeight: viewport.height,
  }, sessionId)
  client.network ??= new Map()
  client.network.set(sessionId, { inflight: new Set(), lastAt: Date.now() })
  await navigate(client, sessionId, url)
  return { targetId, sessionId }
}

async function navigate(client, sessionId, url, waitMs = 1200) {
  await client.send('Page.navigate', { url }, sessionId)
  for (let i = 0; i < 120; i += 1) {
    const ready = await evaluate(client, sessionId, 'document.readyState').catch(() => 'loading')
    if (ready === 'complete') break
    await sleep(100)
  }
  await sleep(waitMs)
}

/** 关闭弹窗/遮罩，避免挡住页面内容 */
async function dismissOverlays(client, sessionId) {
  await evaluate(client, sessionId, `
    (() => {
      // 优先关闭选校半屏，避免遮挡页面主体
      const campusClose = document.querySelector('.campus-close, .campus-mask-backdrop');
      if (campusClose) campusClose.click();
      const texts = ['先浏览', '我知道了', '取消', '稍后再说', '以后再说', '关闭'];
      for (const t of texts) {
        const node = [...document.querySelectorAll('button, .uni-modal__btn, view, span')]
          .find(n => n.textContent && n.textContent.trim() === t);
        if (node) { node.click(); break; }
      }
      document.querySelectorAll('.uni-toast, .ant-message, .ant-notification').forEach(n => n.remove());
      window.scrollTo(0, 0);
      return true;
    })()
  `).catch(() => undefined)
  await sleep(200)
}

async function screenshot(client, sessionId, path, viewport) {
  const { contentSize } = await client.send('Page.getLayoutMetrics', {}, sessionId)
  const width = Math.max(viewport.width, Math.ceil(contentSize.width))
  const height = Math.min(5000, Math.max(viewport.height, Math.ceil(contentSize.height)))
  const { data } = await client.send('Page.captureScreenshot', {
    format: 'png',
    fromSurface: true,
    captureBeyondViewport: true,
    clip: { x: 0, y: 0, width, height, scale: 1 },
  }, sessionId)
  await writeFile(path, Buffer.from(data, 'base64'))
}

/** 等待页面渲染稳定：正文有内容、接口请求已落地、且不再处于同步/加载态 */
async function waitForStable(client, sessionId, timeoutMs = 20000) {
  await sleep(1200)
  const deadline = Date.now() + timeoutMs
  let last = ''
  let stableRounds = 0
  while (Date.now() < deadline) {
    const snapshot = await evaluate(client, sessionId, `
      (() => {
        const body = document.querySelector('uni-page-body') || document.body;
        const text = (body?.innerText || '').replace(/\\s+/g, ' ').trim();
        return { len: text.length, text: text.slice(0, 300), loading: /正在同步|加载中|正在加载|请稍候/.test(text) };
      })()
    `).catch(() => ({ len: 0, text: '', loading: true }))
    const net = client.network?.get(sessionId)
    const idle = !net || (net.inflight.size === 0 && Date.now() - net.lastAt > 700)
    const ready = snapshot.len > 20 && !snapshot.loading && idle
    if (ready && snapshot.text === last) stableRounds += 1
    else stableRounds = 0
    last = snapshot.text
    if (ready && stableRounds >= 2) break
    await sleep(300)
  }
  // 等图片（任务封面、商品图）加载完，避免长图里出现空白占位
  await evaluate(client, sessionId, `
    (async () => {
      const imgs = [...document.querySelectorAll('img')].filter((i) => i.src && !i.complete);
      await Promise.race([
        Promise.all(imgs.map((i) => new Promise((res) => {
          i.addEventListener('load', res, { once: true });
          i.addEventListener('error', res, { once: true });
        }))),
        new Promise((res) => setTimeout(res, 2500)),
      ]);
      return true;
    })()
  `).catch(() => undefined)
  await sleep(350)
}

async function pageState(client, sessionId) {
  return evaluate(client, sessionId, `
    (() => {
      const body = document.querySelector('uni-page-body') || document.body;
      const text = (body?.innerText || '').slice(0, 400);
      return {
        text,
        empty: !(body?.innerText || '').trim(),
        failed: /加载失败|请求失败|网络异常|页面不存在|Internal Server Error/.test(text),
      };
    })()
  `).catch(() => ({ text: '', empty: true, failed: false }))
}

async function clickBySelector(client, sessionId, selector) {
  const ok = await evaluate(client, sessionId, `
    (() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.click(); return true })()
  `).catch(() => false)
  if (ok) await sleep(700)
  return ok
}

async function clickByText(client, sessionId, text) {
  const ok = await evaluate(client, sessionId, `
    (() => {
      const target = ${JSON.stringify(text)};
      const el = [...document.querySelectorAll('button, uni-button, view, text')]
        .find((n) => (n.textContent || '').trim() === target);
      if (!el) return false;
      el.click();
      return true;
    })()
  `).catch(() => false)
  if (ok) await sleep(700)
  return ok
}

async function fillLoginInputs(client, sessionId, values) {
  return evaluate(client, sessionId, `
    (() => {
      const inputs = [...document.querySelectorAll('input.input, input[placeholder]')];
      const values = ${JSON.stringify(values)};
      values.forEach((v, i) => {
        const el = inputs[i];
        if (!el) return;
        const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
        setter.call(el, v);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
      });
      return inputs.length;
    })()
  `).catch(() => 0)
}

/**
 * 走真实登录页登录：让 App 自己写登录态，避免手工注入 storage 被启动校验清掉。
 */
async function loginViaUi(client, sessionId) {
  await navigate(client, sessionId, `${USER_BASE}#/pages/login/index`, 1800)
  await dismissOverlays(client, sessionId)
  await clickBySelector(client, sessionId, '.login-agree')
  await fillLoginInputs(client, sessionId, ['13800000001'])
  const sent = await clickBySelector(client, sessionId, '.code-button')
  if (!sent) await clickByText(client, sessionId, '获取验证码')
  await sleep(1600)
  await fillLoginInputs(client, sessionId, ['13800000001', '246810'])
  const submitted = await clickBySelector(client, sessionId, '.btn-phone-submit')
  if (!submitted) await clickByText(client, sessionId, '手机号登录')
  await sleep(3500)
  const result = await evaluate(client, sessionId, `
    (() => {
      const raw = localStorage.getItem('task_mall_auth');
      if (!raw) return { ok: false };
      const parsed = JSON.parse(raw);
      const data = parsed && parsed.data ? parsed.data : parsed;
      return { ok: Boolean(data && data.accessToken), phone: data?.user?.phone_masked || null };
    })()
  `).catch(() => ({ ok: false }))
  return result
}

async function seedCampusSelection(client, sessionId) {
  return evaluate(client, sessionId, `
    (async () => {
      const raw = localStorage.getItem('task_mall_auth');
      const parsed = raw ? JSON.parse(raw) : null;
      const token = parsed?.data?.accessToken || parsed?.accessToken || '';
      const res = await fetch('/api/v1/campuses?limit=1', {
        headers: { Accept: 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) },
      });
      const payload = await res.json().catch(() => null);
      const campus = payload?.data?.items?.[0] || null;
      if (campus?.id) localStorage.setItem('task_mall_selected_campus', JSON.stringify({ type: 'object', data: campus }));
      return campus?.name || null;
    })()
  `).catch(() => null)
}

async function establishUserSession(client, sessionId) {
  // 优先走真实登录页，让 App 自己持久化会话
  const ui = await loginViaUi(client, sessionId)
  if (ui?.ok) {
    const campus = await seedCampusSelection(client, sessionId)
    return { ok: true, viaUi: true, campus, phone: ui.phone }
  }
  // 兜底：复用缓存 token
  const cached = await readCachedToken()
  if (cached?.accessToken) {
    const reused = await evaluate(client, sessionId, `
      (async () => {
        const token = ${JSON.stringify(cached.accessToken)};
        const res = await fetch('/api/v1/me', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } });
        if (!res.ok) return { ok: false, code: res.status };
        const payload = await res.json();
        const user = payload?.data?.user || payload?.data || null;
        const auth = { accessToken: token, refreshToken: ${JSON.stringify(cached.refreshToken || '')}, expiresAt: Date.now() + 3600000, user };
        localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: auth }));
        localStorage.setItem('task_mall_device_id', ${JSON.stringify(DEVICE_ID)});
        const cRes = await fetch('/api/v1/campuses?limit=1', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } });
        const cPayload = await cRes.json();
        const campus = cPayload?.data?.items?.[0] || user?.campus || null;
        if (campus?.id) localStorage.setItem('task_mall_selected_campus', JSON.stringify({ type: 'object', data: campus }));
        return { ok: true, campus: campus?.name || null, reused: true };
      })()
    `)
    if (reused?.ok) return reused
  }

  for (let attempt = 1; attempt <= 3; attempt += 1) {
    const result = await evaluate(client, sessionId, `
      (async () => {
        const headers = {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Client-Platform': 'h5-browser',
          'X-Device-Id': ${JSON.stringify(DEVICE_ID)},
        };
        const codeRes = await fetch('/api/v1/auth/phone/verification-codes', {
          method: 'POST', headers,
          body: JSON.stringify({ phone: '13800000001', purpose: 'login' }),
        });
        const loginRes = await fetch('/api/v1/auth/phone/login', {
          method: 'POST', headers,
          body: JSON.stringify({ phone: '13800000001', verification_code: '246810' }),
        });
        const payload = await loginRes.json().catch(() => null);
        if (!loginRes.ok) return { ok: false, status: loginRes.status, codeStatus: codeRes.status, payload };
        const t = payload.data;
        const auth = {
          accessToken: t.access_token,
          refreshToken: t.refresh_token,
          expiresAt: Date.now() + (t.expires_in || 7200) * 1000,
          user: t.user,
        };
        localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: auth }));
        localStorage.setItem('task_mall_device_id', ${JSON.stringify(DEVICE_ID)});

        // 预置已选学校，避免首页冷启动自动弹出选校半屏遮挡内容
        const cRes = await fetch('/api/v1/campuses?limit=1', {
          headers: { Accept: 'application/json', Authorization: 'Bearer ' + t.access_token },
        });
        const cPayload = await cRes.json();
        const campus = cPayload?.data?.items?.[0] || t.user?.campus || null;
        if (campus?.id) {
          localStorage.setItem('task_mall_selected_campus', JSON.stringify({ type: 'object', data: campus }));
        }
        return { ok: true, campus: campus?.name || null, accessToken: t.access_token, refreshToken: t.refresh_token };
      })()
    `)
    if (result?.ok) {
      await writeCachedToken({ accessToken: result.accessToken, refreshToken: result.refreshToken })
      return result
    }
    // 422 通常是验证码限流，等待后重试
    if (result?.status === 422 || result?.codeStatus === 422) {
      process.stdout.write(`登录被限流，${65} 秒后重试（第 ${attempt} 次）…\n`)
      await sleep(65000)
      continue
    }
    throw new Error(`用户端登录失败：${JSON.stringify(result?.payload)}`)
  }
  throw new Error('用户端登录失败：多次重试后仍被限流')
}

const tokenCacheFile = join(tmpdir(), 'task-mall-shot-token.json')

async function readCachedToken() {
  try {
    const { readFile } = await import('node:fs/promises')
    return JSON.parse(await readFile(tokenCacheFile, 'utf8'))
  } catch {
    return null
  }
}

async function writeCachedToken(value) {
  await writeFile(tokenCacheFile, JSON.stringify(value), 'utf8')
}

/** 用登录态请求接口，取详情页需要的示例 ID */
async function resolveIds(client, sessionId) {
  return evaluate(client, sessionId, `
    (async () => {
      const raw = localStorage.getItem('task_mall_auth');
      const token = raw ? (JSON.parse(raw).data?.accessToken || '') : '';
      const headers = {
        Accept: 'application/json',
        'X-Client-Platform': 'h5-browser',
        'X-Device-Id': ${JSON.stringify(DEVICE_ID)},
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
      };
      const pick = async (path) => {
        try {
          const res = await fetch('/api/v1' + path, { headers });
          if (!res.ok) return null;
          const payload = await res.json();
          return payload?.data?.items?.[0]?.id || payload?.data?.id || null;
        } catch { return null; }
      };
      const [taskId, productId, postId, activityId, circleId, materialId, courseId, secondHandId, orderId, claimId] =
        await Promise.all([
          pick('/tasks'), pick('/products'), pick('/community/posts'), pick('/community/activities'),
          pick('/circles'), pick('/materials'), pick('/courses'), pick('/second-hand/items'), pick('/orders'),
          pick('/task-claims'),
        ]);
      return { taskId, productId, postId, activityId, circleId, materialId, courseId, secondHandId, orderId, claimId };
    })()
  `)
}

/** 读取本地演示装修方案 ID（由 LocalScreenshotDemoSeeder 写入），用于打开通用 DIY 页面 */
async function decorationSchemeId() {
  try {
    const raw = await readFile(join(root, 'apps', 'api', 'storage', 'app', 'local-screenshot', 'decoration-scheme-id.txt'), 'utf8')
    return raw.trim() || null
  } catch {
    return null
  }
}

/** 用户端页面清单：按模块分组 */
const USER_MODULES = [
  { label: '01-首页与导航', pages: [
    ['首页', 'pages/index/index'],
    ['发现', 'pages/discover/index'],
    ['搜索', 'pages/search/index'],
    ['消息', 'pages/message/index'],
    ['自定义页面', 'pages/decoration/index?id={decorationId}', 'decorationId'],
  ] },
  { label: '02-任务与签到', pages: [
    ['任务大厅', 'pages/tasks/index'],
    ['任务详情', 'pages/task-detail/index?id={taskId}', 'taskId'],
    ['任务领取', 'pages/task-claim/index?id={claimId}', 'claimId'],
    ['每日签到', 'pages/check-in/index'],
    ['幸运大转盘', 'pages/lottery/index'],
  ] },
  { label: '03-商城购物', pages: [
    ['商品列表', 'pages/products/index'],
    ['商品详情', 'pages/product-detail/index?id={productId}', 'productId'],
    ['购物车', 'pages/cart/index'],
    ['确认订单', 'pages/checkout/index'],
    ['我的订单', 'pages/orders/index'],
    ['订单详情', 'pages/order-detail/index?id={orderId}', 'orderId'],
    ['售后服务', 'pages/after-sales/index'],
    ['申请售后', 'pages/after-sale-apply/index?orderId={orderId}', 'orderId'],
    ['优惠券', 'pages/coupons/index'],
    ['领券中心', 'pages/coupon-center/index'],
    ['收货地址', 'pages/addresses/index'],
  ] },
  { label: '04-校园社区', pages: [
    ['社区首页', 'pages/community/index'],
    ['帖子详情', 'pages/community-detail/index?id={postId}', 'postId'],
    ['发布动态', 'pages/community-compose/index'],
    ['校园组团大厅', 'pages/community-activities/index'],
    ['组团详情', 'pages/community-activity-detail/index?id={activityId}', 'activityId'],
    ['社区广告', 'pages/community-ad/index'],
    ['圈子广场', 'pages/circles/index'],
    ['圈子详情', 'pages/circles-detail/index?id={circleId}', 'circleId'],
  ] },
  { label: '05-校园圈子', pages: [
    ['圈子主页', 'pages-circle/home/index'],
    ['圈子动态', 'pages-circle/posts/index'],
    ['圈子任务', 'pages-circle/tasks/index'],
    ['圈子课程', 'pages-circle/courses/index'],
    ['圈子资料', 'pages-circle/materials/index'],
    ['圈子公告', 'pages-circle/announcements/index'],
    ['圈子成员', 'pages-circle/members/index'],
    ['圈子设置', 'pages-circle/settings/index'],
    ['加入圈子', 'pages-circle/join/index'],
  ] },
  { label: '06-个人中心与资产', pages: [
    ['我的', 'pages/account/index'],
    ['收藏与足迹', 'pages/user-activity/index'],
    ['我的资产', 'pages/assets/index'],
    ['余额充值', 'pages/wallet-recharge/index'],
    ['提现', 'pages/withdraw/index'],
    ['银行卡', 'pages/bank-cards/index'],
    ['实名认证', 'pages/identity-verification/index'],
    ['账号与安全', 'pages/account-security/index'],
    ['隐私与账号', 'pages/privacy/index'],
    ['关注与粉丝', 'pages/follows/index'],
    ['消息通知', 'pages/notifications/index'],
  ] },
  { label: '07-资料与课程', pages: [
    ['资料库', 'pages/material/index'],
    ['资料详情', 'pages/material-detail/index?id={materialId}', 'materialId'],
    ['发布资料', 'pages/material-post/index'],
    ['求资料', 'pages/material-request/index'],
    ['我的下载', 'pages/material-fetches/index'],
    ['课程列表', 'pages-course/index'],
    ['课程详情', 'pages-course/detail?id={courseId}', 'courseId'],
    ['课程包', 'pages-course/packages'],
    ['课程目录', 'pages-course/catalog'],
    ['我的课程', 'pages-course/my'],
  ] },
  { label: '08-二手闲置', pages: [
    ['闲置首页', 'pages/second-hand/index'],
    ['闲置详情', 'pages/second-hand-detail/index?id={secondHandId}', 'secondHandId'],
    ['发布闲置', 'pages/second-hand-publish/index'],
    ['我的闲置', 'pages/second-hand-my/index'],
    ['闲置订单', 'pages/second-hand-orders/index'],
  ] },
  { label: '09-地推推广', pages: [
    ['地推中心', 'pages/push-center/index'],
    ['地推团队广场', 'pages/push-teams/index'],
    ['我的地推团队', 'pages/push-my-team/index'],
    ['推广任务', 'pages/push-tasks/index'],
    ['我的推广位', 'pages/push-positions/index'],
    ['地推收益', 'pages/push-earnings/index'],
  ] },
  { label: '10-快递代取', pages: [
    ['快递代取', 'pages-express/index'],
    ['骑手大厅', 'pages-express/runner-hall'],
    ['骑手中心', 'pages-express/runner-center'],
    ['发布代取', 'pages-express/create'],
  ] },
  { label: '11-AI实验室', pages: [
    ['AI 首页', 'pages-ai-lab/index'],
    ['AI 文案', 'pages-ai-lab/copy'],
    ['AI 图片', 'pages-ai-lab/image'],
    ['AI 视频', 'pages-ai-lab/video'],
    ['AI 任务', 'pages-ai-lab/tasks'],
    ['AI 创作点', 'pages-ai-lab/credits'],
  ] },
  { label: '12-达人中心', pages: [
    ['达人中心', 'pages-talent/hub'],
    ['达人入驻', 'pages-talent/apply'],
    ['达人主页', 'pages-talent/center'],
    ['达人任务', 'pages-talent/tasks'],
    ['成长进度', 'pages-talent/progress'],
    ['平台账号', 'pages-talent/accounts'],
  ] },
  { label: '13-校园服务', pages: [
    ['校园校历', 'pages/campus-calendar/index'],
    ['校园拼车', 'pages/carpool/index'],
    ['发布拼车', 'pages/carpool-publish/index'],
    ['骑手认证', 'pages/rider-verification/index'],
    ['帮助与反馈', 'pages/support/index'],
    ['消息会话', 'pages/chat/index'],
    ['消息详情', 'pages/chat-detail/index'],
  ] },
  { label: '14-登录与协议', pages: [
    ['登录页', 'pages/login/index'],
    ['用户协议', 'pages/legal/index?key=user_agreement'],
  ] },
]

/** 管理后台页面清单：按模块分组 */
const ADMIN_MODULES = [
  { label: '01-店长工作台', pages: [['店长工作台', '/manager']] },
  { label: '02-工作台', pages: [['工作台', '/workbench'], ['应用中心', '/apps']] },
  { label: '03-用户中心', pages: [['用户管理', '/users'], ['实名审核', '/users/identity-review']] },
  { label: '04-任务中心', pages: [
    ['审核中心', '/reviews'], ['任务审核', '/tasks/audit'], ['任务发布审核', '/tasks/publish-approvals'],
    ['达人发布人审核', '/tasks/talent-publishers'], ['任务管理', '/tasks/list'], ['任务模板中心', '/tasks/templates'],
    ['任务发布配置', '/tasks/publish-options'], ['培训考核', '/exam'],
  ] },
  { label: '05-商城中心', pages: [
    ['商品管理', '/mall/products'], ['分销管理', '/distribution-center'], ['商品分销', '/mall/distribution'],
    ['分销申请审核', '/mall/distribution/applications'], ['分销员管理', '/mall/distribution/members'],
    ['分销级别', '/mall/distribution/levels'], ['分销设置', '/mall/distribution/settings'],
    ['闲置审核', '/mall/second-hand'], ['商品分类', '/mall/categories'], ['库存管理', '/mall/inventory'],
    ['优惠券', '/mall/coupons'],
  ] },
  { label: '06-订单与售后', pages: [['订单管理', '/orders'], ['售后管理', '/after-sales'], ['工单客服', '/support/tickets']] },
  { label: '07-资产与财务', pages: [['资产与提现复核', '/finance/withdrawals'], ['积分管理', '/finance/points'], ['扫呗分账', '/finance/saobei-splits']] },
  { label: '08-社区内容', pages: [
    ['社区运营', '/community'], ['今日话题', '/community/topics'], ['帖子管理', '/content-audit/posts'],
    ['评论管理', '/content-audit/comments'], ['审核记录', '/content-audit/records'], ['社区推广', '/community/promotion'],
    ['校园圈子', '/community/circles'], ['圈子操作日志', '/community/circle-logs'],
  ] },
  { label: '09-资料与课程', pages: [
    ['资料审核', '/material/audit'], ['资料分类', '/material/categories'], ['求资料与举报', '/material/requests'],
    ['课程管理', '/course/list'], ['课程包管理', '/course/packages'], ['课程审核', '/course/review'],
    ['课程分类', '/course/categories'], ['认证审核', '/course/applications'],
  ] },
  { label: '10-达人合作', pages: [
    ['达人入驻审核', '/talent/applications'], ['达人任务审核', '/talent/task-audit'], ['达人库', '/talent/library'],
    ['等级规则', '/talent/levels'], ['平台分类', '/talent/platforms'], ['达人类型', '/talent/types'],
    ['任务类目', '/talent/task-categories'], ['资料变更复核', '/talent/profile-changes'],
    ['商务合作', '/talent/business'], ['达人结算', '/talent/settlements'],
  ] },
  { label: '11-运营与消息', pages: [
    ['活动运营', '/operations/campaigns'], ['幸运大转盘', '/operations/lottery'], ['功能灰度发布', '/operations/release-control'],
    ['数据看板', '/operations/data-board'], ['数字大屏', '/operations/data-screen'], ['消息通知', '/operations/notify'],
    ['校园拼车', '/operations/carpool'], ['活码管理', '/operations/live-codes'], ['XP 机器人', '/robot'],
  ] },
  { label: '12-地推运营', pages: [
    ['团队管理', '/push/teams'], ['地推运营账号', '/push/admins'], ['成员与等级', '/push/members'],
    ['等级佣金规则', '/push/rules'], ['推广任务配置', '/push/tasks'], ['申请与交单审核', '/push/reviews'],
    ['结算批次', '/push/settlements'],
  ] },
  { label: '13-渠道与门店', pages: [
    ['经销商进货', '/dealer/procurement'], ['经销商订单', '/dealer/orders'], ['经销商发货', '/dealer/shipping'],
    ['经销商小票机', '/dealer/printers'], ['省市区经销商', '/security/region-agents'], ['门店管理', '/stores'],
    ['营业统计', '/stores/analytics'], ['门店订单', '/stores/orders'], ['云商品库', '/stores/cloud-products'],
    ['连锁品牌', '/chain-brands'], ['餐饮公司', '/catering-companies'], ['快递代取', '/express-pickup'],
    ['校园骑手认证', '/express-pickup/riders'], ['云喇叭配送', '/yunlaba/deliveries'],
  ] },
  { label: '14-CPS与代购', pages: [
    ['CPS 工作台', '/cps/center'], ['运营概览', '/cps'], ['对接配置', '/cps/settings'],
    ['推广位与业务', '/cps/promotions'], ['CPS 订单', '/cps/orders'], ['佣金结算', '/cps/settlements'],
    ['代购中心', '/cps/proxy'], ['回调日志', '/cps/callbacks'],
  ] },
  { label: '15-页面装修', pages: [['本校装修', '/campus-decoration']] },
  { label: '16-AI实验室', pages: [
    ['短剧工场', '/short-drama'], ['AI 生成任务', '/ai-lab/tasks'], ['模板与提示词', '/ai-lab/templates'],
    ['额度与成本', '/ai-lab/quotas'], ['内容审核', '/ai-lab/reviews'], ['AI 创作点', '/ai-lab/credits'],
  ] },
  { label: '17-配置中心', pages: [
    ['配置中心', '/config'], ['支付中心', '/config/payment'], ['装修中心', '/decoration'],
    ['海报模板管理', '/config/poster-templates'], ['校历管理', '/config/campus-calendar'],
    ['审核配置', '/content-audit/config'], ['隐私与合规', '/config/privacy'], ['上线检查', '/config/readiness'],
  ] },
  { label: '18-权限与审计', pages: [
    ['角色权限', '/security/roles'], ['学校与校园代理', '/security/campuses'], ['校区归属回填', '/security/campus-backfill'],
    ['特定地址与费用', '/security/campus-addresses'], ['校园代理绑定', '/security/campus-agent-bindings'],
    ['操作日志', '/security/logs'],
  ] },
]

function safeName(value) {
  return value.replace(/[\\/:*?"<>|\s]+/g, '-')
}

const API_BASE = 'http://127.0.0.1:8000/api/v1'
const CLIENT_HEADERS = {
  'Content-Type': 'application/json',
  Accept: 'application/json',
  'X-Client-Platform': 'h5-browser',
  'X-Device-Id': DEVICE_ID,
}

/**
 * 取账号自己的校区（/me 返回的 campus）。
 * 不能用 /campuses?limit=1：列表首项可能是测试数据，注入后会与后端校区隔离规则冲突。
 */
async function accountCampus(token) {
  const res = await fetch(`${API_BASE}/me`, {
    headers: { Accept: 'application/json', 'X-Client-Platform': 'h5-browser', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  }).catch(() => null)
  if (!res?.ok) return null
  const payload = await res.json().catch(() => null)
  return payload?.data?.campus || null
}

/** 取 /me 的完整用户资料（登录响应里的 user 字段较少，直接注入会导致首页积分等区块拿不到数据） */
async function fetchMeUser(token) {
  const res = await fetch(`${API_BASE}/me`, {
    headers: { Accept: 'application/json', 'X-Client-Platform': 'h5-browser', Authorization: `Bearer ${token}` },
  }).catch(() => null)
  return res?.ok ? (await res.json().catch(() => null))?.data || null : null
}

/** 绑校资料不完整时用户端会被强制跳绑校向导，截图前必须校验 */
async function assertCampusReady(token) {
  const res = await fetch(`${API_BASE}/client-capabilities`, {
    headers: { Accept: 'application/json', 'X-Client-Platform': 'h5-browser', Authorization: `Bearer ${token}` },
  }).catch(() => null)
  const payload = res?.ok ? await res.json().catch(() => null) : null
  if (payload?.data?.campus_required) {
    throw new Error('演示账号绑校资料不完整（campus_required=true），请先执行 LocalScreenshotDemoSeeder 补全年级/专业/学院')
  }
}

/** 在 Node 侧完成登录，拿到 token 与用户资料 */
async function loginFromNode() {
  const cached = await readCachedToken()
  if (cached?.accessToken) {
    const me = await fetch(`${API_BASE}/me`, {
      headers: { Accept: 'application/json', Authorization: `Bearer ${cached.accessToken}` },
    }).catch(() => null)
    if (me?.ok) {
      const payload = await me.json().catch(() => null)
      await assertCampusReady(cached.accessToken)
      return { accessToken: cached.accessToken, refreshToken: cached.refreshToken || '', user: payload?.data || null, campus: payload?.data?.campus || null }
    }
  }
  // access token 过期时先用 refresh token 续期：本地验证码有发送频率限制，尽量不重新短信登录
  if (cached?.refreshToken) {
    const refreshed = await fetch(`${API_BASE}/auth/refresh`, {
      method: 'POST', headers: CLIENT_HEADERS,
      body: JSON.stringify({ refresh_token: cached.refreshToken }),
    }).catch(() => null)
    const payload = refreshed?.ok ? await refreshed.json().catch(() => null) : null
    const tokens = payload?.data
    if (tokens?.access_token) {
      await writeCachedToken({ accessToken: tokens.access_token, refreshToken: tokens.refresh_token || cached.refreshToken })
      await assertCampusReady(tokens.access_token)
      const me = await fetchMeUser(tokens.access_token)
      return {
        accessToken: tokens.access_token,
        refreshToken: tokens.refresh_token || cached.refreshToken,
        user: me || tokens.user || null,
        campus: me?.campus || tokens.user?.campus || null,
      }
    }
  }

  const loginOnce = async () => fetch(`${API_BASE}/auth/phone/login`, {
    method: 'POST', headers: CLIENT_HEADERS,
    body: JSON.stringify({ phone: '13800000001', verification_code: '246810' }),
  }).catch(() => null)

  for (let attempt = 1; attempt <= 3; attempt += 1) {
    // 本地验证码是固定开发码：先直接登录，失败再请求下发验证码
    let res = await loginOnce()
    if (res && !res.ok) {
      const issued = await fetch(`${API_BASE}/auth/phone/verification-codes`, {
        method: 'POST', headers: CLIENT_HEADERS,
        body: JSON.stringify({ phone: '13800000001', purpose: 'login' }),
      }).catch(() => null)
      if (issued && issued.status === 429) {
        const issuePayload = await issued.json().catch(() => null)
        const wait = Math.min(65, Number(issuePayload?.details?.retry_after_seconds) || 65)
        process.stdout.write(`验证码下发冷却中，等待 ${wait} 秒后重试…\n`)
        await sleep(wait * 1000)
        await fetch(`${API_BASE}/auth/phone/verification-codes`, {
          method: 'POST', headers: CLIENT_HEADERS,
          body: JSON.stringify({ phone: '13800000001', purpose: 'login' }),
        }).catch(() => null)
      }
      res = await loginOnce()
    }
    const payload = res ? await res.json().catch(() => null) : null
    if (res?.ok) {
      const tokens = payload.data
      await writeCachedToken({ accessToken: tokens.access_token, refreshToken: tokens.refresh_token })
      await assertCampusReady(tokens.access_token)
      const me = await fetchMeUser(tokens.access_token)
      return { accessToken: tokens.access_token, refreshToken: tokens.refresh_token, user: me || tokens.user, campus: me?.campus || (await accountCampus(tokens.access_token)) }
    }
    process.stdout.write(`Node 侧登录失败（${res?.status ?? '网络错误'}），65 秒后重试…\n`)
    await sleep(65000)
  }
  throw new Error('Node 侧登录失败：多次重试仍未通过')
}

async function captureUser(client) {
  const outDir = join(outputRoot, '用户端')
  await mkdir(outDir, { recursive: true })
  const viewport = { width: 390, height: 844, scale: 2, mobile: true }

  const login = await loginFromNode()
  process.stdout.write(`用户端登录：${login.user?.nickname || '-'} / ${login.campus?.name || '-'}\n`)

  // 关键：在文档加载前注入登录态，App 启动即为已登录，避免启动后被清空
  const page = await createPage(client, 'about:blank', viewport)
  const session = page.sessionId
  const authPayload = {
    accessToken: login.accessToken,
    refreshToken: login.refreshToken,
    expiresAt: Date.now() + 7200 * 1000,
    user: login.user,
  }
  const seedParts = [
    `localStorage.setItem('task_mall_auth', JSON.stringify({type:'object',data:${JSON.stringify(authPayload)}}))`,
    `localStorage.setItem('task_mall_device_id', ${JSON.stringify(DEVICE_ID)})`,
  ]
  if (login.campus?.id) {
    seedParts.push(`localStorage.setItem('task_mall_selected_campus', JSON.stringify({type:'object',data:${JSON.stringify(login.campus)}}))`)
  }
  await client.send('Page.addScriptToEvaluateOnNewDocument', {
    source: `try{${seedParts.join(';')}}catch(e){}`,
  }, session)
  await navigate(client, session, USER_BASE, 2600)

  const seeded = await evaluate(client, session, `
    (() => ({
      auth: Boolean(localStorage.getItem('task_mall_auth')),
      campus: Boolean(localStorage.getItem('task_mall_selected_campus')),
      text: ((document.querySelector('uni-page-body') || document.body).innerText || '').slice(0, 60),
    }))()
  `).catch(() => null)
  process.stdout.write(`登录态校验：${JSON.stringify(seeded)}\n`)

  const ids = { ...(await resolveIds(client, session)), decorationId: await decorationSchemeId() }

  const results = []
  let seq = 0
  const captureFilter = process.env.SHOT_FILTER
  for (const module of USER_MODULES.filter((item) => !captureFilter || item.pages.some(([, route]) => route.includes(captureFilter)))) {
    const moduleDir = join(outDir, module.label)
    await mkdir(moduleDir, { recursive: true })
    let index = 1
    for (const [title, rawPath, idKey] of module.pages) {
      if (idKey && !ids[idKey]) {
        results.push({ module: module.label, title, status: 'skip', reason: `缺少 ${idKey}` })
        continue
      }
      const path = idKey ? rawPath.replace(`{${idKey}}`, encodeURIComponent(ids[idKey])) : rawPath
      // 先切 hash 到目标路由，再整页 reload：既保证落在该页面，又让注入的登录态生效
      const url = `${USER_BASE}#/${path}`
      const file = join(moduleDir, `${String(index).padStart(2, '0')}-${safeName(title)}.png`)
      index += 1
      try {
        // 先回到 about:blank，再直开目标路由：每次都是全新文档加载，登录态与路由都干净
        await client.send('Page.navigate', { url: 'about:blank' }, session)
        await sleep(120)
        await client.send('Page.navigate', { url }, session)
        await waitForStable(client, session)
        await dismissOverlays(client, session)
        const state = await pageState(client, session)
        await screenshot(client, session, file, viewport)
        results.push({
          module: module.label, title, status: state.failed ? 'warn' : 'ok',
          reason: state.failed ? '页面提示加载失败' : '', path, file,
        })
      } catch (error) {
        results.push({ module: module.label, title, status: 'error', reason: error.message, path, file })
      }
      process.stdout.write(`[用户端] ${module.label} / ${title} ... ${results[results.length - 1].status}\n`)
    }
  }
  return { results, login }
}

async function establishAdminSession(client, sessionId) {
  const result = await evaluate(client, sessionId, `
    (async () => {
      const res = await fetch('/api/v1/admin/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ account: 'preview_admin', password: 'TaskMall2026!Preview' }),
      });
      const payload = await res.json();
      if (!res.ok) return { ok: false, payload };
      const t = payload.data;
      if (t.mfa_required) return { ok: false, payload: { message: '账号启用了 MFA' } };
      sessionStorage.setItem('task_mall_admin_access', t.access_token);
      sessionStorage.setItem('task_mall_admin_refresh', t.refresh_token);
      return { ok: true };
    })()
  `)
  if (!result?.ok) throw new Error(`管理端登录失败：${JSON.stringify(result?.payload)}`)
}

async function captureAdmin(client) {
  const outDir = join(outputRoot, '管理后台')
  await mkdir(outDir, { recursive: true })
  const viewport = { width: 1440, height: 960, scale: 1, mobile: false }
  const page = await createPage(client, ADMIN_BASE, viewport)
  const session = page.sessionId
  await establishAdminSession(client, session)
  // 关键：sessionStorage 写入后整页重载，让后台从登录页进入已登录工作台
  await client.send('Page.reload', { ignoreCache: true }, session)
  await sleep(2600)

  const results = []
  for (const module of ADMIN_MODULES) {
    const moduleDir = join(outDir, module.label)
    await mkdir(moduleDir, { recursive: true })
    let index = 1
    for (const [title, path] of module.pages) {
      const file = join(moduleDir, `${String(index).padStart(2, '0')}-${safeName(title)}.png`)
      index += 1
      try {
        await navigate(client, session, `${ADMIN_BASE}#${path}`, 1500)
        await dismissOverlays(client, session)
        const state = await pageState(client, session)
        await screenshot(client, session, file, viewport)
        results.push({
          module: module.label, title, status: state.failed ? 'warn' : 'ok',
          reason: state.failed ? '页面提示加载失败' : '', path, file,
        })
      } catch (error) {
        results.push({ module: module.label, title, status: 'error', reason: error.message, path, file })
      }
      process.stdout.write(`[管理后台] ${module.label} / ${title} ... ${results[results.length - 1].status}\n`)
    }
  }
  return { results }
}

function buildGallery(all) {
  // 截图用绝对路径保存，总览页与截图同目录，这里转成相对 URL 便于 file:// 直接打开
  const rel = (file) => (file || '').replace(outputRoot, '').replace(/^[\\/]+/, '').replace(/\\/g, '/');
  const group = (items) => {
    const map = new Map()
    for (const item of items) {
      if (!map.has(item.module)) map.set(item.module, [])
      map.get(item.module).push(item)
    }
    return [...map.entries()]
  }
  const section = (title, items) => {
    const blocks = group(items).map(([module, list]) => `
      <section class="module">
        <h3>${module} <span class="count">${list.length}</span></h3>
        <div class="grid">
          ${list.map((item) => `
            <figure class="card">
              ${item.file ? `<a href="${encodeURI(rel(item.file))}" target="_blank">
                <img loading="lazy" src="${encodeURI(rel(item.file))}" alt="${item.title}">
              </a>` : '<div class="placeholder">未生成</div>'}
              <figcaption>
                <strong>${item.title}</strong>
                <code>${item.path}</code>
                ${item.status !== 'ok' ? `<em class="${item.status}">${item.status}${item.reason ? '：' + item.reason : ''}</em>` : ''}
              </figcaption>
            </figure>`).join('')}
        </div>
      </section>`).join('')
    return `<h2>${title}</h2>${blocks || '<p class="muted">暂无截图</p>'}`
  }
  const userItems = all.filter((i) => i.side === '用户端')
  const adminItems = all.filter((i) => i.side === '管理后台')
  return `<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>前端页面截图总览</title>
<style>
  :root { color-scheme: light; }
  * { box-sizing: border-box; }
  body { margin: 0; padding: 28px; background: #f6f7f9; color: #14181f;
    font: 14px/1.6 -apple-system, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; }
  h1 { font-size: 22px; margin: 0 0 6px; }
  h2 { font-size: 18px; margin: 36px 0 12px; padding-bottom: 8px; border-bottom: 2px solid #e3e7ec; }
  h3 { font-size: 15px; margin: 22px 0 10px; color: #24303f; }
  .count { color: #8b95a3; font-weight: 400; font-size: 12px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
  .card { margin: 0; background: #fff; border: 1px solid #e3e7ec; border-radius: 10px; overflow: hidden;
    transition: box-shadow .18s ease, transform .18s ease; }
  .card:hover { box-shadow: 0 8px 24px rgba(20,24,31,.1); transform: translateY(-2px); }
  .card img { display: block; width: 100%; height: auto; background: #eef1f4; }
  figcaption { padding: 10px 12px 12px; display: flex; flex-direction: column; gap: 4px; }
  figcaption strong { font-size: 13px; }
  code { color: #7b869a; font-size: 11px; word-break: break-all; }
  em { font-style: normal; font-size: 11px; padding: 2px 6px; border-radius: 999px; align-self: flex-start; }
  em.warn { background: #fff4e5; color: #a15c00; }
  em.error { background: #fdeaea; color: #a12222; }
  .muted { color: #8b95a3; }
  .placeholder { height: 160px; display: flex; align-items: center; justify-content: center;
    background: #eef1f4; color: #9aa4b2; font-size: 12px; }
  .meta { color: #6b7688; font-size: 12px; }
</style>
</head>
<body>
  <h1>前端页面截图总览</h1>
  <p class="meta">生成时间：${new Date().toLocaleString('zh-CN')} · 共 ${all.length} 张</p>
  ${section('用户端（H5）', userItems)}
  ${adminItems.length ? section('管理后台', adminItems) : ''}
</body>
</html>`
}

async function run() {
  await mkdir(outputRoot, { recursive: true })
  const profileDir = await mkdtemp(join(tmpdir(), 'task-mall-shot-'))
  const chrome = spawn(chromePath, [
    '--headless=new',
    `--remote-debugging-port=${debugPort}`,
    `--user-data-dir=${profileDir}`,
    '--disable-gpu',
    '--disable-extensions',
    '--hide-scrollbars',
    '--no-first-run',
    '--no-default-browser-check',
    '--force-device-scale-factor=1',
  ], { stdio: 'ignore' })

  const manifest = []
  try {
    const version = await waitForChrome()
    const client = new CdpClient(version.webSocketDebuggerUrl)
    await client.connect()
    // 记录每个页面的在途请求数：截图前要等接口都落地，否则会截到「空数据」骨架态
    client.onEvent((message) => {
      const state = message.sessionId ? client.network?.get(message.sessionId) : null
      if (!state) return
      if (message.method === 'Network.requestWillBeSent') {
        // 忽略 WebSocket/EventSource：开发服务器 HMR 长连接会让「在途请求」永远不归零
        if (message.params.type === 'WebSocket' || message.params.type === 'EventSource') return
        state.inflight.add(message.params.requestId)
        state.lastAt = Date.now()
      } else if (message.method === 'Network.loadingFinished' || message.method === 'Network.loadingFailed') {
        state.inflight.delete(message.params.requestId)
        state.lastAt = Date.now()
      }
    })

    if (scope === 'user' || scope === 'all') {
      const { results } = await captureUser(client)
      for (const r of results) manifest.push({ side: '用户端', ...r })
    }
    if (scope === 'admin' || scope === 'all') {
      const { results } = await captureAdmin(client)
      for (const r of results) manifest.push({ side: '管理后台', ...r })
    }

    client.close()
  } finally {
    chrome.kill()
    await sleep(300)
    await rm(profileDir, { recursive: true, force: true })
  }

  await writeFile(join(outputRoot, 'manifest.json'), JSON.stringify(manifest, null, 2), 'utf8')
  await writeFile(join(outputRoot, 'index.html'), buildGallery(manifest), 'utf8')
  const ok = manifest.filter((m) => m.status === 'ok').length
  const warn = manifest.filter((m) => m.status === 'warn').length
  const error = manifest.filter((m) => m.status === 'error').length
  const skip = manifest.filter((m) => m.status === 'skip').length
  process.stdout.write(`\n完成：成功 ${ok} / 警告 ${warn} / 失败 ${error} / 跳过 ${skip}\n`)
  process.stdout.write(`输出目录：${outputRoot}\n`)
  process.stdout.write(`总览页：${join(outputRoot, 'index.html')}\n`)
}

run().catch((error) => {
  process.stderr.write(`${error.stack || error.message}\n`)
  process.exitCode = 1
})
