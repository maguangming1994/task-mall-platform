const assert = require('node:assert/strict')
const fs = require('node:fs')
const fixture = require('./local-task-fixture.cjs')
const origin = 'http://127.0.0.1:5174'
const dir = 'reports/e-review'
fs.mkdirSync(dir, {recursive:true})
require('./local-h5-test-api.cjs')(async ({php, newPage, apiOrigin}) => {
  const password = php(fixture+String.raw`
    $password=Str::random(30).'3!';
    $admin->update(['password'=>$password]);
    $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
    $id=$publish('e05',['title'=>'分步补交测试','task_type'=>'one_time','steps'=>[
      ['id'=>'answer','title'=>'填写订单号','kind'=>'form_input','input_type'=>'text','description'=>'填写订单号','required'=>true],
      ['id'=>'proof','title'=>'填写作品地址','kind'=>'form_input','input_type'=>'text','description'=>'填写作品地址','required'=>true],
    ]]);
    $user=App\Models\User::factory()->create(['status'=>'active','phone_verified_at'=>now()]);
    $claim=app(App\Modules\Task\Services\TaskClaimService::class)->claim($user,App\Modules\Task\Models\Task::where('public_id',$id)->firstOrFail(),'e05-claim');
    app(App\Modules\Task\Services\TaskSubmissionService::class)->submit($user,$claim,['fields'=>['steps'=>['answer'=>'ORDER-01','proof'=>'地址待补充']]],[],'e05-first-submit');
    echo $password;`)
  const p=await newPage()
  await p.setViewportSize({width:1440,height:960})
  await p.route('**/*',r=>{
    const u=new URL(r.request().url())
    if(u.origin!==origin)return r.abort()
    return u.pathname.startsWith('/api/')?r.continue({url:apiOrigin+u.pathname+u.search}):r.continue()
  })
  const errors=[]
  p.on('pageerror',e=>errors.push(e.message.slice(0,100)))
  const text=(root,name)=>root.getByText(name,{exact:true})
  const dialog=p.getByRole('dialog')
  const reviewed=()=>p.waitForResponse(r=>r.url().endsWith('/review')&&r.request().method()==='POST')
  await p.goto(origin+'/#/tasks/audit')
  await p.getByPlaceholder('请输入账号').fill('d02')
  await p.getByPlaceholder('请输入密码').fill(password)
  await p.locator('button[type=submit]').click()
  await p.getByPlaceholder('请输入账号').waitFor({state:'hidden'})
  await p.goto(origin+'/#/tasks/audit')
  if (process.env.E01_ONLY) {
    const list = '**/admin/task-submissions?*'
    await p.route(list, async route => {
      const response = await route.fetch({url:apiOrigin+new URL(route.request().url()).pathname+'?talent_only=0'})
      const json = await response.json()
      const real = json.data.items[0]
      assert.equal(real.task_type,'one_time')
      json.data.items = Array.from({length:12},(_,i)=>({...real,id:'sample-'+i,task_title:'样本-'+i,
        task_type:i===11?'daily':'one_time',blocking_case:i===1?'case-1':null}))
      await route.fulfill({response,json})
    })
    const posted=[]
    await p.route('**/task-submissions/*/review', route=>{
      posted.push(route.request().url().split('/').at(-2))
      return route.fulfill({json:{data:{status:'approved'}}})
    })
    await p.reload()
    const box=i=>p.locator('tbody tr').filter({has:text(p,'样本-'+i)}).getByRole('checkbox')
    await box(0).check()
    assert.ok(await box(1).isDisabled())
    await text(p,'批量通过（1）').waitFor()
    await p.locator('.ant-pagination-item-2').click()
    await text(p,'批量通过（0）').waitFor()
    await box(10).check()
    await text(p,'全部参与频率').click()
    await p.locator('.ant-select-item-option').filter({hasText:'每日成长'}).click()
    await text(p,'共 1 条').waitFor()
    await text(p,'批量通过（0）').waitFor()
    await text(p,'样本-11').waitFor()
    await p.getByRole('button',{name:/重 *置/}).click()
    await text(p,'共 12 条').waitFor()
    await box(0).check()
    await text(p,'批量通过（1）').click()
    await p.screenshot({path:dir+'/E01-selection.png'})
    await text(dialog,'确认批量通过').click()
    await dialog.waitFor({state:'hidden'})
    assert.deepEqual(posted,['sample-0'])
    console.log('E01 simulated 12 rows, frozen, page reset, filter, single selection OK')
    return
  }
  if (!process.env.E07_ONLY) {
  const row=p.locator('tbody tr').filter({hasText:'分步补交测试'})
  await text(row,'驳回').click()
  await text(dialog,'填写作品地址').click()
  await dialog.locator('.ant-select').click()
  await text(p,'证明材料不清晰').first().click()
  await dialog.locator('textarea').fill('请补交公开作品链接')
  await dialog.screenshot({path:dir+'/E05-reject.png'})
  const [reject]=await Promise.all([reviewed(),text(dialog,'确认驳回').click()])
  assert.equal(reject.status(),200)
  assert.deepEqual((await reject.json()).data.revision_step_ids,['proof'])
  await dialog.waitFor({state:'hidden'})
  await text(row,'已驳回').waitFor()
  await text(row,'查看').click()
  await text(dialog,'ORDER-01').waitFor()
  assert.match(await dialog.innerText(),/请补交公开作品链接/)
  await dialog.screenshot({path:dir+'/E05-result.png'})
  await dialog.locator('.ant-modal-close').click()
  php(String.raw`$claim=App\Modules\Task\Models\TaskClaim::where('status','rejected')->firstOrFail();
    app(App\Modules\Task\Services\TaskSubmissionService::class)->submit($claim->user,$claim,['fields'=>['steps'=>['proof'=>'https://example.test/work']]],[],'e05-second-submit');`)
  await p.reload()
  const pending=row.filter({hasText:'待审核'})
  await text(pending,'查看').click()
  await dialog.getByText('沿用已通过材料').waitFor()
  await dialog.screenshot({path:dir+'/E05-resubmit.png'})
  await dialog.locator('.ant-modal-close').click()
  const [approve]=await Promise.all([reviewed(),text(pending,'通过').click()])
  assert.equal(approve.status(),200)
  assert.deepEqual((await approve.json()).data.latest_review.step_results.map(r=>r.step_id),['proof'])
  assert.deepEqual(errors,[])
  console.log('E05 partial rejection, resubmission, scoped approval OK')
  }
  const video=require('node:child_process').execFileSync('ffmpeg',['-loglevel','error','-f','lavfi','-i','color=c=teal:s=160x90:d=1','-c:v','libvpx','-f','webm','pipe:1'],{windowsHide:true}).toString('base64')
  try {
    php(fixture.replace("['account'=>'d02'", "['account'=>'e07'").replace('test-pool-', 'e07-pool-')+String.raw`
      $user=App\Models\User::factory()->create(['status'=>'active','phone_verified_at'=>now()]);
      $id=$publish('e07',['title'=>'达人作品核验','task_type'=>'one_time']);
      $claim=app(App\Modules\Task\Services\TaskClaimService::class)->claim($user,App\Modules\Task\Models\Task::where('public_id',$id)->firstOrFail(),'e07-claim');
      $claim->forceFill(['task_snapshot'=>array_replace($claim->task_snapshot,['talent_only'=>true])])->save();
      $files=[];
      foreach([['webm','video/webm',base64_decode('${video}')],['txt','text/plain','E07 document']] as [$ext,$mime,$bytes]){
        $key='quarantine/e07-'.Str::ulid().'.'.$ext;
        Storage::disk('local')->put($key,$bytes);
        $files[]=App\Modules\Upload\Models\UploadedFile::create(['owner_user_id'=>$user->id,'purpose'=>'task_submission',
          'idempotency_key_hash'=>hash('sha256',$key),'ticket_expires_at'=>now()->addHour(),'original_name'=>'sample.'.$ext,
          'extension'=>$ext,'declared_mime'=>$mime,'detected_mime'=>$mime,'declared_size'=>strlen($bytes),
          'actual_size'=>strlen($bytes),'status'=>'clean','disk'=>'local','quarantine_path'=>$key])->public_id;
      }
      app(App\Modules\Task\Services\TaskSubmissionService::class)->submit($user,$claim,['text'=>'https://example.test/e07','play_count'=>12,'view_count'=>34,'fields'=>[]],$files,'e07-submit');`)
    await p.reload()
    await text(p,'分步补交测试').first().waitFor()
    assert.equal(await text(p,'达人作品核验').count(),0)
    await p.goto(origin+'/#/talent/task-audit')
    await text(p,'查看 2 个').click()
    assert.equal(await text(p.locator('.xq-page-pane:visible'),'分步补交测试').count(),0)
    await dialog.locator('a[href="https://example.test/e07"]').waitFor()
    await p.waitForFunction(()=>document.querySelector('[role=dialog] video')?.videoWidth===160)
    assert.equal(await dialog.getByText('查看文本').evaluate(async a=>(await fetch(a.href)).text()),'E07 document')
    assert.equal(php(String.raw`echo App\Modules\Task\Models\TaskSubmission::latest('id')->first()->status;`),'submitted')
    await dialog.getByText('风险案件已冻结奖励',{exact:false}).waitFor()
    assert.equal(await text(dialog,'确认数据并通过').count(),0)
    await dialog.screenshot({path:dir+'/E07-risk.png'})
    await dialog.locator('.ant-modal-close').click()
    php(String.raw`$case=App\Modules\Task\Models\TaskRiskCase::where('status','open')->firstOrFail();
      $admin=App\Modules\Admin\Models\AdminUser::where('account','d02')->firstOrFail();
      app(App\Modules\Task\Services\TaskRiskService::class)->review($admin,$case,'clear',['restore'],'临时库核对样例作品地址','e07-clear-risk');`)
    await p.reload()
    await text(p,'核对并通过').click()
    await dialog.locator('input').first().fill('99')
    await dialog.screenshot({path:dir+'/E07-verify.png'})
    const [ok]=await Promise.all([reviewed(),text(dialog,'确认数据并通过').click()])
    assert.equal(ok.status(),200,ok.ok() ? '' : (await ok.text()).slice(0,280))
    const result=(await ok.json()).data
    assert.equal(result.play_count,99)
    assert.equal(result.view_count,34)
    assert.deepEqual(errors,[])
    console.log('E07 queue separation, video, document, measurement OK')
  } finally {
    php(String.raw`foreach(App\Modules\Upload\Models\UploadedFile::where('quarantine_path','like','quarantine/e07-%')->get() as $file)Storage::disk('local')->delete($file->quarantine_path);`)
  }
}).catch(e=>{console.error(e.message.slice(0,400));process.exitCode=1})
