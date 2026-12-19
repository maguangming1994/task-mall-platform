const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
const fixture=require('./local-task-fixture.cjs')
withTestApi(async({newPage,php})=>{
  const ids=php(fixture+String.raw`
    App\Modules\Operations\Models\FeatureFlag::where('code','module_talent')->update(['mode'=>'enabled','rollout_percentage'=>100]);
    $batch=App\Modules\Task\Models\TaskMaterialBatch::create([
      'name'=>'临时素材','slot_definitions'=>[['key'=>'photo','label'=>'图片']],'set_count'=>1,
      'status'=>'ready','snapshot_hash'=>hash('sha256','fixture'),'release_policy'=>'always_void','created_by_admin_id'=>$admin->id,
    ]);
    $batch->sets()->create(['set_no'=>1,'status'=>'available']);
    echo json_encode([
      $publish('exclusive',['talent_only'=>true,'min_level_code'=>'L3']),
      $publish('materials',['material_batch'=>['id'=>$batch->public_id,'snapshot_hash'=>$batch->snapshot_hash]]),
      $publish('auto',['participation_mode'=>'claim_and_auto_verify','verification_mode'=>'automatic','progress_event_type'=>'first_task_completed']),
    ]);
  `)
  if(!ids.startsWith('[')) throw Error(ids.slice(0,160))
  const [exclusive,materials,auto]=JSON.parse(ids)
  const page=await newPage()
  await verifyConsent(page,false,'13800000001')
  const user=String.raw`$user=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);`
  php(user+String.raw`
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->forceFill(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学'])->save();
  `)
  async function visit(id) {
    await page.goto('about:blank')
    const response=page.waitForResponse(r=>r.url().includes('/api/v1/tasks/'+id))
    await page.goto('http://127.0.0.1:5173/#/pages/task-detail/index?id='+id)
    const r=await response
    assert.equal(r.status(),200)
    const task=(await r.json()).data
    console.log('available',task.can_claim,task.claim_unavailable_reason)
    await page.locator('.ab-main').first().waitFor()
    return task
  }
  async function claim(status){
    const result=page.waitForResponse(r=>r.url().endsWith('/claims') && r.request().method()==='POST')
    await page.getByText('确认接单',{exact:true}).click()
    assert.equal((await result).status(),status)
  }
  const blocked=await visit(exclusive)
  assert.equal(blocked.can_claim,false)
  assert.ok(['level_required','talent_required'].includes(blocked.claim_unavailable_reason))
  await page.getByText(/达人专属 · 去认证|等级不足 · 查看等级说明/).first().waitFor()
  assert.ok((await visit(materials)).can_claim)
  await page.getByText('立即接单',{exact:true}).first().click()
  // Simulate the last remaining set becoming unavailable while the confirmation is open.
  assert.equal(php("echo DB::table('task_material_sets')->where('status','available')->update(['status'=>'void']);"),'1')
  await claim(422)
  await page.getByText(/可分配素材组已用完/).first().waitFor()
  assert.equal(php("echo DB::table('task_claims')->count()+DB::table('task_reward_reservations')->count();"),'0')
  console.log('material allocation rollback OK')
  assert.ok((await visit(auto)).can_claim)
  await page.getByText('接单并自动核验',{exact:true}).first().click()
  await claim(201)
  await page.getByText('领取成功',{exact:true}).waitFor()
  const settled=php(user+String.raw`
    $claim=App\Modules\Task\Models\TaskClaim::sole();
    $verify=app(App\Modules\Task\Services\TaskVerificationService::class);
    for($i=0;$i<2;$i++) $verify->consume($user,$claim->task,'first_task_completed','task-engine','d02-test-event',true,['task_count'=>1]);
    $account=$user->assetAccount()->firstOrFail();
    echo json_encode([$claim->fresh()->reward_status,DB::table('task_verification_events')->count(),$account->points_available,$account->wallet_available_cents]);
  `)
  assert.deepEqual(JSON.parse(settled),['delivered',1,10,100])
  console.log('D02 automatic verification and single payout OK')
}).catch(e=>{console.error(e.name,e.message.slice(0,210),e.stack.split('\n').find(s=>s.includes('check-d02-edges.cjs:')));process.exitCode=1})
