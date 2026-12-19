const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict')
const {chromium}=require('playwright')
const resolve=id=>require.resolve(id,{paths:[path.resolve('apps/user-app')]})
const vue=require(resolve('vue/compiler-sfc')),ts=require(resolve('typescript'))
const root='apps/user-app/src/'
const files=['components/StoreOptionSheet','components/SharePosterSheet','components/circle/CircleCommentSheet','pages/cart/index','components/admin/AdminReviewSheet']
let admin
for(const file of files){
 const filename=root+file+'.vue'
 const {descriptor,errors}=vue.parse(fs.readFileSync(filename,'utf8'),{filename})
 assert.deepEqual(errors,[])
 const script=vue.compileScript(descriptor,{id:'sheet'})
 assert.deepEqual(vue.compileTemplate({source:descriptor.template.content,filename,id:'sheet'}).errors,[])
 admin={script:ts.transpile(script.content,{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}),html:descriptor.template.content,css:descriptor.styles[0].content}
}
async function run(){
 const browser=await chromium.launch()
 try{
 const page=await browser.newPage({viewport:{width:320,height:480}})
 await page.setContent('<div id="app"></div>')
 await page.addScriptTag({path:resolve('vue/dist/vue.global.js')})
 await page.evaluate(({script,html,css})=>{
 const out={}
 new Function('require','exports',script)(()=>Vue,out)
 const component=out.default
 const setup=component.setup
 component.setup=(props,ctx)=>({...setup(props,ctx)})
 component.template=html.replaceAll('scroll-view','section').replaceAll('<view','<div').replaceAll('</view','</div').replaceAll('<text ','<span ').replaceAll('</text>','</span>')
 const style=document.createElement('style')
 style.textContent='body{margin:0}section{overflow:auto}button{border:0}'+css.replace(/([\d.]+)rpx/g,(_,n)=>n*320/750+'px')
 document.head.append(style)
 window.state=Vue.reactive({busy:false,count:0,closed:0})
 Vue.createApp({render:()=>Vue.h(component,{visible:true,title:'审核说明'.repeat(100),decisions:[{key:'yes',label:'同意'}],requireNote:true,submitting:state.busy,onConfirm:()=>{state.count++;state.busy=true},'onUpdate:visible':()=>state.closed++})}).mount('#app')
 },admin)
 page.setDefaultTimeout(3000)
 assert.ok(await page.locator('.confirm').isDisabled())
 await page.locator('textarea').fill('测试说明')
 await page.evaluate(()=>{const b=document.querySelector('.confirm');b.click();b.click()})
 await page.locator('.mask').click({position:{x:2,y:2}})
 assert.deepEqual(await page.evaluate(()=>[state.count,state.closed]),[1,0])
 await page.evaluate(()=>{state.busy=false})
 await page.locator('.confirm').click()
 assert.equal(await page.evaluate(()=>state.count),2)
 const result=await page.evaluate(()=>{
 const box=document.querySelector('.sheet-body')
 box.scrollTop=box.scrollHeight
 return [box.scrollTop,document.querySelector('.count').getBoundingClientRect().bottom,document.querySelector('.actions').getBoundingClientRect().bottom]
 })
 assert.ok(result[0]>0&&result[1]<result[2]&&result[2]<=480)
 fs.mkdirSync('reports/c04',{recursive:true})
 await page.screenshot({path:'reports/c04/review.png'})
 console.log('5 components compiled; double-click, busy close, retry and scroll passed',result)
 }finally{await browser.close()}
}
run().catch(e=>{console.error(e);process.exitCode=1})