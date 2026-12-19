const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b14' : 'b14')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true,module_express_pickup:true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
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
    const dt='2026-12-18T10:00:00+08:00'
    const order={id:'o1',order_no:'TEST001',status:'pending_accept',pickup_site:'北门驿站',pickup_code:'TEST',package_count:2,package_info:'小件',deliver_building:'一号楼',deliver_address:'宿舍前台',contact_name:'模拟同学',contact_phone:'138****1234',paid_at:dt,created_at:dt,reward_cents:350,total_cents:350,print_status:'printed',events:[]}
    let active=false
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      const runner=active?{status:'active',real_name:'模拟骑手',phone:'138****1234'}:null
      const data=key==='o1'?{...order,status:'picked_up',picked_up_at:dt,accepted_at:dt,runner_name:'模拟骑手'}:{runner,items:key==='orders'?[order]:key==='mine'?[{...order,status:'accepted'}]:[],has_more:false,settings:{address_mode:'normal'},pages:{},nodes:[]}
      return route.fulfill({json:{code:0,data}})
    })
    for(const [i,r] of ['index','create','detail?id=o1','runner-hall','runner-center','runner-hall','runner-apply'].entries()){
      active=i===4||i===5
      await page.goto(base+'?t='+i+'#/pages-express/'+r)
      await page.waitForTimeout(900)
      const body=await page.locator('body').innerText()
      assert.ok(body.includes(['北门驿站','包裹件数','正在送往你的地址','申请成为跑腿员','北门驿站','立即接单','跑腿员申请'][i]))
      if(i===2)assert.equal(await page.locator('.parcel-stage.reached').count(),3)
      if(i===5)assert.doesNotMatch(body,/138|TEST|宿舍前台/)
      await shot(i===6?'apply':'0'+(i+1))
      if(i===1||i===6){
        await page.locator('.submit').click()
        await page.getByText(i===1?'请填写取件点与取件码':'请填写真实姓名',{exact:true}).waitFor()
      }
      assert.doesNotMatch(body,/NaN|undefined/)
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
