const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b11' : process.env.C14_SHOTS ? 'c14-b11' : 'b11')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_tasks: true }, placeholders: {}, savedAt: Date.now() },
      }))
    })
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const api = 'http://127.0.0.1:8000/api/v1/'
    const base = 'http://127.0.0.1:5173/'
    const visit = (route, key) => page.goto(base + '?test=' + key + '#/pages/second-hand' + route)
    const shot = async key => {
      await page.waitForTimeout(300)
      await require('./capture-with-source.cjs')(page,path.join(outDir,key+'.png'))
      assert.deepEqual(errors,[])
    }
    const calls=[]
    let joined=false
    await page.route('**/api/v1/**', route=>{
      const req=route.request()
      const key=new URL(req.url()).pathname.split('/').pop()
      if(key==='join'){calls.push(req.method());joined=req.method()==='POST'}
      const event={id:'camp',title:'校园羽毛球友谊赛',category_code:'sports',category_name:'运动',status:'approved',
        creator:{id:'2',nickname:'小林'},details:'请自备球拍，提前十分钟到场。',location:'体育馆',
        starts_at:'2027-01-09T10:00:00+08:00',images:[],participants:[],participant_count:joined?4:3,
        participant_limit:10,remaining_slots:joined?6:7,can_join:!joined,joined_by_me:joined,is_creator:false}
      const now='2026-12-18T10:00:00+08:00'
      const conversation={id:'chat1',other_user:{id:'2',nickname:'小林'},unread:1,last_message:'球拍已经准备好了',last_message_at:now,last_message_type:'text'}
      const notification={id:'n1',title:'任务审核通过',category:'task',body:'校园志愿服务已通过审核',created_at:now,read_at:null}
      const payload={notifications:{items:[notification],unread_total:1,category_unread_counts:{task:1}},conversations:{items:[conversation]},messages:{conversation,items:[{id:'reply',mine:true,sender_id:'1',type:'text',content:'好的，体育馆见！',created_at:'2026-12-18T10:01:00+08:00'},{id:'msg',mine:false,sender_id:'2',type:'text',content:conversation.last_message,created_at:now}]}}
      const data=['camp','join'].includes(key)?event:{...{items:key==='activities'?[event]:[],pagination:{total:1},pages:{message:{sections:[]}},categories:[],banners:[],posts:[]},...payload[key]}
      return route.fulfill({json:{code:0,message:'ok',data}})
    })
    const click=s=>page.locator(s).first().click()
    for(const [i,r] of ['message/index','notifications/index?category=task','chat/index','chat-detail/index?id=chat1','community-activities/index'].entries()){
      await page.goto(base+'?t='+i+'#/pages/'+r)
      await page.waitForTimeout(900)
      const body=await page.locator('body').innerText()
      assert.ok(body.includes(['任务消息','任务审核通过','球拍已经准备好了','好的，体育馆见','校园羽毛球友谊赛'][i]))
      if(i===3) assert.ok(body.includes('球拍已经准备好了'))
      await shot(['07','08','chat','09','activities'][i])
    }
    await page.getByText('校园羽毛球友谊赛',{exact:true}).first().click()
    await page.locator('.festival-action').waitFor()
    await shot('10')
    await page.locator('.festival-action .ab-main').filter({hasText:'立即报名'}).click()
    await shot('11')
    await click('.enrollment .confirm')
    await page.locator('.success-heading').waitFor()
    await shot('12')
    assert.deepEqual(calls,['POST'])
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
