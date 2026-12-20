const assert = require('node:assert/strict')
const path = require('node:path')
const fs = require('node:fs')
const withTestApi = require('./local-h5-test-api.cjs')
const {verifyConsent} = require('./local-h5-login.cjs')
const out = path.resolve(__dirname,'../reports/d08-life')
fs.mkdirSync(out,{recursive:true})
withTestApi(async ({php,newPage})=>{
  const page=await newPage()
  page.setDefaultTimeout(12000)
  await verifyConsent(page,false,'13800000001')
  const fixture=JSON.parse(php(String.raw`
    $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    $owner=App\Models\User::factory()->create(['campus_id'=>$campus->id,'nickname'=>'同行同学']);
    $trip=App\Modules\Carpool\Models\CarpoolTrip::create(['origin'=>'东校区南门','destination'=>'高铁站','seats_total'=>2,'seats_taken'=>1,'creator_user_id'=>$owner->id,'campus_id'=>$campus->id,'price_per_person'=>12,'depart_at'=>now()->addDay(),'status'=>'open']);
    App\Modules\Carpool\Models\CarpoolSignup::create(['trip_id'=>$trip->id,'user_id'=>$owner->id,'status'=>'joined']);
    foreach([8,45] as $minutes){
      $at=now()->addMinutes($minutes);
      $events[]=App\Modules\Calendar\Models\CampusCalendarEvent::create(['title'=>'校园讲座','type'=>'activity','start_date'=>$at->toDateString(),'start_time'=>$at->format('H:i'),'is_published'=>true])->id;
    }
    App\Modules\Rider\Models\RiderApplication::create(['user_id'=>$user->id,'campus_id'=>$campus->id,'real_name'=>'测试同学','student_no'=>'TEST01','phone'=>'13800000001','status'=>'rejected','review_note'=>'请补充学生证照片','id_card_no'=>'TEST','id_card_front_url'=>'test','id_card_back_url'=>'test','student_card_url'=>'test']);
    echo json_encode([$trip->public_id,$events]);
  `))
  const go=async route=>{await page.goto('http://127.0.0.1:5173/#/'+route);await page.reload()}
  const shot=async name=>{
    await page.waitForTimeout(350)
    await page.screenshot({path:path.join(out,name+'.png'),fullPage:true})
    console.log(name)
  }
  const text=s=>page.getByText(s,{exact:true}).first()
  try{
    await go('pages-calendar/detail?id='+fixture[1][0])
    await text('距离开始不足15分钟，无法新增提醒').waitFor()
    await shot('01-expired')
    await go('pages-calendar/detail?id='+fixture[1][1])
    await text('设置提醒').click()
    await text('已过提醒时间').waitFor()
    assert.equal(await page.locator('.opt').filter({hasText:'提前1小时'}).getAttribute('aria-disabled'),'true')
    assert.equal(await page.locator('.opt.disabled.chosen').count(),0)
    await text('提前30分钟').click()
    const saved=page.waitForResponse(r=>r.request().method()==='PUT'&&r.url().endsWith('/reminder'))
    await page.locator('.sheet .confirm').click()
    assert.equal((await saved).status(),200)
    await page.reload()
    await text('提前30分钟提醒 · 修改').waitFor()
    await shot('02-saved')
    await go('pages/rider-verification/index')
    await page.getByText(/上次审核未通过.*请补充学生证照片/).waitFor()
    await shot('03-rejected')
    php(String.raw`$a=App\Modules\Rider\Models\RiderApplication::firstOrFail();
      App\Modules\ExpressPickup\Models\ExpressPickupRunner::create(['user_id'=>$a->user_id,'campus_id'=>$a->campus_id,'status'=>'suspended','reject_reason'=>'等待校区复核','real_name'=>$a->real_name,'phone'=>$a->phone,'applied_at'=>now()]);`)
    await page.reload()
    await text('跑腿资格已暂停').waitFor()
    assert.equal(await page.locator('.form-panel').count(),0)
    await shot('04-suspended')
    await go('pages/carpool-detail/index?id='+fixture[0])
    const act=async(method,label,status)=>{
      const response=page.waitForResponse(r=>r.request().method()===method&&r.url().endsWith('/join'))
      await text(label).click()
      assert.equal((await response).status(),status)
    }
    await act('POST','立即报名',200)
    await text('已满员').waitFor()
    assert.equal(await page.locator('.members .member').count(),2)
    await shot('05-joined')
    await act('DELETE','取消报名',200)
    await text('立即报名').waitFor()
    php(String.raw`$trip=App\Modules\Carpool\Models\CarpoolTrip::firstOrFail();
      $other=App\Models\User::factory()->create(['campus_id'=>$trip->campus_id]);
      App\Modules\Carpool\Models\CarpoolSignup::create(['user_id'=>$other->id,'trip_id'=>$trip->id,'status'=>'joined']);
      $trip->update(['status'=>'full','seats_taken'=>2]);`)
    await act('POST','立即报名',422)
    await page.locator('.action.disabled').filter({hasText:'座位已满'}).waitFor()
    await shot('05-full')
    php(String.raw`App\Modules\Carpool\Models\CarpoolTrip::firstOrFail()->update(['status'=>'cancelled']);`)
    await page.reload()
    await text('行程已取消').waitFor()
    await shot('06-cancelled')
  }catch(e){console.log((await page.locator('body').innerText()).slice(0,230));throw e}
}).catch(e=>{console.error(e.message.slice(0,440));process.exitCode=1})
