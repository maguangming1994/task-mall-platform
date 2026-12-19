const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b09' : 'b09')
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
    const coupon={id:'test',name:'校园满减券',status:'unused',valid_days:7,valid_to:'2027-01-01',minimum_cash_amount:3000,cash_discount_amount:500,points_discount:0,remaining:10,total_quantity:20,claimed:false}
    const address={id:'a',recipient_name:'测试同学',phone:'138-0000-1234',province:'测试省',city:'校园市',district:'大学区',detail:'学生公寓前台',is_default:true}
    let claims=0,showCoupon=false
    await page.route('**/api/v1/**',async route=>{
      const key=new URL(route.request().url()).pathname.split('/').pop()
      if(key==='claim'){claims++;coupon.claimed=true}
      if(key==='orders') await new Promise(resolve=>setTimeout(resolve,2200))
      const data={coupons:showCoupon?[coupon]:[],'coupon-center':{items:[coupon,{...coupon,id:'sold',name:'积分抵扣券',cash_discount_amount:0,points_discount:100,remaining:0}]},claim:coupon,addresses:[address],'campus-address':{settings:{address_mode:'normal'},nodes:[]}}
      return route.fulfill({json:{code:0,data:data[key]??{items:[],pagination:{last_page:1},pages:{}}}})
    })
    const routes=['coupons/index','coupon-center/index','coupons/index','addresses/index','addresses/index?view=form','addresses/index?view=privacy','after-sales/index','after-sale-apply/index','coupon-center/index?from=empty']
    for(const [i,r] of routes.entries()){
      showCoupon=i===2
      await page.goto(base+'?t='+i+'#/pages/'+r)
      await page.waitForTimeout(850)
      const body=await page.locator('body').innerText()
      assert.ok(body.includes(['暂无可用优惠券','剩 10/20 张','有效期至','138****1234','新增收货地址','隐私与数据管理','正在获取售后信息','售后申请暂不可用','立即领取'][i]))
      if(i===3) assert.ok(!body.includes(address.phone))
      await shot(String(i+16))
      assert.doesNotMatch(body,/NaN|undefined/)
      if(i===0){
        await page.getByText('去领券',{exact:true}).click()
        await page.waitForURL(/coupon-center.*from=empty/)
        await page.locator('.sheet.first').waitFor()
      }
      if(i===8){
        await page.locator('.claim-btn').click()
        await page.getByText('已领取',{exact:true}).first().waitFor()
        assert.equal(claims,1)
        assert.equal(await page.locator('.claim-btn').count(),0)
        await shot('claimed')
      }
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
