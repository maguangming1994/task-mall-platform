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
 const dir='reports/c07/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 })
 const img='/static/icons/cat-study.svg'
 const items=['海风手册','岛屿合集','夜航笔记','白色方盒'].map((name,i)=>({name,id:'fresh'+i,category:i===3?null:{id:'study',name:'图书'},gallery_images:i===0?[{url:'/static/mine/gift.svg'}]:i===1?[{url:'/static/broken.png'},{url:'/static/mine/chat.svg'}]:i===2?[{url:'/static/broken2.png'}]:[],skus:[{id:'sku'+i,sku_code:'FRESH-'+i,stock:3,purchase_options:[{id:'price',enabled:true,purchase_mode:'cash',cash_amount:300,points:0}]}]}))
 await page.route('**/static/broken*.png',r=>r.fulfill({status:404,body:''}))
 await page.route('**/api/v1/**',r=>{
 const key=new URL(r.request().url()).pathname.split('/').pop()
 const data={'client-capabilities':{feature_flags:{module_mall:true,module_mall_trade:true}},products:{items},cart:{items:[]},appearance:{mall:{}}}[key]??items.find(i=>i.id===key)??{items:[],pagination:{}}
 return r.fulfill({json:{code:0,data}})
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
 await go('list','pages/products/index')
 const images=async()=>page.locator('uni-image img').evaluateAll(nodes=>nodes.filter(i=>i.naturalWidth).map(i=>new URL(i.src).pathname))
 const list=await images()
 console.log([...new Set(list)])
 for(const src of ['/static/mine/gift.svg','/static/mine/chat.svg',img,'/static/community-ui/bag.svg'])assert.ok(list.includes(src),src)
 await go('detail','pages/product-detail/index?id=fresh1')
 await page.locator('.hero-img img').first().waitFor({state:'attached'})
 assert.ok((await images()).includes('/static/mine/chat.svg'))
 await go('fallback','pages/product-detail/index?id=fresh2')
 await page.locator('.hero-placeholder').waitFor()
 assert.ok((await images()).includes(img))
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})