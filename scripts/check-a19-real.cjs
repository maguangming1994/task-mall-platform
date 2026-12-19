const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const token = process.env.A19_TOKEN || ''
const outDir = path.join(__dirname, '..', 'reports', 'a19')
const orderId = fs.readFileSync(path.join(outDir, 'real-order-id.txt'), 'utf8').trim()
if (!token) throw new Error('A19_TOKEN is required')

async function loaded(page, selector) {
  const image = page.locator(selector).first()
  await image.waitFor()
  await page.waitForFunction(sel => {
    const node = document.querySelector(sel)
    return node && node.complete && node.naturalWidth > 0
  }, selector, { timeout: 15000 })
  return image.getAttribute('src')
}

;(async () => {
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(15000)
    await page.addInitScript(value => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({
        type: 'object',
        data: {
          accessToken: value,
          refreshToken: 'real-check',
          expiresAt: Date.now() + 3600000,
          user: { id: '01M3Y0629FD5DJHC7M7C2M5QKW', phone_bound: true },
        },
      }))
    }, token)

    // 平台商品列表：真实媒体文件被浏览器加载成功。
    await page.goto('http://127.0.0.1:5173/#/pages/products/index')
    await page.reload()
    const productSrc = await loaded(page, 'img[src*="ef234e9e"]')
    assert.ok(productSrc.includes('/storage/media/'))
    await page.screenshot({ path: path.join(outDir, 'real-products.png'), fullPage: true })
    console.log('PASS 真实商品列表封面')

    // 闲置列表：cover 为媒体 public_id，经 /media/assets 解析后加载成功。
    await page.goto('http://127.0.0.1:5173/#/pages/second-hand/index')
    await page.reload()
    const secondHandSrc = await loaded(page, 'img[src*="media/assets"], img[src*="cc190f2f"]')
    assert.ok(secondHandSrc.includes('media/assets') || secondHandSrc.includes('cc190f2f'))
    await page.screenshot({ path: path.join(outDir, 'real-second-hand.png'), fullPage: true })
    console.log('PASS 真实闲置列表封面')

    // 订单详情：下单时冻结的封面在真实接口中返回并渲染。
    await page.goto('http://127.0.0.1:5173/#/pages/order-detail/index?id=' + encodeURIComponent(orderId))
    await page.reload()
    const orderImg = page.locator('.order-image img').first()
    await orderImg.waitFor()
    await page.waitForFunction(() => {
      const node = document.querySelector('.order-image img')
      return node && node.complete && node.naturalWidth > 0
    }, null, { timeout: 15000 })
    const orderSrc = await orderImg.getAttribute('src')
    assert.ok(orderSrc.includes('ef234e9e'), '订单封面应使用下单快照: ' + orderSrc)
    assert.match(await page.locator('.order-products').innerText(), /保温杯/)
    await page.screenshot({ path: path.join(outDir, 'real-order-detail.png'), fullPage: true })
    console.log('PASS 真实订单快照封面')

    // 购物车：真实接口返回 image_url，页面直接展示。
    await page.goto('http://127.0.0.1:5173/#/pages/cart/index')
    await page.reload()
    const cartSrc = await loaded(page, '.cart-picture img[src*="ef234e9e"], .cart-picture img')
    assert.ok(cartSrc.includes('/storage/media/'), '购物车封面应来自真实接口: ' + cartSrc)
    await page.screenshot({ path: path.join(outDir, 'real-cart.png'), fullPage: true })
    console.log('PASS 真实购物车封面')
  } finally {
    await browser.close()
  }
})()
