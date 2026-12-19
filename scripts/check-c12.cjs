const fs = require('node:fs')
const path = require('node:path')
const {createHash} = require('node:crypto')
const {pathToFileURL} = require('node:url')
const assert = require('node:assert/strict')
const {chromium} = require('playwright')
const dir = path.resolve(__dirname,'../reports/latest-design-comparison')
const frames = require(path.join(dir,'frames.json'))
const groups = new Map()
for(const [key,f] of Object.entries(frames)) {
  const id=key.replace(/-\d+$/,'')
  groups.set(id,(groups.get(id)||0)+1)
  for(const file of [f.design,f.current,f.reference,f.snapshot,f.previous]){
    assert.ok(file && fs.statSync(path.resolve(dir,file)).size>0,key)
  }
  for(const file of [f.current,f.snapshot]){
    assert.equal(createHash('sha256').update(fs.readFileSync(path.resolve(dir,file))).digest('hex'),f.hash,key)
  }
  assert.ok(Date.parse(f.capturedAt) && f.revision.includes('src ') && f.route && f.role && f.state && f.source,key)
  assert.ok(f.results.length===4 && f.results.every(s=>s.endsWith('仅参考')),key)
}
async function main(){
  const browser=await chromium.launch()
  try{
    const page=await browser.newPage()
    const errors=[]
    page.on('pageerror',e=>errors.push(e.message))
    const url=pathToFileURL(path.join(dir,'index.html')).href
    let signed=0, total=0
    for(const [id,count] of groups){
      await page.goto(url+'#'+id)
      await page.waitForFunction(id=>document.querySelector('button.active')?.dataset.id===id,id,{timeout:5000})
      for(const value of ['', 'ref-all','ref-signed']){
        await page.selectOption('select',value)
        const cards=await page.locator('article').count()
        if(value==='ref-signed') signed+=cards
        else assert.equal(cards,count,id)
        if(value==='') {
          total+=cards
          assert.equal(await page.locator('article .results span').count(),4*count)
          assert.equal(await page.locator('footer a').filter({hasText:'上一版'}).count(),count)
        }
        await page.locator('article img').evaluateAll(imgs=>Promise.all(imgs.map(img=>img.decode())))
      }
    }
    assert.deepEqual(errors,[])
    assert.equal(total,Object.keys(frames).length)
    assert.equal(signed,Object.values(frames).filter(f=>f.referenceSource==='H5 · 已登录').length)
    console.log({modules:groups.size,total,signed,errors})
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
