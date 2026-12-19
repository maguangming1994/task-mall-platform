const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const prizes = Array.from({ length: 8 }, (_, index) => ({
  public_id: `prize-${index}`,
  name: ['谢谢参与', '5 积分', '20 积分', '优惠券', '实物奖品', '50 积分', '再来一次', '100 积分'][index],
  prize_type: ['none', 'points', 'points', 'coupon', 'physical', 'points', 'none', 'points'][index],
  points_amount: [null, 5, 20, null, null, 50, null, 100][index],
  coupon_template_id: null,
  image: null,
  icon: null,
  weight: 1,
  sort: index,
  is_enabled: true,
  stock: null,
}))

;(async () => {
  const outDir = path.join(__dirname, '..', 'reports', 'a16')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 } })
    const page = await context.newPage()
    page.setDefaultTimeout(6000)
    await page.addInitScript(() => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({
        type: 'object',
        data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', phone_bound: true } },
      }))
      localStorage.setItem('task_mall_module_flags', JSON.stringify({
        type: 'object',
        data: { campusId: '', flags: { module_lottery: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })

    let state = { daily_free_times: 3, free_used: 0, free_remaining: 2, point_cost_per_spin: 20, points_available: 100 }
    let posts = 0
    await page.route('**/api/v1/growth/lottery**', route => {
      const url = new URL(route.request().url())
      if (url.pathname.endsWith('/spin')) {
        posts += 1
        const costType = state.free_remaining > 0 ? 'free' : 'points'
        const next = costType === 'free'
          ? { ...state, free_used: state.free_used + 1, free_remaining: state.free_remaining - 1 }
          : { ...state, points_available: state.points_available - state.point_cost_per_spin }
        return route.fulfill({ json: {
          code: 0,
          message: 'ok',
          data: {
            record: {
              public_id: 'record-1',
              prize_public_id: 'not-found',
              prize_snapshot: { name: '谢谢参与', prize_type: 'none', points_amount: null, image: null, icon: null },
              prize_type: 'none',
              cost_type: costType,
              cost_points: costType === 'free' ? 0 : state.point_cost_per_spin,
              status: 'issued',
              shipping_address: null,
              logistics_company: null,
              tracking_no: null,
              shipped_at: null,
              completed_at: null,
              created_at: new Date().toISOString(),
            },
            user_state: next,
          },
        } })
      }
      return route.fulfill({ json: {
        code: 0,
        message: 'ok',
        data: { daily_free_times: 3, point_cost_per_spin: 20, starts_at: null, ends_at: null, rule_text: '', activity_status: 'active', prizes, user_state: state },
      } })
    })

    const open = async nextState => {
      state = nextState
      posts = 0
      await page.goto('about:blank')
      await page.goto('http://127.0.0.1:5173/#/pages/lottery/index')
      await page.reload()
      await page.locator('.spin-btn').waitFor()
      await page.waitForFunction(
        points => document.querySelectorAll('.hg-num')[1]?.textContent.trim() === String(points),
        nextState.points_available,
      )
    }
    const modal = () => page.locator('.uni-modal')
    const confirmBtn = () => page.locator('.uni-modal__btn_primary')
    const cancelBtn = () => page.locator('.uni-modal__btn_default')

    // 1. 免费抽奖：单独提示且不消耗积分，取消不发请求。
    await open({ daily_free_times: 3, free_used: 0, free_remaining: 2, point_cost_per_spin: 20, points_available: 100 })
    await page.locator('.spin-btn').click()
    await modal().waitFor()
    assert.equal(await modal().getByText('免费抽奖', { exact: true }).count(), 1)
    assert.match(await page.locator('.uni-modal__bd').innerText(), /本次不消耗积分/)
    await page.waitForTimeout(350)
    await page.screenshot({ path: path.join(outDir, 'free-confirm.png') })
    await cancelBtn().click()
    await modal().waitFor({ state: 'hidden' })
    assert.equal(posts, 0, '取消免费抽奖不应发请求')
    await page.locator('.spin-btn').click()
    await confirmBtn().click()
    await page.waitForTimeout(300)
    assert.equal(posts, 1)
    console.log('PASS 免费抽奖提示与取消不扣分')

    // 2. 积分抽奖：显示扣减与余额，重复点击只弹一次、只扣一次。
    await open({ daily_free_times: 3, free_used: 3, free_remaining: 0, point_cost_per_spin: 20, points_available: 50 })
    await page.locator('.spin-btn').click()
    await modal().waitFor()
    assert.equal(await modal().getByText('积分抽奖', { exact: true }).count(), 1)
    const paidText = await page.locator('.uni-modal__bd').innerText()
    assert.match(paidText, /本次将消耗 20 积分/)
    assert.match(paidText, /当前可用 50 积分/)
    assert.match(paidText, /抽奖后剩余 30 积分/)
    await page.waitForTimeout(350)
    await page.screenshot({ path: path.join(outDir, 'paid-confirm.png') })
    await cancelBtn().click()
    await modal().waitFor({ state: 'hidden' })
    assert.equal(posts, 0)
    await page.locator('.spin-btn').click()
    await confirmBtn().click()
    await confirmBtn().click({ force: true }).catch(() => {})
    await page.waitForTimeout(300)
    assert.equal(posts, 1, '重复确认只应提交一次抽奖')
    assert.match(await page.locator('.hg-num').nth(1).innerText(), /30/)
    console.log('PASS 积分抽奖扣减提示与重复点击')

    // 3. 余额不足：不发请求，可跳转赚积分。
    await open({ daily_free_times: 3, free_used: 3, free_remaining: 0, point_cost_per_spin: 20, points_available: 10 })
    await page.locator('.spin-btn').click()
    await modal().waitFor()
    assert.equal(await modal().getByText('积分不足', { exact: true }).count(), 1)
    assert.match(await page.locator('.uni-modal__bd').innerText(), /本次抽奖需 20 积分，当前可用 10 积分/)
    assert.equal(posts, 0, '余额不足不应发抽奖请求')
    await page.waitForTimeout(350)
    await page.screenshot({ path: path.join(outDir, 'insufficient.png') })
    await confirmBtn().click()
    await page.waitForTimeout(400)
    assert.match(page.url(), /pages\/tasks\/index/)
    console.log('PASS 余额不足提示与赚积分跳转')

    await context.close()
  } finally {
    await browser.close()
  }
})()
