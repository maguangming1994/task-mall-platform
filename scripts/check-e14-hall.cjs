const assert = require('node:assert/strict')
const withTestApi = require('./local-h5-test-api.cjs')
const { verifyConsent } = require('./local-h5-login.cjs')

withTestApi(async ({ php, newPage }) => {
  php(String.raw`app(Database\Seeders\HomeShowcaseSeeder::class)->run();`)
  const page = await newPage()
  page.setDefaultTimeout(12000)
  await verifyConsent(page, false, '13800000001')
  php(String.raw`
    $campus = App\Modules\Campus\Models\Campus::where('status', 'active')->firstOrFail();
    App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail()
      ->update(['campus_id' => $campus->id, 'grade_year' => 2025, 'major' => '数学']);
  `)
  for (const [category, label, title] of [
    ['lost_found', '失物招领', '图书馆三楼丢了一串钥匙'],
    ['errand', '跑腿代办', '西门菜鸟驿站取2个快递'],
  ]) {
    await page.goto('http://127.0.0.1:5173/#/pages/index/index')
    await page.reload()
    const entry = page.getByText(label, { exact: true }).first()
    await entry.waitFor()
    const [response] = await Promise.all([
      page.waitForResponse(r => new URL(r.url()).searchParams.get('category') === category && r.request().method() === 'GET'),
      entry.click(),
    ])
    assert.equal(response.status(), 200)
    const { data } = await response.json()
    assert.ok(data.items.length && data.items.every(item => item.category === category))
    await page.locator('.t-title:visible').filter({ hasText: title }).first().waitFor().catch(async error => {
      console.error(page.url(), data.items.map(item => item.title), (await page.locator('body').innerText()).slice(0, 360))
      throw error
    })
    await page.screenshot({ path: 'reports/e14/' + category + '.png', fullPage: true })
    console.log(category, data.items.length)
  }
}).catch(error => { console.error(error.message.slice(0, 600)); process.exitCode = 1 })
