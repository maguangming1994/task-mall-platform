const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b13' : 'b13')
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
        data: { campusId: '', flags: { module_chat: true, module_mall: true, module_mall_trade: true, module_second_hand: true, module_community: true, module_community_ad: true, module_tasks: true,module_feedback:true }, capabilities: {payment_methods: location.search.includes('empty')?[]:[{code:'wallet',label:'余额支付',enabled:true}]}, placeholders: {}, savedAt: Date.now() },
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
    const qr=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAASIAAAEiAQAAAAB1xeIbAAABjklEQVR4nO2ZTWrDMBCF39iCLFXoAXoU6ejWUXKAgrUMyEwZ/bRpSGkXHZu08xZ2pAzIfJ6MnibE+F5p+kEQYFFDRmLISAwZiSEjcTQJ6nIAsgPFPGbioc/1L6ICi1aAoi/gBXOd4Md4+gePyiPHE0net9+CO/65/nKUuzfJyHorThb1BQlefGl5fy3jpZn3Xkr7p2y/PnQZe0X2ieptBoWzKwA20lpxsqguuukpEPyru+0zWE9B09/HessOCOcTV7ODRDSS33IVCiTQbHxodr6AeRVr3y79W16MvSJ7+AKEdWaEVWa9EB8HLGOvyZ5bokvei8esl/4qjL26z4mQ2j6z+BzZcGXSX6ze78A+fFgbcfopnpiQn62fo8+e+mguDGyuvgpOL5fhQG2vVfc56yj6zeK0oe21u/UxISa/Vv7oL9a/37eP6aXOiM+xen9HutU3u966T0+b5f2u9X6pKW9nqyP6mPD1vxNXKPBmPkefPb+P5VNrMbBsuAorThbVZSSGjMSQkRgyEkO/SeINFP7cjz82CXAAAAAASUVORK5CYII=','base64')
    const conversation={id:'c',other_user:{id:'2',nickname:'小林'},last_message:'还在吗？',last_message_type:'text',last_message_at:new Date().toISOString(),unread:1,item:{id:'p',title:'校园保温杯',price:20,cover:null,cover_url:'/static/mall-v2/bottle.jpg'}}
    let ready=false
    const sent=[]
    await page.route('**/demo-qr.png',route=>ready?route.fulfill({body:qr,contentType:'image/png'}):route.fulfill({status:404}))
    await page.route('**/api/v1/**',route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      if(key==='messages'&&route.request().method()==='POST'){
        const msg={id:'reply',mine:true,content:route.request().postDataJSON().content,type:'text',created_at:new Date().toISOString()}
        sent.push(msg)
        return route.fulfill({json:{code:0,data:msg}})
      }
      const data={'client-capabilities':{feature_flags:{module_feedback:true,module_chat:true}},'home-content':{floating_support:{qr_code_url:base+'demo-qr.png'}},'support-tickets':{id:'T13'},conversations:{items:[conversation]},messages:{conversation,items:[...sent,{id:'m',type:'text',content:'你好，想了解保温杯',mine:false,created_at:conversation.last_message_at}]}}
      return route.fulfill({json:{code:0,data:data[key]??{items:[],pages:{},categories:[]}}})
    })
    const go=async route=>{
      await page.goto(base+'?t='+Date.now()+'#/pages/'+route)
      await page.waitForTimeout(900)
      console.log((await page.locator('body').innerText()).slice(0,45))
    }
    await go('support/index')
    await shot('10')
    await page.locator('.help-primary').first().click()
    await page.locator('.retry-button').waitFor()
    assert.equal(await page.locator('.preview-button').count(),0)
    await shot('qr-error')
    ready=true
    await page.locator('.retry-button').click()
    await page.locator('.qr-image img').waitFor({state:'attached'})
    await shot('11')
    await go('support/index?panel=feedback')
    const feedback=page.locator('.feedback-input textarea')
    await feedback.fill('建议')
    await page.getByText('提交反馈',{exact:true}).click()
    await page.getByText(/请至少填写/).waitFor()
    await page.waitForTimeout(1800)
    await feedback.fill('希望可以收藏常用问题')
    await shot('12')
    await page.getByText('提交反馈',{exact:true}).click()
    await page.getByText(/客服工单号 T13/).waitFor()
    await go('chat/index')
    const search=page.locator('.conversation-search input')
    await search.fill('不存在')
    await page.getByText('未找到匹配会话').waitFor()
    await search.fill('保温杯')
    await page.locator('.item-cover img').waitFor({state:'attached'})
    await shot('13')
    await page.getByText('小林',{exact:true}).first().click()
    await page.locator('.plus').last().click()
    await page.locator('.quick-chips').waitFor()
    await shot('14')
    await page.locator('.chip').first().click()
    await page.waitForFunction(()=>document.querySelector('.input input')?.value==='还在吗？')
    assert.equal(await page.locator('.input input').inputValue(),'还在吗？')
    await page.getByText('发送',{exact:true}).click()
    await page.getByText('还在吗？',{exact:true}).first().waitFor()
    assert.deepEqual(sent.map(m=>m.content),['还在吗？'])
    await shot('15')
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
