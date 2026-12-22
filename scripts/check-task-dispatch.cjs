// Build apps/admin-next with --outDir ../../build/t02-next before running.
const path=require('node:path')
const fs=require('node:fs')
const assert=require('node:assert/strict')
const root=path.resolve(__dirname,'../build/t02-next')
require('./local-h5-test-api.cjs')(async({newPage,php,apiOrigin})=>{
  const password=php(String.raw`
    $p=bin2hex(random_bytes(18));
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'test-dispatch','display_name'=>'测试','password'=>$p,'status'=>'active','requires_mfa'=>false,'must_change_password'=>false]);
    $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
    echo $p;
  `)
  const page=await newPage()
  await page.setViewportSize({width:1360,height:880})
  page.on('response',r=>{if(r.status()>=400)console.log(r.status(),new URL(r.url()).pathname.slice(0,70))})
  page.on('pageerror',e=>console.log(e.message.slice(0,80)))
  await page.route('**/*',async route=>{
    const url=new URL(route.request().url())
    if(url.pathname.startsWith('/api/')){
      const headers={'access-control-allow-origin':apiOrigin,'access-control-allow-methods':'GET,POST,PUT,OPTIONS','access-control-allow-headers':'*'}
      if(route.request().method()==='OPTIONS')return route.fulfill({status:204,headers})
      const response=await route.fetch({url:apiOrigin+url.pathname+url.search,maxRedirects:0}).catch(()=>null)
      if(!response)return route.abort()
      return route.fulfill({response,headers:{...response.headers(),...headers}})
    }
    if(url.origin!==new URL(apiOrigin).origin)return route.abort()
    if(!url.pathname.startsWith('/admin-next/'))return route.fallback()
    const file=path.resolve(root,url.pathname.slice(12)||'index.html')
    return file.startsWith(root+path.sep)&&fs.existsSync(file)?route.fulfill({path:file}):route.fulfill({status:404})
  })
  await page.goto(apiOrigin+'/admin-next/#/tasks/list')
  await page.locator('[name=account]').fill('test-dispatch')
  await page.locator('[name=password]').fill(password)
  const login=page.waitForResponse(r=>r.url().endsWith('/auth/login'))
  await page.locator('[type=submit]').click()
  assert.equal((await login).status(),200)
  await page.locator('.nx-access').waitFor({state:'hidden',timeout:8000})
  await page.goto(apiOrigin+'/admin-next/#/tasks/list')
  const click=text=>page.getByText(text,{exact:true}).last().click({timeout:10000}).catch(async e=>{console.log((await page.locator('body').innerText()).slice(-200));throw e})
  await click('新建任务')
  await click('派发任务')
  for(const method of ['指定达人','条件筛选','分组派发','随机派发','智能派发','指定用户']){
    await click(method)
    if(['条件筛选','随机派发','智能派发'].includes(method)){
      await page.getByText('生成名单',{exact:true}).waitFor()
    }
  }
  for(const acceptance of ['直接指派','邀请确认','邀请抢单'])await click(acceptance)
  const input=page.locator('#assignee_ids')
  const ids=['01ARZ3NDEKTSV4RRFFQ69G5FAV','01ARZ3NDEKTSV4RRFFQ69G5FAW']
  await input.fill(ids.join('，')+','+ids[0].toLowerCase()+',')
  const tags=page.locator('.ant-form-item').filter({has:input}).locator('.ant-select-selection-item')
  await tags.nth(1).waitFor({timeout:3000})
  assert.equal(await tags.count(),2)
  await click('公开领取')
  assert.equal(await input.count(),0)
  await click('派发任务')
  assert.equal(await tags.count(),2)
  await page.keyboard.press('Escape')
  await page.locator('.ant-modal').last().waitFor({state:'hidden',timeout:3000})
  await click('新建任务')
  await click('派发任务')
  assert.equal(await tags.count(),0)
  await page.waitForLoadState('networkidle')
  await page.unrouteAll({behavior:'wait'})
  console.log('PASS dispatch paste, deduplication, switching and reset')
}).catch(e=>{console.error(e.message.slice(0,300));process.exitCode=1})
