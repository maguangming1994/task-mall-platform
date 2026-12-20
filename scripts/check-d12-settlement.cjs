// CHECK_D12=1 node scripts/check-d11-push.cjs
const assert=require('node:assert/strict')
module.exports=async({p,run,admin,go,text})=>{
 const state=()=>JSON.parse(run(`$a=DB::table('user_asset_accounts')->where('user_id',$user->id)->first();
 echo json_encode([$a->wallet_available_cents??0,$a->wallet_frozen_cents??0,PushSubmission::whereNotNull('settled_at')->count()]);`))
 const shot=async name=>p.screenshot({path:'reports/d12-settlement/'+name+'.png',fullPage:true})
 const check=async(label,name)=>{
   await go('earnings')
   await p.locator('.settle').getByText(label,{exact:true}).or(p.locator('.settle').filter({hasText:label})).first().waitFor()
   await shot(name)
   console.log(name,state())
 }
 await check('待结算','pending')
 const batch=admin+String.raw`$b=App\Modules\Push\Models\PushSettlement::firstOrFail();`
 run(admin+`$b=$service->buildSettlement($admin,now()->toDateString(),now()->toDateString(),$user->campus_id);$service->confirmSettlement($b);`)
 assert.equal(run(batch+`DB::statement("CREATE TEMP TRIGGER fail_credit BEFORE INSERT ON wallet_transactions BEGIN SELECT RAISE(ABORT,'test_credit_failure'); END");
 try{$service->paySettlement($admin,$b);}catch(Throwable $e){if(!str_contains($e->getMessage(),'test_credit_failure'))throw $e;echo $b->fresh()->status;}`),'pending')
 assert.deepEqual(state(),[0,0,0])
 await check('待结算','rollback')
 run(batch+'$service->paySettlement($admin,$b);')
 await check('已结算','paid')
 assert.deepEqual(state(),[500,0,1])
 await text('去提现').click()
 await text('全部提现').click()
 if(!await p.locator('.wd-agree .on').count())await p.locator('.mine-check').first().click()
 await p.waitForTimeout(900)
 if(await text('试算手续费').isVisible())await text('试算手续费').click()
 await text('确认提现').click()
 const response=p.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('withdraw'))
 await p.locator('.uni-modal__btn_primary').last().click()
 assert.ok((await response).ok())
 assert.deepEqual(state(),[0,500,1])
 await text('已提交审核').waitFor()
 await shot('withdraw')
}
