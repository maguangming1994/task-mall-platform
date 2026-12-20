const withApi=require('./local-h5-test-api.cjs')
const fixture=require('./local-task-fixture.cjs')
const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const origin='http://127.0.0.1:5174'
process.env.APP_URL=origin
withApi(async({php,newPage,apiOrigin})=>{
 const out=path.resolve(__dirname,'../reports/d02-material-audit/retest')
 fs.mkdirSync(out,{recursive:true})
 const data=JSON.parse(php(fixture+String.raw`
 $password=Str::random(30).'3!';
 $admin->update(['password'=>$password]);
 $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
 $img=imagecreatetruecolor(280,180);
 for($i=0;$i<280;$i++)imageline($img,$i,0,$i,179,imagecolorallocate($img,35,80+intdiv($i,2),150));
 imagestring($img,5,80,80,'D02  CAMPUS  01',imagecolorallocate($img,255,255,255));
 ob_start();imagepng($img);$bytes=ob_get_clean();
 $materials=app(App\Modules\Task\Services\TaskMaterialBatchService::class);
 $batch=$materials->create($admin,'探访图片',[['key'=>'photo','label'=>'门店照片']],'usage_based');
 $materials->appendSets($admin,$batch,['photo'=>[Illuminate\Http\UploadedFile::fake()->createWithContent('campus.png',$bytes)]]);
 $id=$publish('review',['title'=>'校园探访图片核验','task_type'=>'one_time','material_batch'=>$materials->reference($batch->public_id)]);
 $user=App\Models\User::factory()->create(['status'=>'active','phone_verified_at'=>now()]);
 $claims=app(App\Modules\Task\Services\TaskClaimService::class);
 $claim=$claims->claim($user,App\Modules\Task\Models\Task::where('public_id',$id)->firstOrFail(),'claim-demo');
 $set=$claims->markMaterialViewed($user,$claim);
 $key='quarantine/'.Str::ulid().'.png';
 Storage::disk('local')->put($key,$bytes);
 $file=App\Modules\Upload\Models\UploadedFile::create(['owner_user_id'=>$user->id,'purpose'=>'task_submission',
 'idempotency_key_hash'=>hash('sha256',$key),'ticket_expires_at'=>now()->addHour(),'original_name'=>'campus.png',
 'extension'=>'png','declared_mime'=>'image/png','detected_mime'=>'image/png','declared_size'=>strlen($bytes),
 'actual_size'=>strlen($bytes),'status'=>'clean','disk'=>'local','quarantine_path'=>$key]);
 app(App\Modules\Task\Services\TaskSubmissionService::class)->submit($user,$claim,['fields'=>[]],[$file->public_id],'demo-submit');
 echo json_encode([$password,$set['slots'][0]['file_id'],base64_encode($bytes)]);
 `))
 const p=await newPage()
 await p.setViewportSize({width:1500,height:1040})
 await p.route('**/*',r=>{
   const u=new URL(r.request().url())
   if(u.origin!==origin)return r.abort()
   if(u.pathname==='/api/v1/media/assets/'+data[1])return r.fulfill({contentType:'image/png',body:Buffer.from(data[2],'base64')})
   if(u.pathname.startsWith('/api/'))return r.continue({url:apiOrigin+u.pathname+u.search})
   return r.continue()
 })
 p.on('pageerror',e=>console.log('page error',e.message.slice(0,100)))
 p.on('response',r=>{if(r.status()>=400||r.url().includes('start-review')) console.log(new URL(r.url()).pathname,r.status())})
 try {
  await p.goto(origin+'/#/tasks/list')
  await p.getByPlaceholder('请输入账号').fill('d02')
  await p.getByPlaceholder('请输入密码').fill(data[0])
  await p.locator('button[type=submit]').click()
  await p.waitForTimeout(1600)
  await p.goto(origin+'/#/tasks/list')
  for(const [index,label] of ['接单并审核','继续审核'].entries()){
    if(index) await p.reload()
    await p.locator('button').filter({hasText:label}).first().click()
    const modal=p.getByRole('dialog').filter({hasText:'审核任务提交'})
    await modal.waitFor()
    await modal.getByText('匹配',{exact:true}).waitFor()
    await p.waitForFunction(()=>Array.from(document.querySelectorAll('[role=dialog] img')).filter(i=>i.naturalWidth===280).length>=2)
    const images=await modal.locator('img').evaluateAll(els=>els.map(el=>el.naturalWidth))
    console.log(label,images)
    await modal.screenshot({path:path.join(out,index?'08-resume.png':'07-start.png')})
    assert.deepEqual(images,[280,280])
    assert.ok((await modal.innerText()).includes('专属素材核验'))
    assert.equal(await modal.getByText('匹配',{exact:true}).count(),1)
  }
  const dialog=p.getByRole('dialog').filter({hasText:'审核任务提交'})
  const choose=async(index,text)=>{
    await dialog.locator('.ant-select').nth(index).click()
    await p.locator('.ant-select-dropdown:visible').getByText(text,{exact:true}).click()
    await p.locator('.ant-select-dropdown:visible').waitFor({state:'hidden'})
  }
  await choose(0,'驳回并要求补交')
  await p.getByText('提交审核结论',{exact:true}).click()
  await dialog.getByText('请填写补交说明',{exact:true}).waitFor()
  await choose(1,'证明材料不清晰')
  await dialog.locator('textarea').first().fill('请补交完整清晰的门店图片')
  await dialog.locator('.ant-form-item-explain-error').first().waitFor({state:'hidden'})
  await dialog.screenshot({path:path.join(out,'09-reject.png'),animations:'disabled'})
  const rejected=p.waitForResponse(r=>r.url().endsWith('/review')&&r.request().method()==='POST')
  await p.getByText('提交审核结论',{exact:true}).click()
  assert.equal((await rejected).status(),200)
  await dialog.waitFor({state:'hidden'})
  const second=JSON.parse(php(String.raw`
    $claim=App\Modules\Task\Models\TaskClaim::firstOrFail();
    $file=App\Modules\Upload\Models\UploadedFile::where('purpose','task_submission')->firstOrFail();
    $before=$claim->status;
    $sub=app(App\Modules\Task\Services\TaskSubmissionService::class)->submit(App\Models\User::findOrFail($claim->user_id),$claim,['text'=>'已补充门店照片','fields'=>[]],[$file->public_id],'demo-resubmit');
    echo json_encode([$before,$sub->submission_no,DB::table('task_material_sets')->value('status')]);`))
  console.log('resubmission',second)
  assert.deepEqual(second,['rejected',2,'allocated'])
  await p.reload()
  await p.locator('button').filter({hasText:'接单并审核'}).first().click()
  await dialog.getByText('已补充门店照片',{exact:true}).waitFor()
  await dialog.getByText('匹配',{exact:true}).waitFor()
  await choose(0,'整单通过')
  await p.waitForFunction(()=>Array.from(document.querySelectorAll('[role=dialog] img')).filter(i=>i.naturalWidth===280).length===2)
  await dialog.screenshot({path:path.join(out,'10-approve.png'),animations:'disabled'})
  const reviewed=p.waitForResponse(r=>r.url().endsWith('/review')&&r.request().method()==='POST')
  await p.getByText('提交审核结论',{exact:true}).click()
  assert.equal((await reviewed).status(),200)
  const result=JSON.parse(php(String.raw`echo json_encode([DB::table('task_submissions')->orderByDesc('id')->value('status'),DB::table('task_material_sets')->value('status'),DB::table('task_claim_status_changes')->where('to_status','reviewing')->count()]);`))
  console.log(result)
  assert.deepEqual(result,['approved','used',2])
 }catch(e){console.log((await p.locator('body').innerText()).slice(-190));throw e}
 finally{php(String.raw`$file=App\Modules\Upload\Models\UploadedFile::where('purpose','task_submission')->firstOrFail();Storage::disk('local')->delete($file->quarantine_path);`)}
}).catch(e=>{console.error(e.message.slice(0,260));process.exitCode=1})
