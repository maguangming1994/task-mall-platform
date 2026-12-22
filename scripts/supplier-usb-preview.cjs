// Local-only test gateway. No production credentials, no LAN listener.
const http=require('node:http')
const crypto=require('node:crypto')
const {execFileSync}=require('node:child_process')
const {once}=require('node:events')
const assert=require('node:assert/strict')
const port=18947
const adb=(...args)=>execFileSync('adb',args,{windowsHide:true,timeout:10000})
require('./local-h5-test-api.cjs')(async({php,apiOrigin})=>{
 assert.match(apiOrigin,/^http:\/\/127\.0\.0\.1:\d+$/)
 const base=apiOrigin+'/api/v1/supplier/'
 const account={login:'usb-test',password:crypto.randomBytes(24).toString('hex')}
 const send=async(route,body,auth='')=>fetch(base+route,{method:body?'POST':'GET',redirect:'error',headers:{'Content-Type':'application/json',Accept:'application/json',Authorization:auth},body:body?JSON.stringify(body):undefined})
 const reg=await send('register',{...account,name:'青禾测试企业 · 隔离库',identity:'USB-TEST-03',kind:'company',contact:'测试联系人',services:['goods']})
 assert.equal(reg.status,201)
 php(String.raw`
 $org=DB::table('suppliers')->sole();
 DB::table('suppliers')->where('id',$org->id)->update(['status'=>'active']);
 $offer=DB::table('supplier_offers')->insertGetId(['supplier_id'=>$org->id,'sku'=>'DEMO-03','name'=>'帆布袋','cost_cents'=>1200,'stock'=>90,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
 foreach(['placed','returning','verified'] as $i=>$status){
 $id=DB::table('supplier_purchases')->insertGetId(['supplier_id'=>$org->id,'offer_id'=>$offer,'public_id'=>(string)Illuminate\Support\Str::ulid(),'sku'=>'DEMO-03','quantity'=>3,'original_quantity'=>3,'reference'=>'USB-0'.($i+1),'root_reference'=>'USB-0'.($i+1),'status'=>$status,'cost_cents'=>1200,'return_reason'=>$i===1?'测试退货':null,'created_at'=>now(),'updated_at'=>now()]);
 if($i>0)DB::table('supplier_purchase_ledger')->insert(['purchase_id'=>$id,'actor'=>'fixture','kind'=>'receive','amount_cents'=>3600,'created_at'=>now()]);
 if($i===2)DB::table('supplier_statements')->insert(['purchase_id'=>$id,'amount_cents'=>3600,'contract'=>'TEST','cycle_days'=>0,'due_on'=>today(),'deposit_required_cents'=>0,'status'=>'issued','created_at'=>now(),'updated_at'=>now()]);
 }
 `)
 const gateway=http.createServer(async(req,res)=>{
  try{
   const route=req.url.replace(/^\/api\/v1\/supplier\//,'')
   const read=req.method==='GET'&&['workspace','purchases','statements'].includes(route)
   const write=req.method==='POST'&&/^(login|logout|(?:purchases|statements)\/[A-Z0-9]{26})$/.test(route)
   if(!read&&!write){res.writeHead(404).end();return}
   let raw=''
   for await(const part of req){raw+=part;if(raw.length>4096)throw Error()}
   const body=read?null:route==='login'?account:JSON.parse(raw||'{}')
   const result=await send(route,body,req.headers.authorization)
   res.writeHead(result.status,{'content-type':'application/json','cache-control':'no-store'})
   res.end(await result.text())
  }catch{res.writeHead(400).end()}
 })
 gateway.listen(port,'127.0.0.1')
 await once(gateway,'listening')
 let linked=false
 try{
  const url='http://127.0.0.1:'+port+'/api/v1/supplier/'
  const login=await (await fetch(url+'login',{method:'POST'})).json()
  const headers={Authorization:'Bearer '+login.data.token}
  for(const [route,n] of [['purchases',3],['statements',1]]){
   const result=await (await fetch(url+route,{headers})).json()
   assert.equal(result.data.items.length,n)
  }
  await fetch(url+'logout',{headers,method:'POST'})
  adb('reverse','--no-rebind','tcp:'+port,'tcp:'+port)
  linked=true
  console.log('READY USB 18947',new Date().toISOString(),'4h')
  await new Promise(done=>setTimeout(done,4*3600000))
 }finally{
  gateway.close()
  if(linked)try{adb('reverse','--remove','tcp:'+port)}catch{}
 }
}).catch(e=>{console.error(e.message.slice(0,160));process.exitCode=1})
