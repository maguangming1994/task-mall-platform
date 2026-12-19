const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b10' : 'b10')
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
    page.on('console',m=>{if(['error','warning'].includes(m.type())) console.log(m.text().slice(0,160))})
    await page.addInitScript(()=>localStorage.setItem('task_mall_selected_campus',JSON.stringify({type:'object',data:{id:'1',name:'测试大学'}})))
    const task={id:'1',title:'校园志愿服务',description:'协助整理图书馆书架',category:'study',published_at:'2026-12-18T12:00:00+08:00',tags:[],rules:[],steps:[],rewards:[{type:'points',points:20},{type:'wallet_balance',balance_amount:250},{type:'coupon',quantity:1}],can_claim:true,remaining_reward_slots:5,publisher:{display_name:'图书馆'}}
    const check={today:'2026-12-18',checked_in_today:false,current_streak:0,today_reward_points:10,rules:{daily_reward_points:10},week:[]}
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      if(key==='check-in'&&route.request().method()==='POST'){check.checked_in_today=true;check.current_streak=1}

      const data=key==='check-in'?check:{items:key==='tasks'?[task]:[],pages:{home:{sections:[]},discover:{sections:[]}},categories:[],banners:[],posts:[],sections:[],pagination:{total:1}}
      return route.fulfill({json:{code:0,data}})
    })
    const expected='+20 积分、+¥2.50 余额 等3项'
    for(const [i,r] of ['index/index','discover/index','search/index','search/index?keyword=校园','tasks/index'].entries()){
      await page.goto(base+'?t='+i+'#/pages/'+r)
      await page.waitForTimeout(1100)
      if(i===1) assert.ok((await page.locator('body').innerText()).includes('附近活动'))
      if(i===2) assert.ok((await page.locator('body').innerText()).includes('热门搜索'))
      await shot(['01','04','05','06','tasks'][i])
      const selector=['.home-v13-post-pts','','','.r-price','.t-pts'][i]
      if(selector){
        const label=page.locator(selector).first()
        await label.waitFor()
        assert.equal((await label.innerText()).replace(/\s+/g,''),expected.replace(/\s+/g,''))
        if(!i){
          await label.evaluate(el=>el.scrollIntoView({block:'center'}))
          await shot('02')
          await page.locator('.home-v13-pc-sign').click()
          await page.locator('.reward-value').waitFor()
          assert.match(await page.locator('.reward-value').innerText(),/10 积分/)
          await shot('03')
        }
      }
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
