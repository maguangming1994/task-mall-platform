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
   const items=['released','expired','task_closed',null,'pending','approved','rejected','active'].map((status,i)=>({
     id:String(i),task:{title:'推广位 '+i,status:'published',reward_amount:'1.20'},
     status:i<4?'closed':'active',close_reason:i<4?status:null,
     latest_submission:i>=4&&i<7?{status}:null
   }))
   return route.fulfill({json:{code:0,message:'ok',data:{items}}})
 })
 await page.goto('http://127.0.0.1:5173/#/pages/push-positions/index')
 const cards=page.locator('.claimed-slot')
 await cards.nth(7).waitFor()
 const labels=['已放弃','已到期','任务已关闭','已关闭','待审核','已通过','已驳回','进行中']
 for(const [i,label] of labels.entries()){
   assert.equal(await cards.nth(i).locator('.status').innerText(),label)
   assert.equal(await cards.nth(i).locator('.primary-mini').count(),i>=6?1:0)
 }
 await page.screenshot({path:'reports/a09/status.png',fullPage:true})
 console.log('PASS 8 states and actions')
 } finally {await browser.close()}
})()
