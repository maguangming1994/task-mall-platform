const assert = require('node:assert/strict')
const withTestApi = require('./local-h5-test-api.cjs')
const {verifyConsent} = require('./local-h5-login.cjs')
withTestApi(async ({newPage, php}) => {
  const p = await newPage()
  p.setDefaultTimeout(9000)
  const errors = []
  php("DB::table('feature_flags')->whereIn('code',['module_talent_hub','module_store','module_store_apply','module_task_publish'])->update(['mode'=>'enabled','rollout_percentage'=>100]);")
  p.on('pageerror', e => errors.push(e.message.slice(0,100)))
  await verifyConsent(p, false, '13800000001')
  php(String.raw`
    $user=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $user->forceFill(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学'])->save();
  `)
  async function run(route, check) {
    await p.goto('about:blank')
    await p.goto('http://127.0.0.1:5173/#/'+route)
    try {
      await check()
      console.log(route,'OK')
    } catch(e) {
      console.log(route,p.url().split('?')[0],e.message.slice(0,200))
      errors.push(route+' '+e.message.slice(0,110)+' '+(await p.locator('body').innerText()).slice(0,70))
    }
  }
  await run('pages/community/index', async () => {
    const button=p.locator('.publish-fab')
    await button.waitFor()
    const bounds=await button.boundingBox()
    assert.ok(bounds.y+bounds.height<790)
    await button.click()
    await p.locator('.publish-primary').click()
    await p.waitForURL('**/pages/community-compose/index**')
    await p.locator('.title-input').first().waitFor()
  })
  await run('pages-store/stores',()=>p.locator('.shop-intro').waitFor())
  const storeStart = Date.now()
  const storeResponse = p.waitForResponse(r=>new URL(r.url()).pathname.endsWith('/me/stores'), {timeout:30000})
  await run('pages-store/index',async()=>{
    const response = await storeResponse
    console.log('GET /me/stores',response.status(),Date.now()-storeStart,'ms')
    assert.equal(response.status(),200)
    await p.locator('.create').click()
    await p.waitForURL('**/pages-store/apply')
    await p.locator('.shop-intro').last().waitFor()
  })
  await run('pages/circles/index',()=>p.locator('.lookup-lens').first().waitFor())
  await run('pages/referrals/index',async()=>{
    await p.locator('.history-button').click()
    await p.locator('.poster-button').click()
    await p.locator('.poster-mask').waitFor()
  })
  for (const route of ['hub','center','apply','progress','accounts','tasks']) {
    await run('pages-talent/'+route,async()=>{
      await p.locator('.art').first().waitFor()
      await p.waitForFunction(()=>[...document.querySelectorAll('.art')].every(el=>{
        const box=el.getBoundingClientRect(),img=el.querySelector('img')
        return box.width>1 && box.height>1 && img && img.naturalWidth>0
      }))
      if(route==='hub') {
        assert.ok(await p.locator('.entry .icon .art').count()>=8)
        await p.screenshot({path:'apps/user-app/dist/a06-tools/talent-check.png'})
      }
      console.log('loaded illustrations',await p.locator('.art').count())
    })
  }
  await run('pages/talent-publisher/index',()=>p.locator('.hero-card').waitFor())
  php(String.raw`
    $user=App\Models\User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::firstOrFail()->user_id);
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'local-publisher','display_name'=>'测试运营','password'=>Str::random(32)]);
    $permissions=app(App\Modules\Task\Services\TaskPublishingPermissionService::class);
    $permissions->update($admin,$user,true);
    $permissions->grantTalentPublishing($admin,$user);
  `)
  await run('pages/talent-publisher/index',async()=>{
    const button=p.locator('.primary-button').filter({hasText:'发布达人任务'})
    await button.waitFor()
    assert.match(await button.evaluate(el=>getComputedStyle(el).backgroundImage),/67, 138, 255/)
    await button.click()
    await p.locator('.talent-flow .publisher-banner').waitFor()
    await p.locator('.type-cell.active').filter({hasText:'达人'}).waitFor()
    const background=()=>p.locator('.publisher-banner').evaluate(el=>getComputedStyle(el).backgroundImage)
    assert.match(await background(),/205, 230, 255/)
    await p.locator('.type-cell').filter({hasText:'普通'}).first().click()
    assert.match(await background(),/7, 70, 56/)
  })
  const {pathToFileURL}=require('node:url')
  await p.route('file:///**',route=>route.continue())
  await p.goto(pathToFileURL('design/最新设计稿/门店与达人发布.html').href)
  assert.equal(await p.locator('section').count(),8)
  assert.equal(await p.locator('img').evaluateAll(imgs=>imgs.every(i=>i.naturalWidth>0)),true)
  assert.deepEqual(errors,[])
}).catch(e=>{console.error(e.message.slice(0,1500));process.exitCode=1})
