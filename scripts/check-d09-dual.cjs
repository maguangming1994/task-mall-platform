const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const {verifyConsent} = require('./local-h5-login.cjs')
const out = path.resolve(__dirname,'../reports/d09-express')
fs.mkdirSync(out,{recursive:true})
process.env.YUNLABA_ENABLED='false'
require('./local-h5-test-api.cjs')(async({php,newPage})=>{
  const buyer=await newPage(), rider=await newPage()
  const go=async(p,page)=>{await p.goto('http://127.0.0.1:5173/#/pages-express/'+page);await p.reload()}
  const shot=async(p,key)=>{await p.waitForTimeout(1700);await p.screenshot({path:path.join(out,key+'.png'),fullPage:true})}
  const post=async(p,label,suffix,status=200)=>{
    const [r]=await Promise.all([p.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(suffix)),p.getByText(label,{exact:true}).first().click()])
    assert.equal(r.status(),status,label+' '+r.status())
    const data=(await r.json()).data
    console.log(label,status,data.status||data.order?.status)
    return data
  }
  for(const [i,p] of [buyer,rider].entries()){
    p.setDefaultTimeout(16000)
    await verifyConsent(p,false,'1380000000'+(i+1))
    php(String.raw`
      $u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
      $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
      $u->update(['campus_id'=>$campus->id,'major'=>'数学','grade_year'=>2025]);
      App\Modules\Account\Models\UserAssetAccount::updateOrCreate(['user_id'=>$u->id],['wallet_available_cents'=>${i?0:1000},'wallet_frozen_cents'=>0,'version'=>1]);
      if(${i}) App\Modules\ExpressPickup\Models\ExpressPickupRunner::create(['campus_id'=>$campus->id,'user_id'=>$u->id,'status'=>'active','real_name'=>'测试骑手','phone'=>'13800000002','applied_at'=>now(),'reviewed_at'=>now()]);
    `)
  }
  try{
    await go(buyer,'create')
    for(const [hint,value] of [['菜鸟驿站','东门驿站'],['8-2-3021','TEST-09'],['纸箱','纸箱小件'],['学生公寓','三号楼'],['3-412','一楼大厅'],['收件人姓名','测试同学']]){
      await buyer.locator('.field').filter({hasText:hint}).locator('input').first().fill(value)
    }
    const phone=buyer.locator('.field').filter({hasText:'联系电话'}).locator('input')
    if(await phone.count()) await phone.first().fill('13800000001')
    const order=await post(buyer,'提交并去支付','/express-pickup/orders',201)
    assert.equal(order.total_cents,500)
    await buyer.waitForTimeout(2500)
    await go(buyer,'detail?id='+order.id)
    await buyer.locator('.hero-status').waitFor()
    if(await buyer.getByText('余额支付',{exact:true}).count())await post(buyer,'余额支付','/payments')
    await buyer.getByText(/支付成功，等待接单/).first().waitFor()
    php(String.raw`App\Modules\ExpressPickup\Models\ExpressPickupOrder::firstOrFail()->update(['print_status'=>'failed']);`)
    await buyer.reload()
    await buyer.getByText(/小票打印失败/).waitFor()
    assert.equal(await buyer.getByText('余额支付',{exact:true}).count(),0)
    await shot(buyer,'03-print-failed')
    await go(rider,'runner-hall')
    const accepted=await post(rider,'立即接单','/accept')
    assert.equal(accepted.id,order.id)
    await go(rider,'runner-center')
    await rider.getByText('确认取件',{exact:true}).waitFor()
    assert.ok((await rider.locator('body').innerText()).includes('TEST-09'))
    await shot(rider,'04-accepted')
    assert.equal((await post(rider,'确认取件','/pickup')).status,'picked_up')
    assert.equal((await post(rider,'标记送达','/deliver')).status,'delivered')
    await buyer.reload()
    assert.equal((await post(buyer,'确认完成','/confirm')).status,'completed')
    await buyer.reload()
    await buyer.getByText(/订单已完成/).first().waitFor()
    await shot(buyer,'05-completed')
    const state=JSON.parse(php(String.raw`
      $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'d09','display_name'=>'临时结算','password'=>Str::random(32)]);
      $o=App\Modules\ExpressPickup\Models\ExpressPickupOrder::firstOrFail();
      $s=app(App\Modules\ExpressPickup\Services\ExpressPickupSettlementService::class);
      $day=$o->completed_at->toDateString();
      $batch=$s->build($admin->id,$day,$day,$o->campus_id);
      $paid=$s->pay($admin->id,$s->confirm($batch));
      $balance=fn($id)=>(int)App\Modules\Account\Models\UserAssetAccount::where('user_id',$id)->value('wallet_available_cents');
      echo json_encode([$paid->status,(int)$paid->total_cents,$balance($o->user_id),$balance($o->runner_user_id),$o->fresh()->settled_at!==null,
        DB::table('wallet_transactions')->whereIn('business_id',[$o->public_id,$paid->public_id])->orderBy('id')->pluck('change_available_cents')]);
    `))
    console.log('settlement, cents, buyer, rider, settled',state)
    assert.deepEqual(state,['paid',500,500,500,true,[-500,500]])
  }catch(e){
    for(const p of [buyer,rider])console.log((await p.locator('body').innerText()).slice(-140))
    throw e
  }
}).catch(e=>{console.error(e.message.slice(0,300));process.exitCode=1})
