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
 const dir=process.env.C12_SHOTS==='1'?'reports/c12/b22/':'reports/b22/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 let empty=false
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const credits={balance:empty?0:30,reserved:0,available:empty?0:30}
 const capabilities=['copy','image','video'].map((code,i)=>({code,label:['文案','图片','视频'][i],enabled:true,configured:true,status:'ready',templates:[],quota:{limit:5,used:empty?5:i,available:empty?0:5-i,bonus:0,reserved:0},limits:{max_prompt_chars:1000,max_active:2}}))
 const data={'client-capabilities':{feature_flags:{module_ai_lab:true}},catalog:{capabilities,credits,recent_tasks:[],credit_prices:{copy:1,image:5,video_base_5s:10,resolution_multiplier:{}}},account:{credits,wallet:{available_cents:1500}},packages:{items:empty?[]:[10,30].map(n=>({name:n+' 元套餐',id:n,code:String(n),total_credits:n*10,price_cents:n*100,bonus_credits:0}))}}[key]??{items:[],pagination:{page:1,last_page:1}}
 return route.fulfill({json:{code:0,data}})
 })
 const shot=async n=>{
 await page.waitForTimeout(350)
 const t=await page.locator('body').innerText()
 console.log(n,t.replaceAll('\n',' ').slice(0,65),errors)
 await require('./capture-with-source.cjs')(page,dir+n+'.png')
 assert.ok(t.trim(),String(n))
 assert.doesNotMatch(t,/undefined|NaN|暂未取得|加载失败/)
 return t
 }
 const go=async (n,r)=>{

 await page.goto('http://127.0.0.1:5173/?t='+n+'#/'+r)
 await page.waitForTimeout(900)
 return shot(n)
 }
 for(const [i,k] of ['index','tasks','credits','copy','image','video'].entries()){
 const t=await go('0'+(i+1),'pages-ai-lab/'+k)
 if(k==='credits')assert.match(t,/立即购买[\s\S]*余额不足/)
 }
 empty=true
 await go('empty','pages-ai-lab/index')
 await go('no-packages','pages-ai-lab/credits')
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})