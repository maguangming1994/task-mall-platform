const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const {verifyConsent}=require('./local-h5-login.cjs')
const out=path.resolve(__dirname,'../reports/d11-push')
fs.mkdirSync(out,{recursive:true})
Object.assign(process.env,{APP_URL:'http://127.0.0.1:5173',UPLOAD_DISK:'local',UPLOAD_MODE:'local_proxy',UPLOAD_SCANNER:'local_safe'})
require('./local-h5-test-api.cjs')(async({php,newPage})=>{
 const p=await newPage()
 p.setDefaultTimeout(10000)
 await verifyConsent(p,false,'13800000001')
 const boot=String.raw`
 use App\Modules\Push\Models\{PushTeam,PushTeamMember,PushTeamApplication,PushTask,PushPosition,PushSubmission};
 $service=app(App\Modules\Push\Services\PushService::class);
 $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
 `
 const run=code=>php(boot+code)
 const [team,task]=JSON.parse(run(String.raw`
 $c=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
 $user->update(['campus_id'=>$c->id,'major'=>'数学','grade_year'=>2025]);
 App\Modules\Identity\Models\UserIdentityVerification::create(['user_id'=>$user->id,'provider'=>'manual','status'=>'verified','real_name_masked'=>'测*','identity_number_masked'=>'***','identity_number_hash'=>hash('sha256','test-'.$user->id),'verified_at'=>now()]);
 $leader=App\Models\User::factory()->create(['campus_id'=>$c->id,'nickname'=>'测试团长','phone_verified_at'=>null]);
 $t=PushTeam::create(['campus_id'=>$c->id,'name'=>'校园推广队','leader_user_id'=>$leader->id,'status'=>'recruiting']);
 PushTeamMember::create(['campus_id'=>$c->id,'team_id'=>$t->id,'user_id'=>$leader->id,'role'=>'leader','level_code'=>'A1','status'=>'active','stats_month'=>now()->format('Y-m'),'joined_at'=>now()]);
 $service->syncMemberCount($t);
 $task=PushTask::create(['campus_id'=>$c->id,'title'=>'校园活动推广','reward_cents'=>500,'quota'=>10,'per_user_limit'=>1,'status'=>'published']);
 App\Modules\Admin\Models\AdminUser::create(['account'=>'d11','display_name'=>'测试审核','password'=>Str::random(32)]);
 echo json_encode([$t->public_id,$task->public_id]);`))
 const admin=String.raw`$admin=App\Modules\Admin\Models\AdminUser::where('account','d11')->firstOrFail();`
 const go=async(name,id='')=>{await p.goto('http://127.0.0.1:5173/#/pages/push-'+name+'/index?id='+id);await p.reload()}
 const text=s=>p.getByText(s,{exact:true}).first()
 const shot=async key=>{await p.waitForTimeout(1600);await p.screenshot({path:path.join(out,key+'.png'),fullPage:true});console.log(key)}
 const post=async(label,suffix,confirm=true)=>{
   const wait=p.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/'+suffix))
   await text(label).click()
   if(confirm)await p.locator('.uni-modal__btn_primary').last().click()
   const r=await wait
   const body=await r.json()
   console.log(label,r.status(),body.data?.status||body.message)
   assert.ok(r.ok())
   return body.data
 }
 const claim=async()=>{await go('task-detail',task);return (await post('领取推广位','positions')).id}
 const count=()=>Number(run("echo PushTask::firstOrFail()->claimed_count;"))
 try{
   for(const approve of [false,true]){
     await go('team-detail',team)
     const rejected=p.getByText('上次入团申请未通过：请补充推广计划',{exact:true})
     if(approve){
       await rejected.waitFor()
       assert.ok(await rejected.evaluate(el=>el.getBoundingClientRect().bottom < document.querySelector('.bottom-bar').getBoundingClientRect().top))
       await shot('00-application-rejected')
     }
     await post('申请入团','apply')
     await text('已申请，等待审核').waitFor()
     assert.equal(await rejected.count(),0)
     const review=run(admin+`echo $service->reviewApplication(null,$admin,PushTeamApplication::latest('id')->firstOrFail(),${approve},'请补充推广计划')->status;`)
     assert.equal(review,approve?'approved':'rejected')
   }
   await go('team-detail',team)
   await text('进入我的团队').waitFor()
   await shot('01-joined')
   await claim()
   await go('positions')
   await post('放弃','release')
   assert.equal(count(),0)
   const expired=await claim()
   run("PushPosition::latest('id')->firstOrFail()->update(['expires_at'=>now()->subMinute()]);")
   await go('submit',expired)
   await text('已到期').waitFor()
   assert.equal(count(),0)
   await shot('02-expired')
   const pos=await claim()
   for(const approve of [false,true]){
     await go('positions')
     if(approve){
       await p.getByText(/上次未通过.*补充现场照片/).first().waitFor()
       await shot('03-rejected')
     }
     await text(approve?'重新交单':'去交单').click()
     const [picker]=await Promise.all([p.waitForEvent('filechooser'),p.locator('.upload-add').click()])
     const bytes=run(`$i=imagecreatetruecolor(${approve?201:180},160);imagefill($i,0,0,0x279789);ob_start();imagepng($i);echo base64_encode(ob_get_clean());`)
     await picker.setFiles({name:'proof.png',mimeType:'image/png',buffer:Buffer.from(bytes,'base64')})
     await p.locator('.upload-item').waitFor()
     await post('提交审核',pos+'/submissions',false)
     const reviewed=run(admin+`echo $service->reviewSubmission($admin,PushSubmission::latest('id')->firstOrFail(),${approve},'补充现场照片')->status;`)
     assert.equal(reviewed,approve?'approved':'rejected')
     await p.waitForTimeout(1400)
   }
   await go('positions')
   await text('交单状态：已通过').waitFor()
   await shot('04-approved')
   if(process.env.CHECK_D12==='1') await require('./check-d12-settlement.cjs')({p,run,admin,go,text})
   run("$t=PushTeam::firstOrFail();$t->update(['status'=>'suspended']);$service->closeTeamPositions($t);")
   await go('team-detail',team)
   await text('已暂停').waitFor()
   await shot('05-suspended')
   assert.deepEqual(JSON.parse(run("echo json_encode(PushSubmission::orderBy('id')->pluck('status'));")),['rejected','approved'])
 }catch(e){console.log((await p.locator('body').innerText()).slice(-270));throw e}
 finally{run(String.raw`foreach(App\Modules\Upload\Models\UploadedFile::where('purpose','task_submission')->get() as $f)if($f->quarantine_path)Storage::disk('local')->delete($f->quarantine_path);`)}
}).catch(e=>{console.error(e.message.slice(0,360));process.exitCode=1})
