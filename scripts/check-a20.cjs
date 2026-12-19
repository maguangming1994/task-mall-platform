const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', 'a20')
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
        data: { campusId: '', flags: { module_rider: true, module_express_pickup: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_tasks: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })
    page.on('pageerror', e => console.error(e.message))
    let status
    let failed = false
    await page.route('**/api/v1/**', route => {
      const url = route.request().url()
      if (failed && url.includes('rider-application')) return route.fulfill({ status: 503, json: { code: 503, message: '暂不可用' } })
      const reason = '待校区复核'
      const data = {
        runner: status ? { status, reject_reason: reason } : null,
        application: status ? { status: status === 'rejected' ? 'rejected' : 'approved', real_name: '小林', student_no: '001', review_note: reason } : null,
        can_take_orders: status === 'active', other_campus: !status,
        runner_status: status, runner_reason: status === 'suspended' ? reason : null,
        items: [], has_more: false,
      }
      return route.fulfill({ json: { code: 0, message: 'ok', data } })
    })
    const base = 'http://127.0.0.1:5173/'
    const rider = 'pages/rider-verification/index'
    for (const [key, value, label, hall] of [
      ['approved', 'active', '前往跑腿大厅', '已认证'],
      ['suspended', 'suspended', '跑腿资格已暂停', '跑腿资格已暂停'],
      ['other', null, '原校区的认证', '还不是跑腿员'],
      ['restored', 'active', '前往跑腿大厅', '已认证'],
      ['revoked', 'rejected', '上次审核未通过', '跑腿申请未通过'],
    ]) {
      status = value
      await page.goto(base + '?case=' + key + '#/' + rider)
      await page.getByText(label, { exact: false }).first().waitFor()
      assert.equal(await page.getByText('前往跑腿大厅', { exact: false }).count(), value === 'active' ? 1 : 0)
      await page.screenshot({ path: path.join(outDir, key + '.png') })
      if (value === 'active') await page.getByText('前往跑腿大厅', { exact: false }).click()
      else await page.goto(base + '?hall=' + key + '#/pages-express/runner-hall')
      await page.getByText(hall, { exact: false }).first().waitFor()
      await page.screenshot({ path: path.join(outDir, key + '-hall.png') })
      console.log(key, 'OK')
    }
    failed = true
    await page.goto(base + '?retry=1#/' + rider)
    const retry = page.getByText('资格读取失败，点击重试')
    await retry.waitFor()
    failed = false
    status = 'active'
    await retry.click()
    await page.getByText('前往跑腿大厅', { exact: false }).waitFor()
    console.log('retry OK')
  } finally { await browser.close() }
}
main().catch(e => { console.error(e); process.exitCode = 1 })
