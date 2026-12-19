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
 const dir=process.env.C12_SHOTS==='1'?'reports/c12/b23/':'reports/b23/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 })
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const data={'client-capabilities':{feature_flags:{},login_methods:['phone']},'legal-documents':['user_agreement','privacy_policy'].map((document_type,i)=>({id:String(i+1),title:i?'隐私政策':'用户服务协议',document_type,content_format:'markdown',content:'阅读示例正文',version:'1.0',effective_at:'2026-01-01'})),pending:[]}[key]??{expires_in:60}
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
 const login='pages/login/index'
 assert.match(await go('dev',login),/本地调试/)
 const path=require('node:path')
 const root=path.resolve('apps/user-app/dist/build/h5')
 await page.route('http://127.0.0.1:5173/**',route=>{
 const url=new URL(route.request().url())
 if(url.pathname.startsWith('/api/'))return route.fallback()
 const file=path.resolve(root,'.'+(url.pathname==='/'?'/index.html':url.pathname))
 if(!file.startsWith(root+path.sep)||!fs.existsSync(file))return route.abort()
 return route.fulfill({path:file})
 })
 assert.doesNotMatch(await go('01',login),/本地调试|DEV|一键填入/)
 await page.locator('input').first().fill('13800000000')
 await page.locator('.code-button').click()
 await page.locator('input').last().fill('123456')
 await shot('02')
 await page.locator('.btn-phone-submit').click()
 await page.locator('.agreement-sheet').waitFor()
 await shot('03')
 await page.locator('.agreement-btn.ghost').click()
 assert.equal(await page.locator('.agree-dot.checked').count(),0)
 await go('04','pages/legal/index')
 assert.match(await go('05','pages/legal-consent/index?mode=read&focus=user_agreement'),/阅读示例正文/)
 await go('06','pages/legal/index?view=permissions')
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})