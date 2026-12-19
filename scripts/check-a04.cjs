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
   const status=url.searchParams.get('status')
   const items=(status==='in_progress'?['accepted','picked_up']:status==='delivered'?['delivered']:[]).map(state=>({id:state,order_no:state,status:state,total_cents:300,pickup_site:'校门',deliver_address:'宿舍楼'}))
   return route.fulfill({json:{code:0,message:'ok',data:{items}}})
 })
 await page.goto('http://127.0.0.1:5173/#/pages-express/index')
 for(const label of ['进行中','待确认']){
   await page.locator('.chip').filter({hasText:label}).click()
   await page.getByText(label==='进行中'?/picked_up/:/delivered/).waitFor()
   const body=await page.locator('body').innerText()
   if(label==='进行中') assert.match(body,/accepted/)
   else assert.doesNotMatch(body,/accepted|picked_up/)
   console.log('PASS',label)
   await page.screenshot({path:'reports/a04/'+label+'.png',fullPage:true})
 }
 } finally {await browser.close()}
})()
