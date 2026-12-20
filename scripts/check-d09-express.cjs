const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const {verifyConsent}=require('./local-h5-login.cjs')
process.env.YUNLABA_ENABLED='false'
require('./local-h5-test-api.cjs')(async({php,newPage})=>{
  const out=path.resolve(__dirname,'../reports/d09-express')
  fs.mkdirSync(out,{recursive:true})
  const page=await newPage()
  page.setDefaultTimeout(14000)
  await verifyConsent(page,false,'13800000001')
  const ids=JSON.parse(php(String.raw`
    $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    App\Modules\Account\Models\UserAssetAccount::updateOrCreate(['user_id'=>$user->id],['wallet_available_cents'=>100,'wallet_frozen_cents'=>0,'version'=>1]);
    $service=app(App\Modules\ExpressPickup\Services\ExpressPickupOrderService::class);
    foreach(['wallet','pending','processing','failed','refunded'] as $state){
      $o=$service->create($user,['pickup_site'=>'东门驿站','pickup_code'=>'TEST','deliver_building'=>'学生公寓','deliver_address'=>'3号楼','contact_name'=>'测试同学','contact_phone'=>'13800000001','reward_cents'=>500],'test-ep-'.$state);
      if($state!=='wallet') $o->forceFill(['status'=>'cancelled','cancelled_at'=>now(),'paid_at'=>now(),'payment_method'=>'saobei','refund_status'=>$state,'refunded_at'=>$state==='refunded'?now():null])->save();
      $ids[$state]=$o->public_id;
    }
    echo json_encode($ids);
  `))
  const go=async id=>{await page.goto('http://127.0.0.1:5173/#/pages-express/detail?id='+id);await page.reload()}
  const balance=amount=>php(String.raw`$u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $a=App\Modules\Account\Models\UserAssetAccount::where('user_id',$u->id)->firstOrFail();
    if(${amount??-1}>=0)$a->update(['wallet_available_cents'=>${amount??-1}]);
    echo $a->wallet_available_cents;`)
  const shot=async key=>{await page.waitForTimeout(1600);await page.screenshot({path:path.join(out,key+'.png'),fullPage:true});console.log(key)}
  const act=async (button,action,status)=>{
    const res=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/'+action))
    await button.click()
    assert.equal((await res).status(),status)
  }
  try{
    await go(ids.wallet)
    const pay=page.locator('.footer .primary').filter({hasText:'余额支付'}).first()
    await act(pay,'payments',422)
    await page.getByText(/余额不足/).first().waitFor()
    await page.screenshot({path:path.join(out,'01-insufficient.png'),fullPage:true})
    assert.equal(balance(),'100')
    balance(1000)
    await act(pay,'payments',200)
    assert.equal(balance(),'500')
    await page.locator('.footer .ghost:not([disabled]):not([aria-disabled=true])').filter({hasText:'取消需求'}).click()
    await page.getByText(/已支付的金额会退回钱包余额/).waitFor()
    await act(page.locator('.uni-modal__btn_primary'),'cancel',200)
    await page.getByText('已退回钱包余额。',{exact:true}).waitFor()
    assert.equal(balance(),'1000')
    await shot('02-refund')
    for(const kind of ['local','exception','timeout']){
      const result=JSON.parse(php(String.raw`
        $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
        $service=app(App\Modules\ExpressPickup\Services\ExpressPickupOrderService::class);
        $kind='${kind}';
        $o=$service->create($user,['pickup_site'=>'校园驿站','pickup_code'=>'TEST','deliver_building'=>'学生公寓','deliver_address'=>'一楼','contact_name'=>'测试同学','contact_phone'=>'13800000001','reward_cents'=>500],'ep-'.$kind);
        $o=$service->payWithWallet($user,$o,'pay-'.$kind);
        if($kind==='local'){
          $o->forceFill(['paid_at'=>now()->subMinutes(31)])->save();
          $service->cancelStalePendingAccept();
          $service->cancelStalePendingAccept();
        }else{
          $delivery=App\Modules\Yunlaba\Models\YunlabaDelivery::create(['express_pickup_order_id'=>$o->id,'external_order_no'=>$o->order_no,'status'=>$kind,'rider_name'=>'测试骑手']);
          $o->forceFill(['status'=>'cancelled','cancelled_at'=>now()])->save();
          $job=new App\Modules\Yunlaba\Jobs\RefundYunlabaReverseDeliveryJob($delivery->id);
          $job->handle();
          $job->handle();
        }
        echo json_encode([$o->public_id,$o->fresh()->status,DB::table('wallet_transactions')->where('business_id',$o->public_id)->orderBy('id')->pluck('change_available_cents')]);`))
      assert.deepEqual(result.slice(1),['cancelled',[-500,500]])
      assert.equal(balance(),'1000')
      await go(result[0])
      await page.getByText('已退回钱包余额。',{exact:true}).waitFor()
      const copy={local:'超时无人接单，系统已自动取消。',exception:'外部配送异常，订单已取消。',timeout:'外部配送超时，订单已取消。'}
      await page.getByText(copy[kind],{exact:true}).waitFor()
      assert.equal(await page.getByText('云喇叭配送',{exact:true}).count(),kind==='local'?0:1)
      await shot('06-'+kind)
    }
    for(const [state,tip] of Object.entries({pending:'原路退款待提交。',processing:'原路退款处理中，请稍后查看。',failed:'退款失败，请联系客服核对。',refunded:'已原路退款，请查看支付渠道账单。'})){
      await go(ids[state])
      await page.getByText(tip,{exact:true}).waitFor()
      assert.equal(await pay.count(),0)
      await shot(state)
    }
  }catch(e){console.log((await page.locator('body').innerText()).slice(0,240));throw e}
}).catch(e=>{console.error(e.message.slice(0,240));process.exitCode=1})
