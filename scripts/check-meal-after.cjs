const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const {verifyConsent}=require('./local-h5-login.cjs')
const root=path.resolve(__dirname,'../apps/admin-next/dist')
Object.assign(process.env,{APP_URL:'http://127.0.0.1:5173',UPLOAD_DISK:'local',UPLOAD_MODE:'local_proxy',UPLOAD_SCANNER:'local_safe'})
require('./local-h5-test-api.cjs')(async({newPage,php,apiOrigin})=>{
  const staff=await newPage()
  await verifyConsent(staff,false,'13800000002')
  const shop=JSON.parse(require('node:child_process').execFileSync('php',[path.join(__dirname,'meal-local-store.php')],{encoding:'utf8'}))
  assert.ok(shop?.name)
  const fixture=Buffer.from(JSON.stringify(shop)).toString('base64')
  const user=await newPage()
  await verifyConsent(user,false,'13800000001')
  const password=php(String.raw`
    $u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $campus=App\Modules\Campus\Models\Campus::firstOrFail();
    $u->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    $owner=App\Models\User::whereNotNull('phone_verified_at')->where('id','!=',$u->id)->latest('id')->firstOrFail();
    $owner->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    $shop=json_decode(base64_decode('${fixture}'),true);
    $store=App\Modules\Store\Models\Store::create($shop+['owner_user_id'=>$owner->id,'address'=>'东区食堂二楼 08 号','campus_id'=>$campus->id,'contact_phone'=>'13800138201','status'=>'active']);
    App\Modules\Store\Models\StoreMember::create(['store_id'=>$store->id,'user_id'=>$owner->id,'role'=>'staff']);
    $p=bin2hex(random_bytes(18));
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'meal-review','display_name'=>'试点','password'=>$p,'status'=>'active','requires_mfa'=>false,'must_change_password'=>false]);
    $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
    $id=DB::table('meal_draws')->insertGetId(['title'=>'餐后凭证联调','requirements'=>'提交用餐图片','store_id'=>$store->id,'creator'=>$admin->id,'mode'=>'instant','chance'=>100,'hours'=>1,'quota'=>1,'draw_at'=>now()->addMinute(),'expires_at'=>now()->addHour()]);
    echo $p;
  `)
  const admin=await newPage()
  await admin.setViewportSize({width:1360,height:880})
  for(const page of [staff,user,admin]){
    page.on('response',r=>{if(r.status()>=400)console.log(r.status(),new URL(r.url()).pathname.slice(0,30))})
    await page.route('**/*',async route=>{
      const url=new URL(route.request().url())
      if(url.href==='https://fixture.invalid/meal.jpg')return route.fulfill({path:path.resolve(__dirname,'../apps/user-app/src/static/mall-v2/meal.jpg')})
      if(!['localhost','127.0.0.1'].includes(url.hostname))return route.abort()
      if(url.pathname.startsWith('/api/')){
        url.port=new URL(apiOrigin).port
        const cors={'access-control-allow-origin':'http://127.0.0.1:5173','access-control-allow-methods':'GET,POST,PUT,OPTIONS','access-control-allow-headers':'*'}
        if(route.request().method()==='OPTIONS')return route.fulfill({status:204,headers:cors})
        const response=await route.fetch({url:url.href,maxRedirects:0})
        return route.fulfill({response,headers:{...response.headers(),...cors}})
      }
      if(page!==admin)return route.fallback()
      const file=path.join(root,url.pathname.replace(/^\/admin-next\//,'/')+(url.pathname.endsWith('/')?'index.html':''))
      if(file.startsWith(root+path.sep)&&fs.existsSync(file))return route.fulfill({path:file})
      return route.fulfill({status:404})
    })
  }
  try{
    await admin.goto(apiOrigin+'/admin-next/#/operations/lottery')
    await admin.locator('[name=account]').fill('meal-review')
    await admin.locator('[name=password]').fill(password)
    admin.on('requestfailed',r=>console.log('request error',new URL(r.url()).pathname.slice(0,40),r.failure().errorText))
    const login=admin.waitForResponse(r=>r.url().endsWith('/auth/login'))
    await admin.locator('[type=submit]').click()
    console.log('login',(await login).status())
    user.on('requestfailed',r=>console.log('failed',r.method(),new URL(r.url()).pathname.slice(0,24),r.failure().errorText))
    user.on('response',r=>{if(r.url().includes('/files/'))console.log('upload',r.status(),r.request().method())})
    await admin.getByText('霸王餐抽奖任务',{exact:true}).click()
    await user.goto('http://127.0.0.1:5173/#/pages/lottery/meal')
    await user.getByText('免费报名并抽奖').click()
    await user.getByText('同意报名').click()
    const code=await user.locator('.ticket .code').innerText()
    assert.ok(/^[A-F0-9]{16}$/.test(code))
    php(String.raw`app(App\Modules\Growth\Services\MealDrawService::class)->drawDue();`)
    await staff.goto('http://127.0.0.1:5173/#/pages/lottery/meal')
    await staff.getByText('店员核销',{exact:true}).click()
    await staff.locator('input').first().fill(code)
    const redeemed=staff.waitForResponse(r=>r.url().endsWith('/meal-draws/redeem'))
    await staff.getByText('确认已用餐并核销').click()
    await staff.locator('.uni-modal__btn_primary').click()
    assert.equal((await redeemed).status(),200)
    await staff.getByText(/核销 1/).first().waitFor()
    await user.getByText('刷新',{exact:true}).click()
    await user.getByText('待交任务',{exact:true}).waitFor()
    console.log('PASS real HTTP join, instant award and staff redemption')
    const schedule=String.raw`
      $service=app(App\Modules\Growth\Services\MealDrawService::class);
      $service->drawDue();
      $service->drawDue();
    `
    php(schedule)
    php("DB::table('meal_entries')->update(['due_at'=>now()->subMinute()]);"+schedule)
    for(const round of [1,2]){
      if(round===2)php(schedule)
      if(round===2)await user.getByText(/请补交 · 需补充图片/).waitFor()
      await user.locator('textarea').first().fill('餐后凭证第'+round+'轮')
      const choice=user.waitForEvent('filechooser')
      await user.getByText('＋ 上传凭证图片').click()
      const Jimp=require('../apps/user-app/node_modules/jimp')
      const bytes=await new Jimp(96,64,round===1?0x2266ccff:0xff9900ff).getBufferAsync(Jimp.MIME_PNG)
      await (await choice).setFiles({name:'proof.png',mimeType:'image/png',buffer:bytes})
      await user.getByText('更换图片').waitFor({timeout:6000}).catch(async e=>{console.log((await user.locator('body').innerText()).slice(-150));throw e})
      await user.getByText('提交平台审核').click()
      await user.getByText('审核中',{exact:true}).waitFor()
      await admin.getByRole('button',{name:/刷\s*新/}).last().click()
      await admin.getByText('查看图文',{exact:true}).click()
      const img=admin.locator('img[alt="任务凭证"]')
      await img.waitFor()
      assert.equal(await img.evaluate(async el=>{await el.decode();return el.naturalWidth}),96)
      if(round===1)await admin.getByPlaceholder('退回时必须填写补交原因').fill('需补充图片')
      const review=admin.waitForResponse(r=>new URL(r.url()).pathname.endsWith('/review'))
      await admin.getByText(round===1?'退回补交':'审核通过',{exact:true}).last().click()
      assert.equal((await review).status(),200)
      await user.getByText('刷新',{exact:true}).click()
      console.log('PASS upload, preview, review',round)
    }
    await user.getByText('任务已完成',{exact:true}).waitFor()
    assert.equal(php("echo DB::table('meal_entries')->where('state','approved')->where('round',2)->count();"),'1')
    await staff.getByText('刷新',{exact:true}).click()
    await staff.getByText(/完成率 100%/).waitFor()
    console.log('PASS completed, store completion rate 100%')
    const counts=php(String.raw`
      $service=app(App\Modules\Growth\Services\MealDrawService::class);
      $service->drawDue();
      $service->drawDue();
      echo json_encode(DB::table('notifications')->where('scene_code','like','meal_%')
        ->where('user_id',DB::table('meal_entries')->value('user_id'))
        ->groupBy('scene_code')->selectRaw('scene_code,count(*) as n')->pluck('n','scene_code'));
    `)
    assert.deepEqual(JSON.parse(counts),{meal_won:1,meal_expiry:1,meal_due:2,meal_overdue:1,meal_returned:1,meal_approved:1})
    await user.goto('http://127.0.0.1:5173/#/pages/notifications/index')
    for(const text of ['你已中奖','餐券即将过期','餐后任务已逾期','请补交：需补充图片','任务审核通过。','任务即将到期']){
      const notice=user.locator('.msg-row').filter({hasText:text})
      await notice.first().waitFor()
      assert.equal(await notice.count(),text==='任务即将到期'?2:1)
    }
    await user.locator('.msg-row').filter({hasText:'任务审核通过。'}).click()
    await user.getByText('任务已完成',{exact:true}).waitFor()
    console.log('PASS inbox, click-through, no further reminders')
    const dir=path.resolve(__dirname,'../reports/meal-local')
    fs.mkdirSync(dir,{recursive:true})
    const shot=(page,file)=>page.screenshot({path:path.join(dir,file+'.png'),animations:'disabled'})
    await admin.getByText('名单与履约').first().click()
    const drawer=admin.locator('.ant-drawer-content-wrapper')
    await drawer.getByText('已核销 1 · 已完成 1').waitFor()
    await drawer.locator('.ant-table-row-expand-icon').first().click()
    for(const text of ['餐后凭证第1轮','餐后凭证第2轮','需补充图片','核销人员','已完成']){
      assert.ok((await drawer.innerText()).includes(text),text)
    }
    for(const label of ['中奖名单','核销记录','逾期记录']){
      await drawer.locator('.ant-select').first().click()
      await admin.locator('.ant-select-item-option-content').getByText(label,{exact:true}).click()
      await drawer.locator('tbody').getByText('已完成',{exact:true}).waitFor()
    }
    await admin.locator('.ant-select-dropdown:visible').waitFor({state:'hidden'})
    await shot(admin,'records')
    console.log('PASS records, history and filters')
    await admin.keyboard.press('Escape')
    await admin.getByRole('button',{name:/复\s*制/}).first().click()
    const modal=admin.locator('.ant-modal:visible')
    await modal.locator('#title').waitFor()
    await admin.waitForFunction(()=>document.querySelector('#title')?.value==='餐后凭证联调')
    for(const id of ['draw_at','expires_at'])assert.equal(await modal.locator('#'+id).inputValue(),'')
    await modal.locator('#title').fill('青禾双人午餐')
    await modal.locator('#price').fill('49.9')
    await modal.locator('#cover').fill('https://fixture.invalid/meal.jpg')
    await modal.locator('#rules').fill('工作日午市，需提前预约')
    for(const [id,date] of [['draw_at','2030-01-05 12:00:00'],['expires_at','2030-01-08 18:00:00']]){
      await modal.locator('#'+id).fill(date)
      await admin.keyboard.press('Enter')
      await admin.keyboard.press('Escape')
    }
    await shot(admin,'copy')
    const saved=admin.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/meal-draws'))
    await modal.getByText('确认发布',{exact:true}).click()
    assert.equal((await saved).status(),200)
    const row=admin.locator('tr').filter({hasText:'青禾双人午餐'}).first()
    await row.getByRole('button',{name:/编\s*辑/}).click()
    await modal.locator('#title').fill('青禾双人午餐套餐')
    await modal.getByText('保存修改').click()
    await admin.getByText('青禾双人午餐套餐',{exact:true}).first().waitFor()
    console.log('PASS copy, publish and edit')
    await user.goto('about:blank')
    await user.goto('http://127.0.0.1:5173/#/pages/lottery/meal')
    const current=user.locator('.card:visible').filter({hasText:'青禾双人午餐套餐'})
    await current.getByText('活动详情 ›').click()
    await user.getByText('如何参加',{exact:true}).last().waitFor()
    console.log('detail',new URL(user.url()).hash,(await user.locator('body').innerText()).slice(0,130))
    for(const label of ['青禾双人午餐套餐','工作日午市，需提前预约','原价 ¥49.90','如何参加','东区食堂二楼 08 号','复制地址']){
      await user.getByText(label).last().waitFor()
    }
    await user.locator('.cover img').last().evaluate(img=>img.decode())
    await user.context().grantPermissions(['clipboard-read','clipboard-write'],{origin:'http://127.0.0.1:5173'})
    await user.getByText('复制地址 ›').last().click()
    assert.equal(await user.evaluate(()=>navigator.clipboard.readText()),'东区食堂二楼 08 号')
    await user.waitForTimeout(1800)
    for(const width of [320,390,430]){
      await user.setViewportSize({width,height:844})
      await user.waitForTimeout(250)
      assert.ok(await user.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      await shot(user,'detail-'+width)
    }
    console.log('PASS detail and three viewport widths')
  }finally{
    php(String.raw`
      foreach(App\Modules\Upload\Models\UploadedFile::where('purpose','task_submission')->where('disk','local')->get() as $file){
        if($file->quarantine_path)Storage::disk('local')->delete($file->quarantine_path);
      }
    `)
  }
}).catch(e=>{console.error(e.status?'fixture error '+e.status:e.message.slice(0,300));process.exitCode=1})
