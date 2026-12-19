const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const tripId = 'carpool-route-a15'
const longOrigin = '南昌市红谷滩区前湖大道 999 号南昌大学前湖校区北门集合点'
const longDestination = '南昌西站东广场地下停车场网约车接驳区 3 号柱'

;(async () => {
  const outDir = path.join(__dirname, '..', 'reports', 'a15')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(6000)
    await page.addInitScript(() => {
      if (location.protocol === 'http:') {
        localStorage.setItem('task_mall_auth', JSON.stringify({
          type: 'object',
          data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', phone_bound: true } },
        }))
      }
    })
    const trip = {
      id: tripId,
      origin: longOrigin,
      destination: longDestination,
      depart_at: new Date(Date.now() + 86400000).toISOString(),
      seats_total: 3,
      seats_taken: 1,
      seats_left: 2,
      price_per_person: 12,
      vehicle_type: '轿车',
      contact_note: '提前十分钟集合',
      description: '',
      status: 'open',
      creator: { id: 'creator-1', nickname: '发起同学' },
      is_mine: true,
      joined_by_me: true,
      participants: [{ user_id: 'creator-1', nickname: '发起同学', remark: null }],
    }
    await page.route('**/api/v1/carpool/trips/**', route => route.fulfill({ json: { code: 0, message: 'ok', data: trip } }))
    await page.goto(`http://127.0.0.1:5173/#/pages/carpool-detail/index?id=${tripId}`)
    await page.locator('.ride-map').waitFor()

    const origin = page.locator('.endpoint.origin')
    const destination = page.locator('.endpoint.destination')
    assert.equal(await origin.innerText(), longOrigin)
    assert.equal(await destination.innerText(), longDestination)
    await page.getByText('示意插画 · 起终点与发车时间以行程信息为准', { exact: true }).waitFor()
    assert.equal(await page.locator('.route-art').count(), 1)

    const map = await page.locator('.ride-map').boundingBox()
    const left = await origin.boundingBox()
    const right = await destination.boundingBox()
    assert.ok(map && left && right)
    assert.ok(left.x >= map.x - 1 && left.x + left.width <= map.x + map.width + 1, '起点标签不应超出示意区域')
    assert.ok(right.x >= map.x - 1 && right.x + right.width <= map.x + map.width + 1, '终点标签不应超出示意区域')
    const overlap = left.x < right.x + right.width && right.x < left.x + left.width
      && left.y < right.y + right.height && right.y < left.y + left.height
    assert.equal(overlap, false, '起终点标签不应相互遮挡')

    await page.screenshot({ path: path.join(outDir, 'route.png'), fullPage: true })
    console.log('PASS 路线示意、说明与长地址不遮挡')
  } finally {
    await browser.close()
  }
})()
