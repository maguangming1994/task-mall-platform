const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b18' : 'b18')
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
    const task={id:'t',task_id:'t',title:'校园志愿服务',description:'在图书馆协助整理书架，完成后填写服务记录。',tags:[],rules:[],steps:[{id:'s',title:'服务记录',description:'填写服务内容',required:true,input_type:'text'}],rewards:[{type:'points',points:30}],can_claim:true,remaining_reward_slots:8,participation_mode:'manual',enrollment_source:'manual',submission_limit:2,submission_count:0,attachment_rules:{},completion_deadline_at:new Date(Date.now()+7200000).toISOString(),progress:{current:0,target:1,percent:0}}
    const claim={...task,id:'c',status:'claimed'}
    const posts=[]
    await page.route('**/api/v1/**',route=>{
      const req=route.request(),key=new URL(req.url()).pathname.split('/').pop()
      if(req.method()==='POST'&&['claims','submissions'].includes(key))posts.push(key)
      if(key==='submissions'&&req.method()==='POST'){
        claim.status='submitted'
        claim.submission_count=1
        claim.current_submission={id:'sub',status:'submitted',text:req.postDataJSON().text,created_at:new Date().toISOString(),files:[]}
      }
      const data={t:task,c:claim,claims:claim,submissions:req.method()==='POST'?claim.current_submission:{items:claim.current_submission?[claim.current_submission]:[]},tasks:{items:[task]},'task-claims':{items:[claim]}}
      return route.fulfill({json:{code:0,data:data[key]??{items:[],pages:{},categories:[],pagination:{total:1}}}})
    })
    const click=t=>page.getByText(t,{exact:true}).first().click()
    await page.goto(base+'#/pages/tasks/index')
    await page.getByText(task.title,{exact:true}).waitFor()
    await shot('01')
    await page.locator('.filter-btn').click()
    await shot('02')
    await click('21 积分以上')
    await click('确定')
    await page.locator('.filter-btn').filter({hasText:'1'}).waitFor()
    await click(task.title)
    await page.getByText('立即接单',{exact:true}).waitFor()
    await shot('04')
    await page.getByText('领取与审核规则',{exact:true}).evaluate(el=>el.scrollIntoView({block:'center'}))
    await shot('05')
    await click('立即接单')
    await page.locator('.sheet-h3').first().waitFor()
    await shot('06')
    await click('确认接单')
    await click('查看我的任务')
    await page.getByText('提交任务',{exact:true}).first().waitFor()
    await shot('03')
    await click('提交任务')
    await page.getByText('去填写',{exact:true}).waitFor()
    await shot('07')
    await click('去填写')
    await page.locator('.ab-main').last().click()
    await page.getByText(/请完成：服务记录/).waitFor()
    assert.deepEqual(posts,['claims'])
    await page.waitForTimeout(1700)
    await page.locator('.step-textarea textarea').fill('已完成三楼图书归架整理。')
    await shot('08')
    await page.locator('.ab-main').last().click()
    await page.getByText('确认提交审核',{exact:true}).waitFor()
    await page.locator('.uni-modal__btn_primary').click()
    await page.locator('.success-title').waitFor()
    assert.deepEqual(posts,['claims','submissions'])
    assert.match(claim.current_submission.text,/图书归架/)
    await shot('09')
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
