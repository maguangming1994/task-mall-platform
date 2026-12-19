const { chromium } = require('playwright')
const assert = require('node:assert/strict')
;(async () => {
 const browser = await chromium.launch()
 try {
 const page = await browser.newPage({viewport:{width:390,height:844}})
 page.setDefaultTimeout(6000)
 await page.addInitScript(()=>location.protocol==='http:'&&localStorage.setItem('task_mall_auth',JSON.stringify({type:'object',data:{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',phone_bound:true}}})))
 page.on('pageerror',e=>console.error(e.message))
 let task
 await page.route('**/*',route=>{
   const url=new URL(route.request().url())
   if(url.origin==='http://127.0.0.1:5173'&&!url.pathname.startsWith('/api/'))return route.continue()
   const data=/\/(tasks|task-claims)\/1$/.test(url.pathname)?task:{items:[]}
   return route.fulfill({json:{code:0,message:'ok',data}})
 })
 for(const [i,mode] of ['claim_and_submit','claim_and_auto_verify','auto_enroll'].entries()){
 task={id:'1',task_id:'1',title:'校园活动',description:'参加活动',tags:[],rules:[],rewards:[],attachment_rules:{},steps:[{id:'1',title:'完成签到',description:'活动现场签到',input_type:i?'none':'image'}],participation_mode:mode,enrollment_source:i===2?'system':'manual',status:'claimed',can_claim:i!==2,remaining_reward_slots:4,submission_limit:2,submission_count:0,completion_deadline_at:new Date(Date.now()+3600000).toISOString(),progress:{current:1,target:2,percent:50}}
 for(const name of ['detail','claim']){
 await page.goto('http://127.0.0.1:5173/#/pages/task-'+name+'/index?id=1')
 const body = page.locator('body')
 await page.getByText('完成签到',{exact:false}).first().waitFor()
 const content = await body.innerText()
 assert.match(content,name==='detail' ? [/立即接单/,/接单并自动核验/,/系统自动加入/][i] : [/去填写/,/自动核验/,/系统加入/][i])
 if(i) assert.doesNotMatch(content,/去填写|提交审核|待提交|需要上传截图凭证/)
 if(name==='claim'){
   if(i){
     assert.match(content,/当前 1 \/ 2/)
     task.progress={current:2,target:2,percent:100}
     await page.getByText('刷新进度').click()
     await page.getByText('当前 2 / 2').waitFor()
   }else{
     await page.getByText('去填写').click()
     await page.getByText('提交审核').first().waitFor()
   }
 }
 console.log('PASS',mode,name)
 await page.screenshot({path:'reports/a02/'+mode+'-'+name+'.png',fullPage:true})
 await page.goto('about:blank')
 }
 }
 } finally {await browser.close()}
})()
