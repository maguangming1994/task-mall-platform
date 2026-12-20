const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
const card=process.argv.includes('--card')
const quantity=process.argv.includes('--d06')?2:1
const method=process.argv.includes('--shipping')?'logistics':card||process.argv.includes('--virtual')?'virtual_delivery':'no_logistics'
withTestApi(async({newPage,php})=>{
  const page=await newPage()
  page.setDefaultTimeout(15000)
  await verifyConsent(page,false,'13800000001')
  const user=String.raw`$user=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);`
  const product=php(user+String.raw`
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->forceFill(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学'])->save();
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'d05','display_name'=>'临时运营','password'=>Str::random(32)]);
    $catalog=app(App\Modules\Product\Services\ProductCatalogService::class);
    if ('${method}'==='logistics') app(App\Modules\Account\Services\UserAddressService::class)->create($user,[
      'recipient_name'=>'测试','phone'=>'13800138000','province'=>'广东省','city'=>'深圳市','district'=>'南山区','detail'=>'科技园 1 号','is_default'=>true
    ],'d06-address');
    $shipping='${method}'==='logistics' ? app(App\Modules\Inventory\Services\ShippingTemplateService::class)->create($admin,[
      'name'=>'测试包邮','charge_type'=>'fixed','fixed_amount'=>0,'regions'=>[['region_codes'=>['*'],'deliverable'=>true,'remote_surcharge_amount'=>0]],
      'free_rules'=>[],'enabled'=>true
    ],'d06-shipping')->public_id : null;
    $category=App\Modules\Product\Models\ProductCategory::create(['slug'=>'d05','name'=>'临时分类','status'=>'active','sort_order'=>1]);
    $product=$catalog->create($admin,['product_type'=>'retail','category_id'=>$category->public_id,'name'=>'组合结算测试商品','description'=>'临时库商品',
      'skus'=>[['sku_code'=>'D05-SKU','name'=>'标准规格','specs'=>['规格'=>'标准'],'fulfillment_type'=>'${method}','shipping_template_id'=>$shipping,
        'card_key_enabled'=>${card?'true':'false'},
        'purchase_options'=>[['purchase_mode'=>'cash_points','cash_amount'=>990,'points'=>1200,'enabled'=>true]]]]],'d05-create');
    $catalog->transition($admin,$product,'publish','临时库上架','d05-publish');
    $sku=$product->skus()->firstOrFail();
    if ($sku->card_key_enabled) {
      $import=app(App\Modules\CardKey\Services\CardKeyImportService::class);
      $rows=[];
      for($i=0;$i<${quantity};$i++) $rows[]=['账号'=>Str::random(10),'密码'=>Str::random(20)];
      $import->importFromRows(App\Modules\CardKey\Support\CardKeyScope::platform($sku->id),$rows,'text',null,'admin',$admin->id,'本地测试');
    } else app(App\Modules\Inventory\Services\InventoryService::class)->adjust($admin,$sku,'increase',${quantity},1,'测试入库','d05-stock');
    $ledger=app(App\Modules\Assets\Services\AssetLedgerService::class);
    $ledger->grantPoints($user,3000,'daily_check_in','test','临时库积分','seed-points');
    $ledger->changeWallet($user,2000,'临时库余额','seed-wallet',$admin);
    echo json_encode([$product->public_id,$sku->public_id]);
  `)
  if(!product.startsWith('[')) throw Error(product.slice(0,130))
  const [pid,sku]=JSON.parse(product)
  const url='http://127.0.0.1:5173/#/pages/checkout/index?directBuy=1&productId='+pid+'&skuId='+sku+'&purchaseMode=cash_points&quantity=1'
  page.on('response',r=>{if(r.status()>=400||r.request().method()==='POST')console.log(new URL(r.url()).pathname.split('/').at(-1),r.status())})
  await page.goto(url.replace('quantity=1','quantity='+quantity))
  await page.locator('.pay-choice .wallet').first().click()
  await page.locator('.pay-choice.selected .wallet').waitFor()
  if(method==='logistics'){
    await page.locator('.ab-main:not([disabled])').last().waitFor().catch(async e=>{
      console.log('checkout',await page.locator('.ab-main').last().innerText(),await page.locator('.amount-row').allInnerTexts())
      throw e
    })
  }
  const details = new Map()
  page.on('response', r => {
    if (r.request().method()==='GET' && /\/(orders|payments)\/[^/]+$/.test(new URL(r.url()).pathname)) details.set(r.url(),r)
  })
  const [response]=await Promise.all([
    page.waitForResponse(r=>r.url().endsWith('/payments')&&r.request().method()==='POST'),
    page.locator('.ab-main').last().click()
  ])
  assert.equal(response.status(),201)
  const payment=(await response.json()).data
  assert.deepEqual([payment.channel,payment.status],['wallet','succeeded'])
  await page.waitForURL('**/pages/payment-result/index?**')
  await page.getByText(/支付成功|已支付/).first().waitFor()
  const ledger=JSON.parse(php(user+String.raw`
    $a=$user->assetAccount()->firstOrFail();
    echo json_encode([$a->wallet_available_cents,$a->points_available,DB::table('payments')->count(),DB::table('orders')->count()]);
  `))
  if(card) return require('./check-d21-card.cjs')({page,php,quantity})
  if(quantity===2){
    assert.deepEqual(ledger,[20,600,1,1])
    const context=user+String.raw`
      $admin=App\Modules\Admin\Models\AdminUser::where('account','d05')->sole();
      $order=App\Modules\Order\Models\Order::sole();
      $item=$order->items()->sole()->public_id;
    `
    assert.equal(php(context+String.raw`
      app(App\Modules\Fulfillment\Services\FulfillmentService::class)->create($admin,$order,[
        'method'=>'${method}',
        ...match ('${method}') {
          'logistics'=>['carrier_code'=>'SF','carrier_name'=>'顺丰','tracking_no'=>'D06TEST001'],
          'virtual_delivery'=>['no_logistics_reason'=>'测试交付','virtual_delivery'=>['说明'=>'D06VIRTUAL']],
          default=>['no_logistics_reason'=>'临时权益已交付'],
        },
        'items'=>[['order_item_id'=>$item,'quantity'=>2]]],'d06-delivery');
      echo $order->refresh()->status;
    `),'fulfilled')
    const detail=url.split('#')[0]+'#/pages/order-detail/index?id='+payment.order_id
    await page.goto(detail)
    if(method==='logistics') await page.getByText(/D06TEST001/).first().waitFor()
    if(method==='virtual_delivery') await page.getByText(/D06VIRTUAL/).first().waitFor()
    await page.locator('.bottom-actions .primary').filter({hasText:/确认完成|确认收货/}).click()
    await page.getByText('已完成',{exact:true}).first().waitFor()
    console.log('D06 confirmed')
    if(method==='logistics') return
    const refunded=php(context+String.raw`
      $service=app(App\Modules\Refund\Services\RefundService::class);
      $refund=$service->create($user,$order,['reason_code'=>'buyer_request','items'=>[['order_item_id'=>$item,'quantity'=>1]]],'d06-return');
      $service->approve($admin,$refund,'同意退一件');
      $a=$user->assetAccount()->firstOrFail();
      echo json_encode([$order->refresh()->status,$a->wallet_available_cents,$a->points_available]);
    `)
    assert.deepEqual(JSON.parse(refunded),['partially_refunded',1010,1800])
    await page.reload()
    await page.getByText('部分退款完成',{exact:true}).first().waitFor()
    console.log('D06 partial refund OK')
    // Isolated display fixtures only. No payment provider is contacted.
    const refundId=php(String.raw`
      $refund=DB::table('refunds')->sole();
      DB::table('refunds')->update(['status'=>'processing','refund_wallet_amount'=>0,'refund_external_amount'=>990]);
      DB::table('refund_components')->updateOrInsert(['refund_id'=>$refund->id,'component_type'=>'external'],['amount'=>990,'status'=>'processing']);
      echo $refund->public_id;
    `)
    await page.goto(url.split('#')[0]+'#/pages/after-sale-detail/index?id='+refundId)
    await page.getByText('退款处理中',{exact:true}).first().waitFor()
    php("DB::table('refund_components')->where('component_type','external')->update(['status'=>'failed']);")
    await page.reload()
    await page.getByText(/无需重复申请/).first().waitFor()
    await page.goto(url.split('#')[0]+'#/pages/after-sales/index')
    await page.getByText('本次渠道退款失败',{exact:true}).first().waitFor()
    console.log('D06 simulated processing and failed OK')
    return
  }
  assert.deepEqual(ledger,[1010,1800,1,1])
  console.log('D05 wallet and points OK')
  const resultUrl=page.url()
  const fixtures=[]
  for(const [endpoint,r] of details) fixtures.push(['**'+new URL(endpoint).pathname,await r.json()])
  assert.equal(fixtures.length,2)
  for(const status of ['cancelled','pending']){
    await page.goto('about:blank')
    let polls=0
    for(const [endpoint,body] of fixtures){
      const isPayment=endpoint.includes('/payments/')
      await page.route(endpoint,route=>{
        if(isPayment) polls++
        return route.fulfill({json:{...body,data:{...body.data,status:isPayment?status:'pending_payment'}}})
      })
    }
    await page.goto(resultUrl)
    await page.locator('.btn-main').filter({hasText:status==='cancelled'?'返回订单重试支付':'返回订单继续确认'}).first().waitFor({timeout:30000}).catch(async e=>{
      console.log(polls,(await page.locator('body').innerText()).slice(0,100))
      throw e
    })
    await page.getByText(status==='cancelled'?/支付已取消/:/支付结果仍在确认/).first().waitFor()
    assert.equal(polls,status==='cancelled'?1:8)
    for(const [endpoint] of fixtures) await page.unroute(endpoint)
    console.log('simulated',status,polls)
  }
  for(const state of ['sold-out','off-shelf']){
    if(state==='off-shelf'){
      assert.equal(php(String.raw`
        $admin=App\Modules\Admin\Models\AdminUser::where('account','d05')->firstOrFail();
        $product=App\Modules\Product\Models\Product::where('name','组合结算测试商品')->sole();
        echo app(App\Modules\Product\Services\ProductCatalogService::class)->transition($admin,$product,'off_shelf','联调下架','d05-off')->status;
      `),'off_shelf')
    }
    await page.goto('about:blank')
    await page.goto(url)
    await page.getByText(/超过库存|已下架|商品不存在|商品不可用|已失效|已售罄/).first().waitFor()
    assert.equal(await page.locator('.ab-main:not([disabled])').count(),0)
    assert.equal(php("echo DB::table('orders')->count();"),'1')
    console.log(state,'blocked')
  }
}).catch(e=>{console.error(e.name,e.message.slice(0,160),e.stack.split('\n').slice(-3));process.exitCode=1})
