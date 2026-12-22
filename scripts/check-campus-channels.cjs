const path=require('node:path')
const assert=require('node:assert/strict')
const crypto=require('node:crypto')
const fs=require('node:fs')
const root=path.resolve(__dirname,'../apps/admin-next/dist')
require('./local-h5-test-api.cjs')(async ({php,newPage,apiOrigin})=>{
  const password=php(String.raw`
    $p=bin2hex(random_bytes(18));
    $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'channel-admin','display_name'=>'本地管理员','password'=>$p,'status'=>'active']);
    $admin->roles()->attach(App\Modules\Admin\Models\Role::where('code','super_admin')->firstOrFail()->id);
    App\Modules\Campus\Models\Campus::create(['name'=>'东湖大学','code'=>'test-east','status'=>'active']);
    echo $p;
  `)
  const p=await newPage()
  p.on('pageerror',e=>console.log(e.message.slice(0,100)))
  p.on('response',r=>{if(r.request().method()==='POST')console.log(new URL(r.url()).pathname,r.status())})
  p.setDefaultTimeout(18000)
  await p.setViewportSize({width:1440,height:940})
  await p.route('**/*',async r=>{
    const url=new URL(r.request().url())
    if(url.pathname.startsWith('/api/')){
      const headers={'access-control-allow-origin':url.origin,'access-control-allow-methods':'GET,POST,OPTIONS','access-control-allow-headers':'*'}
      if(r.request().method()==='OPTIONS')return r.fulfill({status:204,headers})
      const response=await r.fetch({url:apiOrigin+url.pathname+url.search,maxRedirects:0})
      if(response.status()>=400)console.log(url.pathname,response.status())
      return r.fulfill({response,headers:{...response.headers(),...headers}})
    }
    if(url.origin!==apiOrigin||!url.pathname.startsWith('/admin-next/'))return r.abort()
    const file=path.resolve(root,url.pathname.slice(12)||'index.html')
    return file.startsWith(root+path.sep)&&fs.existsSync(file)?r.fulfill({path:file}):r.fulfill({status:404})
  })
  await p.goto(apiOrigin+'/admin-next/#/campus-channels')
  await p.locator('[name=account]').fill('channel-admin')
  await p.locator('[name=password]').fill(password)
  await p.locator('[type=submit]').click()
  const button=name=>p.getByRole('button',{name,exact:true}).last()
  const modal=p.locator('.ant-modal:visible')
  async function save(){
    await modal.locator('#reason').fill('本地验证')
    await modal.locator('#password').fill(password)
    await button('确认保存').click()
    await modal.waitFor({state:'hidden',timeout:8000}).catch(async e=>{
      console.log(await p.locator('.ant-form-item-explain-error,.ant-message-notice-content,.ant-modal-title').allTextContents())
      throw e
    })
  }
  await button('新增渠道').click()
  await modal.locator('.ant-select').click()
  await p.locator('.ant-select-item-option').filter({hasText:'东湖大学'}).click()
  await modal.locator('#appid').fill('wx1234567890abcdef')
  await modal.locator('#name').fill('东湖校园')
  await modal.locator('#secret').fill(crypto.randomBytes(16).toString('hex'))
  await save()
  await p.getByText('东湖校园',{exact:true}).waitFor()
  await button('开启总开关').click()
  await save()
  await button('关闭总开关').waitFor()
  await p.locator('tbody button').first().click()
  await modal.locator('[role=switch]').click()
  await save()
  await p.getByText('已启用',{exact:true}).first().waitFor()
  assert.equal(php("echo (int)DB::table('campus_channels')->value('enabled');"),'1')
  await p.screenshot({path:'reports/campus-channel/enabled.png'})
  php(String.raw`
    $channel=DB::table('campus_channels')->sole();
    $user=App\Models\User::factory()->create(['nickname'=>'东湖申请人','phone_verified_at'=>now()]);
    DB::table('user_campus_memberships')->insert(['public_id'=>(string)Str::ulid(),
      'user_id'=>$user->id,'campus_id'=>$channel->campus_id,'channel_id'=>$channel->id,
      'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
  `)
  await p.reload()
  await button('通过申请').waitFor()
  await p.screenshot({path:'reports/campus-channel/membership.png',fullPage:true})
  await button('通过申请').click()
  await save()
  await p.getByText('暂无待审核申请',{exact:true}).waitFor()
  assert.equal(php("echo DB::table('user_campus_memberships')->sole()->status;"),'active')
  console.log('membership review OK')
  await button('关闭总开关').click()
  await save()
  await button('开启总开关').waitFor()
  assert.equal(php("echo (int)DB::table('campus_channel_settings')->value('enabled');"),'0')
  console.log('channel UI create, enable, pause OK')
}).catch(e=>{console.error(e.message.slice(0,300));process.exitCode=1})
