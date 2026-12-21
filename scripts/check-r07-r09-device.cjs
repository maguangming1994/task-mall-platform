const phone=require('./r06-device.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
async function scenario(){
  const report=state=>fetch('/__result/'+state,{method:'POST'})
  const keys=location.hash.includes('withdraw')?['提现记录','打款失败','已到账','已解冻']:
    location.hash.includes('course')?['R08手机课程','课程详情']:['R09站内通知']
  await report('loaded')
  try{
    for(let i=0;i<120;i++){
      await new Promise(r=>setTimeout(r,150))
      const text=document.body.innerText
      if(keys.every(k=>text.includes(k))){
        await report(document.documentElement.scrollWidth>innerWidth+1?'fail-overflow':'pass')
        return
      }
    }
    await report('fail-content')
  }finally{localStorage.clear();sessionStorage.clear()}
}

require('./local-h5-test-api.cjs')(async({newPage,php,apiOrigin})=>{
  const page=await newPage()
  await verifyConsent(page,false,'13800000001')
  const course=php(String.raw`
$u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
$c=App\Modules\Campus\Models\Campus::firstOrFail()->id;
$u->update(['campus_id'=>$c,'grade_year'=>2025,'major'=>'数学']);
$admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'device-finance','display_name'=>'测试','password'=>bin2hex(random_bytes(24)),'status'=>'active']);
app(App\Modules\Assets\Services\AssetLedgerService::class)->changeWallet($u,20000,'隔离验收','mobile-funds');
$card=App\Modules\Wallet\Models\UserBankCard::create(['user_id'=>$u->id,'cardholder_name'=>'测试','bank_name'=>'测试银行','card_tail'=>'1234','phone_masked'=>'138****0000']);
$service=app(App\Modules\Assets\Services\WalletWithdrawalService::class);
foreach(['paid','failed'] as $result){
 $w=$service->create($u,1000,'bank_card','mobile-'.$result,$card);
 $reviewed=$service->review($admin,$w,'approve','隔离测试','mobile-approval-'.$result);
 $service->recordManualResult($admin,$reviewed,$result,$result==='paid'?'LOCAL-TEST':'','隔离结果登记');
}
foreach(['module_course','module_course_apply','module_course_tutor'] as $code){
 App\Modules\Operations\Models\FeatureFlag::updateOrCreate(['code'=>$code],['mode'=>'enabled','rollout_percentage'=>100]);
}
$t=App\Models\User::factory()->create(['campus_id'=>$c,'status'=>'active']);
$course=App\Modules\Course\Models\Course::create(['campus_id'=>$c,'tutor_id'=>$t->id,'type'=>'video','title'=>'R08手机课程','sale_type'=>'free','visible_scope'=>'campus','status'=>'published']);
app(App\Modules\Notification\Services\NotificationService::class)->create($u,'system','campaign_launch','R09站内通知','手机本地核对','device-notice',true,['in_app']);
echo $course->public_id;
`).trim()
  const failed=[]
  for(const [route,id] of [['pages/withdraw/index','local'],['pages-course/detail',course],['pages/notifications/index','local']]){
    try{await phone(page,id,apiOrigin,{scenario,route,writes:''})}
    catch(error){console.log(route,error.message.slice(0,100));failed.push(route)}
  }
  if(failed.length)throw Error(failed.join(','))
}).catch(error=>{console.error(error.status?'Isolated fixture failed '+error.status:error.message.slice(0,160));process.exitCode=1})
