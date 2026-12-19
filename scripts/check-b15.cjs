const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b15' : 'b15')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true,module_referrals:true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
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
    const team={id:'team',name:'校园先锋队',leader:{nickname:'小林'},member_count:2,member_limit:20,month_orders:12,month_commission:'120.00',level_code:'A2',level_name:'进阶',team_bonus_rate:0.05,settlement_cycle:'weekly',review_hours:24,status:'active'}
    const member={nickname:'小周',user_id:'1',role:'member',team_name:team.name,team_id:team.id,month_orders:3,month_commission:'30.00',level_code:'A2',joined_at:now}
    const task={id:'task',title:'校园推广体验',reward_amount:'10.00',quota:20,remaining:8,claimed_count:12,per_user_limit:1,status:'published',description:'完成体验并提交凭证'}
    const rows=['pending','approved','rejected'].map((status,i)=>({id:String(i),task,task_title:task.title,status,reject_reason:'图片不清晰',commission:'10.00',level_code:'A2',created_at:now,settled:false}))
    const level={name:'进阶',code:'A2',team_bonus_rate:0.05,coefficient:1.1}
    const wallet={month_orders:3,total_commission:'30.00',month_commission:'30.00',pending_amount:'10.00',settled_amount:'20.00',available_amount:'12.34',level_code:'A2',level_name:'进阶'}
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      const lists={teams:[team],tasks:[task],positions:[{id:'p',task,status:'active',keyword:'校园体验',claimed_at:now},{id:'p2',task,keyword:'校内活动',status:'active',latest_submission:rows[0],claimed_at:now}],submissions:rows,earnings:[rows[1]]}
      const data={items:lists[key]||[],tasks:[task],wallet,level,team,membership:member,levels:[level],members:[member,{...member,nickname:'小林',role:'leader',user_id:'2'}],applications:[],counts:{positions:1,pending_submissions:1},pagination:{total:1,page:1},pages:{}}
      return route.fulfill({json:{code:0,data}})
    })
    for(const [i,r] of ['center','teams','my-team','tasks','positions','earnings'].entries()){
      await page.goto(base+'?t='+i+'#/pages/push-'+r+'/index')
      await page.waitForTimeout(950)
      const body=await page.locator('body').innerText()
      for(const value of [['等级与佣金规则','5.0%','12.34'],['校园先锋队','A2','2/20'],['小周','团长','小林'],['校园推广体验','10.00'],['去交单','待审核'],['已结算','12.34','30.00']][i])assert.ok(body.includes(value),value)
      await shot('0'+(i+1))
      assert.doesNotMatch(body,/NaN|undefined/)
      if(i===4){
        await page.locator('.tab').nth(1).click()
        await shot('submissions')
        const text=await page.locator('body').innerText()
        for(const value of ['审核中','已通过','已驳回','图片不清晰','待结算'])assert.ok(text.includes(value),value)
      }
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
