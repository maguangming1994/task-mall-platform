const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const cover = '01J00000000000000000000000'
const product = { id: 'p', name: '装订夹', cover_file_id: cover, gallery_images: [], skus: [{ id: 's', sku_code: 'CLIP', purchase_options: [{ purchase_mode: 'cash', cash_amount: 1200, enabled: true }] }] }
const items = ['store', 'platform'].map((source, i) => ({
  id: source, source, product_id: i ? 'p' : 'removed', product_name: i ? '装订夹' : '陶瓷盘',
  sku_name: '标准', specs: {}, image_url: '/a19/' + source + '.png', quantity: 1, valid: false,
  purchase_mode: 'cash', unit_cash_amount: 1200, selected: false, available_quantity: 0,
}))
const item = { id: 'used', title: '木书架', cover, price: 18, seller: { nickname: '小林' }, status: 'on_sale' }
const data = {
  products: { items: [product] },
  cart: { items, summary: { selected_quantity: 0 } },
  orders: { pagination: { last_page: 1 }, items: items.map(row => ({ id: row.id, items: [row], status: 'completed', created_at: new Date().toISOString(), payable_cash_amount: 1200, payable_points: 0 })) },
  'second-hand/items': { items: [item] },
  'chat/conversations': { items: [{ id: 'chat', item, other_user: item.seller, last_message: '你好', last_message_at: new Date().toISOString() }] },
}
async function main() {
  const outDir = path.join(__dirname, '..', 'reports', 'a19')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_tasks: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })
    page.on('pageerror', e => console.error(e.message))
    await page.route('**/api/v1/**', route => {
      const key = new URL(route.request().url()).pathname.split('/api/v1/')[1]
      if (key.startsWith('media/assets/') || key.startsWith('a19/')) return png(route)
      return route.fulfill({ json: { code: 0, message: 'ok', data: data[key] || { items: [], pages: {}, mall: {} } } })
    })
    function png(route) {
      return route.fulfill({ path: path.join(__dirname, '../apps/user-app/src/static/study-ui/icons/link-ink.png') })
    }
    await page.route('**/a19/*.png', png)
    for (const name of ['orders', 'cart', 'chat', 'second-hand', 'products']) {
      await page.goto('http://127.0.0.1:5173/?case=' + name + '#/pages/' + name + '/index')
      const sources = ['orders','cart'].includes(name) ? items.map(i => i.image_url) : ['/media/assets/' + cover]
      for (const src of sources) {
        const img = page.locator('img[src$="' + src + '"]').first()
        await img.waitFor({ state: 'attached', timeout: 5000 }).catch(async e => {
          console.error(name, (await page.locator('body').innerText()).slice(0, 150))
          throw e
        })
        assert(await img.evaluate(async el => { await el.decode(); return el.naturalWidth > 0 }))
      }
      await page.screenshot({ path: path.join(outDir, name + '.png') })
      console.log(name, 'OK')
    }
  } finally { await browser.close() }
}
main().catch(e => { console.error(e); process.exitCode = 1 })
