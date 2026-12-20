const assert = require('node:assert/strict')
const { verifyConsent } = require('./local-h5-login.cjs')

require('./local-h5-test-api.cjs')(async ({ php, newPage }) => {
  const buyer = await newPage(), seller = await newPage()
  const ids = []
  for (const page of [buyer, seller]) {
    page.setDefaultTimeout(15000)
    await verifyConsent(page, false, '1380000000' + (ids.length + 1))
    ids.push(Number(php(String.raw`
      $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
      $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
      $user->update(['campus_id'=>$campus->id,'major'=>'数学','grade_year'=>2025]);
      App\Modules\Account\Models\UserAssetAccount::updateOrCreate(['user_id'=>$user->id],
        ['wallet_available_cents'=>1000,'wallet_frozen_cents'=>0,'version'=>1]);
      echo $user->id;`)))
  }
  assert.notEqual(ids[0],ids[1])
  const setup = String.raw`
    use App\Modules\SecondHand\Models\{SecondHandItem,SecondHandOrder,SecondHandRefund};
    use App\Modules\SecondHand\Http\Controllers\{SecondHandOrderController,SecondHandRefundController};
    $buyer=App\Models\User::findOrFail(${ids[0]});
    $seller=App\Models\User::findOrFail(${ids[1]});
    $request=function($actor,$input){
      $r=Illuminate\Http\Request::create('/','POST',$input);
      $r->setUserResolver(fn()=>$actor);
      return $r;
    };
    $refunds=app(SecondHandRefundController::class);
    $balance=fn()=>App\Modules\Account\Models\UserAssetAccount::where('user_id',$buyer->id)->value('wallet_available_cents');
  `
  const [id, balance] = JSON.parse(php(setup+String.raw`
    $item=SecondHandItem::create(['campus_id'=>$seller->campus_id,'seller_user_id'=>$seller->id,
      'title'=>'仲裁测试书籍','price'=>500,'trade_type'=>'meetup','status'=>'on_sale','audit_status'=>'approved',
      'idempotency_key_hash'=>hash('sha256','e14-book')]);
    $orders=app(SecondHandOrderController::class);
    $orders->store($request($buyer,['item_id'=>$item->public_id]));
    $order=SecondHandOrder::sole();
    $orders->pay($request($buyer,['payment_method'=>'wallet']),$order,app(App\Modules\Payment\Services\PaymentSceneChannelService::class));
    $refunds->request($request($buyer,['reason'=>'书页缺失']),$order->fresh());
    echo json_encode([$order->public_id,$balance()]);`))
  assert.equal(balance,500)
  const open = async page => {
    await page.goto('about:blank')
    await page.goto('http://127.0.0.1:5173/#/pages/second-hand-refund/index?id='+id)
  }
  const label = (page,name) => page.getByText(name,{exact:true}).first()
  const shot = (page,name) => page.screenshot({path:'reports/e14/'+name+'.png',fullPage:true})
  await open(buyer)
  await label(buyer,'撤销申请').waitFor()
  await label(buyer,'联系卖家').waitFor()
  assert.equal(await label(buyer,'同意退款').count(),0)
  await shot(buyer,'buyer-pending')
  await open(seller)
  await label(seller,'同意退款').waitFor()
  assert.equal(await label(seller,'撤销申请').count(),0)
  await shot(seller,'seller-pending')
  await label(seller,'拒绝').click()
  await seller.locator('.uni-modal__btn_primary').click()
  await label(seller,'卖家拒绝退款').waitFor()
  await open(buyer)
  await label(buyer,'申请平台介入').click()
  await buyer.locator('.uni-modal__btn_primary').click()
  await label(buyer,'平台仲裁中').waitFor()
  await shot(buyer,'arbitrating')
  const result = JSON.parse(php(setup+String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'e14','display_name'=>'本地仲裁','password'=>Str::random(32)]);
    $refunds->arbitrate($request($admin,['decision'=>'approve','note'=>'核实缺页']),SecondHandRefund::sole());
    echo json_encode([SecondHandRefund::sole()->status,$balance()]);`))
  assert.deepEqual(result,['arbitrated_approved',1000])
  await open(buyer)
  await label(buyer,'平台仲裁通过').waitFor()
  await shot(buyer,'refunded')
  console.log('E14 roles, rejection, escalation, arbitration, wallet OK')
  for (const page of [buyer,seller]) {
    await page.goto('about:blank')
    await page.goto('http://127.0.0.1:5173/#/pages/notifications/index?category=second_hand')
    const notice = page.locator('.msg-row').filter({hasText:'平台仲裁结果'})
    await notice.first().waitFor()
    assert.equal(await notice.count(),1)
    await notice.click()
    await page.waitForURL('**/pages/second-hand-order-detail/index?id='+id)
    await page.getByText('仲裁测试书籍').first().waitFor()
  }
  console.log('E16 arbitration notices reached both roles once and opened correct order')
}).catch(error => { console.error(error.message.slice(-480)); process.exitCode=1 })
