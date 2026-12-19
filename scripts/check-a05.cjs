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
   const extra=Object.fromEntries(['pickup_site','pickup_code','deliver_address','deliver_building','contact_phone','contact_name','campus_address_path','package_info'].map(k=>[k,'PRIVATE']))
   const data={runner:{status:'active'},items:[{id:'1',package_count:2,reward_cents:450,expected_at:null,...extra}]}
   return route.fulfill({json:{code:0,message:'ok',data}})
 })
 await page.goto('http://127.0.0.1:5173/#/pages-express/runner-hall')
 await page.getByText('立即接单').waitFor()
 const body=await page.locator('body').innerText()
 assert.match(body,/4\.50/)
 assert.match(body,/2件/)
 assert.doesNotMatch(await page.locator('body').innerHTML(),/PRIVATE/)
 await page.screenshot({path:'reports/a05/hall.png',fullPage:true})
 console.log('PASS hall')
 } finally {await browser.close()}
})()
