// Disposable SQLite and synthetic, already-scanned local files. No real supplier credentials.
const fs=require('node:fs')
const path=require('node:path')
const assert=require('node:assert/strict')
const {execFileSync}=require('node:child_process')
const {randomUUID}=require('node:crypto')
const prefix='s06-'+randomUUID()
process.env.LOCAL_CHROME='1'
require('./local-h5-test-api.cjs')(async({php,newPage,apiOrigin})=>{
 const page=await newPage()
 const keys=['png','webm','pdf','txt']
 const folder=path.resolve(__dirname,'../apps/api/storage/app/private')
 fs.mkdirSync(folder,{recursive:true})
 try {
  await page.setContent('<p>Supplier task attachment</p>')
  fs.writeFileSync(path.join(folder,prefix+'.png'),await page.screenshot())
  fs.writeFileSync(path.join(folder,prefix+'.pdf'),await page.pdf())
  fs.writeFileSync(path.join(folder,prefix+'.txt'),'<b>proof</b>')
  execFileSync('ffmpeg',['-loglevel','error','-f','lavfi','-i','testsrc2=size=320x180:rate=10','-t','2','-c:v','libvpx',path.join(folder,prefix+'.webm')],{windowsHide:true})
  const session=php(require('./local-task-fixture.cjs')+String.raw`
   $sid=DB::table('suppliers')->insertGetId(['code'=>'LOCAL06','name'=>'本地审核','kind'=>'company','identity_hash'=>hash('sha256','fixture'),
    'identity_encrypted'=>Crypt::encryptString('test'),'contact_encrypted'=>Crypt::encryptString('test'),'services'=>'["task"]','status'=>'active','source'=>'test']);
   $account=DB::table('supplier_accounts')->insertGetId(['login'=>'local-review','password'=>Hash::make(Str::random(32))]);
   $member=DB::table('supplier_members')->insertGetId(['supplier_id'=>$sid,'account_id'=>$account,'role'=>'review']);
   $token=Str::random(48);
   DB::table('supplier_sessions')->insert(['member_id'=>$member,'digest'=>hash('sha256',$token),'expires_at'=>now()->addHour()]);
   $task=App\Modules\Task\Models\Task::where('public_id',$publish('proof',['task_type'=>'one_time']))->firstOrFail();
   $user=App\Models\User::factory()->create(['status'=>'active','phone_verified_at'=>now()]);
   $claim=app(App\Modules\Task\Services\TaskClaimService::class)->claim($user,$task,'local-claim');
   DB::table('supplier_task_projects')->insert(['supplier_id'=>$sid,'public_id'=>(string)Str::ulid(),'title'=>'本地审核测试','budget_cents'=>100,'reward_cents'=>100,
    'quota'=>1,'review_mode'=>'double','status'=>'linked','task_version_id'=>$claim->task_version_id]);
   $ids=[];
   foreach(['png'=>'image/png','webm'=>'video/webm','pdf'=>'application/pdf','txt'=>'text/plain'] as $ext=>$mime){
    $key='${prefix}.'.$ext;
    $bytes=Storage::disk('local')->get($key);
    $ids[]=App\Modules\Upload\Models\UploadedFile::create(['owner_user_id'=>$user->id,'purpose'=>'task_submission','original_name'=>$key,'extension'=>$ext,
     'declared_mime'=>$mime,'detected_mime'=>$mime,'declared_size'=>strlen($bytes),'actual_size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),
     'disk'=>'local','quarantine_path'=>$key,'status'=>'clean','idempotency_key_hash'=>hash('sha256',$key),'ticket_expires_at'=>now()->addHour(),'scanned_at'=>now()])->public_id;
   }
   app(App\Modules\Task\Services\TaskSubmissionService::class)->submit($user,$claim,['text'=>'测试提交'],$ids,'local-proof');
   echo $token;`)
  await page.addInitScript(value=>sessionStorage.setItem('supplier.workspace.v1',value),session)
  const files=[]
  await page.route('**/*',route=>{
   const u=new URL(route.request().url())
   if(u.origin!==apiOrigin)return route.abort()
   if(/^\/supplier(-h5)?\/$/.test(u.pathname))return route.fulfill({path:path.join(__dirname,'../apps/supplier-web',u.pathname,'index.html')})
   if(/^\/supplier\/[\w.-]+\.(js|css)$/.test(u.pathname))return route.fulfill({path:path.join(__dirname,'../apps/supplier-web',u.pathname)})
   if(u.pathname.includes('/files/'))files.push(u.pathname)
   return u.pathname.startsWith('/api/v1/supplier/')?route.continue():route.abort()
  })
  for(const [name,width] of [['supplier',1280],['supplier-h5',390]]){
   await page.setViewportSize({width,height:844})
   await page.goto(apiOrigin+'/'+name+'/#proofs')
   for(const [i,tag] of ['img','video','iframe','pre'].entries()){
    await page.getByText('查看附件 '+(i+1),{exact:true}).click()
    const el=page.locator('dialog '+tag)
    await el.waitFor()
    if(i===0)await page.waitForFunction(()=>document.querySelector('dialog img').naturalWidth>0)
    if(i===1)await el.evaluate(async v=>{v.muted=true;await v.play();v.pause()})
    if(i===2)assert.equal(await el.evaluate(async f=>(await (await fetch(f.src)).text()).slice(0,5)),'%PDF-')
    if(i===3)assert.equal(await el.innerText(),'<b>proof</b>')
    await page.getByText('关闭预览').click()
    await el.waitFor({state:'detached'})
   }
   console.log('PASS',name,'PNG WebM PDF text')
  }
  assert.equal(files.length,8)
  let verifyStage
  if(process.argv.includes('--legacy')){
   const legacy=await newPage()
   const origin='http://127.0.0.1:5174'
   const password=php(String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::where('account','d02')->firstOrFail();
    $password=Str::random(30).'3!';
    $admin->update(['password'=>$password]);
    $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','task_reviewer')->firstOrFail()->id);
    echo $password;`)
   await legacy.setViewportSize({width:1600,height:960})
   await legacy.route('**/*',r=>{
    const u=new URL(r.request().url())
    if(u.origin!==origin)return r.abort()
    if(u.pathname.startsWith('/api/'))return r.continue({url:apiOrigin+u.pathname+u.search})
    return r.continue()
   })
   await legacy.goto(origin+'/#/tasks/audit')
   await legacy.getByPlaceholder('请输入账号').fill('d02')
   await legacy.getByPlaceholder('请输入密码').fill(password)
   await legacy.locator('button[type=submit]').click()
   await legacy.waitForTimeout(1600)
   await legacy.goto(origin+'/#/tasks/audit')
   verifyStage=async(label,approve,reject)=>{
    await legacy.reload()
    const row=legacy.locator('tbody tr[data-row-key]').filter({hasText:label})
    await row.waitFor()
    assert.equal(await row.locator('input[type=checkbox]').isEnabled(),approve)
    assert.equal(await row.getByText('通过',{exact:true}).count(),Number(approve))
    assert.equal(await row.getByText('驳回',{exact:true}).count(),Number(reject))
    console.log('PASS legacy',label)
   }
   await verifyStage('等待供应商初审',false,false)
  }
  await page.locator('select[name=decision]').selectOption('approve')
  await page.locator('input[name=note]').fill('材料完整')
  await page.getByText('提交初审',{exact:true}).click()
  await page.getByText('暂无待初审凭证。').waitFor()
  assert.equal(await page.evaluate(async url=>(await fetch(url,{headers:{Authorization:'Bearer '+sessionStorage.getItem('supplier.workspace.v1')}})).status,files[0]),404)
  console.log('PASS first decision revokes preview')
  if(verifyStage){
   await verifyStage('供应商初审通过',true,true)
   // Exercise the alternate status in the disposable database, then restore the original decision.
   php("DB::table('supplier_task_events')->where('action','first_approve')->update(['action'=>'first_reject']);")
   await verifyStage('供应商建议退回',false,true)
   php("DB::table('supplier_task_events')->where('action','first_reject')->update(['action'=>'first_approve']);")
  }
  php(String.raw`
    $admin=App\Modules\Admin\Models\AdminUser::where('account','d02')->firstOrFail();
    $submission=App\Modules\Task\Models\TaskSubmission::firstOrFail();
    app(App\Modules\Task\Services\TaskSubmissionService::class)->review($admin,$submission,'approve',null,null,'local-final');
    $sid=DB::table('suppliers')->where('code','LOCAL06')->value('id');
    DB::table('supplier_members')->where('supplier_id',$sid)->update(['role'=>'owner']);
    DB::table('supplier_task_projects')->insert(['supplier_id'=>$sid,'public_id'=>(string)Str::ulid(),
     'title'=>'旧项目','budget_cents'=>500,'reward_cents'=>100,'quota'=>5,'review_mode'=>'auto','status'=>'approved']);
  `)
  await page.goto(apiOrigin+'/supplier/#projects')
  await page.getByText('已发至用户钱包 ¥1.00',{exact:true}).waitFor()
  await page.getByText('平台通过 1 份 · 申诉中 0 份',{exact:true}).waitFor()
  const old=page.locator('section.item').filter({hasText:'旧项目'})
  await old.locator('select').selectOption('double')
  await old.getByText('更改并重新提报').click()
  await old.getByText('待审核',{exact:true}).waitFor()
  await old.getByText('预算 ¥5.00 · 5 份 × ¥1.00',{exact:true}).waitFor()
  await page.goto(apiOrigin+'/supplier-h5/#projects')
  await page.reload()
  await page.getByText('已发至用户钱包 ¥1.00',{exact:true}).waitFor()
  await old.getByText('待审核',{exact:true}).waitFor()
  console.log('PASS platform decision, wallet summary and supplier resubmission')
 } finally {
  for(const ext of keys)fs.rmSync(path.join(folder,prefix+'.'+ext),{force:true})
 }
}).catch(e=>{console.error(e.message.split('Command failed:')[0].slice(0,300));process.exitCode=1})
