const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const now = new Date().toISOString()
const notifications = [
  { id: 'n1', category: 'task', title: '任务审核通过', body: '奖励已发放', read_at: null, created_at: now, scene_code: 'task_approved', data: { task_claim_id: 'claim-1' } },
  { id: 'n2', category: 'task', title: '任务即将截止', body: '请尽快提交', read_at: null, created_at: now, scene_code: 'task_deadline', data: { task_id: 'task-1' } },
  { id: 'n3', category: 'order', title: '订单已发货', body: '点击查看物流', read_at: null, created_at: now, scene_code: 'order_shipped', data: { order_id: 'order-1' } },
  // 无独立分类入口的通知只能落在「全部通知」行。
  { id: 'n4', category: 'security', title: '账号安全提醒', body: '请检查登录设备', read_at: null, created_at: now, scene_code: 'account_security', data: {} },
]
const listPayload = { items: notifications, pagination: { page: 1, page_size: 30, total: 4, last_page: 1 }, unread_total: 4, category_unread_counts: { task: 2, order: 1 } }

;(async () => {
  const outDir = path.join(__dirname, '..', 'reports', 'a18')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(8000)
    await page.addInitScript(() => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({
        type: 'object',
        data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', phone_bound: true } },
      }))
      localStorage.setItem('task_mall_module_flags', JSON.stringify({
        type: 'object',
        data: { campusId: '', flags: { module_chat: true, module_community: true, module_tasks: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })
    await page.route('**/api/v1/page-decoration**', route => route.fulfill({ json: { code: 0, message: 'ok', data: { pages: { message: { sections: [] }, home: { sections: [] } } } } }))
    await page.route('**/api/v1/chat/conversations**', route => route.fulfill({ json: { code: 0, message: 'ok', data: { items: [{ id: 'chat-1', unread: 2, last_message: '在吗？', last_message_at: now, other_user: { nickname: '小林', avatar: null } }] } } }))
    await page.route('**/api/v1/notifications**', route => {
      const url = new URL(route.request().url())
      const method = route.request().method()
      if (method === 'POST' && url.pathname.endsWith('/read-all')) {
        return route.fulfill({ json: { code: 0, message: 'ok', data: { updated_count: 3, unread_total: 0 } } })
      }
      if (method === 'POST' && url.pathname.endsWith('/read')) {
        return route.fulfill({ json: { code: 0, message: 'ok', data: { ...notifications[2], read_at: now } } })
      }
      const category = url.searchParams.get('category')
      const items = category ? notifications.filter(item => item.category === category) : notifications
      return route.fulfill({ json: { code: 0, message: 'ok', data: { ...listPayload, items } } })
    })

    await page.goto('http://127.0.0.1:5173/#/pages/message/index')
    await page.reload()
    const rows = page.locator('.inbox-row')
    await rows.first().waitFor()
    assert.match(await page.locator('.inbox-row', { hasText: '任务消息' }).innerText(), /2/)
    assert.match(await page.locator('.inbox-row', { hasText: '小林' }).innerText(), /2/)
    await page.screenshot({ path: path.join(outDir, 'message-center.png'), fullPage: true })
    console.log('PASS 消息中心分类未读')

    // 会话与通知各自跳转，返回后角标保持一致。
    await page.locator('.inbox-row', { hasText: '小林' }).click()
    await page.waitForURL(/chat-detail/)
    assert.match(page.url(), /chat-detail\/index\?id=chat-1/)
    await page.goBack()
    const allRow = page.locator('.inbox-row', { hasText: '全部通知' })
    await allRow.waitFor()
    await allRow.click()
    await page.waitForURL(/notifications/)
    console.log('PASS 会话与全部通知入口')

    // 通知页：分类、未读、单条已读同步与业务跳转。
    await page.goto('http://127.0.0.1:5173/#/pages/notifications/index?category=order')
    await page.reload()
    await page.locator('.msg-row').first().waitFor()
    await page.screenshot({ path: path.join(outDir, 'notifications-order.png'), fullPage: true })
    await page.locator('.msg-row').first().click()
    await page.waitForURL(/order-detail/)
    assert.match(page.url(), /order-detail\/index\?id=order-1/)
    console.log('PASS 通知业务跳转')

    // 全部已读：二次确认后计数归零。
    await page.goto('http://127.0.0.1:5173/#/pages/notifications/index')
    await page.reload()
    await page.locator('.msg-row').first().waitFor()
    await page.getByText('全部已读', { exact: true }).first().click()
    await page.locator('.uni-modal__btn_primary').click()
    await page.waitForTimeout(400)
    assert.equal(await page.locator('.msg-badge').count(), 0)
    await page.screenshot({ path: path.join(outDir, 'notifications-read-all.png'), fullPage: true })
    console.log('PASS 全部已读与角标清零')

    // 首页入口角标同源。
    await page.goto('http://127.0.0.1:5173/#/pages/index/index')
    await page.reload()
    await page.locator('.home-v13-bell-dot').waitFor()
    assert.equal((await page.locator('.home-v13-bell-dot').innerText()).trim(), '4')
    await page.screenshot({ path: path.join(outDir, 'home-bell.png'), fullPage: true })
    console.log('PASS 首页消息角标')
  } finally {
    await browser.close()
  }
})()
