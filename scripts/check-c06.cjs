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
 const dir='reports/c06/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 if(!location.search.includes('guest'))save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 let fail=true
 const pages=[]
 await page.route('**/api/v1/**',r=>{
 const u=new URL(r.request().url()),key=u.pathname.split('/').pop()
 const n=Number(u.searchParams.get('page')||1)
 if(key==='tasks')pages.push(n)
 if(fail&&['tasks','bank-cards','account'].includes(key))return r.fulfill({status:503,json:{code:503,message:'服务繁忙'}})
 const data={'client-capabilities':{feature_flags:{}},account:{wallet:{available_cents:700},credits:{available:9}},tasks:{items:[{id:String(n),title:'记录'+n,capability:'copy',created_at:new Date().toISOString(),status:'succeeded'}],pagination:{page:n,last_page:2}}}[key]??{items:[]}
 return r.fulfill({json:{code:0,data}})
 })
 const shot=async n=>{
 await page.waitForTimeout(350)
 const t=await page.locator('body').innerText()
 console.log(n,t.replaceAll('\n',' ').slice(0,65),errors)
 await page.screenshot({path:dir+n+'.png'})
 assert.ok(t.trim(),String(n))
 assert.doesNotMatch(t,/undefined|NaN|暂未取得/)
 return t
 }
 const go=async (n,r)=>{

 await page.goto('http://127.0.0.1:5173/?t='+n+'#/'+r)
 await page.waitForTimeout(900)
 return shot(n)
 }
 if(process.env.GUEST_ONLY){
  const t=await go('guest','pages/bank-cards/index')
 assert.match(t,/登录后查看银行卡/)
 await page.locator('.retry').click()
 await page.waitForURL(/pages\/login\/index/)
 await page.goBack()
 await page.locator('.retry').waitFor()

 return
 }
 const retry=page.locator('.feedback .retry')
 for(const [name,url,ok] of [['bank','pages/bank-cards/index',/暂无绑定银行卡/],['credits','pages-ai-lab/credits',/9/],['tasks','pages-ai-lab/tasks',/记录1/]]){
 fail=true
 await go(name,url)
 await retry.waitFor()
 assert.doesNotMatch(await page.locator('body').innerText(),/暂无绑定|暂无生成|钱包余额/)
 fail=false
 await retry.click()
 await page.getByText(ok).first().waitFor()
 await shot(name+'-ok')
 }
 fail=true
 await page.locator('.tasks-more').click()
 await retry.waitFor()
 assert.equal(await page.locator('.tasks-row').count(),1)
 fail=false
 await retry.click()
 await page.getByText('记录2').waitFor()
 assert.deepEqual(pages,[1,1,2,2])
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})