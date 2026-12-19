const assert=require('node:assert/strict')
const withTestApi=require('./local-h5-test-api.cjs')
const {verifyConsent}=require('./local-h5-login.cjs')
const seed=require('./local-task-fixture.cjs')+" echo $publish('daily');"
withTestApi(async({newPage,php})=>{
  const id=php(seed)
  if(!/^[A-Z0-9]{26}$/.test(id)) throw Error('seed '+id.slice(0,130))
  console.log('published')
  for(const phone of ['13800000001','13800000002']){
    // Wait out the local API's one-minute throttle window before the second login.
    if(phone.endsWith('2')) await new Promise(resolve=>setTimeout(resolve,61000))
    const page=await newPage()
    await verifyConsent(page,false,phone)
    php(String.raw`
      $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
      App\Models\User::whereNotNull('phone_verified_at')->update(['campus_id'=>$campus->id,'grade_year'=>2025,'major'=>'数学']);
    `)
    const errors=[]
    page.on('pageerror',e=>errors.push(e.name))

    page.on('response',r=>{if(r.status()>=400)console.log('error',r.status(),new URL(r.url()).pathname);if(r.url().includes('/api/v1/tasks/')) console.log(r.request().method(),r.status())})
    const detail=page.waitForResponse(r=>r.url().includes('/api/v1/tasks/'+id))
    await page.goto('http://127.0.0.1:5173/#/pages/task-detail/index?id='+id)
    const task=(await (await detail).json()).data
    console.log('remaining',task.remaining_reward_slots,'claimable',task.can_claim)
    console.log('absent arrays',['steps','rules','tags','rewards'].filter(k=>!Array.isArray(task[k])))
    if(phone.endsWith('1')){
      assert.equal(task.can_claim,true)
      await page.getByText('立即接单',{exact:true}).first().click()
      const claim=page.waitForResponse(r=>r.url().endsWith('/claims') && r.request().method()==='POST')
      await page.getByText('确认接单',{exact:true}).click()
      const created=await claim
      assert.equal(created.status(),201)
      const record=(await created.json()).data
      console.log('deadlines',record.completion_deadline_at,task.current_cycle.ends_at)
      assert.equal(Date.parse(record.completion_deadline_at),Date.parse(task.current_cycle.ends_at))
      await page.getByText('领取成功',{exact:true}).waitFor()
      assert.equal(php(String.raw`echo DB::table('task_claims')->count();`),'1')
    }else{
      assert.equal(task.can_claim,false)
      assert.equal(task.remaining_reward_slots,0)
      await page.getByText('名额已满',{exact:true}).first().waitFor()
    }
    assert.deepEqual(errors,[])
    await page.close()
  }
  assert.deepEqual(JSON.parse(php(String.raw`
    echo json_encode([DB::table('task_claims')->count(), DB::table('task_reward_reservations')->count(),
      DB::table('task_reward_budgets')->orderBy('reward_sequence')->pluck('reserved_amount')]);
  `)),[1,2,[10,100]])
  console.log('D02 quota and reservations OK')
}).catch(e=>{console.error(e.name,typeof e.actual==='number'?e.actual:'',typeof e.expected==='number'?e.expected:'',e.message.split('\n')[0].slice(0,140),e.stack.split('\n').find(s=>s.includes('check-d02-local.cjs:')));process.exitCode=1})
