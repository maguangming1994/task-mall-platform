const assert = require('node:assert/strict')

// Invoked only after check-d02-pg has created a fresh local cluster.
module.exports = async function channelRace(php) {
  const common = String.raw`
    $apps=['wx1111111111111111','wx2222222222222222'];
    config(['campus_channel.verified_appids'=>$apps]);
  `
  await php(common + String.raw`
    DB::table('campus_channel_settings')->update(['enabled'=>true]);
    foreach($apps as $n=>$appid){
      $campus=App\Modules\Campus\Models\Campus::create(['name'=>'Race '.$n,'code'=>'cc-race-'.$n,'status'=>'active']);
      DB::table('campus_channels')->insert(['public_id'=>(string)Str::ulid(),'campus_id'=>$campus->id,
        'appid'=>$appid,'enabled'=>true,'name'=>'School '.$n,'secret_ciphertext'=>Crypt::encryptString(Str::random(32))]);
    }
    $user=App\Models\User::factory()->create(['status'=>'active','phone_verified_at'=>now()]);
    App\Modules\Auth\Models\UserIdentity::create(['provider'=>'wechat_mini','user_id'=>$user->id,
      'provider_user_id'=>hash('sha256','old'),'metadata'=>['app_id_hash'=>hash('sha256',$apps[0])],
      'union_id'=>app(App\Modules\Auth\Services\IdentityHasher::class)->hash('same-union')]);
  `)
  const results = await Promise.allSettled([0,1,0,1].map((school,i)=>php(common+String.raw`
    Http::preventStrayRequests();
    Http::fake(['api.weixin.qq.com/*'=>Http::response(['openid'=>'local-open','unionid'=>'same-union'])]);
    $request=Illuminate\Http\Request::create('/api/v1/campus-channel/login','POST',['code'=>'fake']);
    $request->headers->set('X-App-Id',$apps[${school}]);
    $controller=app(App\Modules\CampusChannel\ChannelAuthController::class);
    $dir=dirname(getenv('APP_CONFIG_CACHE'));
    touch($dir.'/channel-ready-${i}');
    $until=time()+25;
    while(count(glob($dir.'/channel-ready-*'))<4){if(time()>$until)exit(3);usleep(5000);}
    $response=$controller->login($request,app(App\Modules\Auth\Services\WechatIdentityProvider::class));
    echo json_encode([$response->status(),$response->getData(true)['data']['restricted']]);
  `)))
  for (const result of results) {
    if(result.status==='rejected')throw result.reason
    assert.deepEqual(JSON.parse(result.value),[200,false])
  }
  const counts=JSON.parse(await php(String.raw`
    echo json_encode([DB::table('campus_channel_identities')->count(),
      DB::table('campus_channel_identities')->distinct()->count('user_id'),
      DB::table('campus_channel_sessions')->count()]);
  `))
  assert.deepEqual(counts,[2,1,4])
  console.log('PASS parallel login: identities, owners, sessions',counts)
}
