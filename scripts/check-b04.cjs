const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b04' : 'b04')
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
    const Jimp = require(require.resolve('jimp', { paths:[path.join(__dirname,'../apps/user-app')] }))
    const sheet = await Jimp.read(path.join(__dirname,'../design/最新设计稿/market/market1.jpg'))
    const photos = await Promise.all([[17,200,100,80],[18,304,100,80],[17,407,100,77],[17,508,100,78]].map(rect =>
      sheet.clone().crop(...rect.map(n=>Math.round(n*sheet.bitmap.width/1200))).getBufferAsync(Jimp.MIME_JPEG)))
    const states = ['pending_payment','paid','shipped','completed']
    let role = 'buyer'
    const rows = () => states.map((status,i)=>({
      id:String(i+1),item_id:String(i+1),title:['考研英语资料','无线耳机','头戴耳机','平板电脑'][i],
      status,role,trade_type:i===1?'meetup':'mail',view_count:25,item_condition_label:'九成新',condition_label:'九成新',audit_status:'approved',
      price:'1500.00',shipping_fee:'0.00',total_amount:'1500.00',created_at:'2026-12-18 10:30:00',
      counterparty:{id:'2',nickname:role==='buyer'?'陈同学':'李同学',avatar:null},cover_url:'/api/v1/photo-'+i,
    }))
    await page.route('**/api/v1/**',route=>{
      const url = new URL(route.request().url())
      const key = url.pathname.split('/').pop()
      if(key.startsWith('photo-')) return route.fulfill({body:photos[Number(key.slice(-1))],contentType:'image/jpeg'})
      if(key==='orders') role = url.searchParams.get('role')
      const data = key==='orders'?{items:rows()}:key==='my-items'?{items:rows().map(r=>({...r,status:url.searchParams.get('status')||'on_sale'})),pagination:{total:4}}:rows()[Number(key)-1]||{}
      return route.fulfill({json:{code:0,message:'ok',data}})
    })
    const check = async (selector,key,pattern) => {
      await page.locator(selector+' img').first().waitFor({state:'attached'})
      await shot(key)
      const urls = await page.locator(selector+' img').evaluateAll(imgs=>imgs.map(img=>img.src))
      assert.deepEqual(urls.map(url=>url.split('photo-').pop()),key.startsWith('06')?[key.slice(-1)]:['0','1','2','3'])
      assert.match(await page.locator('body').innerText(),pattern)
      assert(await page.locator(selector+' img').evaluateAll(imgs=>imgs.every(img=>img.naturalWidth>0)))
    }
    await visit('-my/index','mine')
    await check('.my-cover','04-my',/下架/)
    for (const who of ['buyer','seller']) {
      await visit('-orders/index?role='+who,who)
      await check('.or-cover','05-'+who,who==='buyer'?/陈同学/:/李同学/)
      assert.equal(await page.locator('.or-pay').count(),who==='buyer'?1:0)
      for (const [i,pattern] of (who==='buyer'?[/立即付款/,/待交付/,/确认收货/,/已完成/]:[/待付款/,/确认交付/]).entries()){
        await visit('-order-detail/index?id='+(i+1),who+i)
        await check('.od-item-cover','06-'+who+i,pattern)
        assert.match(await page.locator('body').innerText(),who==='buyer'?/联系卖家/:/联系买家/)
        if(who==='seller') assert.doesNotMatch(await page.locator('body').innerText(),/立即付款/)
      }
    }
    console.log('B04 mock photos, roles and actions OK')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
