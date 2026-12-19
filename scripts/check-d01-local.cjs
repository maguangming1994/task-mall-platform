const { chromium } = require('playwright')
const { spawn, execFileSync } = require('node:child_process')
const path = require('node:path')
const assert = require('node:assert/strict')
const { once } = require('node:events')
const net = require('node:net')
const api = path.resolve(__dirname,'../apps/api')
const env = {...process.env, AUTH_ACCESS_TTL_SECONDS:'8'}
const options = {cwd:api, windowsHide:true,env}

async function main() {
  // Check the effective settings, including any database override, before requesting a code.
  const guard = String.raw`
    require 'vendor/autoload.php';
    $app=require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!$app->environment('local') || config('database.default') !== 'pgsql'
      || config('database.connections.pgsql.host') !== '127.0.0.1'
      || config('auth_tokens.access_ttl_seconds') !== 8
      || $app->make(App\Modules\Auth\Services\SmsProviderSettingsService::class)->effective()['driver'] !== 'log') exit(1);
  `
  execFileSync('php',['-r',guard],{...options,stdio:'ignore'})
  const socket = net.createServer().listen(0,'127.0.0.1')
  await once(socket,'listening')
  const port=socket.address().port
  socket.close()
  await once(socket,'close')
  const server=spawn('php',['-S','127.0.0.1:'+port,'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
    {...options,cwd:path.join(api,'public'),stdio:'ignore'})
  let browser
  try {
    browser=await chromium.launch()
    const page=await browser.newPage({viewport:{width:390,height:844}})
    page.setDefaultTimeout(15000)
    const base='http://127.0.0.1:5173/'
    await page.route(base+'api/v1/**',route=>{
      const url=new URL(route.request().url())
      url.port=String(port)
      return route.continue({url:url.href})
    })
    const events=[]
    page.on('response',r=>{
      const name=new URL(r.url()).pathname.slice(8)
      if(['auth/refresh','notifications','auth/phone/login','me/legal-consents','notification-preferences'].includes(name)){
        events.push(name+'='+r.status())
        console.log(events.at(-1))
      }
    })
    const waitFor = name => page.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/'+name)
    await page.goto(base+'#/pages/login/index?returnUrl=%2Fpages%2Fnotifications%2Findex')
    await page.locator('input').first().fill('13800000001')
    await page.locator('.agree-dot').click()
    const request=page.waitForResponse(r=>r.url().includes('/auth/phone/'))
    await page.locator('.code-button').click()
    assert.equal((await request).status(),202)
    await page.locator('input').nth(1).waitFor({state:'detached'})
    const hint=await page.locator('.dev-tip').innerText()
    await page.locator('input').last().fill(hint.match(/\d{6}/)[0])
    const first=waitFor('notifications')
    await page.locator('.btn-phone-submit').click()
    assert.equal((await first).status(),200)
    await page.waitForTimeout(9200)
    const start=events.length
    const refreshed=waitFor('auth/refresh')
    const retry=page.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/notifications' && r.status()===200)
    await page.locator('.unread-filter').first().click()
    assert.equal((await refreshed).status(),200)
    await retry
    assert.deepEqual(events.slice(start).filter(e=>e.startsWith('notifications=')),['notifications=401','notifications=200'])
    assert.equal(events.slice(start).filter(e=>e.startsWith('auth/refresh=')).length,1)
    assert.ok(page.url().includes('#/pages/notifications/index'))
    console.log('D01 local expiry PASS')
  } finally {
    await browser?.close()
    server.kill()
  }
}
main().catch(error=>{console.error(error.name, error.message.split('\n')[0].slice(0,90));process.exitCode=1})
