const { chromium } = require('playwright')
const assert = require('node:assert/strict')
;(async () => {
 const browser = await chromium.launch()
 try {
 const page = await browser.newPage({viewport:{width:390,height:844}})
 page.setDefaultTimeout(6000)
 await page.addInitScript(()=>location.protocol==='http:'&&localStorage.setItem('task_mall_auth',JSON.stringify({type:'object',data:{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',phone_bound:true}}})))
 page.on('pageerror',e=>console.error(e.message))

 await page.route('**/*',route=>{
   const url=new URL(route.request().url())
   if(url.origin==='http://127.0.0.1:5173'&&!url.pathname.startsWith('/api/'))return route.continue()
   const data={items:[],tasks:[],levels:[],level:{code:'A1',coefficient:1,team_bonus_rate:0},wallet:{total_commission:'10.34',month_commission:'8.00',pending_amount:'2.34',settled_amount:'8.00',available_amount:'13.79'},withdrawable_amount:1379,frozen_amount:0,daily_count_limit:3,daily_count_remaining:3,daily_amount_limit:500000}
   return route.fulfill({json:{code:0,message:'ok',data}})
 })
 for(const name of ['push-center','push-earnings','withdraw']){
   await page.goto('http://127.0.0.1:5173/#/pages/'+name+'/index')
   await page.waitForTimeout(1300)
   const body=await page.locator('body').innerText()
   console.log(name,body.slice(0,160))
   assert.doesNotMatch(body,/NaN/)
   assert.match(body,/13\.79/)
   if(name!=='withdraw') for(const value of ['累计地推佣金','10.34','本月佣金','8.00','2.34','待结算','已结算']) assert.ok(body.includes(value),value)
   await page.screenshot({path:'reports/a03/'+name+'.png',fullPage:true})
   await page.goto('about:blank')
 }
 } finally {await browser.close()}
})()
