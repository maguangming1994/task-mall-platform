const assert=require('node:assert/strict')
const {verifyConsent}=require('./local-h5-login.cjs')
require('./local-h5-test-api.cjs')(async({php,newPage})=>{
 const p=await newPage()
 const failures=[]
 p.on('response',r=>{if(r.url().includes('/ai-lab/')||r.status()>=400)console.log(new URL(r.url()).pathname,r.status())})
 p.on('pageerror',e=>failures.push(e.message.slice(0,80)))
 const run=code=>php(String.raw`
 use App\Modules\AiLab\Models\{AiLabTask,AiLabQuota};
 use App\Modules\AiLab\Services\AiLabTaskService;
 $u=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);
 $c=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
 `+code)
 const open=async route=>{
   await p.goto('about:blank')
   await p.goto('http://127.0.0.1:5173/#/'+route)
 }
 const wait=s=>p.getByText(s,{exact:false}).first().waitFor()
 const test=async(name,fn)=>{
   if(process.env.ONLY && !name.match(process.env.ONLY))return
   try{
     await fn()
     await p.screenshot({path:'reports/d-local/'+name+'.png',fullPage:true})
     console.log(name,'OK')
   }catch(e){failures.push(name);console.log(name,e.message.slice(0,112),(await p.locator('body').innerText()).slice(0,125))}
 }
 php(String.raw`foreach(['module_talent_hub','module_ai_lab','module_circle','module_community'] as $code)
 App\Modules\Operations\Models\FeatureFlag::updateOrCreate(['code'=>$code],['mode'=>'enabled','platform_modes'=>['h5'=>'enabled'],'rollout_percentage'=>100]);`)
 await test('D19-guest',async()=>{
   await open('pages/index/index')
   await p.locator('.campus-close').click()
   await p.locator('.home-v13-bell').click()
   await p.waitForURL('**/pages/login/index**')
 })
 await verifyConsent(p,false,'13800000001')
 run(String.raw`
 $u->update(['campus_id'=>$c->id,'major'=>'中文','grade_year'=>2025]);
 App\Modules\Talent\Models\TalentProfile::create(['user_id'=>$u->id,'source'=>'application','display_name'=>'校园达人','gender'=>'unknown','primary_platform_code'=>'douyin','status'=>'suspended']);
 App\Modules\Account\Models\UserAssetAccount::firstOrCreate(['user_id'=>$u->id])->forceFill(['wallet_available_cents'=>500])->save();
 `)
 await test('D14-suspended',async()=>{
   await open('pages-talent/center')
   await wait('达人身份已停用')
   assert.equal(await p.getByText('申请成为达人').count(),0)
 })
 await test('D14-lifecycle',async()=>{
   const update=fields=>run(String.raw`$profile=App\Modules\Talent\Models\TalentProfile::where('user_id',$u->id)->firstOrFail();
   $profile->forceFill(['status'=>'active',${fields}])->save();`)
   for(const [fields,notice] of [
     ["'certification_expires_at'=>now()->addDay()",'达人认证将于'],
     ["'certification_expires_at'=>now()->subMinute()",'达人认证已到期'],
     ["'certification_expires_at'=>null,'authorization_invalidated_at'=>now()",'平台授权已失效'],
     ["'cooperation_terminated_at'=>now()",'合作已终止']
   ]){
     update(fields)
     await open('pages-talent/center')
     await wait(notice)
     if(notice==='平台授权已失效'){
       await p.getByText('提交重新授权核验',{exact:true}).click()
       await p.getByText('已授权',{exact:true}).click()
       await wait('重新授权待平台核验')
       await p.screenshot({path:'reports/d-local/D14-pending.png',fullPage:true})
     }
   }
 })
 await test('D14-history',async()=>{
   run(String.raw`$profile=App\Modules\Talent\Models\TalentProfile::where('user_id',$u->id)->firstOrFail();
   $profile->forceFill(['status'=>'active','cooperation_terminated_at'=>now()])->save();
   $record=$profile->businessRecords()->create(['title'=>'往期校园合作']);
   $profile->settlements()->create(['business_record_id'=>$record->id,'user_id'=>$u->id,'pricing_mode'=>'fixed','settlement_no'=>'D14-HISTORY','amount_cents'=>1200,'status'=>'credited','credited_at'=>now()]);`)
   await open('pages-talent/center?tab=cooperations')
   await wait('往期校园合作')
   await open('pages-talent/center?tab=earnings')
   await wait('合作已终止')
   await wait('D14-HISTORY')
   await wait('+¥12')
 })
 await test('D17-review',async()=>{
   const id=run(String.raw`$owner=App\Models\User::factory()->create();
   $circle=App\Modules\Circle\Models\Circle::create(['campus_id'=>null,'access_mode'=>'review','owner_user_id'=>$owner->id,'name'=>'审核互助圈','category'=>'study','is_published'=>true]);
   $circle->members()->create(['user_id'=>$owner->id,'role'=>'owner','status'=>'active','joined_via'=>'browse','joined_at'=>now()]);
   echo $circle->public_id;`)
   const route='pages/circles-detail/index?id='+id
   await open(route)
   await wait('申请加入')
   await p.locator('.join-btn').click()
   await wait('审核中')
   run("DB::table('circle_join_requests')->where('user_id',$u->id)->update(['status'=>'rejected']);")
   await open(route)
   await wait('重新申请')
   await p.locator('.join-btn').click()
   await wait('审核中')
   assert.equal(run("echo DB::table('circle_join_requests')->where('user_id',$u->id)->count();"),'2')
 })
 await test('D17-owner',async()=>{
   const id=run(String.raw`$applicant=App\Models\User::factory()->create(['nickname'=>'小林同学']);
   $circle=App\Modules\Circle\Models\Circle::create(['campus_id'=>null,'access_mode'=>'review','owner_user_id'=>$u->id,'name'=>'校园书友会','category'=>'study','is_published'=>true]);
   $circle->members()->create(['user_id'=>$u->id,'role'=>'owner','status'=>'active','joined_via'=>'browse','joined_at'=>now()]);
   DB::table('circle_join_requests')->insert(['circle_id'=>$circle->id,'user_id'=>$applicant->id,'created_at'=>now(),'updated_at'=>now()]);
   echo $circle->public_id;`)
   await p.evaluate(id=>uni.setStorageSync('task_mall_active_circle',{id,name:'校园书友会',role:'owner',access_mode:'review'}),id)
   await open('pages-circle/settings/index')
   await wait('小林同学')
   await p.screenshot({path:'reports/d-local/D17-queue.png',fullPage:true})
   await p.getByText('通过',{exact:true}).click()
   await wait('确认同意入圈')
   await p.locator('.uni-modal__btn_primary').click()
   await wait('暂无待审申请')
   assert.equal(run("echo DB::table('circle_join_requests')->where('status','approved')->count();"),'1')
   await p.evaluate(()=>uni.removeStorageSync('task_mall_active_circle'))
 })
 await test('D15-identity',async()=>{
   run(String.raw`
   $a=App\Modules\Admin\Models\AdminUser::create(['account'=>'d15','display_name'=>'测试审核','password'=>Str::random(32)]);
   $s=app(App\Modules\Identity\Services\IdentityVerificationSettingsService::class);
   $s->update(array_replace($s->effective(),['driver'=>'manual','collection_enabled'=>true,'manual_review_enabled'=>true]),[],'本地验证',$a);
   App\Modules\Identity\Models\UserIdentityVerification::create(['user_id'=>$u->id,'provider'=>'manual','status'=>'failed','real_name_masked'=>'测*','identity_number_masked'=>'***','identity_number_hash'=>hash('sha256','demo')]);`)
   await open('pages/identity-verification/index')
   await wait('上次审核未通过')
 })
 await test('D15-auto',async()=>{
   run(String.raw`$a=App\Modules\Admin\Models\AdminUser::create(['account'=>'d15-auto','display_name'=>'本地核验','password'=>Str::random(32)]);
   $s=app(App\Modules\Identity\Services\IdentityVerificationSettingsService::class);
   $s->update(array_replace($s->effective(),['driver'=>'aliyun','collection_enabled'=>true,'manual_review_enabled'=>true]),['access_key_id'=>Str::random(24),'access_key_secret'=>Str::random(32)],'仅验本地页面，不请求外部服务',$a);
   App\Modules\Identity\Models\UserIdentityVerification::create(['user_id'=>$u->id,'provider'=>'manual','status'=>'pending','real_name_masked'=>'测*','identity_number_masked'=>'***','identity_number_hash'=>hash('sha256','demo')]);`)
   await open('pages/identity-verification/index')
   await wait('原申请仍在人工审核中')
   assert.equal(await p.locator('.id-submit').count(),1)
   await p.screenshot({path:'reports/d-local/D15-resubmit.png',fullPage:true})
   run(String.raw`App\Modules\Identity\Models\UserIdentityVerification::where('user_id',$u->id)->where('status','pending')->update(['provider'=>'aliyun','failure_code'=>'provider_unavailable']);`)
   await open('pages/identity-verification/index')
   await wait('已转人工复核')
   assert.equal(await p.locator('.id-submit').count(),0)
 })
 await test('D15-blocked',async()=>{
   await open('pages/account-cancel/index')
   await wait('去查看余额')
 })
 await test('D16-refund',async()=>{
   const id=run(String.raw`
   config(['services.ai_lab.providers.video.base_url'=>'https://video.test','services.ai_lab.providers.video.api_key'=>'fixture','services.ai_lab.providers.video.model'=>'wan2.5-i2v-preview']);
   Queue::fake();
   $t=app(AiLabTaskService::class)->create('user',$u->id,$u->id,null,null,'video',['template_code'=>'dish_preview','topic'=>'午餐','image_url'=>'https://img.test/dish.jpg','resolution'=>'480P','duration'=>10]);
   echo $t->public_id;`)
   const route='pages-ai-lab/task?id='+id
   p.on('response',async r=>{if(r.url().includes('/ai-lab/')&&!r.ok()) console.log((await r.json()).message)})
   await open(route)
   await wait('预占中')
   await p.screenshot({path:'reports/d-local/D16-queued.png',fullPage:true})
   assert.equal(run(`$t=AiLabTask::where('scope_id',$u->id)->firstOrFail();
   $q=AiLabQuota::where('scope_id',$u->id)->firstOrFail();
   echo $t->status.':'.$q->reserved_units;
   app(AiLabTaskService::class)->markFailed($t,'TEST_FAILURE','测试生成失败');
   echo ':'.$q->fresh()->reserved_units.':'.$q->fresh()->used_units;`),'queued:1:0:0')
   await open(route)
   await wait('已退回')
   await wait('测试生成失败')
 })
 await test('D16-purchase',async()=>{
   await open('pages-ai-lab/credits')
   await wait('余额不足')
   run(String.raw`App\Modules\Account\Models\UserAssetAccount::where('user_id',$u->id)->update(['wallet_available_cents'=>15000]);`)
   await p.reload()
   await p.getByText('立即购买',{exact:true}).first().click()
   const [purchase]=await Promise.all([
     p.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/credits/orders')),
     p.locator('.uni-modal__btn_primary').click()
   ])
   assert.equal(purchase.status(),201)
   assert.equal(purchase.headers()['x-ratelimit-remaining'],'9')
   await wait('已到账')
   assert.equal(run(String.raw`echo $u->assetAccount()->firstOrFail()->wallet_available_cents.':'.app(App\Modules\AiLab\Services\AiLabCreditService::class)->account('user',$u->id)->balance;`),'5000:1000')
 })
 await test('D16-review',async()=>{
   const decision=run(String.raw`
   config(['services.ai.providers.primary'=>['base_url'=>'https://ai.test','api_key'=>'fixture','model'=>'test-chat'],
     'services.ai.providers.fallback'=>['base_url'=>'','api_key'=>'','model'=>''],'services.ai.scenes.ai_lab_copy.daily_calls'=>1000]);
   Illuminate\Support\Facades\Http::preventStrayRequests();
   Illuminate\Support\Facades\Http::fake(['https://ai.test/*'=>Illuminate\Support\Facades\Http::response([
     'choices'=>[['message'=>['content'=>'测试文案含绝对化表述：最便宜']]],
     'usage'=>['prompt_tokens'=>20,'completion_tokens'=>10]])]);
   $t=app(AiLabTaskService::class)->create('user',$u->id,$u->id,null,null,'copy',['template_code'=>'campus_note','topic'=>'校园推广测试']);
   echo $t->review_status;`)
   assert.equal(decision,'rejected')
   await open('pages-ai-lab/tasks')
   const row=p.locator('.tasks-row').filter({hasText:'校园推广测试'})
   await row.getByText('未通过审核').waitFor()
   await row.click()
   await wait('未通过')
 })
 await test('D17-circle',async()=>{
   run(String.raw`App\Modules\Circle\Models\Circle::create(['campus_id'=>null,'access_mode'=>'code','join_code'=>'LOCAL2026','name'=>'写作互助圈','description'=>'写作互助','category'=>'study','is_published'=>true]);`)
   await open('pages/circles/index?code=LOCAL2026')
   await wait('写作互助圈')
   const [r]=await Promise.all([p.waitForResponse(r=>r.url().endsWith('/join-by-code')),p.locator('.result-btn').click()])
   assert.ok(r.ok())
   await p.waitForTimeout(1800)
   await wait('写作互助圈')
 })
 await test('D18-activity',async()=>{
   const id=run(String.raw`
   $a=App\Modules\Community\Models\CommunityActivity::create(['campus_id'=>$c->id,'creator_user_id'=>App\Models\User::factory()->create(['campus_id'=>$c->id])->id,'category_code'=>'study','title'=>'自习小组','details'=>'一起自习','location'=>'图书馆','starts_at'=>now()->addDays(2),'participant_limit'=>2,'participant_count'=>1,'status'=>'approved','idempotency_key_hash'=>hash('sha256','study')]);
   echo $a->public_id;`)
   const route='pages/community-activity-detail/index?from=community&id='+id
   await open(route)
   await p.getByText('立即报名').first().click()
   await p.getByText('确认报名',{exact:true}).last().click()
   await wait('报名成功')
   await open(route)
   await p.getByText('退出活动',{exact:true}).click()
   await p.getByText('确认退出',{exact:true}).click()
   await wait('立即报名')
   run("DB::table('community_activities')->where('public_id','"+id+"')->update(['participant_count'=>2]);")
   await open(route)
   await wait('已经满员')
   await p.screenshot({path:'reports/d-local/D18-full.png',fullPage:true})
   run("DB::table('community_activities')->where('public_id','"+id+"')->update(['status'=>'closed','closed_at'=>now()]);")
   await open(route)
   await wait('没有找到这个活动')
   assert.equal(await p.locator('.festival-action').count(),0)
 })
 await test('D19-search',async()=>{
   await open('pages/index/index')
   await p.locator('.home-v13-bell').waitFor()
   await p.waitForTimeout(1000)
   if(await p.locator('.campus-close').isVisible())await p.locator('.campus-close').click()
   await p.locator('.home-v13-bell').click()
   await p.waitForURL('**/pages/message/index**')
   await open('pages/index/index')
   await p.locator('.home-v13-search').click()
   const query='zzlocalempty2026'
   await p.locator('.search-input input').fill(query)
   const categories=['tasks','products','second-hand/items']
   const started=Date.now()
   await Promise.all([
     ...categories.map(async category=>{
       const result=await p.waitForResponse(response=>{
         const url=new URL(response.url())
         return url.pathname==='/api/v1/'+category && url.searchParams.get('keyword')===query
       },{timeout:30000})
       console.log('D19',category,result.status(),Date.now()-started,'ms')
       assert.equal(result.status(),200)
       assert.deepEqual((await result.json()).data.items,[])
     }),
     p.locator('.search-btn').click(),
   ])
   await wait('没有找到「'+query+'」相关内容')
 })
 assert.deepEqual(failures,[])
}).catch(e=>{console.error(e.message.slice(0,260));process.exitCode=1})
