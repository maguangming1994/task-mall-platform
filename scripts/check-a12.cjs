const { chromium } = require('playwright')
const assert = require('node:assert/strict')
;(async () => {
 const browser = await chromium.launch()
 try {
 const page = await browser.newPage({viewport:{width:390,height:844}})
 page.setDefaultTimeout(6000)
 await page.addInitScript(()=>location.protocol==='http:'&&localStorage.setItem('task_mall_auth',JSON.stringify({type:'object',data:{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',phone_bound:true}}})))
 page.on('pageerror',e=>console.error(e.message))

 let print_status
 await page.route('**/*',route=>{
   const url=new URL(route.request().url())
   if(url.origin==='http://127.0.0.1:5173'&&!url.pathname.startsWith('/api/'))return route.continue()
   return route.fulfill({json:{code:0,message:'ok',data:{id:'1',order_no:'test',status:'pending_accept',paid_at:'2026-12-18T10:00:00+08:00',print_status,events:[],items:[],package_count:1,reward_cents:100,total_cents:100}}})
 })
 for(const [state,copy] of [['not_configured','未启用小票打印'],['pending','小票待打印'],['printed','小票已打印'],['failed','无需重复付款'],[null,'暂无小票打印记录']]){
  print_status=state
  await page.goto('http://127.0.0.1:5173/#/pages-express/detail?id=1')
  await page.getByText(new RegExp(copy)).waitFor()
  const text=await page.locator('body').innerText()
  assert.match(text,/支付成功/)
  assert.doesNotMatch(text,/支付失败/)
  console.log('PASS',state)
  await page.screenshot({path:'reports/a12/'+state+'.png',fullPage:true})
  await page.goto('about:blank')
 }
 }finally{await browser.close()}
})()
