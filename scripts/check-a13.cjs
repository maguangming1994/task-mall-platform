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
   const sort=url.searchParams.get('sort')
   const pageNo=Number(url.searchParams.get('page'))
   const items=Array.from({length:53},(_,id)=>({id:String(id),package_count:1,reward_cents:100+id,expected_at:id>50?null:new Date(2000000000000+id*60000).toISOString()}))
   if(sort==='fee')items.reverse()
   if(sort==='all')items.unshift(items.pop())
   const data={runner:{status:'active'},items:items.slice((pageNo-1)*50,pageNo*50),has_more:pageNo===1}
   return route.fulfill({json:{code:0,message:'ok',data}})
 })
 await page.goto('http://127.0.0.1:5173/#/pages-express/runner-hall')
 for(const [title,first] of [['最早送达','1.00'],['酬劳最高','1.52']]){
   await page.getByText(title,{exact:true}).click()
   await page.locator('.reward').first().filter({hasText:first}).waitFor()
   await page.getByText('加载更多').click()
   await page.locator('.reward').nth(52).waitFor()
   assert.equal(new Set(await page.locator('.reward').allTextContents()).size,53)
   assert.equal(await page.getByText('加载更多').count(),0)
   console.log('PASS',title)
 }
 }finally{await browser.close()}
})()
