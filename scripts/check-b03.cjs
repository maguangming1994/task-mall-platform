const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b03' : 'b03')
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
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const api = 'http://127.0.0.1:8000/api/v1/'
    const base = 'http://127.0.0.1:5173/'
    const visit = (route, key) => page.goto(base + '?test=' + key + '#/pages/second-hand' + route)
    const shot = async key => {
      await page.waitForTimeout(300)
      await require('./capture-with-source.cjs')(page,path.join(outDir,key+'.png'))
      assert.deepEqual(errors,[])
    }
    const live = (await (await fetch(api+'second-hand/items')).json()).data.items.find(row => row.cover_url)
    assert(live)
    const Jimp = require(require.resolve('jimp', { paths:[path.join(__dirname,'../apps/user-app')] }))
    const sheet = await Jimp.read(path.join(__dirname,'../design/最新设计稿/market/market0.jpg'))
    const photos = await Promise.all([[18,437,120,98],[18,563,120,96]].map(rect =>
      sheet.clone().crop(...rect.map(n=>Math.round(n*sheet.bitmap.width/1200))).getBufferAsync(Jimp.MIME_JPEG)))
    let mock = false, retry = false, saved
    const fixture = { ...live, id:'edit', title:'校园旧书', description:'课本一册', price:12, condition:'good', trade_type:'meetup', location:'教学楼', category:null, cover:'front', cover_url:'/api/v1/photo-test', images:['back','front'], photo_urls:{back:'/api/v1/photo-back'},is_owner:true }
    const blank = { ...fixture, id:'blank', title:'无图书架',cover:null,cover_url:null,images:[] }
    await page.route('**/api/v1/**', async route => {
      const req = route.request()
      const key = new URL(req.url()).pathname.split('/api/v1/')[1]
      let data = {items:[],pagination:{total:2,has_more:false},conditions:{}}
      if (req.method() === 'GET' && (key.startsWith('second-hand/photos/') || (!mock && key.startsWith('second-hand/')))) {
        return route.fulfill({response:await page.request.get(api+req.url().split('/api/v1/')[1])})
      }
      if (key === 'photo-back') return route.fulfill({contentType:'image/jpeg',body:photos[1]})
      if (key === 'photo-test') {
        if (!retry) return route.fulfill({status:404,body:''})
        return route.fulfill({contentType:'image/jpeg',body:photos[0]})
      }
      if (mock && key === 'second-hand/items') data.items = [blank,fixture]
      if (key === 'second-hand/items/edit') {
        if (req.method() === 'PUT') saved = req.postDataJSON()
        data = fixture
      }
      if (key === 'second-hand/items/blank') data = blank
      return route.fulfill({json:{code:0,message:'ok',data}})
    })
    const decode = selector => page.locator(selector+' img').first().evaluate(el => el.decode())
    await visit('/index','list')
    await decode('.mk-cover')
    await shot('01-live')
    await visit('-detail/index?id='+live.id,'detail')
    await decode('.dt-gallery')
    await shot('02-live')
    console.log('Local API list and detail OK')
    mock = true
    await visit('/index','states')
    await page.getByText('暂无照片').first().waitFor()
    await page.getByText('点击重试').first().waitFor()
    await shot('01-states')
    retry = true
    await page.getByText('点击重试').first().click()
    await decode('.mk-cover')
    await visit('-detail/index?id=edit','gallery')
    await decode('.dt-gallery')
    assert.match(await page.locator('.dt-gallery img').first().getAttribute('src'),/photo-test/)
    await visit('-detail/index?id=blank','empty')
    await page.getByText('暂无照片').first().waitFor()
    await visit('-publish/index?id=edit','edit')
    await page.locator('.pb-img').nth(1).waitFor()
    await decode('.pb-img')
    assert.match(await page.locator('.pb-img img').first().getAttribute('src'),/photo-test/)
    await shot('03-edit')
    await page.locator('.pb-img-del').first().click()
    assert.match(await page.locator('.pb-img img').first().getAttribute('src'),/photo-back/)
    await page.locator('.pb-img-del').first().click()
    await page.locator('.pb-submit').click()
    await page.waitForTimeout(400)
    assert.equal(saved?.cover,null)
    assert.deepEqual(saved.images,[])
    assert.deepEqual(errors,[])
    console.log('Missing, retry, cover order and simulated clear OK')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
