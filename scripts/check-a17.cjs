const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const rewards = [
  { type: 'points', points: 50 },
  { type: 'wallet_balance', balance_amount: 800 },
  { type: 'coupon', quantity: 2, coupon_template_id: 'coupon-1' },
]
const task = {
  id: 'task-a17',
  title: '校园市集引导与摊位整理',
  description: '完成任务后按三项奖励发放。',
  description_text: '完成任务后按三项奖励发放。',
  category: 'errand',
  task_type: 'one_time',
  tags: ['线下', '跑腿代办'],
  participation_mode: 'individual',
  rewards,
  rules: ['按步骤完成'],
  steps: [],
  remaining_reward_slots: 6,
  completed_user_count: 12,
  pass_rate_percent: 96,
  average_completion_minutes: 40,
  average_review_minutes: 120,
  view_count: 88,
  completion_window_hours: 24,
  submission_limit: 2,
  review_deadline_hours: 24,
  appeal_deadline_days: 2,
  claim_ends_at: new Date(Date.now() + 86400000).toISOString(),
  submit_ends_at: new Date(Date.now() + 172800000).toISOString(),
  is_platform_wide: false,
  publisher: { id: 'p1', display_name: '校园市集', publisher_badge: '认证商家', verification_status: 'verified' },
  can_claim: true,
  claim_unavailable_reason: null,
  viewer_stage: 'unclaimed',
}

;(async () => {
  const outDir = path.join(__dirname, '..', 'reports', 'a17')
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
        data: { campusId: '', flags: { module_tasks: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })
    await page.route('**/api/v1/tasks**', route => {
      const url = new URL(route.request().url())
      if (url.pathname.endsWith('/task-a17')) {
        return route.fulfill({ json: { code: 0, message: 'ok', data: task } })
      }
      return route.fulfill({ json: { code: 0, message: 'ok', data: { items: [task], withdrawal_notices: [], activity_feed: [] } } })
    })
    await page.route('**/api/v1/task-claims/**', route => {
      const url = new URL(route.request().url())
      if (url.pathname.endsWith('/rewards')) {
        return route.fulfill({ json: { code: 0, message: 'ok', data: { reward_status: 'delivered', items: [
          { id: 'd1', asset_type: 'points', amount: 50, status: 'delivered', attempt_count: 1, delivered_at: new Date().toISOString() },
          { id: 'd2', asset_type: 'wallet_cash', amount: 800, status: 'delivered', attempt_count: 1, delivered_at: new Date().toISOString() },
          { id: 'd3', asset_type: 'coupon', amount: 2, status: 'delivered', attempt_count: 1, delivered_at: new Date().toISOString() },
        ] } } })
      }
      const claim = {
        ...task,
        id: 'claim-a17',
        task_id: 'task-a17',
        attachment_rules: {},
        enrollment_source: 'user',
        cycle_key: '2026-12',
        status: 'approved',
        execution_status: 'completed',
        execution_status_label: '已完成',
        review_status: 'approved',
        review_status_label: '已通过',
        workflow: { primary_action: { code: 'view_rewards', label: '查看奖励到账' }, allowed_actions: [], editable_step_ids: [], locked_step_ids: [], revision_only: false, message: '' },
        slot_status: 'consumed',
        cancel_count: 0,
        submission_count: 1,
        submission_limit: 2,
        reward_status: 'delivered',
        appeal_count: 0,
        appeal_limit: 1,
        completion_deadline_at: new Date(Date.now() + 3600000).toISOString(),
        current_submission: null,
        last_review: null,
        created_at: new Date().toISOString(),
      }
      return route.fulfill({ json: { code: 0, message: 'ok', data: claim } })
    })

    const open = async url => {
      await page.goto('about:blank')
      await page.goto('http://127.0.0.1:5173/' + url)
      await page.reload()
    }

    // 大厅：多项奖励一次展示，余额保留「余额」单位。
    await open('#/pages/tasks/index')
    const cards = page.locator('.tcard')
    await cards.first().waitFor()
    const cardText = await cards.first().innerText()
    assert.match(cardText, /\+50/)
    assert.match(cardText, /积分/)
    assert.match(cardText, /¥8\.00/)
    assert.match(cardText, /余额/)
    assert.match(cardText, /等3项/)
    await page.locator('.filter-btn').click()
    await page.getByText('1–5 积分', { exact: true }).waitFor()
    await page.screenshot({ path: path.join(outDir, 'hall-filter.png'), fullPage: true })
    console.log('PASS 大厅多项奖励与积分筛选口径')

    // 详情：奖励明细逐项标注单位，顶部摘要不再隐藏余额单位。
    await open('#/pages/task-detail/index?id=task-a17')
    await page.locator('.reward-detail-row').first().waitFor()
    assert.match(await page.locator('.price-row .big').innerText(), /等3项/)
    const rows = await page.locator('.reward-detail-row').allInnerTexts()
    assert.equal(rows.length, 3)
    assert.match(rows[0], /\+50 积分/)
    assert.match(rows[1], /\+¥8\.00 余额/)
    assert.match(rows[2], /优惠券 ×2/)
    await page.screenshot({ path: path.join(outDir, 'detail-rewards.png'), fullPage: true })
    console.log('PASS 详情奖励明细单位一致')

    // 到账明细：三类奖励独立到账，金额单位一致。
    await open('#/pages/task-claim/index?id=claim-a17')
    await page.locator('.reward-component').first().waitFor()
    assert.match(await page.locator('.sum-pts').innerText(), /积分/)
    assert.match(await page.locator('.sum-pts').innerText(), /余额/)
    const amounts = await page.locator('.reward-component-amount').allInnerTexts()
    assert.ok(amounts.some(text => /50 积分/.test(text)))
    assert.ok(amounts.some(text => /¥8\.00/.test(text)))
    assert.ok(amounts.some(text => /2 张/.test(text)))
    await page.screenshot({ path: path.join(outDir, 'claim-rewards.png'), fullPage: true })
    console.log('PASS 到账明细单位一致')
  } finally {
    await browser.close()
  }
})()
