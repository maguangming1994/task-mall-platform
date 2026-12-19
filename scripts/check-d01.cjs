const { chromium } = require('playwright')
const assert = require('node:assert/strict')

async function main() {
  const browser = await chromium.launch()
  try {
    for (const mode of ['renew','expired','offline','rejected']) {
      const page = await browser.newPage()
      await page.addInitScript(() => {
        localStorage.setItem('task_mall_auth', JSON.stringify({type:'object',data:{
          user:{id:'demo',phone_bound:true},accessToken:'fixture',refreshToken:'fixture',expiresAt:Date.now()+900000,
        }}))
      })
      let lists = 0, refreshes = 0
      await page.route('**/api/v1/**', route => {
        const key = new URL(route.request().url()).pathname.split('/api/v1/')[1]
        let data = {}
        const fail = status => route.fulfill({status,json:{code:'TEST',message:'模拟异常'}})
        if (key === 'notifications') {
          lists++
          if (lists === 1 || mode === 'rejected') return fail(401)
          data = {items:[],pagination:{total:0,has_more:false},unread_total:0}
        }
        if (key === 'auth/refresh') {
          refreshes++
          if (mode === 'expired') return fail(401)
          if (mode === 'offline') return fail(503)
          data = {access_token:'new-fixture',refresh_token:'next-fixture',expires_in:600,user:{id:'demo',phone_bound:true}}
        }
        return route.fulfill({json:{code:0,data}})
      })
      await page.goto('http://127.0.0.1:5173/#/pages/notifications/index?category=task')
      if (mode === 'expired' || mode === 'rejected') {
        await page.waitForURL('**/pages/login/index?**',{timeout:6000})
        assert.ok(decodeURIComponent(decodeURIComponent(page.url())).includes('returnUrl=/pages/notifications/index?category=task'))
      } else {
        if (mode === 'offline') await page.getByText('暂时无法更新登录状态，请重试').first().waitFor({timeout:6000})
        else await page.waitForTimeout(1400)
        assert.ok(page.url().includes('#/pages/notifications/'))
      }
      assert.equal(refreshes,1)
      assert.equal(lists,['renew','rejected'].includes(mode)?2:1)
      console.log(mode,'OK')
      await page.close()
    }
  } finally { await browser.close() }
}
main().catch(e=>{console.error(e);process.exitCode=1})
