const { chromium } = require('playwright')
const frames = require('../reports/latest-design-comparison/frames.json')
const assert = require('node:assert/strict')

async function main() {
  const browser = await chromium.launch()
  try {
    const page = await browser.newPage({viewport:{width:390,height:844}})
    const statuses = []
    let errors = 0
    page.on('pageerror',()=>errors++)
    page.on('response',r=>{
      const {pathname} = new URL(r.url())
      if(pathname.startsWith('/api/v1/')) statuses.push(r.request().resourceType()+'-'+pathname.split('/')[3]+'='+r.status())
    })
    const key = process.argv[2]
    const route = frames[key].route
    await page.goto('http://127.0.0.1:5173/#/'+route,{timeout:15000})
    await page.waitForTimeout(2500)
    if(key==='market-1' && await page.locator('.mk-card').count()){
      const [detail] = await Promise.all([
        page.waitForResponse(r=>/second-hand\/items\/[^/]+$/.test(new URL(r.url()).pathname),{timeout:12000}),
        page.locator('.mk-card').first().click({timeout:5000}),
      ])
      assert.equal(detail.status(),200)
      await page.waitForTimeout(500)
    }
    const end = new URL(page.url()).hash.split('?')[0].slice(2)
    const visible = !!(await page.locator('body').innerText()).trim()
    console.log([key,end,visible?'有正文':'空白','JS异常'+errors,...new Set(statuses)].join(' '))
    assert.ok(visible && !errors && statuses.length && !statuses.some(s=>/=5\d\d$/.test(s)))
  } finally {await browser.close()}
}
main().catch(error=>{console.error(error.name);process.exitCode=1})
