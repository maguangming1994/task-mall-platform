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
 const dir='reports/c02/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 let flags={}
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const data={'client-capabilities':{feature_flags:flags},'app-navigation':{items:[],style:{}},'icon-configs':{items:[]}}[key]??{items:[],pagination:{page:1,last_page:1,has_more:false}}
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
 const active=page.locator('.tabbar-item.active')
 const tabs=page.locator('.tabbar-item')
 for(const mode of ['full','limited','closed']){
 flags={module_community:true,module_tasks:mode==='full',module_task_publish:true,module_mall:mode==='full',module_community_ad:false,module_community_post:mode!=='closed'}
 await go(mode,'pages/community/index')
 console.log(await tabs.allTextContents())
 assert.equal(await active.count(),1)
 assert.match(await active.innerText(),/社区/)
 assert.equal(await tabs.count(),mode==='full'?5:3)
 await active.click()
 await shot(mode+'-publish')
 assert.equal(await page.locator('.publish-primary').count(),mode==='closed'?0:1)
 for(const cls of ['mall','task'])assert.equal(await page.locator('.publish-option.'+cls).count(),mode==='full'?1:0)
 assert.equal(await page.locator('.sheet-mask').count(),mode==='closed'?0:1)
 }
 flags={module_mall:true,module_tasks:true,module_community:false}
 await page.setViewportSize({width:320,height:640})
 await go('help','pages/support/index')
 const bar=page.locator('.tabbar')
 await bar.waitFor()
 await page.evaluate(()=>window.scrollTo(0,document.documentElement.scrollHeight))
 await shot('end')
 const spacer=await page.locator('.tabbar-spacer').boundingBox()
 const icon=await bar.locator('.featured .tabbar-icon-wrap').boundingBox()
 assert.ok(spacer.y<=icon.y)
 assert.doesNotMatch(await bar.innerText(),/社区/)
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})