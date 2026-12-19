const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b16' : process.env.C14_SHOTS ? 'c14-b16' : 'b16')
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
    let fetches=0
    const api='http://127.0.0.1:8000/api/v1/'
    const read=async key=>(await (await fetch(api+key)).json()).data
    const mat=(await read('materials')).items[0],course=(await read('courses')).items[0]
    const flags={module_material:true,module_material_post:true,module_material_request:true,module_course:true,module_course_package:true}
    const date=new Date().toISOString()
    const fixtures={'client-capabilities':{feature_flags:flags},'my-material-fetches':{items:[{id:mat.id,material:mat,fetched_at:date}]},'my-materials':{items:[{...mat,status:'pending'}]},'course-enrollments':{items:[{id:'e',status:'learning',course,progress:35,created_at:date}]}}
    await page.route('**/api/v1/**',async route=>{
      const key=route.request().url().split('/api/v1/')[1]
      const name=key.split('?')[0]
      if(page.url().includes('t=16')&&name==='courses') return route.fulfill({json:{code:0,data:{items:[{...course,cover:'/static/study-ui/hero-course.png'}],pagination:{total:1}}}})
      if(name.endsWith('/fetch')){
        fetches++
        await new Promise(resolve=>setTimeout(resolve,400))
        return route.fulfill({json:{code:0,data:{share_url:'https://example.invalid/mock',quota:{total_remaining:0}}}})
      }
      if(name==='materials/meta'&&page.url().includes('t=12'))return route.fulfill({json:{code:0,data:{quota:{total_remaining:0}}}})
      if(/^(materials|courses|course-catalog)(\/|$)/.test(name)&&route.request().method()==='GET'){
        const res=await fetch(api+key)
        return route.fulfill({status:res.status,json:await res.json()})
      }
      if(name==='course-packages'&&page.url().includes('t=9')) await new Promise(resolve=>setTimeout(resolve,2400))
      const data={items:[],pages:{},pagination:{total:1},...fixtures[name]}
      return route.fulfill({json:{code:0,data}})
    })
    const routes=['pages/material/index','pages/material-detail/index?id='+mat.id,'pages/material-fetches/index','pages/material-post/index','pages/material-post/index?tab=mine','pages/material-request/index','pages-course/index','pages-course/detail?id='+course.id,'pages-course/catalog','pages-course/packages','pages-course/packages','pages-course/my']
    routes.push(routes[1],routes[1],routes[2],routes[11],routes[6])
    for(const [i,r] of routes.entries()){
      if(i===13)await page.addInitScript(()=>{if(location.search==='?t=13')localStorage.removeItem('task_mall_auth')})
      if(i===14){fixtures['my-material-fetches'].items=[];fixtures['course-enrollments'].items=[]}
      await page.goto(base+'?t='+i+'#/'+r)
      await page.waitForTimeout(1050)
      const body=await page.locator('body').innerText()
      const expected=[mat.title,'额度暂不可用',mat.title,'智能解析','审核中','具体要求',course.title,course.title,'课程目录','加载中','暂无课程包','35%','今日额度已用完','登录后查看额度','还没有获取记录','还没有课程',course.title][i]
      assert.ok(body.includes(expected),expected+' '+body.slice(0,90))
      if(i===16)await page.waitForFunction(()=>document.querySelector('.ci-cover-img img')?.naturalWidth>0)
      await shot(String(i+1).padStart(2,'0'))
      if(i===1){
        await page.locator('.md-action-btn').dblclick()
        await page.getByText(/example.invalid/).first().waitFor()
        assert.equal(fetches,1)
      }
      assert.doesNotMatch(body,/NaN|undefined/)
    }
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
