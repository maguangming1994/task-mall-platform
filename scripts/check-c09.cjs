const assert=require('node:assert/strict')
const fs=require('node:fs')
const http=require('node:http')
const {chromium}=require('playwright')
async function run(){
 const requests={slow:0,recover:0}
 const img=fs.readFileSync('apps/user-app/src/static/mine/gift.svg')
 const srv=http.createServer((req,res)=>{
 const id=req.url.slice(1)
 if(!Object.hasOwn(requests,id)){res.writeHead(404);return res.end()}
 requests[id]++
 res.setHeader('Access-Control-Allow-Origin','*')
 if(id==='recover'&&requests.recover===1){
 res.writeHead(503,{'Cache-Control':'no-store'});return res.end()
 }
 setTimeout(()=>{
 res.writeHead(200,{'Content-Type':'image/svg+xml','Cache-Control':'public, max-age=600'})
 res.end(img)
 },id==='slow'?800:0)
 })
 await new Promise(resolve=>srv.listen(0,'127.0.0.1',resolve))
 let browser
 try{
 browser=await chromium.launch()
 const page=await browser.newPage({viewport:{width:390,height:844}})
 await page.goto('http://127.0.0.1:5173/#/pages/login/index')
 const base='http://127.0.0.1:'+srv.address().port+'/'
 const results=await page.evaluate(async base=>{
 const {useProductImages,categoryArt}=await import('/src/utils/productImages.ts')
 const {sources,markFailed,resetImages}=useProductImages()
 async function probe(url){
 const image=new Image()
 const start=performance.now()
 image.src=url
 try{await image.decode()}catch{}
 return {loaded:image.naturalWidth>0,ms:Math.round(performance.now()-start)}
 }
 const item={gallery_images:[{url:base+'recover'}],category:{name:'图书'}}
 const [url]=sources(item)
 const error=await probe(url)
 if(!error.loaded)markFailed(url)
 const fallback=await probe(sources(item)[0]||categoryArt(item.category.name))
 resetImages()
 const retry=await probe(sources(item)[0])
 const pending=probe(base+'slow')
 const local=await probe('/static/community-ui/bag.svg')
 const slow=await pending
 const cached=await probe(base+'slow')
 return {error,fallback,retry,local,slow,cached}
 },base)
 console.log(results,requests)
 assert.equal(results.error.loaded,false)
 for(const k of ['fallback','retry','local','slow','cached'])assert.ok(results[k].loaded,k)
 assert.ok(results.slow.ms>=750&&results.local.ms<results.slow.ms)
 assert.deepEqual(requests,{slow:1,recover:2})
 fs.mkdirSync('reports/c09',{recursive:true})
 fs.writeFileSync('reports/c09/network.json',JSON.stringify({results,requests},null,2))
 }finally{await browser?.close();srv.close()}
}
run().catch(e=>{console.error(e);process.exitCode=1})