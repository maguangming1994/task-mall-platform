const fs=require('node:fs')
const path=require('node:path')
const vue=require(require.resolve('vue/compiler-sfc',{paths:[path.resolve('apps/user-app')]}))
const root='apps/user-app/src/'
const files=require('../reports/c01/routes.json').map(r=>r.route+'.vue').concat(['components/circle/CirclePageShell.vue','components/TradeThumb.vue','components/decoration/DecorationRenderer.vue'])
let count=0
for(const file of files){
 if(process.env.IC_NEXT&&!/pages-store|CirclePageShell|product-detail|material-post|bank-cards|second-hand|sh-user|user-profile|user-activity|products|publisher|material\/index/.test(file))continue
 const source=fs.readFileSync(root+file,'utf8')
 if(!/vertical-align:middle;flex:none|home-v13-king-icon-img/.test(source))continue
 for(const match of source.matchAll(/src="(\/static\/[^"]+)"[^>]+vertical-align:middle;flex:none/g)){
 if(!fs.existsSync(root+match[1]))throw Error(match[1])
 }
 const {descriptor,errors}=vue.parse(source,{filename:file})
 if(errors.length)throw errors[0]
 if(descriptor.scriptSetup)vue.compileScript(descriptor,{id:'nav'})
 const result=vue.compileTemplate({source:descriptor.template.content,filename:file,id:'nav'})
 if(result.errors.length)throw result.errors[0]
 count++
}
console.log('compiled icon SFCs:',count)
const {chromium}=require('playwright')
const assert=require('node:assert/strict')

async function main(){
 const browser=await chromium.launch()
 try{
 const page=await browser.newPage({viewport:{width:390,height:844}})
 const errors=[]
 page.on('pageerror',e=>errors.push(e.message))
 page.setDefaultTimeout(3500)
 const dir='reports/c03/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const data=key==='bank-cards'?{items:[{id:'demo',bank_name:'测试银行',last_four:'1234',is_default:true}]}:key==='client-capabilities'?{feature_flags:{module_community:true,module_mall:true,module_community_post:true}}:{items:[],pagination:{page:1,total:0,has_more:false}}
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
 for(const name of (process.env.IC_NEXT?['bank-cards']:['bank-card-add','community-product-picker','bank-cards'])){
 await go(name,'pages/'+name+'/index')
 const icons=page.locator('uni-image[style*="vertical-align"] img')
 assert.ok(await icons.count()>0)
 assert.ok(await icons.evaluateAll(a=>a.every(i=>i.complete&&i.naturalWidth>0)))
 }
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})