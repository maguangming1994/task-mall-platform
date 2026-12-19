const assert = require('node:assert/strict')
async function login(page,phone='13800000001') {
  const target='/pages/notifications/index?category=task'
  await page.goto('http://127.0.0.1:5173/#/pages/login/index?returnUrl='+encodeURIComponent(target))
  await page.locator('input').first().fill(phone)
  await page.locator('.agree-dot').click()
  const request=page.waitForResponse(r=>r.url().includes('/auth/phone/verification-codes'))
  await page.locator('.code-button').click()
  assert.equal((await request).status(),202)
  await page.locator('input').nth(1).waitFor({state:'detached'})
  const hint=await page.locator('.dev-tip').innerText()
  await page.locator('input').last().fill(hint.match(/\d{6}/)[0])
  const result=page.waitForResponse(r=>r.url().endsWith('/auth/phone/login'))
  await page.locator('.btn-phone-submit').click()
  return result
}

async function verifyConsent(page,updated,phone){
  const result=await login(page,phone)
  if(result.status()!==200) console.log('login',result.status(),(await result.json()).code)
  assert.equal(result.status(),200)
  const checks=page.locator('.consent-row')
  await checks.first().waitFor()
  const count=await checks.count()
  if(updated){
    assert.equal(count,1)
    assert.ok((await checks.first().innerText()).includes('D01新版'))
  }
  const button=page.locator('.accept-button')
  assert.ok(await button.evaluate(el=>el.hasAttribute('disabled') || el.getAttribute('aria-disabled')==='true'))
  for(let i=0;i<count;i++) await checks.nth(i).click()
  const list=page.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/notifications')
  await button.click()
  assert.equal((await list).status(),200)
  await page.waitForURL('**/pages/notifications/index?category=task')
  console.log('consent',updated?'updated':'initial',count,'return OK')
  if (!phone) await page.close()
}

module.exports={login,verifyConsent}
