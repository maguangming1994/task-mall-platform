const assert = require('node:assert/strict')
const {verifyConsent} = require('./local-h5-login.cjs')
process.env.YUNLABA_ENABLED = 'false'
require('./local-h5-test-api.cjs')(async ({php,newPage,apiOrigin}) => {
  const page = await newPage()
  page.setDefaultTimeout(16000)
  await verifyConsent(page,false,'13800000001')
  const id = php(String.raw`
    $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    $service=app(App\Modules\ExpressPickup\Services\ExpressPickupOrderService::class);
    $order=$service->create($user,['pickup_site'=>'东门驿站','pickup_code'=>'TEST','deliver_building'=>'学生公寓','deliver_address'=>'3号楼','contact_name'=>'测试同学','contact_phone'=>'13800000001','reward_cents'=>500],'r06-test');
    $order->forceFill(['status'=>'delivered','paid_at'=>now(),'delivered_at'=>now()->subHours(20)])->save();
    echo $order->public_id;
  `).trim()
  if(process.argv.includes('--device'))return require('./r06-device.cjs')(page,id,apiOrigin)
  await page.goto('http://127.0.0.1:5173/#/pages-express/detail?id='+id)
  await page.reload()
  for (const [label,reason] of [['发起争议','未收到'],['撤回争议','已找到']]) {
    await page.getByText(label,{exact:true}).click()
    await page.getByPlaceholder(/请填写原因/).fill(reason)
    const [response] = await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST' && r.url().endsWith('/dispute')),
      page.locator('.uni-modal__btn_primary').click()
    ])
    assert.equal(response.status(),200)
    await response.finished()
    await page.reload()
    if (label==='发起争议') {
      await page.getByText(/已暂停确认和结算/).waitFor()
      assert.equal(await page.getByText('确认完成',{exact:true}).count(),0)
    } else {
      await page.getByText(/预计自动确认时间/).waitFor()
      await page.getByText('确认完成',{exact:true}).waitFor()
    }
  }
  console.log('PASS H5 dispute pause, reload, withdrawal and confirmation recovery')
}).catch(error=>{console.error(error.message.slice(0,360));process.exitCode=1})
