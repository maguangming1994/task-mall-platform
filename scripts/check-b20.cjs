const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const outDir = path.join(__dirname, '..', 'reports', process.env.C12_SHOTS==='1' ? 'c12/b20' : 'b20')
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
      assert.doesNotMatch(await page.locator("body").innerText(),/undefined|NaN/)
    await require('./capture-with-source.cjs')(page,path.join(outDir,key+'.png'))
      assert.deepEqual(errors,[])
    }
    const circle={id:'demo',name:'校园读书会',description:'一起分享读书笔记',role:'member',my_role:'member',category:'study',access_mode:'public',member_count:12,post_count:1,joined_by_me:true}
    await page.addInitScript(c=>localStorage.setItem('task_mall_active_circle',JSON.stringify({type:'object',data:location.search.includes('owner')?{...c,role:'owner',my_role:'owner'}:c})),circle)
    const post={circle,id:'post',title:'本周阅读分享',content:'分享你最喜欢的一本书',author:{id:'2',nickname:'小林'},created_at:new Date().toISOString(),images:[],comment_count:0,like_count:0}
    const searches=[], writes=[]
    let empty=true
    await page.route('**/api/v1/**',route=>{
      const url=new URL(route.request().url()),key=url.pathname.split('/').pop()
      if(key==='circles')searches.push(url.search)
      if(route.request().method()==='POST') writes.push([url.pathname,route.request().postDataJSON()])
      const owner=route.request().frame().url().includes('owner')
      const pagination={has_more:false,total:1}
      const course={lesson_count:1,intro:'学习如何做读书笔记',id:'book',title:'阅读方法入门',description:'学习如何做读书笔记',chapters:[{id:1,title:'第一章',lessons:[{id:1,title:'阅读笔记',duration_seconds:60,type:'text',content:'记录重点'}]}]}
      const material={view_count:24,fetch_count:3,file_type:'pdf',netdisk_label:'百度网盘',id:'notes',title:'读书笔记模板',description:'记录读书心得',uploader:post.author}
      const fixtures={book:{course},outline:{course},notes:{material},courses:{pagination,items:[course]},materials:{pagination,items:[material]},post:{...post,can_delete:owner},'client-capabilities':{feature_flags:{module_circle:true,module_community:true,module_tasks:true}},DEMO1234:circle,demo:circle,home:{circle,locked:false,is_member:true,my_role:owner?'owner':'member',recent_posts:[post],recent_tasks:[],member_preview:[]},checkin:{today_checked:false,streak_days:3,total_days:7,reward_points:5,content_min_length:1,content_max_length:500,max_images:3,recent:[]}}
      const data=route.request().method()==="POST"?{...post,status:"published",reward_points:5}:fixtures[key]??{items:key==='circles'&&!empty?[circle]:key==='posts'?[post]:[],pages:{},categories:[],sections:[],pagination:{total:1,has_more:false}}
      return route.fulfill({json:{code:0,data}})
    })
    const go=async(r,n)=>{
      await page.goto(base+'?t='+n+'#/'+r)
      await page.waitForTimeout(1050)
      console.log(n,(await page.locator('body').innerText()).slice(0,55),errors)
      await shot(n)
    }
    await go('pages/circles/index','01')
    await page.locator('.cu-empty-title').waitFor()
    empty=false
    const search=page.locator('.cu-search-input input')
    await search.fill('读书')
    await search.press('Enter')
    await page.waitForTimeout(500)
    await page.locator('.expanded .filter-chip.selected').waitFor()
    await page.locator('.cu-circle').first().waitFor()
    await shot('03')
    await page.locator('.filter-chip').nth(1).click()
    await page.locator('.cu-pill').first().click()
    await page.locator('.code-card').waitFor()
    await page.waitForFunction(()=>document.querySelector('.cu-search-input input')?.value==='')
    assert.ok(searches.some(q=>decodeURIComponent(q).includes('读书')))
    await page.locator('.code-input input').fill('DEMO1234')
    await page.locator('.code-btn').click()
    await page.locator('.result-btn').waitFor()
    await shot('02')
    await go('pages-circle/home/index','04')
    await go('pages-circle/posts/index','05')
    await go('pages-circle/compose/index','06')
    await page.locator('textarea').first().fill('阅读心得')
    await page.locator('textarea').last().fill(post.content)
    await page.locator('.submit-btn').click()
    await page.waitForTimeout(1500)
    console.log(writes.map(w=>w[0]))
    assert.ok(writes.some(([,body])=>body.circle_id==='demo'&&body.content===post.content))
    await go('pages-circle/post-detail/index?id=post','07')
    await page.locator('.comment-input input').fill('一起交流')
    await shot('08')
    await page.locator('.comment-send').click()
    await page.waitForTimeout(500)
    assert.ok(writes.some(([url,b])=>url.endsWith('/comments')&&b.content==='一起交流'))
    await page.locator('.post-menu').click()
    await shot('09-member')
    assert.doesNotMatch(await page.locator('body').innerText(),/置顶|删除动态/)
    await go('pages-circle/post-detail/index?id=post','09-owner')
    await page.locator('.post-menu').click()
    await shot('09')
    assert.match(await page.locator('body').innerText(),/置顶[\s\S]*设为精华[\s\S]*删除动态/)
    const circlePage=(name,n)=>go('pages-circle/'+name,n)
    await circlePage('tasks/index','10')
    await circlePage('checkin/index','11')
    await page.locator('textarea').first().fill(post.content)
    await page.locator('.submit-btn').click()
    await page.locator('.success-card').waitFor()
    await shot('12')
    await circlePage('courses/index','13')
    await circlePage('course-detail/index?id=book','14')
    await circlePage('course-learn/index?course=book&enrollment=reading','15')
    await circlePage('materials/index','16')
    await circlePage('material-detail/index?id=notes','17')
    await circlePage('material-post/index','18')
    const inputs=page.locator('input')
    await inputs.first().fill('阅读笔记模板')
    await page.locator('textarea').first().fill('分享一份方便整理读书心得的模板')
    await inputs.nth(1).fill('https://pan.baidu.com/s/demo')
    await page.locator('.mp-agree').click()
    await page.locator('.mp-submit.ready').click()
    await page.waitForTimeout(500)
    assert.ok(writes.some(([,b])=>b.title==='阅读笔记模板'))
  } finally {await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
