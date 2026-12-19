const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b12' : 'b12')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(8000)
    await page.addInitScript(() => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({
        type: 'object',
        data: { accessToken: 'mock', refreshToken: 'mock', expiresAt: Date.now() + 3600000, user: { id: '1', nickname:'小陈', phone_bound: true } },
      }))
      localStorage.setItem('task_mall_module_flags', JSON.stringify({
        type: 'object',
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true,module_campus_calendar:true,module_rider:true,module_carpool:true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
      }))
    })
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const base = 'http://127.0.0.1:5173/'
    const shot = async key => {
      await page.waitForTimeout(300)
      await require('./capture-with-source.cjs')(page,path.join(outDir,key+'.png'))
      assert.deepEqual(errors,[])
    }
    const start=new Date(Date.now()+86400000*2)
    const event={id:42,type:'activity',title:'校园音乐节',start_date:start.toISOString().slice(0,10),start_time:'18:00',location:'校园广场',description:'请提前入场。'}
    const trip={id:'ride',origin:'校园北门',destination:'高铁站',depart_at:start.toISOString(),seats_total:3,seats_taken:1,seats_left:2,price_per_person:12,vehicle_type:'轿车',status:'open',creator:{id:'2',nickname:'小李'},participants:[],joined_by_me:false,is_mine:false}
    let state=''
    const calls=[]
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      if(key==='join'){
        calls.push(route.request().method())
        trip.joined_by_me=route.request().method()==='POST'
        trip.seats_taken=trip.joined_by_me?2:1
        trip.seats_left=3-trip.seats_taken
      }
      const data={join:trip,'campus-calendar':{items:[event],meta:{}},42:{event,starts_at:start.toISOString(),reminder_minutes:0},reminder:{reminder_minutes:15},trips:{items:[trip]},ride:trip,'rider-application':{application:state?{status:state,real_name:'模拟同学',student_no:'TEST01',phone:'',submitted_at:start.toISOString()}:null,can_take_orders:state==='approved'}}
      return route.fulfill({json:{code:0,data:data[key]??{items:[],pages:{},categories:[],pagination:{total:1}}}})
    })
    const go=async (r,n)=>{
      await page.goto(base+'?t='+n+'#/pages/'+r)
      await page.waitForTimeout(880)
      const body=await page.locator('body').innerText()
      assert.ok(body.includes({1:'校园音乐节',4:'校园北门',5:'发布拼车行程',6:'立即报名',7:'真实姓名',8:'审核中',9:'骑手认证已通过'}[n]))
      if(n===5){
        const d=new Date(Date.now()+8*3600000)
        if(d.getUTCHours()>=8)d.setUTCDate(d.getUTCDate()+1)
        assert.ok(body.includes(d.toISOString().slice(0,10)))
      }
      await shot('0'+n)
    }
    await go('campus-calendar/index',1)
    await page.locator('.event-card').click()
    await page.locator('.primary.action').waitFor()
    await shot('02')
    await page.locator('.primary.action').click()
    await page.getByText('提前15分钟',{exact:true}).click()
    await shot('03')
    await page.locator('.primary.confirm').click()
    await page.getByText(/提前15分钟提醒/).waitFor()
    await go('carpool/index',4)
    await go('carpool-publish/index',5)
    await page.locator('input').nth(0).fill('北门')
    await page.locator('input').nth(1).fill('高铁站')
    const departure=await page.locator('.picker').first().innerText()
    await page.clock.setFixedTime(new Date(departure+'T08:00:00+08:00'))
    await page.locator('.submit').click()
    await page.getByText('出发时间必须晚于当前时间',{exact:true}).waitFor()
    await page.clock.setFixedTime(new Date())
    await go('carpool-detail/index?id=ride',6)
    await page.getByText('立即报名',{exact:true}).click()
    await page.getByText('取消报名',{exact:true}).click()
    await page.getByText('立即报名',{exact:true}).waitFor()
    assert.deepEqual(calls,['POST','DELETE'])
    for(const [i,v] of ['','pending','approved'].entries()){
      state=v
      await go('rider-verification/index',7+i)
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
