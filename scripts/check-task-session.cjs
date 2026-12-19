const { chromium } = require('playwright')
const assert = require('node:assert/strict')

async function main() {
  const browser = await chromium.launch()
  try {
    for (const expired of [true, false]) {
      const p = await browser.newPage()
      const errors = []
      p.on('pageerror', e => errors.push(e.message))
      await p.addInitScript(expired => {
        localStorage.setItem('task_mall_auth', JSON.stringify({ type: 'object', data: {
          user: { id: 'demo', phone_bound: true }, accessToken: 'fixture', refreshToken: 'fixture',
          expiresAt: Date.now() + (expired ? -1 : 900000),
        }}))
      }, expired)
      let refreshes = 0
      const calls = { 'me/talent/center': 0, notifications: 0 }
      await p.route('**/api/v1/**', async route => {
        const path = new URL(route.request().url()).pathname.split('/api/v1/')[1]
        let data = { items: [], pagination: { total: 0 } }
        if (path === 'client-capabilities') data = { feature_flags: { module_tasks: true, module_talent: true } }
        if (path === 'auth/refresh') {
          refreshes++
          await new Promise(resolve => setTimeout(resolve, 200))
          data = { user: { id: 'demo', phone_bound: true }, access_token: 'renewed', refresh_token: 'next', expires_in: 900 }
        }
        if (Object.hasOwn(calls, path)) {
          calls[path]++
          if (route.request().headers().authorization !== 'Bearer renewed') {
            return route.fulfill({ status: 401, json: { code: 'TEST', message: 'Expired' } })
          }
          if (path === 'notifications') data.unread_total = 0
        }
        return route.fulfill({ json: { code: 'OK', data } })
      })
      const done = Object.keys(calls).map(key => p.waitForResponse(r =>
        new URL(r.url()).pathname.endsWith('/' + key) && r.status() === 200, { timeout: 10000 }))
      await p.goto('http://127.0.0.1:5173/#/pages/tasks/index')
      await Promise.all(done)
      await p.locator('.page-head-title').waitFor()
      assert.equal(refreshes, 1)
      assert.deepEqual(Object.values(calls), expired ? [1, 1] : [2, 2])
      assert.deepEqual(errors, [])
      console.log(expired ? 'expired before entry' : 'parallel 401', calls, 'one refresh OK')
      await p.close()
    }
  } finally { await browser.close() }
}
main().catch(e => { console.error(e.message); process.exitCode = 1 })
