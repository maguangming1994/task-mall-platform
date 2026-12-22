const {chromium}=require('playwright')
const assert=require('node:assert/strict')
const fs=require('node:fs')
;(async()=>{
const browser=await chromium.launch({channel:'chrome'})
try{
const p=await browser.newPage({viewport:{width:1440,height:925}})
p.setDefaultTimeout(3000)
const errors=[]
p.on('pageerror',e=>errors.push(e.message))
const base='http://127.0.0.1:5198/design/supplier-center/index.html'
const go=async hash=>{await p.goto(base+'#'+hash);await p.waitForFunction(h=>document.querySelector('nav .on')?.hash==='#'+h,hash)}
const click=async label=>p.getByText(label,{exact:true}).last().click()
const accept=async()=>p.locator('dialog button.primary').click()
const dir='reports/supplier-design/'
fs.mkdirSync(dir,{recursive:true})
for(const width of [1440,390,320]){
await p.setViewportSize({width,height:925})
for(const r of ['platform','supplier'])for(const t of ['home','people','box','buy','task','order','fund','shop','api','shield']){
await go(r+'/'+t)
assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),[width,r,t].join('/'))
if(t==='home'&&width===1440||t==='buy'&&width===390)await p.screenshot({path:dir+r+'-'+t+'.png'})
}}
await p.setViewportSize({width:1280,height:880})
await go('platform/buy')
await click('＋ 发布采购需求')
await accept()
await click('切到供应商报价')
await click('提交报价')
await accept()
await click('抢最后一份')
await accept()
await go('platform/buy')
await click('截止报价并开标')
await click('确认定标')
await accept()
await go('supplier/order')
assert.ok((await p.locator('#page').innerText()).includes('迎新礼包'))
for(const [t,r,label] of [
['people','platform','通过资质审核'],['people','supplier','签署模拟协议'],
['box','supplier','提报帆布袋'],['box','platform','审核上架'],
['task','platform','通过并冻结 ¥5,000'],['task','platform','授权转包'],['task','supplier','确认承接'],['task','platform','派发探店任务'],['task','supplier','验收 80 单'],
['order','supplier','模拟发货'],['order','platform','确认签收并发起售后'],['order','supplier','确认退货退款'],
['fund','supplier','确认账单'],['fund','platform','复核并模拟付款'],
['shop','supplier','提交活动'],['shop','platform','批准活动'],['api','supplier','查单并重试']]){
await go(r+'/'+t);await click(label);await accept()
}
await go('supplier/task')
assert.ok(!(await p.locator('#page').innerText()).includes('毛利'))
await click('重置');await accept()
assert.deepEqual(errors,[])
console.log('PASS 60 views, cross-role flows, reset')
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
