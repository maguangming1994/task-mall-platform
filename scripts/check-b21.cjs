const {chromium}=require('playwright')
const assert=require('node:assert/strict')
const fs=require('fs')
async function main(){
 const browser=await chromium.launch()
 try{
 const page=await browser.newPage({viewport:{width:390,height:844}})
 const errors=[]
 page.on('pageerror',e=>errors.push(e.message))
 page.setDefaultTimeout(3500)
 const dir=process.env.C12_SHOTS==='1'?'reports/c12/b21/':'reports/b21/'
 fs.mkdirSync(dir,{recursive:true})
 await page.addInitScript(()=>{
 const role=location.search.includes('member')?'member':'owner'
 const save=(key,data)=>localStorage.setItem('task_mall_'+key,JSON.stringify({type:'object',data}))
 save('auth',{accessToken:'mock',refreshToken:'mock',expiresAt:Date.now()+3600000,user:{id:'1',nickname:'小陈',phone_bound:true}})
 save('active_circle',{id:'demo',name:'校园读书会',role,my_role:role,member_count:12})
 })
 const flags={module_circle:true,module_community:true,module_exam:true,module_tasks:true}
 const pagination={page:1,total:1,has_more:false,page_size:20}
 const person={id:'2',user_id:'2',nickname:'小林',role:'member',joined_at:new Date().toISOString()}
 const paper={title:'阅读基础测验',pass_score:60,total_score:100,duration_minutes:10,question_count:1,max_attempts:3}
 const q={id:'q',type:'single',stem:'以下哪项适合记录阅读心得？',options:[{key:'A',text:'读书笔记'},{key:'B',text:'购物清单'}],score:100}
 let role
 await page.route('**/api/v1/**',route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const circle={id:'demo',name:'校园读书会',role,my_role:role,member_count:12,joined_by_me:true,access_mode:'public',description:'分享读书心得'}
 const data={
 'client-capabilities':{feature_flags:flags},
 requirements:{items:[{id:'1',...paper,paper,status:'not_started',attempts_left:3,learning:{total:0,completed:0,required:false}}]},
 taking:{attempt_id:'taking',status:'in_progress',paper,questions:[q],expires_at:new Date(Date.now()+600000).toISOString()},
 done:{attempt_id:'done',status:'passed',passed:true,score:100,pass_score:60,earned_points:100,total_points:100,detail:[{...q,question_id:'q',correct:true,picked:'A',answer:['A'],earned:100}]},
 demo:circle,home:{circle,my_role:role,is_member:true,member_preview:[person],recent_tasks:[],recent_posts:[]},
 'notification-preferences':{circle_alerts:{}},manage:{code:{join_code:'BOOK2026',max_uses:null,used_count:2},circle,my_role:role,stats:{member_count:12,post_count:3,task_count:2,course_count:1},members:[person],member_pagination:pagination},
 members:{items:[person],pagination},announcements:{items:[{id:'a',content:'周末读书会请准时参加。',publisher:person,created_at:person.joined_at}],pagination},
 'announcement-reads':{total:12,items:[person],read_count:1,unread_count:11,pagination},
 }[key]
 if(!data)console.log('?',key)
 return route.fulfill({json:{code:0,data:data??{items:[],pagination}}})
 })
 const shot=async n=>{
 await page.waitForTimeout(350)
 const t=await page.locator('body').innerText()
 console.log(n,t.replaceAll('\n',' ').slice(0,65),errors)
 await require('./capture-with-source.cjs')(page,dir+n+'.png')
 assert.ok(t.trim(),String(n))
 assert.doesNotMatch(t,/undefined|NaN|暂未取得|加载失败/)
 return t
 }
 const go=async (n,r,member=false)=>{
 role=member?'member':'owner'
 await page.goto('http://127.0.0.1:5173/?t='+n+role+'#/'+(r.includes('/')?r:'pages-circle/'+r+'/index'))
 await page.waitForTimeout(900)
 return shot(n)
 }
 await go(19,'pages-exam/index?from=circle')
 await go(20,'pages-exam/exam?from=circle&attempt=taking')
 await go(21,'pages-exam/result?from=circle&attempt=done')
 await go(22,'announcements')
 await page.getByText(/查看已读/).first().click({timeout:1000})
 await shot(23)
 await go(24,'pages-circle/mine/index?section=publish')
 await go(25,'members')
 await go(26,'pages-circle/mine/index?section=members')
 await page.locator('.member-action').first().click({timeout:1000})
 assert.match(await shot(27),/移出圈子/)
 assert.match(await go(28,'mine'),/圈主工作台/)
 await go(29,'settings')
 assert.match(await go(30,'invite'),/BOOK2026|复制口令/)
 await go(31,'pages/notifications/index?category=circle')
 await page.locator('.open-alerts').click({timeout:1000})
 await shot(32)
 assert.doesNotMatch(await go(33,'mine',true),/圈主工作台|成员管理/)
 assert.deepEqual(errors,[])
 }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})