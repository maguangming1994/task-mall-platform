const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b17' : process.env.C14_SHOTS ? 'c14-b17' : 'b17')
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
    const platform={code:'video',name:'短视频平台'},type={code:'life',name:'校园生活'}
    const task={id:'t',title:'校园短视频创作',description:'记录校园生活',rewards:[{type:'points',points:60},{type:'wallet_balance',balance_amount:250}],tags:[],rules:[],steps:[],remaining_reward_slots:8,can_claim:true,talent_only:true,attachment_rules:{}}
    let approved=false,stage=''
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      const profile={display_name:'模拟达人',nickname:'模拟达人',follower_count:1200,types:[type],primary_platform_code:platform.code,accounts:[{id:'p',platform_code:platform.code,platform_name:platform.name,account_id:'demo',follower_count:1200}]}
      const fixtures={'client-capabilities':{feature_flags:{module_talent:true,module_tasks:true}},center:{exclusive_tasks:[task],is_talent:approved,can_manage:approved,talent_status:approved?"active":"none",cooperations:[],profile:approved?profile:null,earnings:{total_credited_cents:1000},level:{code:'L1',name:'新手',score:1,total_play_count:0,total_view_count:0,accepted_task_count:1,progress_percent:10,recent_logs:[],levels:[],rule:{task_score:1,play_score_per_10k:1,view_score_per_10k:1},breakdown:{task_score:1,play_score:0,view_score:0}}},meta:{platforms:[platform],types:[type],genders:[],task_categories:[],levels:[]},applications:{items:stage?[{id:'app',status:stage,nickname:'模拟达人',created_at:new Date().toISOString(),review_remark:stage==='rejected'?'请补充平台信息':null,accounts:[],types:[]}]:[]},'task-claims':{items:[{...task,task_id:'t',status:'claimed',submission_count:0,submission_limit:1}]},tasks:{items:[task]},t:task}
      return route.fulfill({json:{code:0,data:fixtures[key]??{items:[],pages:{},pagination:{total:0}}}})
    })
    const go=async (r,n)=>{
      await page.goto(base+'?t='+n+'#/'+(r.startsWith('pages/')?'':'pages-talent/')+r)
      await page.waitForTimeout(850)
      if(n===3||n===13)assert.match(await page.locator('body').innerText(),/60 积分、\+¥2\.50 余额/)
      if(n==='level')await page.getByText(/成长积分 =/).first().waitFor()
      await shot(String(n).padStart(2,'0'))
    }
    const click=t=>page.getByText(t,{exact:true}).first().click()
    await go('hub',1)
    await go('center',2)
    approved=true
    await go('center?tab=exclusive',3)
    await go('center?tab=level','level')
    approved=false
    await go('apply',4)
    await page.locator('.picker-wrap').first().click()
    await page.locator('.uni-picker-action-confirm').click()
    await page.locator('.input input').first().fill('模拟达人')
    await page.locator('.chip').first().click()
    await click('下一步')
    await page.locator('.contacts').waitFor()
    await shot('05')
    for(const [i,v] of ['demo','13800000000','000000'].entries()) await page.locator('.contacts input').nth(i).fill(v)
    await click('下一步')
    await page.locator('.contacts').waitFor({state:'hidden'})
    await shot('06')
    for(const [i,v] of ['','pending','rejected'].entries()){
      stage=v
      await go('progress',7+i)
    }
    approved=true
    await go('accounts',10)
    await click('编辑资料')
    await shot('11')
    await click('取消编辑')
    await page.locator('.new-account').click()
    await shot('12')
    await go('tasks',13)
    await click(task.title)
    await page.waitForURL(/task-detail/)
    await shot('14')
    await go('hub','hub')
    await click('我的任务')
    await page.locator('.talent-intro').waitFor()
    await page.getByText(task.title,{exact:true}).first().waitFor()
    await shot('15')
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
