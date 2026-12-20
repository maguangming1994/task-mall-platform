const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
const fixture=require('./local-task-fixture.cjs')

withTestApi(async({newPage,php})=>{
  const id=php(fixture+String.raw`
    $tpl=App\Modules\Assets\Models\CouponTemplate::create([
      'name'=>'临时测试券','cash_discount_cents'=>100,'points_discount'=>0,'minimum_cash_cents'=>1000,
      'minimum_points'=>0,'valid_days'=>30,'total_quantity'=>10,'status'=>'active','created_by_admin_id'=>$admin->id,
      'idempotency_key_hash'=>hash('sha256','d03-test')]);
    $pool=$budgets->create($admin,['name'=>'临时券池','asset_type'=>'coupon','coupon_template_id'=>$tpl->public_id,
      'total_amount'=>10,'reason'=>'测试发放失败'],'d03-pool');
    $bindings[]=['reward_sequence'=>3,'budget_pool_id'=>$pool->public_id];
    $rewards=$content['rewards'];
    $rewards[]=['type'=>'coupon','coupon_template_id'=>$tpl->public_id,'quantity'=>1];
    echo $publish('review',['title'=>'临时结算测试','reward_budgets'=>$bindings,'rewards'=>$rewards,
      'steps'=>[['id'=>'record','title'=>'记录','description'=>'填写记录','required'=>true,'input_type'=>'text']]]);
  `)
  if(!/^[A-Z0-9]{26}$/.test(id)) throw Error(id.slice(0,150))
  const page=await newPage()
  page.on('pageerror',e=>console.log(e.message.slice(0,96)))
  page.setDefaultTimeout(18000)
  await verifyConsent(page,false,'13800000001')
  php(String.raw`
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    App\Models\User::whereNotNull('phone_verified_at')->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
  `)
  const base='http://127.0.0.1:5173/#/pages/'
  const click=t=>page.getByText(t,{exact:true}).first().click()
  async function post(suffix,action){
    const [r]=await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(suffix)),action()])
    console.log(suffix,r.status())
    if(!r.ok()) throw Error((await r.json()).message)
    return (await r.json()).data
  }
  await page.goto(base+'task-detail/index?id='+id)
  await click('立即接单')
  const claim=await post('/claims',()=>click('确认接单'))
  const open=async()=>{
    await page.goto('about:blank')
    await page.goto(base+'task-claim/index?id='+claim.id)
  }
  const reviewer=String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::where('account','d02')->firstOrFail();
    $submission=App\Modules\Task\Models\TaskSubmission::latest('id')->firstOrFail();
  `
  for(let n=1;n<=3;n++){
    await open()
    if(n===3) await page.getByText(/记录不完整/).first().waitFor()
    await click('去填写')
    await page.locator('.step-textarea textarea').fill('第'+n+'次提交图书整理服务记录，已完成全部分类。')
    await page.locator('.ab-main').last().click()
    await post('/submissions',()=>page.locator('.uni-modal__btn_primary').click())
    await page.locator('.success-title').waitFor()
    if(n===1){
      await click('撤回提交')
      await post('/withdraw',()=>page.locator('.uni-modal__btn_primary').click())
    }else{
      assert.equal(php(reviewer+String.raw`
        echo app(App\Modules\Task\Services\TaskSubmissionService::class)->review($admin,$submission,'reject',
          'evidence_unclear','记录不完整，请补充具体内容','reject-'.$submission->id)->status;
      `),'rejected')
    }
  }
  await open()
  await click('对审核结果申诉')
  await page.locator('.sheet-textarea textarea').fill('三次记录均已列出图书分类及完成情况，请复核。')
  await post('/appeals',()=>click('提交申诉'))
  const approved=php(String.raw`
    $other=App\Modules\Admin\Models\AdminUser::create(['account'=>'d03','display_name'=>'临时复核员','password'=>Str::random(32)]);
    App\Modules\Assets\Models\CouponTemplate::where('name','临时测试券')->update(['status'=>'inactive']);
    $appeal=App\Modules\Task\Models\TaskAppeal::sole();
    echo app(App\Modules\Task\Services\TaskAppealService::class)->review($other,$appeal,'approve','异人审核通过','d03-approve')->status;
  `)
  assert.equal(approved,'approved')
  await open()
  await page.locator('.reward-notice.failed').waitFor()
  const ledger=()=>JSON.parse(php(String.raw`
    $claim=App\Modules\Task\Models\TaskClaim::sole();
    echo json_encode([$claim->submission_count,$claim->reward_status,
      DB::table('point_transactions')->where('source_code','task_reward')->pluck('change_available'),
      DB::table('wallet_transactions')->where('transaction_type','task_reward')->pluck('change_available_cents'),
      DB::table('user_coupons')->count()]);
  `))
  await page.getByText('2/3 项已到账',{exact:true}).waitFor()
  assert.deepEqual(ledger(),[3,'partially_delivered',[10],[100],0])
  assert.equal(php(reviewer+String.raw`
    App\Modules\Assets\Models\CouponTemplate::where('name','临时测试券')->update(['status'=>'active']);
    $failed=App\Modules\Task\Models\TaskRewardDelivery::where('status','failed')->sole();
    echo app(App\Modules\Task\Services\TaskRewardDeliveryService::class)->manualRetry($failed,$admin,'恢复后补发','d03-retry')->status;
  `),'delivered')
  assert.deepEqual(ledger(),[3,'delivered',[10],[100],1])
  await open()
  await page.getByText('3/3 项已到账',{exact:true}).waitFor()
  assert.equal(await page.locator('.reward-notice.failed').count(),0)
  console.log('D03 review, appeal, settlement and retry OK')
  await page.goto('about:blank')
  await page.goto(base+'notifications/index?category=task')
  await page.locator('.task-detail-btn').first().click()
  await page.waitForURL('**/pages/task-claim/index?id='+claim.id)
  await page.getByText('3/3 项已到账',{exact:true}).waitFor()
  await page.screenshot({path:'reports/e16/reward-claim.png',fullPage:true})
  console.log('E16 notification -> settled claim OK')
}).catch(e=>{console.error(e.name,e.message.slice(0,180),e.stack.split('\n').slice(-4));process.exitCode=1})
