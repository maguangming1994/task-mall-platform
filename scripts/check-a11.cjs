const { chromium } = require('playwright')
const assert = require('node:assert/strict')
;(async () => {
 const browser = await chromium.launch()
 try {
 const page = await browser.newPage({viewport:{width:390,height:844}})
 page.setDefaultTimeout(6000)
 await page.addInitScript(()=>location.protocol==='http:'&&localStorage.setItem('task_mall_auth',JSON.stringify({type:'object',data:{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',phone_bound:true}}})))
 page.on('pageerror',e=>console.error(e.message))

 let status
 await page.route('**/*',route=>{
   const url=new URL(route.request().url())
   if(url.origin==='http://127.0.0.1:5173'&&!url.pathname.startsWith('/api/'))return route.continue()
   return route.fulfill({json:{code:0,message:'ok',data:{runner:{status,reject_reason:'校区资料待复核'},items:[]}}})
 })
 for(status of ['suspended','rejected']){
   for(const name of ['runner-hall','runner-apply']){
     await page.goto('http://127.0.0.1:5173/#/pages-express/'+name)
     await page.getByText(/校区资料待复核/).first().waitFor()
     const content=await page.locator('body').innerText()
     await page.screenshot({path:'reports/a11/'+name+'-'+status+'.png',fullPage:true})
     if(status==='suspended'){
       assert.doesNotMatch(content,/提交申请|申请成为跑腿员/)
       await page.locator('.notice-btn,.submit').filter({hasText:'联系客服'}).click()
       await page.waitForURL(u=>u.hash.includes('support/index?panel=contact'))
     }else assert.match(content,/重新申请|提交申请/)
     console.log('PASS',name,status)
     await page.goto('about:blank')
   }
 }
 }finally{await browser.close()}
})()
