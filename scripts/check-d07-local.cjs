const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
const go=(p,route,id)=>p.goto('http://127.0.0.1:5173/#/pages/second-hand-'+route+'/index'+(id?'?id='+id:''))
const click=(p,t)=>p.getByText(t,{exact:true}).last().click()
async function post(p,end,action,modal=false){
  const [r]=await Promise.all([
    p.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(end)),
    (async()=>{await action();if(modal) await p.locator('.uni-modal__btn_primary').click()})()
  ]).catch(async e=>{console.log(p.url().split('?')[0],(await p.locator('body').innerText()).slice(-180));throw e})
  const body=await r.json()
  console.log(end,r.status(),body.data?.status||body.message)
  assert.ok(r.ok())
  return body.data
}
withTestApi(async({newPage,php})=>{
  const seller=await newPage(), buyer=await newPage()
  for(const [i,p] of [seller,buyer].entries()){
    p.setDefaultTimeout(15000)
    p.on('response',r=>{if(r.status()>=400)console.log(new URL(r.url()).pathname.split('/').at(-1),r.status())})
    await verifyConsent(p,false,'1380000000'+(i+1))
  }
  const ctx=String.raw`
    use App\Modules\SecondHand\Models\SecondHandItem;
    use App\Modules\SecondHand\Models\SecondHandOrder;
    use App\Modules\SecondHand\Models\SecondHandRefund;
    use App\Modules\SecondHand\Http\Controllers\SecondHandItemController;
    use App\Modules\SecondHand\Http\Controllers\SecondHandRefundController;
    $admin=App\Modules\Admin\Models\AdminUser::firstOrCreate(['account'=>'d07'],['display_name'=>'测试运营','password'=>Str::random(32)]);
    $ids=App\Modules\Legal\Models\UserLegalConsent::orderBy('id')->pluck('user_id')->unique()->values();
    $buyer=App\Models\User::findOrFail($ids[1]);
    $req=Illuminate\Http\Request::create('/','POST',['decision'=>'approve','note'=>'测试仲裁']);
    $req->setUserResolver(fn()=>$admin);
  `
  assert.equal(php(ctx+String.raw`
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    echo App\Models\User::whereIn('id',$ids)->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
  `),'2')
  async function publish(title,reject=false){
    await seller.goto('about:blank')
    await go(seller,'publish')
    await seller.locator('.pb-picker .pb-select-value').first().waitFor()
    await seller.locator('input').first().fill(title)
    await seller.locator('textarea').first().fill('联调专用闲置教材')
    await seller.locator('.pb-price-input input').first().fill('12')
    await seller.locator('input').last().fill('图书馆')
    const item=await post(seller,'/second-hand/items',()=>seller.locator('.pb-submit').click())
    assert.equal(php(ctx+String.raw`
      $item=SecondHandItem::latest('id')->firstOrFail();
      if(!$item->category_id) exit(1);
      if(${reject}) $req->merge(['decision'=>'reject','reason'=>'违规商品测试']);
      app(SecondHandItemController::class)->adminReview($req,$item,app(App\Modules\Audit\Services\AuditLogger::class));
      echo $item->refresh()->audit_status;
    `),reject?'rejected':'approved')
    return item.id
  }
  async function buy(id,expected=200){
    await buyer.goto('about:blank')
    await go(buyer,'buy',id)
    const [order,payment]=await Promise.all([
      post(buyer,'/second-hand/orders',()=>buyer.locator('.pay-btn').click()),
      buyer.waitForResponse(r=>r.url().endsWith('/pay')&&r.request().method()==='POST')
    ])
    assert.equal(payment.status(),expected)
    assert.equal(order.item_id,id)
    await buyer.waitForURL('**/pages/second-hand-order-detail/index?**')
    return order.id
  }
  const balance=()=>php(ctx+'echo $buyer->assetAccount()->firstOrFail()->wallet_available_cents;')
  const fund=()=>php(ctx+String.raw`app(App\Modules\Assets\Services\AssetLedgerService::class)->changeWallet($buyer,10000,'临时余额','d07-credit',$admin);`)
  async function trade(){
  const item=await publish('联调教材一')
  await buy(item,422)
  assert.equal((await post(buyer,'/cancel',()=>click(buyer,'取消订单'),true)).status,'cancelled')
  fund()
  const order=await buy(item)
  await go(seller,'order-detail',order)
  await click(seller,'确认交付')
  await post(seller,'/ship',()=>seller.locator('.ab-main').click(),true)
  await buyer.reload()
  await post(buyer,'/complete',()=>click(buyer,'确认收货'),true)
  assert.equal(php(ctx+'echo SecondHandItem::sole()->status;'),'sold')
  assert.equal(balance(),'8800')
  await go(buyer,'detail',item)
  await click(buyer,'已售出')
  await go(buyer,'buy',item)
  await buyer.getByText('商品已售出',{exact:true}).waitFor()
  assert.equal(await buyer.locator('.pay-btn').count(),0)
  console.log('D07 trade OK')
  }
  if(!process.argv.includes('--dispute')) return trade()
  fund()
  const dispute=await buy(await publish('联调教材二'))
  await click(buyer,'申请退款')
  await buyer.locator('.chip').first().click()
  await post(buyer,'/refund',()=>click(buyer,'提交退款申请'))
  await go(seller,'refund',dispute)
  await post(seller,'/refund/respond',()=>click(seller,'拒绝'),true)
  await buyer.goto('about:blank')
  await go(buyer,'refund',dispute)
  await post(buyer,'/refund/escalate',()=>click(buyer,'申请平台介入'),true)
  assert.equal(balance(),'8800')
  assert.equal(php(ctx+`
    $refund=SecondHandRefund::sole();
    if($refund->status!=='arbitrating') exit(1);
    app(SecondHandRefundController::class)->arbitrate($req,$refund);
    echo SecondHandOrder::findOrFail($refund->order_id)->status;
  `),'refunded')
  assert.equal(balance(),'10000')
  console.log('D07 arbitration OK')
  const removed=await publish('待下架教材')
  await seller.goto('about:blank')
  await go(seller,'my')
  await seller.locator('.my-card').filter({hasText:'待下架教材'}).getByText('下架',{exact:true}).click()
  const [result]=await Promise.all([seller.waitForResponse(r=>r.request().method()==='DELETE'&&r.url().endsWith(removed)),seller.locator('.uni-modal__btn_primary').click()])
  assert.equal((await result.json()).data.status,'off_shelf')
  const rejected=await publish('违规教材',true)
  for(const id of [removed,rejected]){
    for(const route of ['detail','buy']){
      await buyer.goto('about:blank')
      const [response]=await Promise.all([
        buyer.waitForResponse(r=>new URL(r.url()).pathname.endsWith('/second-hand/items/'+id)),
        go(buyer,route,id)
      ])
      assert.equal(response.status(),404)
      await buyer.getByText('商品已下架或不可查看',{exact:true}).waitFor()
      assert.equal(await buyer.locator('.pay-btn,.dt-buy-btn').count(),0)
    }
  }
  console.log('D07 removed and rejected blocked')
}).catch(e=>{console.error(e.message.slice(0,300),e.stack.split('\n').slice(-3));process.exitCode=1})
