const http=require('node:http')
const fs=require('node:fs')
const path=require('node:path')
const {once}=require('node:events')
const {execFileSync}=require('node:child_process')
const {randomBytes}=require('node:crypto')

// Isolated test page. Only the synthetic account from the disposable API is used.
async function scenario(){
  const report=state=>fetch('/__result/'+state,{method:'POST'})
  const pause=ms=>new Promise(r=>setTimeout(r,ms))
  const wait=async (key,read)=>{
    for(let i=0;i<150;i++){const el=read();if(el)return el;await pause(120)}
    throw Error(key)
  }
  const button=name=>Array.from(document.querySelectorAll('uni-button,button')).find(el=>el.innerText.trim()===name)
  try{
    await report('loaded')
    for(const [label,reason] of [['发起争议','包裹未收到'],['撤回争议','已核实签收']]){
      const action=await wait('action',()=>button(label))
      await pause(600)
      action.click()
      const field=await wait('field',()=>document.querySelector('.uni-modal__textarea'))
      field.value=reason
      field.dispatchEvent(new Event('input',{bubbles:true}))
      await pause(200)
      document.querySelector('.uni-modal__btn_primary').click()
      if(label==='发起争议'){
        await wait('pause',()=>document.body.innerText.includes('已暂停确认和结算')&&!button('确认完成'))
        await report('paused')
      }else{
        await wait('resume',()=>document.body.innerText.includes('预计自动确认时间')&&button('确认完成'))
        await report('resumed')
      }
      await pause(900)
    }
    if(document.documentElement.scrollWidth>innerWidth+1)throw Error('overflow')
    await report('pass')
  }catch(e){await report('fail-'+(/^(action|field|pause|resume|overflow)$/.test(e.message)?e.message:'script'))}
  finally{localStorage.clear();sessionStorage.clear()}
}

module.exports=async function phone(page,id,apiOrigin,options={}){
  const root=path.resolve(__dirname,'../apps/user-app/dist/build/h5')
  const token=randomBytes(18).toString('hex')
  const auth=await page.evaluate(()=>localStorage.getItem('task_mall_auth'))
  if(!auth)throw Error('Synthetic session not ready')
  const adb=(...args)=>execFileSync('adb',args,{windowsHide:true,encoding:'utf8'})
  let done
  const completion=new Promise(resolve=>{done=resolve})
  const writes=[]
  const server=http.createServer((req,res)=>{
    const url=new URL(req.url,'http://localhost')
    res.setHeader('Cache-Control','no-store')
    const fail=()=>{res.writeHead(404);res.end()}
    if(url.pathname==='/'+token){
      res.setHeader('Content-Type','text/html; charset=utf-8')
      res.setHeader('Content-Security-Policy',"default-src 'self' data: blob:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'self'")
      const fixture=options.mealRedeem && /^[A-F0-9]{16}$/.test(options.fixtureCode)?'window.mealFixtureCode='+JSON.stringify(options.fixtureCode)+';':''
      const script='<script>'+fixture+'localStorage.setItem("task_mall_auth",'+JSON.stringify(auth).replaceAll('<','\\u003c')+');('+(options.scenario||scenario).toString()+')()</script>'
      return res.end(fs.readFileSync(path.join(root,'index.html'),'utf8').replace('</body>',()=>script+'</body>'))
    }
    if(url.pathname.startsWith('/__result/')&&req.method==='POST'){
      const state=url.pathname.split('/').pop()
      res.end('ok')
      console.log('DEVICE',state)
      if(state==='pass'||state.startsWith('fail-'))done(state)
      return
    }
    if(url.pathname.startsWith('/api/v1/')){
      const allowedPost=options.scenario
        ? options.localApi && ((options.mealRead && /^\/api\/v1\/notifications\/[a-zA-Z0-9]+\/read$/.test(url.pathname)) ||
          (options.mealRedeem && url.pathname==='/api/v1/meal-draws/redeem'))
        : url.pathname==='/api/v1/express-pickup/orders/'+id+'/dispute'
      if(req.method!=='GET'&&!(req.method==='POST'&&allowedPost))return fail()
      const dest=new URL(apiOrigin)
      const proxy=http.request({hostname:dest.hostname,port:dest.port,path:req.url,method:req.method,headers:{...req.headers,host:dest.host}},r=>{
        if(req.method==='POST')writes.push(r.statusCode)
        if(r.statusCode===404 && url.pathname==='/api/v1/yunlaba/deliveries/by-order'){
          console.log('No external delivery attached (404)')
        }else if(r.statusCode>=400){
          console.log('Unexpected API response',r.statusCode)
          done('fail-api')
        }
        res.writeHead(r.statusCode,r.headers);r.pipe(res)
      })
      proxy.on('error',fail);req.pipe(proxy);return
    }
    if(!/^\/(assets|static)\/[a-zA-Z0-9_./-]+$/.test(url.pathname))return fail()
    const file=path.resolve(root,'.'+url.pathname)
    if(!file.startsWith(root+path.sep)||!fs.existsSync(file)||!fs.statSync(file).isFile())return fail()
    res.setHeader('Content-Type',({'.js':'application/javascript','.css':'text/css','.svg':'image/svg+xml','.png':'image/png','.woff2':'font/woff2'})[path.extname(file)]||'application/octet-stream')
    if(options.localApi && file.endsWith('.js')){
      return res.end(fs.readFileSync(file,'utf8').replaceAll('http://127.0.0.1:8000/api/v1','/api/v1'))
    }
    fs.createReadStream(file).pipe(res)
  })
  server.listen(0,'127.0.0.1')
  await once(server,'listening')
  const port=server.address().port
  let reverse=false,timer
  try{
    adb('reverse','--no-rebind','tcp:'+port,'tcp:'+port)
    reverse=true
    const query=options.route==='pages/task-claim/accounts'?'?batch=':'?id='
    adb('shell','am','start','-a','android.intent.action.VIEW','-d','http://127.0.0.1:'+port+'/'+token+('#/'+(options.route||'pages-express/detail')+query+id),'-p','com.android.browser')
    timer=setTimeout(()=>done('timeout'),55000)
    const result=await completion
    if(result!=='pass'||writes.join(',')!==(options.writes??'200,200'))throw Error('Device result '+result+' '+writes.join(','))
    console.log('PASS physical Android',options.route||'express pickup dispute and withdrawal')
  }finally{
    clearTimeout(timer)
    server.close()
    server.closeAllConnections()
    if(reverse)adb('reverse','--remove','tcp:'+port)
  }
}
