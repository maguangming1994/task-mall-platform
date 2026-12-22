const {verifyConsent}=require('./local-h5-login.cjs')
const phone=require('./r06-device.cjs')
const assert=require('node:assert/strict')

async function scenario(){
  const report=state=>fetch('/__result/'+state,{method:'POST'})
  const wait=async test=>{
    for(let i=0;i<100;i++){
      if(test())return
      await new Promise(r=>setTimeout(r,180))
    }
    throw Error('timeout')
  }
  let step='notification'
  try{
    await wait(()=>document.body.innerText.includes('你已中奖'))
    await report('notification-received')
    step='notification-target'
    Array.from(document.querySelectorAll('.msg-row')).find(el=>el.innerText.includes('你已中奖')).click()
    const voucher=()=>Array.from(document.querySelectorAll('uni-button')).find(el=>el.innerText.includes('出示兑换二维码'))
    await wait(()=>voucher() && location.hash.includes('activity='))
    step='voucher'
    voucher().click()
    await wait(()=>document.querySelectorAll('.qr .line').length===21 && /[0-9A-F]{16}/.test(document.body.innerText))
    await report(document.documentElement.scrollWidth>innerWidth+1?'fail-overflow':'pass')
  }catch{await report('fail-'+step)}
  finally{localStorage.clear();sessionStorage.clear()}
}

async function staffScenario(){
 const report=state=>fetch('/__result/'+state,{method:'POST'})
 const wait=async test=>{
   for(let i=0;i<100;i++){
     if(test())return test()
     await new Promise(r=>setTimeout(r,180))
   }
   throw Error('timeout')
 }
 const find=(selector,text)=>Array.from(document.querySelectorAll(selector)).find(el=>el.innerText.includes(text))
 let step='staff'
 try{
   const tab=await wait(()=>find('.tabs uni-view','店员核销'))
   tab.click()
   const field=await wait(()=>document.querySelector('input'))
   step='code'
   field.value=window.mealFixtureCode
   field.dispatchEvent(new Event('input',{bubbles:true}))
   const redeem=await wait(()=>find('uni-button','确认已用餐并核销'))
   await new Promise(r=>setTimeout(r,350))
   redeem.click()
   step='confirm'
   const confirm=await wait(()=>document.querySelector('.uni-modal__btn_primary'))
   confirm.click()
   step='stats'
   await wait(()=>document.body.innerText.includes('核销 1'))
   await report('pass')
 }catch{await report('fail-'+step)}
 finally{localStorage.clear();sessionStorage.clear()}
}

async function afterScenario(){
 const report=state=>fetch('/__result/'+state,{method:'POST'})
 try{
   for(let i=0;i<100;i++){
     await new Promise(r=>setTimeout(r,180))
     const tab=Array.from(document.querySelectorAll('.tabs uni-view')).find(el=>el.innerText.includes('我的报名'))
     if(tab)tab.click()
     const text=document.body.innerText
     if(text.includes('提交平台审核') && text.includes('提交截止') && !text.includes('出示兑换二维码')){
       await report('pass');return
     }
   }
   await report('fail-after')
 }finally{localStorage.clear();sessionStorage.clear()}
}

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
 $id=DB::table('meal_draws')->insertGetId(['title'=>'测试午餐','requirements'=>'图文','store_id'=>$s->id,'creator'=>1,'mode'=>'scheduled','quota'=>1,'draw_at'=>now()->addMinute(),'expires_at'=>now()->addHour(),'created_at'=>now(),'updated_at'=>now()]);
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
 await phone(page,id,apiOrigin,{scenario,localApi:true,route:'pages/notifications/index',mealRead:true,writes:'200'})
 const staff=await newPage()
 await verifyConsent(staff,false,'13800000002')
 const code=php(String.raw`
 $e=DB::table('meal_entries')->sole();
 $u=App\Models\User::whereNotNull('phone_verified_at')->where('id','!=',$e->user_id)->latest('id')->firstOrFail();
 $u->update(['campus_id'=>App\Modules\Campus\Models\Campus::firstOrFail()->id,'grade_year'=>2025,'major'=>'数学']);
 App\Modules\Store\Models\StoreMember::create(['user_id'=>$u->id,'store_id'=>DB::table('meal_draws')->value('store_id'),'role'=>'staff']);
 echo $e->code;`)
 assert.ok(/^[A-F0-9]{16}$/.test(code))
 await phone(staff,id,apiOrigin,{scenario:staffScenario,localApi:true,mealRedeem:true,fixtureCode:code,route:'pages/lottery/meal',writes:'200'})
 assert.equal(php("echo DB::table('meal_entries')->where('state','redeemed')->whereNotNull('due_at')->count();"),'1')
 await phone(page,id,apiOrigin,{scenario:afterScenario,localApi:true,route:'pages/lottery/meal',writes:''})
 console.log('PASS staff redemption, stats, post-meal submission unlocked')
}).catch(e=>{console.error(e.status?'Local fixture failed '+e.status:e.message.slice(0,160));process.exitCode=1})