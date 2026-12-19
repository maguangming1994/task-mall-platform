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

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b01' : process.env.C14_SHOTS ? 'c14-b01' : 'b01')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(8000)
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const flags = { module_membership: true, module_follow: true, module_material: true, module_distribution: true, module_ai_lab: true, module_lottery: true, module_identity_verification: true, module_tasks: true, module_community: true, module_mall: true, module_mall_trade: true, module_second_hand: true }
    await page.addInitScript(flags => {
      if (location.protocol !== 'http:') return
      const save = (key, data) => localStorage.setItem('task_mall_' + key, JSON.stringify({ type: 'object', data }))
      save('auth', { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now()+3600000, user: { id: '1', nickname: '小林', phone_bound: true } })
      save('module_flags', { campusId: '', flags: { ...flags, module_membership: !location.search.includes('off') }, placeholders: {}, savedAt: Date.now() })
    }, flags)
    const avatar = '/static/circle-ui/05/avatar-lin.png'
    const stats = { product: 1, second_hand: 2, post: 0 }
    const responses = {
      me: { id: '1', nickname: '小林', phone_bound: true, avatar_url: avatar, campus: { name: '南昌大学' } },
      'appearance-content': { account: { profile_icon_url: '', service_icons: [] } },
      'me/asset-overview': { points: { available: 9295 }, wallet: { available_amount: 55680 }, coupons: { available: 3 } },
      'me/center-stats': { favorites: stats, history: stats, tasks: { published: 2, accepted: 1, in_progress: 1 }, second_hand: { published: 12, bought: 4, sold: 8 } },
      'page-decoration': { pages: { account: { sections: [] } } },
      'orders/stats': { completed: 1, refund: 1, pending_payment: 0, pending_fulfillment: 0 },
      notifications: { ...listPayload, unread_total: 103, category_unread_counts: { task: 101, order: 1, community: 1 } },
    }
    let attempts = 0
    await page.route('**/api/v1/**', route => {
      const key = new URL(route.request().url()).pathname.split('/api/v1/')[1]
      if (key.includes('capabilities')) return route.fulfill({ json: { code: 0, data: { feature_flags: { ...flags, module_membership: !page.url().includes('off') } } } })
      if (key === 'b01-missing') { attempts++; return route.fulfill({ status: 404, body: '' }) }
      return route.fulfill({ json: { code: 0, message: 'ok', data: responses[key] || { items: [], following_count: 0, follower_count: 1 } } })
    })
    const visit = (name, mode = name) => page.goto('http://127.0.0.1:5173/?b01=' + mode + '#/pages/' + name + '/index')
    const shot = async name => {
      await page.waitForTimeout(350)
      await require('./capture-with-source.cjs')(page,path.join(outDir,name+'.png'))
      assert.deepEqual(errors, [])
    }
    await visit('account')
    await page.getByText('9295', { exact: true }).waitFor()
    await page.locator('.user-avatar img').evaluate(el => el.decode())
    assert.equal(await page.locator('.acc-msg-badge').innerText(), '99+')
    await page.getByText('即将上线', { exact: true }).waitFor()
    await shot('01-account')
    await visit('services')
    await page.locator('.svc-item-icon img').first().waitFor({ state: 'attached' })
    const imgs = page.locator('.svc-item-icon img')
    await imgs.nth(32).waitFor({state:'attached'})
    await imgs.evaluateAll(nodes => Promise.all(nodes.map(n => n.decode())))
    console.log('icons', await imgs.count())
    assert.equal(await imgs.count(), 33)
    assert.equal(new Set(await imgs.evaluateAll(nodes => nodes.map(n => n.src))).size, 33)
    await shot('02-services')
    await visit('notifications')
    await page.locator('.msg-badge').first().waitFor()
    assert.deepEqual(await page.locator('.msg-badge').allInnerTexts(), ['99+', '1', '1'])
    const sources = await page.locator('.mi-img img').evaluateAll(nodes => nodes.map(el => el.src))
    assert.match(sources[2], /truck[.]jpg$/)
    assert.match(sources[4], /parcel[.]jpg$/)
    await shot('03-notifications')
    responses.me.avatar_url = '/api/v1/b01-missing'
    await visit('account','off')
    await page.getByText('9295', { exact: true }).waitFor()
    await page.locator('.user-avatar').getByText('小', { exact: true }).waitFor()
    assert.equal(await page.locator('.vip-card').count(), 0)
    responses['icon-configs'] = { items: [{ code: 'community-post', svg_path: '/api/v1/b01-missing', is_active: true }, { code: 'community-group', svg_path: avatar, is_active: true }] }
    await visit('services','configured')
    await page.locator('.svc-item-icon img[src$="avatar-lin.png"]').waitFor({ state: 'attached' })
    await page.locator('.svc-item-icon img[src$="community-post.jpg"]').waitFor({ state: 'attached' })
    assert(attempts >= 2)
    assert.deepEqual(errors, [])
    console.log('B01 OK')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
