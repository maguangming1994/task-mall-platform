const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

module.exports = async (php, tmp, userId) => {
  await php(String.raw`
    $user=App\Models\User::findOrFail(${userId});
    $claim=$user->getConnection()->table('task_claims')->where('user_id',$user->id)->sole();
    app(App\Modules\Task\Services\TaskSubmissionService::class)->submit(
      $user, App\Modules\Task\Models\TaskClaim::findOrFail($claim->id),
      ['text'=>'并发审核凭证','fields'=>[]],[],'e19-submit');
    foreach([1,2] as $i) App\Modules\Admin\Models\AdminUser::create([
      'account'=>'review'.$i,'display_name'=>'审核'.$i,'password'=>Str::random(32)]);
  `)
  const review = (i, sync) => php(String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::where('account','review${i}')->firstOrFail();
    $submission=App\Modules\Task\Models\TaskSubmission::sole();
    $dir=dirname(getenv('APP_CONFIG_CACHE'));
    if(${sync ? 1 : 0}){
      touch($dir.'/ready${i}');
      $until=time()+20;
      while(!file_exists($dir.'/ready${3-i}')){if(time()>$until)exit(8);usleep(1000);}
    }
    try {
      echo app(App\Modules\Task\Services\TaskSubmissionService::class)
        ->review($admin,$submission,'approve',null,'核对通过','review-${i}')->status;
    } catch(Illuminate\Validation\ValidationException $e){echo $e->getMessage();}
  `)
  const result = await Promise.all([review(1,true),review(2,true)])
  assert.ok(fs.existsSync(path.join(tmp,'ready2')))
  assert.deepEqual([...result].sort(), ['approved','该提交已撤回或已完成审核。'])
  assert.equal(await review(result.indexOf('approved')+1,false),'approved')
  const state = JSON.parse(await php(String.raw`
    echo json_encode([DB::table('task_reviews')->count(),
      DB::table('task_reward_deliveries')->where('status','delivered')->count(),
      DB::table('task_reward_budgets')->orderBy('reward_sequence')->pluck('issued_amount'),
      DB::table('task_claims')->where('slot_status','consumed')->count()]);
  `))
  assert.deepEqual(state,[1,2,[10,100],1])
  console.log('review race and retry',state)
}
