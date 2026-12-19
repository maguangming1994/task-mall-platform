const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b05' : 'b05')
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
      const data=['camp','join'].includes(key)?event:{items:key==='activities'?[event]:[],pagination:{total:1},pages:{},categories:[],banners:[],posts:[]}
      return route.fulfill({json:{code:0,message:'ok',data}})
    })
    const click=s=>page.locator(s).first().click()
    for(const green of [true,false]){
      const name=green?'community':'discover'
      const entry=green?'community-activities/index?from=community':'discover/index'
      await page.goto(base+'?entry='+name+'#/pages/'+entry)
      await page.waitForTimeout(750)
      await shot(name+'-entry')
      await page.getByText('校园羽毛球友谊赛',{exact:true}).first().click()
      await page.locator('.festival-action').waitFor()
      assert.equal(page.url().includes('from=community'),green)
      await shot(name+'-detail')
      const enroll=()=>page.locator('.festival-action .ab-main').filter({hasText:'立即报名'}).click()
      await enroll()
      await shot(name+'-confirm')
      await click('.flow-back')
      await enroll()
      await click('.enrollment .confirm')
      await page.locator('.success-heading').waitFor()
      await shot(name+'-success')
      await click('.flow-back')
      await click('.ab-danger')
      const choose=t=>page.getByText(t,{exact:true}).last().click()
      await shot(name+'-exit')
      await choose(green?'继续参加':'取消')
      assert(joined)
      await click('.ab-danger')
      await choose('确认退出')
      await page.locator('.festival-action .ab-main').filter({hasText:'立即报名'}).waitFor()
      await click(green?'.green-back':'.back')
      await page.waitForURL('**/pages/'+entry)
      await shot(name+'-return')
    }
    assert.deepEqual(calls,['POST','DELETE','POST','DELETE'])
    console.log('Both entries, join, cancel exit, exit and back OK')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
