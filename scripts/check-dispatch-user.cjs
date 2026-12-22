const assert=require('node:assert/strict')
const {verifyConsent}=require('./local-h5-login.cjs')
const fixture=require('./local-task-fixture.cjs')
process.env.APP_URL='http://127.0.0.1:5173'
require('./local-h5-test-api.cjs')(async({newPage,php})=>{
  const page=await newPage()
  await verifyConsent(page,false,'13800000001')
  const ids=JSON.parse(php(fixture+String.raw`
    $user=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
    $user->update(['campus_id'=>App\Modules\Campus\Models\Campus::firstOrFail()->id,'grade_year'=>2025,'major'=>'数学']);
    $options=['dispatch_mode'=>'assigned','dispatch_accept'=>'confirm','assignee_ids'=>[$user->public_id]];
    echo json_encode([$publish('decline-task',$options),$publish('accept-task',$options)]);
  `))
  const detail=async id=>{
    await page.goto(process.env.APP_URL+'/#/pages/task-detail/index?id='+id)
    await page.reload()
    await page.getByText('接受邀请并接单',{exact:true}).waitFor({timeout:12000})
  }
  await detail(ids[0])
  await page.getByText('拒绝',{exact:true}).click()
  const decline=page.waitForResponse(r=>r.url().endsWith('/decline'))
  await page.getByText('确认拒绝',{exact:true}).click()
  assert.equal((await decline).status(),200)
  await page.waitForTimeout(600)
  await detail(ids[1])
  await page.getByText('接受邀请并接单',{exact:true}).click()
  const [claim]=await Promise.all([
    page.waitForResponse(r=>r.url().endsWith('/claims')&&r.request().method()==='POST'),
    page.locator('.confirm-sheet .ok').click()
  ])
  assert.equal(claim.status(),201)
  assert.equal(php("echo DB::table('task_invitation_declines')->count().','.DB::table('task_claims')->count();"),'1,1')
  console.log('PASS user decline and accept via H5')
}).catch(e=>{console.error(e.message.slice(0,160));process.exitCode=1})
