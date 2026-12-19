const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b02' : 'b02')
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
    page.setDefaultTimeout(8000)
    const items = []
    const now = new Date().toISOString()
    const uid = '01TESTCAMPUSACCOUNT0000001'
    const user = { id: uid, nickname: '小林', avatar_url: '/static/circle-ui/05/avatar-lin.png', phone_bound: true, phone_masked: '138****0001', real_name_status: 'not_submitted' }
    await page.addInitScript(user => {
      if (location.protocol !== 'http:') return
      localStorage.setItem('task_mall_auth', JSON.stringify({type:'object',data:{user,accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000}}))
    }, user)
    const responses = {
      me: user,
      coupons: [{ id:'c', name:'满20减5元', status:'unused', cash_discount_amount:500, points_discount:0, valid_to:'2027-12-01T00:00:00Z' }],
      'wallet/account': { currency:'CNY', available_amount:55680, withdrawable_amount:55680, frozen_amount:0 },
      'wallet/transactions': { items:[{id:'w',type:'recharge',change_amount:55680,remark:'余额充值',created_at:now}] },
      'points/account': { available_points:9295,frozen_points:0,debt_points:0,spendable:true,expiring_points:5,expiring_7_days:0,expiring_30_days:5 },
      'points/transactions': { items:[{ id:'p',type:'earn',source_code:'daily_check_in',change_points:5,balance_after:9295,reason:'每日签到',created_at:now }] },
      'points/batches': { items:[{id:'batch',source_code:'daily_check_in',issued_points:5,remaining_points:5,frozen_points:0,status:'active',issued_at:now,expires_at:'2027-01-01T00:00:00Z',days_remaining:14}] },
      'wallet/withdrawal-rules': {enabled:true,minimum_amount:0,maximum_amount:100000,fee_rate:6000,daily_count_limit:3,daily_amount_limit:200000,daily_count_remaining:3,arrival_text:'预计 1–3 个工作日到账。',channels:[{code:'wechat_transfer',arrival_text:'转账至本人微信零钱。'}]},
      'me/identity-verification': { enabled:true,status:'not_submitted',driver:'manual' },
      'me/account-cancellation/eligibility': {eligible:false,blockers:['wallet_balance_not_zero']},
      'me/account-cancellation': null,
    }
    const errors = [], writes = [], quotes = []
    let unavailable = false
    page.on('pageerror', e => errors.push(e.message))
    await page.route('**/api/v1/**', async route => {
      const req = route.request()
      const url = new URL(req.url())
      const key = url.pathname.split('/api/v1/')[1]
      if (req.method() !== 'GET') writes.push(key)
      let data = Object.hasOwn(responses,key) ? responses[key] : { items, pagination:{ total:0,has_more:false,last_page:1 } }
      if (key.includes('capabilities')) data = {feature_flags:{module_follow:true,module_community:true,module_wallet:true,module_withdraw:true,module_wallet_recharge:true,module_identity_verification:true}}
      if (key === 'wallet/withdrawal-rules' && unavailable) return route.fulfill({status:503,json:{code:503,message:'规则暂不可用'}})
      if (key === 'wallet/withdrawal-quote') {
        const amount = Number(url.searchParams.get('amount'))
        quotes.push(amount)
        if (amount === 100) await new Promise(resolve => setTimeout(resolve,350))
        data = {requested_amount:amount,fee_rate:6000,fee_amount:1,received_amount:amount-1,minimum_amount:0,maximum_amount:100000}
      }
      await route.fulfill({json:{code:0,message:'ok',data}})
    })
    const visit = name => page.goto('http://127.0.0.1:5173/?b02='+name+'#/pages/'+name+'/index')
    const pages = ['user-activity','follows','account-security','assets','assets-detail','wallet-recharge','withdraw','bank-cards','identity-verification','privacy','data-export','account-cancel']
    const labels = ['还没有收藏商品','还没有关注的人','01TES…0001','9295','每日签到','卡密兑换','待试算','暂无绑定银行卡','提交认证','隐私与账号','申请副本','账户余额不为零']
    for (const [i,name] of pages.entries()) {
      await visit(name)
      await page.waitForTimeout(850)
      const body = await page.locator('body').innerText()
      const pass = body.includes(labels[i]) && !/NaN|undefined|加载失败/.test(body)
      console.log(name,pass?'OK':body.slice(0,100))
      if (!pass) errors.push(name)
      await require('./capture-with-source.cjs')(page,path.join(outDir,String(i+4).padStart(2,'0')+'-'+name+'.png'),{fullPage:true})
      if (name === 'assets-detail') assert.match(body, /可用优惠券 1 张/)
      if (name === 'account-security') assert(body.includes(user.phone_masked) && !body.includes(uid))
      if (name === 'identity-verification') assert(await page.locator('.id-submit').getAttribute('disabled') !== null)
      if (name === 'account-cancel') assert(await page.locator('.cx-submit').getAttribute('disabled') !== null)
    }
    await visit('withdraw')
    const amount = page.locator('.amt-el input')
    await page.locator('.mine-check').click()
    await amount.fill('1')
    await page.locator('.wd-submit').click()
    await page.waitForTimeout(60)
    await amount.fill('1.01')
    await page.waitForTimeout(550)
    assert.equal(await page.locator('.fee-amount').innerText(),'待试算')
    await page.locator('.wd-submit').click()
    await page.getByText('确认提现',{exact:true}).first().waitFor()
    assert.equal(await page.locator('.fee-amount').innerText(),'¥1.00')
    assert.deepEqual(quotes,[100,101])
    await require('./capture-with-source.cjs')(page,path.join(outDir,'10-quote.png'),{fullPage:true})
    unavailable = true
    await page.reload()
    await page.getByText('重新加载').first().waitFor()
    assert.equal(await page.locator('.wd-submit').count(),0)
    for (const [name, key, label] of [['identity-verification','me/identity-verification','认证状态加载失败，点击重试'], ['account-cancel','me/account-cancellation','注销状态读取失败']]) {
      const pattern = '**/api/v1/' + key
      await page.route(pattern, route => route.fulfill({status:503,json:{code:'UNAVAILABLE',message:'暂不可用'}}))
      await visit(name)
      await page.getByText(label, {exact:true}).waitFor()
      assert.doesNotMatch(await page.locator('body').innerText(), /认证服务尚未开放|可以申请注销/)
      await page.unroute(pattern)
      if (name === 'account-cancel') await page.route(pattern, route => route.fulfill({status:404,json:{code:'ACCOUNT_CANCELLATION_NOT_FOUND',message:'尚未申请'}}))
      await page.getByText(name === 'account-cancel' ? '重新加载' : label, {exact:true}).click()
      await page.getByText(name === 'account-cancel' ? '去查看余额' : '提交认证', {exact:true}).waitFor()
    }
    assert.deepEqual(writes,[])
    assert.deepEqual(errors,[])
    console.log('B02 quote and failure OK')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
