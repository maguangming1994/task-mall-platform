const {verifyConsent}=require('./local-h5-login.cjs')
const assert=require('node:assert/strict')
const fs=require('node:fs'), path=require('node:path'),http=require('node:http')
const {execFileSync}=require('node:child_process')
const root=path.resolve(__dirname,'../build/m11-preview')
const qr=require('../apps/user-app/node_modules/qrcode-generator')
const write=(name,data)=>fs.writeFileSync(path.join(root,name),data)
const adb=(...args)=>execFileSync('adb',args,{windowsHide:true})
require('./local-h5-test-api.cjs')(async({newPage,php,apiOrigin})=>{
 const shop=JSON.parse(require('node:child_process').execFileSync('php',[require('node:path').join(__dirname,'meal-local-store.php')],{encoding:'utf8'}))
 assert.ok(shop?.name)
 const fixture=Buffer.from(JSON.stringify(shop)).toString('base64')
 const page=await newPage()
 await verifyConsent(page,false,'13800000001')
 const id=php(String.raw`
 $u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
 $campus=App\Modules\Campus\Models\Campus::firstOrFail();
 $u->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
 $owner=App\Models\User::factory()->create(['campus_id'=>$campus->id]);
 $shop=json_decode(base64_decode('${fixture}'),true);
 $s=App\Modules\Store\Models\Store::create($shop+['owner_user_id'=>$owner->id,'campus_id'=>$campus->id,'contact_phone'=>'13800138201','status'=>'active']);
 $id=DB::table('meal_draws')->insertGetId(['title'=>'测试午餐','requirements'=>'图文','store_id'=>$s->id,'creator'=>1,'mode'=>'scheduled','quota'=>1,'draw_at'=>now()->addMinute(),'expires_at'=>now()->addHours(2),'created_at'=>now(),'updated_at'=>now()]);
 app(App\Modules\Growth\Services\MealDrawService::class)->join($id,$u->id);
 $schedule=app(Illuminate\Console\Scheduling\Schedule::class);
 $event=collect($schedule->events())->sole(fn($e)=>$e->description==='meal-draws');
 if($event->expression!=='* * * * *'||!$event->isDue($app))throw new Exception('schedule');
 $event->run($app);
 if(DB::table('meal_entries')->value('state')!=='joined')throw new Exception('early');
 DB::table('meal_draws')->where('id',$id)->update(['draw_at'=>now()->subSecond()]);
 $event->run($app); $event->run($app);
 if(DB::table('meal_entries')->where('state','won')->count()!==1)throw new Exception('draw');
 foreach(['meal_won','meal_expiry'] as $scene){
 if(DB::table('notifications')->where('user_id',$u->id)->where('scene_code',$scene)->count()!==1)throw new Exception('delivery');
 }
 echo $id;`)
 assert.match(id,/^\d+$/)
 console.log('PASS scheduled callback, early guard, duplicate suppression, winner and expiry inbox')

 const staff=await newPage()
 const login=staff.waitForResponse(r=>r.url().endsWith('/auth/phone/login'))
 await verifyConsent(staff,false,'13800000002')
 const code=php(String.raw`
 $e=DB::table('meal_entries')->sole();
 $u=App\Models\User::whereNotNull('phone_verified_at')->where('id','!=',$e->user_id)->latest('id')->firstOrFail();
 $u->update(['campus_id'=>App\Modules\Campus\Models\Campus::firstOrFail()->id,'grade_year'=>2025,'major'=>'数学']);
 App\Modules\Store\Models\StoreMember::create(['user_id'=>$u->id,'store_id'=>DB::table('meal_draws')->value('store_id'),'role'=>'staff']);
 echo $e->code;`)
 assert.ok(/^[A-F0-9]{16}$/.test(code))

 const auth=(await (await login).json()).data.access_token
 assert.ok(auth)
 const base=apiOrigin+'/api/v1/meal-draws'
 const headers={Authorization:'Bearer '+auth,Accept:'application/json','Content-Type':'application/json'}
 const result=await (await fetch(base,{headers})).json()
 assert.equal(result.data.stores.length,1)
 const store=result.data.stores[0].public_id
 const port=18943
 const api=http.createServer(async(req,res)=>{
   const send=(status,data)=>{res.writeHead(status,{'Content-Type':'application/json','Cache-Control':'no-store'});res.end(JSON.stringify(data))}
   try{
     const read=req.method==='GET'&&req.url==='/meal-draws'
     const redeem=req.method==='POST'&&req.url==='/meal-draws/redeem'
     if(!read&&!redeem)return send(404,{})
     if(redeem){
       let raw=''
       for await(const chunk of req){raw+=chunk;if(raw.length>1024)return send(400,{})}
       const body=JSON.parse(raw)
       if(body.code!==code||body.store!==store)return send(422,{message:'请扫描本次本地测试券'})
     }
     const response=await fetch(base+(read?'':'/redeem'),{method:req.method,headers,body:read?undefined:JSON.stringify({store,code})})
     const data=await response.json()
     console.log('PREVIEW',read?'list':'redeem',response.status)
     if(redeem&&response.ok){
       assert.equal(php("echo DB::table('meal_entries')->where('state','redeemed')->whereNotNull('due_at')->count();"),'1')
       write('redeemed.txt','PASS '+new Date().toISOString())
     }
     send(response.status,data)
   }catch{send(500,{message:'本地测试服务异常'})}
 })
 await new Promise(resolve=>api.listen(port,'127.0.0.1',resolve))
 let connected=false
 try{
   adb('reverse','--no-rebind','tcp:'+port,'tcp:'+port)
   connected=true
   const ticket=qr(1,'M');ticket.addData(code,'Alphanumeric');ticket.make()
   write('ticket.gif',Buffer.from(ticket.createDataURL(12,48).split(',')[1],'base64'))
   write('ready.txt',new Date().toISOString())
   console.log('READY')
   const end=Date.now()+50*60*1000
   while(Date.now()<end&&!fs.existsSync(path.join(root,'stop.txt')))await new Promise(resolve=>setTimeout(resolve,2000))
 }finally{
   if(connected)adb('reverse','--remove','tcp:'+port)
   api.close();api.closeAllConnections()
   for(const f of ['ready.txt','ticket.gif'])fs.rmSync(path.join(root,f),{force:true})
 }
}).catch(e=>{console.error('Preview fixture setup failed',e.status||e.name);process.exitCode=1})