const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b08' : process.env.C14_SHOTS ? 'c14-b08' : 'b08')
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
    const virtual={...order,id:'m2',order_no:'TEST20261219',fulfillment_type:'virtual_delivery',items:[{...item,product_name:'校园兑换券'}],fulfillments:[{id:'v',method:'virtual_delivery',status:'delivered',virtual_delivery:{redeem_code:'DEMO1234'},fulfilled_at:time}]}
    const refund={id:'r',order_no:order.order_no,refund_no:'TEST01',status:'submitted',service_type:'refund_only',reason_name:'商品破损',refund_cash_amount:3200,refund_points:0,created_at:time}
    const data={'upload-tickets':{upload_url:base+'api/v1/mock-upload',file_id:'proof1',headers:{}},complete:{status:'clean'},account:{available_amount:5000},orders:{items:[order,virtual],pagination:{last_page:1}},m1:order,m2:virtual,refunds:{items:[refund]},'after-sale-reasons':{items:[{name:'商品破损',code:'broken',evidence_required:true}]},cart:{items:[{...item,fulfillment_type:'virtual_delivery'}],summary:{selected_quantity:1,item_count:1,all_valid:true}},addresses:[]}
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      return route.fulfill({json:{code:0,data:data[key]??{items:[],pages:{},payment_methods:[{code:'wallet',label:'余额支付',enabled:true}]}}})
    })
    const routes=['checkout/index','payment-result/index?orderId=m1','orders/index','order-detail/index?id=m2','order-detail/index?id=m1','after-sales/index','after-sale-apply/index?orderId=m1&itemId=i1&type=refund_only','after-sale-detail/index?id=r&type=refund']
    routes.push(routes[7],routes[7])
    for(const [i,r] of routes.entries()){
      if(i>7) refund.status=i===8?'processing':'succeeded'
      await page.goto(base+'?t='+i+'#/pages/'+r)
      await page.waitForTimeout(850)
      console.log(i+8,errors)
      const body=await page.locator('body').innerText()
      assert.doesNotMatch(body,/NaN|undefined/)
      assert.ok(body.includes(['确认订单','支付成功','我的订单','DEMO1234','TEST1234','查看售后进度','上传凭证','待审核','退款正在处理','退款已处理完成'][i]))
      if(i===4) assert.equal(await page.locator(".fulfillment-row").count(),2)
      if(i>7) assert.doesNotMatch(body,/正在审核/)
      if(i===6){
        await page.locator('.picker-value').click()
        await page.locator('.uni-picker-action-confirm').click()
        await page.getByText('必须上传',{exact:true}).waitFor()
        assert.ok(await page.locator('.submit-btn').evaluate(el=>el.hasAttribute('disabled')||el.getAttribute('aria-disabled')==='true'))
      }
      if(i===6){
        const chooser=page.waitForEvent('filechooser')
        await page.locator('.evidence.add').click()
        await (await chooser).setFiles(path.join(outDir,'08.png'))
        await page.locator('.evidence-del').waitFor()
        const disabled=()=>page.locator('.submit-btn').evaluate(el=>el.hasAttribute('disabled')||el.getAttribute('aria-disabled')==='true')
        assert.equal(await disabled(),false)
        await shot('evidence')
        await page.locator('.evidence-del').click()
        assert.equal(await disabled(),true)
      }
      await shot(String(i+8).padStart(2,'0'))
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
