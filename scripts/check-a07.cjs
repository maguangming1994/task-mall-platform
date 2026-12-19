const { chromium } = require('playwright')
const assert = require('node:assert/strict')
;(async () => {
 const browser = await chromium.launch()
 try {
 const page = await browser.newPage({viewport:{width:390,height:844}})
 page.setDefaultTimeout(6000)
 await page.addInitScript(()=>location.protocol==='http:'&&localStorage.setItem('task_mall_auth',JSON.stringify({type:'object',data:{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',phone_bound:true}}})))
 page.on('pageerror',e=>console.error(e.message))
 page.on('console',m=>{if(m.type()==='error') console.log(m.text().slice(0,120))})
 let task, claims=0
 await page.route('**/*',route=>{
   const url=new URL(route.request().url())
   if(url.origin==='http://127.0.0.1:5173'&&!url.pathname.startsWith('/api/'))return route.continue()
   if(url.pathname.endsWith('/claims')) claims++
   const data=url.pathname.endsWith('client-capabilities')?{feature_flags:{module_talent:true}}:url.pathname.endsWith('/me/talent/center')?{is_talent:true,earnings:{total_credited_cents:0},profile:{follower_count:0,display_name:'测试达人',types:[],accounts:[]},level:{code:'L1',name:'新手',score:1,total_play_count:0,total_view_count:0,accepted_task_count:1,progress_percent:10,recent_logs:[],levels:[],rule:{task_score:1,play_score_per_10k:1,view_score_per_10k:1},breakdown:{task_score:1,play_score:0,view_score:0}}}:/\/(tasks|task-claims)\/1$/.test(url.pathname)?task:{items:[]}
   return route.fulfill({json:{code:0,message:'ok',data}})
 })

 for(const [reason,label,path] of [['level_required','等级不足 · 查看等级说明','pages-talent/center?tab=level'],['talent_required','达人专属 · 去认证','pages-talent/apply'],['training_required','先完成培训考核','pages-exam/index?requirement=42'],['ended','已结束','']]){
 task={id:'1',title:'校园活动',description:'测试',tags:[],rules:[],steps:[],rewards:[],can_claim:false,claim_unavailable_reason:reason,training:{requirement_id:'42'}}
 await page.goto('http://127.0.0.1:5173/#/pages/task-detail/index?id=1')
 const btn=page.locator('.ab-main').filter({hasText:label}).first()
 await btn.waitFor()
 if(path){
   await btn.click()
   await page.waitForURL(u=>u.hash.includes(path))
   if(reason==='level_required'){
     await page.getByText(/成长积分 =/).waitFor()
     await page.screenshot({path:'reports/a07/level.png',fullPage:true})
   }
 }else assert.notEqual(await btn.getAttribute('disabled'),null)
 assert.equal(claims,0)
 console.log('PASS',reason)
 await page.goto('about:blank')
 }
 }finally{await browser.close()}
})()
