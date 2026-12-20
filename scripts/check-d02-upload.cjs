const withApi=require('./local-h5-test-api.cjs')
const fixture=require('./local-task-fixture.cjs')
const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const origin='http://127.0.0.1:5174'
Object.assign(process.env,{APP_URL:'http://127.0.0.1:5173',UPLOAD_DISK:'local',UPLOAD_MODE:'local_proxy',UPLOAD_SCANNER:'local_safe'})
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

 $id=$publish('proof',['title'=>'门店照片上传核验','task_type'=>'one_time','material_batch'=>$materials->reference($batch->public_id),
  'steps'=>[['id'=>'proof','kind'=>'verification_image','title'=>'门店照片','description'=>'上传门店图片','input_type'=>'image','required'=>true,'min_files'=>3,'max_files'=>3]]]);
 ob_start();imagejpeg($img,null,95);$jpg=ob_get_clean();
 ob_start();imagewebp($img,null,95);$webp=ob_get_clean();
 echo json_encode([$password,App\Modules\Task\Models\TaskMaterialAsset::firstOrFail()->media->public_id,base64_encode($bytes),$id,base64_encode($jpg),base64_encode($webp)]);
 `))
 const {verifyConsent}=require('./local-h5-login.cjs')
 const page=await newPage()
 page.setDefaultTimeout(20000)
 const media=r=>r.fulfill({contentType:'image/png',body:Buffer.from(data[2],'base64')})
 await page.route('**/media/assets/'+data[1],media)
 page.on('response',r=>{if(r.url().includes('/files/'))console.log('upload',r.request().method(),r.status(),r.url().endsWith('upload-tickets')?r.request().postDataJSON().content_type:'')})
 try{
 const id=data[3]
 await verifyConsent(page,false,'13800000001')
 php(String.raw`$campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
 App\Models\User::whereNotNull('phone_verified_at')->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);`)
 const go=async route=>{await page.goto('http://127.0.0.1:5173/#/pages/'+route);await page.reload()}
   await go('task-detail/index?id='+id)
   await page.getByText('立即接单',{exact:true}).first().waitFor()

   await page.getByText('立即接单',{exact:true}).first().click()
   const wait=page.waitForResponse(r=>r.url().endsWith('/claims')&&r.request().method()==='POST')
   await page.getByText('确认接单',{exact:true}).click()
   const res=await wait
   assert.equal(res.status(),201)
   const claim=(await res.json()).data

   await page.getByText('领取成功',{exact:true}).waitFor()
   await go('task-claim/index?id='+claim.id)
   await page.locator('.material-reveal').click()
   await page.locator('.material-set-item').waitFor()
   await page.locator('.action-bar .ab-main').click()
   for(const [index,ext,mime,count] of [[2,'png','image/png',1],[4,'jpg','image/jpeg',2],[5,'webp','image/webp',3]]){
   const picker=page.waitForEvent('filechooser')
   await page.locator('.preview-grid .upload-box').click()
   const complete=page.waitForResponse(r=>r.url().endsWith('/complete'))
   await (await picker).setFiles({name:'store.'+ext,mimeType:mime,buffer:Buffer.from(data[index],'base64')})
   console.log('complete',(await complete).status())
   const status=php(String.raw`echo json_encode(DB::table('uploaded_files')->where('purpose','task_submission')->latest('id')->first(['declared_mime','detected_mime','status','rejection_code']));`)
   console.log(status)
   assert.deepEqual(JSON.parse(status),{declared_mime:mime,detected_mime:mime,status:'clean',rejection_code:null})
   await page.locator('.preview-grid .preview-item').nth(count-1).waitFor()
   }
   await page.waitForTimeout(1800)
   for(const width of [320,430,390]){
     await page.setViewportSize({width,height:844})
     await page.waitForTimeout(300)
     const metrics=await page.locator('.task-sum').evaluate(el=>[document.documentElement.scrollWidth,el.scrollWidth,el.clientWidth])
     console.log('viewport, document, summary content, summary width',width,metrics)
     assert.ok(metrics[0]<=width && metrics[1]<=metrics[2]+1)
   }
   const reward=page.locator('.reward-overall-status')
   assert.equal(await reward.innerText(),'待完成')
   await page.screenshot({path:path.join(out,'11-upload.png'),fullPage:true})
     await page.locator('.action-bar .ab-main').click()
     const sub=page.waitForResponse(r=>r.url().includes('/submissions')&&r.request().method()==='POST')
     await page.locator('.uni-modal__btn_primary').last().click()
     const submitted=await sub
     console.log('submit',submitted.status())
     assert.equal(submitted.status(),201)
 await page.locator('.reward-overall-status').filter({hasText:'待审核'}).waitFor()
 console.log('reward before approval: 待完成 -> 待审核')
 const p=await newPage()
 const downloads=[]
 let failOnce=false
 p.on('request',r=>{if(r.url().includes('/task-submissions/')&&r.url().includes('/files/'))downloads.push(r.url())})
 await p.setViewportSize({width:1500,height:1040})
 await p.route('**/*',r=>{
   const u=new URL(r.request().url())
   if(u.origin!==origin)return r.abort()
   if(failOnce && u.pathname.includes('/task-submissions/') && u.pathname.includes('/files/')){
     failOnce=false
     return r.fulfill({status:409,json:{message:'暂不可用'}})
   }
   if(u.pathname==='/api/v1/media/assets/'+data[1])return r.fulfill({contentType:'image/png',body:Buffer.from(data[2],'base64')})
   if(u.pathname.startsWith('/api/'))return r.continue({url:apiOrigin+u.pathname+u.search})
   return r.continue()
 })
 await p.route('**/media/assets/'+data[1],media)
 p.on('pageerror',e=>console.log('page error',e.message.slice(0,100)))
 p.on('response',r=>{if(r.status()>=400||r.url().includes('start-review')) console.log(new URL(r.url()).pathname,r.status())})

  await p.goto(origin+'/#/tasks/list')
  await p.getByPlaceholder('请输入账号').fill('d02')
  await p.getByPlaceholder('请输入密码').fill(data[0])
  await p.locator('button[type=submit]').click()
  await p.waitForTimeout(1600)
 // The upload above uses a standard task. Exercise the talent filter against the same isolated claim.
 const setTalent=enabled=>php(String.raw`$claim=App\Modules\Task\Models\TaskSubmission::latest('id')->firstOrFail()->claim;
 $claim->forceFill(['task_snapshot'=>array_replace($claim->task_snapshot,['talent_only'=>${enabled}])])->save();`)
 setTalent(true)
 await p.goto(origin+'/#/talent/task-audit')
 await p.getByText('查看 3 个',{exact:true}).first().click()
 const detail=p.getByRole('dialog').filter({hasText:'任务提交详情'})
 await p.waitForFunction(()=>Array.from(document.querySelectorAll('[role=dialog] img')).filter(i=>i.src.startsWith('blob:')&&i.naturalWidth===280).length===3)
 assert.equal(downloads.length,3)
 assert.equal(new Set(downloads).size,3)
 assert.equal(await detail.getByText('下载原件',{exact:true}).count(),3)
 await detail.screenshot({path:path.join(out,'talent-attachments.png'),animations:'disabled'})
 const [original]=await Promise.all([p.waitForEvent('download'),detail.getByText('下载原件',{exact:true}).first().click()])
 assert.match(original.suggestedFilename(),/\.(png|jpg|webp)$/)
 assert.equal(await original.failure(),null)
 await detail.locator('.ant-image').first().click()
 await p.locator('.ant-image-preview-img').first().waitFor()
 await p.keyboard.press('Escape')
 await detail.locator('.ant-modal-close').click()
 await p.locator('.ant-modal-body img[src^="blob:"]').first().waitFor({state:'detached'})
 failOnce=true
 await p.getByText('查看 3 个',{exact:true}).first().click()
 await detail.getByText('重新加载').click({timeout:5000}).catch(async e=>{
   console.log('retry diagnostic',failOnce,downloads.length,(await detail.innerText()).slice(-140))
   throw e
 })
 await p.waitForFunction(()=>Array.from(document.querySelectorAll('[role=dialog] img')).filter(i=>i.src.startsWith('blob:')&&i.naturalWidth===280).length===3)
 assert.equal(downloads.length,7)
 await detail.locator('.ant-modal-close').click()
 console.log('original download and individual retry OK')
 assert.equal(php(String.raw`echo App\Modules\Task\Models\TaskSubmission::latest('id')->firstOrFail()->status;`),'submitted')
 console.log('talent attachment previews OK, review state unchanged')
 setTalent(false)
 downloads.length=0
  await p.goto(origin+'/#/tasks/list')

 await p.locator('button').filter({hasText:'接单并审核'}).first().click()
 const modal=p.getByRole('dialog').filter({hasText:'审核任务提交'})
 await modal.getByText('匹配',{exact:true}).waitFor()
 await p.waitForFunction(()=>Array.from(document.querySelectorAll('[role=dialog] img')).filter(i=>i.src.startsWith('blob:')&&i.naturalWidth===280).length>=3)
 await modal.getByText('见上方用户凭证 1、2、3',{exact:true}).waitFor()
 assert.equal(downloads.length,3)
 assert.equal(new Set(downloads).size,3)
 console.log('three distinct previews, one request each')
 await modal.screenshot({path:path.join(out,'12-upload-review.png'),animations:'disabled'})
 console.log('admin preview matched')
 const decision=p.waitForResponse(r=>r.url().endsWith('/review')&&r.request().method()==='POST')
 await p.getByText('提交审核结论',{exact:true}).click()
 assert.equal((await decision).status(),200)
 await page.reload()
 await reward.waitFor()
 const approved=await reward.innerText()
 console.log('reward after approval',approved)
 assert.ok(['发放中','部分到账','全部到账','待重试'].includes(approved))
 await page.locator('.reward-delivery-card').screenshot({path:path.join(out,'13-approved-reward.png')})
 }finally{php(String.raw`$file=App\Modules\Upload\Models\UploadedFile::where('purpose','task_submission')->get();foreach($file as $item)if($item->quarantine_path)Storage::disk('local')->delete($item->quarantine_path);`)}
}).catch(e=>{console.error(e.message.slice(0,260));process.exitCode=1})
