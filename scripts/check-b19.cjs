const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b19' : 'b19')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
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
    const now=new Date().toISOString()
    const check={today:'2026-12-18',current_streak:4,checked_in_today:false,today_reward_points:5,rules:{daily_reward_points:5,validity_days:30},workflow:{status_label:"待签到",can_check_in:true,next_action:'签到领取积分'},week:Array.from('一二三四五六日',(weekday,i)=>({date:'2026-12-'+(14+i),is_today:i===4,weekday,checked_in:i<4,reward_points:5}))}
    const prizes=Array.from({length:8},(_,i)=>({public_id:'p'+i,name:(i+1)*10+'积分',prize_type:'points',points_amount:(i+1)*10,is_enabled:true,sort:i,weight:1}))
    const state={free_remaining:1,daily_free_times:1,free_used:0,points_available:100,point_cost_per_spin:10}
    const record={public_id:'s',cost_type:'free',cost_points:0,prize_public_id:'p0',prize_snapshot:prizes[0],prize_type:'points',status:'issued',created_at:now}
    const posts=[]
    await page.route('**/api/v1/**',route=>{
      const req=route.request(),k=new URL(req.url()).pathname.split('/').pop()
      if(req.method()==='POST'&&['check-in','spin'].includes(k)){
        posts.push(k)
        if(k==='spin'){state.free_remaining=0;state.points_available=110}
        else {check.workflow.status_label='已签到';check.checked_in_today=true;check.workflow.can_check_in=false;check.current_streak=5;check.week[4].checked_in=true}
      }
      const data={'check-in':check,lottery:{...state,activity_status:'active',prizes,user_state:state},spin:{record,user_state:state},records:{data:posts.includes('spin')?[record]:[]},account:{available_points:100},transactions:{items:[{id:'a',reason:'每日签到',change_points:5,created_at:now},{id:'b',reason:'商城兑换',change_points:-10,created_at:now}]}}
      return route.fulfill({json:{code:0,data:data[k]??{items:[],pages:{}}}})
    })
    const go=async(r,n)=>{
      await page.goto(base+'?t='+n+'#/pages/'+r)
      await page.waitForTimeout(950)
      const body=await page.locator('body').innerText()
      console.log(n,body.slice(0,70),errors)
      assert.doesNotMatch(body,/undefined|NaN/)
      await shot(n)
    }
    const click=t=>page.getByText(t,{exact:true}).first().click()
    await go('check-in/index','10')
    await page.locator('.sign-btn').click()
    await page.locator('.success-mask').waitFor()
    await shot('11')
    await click('开心收下')
    await go('check-in/index?view=points','12')
    await click('支出')
    assert.doesNotMatch(await page.locator('body').innerText(),/每日签到/)
    await go('lottery/index','13')
    await page.locator('.spin-btn').click()
    await click('开始抽奖')
    await page.locator('.result-modal.won').waitFor()
    await shot('14')
    await click('收下奖励')
    await page.locator('.spin-btn').click()
    await page.getByText(/抽奖后剩余 100 积分/).waitFor()
    await click('再想想')
    await go('lottery/index?view=records','15')
    assert.match(await page.locator('body').innerText(),/10积分/)
    assert.deepEqual(posts,['check-in','spin'])
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
