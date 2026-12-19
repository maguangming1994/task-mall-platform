const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b24' : 'b24')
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
    const item={id:'i1',product_id:'p1',sku_id:'s1',product_name:'校园保温杯',sku_name:'薄荷绿',quantity:1,paid_cash_amount:3200,paid_points:0,unit_cash_amount:3200,unit_points:0,purchase_mode:'cash',selected:true,valid:true,refundable_cash_amount:3200,refundable_points:0,remaining_refundable_quantity:1,after_sale_workflow:{allowed:true,available_service_types:['refund_only'],recommended_service_type:'refund_only'}}
    const time='2026-12-18T10:00:00+08:00'
    const order={id:'m1',order_no:'TEST20261218',status:'fulfilled',items:[item],fulfillment_type:'logistics',created_at:time,paid_at:time,paid_cash_amount:3200,paid_points:0,total_cash_amount:3200,total_points:0,shipping_amount:0,payable_cash_amount:3200,payable_points:0,items_cash_amount:3200,items_points:0,fulfillments:[{id:'f2',method:'logistics',status:'delivered',carrier_name:'校园快递',tracking_no:'TEST5678',fulfilled_at:'2026-12-18T11:00:00+08:00'},{id:'f',method:'logistics',status:'shipped',carrier_name:'校园快递',tracking_no:'TEST1234',fulfilled_at:time}]}
    await page.addInitScript(()=>Object.defineProperty(navigator,'clipboard',{value:{writeText:async text=>{
      if(window.rejectCopy) throw new Error('clipboard unavailable')
      window.demoCopy=text
    }}}))
    const card=index=>({index,content:'DEMO-'+index,fields:[{key:'account',value:'测试样例'+index,label:'账号'},{key:'demo',label:'演示字段',sensitive:true,value:'DEMO-'+index}]})
    const delivery=(id,n)=>({id,method:'virtual_delivery',status:'delivered',fulfilled_at:time,virtual_delivery:{delivery_type:'card_key',cards:Array.from({length:n},(_,i)=>card(i+1))}})
    order.status='completed'
    order.fulfillment_type='virtual_delivery'
    await page.route('**/api/v1/**',async route=>{
      const key=route.request().url().split('/api/v1/')[1]
      if(/^(card-key-zone|products)(\/|\?|$)/.test(key)&&route.request().method()==='GET'){
        const res=await fetch('http://127.0.0.1:8000/api/v1/'+key)
        return route.fulfill({status:res.status,json:await res.json()})
      }
      return route.fulfill({json:{code:0,data:key==='orders/m1'?order:{items:[],pages:{}}}})
    })
    if(!process.env.D21_CHECK){
      await page.goto(base+'#/pages/card-key-zone/index')
      const first=page.locator('.card .name').first()
      await first.waitFor()
      item.product_name=await first.innerText()
      item.sku_name='演示规格'
      await page.waitForFunction(()=>document.querySelector('.hero-sky img')?.naturalWidth>0)
      await shot('01')
      await first.click()
      await page.getByText('交付说明',{exact:true}).waitFor()
      await page.getByText('卡密包含',{exact:false}).first().evaluate(el=>el.scrollIntoView({block:'center'}))
      await shot('02')
    }
    for(const n of [1,2]){
      item.quantity=n
      order.fulfillments=[delivery('one',n)]
      if(n===2)order.fulfillments.push(delivery('two',1))
      await page.goto(base+'?n='+n+'#/pages/order-detail/index?id=m1')
      await page.locator('.keycard-title').first().waitFor()

      const buttons=page.locator('.key-act:not(.primary)')
      assert.equal(await buttons.count(),n===1?1:3)
      assert.doesNotMatch(await page.locator('body').innerText(),/DEMO-/)
      if(process.env.D21_CHECK){
        for(let i=0;i<await buttons.count();i++){
          await buttons.nth(i).click()
          const visible=page.getByText(/^DEMO-/)
          assert.equal(await visible.count(),1)
          const expected=await visible.innerText()
          await page.evaluate(()=>{window.demoCopy=null})
          await page.locator('.key-copy').nth(i).click()
          await page.locator('.key-toast').waitFor()
          assert.ok(await page.evaluate(value=>window.demoCopy===value,expected))
          await buttons.nth(i).click()
          assert.equal(await visible.count(),0)
        }
        await page.locator('.key-toast').waitFor({state:'hidden'})
        await page.evaluate(()=>{window.rejectCopy=true;document.execCommand=()=>false})
        await page.locator('.key-copy').first().click()
        await page.getByText('复制失败，请重试',{exact:true}).first().waitFor()
        assert.equal(await page.locator('.key-toast').count(),0)
        await page.getByText('复制失败，请重试',{exact:true}).first().waitFor({state:'hidden'})
        await page.locator('.key-act.primary').first().click()
        await page.getByText('复制失败，请重试',{exact:true}).first().waitFor()
        assert.equal(errors.length,0)
        console.log('D21 masked/reveal/copy/failure OK',await buttons.count())
        continue
      }
      if(n===1){await shot('03');continue}
      await buttons.first().click()
      assert.equal(await page.getByText('DEMO-1',{exact:true}).count(),1)
      await page.locator('.key-copy').first().click()
      await page.locator('.key-toast').waitFor()
      assert.equal(await page.evaluate(()=>window.demoCopy),'DEMO-1')
      await shot('04')
      await buttons.first().click()
      await page.locator('.key-toast').waitFor({state:'hidden'})
      assert.doesNotMatch(await page.locator('body').innerText(),/DEMO-/)
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
