const {randomBytes}=require('node:crypto')
const {verifyConsent}=require('./local-h5-login.cjs')
const phone=require('./r06-device.cjs')
async function scenario(){
  const report=state=>fetch('/__result/'+state,{method:'POST'})
  await report('loaded')
  try{
    for(let i=0;i<120;i++){
      await new Promise(r=>setTimeout(r,150))
      const text=document.body.innerText
      if(/1\s*\/\s*1\s*项已到账/.test(text)&&text.includes('积分')&&text.includes('20')){
        await report(document.documentElement.scrollWidth>innerWidth+1?'fail-overflow':'pass')
        return
      }
    }
    await report('fail-reward')
  }finally{localStorage.clear();sessionStorage.clear()}
}
require('./local-h5-test-api.cjs')(async({newPage,php,apiOrigin})=>{
  const page=await newPage()
  await verifyConsent(page,false,'13800000001')
  const password=php(String.raw`
$p=bin2hex(random_bytes(18));
$admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'reward-device','display_name'=>'试点','password'=>$p,'status'=>'active','requires_mfa'=>false,'must_change_password'=>false]);
$admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
echo $p;
`).trim()
  async function apiCall(token,path,body){
    const headers={'Content-Type':'application/json',Accept:'application/json','Idempotency-Key':randomBytes(16).toString('hex')}
    if(token)headers.Authorization='Bearer '+token
    const r=await fetch(apiOrigin+'/api/v1'+path,{method:'POST',headers,body:JSON.stringify(body)})
    if(!r.ok)throw Error(path+' '+r.status)
    return (await r.json()).data
  }
  const admin=(await apiCall(null,'/admin/auth/login',{account:'reward-device',password})).access_token
  const pool=await apiCall(admin,'/admin/reward-budget-pools',{name:'并发积分池',asset_type:'points',total_amount:10000,reason:'隔离测试预算池'})
  const iso=n=>new Date(Date.now()+n*86400000).toISOString()
  const task=await apiCall(admin,'/admin/tasks',{
    visibility:'public',category:'campaign',task_type:'one_time',participation_mode:'claim_and_submit',
    verification_mode:'manual',title:'手机积分验收',description:'临时库验证补发与积分入账',tags:['试点'],talent_only:false,
    rewards:[{type:'points',points:20}],reward_budgets:[{reward_sequence:1,budget_pool_id:pool.id}],
    reward_quota_total:5,completion_window_hours:24,submission_limit:3,review_deadline_hours:48,
    appeal_deadline_days:7,appeal_limit:1,steps:[],claim_starts_at:iso(-1),claim_ends_at:iso(5),submit_ends_at:iso(7),rules:[]
  })
  await apiCall(admin,'/admin/tasks/'+task.id+'/status',{action:'publish',reason:'隔离临时库测试发布'})

  const id=php(String.raw`
$t=App\Modules\Task\Models\Task::where('public_id','${task.id}')->sole();
$u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
$u->update(['campus_id'=>App\Modules\Campus\Models\Campus::firstOrFail()->id,'grade_year'=>2025,'major'=>'数学']);
$c=app(App\Modules\Task\Services\TaskClaimService::class)->claim($u,$t,'device-claim');
$c->update(['status'=>'approved']);
$service=app(App\Modules\Task\Services\TaskRewardDeliveryService::class);
$service->prepare($c);
$service->deliverForClaim($c);
if($c->fresh()->reward_status!=='delivered'){
 $d=$c->rewardDeliveries()->sole();
 echo 'FAILED '.$c->fresh()->reward_status.' '.$d->status.' '.$d->last_error_code;
 return;
}
echo $c->public_id;
`).trim()
  if(id.startsWith('FAILED'))throw Error(id)
  await phone(page,id,apiOrigin,{scenario,route:'pages/task-claim/index',writes:''})
}).catch(e=>{console.error(e.status?'Test setup failed '+e.status:e.message.slice(0,180));process.exitCode=1})
