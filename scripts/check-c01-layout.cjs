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
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const data={'client-capabilities':{feature_flags:{module_mall:true,module_mall_trade:true,module_community:true,module_chat:true,module_material:true}},addresses:[],cart:{items:[],total_cents:0}}[key]??{items:[],pagination:{page:1,total:0,last_page:1,has_more:false}}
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
 for(const [route,selector] of [['search','.scene-back'],['bank-card-add','.back'],['cart','.trade-head'],['material','.st-nav'],['chat','.head'],['community-compose','.green-top']]){
 if(process.env.NAV_ONLY&&!process.env.NAV_ONLY.split(',').includes(route))continue
 await page.setViewportSize({width:320,height:740})
 const body=await go('nav-'+route,'pages/'+route+'/index')
 assert.doesNotMatch(body,/无法加载|is not a function/)
 if(route==='community-compose')assert.equal(body.split('发布帖子').length,2)
 const rect=await page.locator(selector).first().boundingBox()
 assert.ok(rect&&rect.y>=0&&rect.y<145&&rect.x>=-1&&rect.x+rect.width<=321,route+JSON.stringify(rect))
 }
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})