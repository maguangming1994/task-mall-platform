const {chromium}=require('playwright')
const assert=require('node:assert/strict')
const fs=require('fs')
async function main(){
 const browser=await chromium.launch()
 try{
 const page=await browser.newPage({viewport:{width:390,height:844}})
 const errors=[]
 page.on('pageerror',e=>errors.push(e.message))
 page.setDefaultTimeout(3500)
 const dir='reports/c01/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 await page.addInitScript(()=>localStorage.setItem('task_mall_active_circle',JSON.stringify({type:'object',data:{id:'demo',name:'校园读书会',role:'member'}})))
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const data={'client-capabilities':{feature_flags:{module_circle:true,module_exam:true,module_tasks:true,module_lottery:true}},'legal-documents':[],pending:[],requirements:{items:[]}}[key]??{items:[],pagination:{},prizes:[],records:[]}
 return route.fulfill({json:{code:0,data}})
 })
 const shot=async n=>{
 await page.waitForTimeout(350)
 const t=await page.locator('body').innerText()
 console.log(n,t.replaceAll('\n',' ').slice(0,65),errors)
 await page.screenshot({path:dir+n+'.png'})
 assert.ok(t.trim(),String(n))
 assert.doesNotMatch(t,/undefined|NaN|暂未取得|加载失败/)
 return t
 }
 const go=async (n,r)=>{

 await page.goto('http://127.0.0.1:5173/?t='+n+'#/'+r)
 await page.waitForTimeout(900)
 return shot(n)
 }
 if(!process.env.ONLY_TASK){
 await go('permissions','pages/legal/index?view=permissions')
 assert.equal(await page.getByText('授权管理',{exact:true}).count(),1)
 await page.locator('.back-docs').click()
 await page.waitForURL(/legal\/index$/)
 const t=await go('exam','pages-exam/index?from=circle')
 assert.equal(t.split('圈内考试').length,2)
 }
 for(const width of [320,390]){
 await page.setViewportSize({width,height:760})
 await go('records-'+width,'pages/lottery/index?view=records')
 const header=page.locator('.task-header')
 await header.waitFor()
 const button=header.locator('uni-button').first()
 const box=await button.boundingBox()
 const title=await header.locator('uni-text').first().boundingBox()
 assert.ok(box.x+box.width<=title.x&&title.x+title.width<=width)
 await button.click()
 await page.waitForURL(/lottery\/index$/)
 await button.click()
 await page.waitForURL(/tasks\/index$/)
 }
 console.log(errors)
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})