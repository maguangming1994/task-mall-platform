const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b07' : process.env.C14_SHOTS ? 'c14-b07' : 'b07')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(8000)
    await page.addInitScript(() => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({
        type: 'object',
        data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', nickname:'小陈', phone_bound: true } },
      }))
      localStorage.setItem('task_mall_module_flags', JSON.stringify({
        type: 'object',
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
      }))
    })
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const base = 'http://127.0.0.1:5173/'
    const shot = async key => {
      await page.waitForTimeout(300)
      await require('./capture-with-source.cjs')(page,path.join(outDir,key+'.png'))
      assert.deepEqual(errors,[])
    }
    const api='http://127.0.0.1:8000/api/v1'
    const products=(await (await fetch(api+'/products')).json()).data.items
    const product=products.find(p=>p.name.includes('能量碗')) || products.find(p=>p.skus.some(s=>s.stock>0))
    const sku=product.skus.find(s=>s.stock>0)
    const items=[true,false].map((valid,i)=>({id:String(i+1),product_name:valid?product.name:'已下架测试商品',sku_name:sku.name,sku_id:sku.id,quantity:1,valid,selected:false,invalid_reason:valid?null:'product_off_shelf',purchase_mode:'cash',unit_cash_amount:1290,source:'platform'}))
    const updates=[]
    await page.route('**/api/v1/**', async route=>{
      const req=route.request(),url=new URL(req.url()),key=url.pathname.split('/').pop()
      if(url.pathname.includes('/products') && req.method()==='GET'){
        const res=await fetch(api+url.pathname.split('/api/v1')[1]+url.search)
        console.log(key,res.status)
        return route.fulfill({status:res.status,json:await res.json()})
      }
      let data=key==='addresses'?[]:{items:[],pages:{},categories:[],payment_methods:[]}
      if(key==='cart'||req.method()==='PUT'){
        if(req.method()==='PUT'){
          updates.push(key)
          items.find(i=>i.id===key).selected=req.postDataJSON().selected
        }
        data={items,summary:{item_count:2,selected_quantity:items.filter(i=>i.selected).length,all_valid:true}}
      }
      return route.fulfill({json:{code:0,data}})
    })
    const go=async route=>{
      await page.goto(base+'?t='+Date.now()+'#/pages/'+route)
      await page.waitForTimeout(1200)
      console.log((await page.locator('body').innerText()).slice(0,65),errors)
    }
    await go('products/index')
    await page.locator('.g-card').first().waitFor()
    await shot('01')
    await page.getByText('为你推荐',{exact:true}).first().evaluate(el=>window.scrollBy(0,el.getBoundingClientRect().top-65))
    await shot('02')
    await go('products/index?view=ranking')
    await page.locator('.r-row').first().waitFor()
    await shot('03')
    await go('product-detail/index?id='+product.id)
    await page.locator('.pick-line').first().waitFor()
    await shot('04')
    await page.locator('.pick-line').first().click()
    await page.locator('.spec-head').waitFor()
    await shot('05')
    await page.locator('.spec-head text,.spec-head uni-text').first().click()
    await page.getByText('商品介绍',{exact:true}).first().evaluate(el=>el.scrollIntoView())
    await shot('06')
    const low=products.find(p=>p.skus[0]?.stock===2)
    assert.ok(low,'需要库存为 2 的本地测试商品')
    await go('product-detail/index?id='+low.id)
    await page.locator('.pick-line').first().click()
    const plus=page.locator('.stepper uni-button').last()
    await plus.click()
    assert.match(await page.locator('.confirm-spec').innerText(),/× 2/)
    assert.ok(await plus.evaluate(el=>el.hasAttribute('disabled')||el.getAttribute('aria-disabled')==='true'))
    await shot('stock-limit')
    await go('cart/index')
    await page.locator('.invalid .cart-ck').click()
    await page.getByText('商品已下架',{exact:true}).first().waitFor()
    await page.waitForTimeout(1800)
    await page.locator('.all').click()
    await page.locator('.all .on').waitFor()
    assert.deepEqual(updates,['1'])
    assert.equal(await page.locator('.invalid .on').count(),0)
    await shot('07')
    await page.locator('.all').click()
    await page.locator('.all .on').waitFor({state:'hidden'})
    assert.deepEqual(updates,['1','1'])
    await go('product-detail/index?id=00000000000000000000000000')
    await page.locator('.missing').waitFor()
    assert.match(await page.locator('.missing').innerText(),/不存在或已下架/)
    await shot('missing')
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
