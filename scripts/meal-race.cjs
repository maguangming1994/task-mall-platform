// Invoked by check-d02-pg.cjs only against its isolated temporary cluster.
const assert=require('node:assert/strict')
module.exports=async function checkMeals(php){
  const [instant,scheduled,staff,...buyers]=JSON.parse(await php(String.raw`
    $campus=App\Modules\Campus\Models\Campus::firstOrFail();
    $users=App\Models\User::factory()->count(5)->create(['campus_id'=>$campus->id])->pluck('id')->all();
    $store=App\Modules\Store\Models\Store::create(['owner_user_id'=>$users[0],'campus_id'=>$campus->id,'name'=>'并发测试店','contact_phone'=>'13800138201','status'=>'active']);
    App\Modules\Store\Models\StoreMember::create(['store_id'=>$store->id,'user_id'=>$users[0],'role'=>'staff']);
    $draws=[];
    foreach(['instant','scheduled'] as $mode){
      $draws[]=DB::table('meal_draws')->insertGetId(['title'=>'测试','requirements'=>'图文','store_id'=>$store->id,'creator'=>1,'mode'=>$mode,'chance'=>100,'quota'=>1,'draw_at'=>now()->addHour(),'expires_at'=>now()->addDay()]);
    }
    echo json_encode([...$draws,...$users]);`))
  const run=async(name,calls,want)=>{
    const results=await Promise.all(calls.map((call,i)=>php(String.raw`
      $service=app(App\Modules\Growth\Services\MealDrawService::class);
      $prefix=dirname(getenv('APP_CONFIG_CACHE')).'/`+name+String.raw`-';
      touch($prefix . `+i+String.raw`);
      $until=time()+25;
      while(count(glob($prefix.'*'))<`+calls.length+String.raw`){if(time()>$until)exit(8);usleep(5000);}
      try{`+call+String.raw` echo 'ok';}
      catch(Symfony\Component\HttpKernel\Exception\HttpException $ex){echo $ex->getStatusCode();}
    `)))
    assert.deepEqual(results.sort(),want.sort())
    console.log(name,results)
  }
  await run('last-slot',buyers.map(uid=>'$service->join('+instant+','+uid+');'),['ok','422','422','422'])
  await run('same-buyer',buyers.map(()=>'$service->join('+scheduled+','+buyers[0]+');'),['ok','422','422','422'])
  await php("DB::table('meal_draws')->where('id',"+scheduled+")->update(['draw_at'=>now()->subMinute()]);")
  await run('draw-retry',Array(3).fill('$service->drawDue();'),['ok','ok','ok'])
  const redeem=String.raw`
    $user=App\Models\User::findOrFail(`+staff+String.raw`);
    $d=DB::table('meal_draws')->find(`+instant+String.raw`);
    $code=DB::table('meal_entries')->where('draw_id',$d->id)->sole()->code;
    $request=Illuminate\Http\Request::create('/meal-draws/redeem','POST',['code'=>$code,'store'=>DB::table('stores')->find($d->store_id)->public_id]);
    $request->setUserResolver(fn()=>$user);
    app(App\Modules\Growth\Http\Controllers\MealController::class)->redeem($request);`
  await run('redeem-retry',Array(4).fill(redeem),['ok','422','422','422'])
  const state=JSON.parse(await php(String.raw`
    echo json_encode([DB::table('meal_entries')->count(),DB::table('meal_entries')->whereNotNull('redeemed_at')->count(),
      DB::table('meal_entries')->whereNotNull('due_at')->count(),DB::table('notifications')->where('scene_code','meal_won')->count()]);`))
  assert.deepEqual(state,[2,1,1,2])
  console.log('PASS entries, redemptions, task deadlines, win notifications',state)
  if(process.argv.includes('--meal-minute')){
    const tick=String.raw`
      $schedule=app(Illuminate\Console\Scheduling\Schedule::class);
      $meal=collect($schedule->events())->sole(fn($event)=>$event->description==='meal-draws');
      foreach($schedule->events() as $event){
        if($event!==$meal)$event->skip(fn()=>true);
      }
      if($meal->expression!=='* * * * *'||Artisan::call('schedule:run')!==0)exit(4);
      echo DB::table('meal_entries')->latest('id')->value('state');`
    const due=Number(await php(String.raw`
      $draw=DB::table('meal_draws')->where('mode','scheduled')->sole();
      unset($draw->id);
      $draw->drawn_at=null;
      $draw->draw_at=now()->addSeconds(5)->startOfMinute()->addMinute();
      $id=DB::table('meal_draws')->insertGetId((array)$draw);
      app(App\Modules\Growth\Services\MealDrawService::class)->join($id,`+buyers[1]+String.raw`);
      echo $draw->draw_at->timestamp;`))
    assert.ok(Number.isFinite(due))
    assert.equal(await php(tick),'joined')
    await new Promise(resolve=>setTimeout(resolve,due*1000-Date.now()+500))
    assert.equal(await php(tick),'won')
    assert.equal(await php(tick),'won')
    assert.equal(await php("echo DB::table('notifications')->where('scene_code','meal_won')->count();"),'3')
    console.log('PASS schedule:run across a real minute, one extra winner notification')
  }
}
