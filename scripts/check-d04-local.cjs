const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')

withTestApi(async({newPage,php})=>{
  const config=String.raw`
    use App\Modules\Growth\Models\LotteryPrize;
    use App\Modules\Growth\Models\LotteryActivityConfig;
  `
  php(config+String.raw`
    App\Modules\Operations\Models\FeatureFlag::whereIn('code',['module_lottery','module_checkin','module_growth'])->update([
      'mode'=>'enabled','rollout_percentage'=>100,'platform_modes'=>['h5'=>'enabled','wechat-mini'=>'enabled']]);
    LotteryActivityConfig::whereKey(1)->update(['daily_free_times'=>1,'point_cost_per_spin'=>20]);
    LotteryPrize::query()->update(['is_enabled'=>false]);
    LotteryPrize::create(['name'=>'测试实物','prize_type'=>'physical','weight'=>1,'sort'=>0,'is_enabled'=>true]);
  `)
  const page=await newPage()
  page.setDefaultTimeout(11000)
  page.on('response',r=>{if(r.url().includes('/growth/'))console.log(r.request().method(),r.status())})
  await verifyConsent(page,false,'13800000001')
  const user=String.raw`$user=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);`
  php(user+String.raw`
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->forceFill(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学'])->save();
    app(App\Modules\Assets\Services\AssetLedgerService::class)->grantPoints($user,100,'lottery',null,'临时测试积分','fixture');
  `)
  const balance=()=>Number(php(user+"echo $user->assetAccount()->firstOrFail()->points_available;"))
  const go=async route=>{
    await page.goto('about:blank')
    await page.goto('http://127.0.0.1:5173/#/pages/'+route)
  }
  const click=t=>page.getByText(t,{exact:true}).first().click()
  const action=async(suffix,act)=>{
    const [r]=await Promise.all([page.waitForResponse(r=>r.request().method()!=='GET' && new URL(r.url()).pathname.endsWith(suffix)),act()])
    console.log(suffix,r.status())
    const body=await r.json()
    if(!r.ok()) throw Error(body.message)
    return body.data
  }
  await go('check-in/index')
  await page.getByText(/立即签到 · 领/).first().waitFor()
  const checked=await action('/check-in',()=>page.locator('.sign-btn').click())
  assert.ok(checked.checked_in_today)
  const after=balance()
  assert.equal(after,100+checked.today_reward_points)
  await go('check-in/index')
  await page.getByText('今日已领',{exact:true}).first().waitFor()
  assert.ok(await page.locator('.sign-btn').evaluate(el=>el.hasAttribute('disabled') || el.getAttribute('aria-disabled')==='true'))
  assert.equal(php("echo DB::table('daily_check_ins')->count();"),'1')
  const spin=async()=>{
    await go('lottery/index')
    await page.locator('.spin-btn:not(.disabled)').click()
    const result=await action('/spin',()=>click('开始抽奖'))
    await page.locator('.result-title').waitFor()
    return result.record
  }
  const first=await spin()
  assert.deepEqual([first.cost_type,first.status,balance()],['free','pending_address',after])
  await click('知道了')
  await go('lottery/index?view=records')
  await page.locator('.ri-btn').first().click()
  for(const [i,value] of ['测试同学','13800000001','测试省测试市测试区','测试路教学楼一层'].entries()){
    await page.locator('.addr-field input').nth(i).fill(value)
  }
  await action('/address',()=>click('保存地址'))
  assert.equal(php("echo DB::table('lottery_records')->sole()->status;"),'pending_shipment')
  php(config+String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'d04','display_name'=>'临时运营','password'=>Str::random(32)]);
    $tpl=App\Modules\Assets\Models\CouponTemplate::create([
      'name'=>'测试耗尽券','cash_discount_cents'=>100,'points_discount'=>0,'minimum_cash_cents'=>0,
      'minimum_points'=>0,'valid_days'=>30,'total_quantity'=>1,'issued_quantity'=>1,'idempotency_key_hash'=>hash('sha256','d04-test'),'status'=>'active','created_by_admin_id'=>$admin->id]);
    LotteryPrize::query()->update(['is_enabled'=>false]);
    LotteryPrize::create(['name'=>'测试券','prize_type'=>'coupon','weight'=>1,'sort'=>0,'is_enabled'=>true,'coupon_template_id'=>$tpl->id]);
  `)
  const second=await spin()
  assert.deepEqual([second.cost_type,second.status,balance()],['points','failed',after-20])
  await page.getByText('奖品暂未发放，请联系客服',{exact:true}).first().waitFor()
  await click('知道了')
  await go('lottery/index?view=records')
  await page.getByText('发放失败',{exact:true}).first().waitFor()
  await page.getByText('待发货',{exact:true}).first().waitFor()
  assert.deepEqual(JSON.parse(php("echo json_encode([DB::table('lottery_records')->count(),DB::table('user_coupons')->count()]);")),[2,0])
  console.log('D04 check-in, free spin, address, paid spin failure and history OK')
}).catch(e=>{console.error(e.name,e.message.slice(0,150),e.stack.split('\n').slice(-3));process.exitCode=1})
