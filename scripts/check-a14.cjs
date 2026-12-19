const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const tripId = 'carpool-share-a14'
const base = {
  id: tripId,
  origin: '东校区南门',
  destination: '南昌西站',
  depart_at: new Date(Date.now() + 86400000).toISOString(),
  seats_total: 3,
  seats_taken: 2,
  seats_left: 1,
  price_per_person: 12,
  vehicle_type: '轿车',
  contact_note: '提前十分钟集合',
  description: '行李较多，后备箱可放两个箱子。',
  status: 'open',
  creator: { id: 'creator-1', nickname: '发起同学' },
  is_mine: false,
  joined_by_me: false,
  participants: [],
}

;(async () => {
  const outDir = path.join(__dirname, '..', 'reports', 'a14')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const context = await browser.newContext({
      viewport: { width: 390, height: 844 },
      permissions: ['clipboard-read', 'clipboard-write'],
    })
    const page = await context.newPage()
    page.setDefaultTimeout(6000)
    await page.addInitScript(() => {
      if (location.protocol === 'http:') {
        localStorage.setItem('task_mall_auth', JSON.stringify({
          type: 'object',
          data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', phone_bound: true } },
        }))
      }
    })

    let mode = 'visitor'
    let requestedId = ''
    const snapshots = {
      visitor: { ...base },
      joined: { ...base, joined_by_me: true, participants: [
        { user_id: 'creator-1', nickname: '发起同学', remark: null },
        { user_id: 'user-2', nickname: '同行同学', remark: '东门等' },
      ] },
      creator: { ...base, is_mine: true, participants: [
        { user_id: 'creator-1', nickname: '发起同学', remark: '带一把伞' },
        { user_id: 'user-2', nickname: '同行同学', remark: '东门等' },
      ] },
      cancelled: { ...base, is_mine: true, status: 'cancelled', participants: [
        { user_id: 'creator-1', nickname: '发起同学', remark: null },
        { user_id: 'user-2', nickname: '同行同学', remark: null },
      ] },
    }

    await page.route('**/api/v1/carpool/trips/**', route => {
      const url = new URL(route.request().url())
      requestedId = url.pathname.split('/').pop() || ''
      if (route.request().method() === 'POST' && url.pathname.endsWith('/cancel')) {
        return route.fulfill({ json: { code: 0, message: 'ok', data: snapshots.cancelled } })
      }
      return route.fulfill({ json: { code: 0, message: 'ok', data: snapshots[mode] } })
    })

    const open = async next => {
      mode = next
      await page.goto('about:blank')
      await page.goto(`http://127.0.0.1:5173/#/pages/carpool-detail/index?id=${tripId}`)
      await page.reload()
      await page.locator('.hero .route').waitFor()
    }

    // 1. 游客分享回跳：只看到行程，成员与集合方式脱敏，可报名。
    await open('visitor')
    assert.equal(requestedId, tripId, '分享链接应请求正确行程编号')
    await page.getByText('报名后可见', { exact: true }).first().waitFor()
    await page.getByText('报名后可查看同行成员', { exact: true }).waitFor()
    await page.getByText('立即报名', { exact: true }).waitFor()
    assert.equal(await page.getByText('复制行程链接').count(), 0)
    assert.equal(await page.getByText('取消行程').count(), 0)
    await page.screenshot({ path: path.join(outDir, 'visitor.png'), fullPage: true })
    console.log('PASS 游客回跳与隐私脱敏')

    // 2. 已报名成员：可见成员与集合方式，可取消报名，无发起人操作。
    await open('joined')
    await page.getByText('提前十分钟集合', { exact: true }).waitFor()
    await page.getByText('同行同学', { exact: true }).waitFor()
    await page.getByText('取消报名', { exact: true }).waitFor()
    assert.equal(await page.getByText('复制行程链接').count(), 0)
    console.log('PASS 参与者可见范围')

    // 3. 发起人：分享入口、取消入口与全部备注。
    await open('creator')
    await page.getByText('复制行程链接', { exact: true }).waitFor()
    await page.getByText('取消行程', { exact: true }).waitFor()
    await page.getByText('发起同学', { exact: true }).first().waitFor()
    assert.equal(await page.getByText('立即报名').count(), 0)
    await page.getByText('复制行程链接', { exact: true }).click()
    assert.ok((await page.evaluate(() => navigator.clipboard.readText())).endsWith(`#/pages/carpool-detail/index?id=${tripId}`))
    await page.screenshot({ path: path.join(outDir, 'creator.png'), fullPage: true })
    console.log('PASS 发起人分享链接')

    // 4. 取消后提示与成员保留。
    await page.getByText('取消行程', { exact: true }).click()
    await page.locator('.action.disabled').filter({ hasText: '行程已取消' }).waitFor()
    await page.locator('.status-tag').filter({ hasText: '已取消' }).waitFor()
    assert.equal(await page.getByText('取消行程', { exact: true }).count(), 0)
    await page.getByText('同行同学', { exact: true }).waitFor()
    await page.screenshot({ path: path.join(outDir, 'cancelled.png'), fullPage: true })
    console.log('PASS 取消行程提示')

    await context.close()
  } finally {
    await browser.close()
  }
})()
