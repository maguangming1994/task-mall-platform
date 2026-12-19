const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b06' : process.env.C14_SHOTS ? 'c14-b06' : 'b06')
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
    const post={id:'101',author:{id:'2',nickname:'小林'},title:'图书馆傍晚的晚霞',content:'今天的校园很美，分享给大家。',category_code:'experience',category_label:'经验分享',images:[],created_at:'2026-12-18T09:00:00Z',like_count:0,comment_count:0,favorite_count:0}
    const goods={...post,id:'102',title:'分享好物',product:{id:'7',name:'保温杯',title:'保温杯',available:true,price_amount:1590}}
    await page.route('**/api/v1/**', route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      if(key==='client-capabilities') return route.fulfill({json:{code:0,data:{
        payment_methods:page.url().includes('empty=1')?[]:[{code:'wallet',label:'余额支付',enabled:true}],
        modules:{module_community:true,module_community_ad:true,module_mall:true}
      }}})
      const items=({posts:[post,goods],categories:[{code:'experience',label:'经验分享'}],campuses:[{id:'1',name:'第一大学'},{id:'2',name:'第二大学'}],'ad-packages':[{days:1,price_cents:199},{days:3,price_cents:599}]})[key]||[]
      return route.fulfill({json:{code:0,message:'ok',data:key==='101'?post:{items,pagination:{total:items.length},pages:{},categories:[],banners:[],posts:items}}})
    })
    for(const [i,r] of ['','-detail','-compose','-ad'].entries()){
      await page.goto(base+'?b06='+i+'#/pages/community'+r+'/index'+(i===1?'?id=101':''))
      await page.waitForTimeout(1000)
      const body=await page.locator('body').innerText()
      assert.ok(body.includes(['校园墙','校园动态','发布帖子','社区广告投放'][i]))
      if(i<3) assert.ok(body.includes('经验分享'))
      if(i===0) assert.match(body,/保温杯\s*¥15\.90\s*购买/)
      if(i===1) assert.ok(body.includes('还没有评论'))
      if(i===3) assert.equal(await page.locator('.total-amount').innerText(),'¥0.00')
      await shot(['01','02','04','06'][i])
      if(i===0){await page.evaluate(()=>window.scrollTo(0,document.body.scrollHeight));await shot('03')}
      if(i===2){
        await page.evaluate(()=>window.scrollTo(0,document.body.scrollHeight))
        await shot('05')
        await page.getByText('预览',{exact:true}).click()
        await page.getByText(/标题至少需要/).first().waitFor(); await page.getByText(/标题至少需要/).first().waitFor({state:"hidden"})
        await page.locator('.title-input input').fill(post.title)
        await page.locator('.content-input textarea').fill(post.content)
        await page.getByText('预览',{exact:true}).click()
        await page.getByText(/正文至少需要/).first().waitFor(); await page.getByText(/正文至少需要/).first().waitFor({state:"hidden"})
        await page.locator('.content-input textarea').fill(post.content+'欢迎同学们一起分享校园里的晚霞。')
        await page.getByText('预览',{exact:true}).click()
        await page.locator('.preview-card').waitFor()
        assert.match(await page.locator('.preview-card').innerText(),/一起分享校园里的晚霞/)
        await shot('preview')
      }
    }
    await page.locator('.school-summary').click()
    await page.locator('.school-row').first().click()
    await page.locator('.day-chip').last().click()
    await page.locator('.school-row').last().click()
    await shot('schools')
    await page.locator('.confirm-btn').click()
    await page.getByText('¥7.98',{exact:true}).first().waitFor()
    await page.getByText('余额支付',{exact:true}).first().waitFor()
    await page.evaluate(()=>window.scrollTo(0,document.body.scrollHeight))
    await shot('amount')
    assert.equal(await page.locator('.total-amount').innerText(),'¥7.98')
    await page.goto(base+'?empty=1#/pages/community-ad/index')
    await page.locator('.payment-state').filter({hasText:'暂无可用'}).waitFor()
    await page.locator('.payment-state').scrollIntoViewIfNeeded(); await shot('empty-payment')
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
