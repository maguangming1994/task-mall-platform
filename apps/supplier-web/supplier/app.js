const root=document.querySelector('#app')
const roles={owner:'负责人',warehouse:'仓库',operations:'运营',finance:'财务',review:'审核',support:'客服'}
const services={goods:'实物供货',virtual:'虚拟商品',task:'推广任务',talent:'达人合作',local:'本地生活',dealer:'经销供货',api:'接口供应',custom:'其他业务'}
const states={pending:'待审核',returned:'需补充资料',active:'已通过',suspended:'已停用'}
const events={joined:'员工加入',applied:'提交入驻申请',invite:'生成员工邀请',approve:'入驻获批',return:'资料退回',disabled:'停用员工',offered:'提报商品',offer_approve:'商品审核通过',offer_return:'商品退回',restore:'恢复合作',suspend:'暂停合作',resubmitted:'重新提交申请'}
const esc=s=>String(s??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;')
const key='supplier.workspace.v1'
events.proof_opened='打开任务凭证'
let token=sessionStorage.getItem(key),state,noticeTimer,requestNo=0,invite=''
const page=()=>location.hash.slice(1)||'home'
function notify(text){
 const el=document.querySelector('#notice')
 el.textContent=text
 clearTimeout(noticeTimer)
 noticeTimer=setTimeout(()=>el.textContent='',4500)
}
function clear(){
 requestNo++;sessionStorage.removeItem(key);token='';state=null;invite=''
 history.replaceState(null,'',location.pathname)
 render()
}
async function api(path,body){
 const previous=token
 const response=await fetch('/api/v1/supplier/'+path,{method:body?'POST':'GET',cache:'no-store',credentials:'omit',headers:{'Accept':'application/json','Content-Type':'application/json',...(token?{Authorization:'Bearer '+token}:{})},body:body?JSON.stringify(body):undefined})
 const json=await response.json().catch(()=>null)
 if(!response.ok||json?.code!=='OK'){
   if(previous&&previous===token&&response.status===401)clear()
   throw Error(json?.message||'请求未完成，请检查接口或稍后重试')
 }
 return json.data
}
async function refresh(){
 const n=++requestNo
 try{
   const data=await api('workspace')
   if(data.organization.status==='active'&&['owner','operations'].includes(data.role)&&data.organization.services.some(k=>['task','talent'].includes(k))){
     data.projects=(await api('tasks')).items
   }
   if(data.organization.status==='active'&&['owner','review'].includes(data.role)&&data.organization.services.some(k=>['task','talent'].includes(k))){
     data.proofs=(await api('proofs')).items
   }
   if(data.organization.status==='active'&&data.role!=='review'&&data.organization.services.some(k=>['goods','virtual','local','dealer'].includes(k))){
     data.orders=(await api('purchases')).items
     if(['owner','finance'].includes(data.role)){data.ledger=await api('ledger');data.statements=(await api('statements')).items}
   }
   if(n===requestNo){state=data;render()}
 }catch(e){if(n===requestNo){state=null;render()}notify(e.message)}
}
const thumbnail=o=>o.image_url?'<img referrerpolicy="no-referrer" loading="lazy" width="62" height="62" style="object-fit:cover;border-radius:10px" src="'+esc(o.image_url)+'" alt="商品图">':''
const input=(label,name,type='text',attrs='',value='')=>'<label>'+label+'<input required name="'+name+'" type="'+type+'" '+attrs+' value="'+esc(value)+'"></label>'
const button=(label,action)=>'<button type="button" data-action="'+action+'">'+label+'</button>'
const submit=text=>'<button class="primary">'+text+'</button>'
const card=(title,body)=>'<section class="card stack"><h2>'+title+'</h2>'+body+'</section>'
const tag=status=>'<span class="tag '+status+'">'+esc(states[status])+'</span>'
function profile(org={}){
 return '<label>主体类型<select name="kind"><option value="company">企业</option><option value="personal" '+(org.kind==='personal'?'selected':'')+'>个人</option></select></label>'+
 input('主体全称','name','text','maxlength="100"',org.name)+
 input('统一社会信用代码 / 个人证件号','identity','text','pattern="[a-zA-Z0-9\\-]{6,32}" autocomplete="off"')+
 input('联系人及联系方式','contact','text','minlength="5" maxlength="100"')+
 '<div>申请业务（可多选）<div class="picks">'+Object.entries(services).map(([k,v])=>'<label><input name="services" type="checkbox" value="'+k+'" '+(org.services?.includes(k)?'checked':'')+'>'+v+'</label>').join('')+'</div></div>'
}
function access(){
 const apply=page()==='apply',join=page()==='join',login=!apply&&!join
 return '<section class="access"><div class="cover"><div>校圈供应链　/　合作伙伴中心<h1>供应商工作台</h1><p>跟进入驻进度，管理团队和供货资料。</p><div class="vendor-features"><span>采购履约</span><span>任务协作</span><span>财务对账</span></div></div><small>供应商独立入口</small></div><div class="card stack"><h1>'+
 (apply?'申请成为供应商':join?'加入已有企业':'登录供应商工作台')+'</h1><p>'+(apply?'提交后由平台审核，使用本次账号查询进度。':join?'填写员工邀请码和自己的账号。已有账号请使用原密码。':'请使用供应商账号登录。')+'</p>'+
 '<form data-kind="'+(login?'login':'register')+'">'+input('登录账号','login','text','autocomplete="username" minlength="4" maxlength="48" placeholder="4–48 位字母、数字、点、横线或下划线"')+
 input('密码','password','password','autocomplete="'+(login||join?'current-password':'new-password')+'" minlength="12" maxlength="72" placeholder="至少 12 位"')+
 (apply?profile()+'<label>招商邀请码（选填）<input name="invite" maxlength="32"></label>':join?input('员工邀请码','invite','text','minlength="32" maxlength="32"'):'')+
 submit(login?'登录':join?'加入企业':'提交入驻申请')+'</form><div class="row">'+(login?'<a href="#apply">申请入驻</a><a href="#join">员工加入</a>':'<a href="#login">返回登录</a>')+'</div></div></section>'
}
function workspace(){
 const o=state.organization,owner=state.role==='owner'
 const banner='<div class="banner line"><div><h1>'+esc(o.name)+'</h1><small>'+esc(o.code)+'　·　'+roles[state.role]+'</small></div>'+tag(o.status)+'</div>'
 if(o.status!=='active')return banner+card('入驻进度','<p>'+esc(o.reason||'申请已提交，平台审核后将在此更新。')+'</p>'+(o.status==='returned'&&owner?'<form data-kind="resubmit">'+profile(o)+submit('重新提交')+'</form>':''))
 const tabs={home:'工作总览'}
 if(state.offers&&o.services.some(k=>['goods','virtual','local','dealer'].includes(k)))tabs.goods='供货商品'
 if(state.orders)tabs.orders='履约与售后'
 if(state.ledger)tabs.ledger='财务与结算'
 if(state.proofs)tabs.proofs='凭证初审'
 if(state.projects)tabs.projects='任务与转包'
 if(tabs.goods&&['owner','operations'].includes(state.role))tabs.marketing='商城与营销'
 if(owner)tabs.team='员工管理'
 const current=Object.hasOwn(tabs,page())?page():'home'
 let body=''
 if(current==='home'){
   const summary='<div class="picks">'+o.services.map(k=>'<span class="tag">'+services[k]+'</span>').join('')+'</div>'+
   (tabs.goods?'<a class="line item" href="#goods">待审核商品 <b>'+state.offers.filter(t=>t.status==='pending').length+' ›</b></a>':'')+
   (owner?'<a class="line item" href="#team">在职成员 <b>'+state.members.filter(t=>t.enabled).length+' ›</b></a>':'')+'<p>当前只展示本组织已接入且岗位有权使用的功能。</p>'
   const links=[
     ['orders','待发货',state.orders?.filter(t=>t.status==='accepted').length],
     ['projects','待审核项目',state.projects?.filter(t=>t.status==='pending_review').length],
     ['proofs','待初审凭证',state.proofs?.length],
     ['ledger','待开票',state.statements?.filter(t=>t.status==='issued').length]
   ].filter(([key])=>tabs[key])
   body=(links.length?'<div class="overview">'+links.map(([key,label,n])=>'<a href="#'+key+'"><div>'+label+'<b>'+n+'</b></div></a>').join('')+'</div>':'')+'<div class="grid">'+card('合作业务',summary)+card(owner?'最近操作':'我的权限',owner?'<div>'+state.events.map(e=>'<div class="line item"><span>'+esc(events[e.action]||e.action)+'</span><small>'+esc(e.created_at)+'</small></div>').join('')+'</div>':'<p>'+roles[state.role]+' · 请联系企业负责人调整权限。</p>')+'</div>'
 }else if(current==='orders'){
   const status={disputed:'待裁决',retained:'退货驳回',placed:'待接单',accepted:'待发货',shipped:'待收货',received:'待对账',confirmed:'待复核',verified:'已复核',returning:'退货中',returned:'已退货',cancelled:'已取消'}
   const steps={placed:['accept','确认接单','operations','warehouse'],accepted:['ship','确认发货','warehouse'],received:['confirm','确认对账','finance'],returning:['restock','确认退货入库','warehouse']}
   body=card('履约与售后','<div class="overview">'+[['待接单','placed'],['待发货','accepted'],['退货中','returning'],['待裁决','disputed']].map(([name,key])=>'<div>'+name+'<b>'+state.orders.filter(o=>o.status===key).length+'</b></div>').join('')+'</div>'+state.orders.map(o=>{
     const step=steps[o.status]
     const form=step&&(owner||step.slice(2).includes(state.role))?'<form data-kind="purchases/'+esc(o.public_id)+'"><input type="hidden" name="action" value="'+step[0]+'">'+(step[0]==='ship'?input('物流单号','tracking','text','maxlength="100"'):'')+submit(step[1])+'</form>':''
     return '<section class="item" style="overflow-wrap:anywhere"><div class="line"><b>'+esc(o.reference)+'</b><span class="tag">'+status[o.status]+'</span></div><div class="purchase-product">'+thumbnail(o)+'<div><b>'+esc(o.product_name||'采购商品')+'</b><p>'+esc(o.sku)+' × '+o.quantity+(o.return_units?' · 退货 '+o.return_units+' 件':'')+(o.cost_cents?' · ¥'+(o.cost_cents*o.quantity/100).toFixed(2):'')+'</p></div></div><p>'+esc(o.tracking||'')+' '+esc(o.return_reason||'')+' '+esc(o.dispute||'')+' '+esc(o.resolution||'')+'</p>'+form+(o.status==='returning'&&!o.resolution&&(owner||state.role==='support')?'<form data-kind="purchases/'+esc(o.public_id)+'"><input type="hidden" name="action" value="dispute">'+input('异议理由','dispute','text','maxlength="300"')+submit('提交异议')+'</form>':'')+'</section>'
   }).join('')||'<p>暂无采购单。</p>')
 }else if(current==='marketing'){
   const active=state.offers.filter(item=>item.status==='active')
   const available=active.filter(item=>item.stock>0)
   body='<div class="campaign"><small>商品推广</small><h2>准备本期推广商品</h2><p>已审核 '+active.length+' 款　·　有库存 '+available.length+' 款</p></div>'+
    '<div class="campaign-links"><a href="#goods"><b>供货商品</b><small>核对库存和上架准备　›</small></a>'+(tabs.projects?'<a href="#projects"><b>推广任务</b><small>提报任务与查看项目进度　›</small></a>':'')+'</div>'+
    card('选品清单','<p>仅显示审核通过的供货商品。复制商品名称与编号后，可用于提报推广任务。上架和活动发布由平台审核。</p>'+
     (active.map(item=>'<section class="item line">'+thumbnail(item)+'<div><b>'+esc(item.name)+'</b><p>'+esc(item.sku)+' · 申报库存 '+item.stock+'</p></div>'+
      (item.stock>0?'<button type="button" data-action="copy-product" data-copy="'+esc(item.name+' · '+item.sku)+'">复制商品信息</button>':'<span class="tag">待补货</span>')+'</section>').join('')||'<p>暂无审核通过的商品</p>')+
     '')
 }else if(current==='ledger'){
   const l=state.ledger,money=n=>'¥'+(n/100).toFixed(2)
   body=card('财务与结算','<div class="overview"><div>净额<b>'+money(l.net_cents)+'</b></div><div>其中争议<b>'+money(l.disputed_cents)+'</b></div><div>已复核<b>'+money(l.verified_cents)+'</b></div></div><small>仅供核对，不代表已付款。</small>'+l.items.map(i=>'<div class="line item"><span>'+esc(i.reference)+' · '+({receive:'收货',restock:'退货冲正',split_out:'拆单转出',split_in:'拆单转入'}[i.kind])+'</span><b>'+money(i.amount_cents)+'</b></div>').join(''))
   if(state.statements.length)body+=card('结算单',state.statements.map(s=>'<div class="item" style="overflow-wrap:anywhere"><b>'+esc(s.reference)+' · '+money(s.amount_cents-s.credit_cents)+' · 保证金余额 '+money(s.deposit_balance_cents)+'</b><p>合同 '+esc(s.contract)+' · 到期 '+esc(s.due_on)+'</p><p>'+({voided:'已冲销',refund_due:'待退款',refunded:'已退款',issued:'待登记发票',invoiced:'已登记发票',processing:'处理中',failed:'失败',paid:'已登记付款'})[s.status]+' '+esc(s.invoice||'')+(s.receipt?'<br>付款回执 '+esc(s.receipt):'')+(s.refund_receipt?'<br>退款回执 '+esc(s.refund_receipt):'')+'</p>'+(s.status==='issued'?'<form data-kind="statements/'+esc(s.public_id)+'">'+input('发票编号','invoice','text','maxlength="80"')+submit('登记发票')+'</form>':'')+'</div>').join(''))
 }else if(current==='proofs'){
   const rows=state.proofs.map(p=>'<section class="item"><b>'+esc(p.title)+'</b><p>第 '+p.number+' 次提交 · 附件 '+p.files+' 份</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">'+esc(p.text||'无文字说明')+'</p>'+
     Array.from({length:p.files},(_,i)=>button('查看附件 '+(i+1),'proofs/'+esc(p.id)+'/files/'+(i+1))).join('')+
     '<form data-kind="proofs/'+esc(p.id)+'"><label>初审结论<select required name="decision"><option value="">请选择</option><option value="approve">通过</option><option value="reject">建议退回</option></select></label>'+
     input('初审意见','note','text','maxlength="500"')+submit('提交初审')+'</form></section>').join('')
   body=card('凭证初审','<p>仅可查看本企业待初审的凭证。提交后由平台终审，附件入口随即关闭。</p>'+(rows||'<p>暂无待初审凭证。</p>'))
 }else if(current==='projects'){
   const statuses={linked:'已关联',approved:'已通过',pending_review:'待审核',returned:'已退回',withdrawn:'已撤回'}
   const modes='<label>凭证审核<select required name="review_mode"><option value="">请选择审核流程</option><option value="platform">平台审核</option><option value="double">供应商初审，平台终审</option></select></label>'
   const summary=s=>!s?'':'<section class="item"><b>钱包奖励核对</b><p>平台通过 '+s.approved+' 份 · 申诉中 '+s.appeals+' 份</p>'+
    '<p>已发至用户钱包 ¥'+(s.delivered_cents/100).toFixed(2)+'</p>'+
    (s.mismatched_claims?'<p role="status">待核对 '+s.mismatched_claims+' 份 · 净差额 ¥'+(s.difference_cents/100).toFixed(2)+'（通过份数 × 单份奖励 − 实发）</p>':'')+
    '<small>仅统计当前关联版本，不含积分和优惠券。供应商扣款以实际账单为准。</small></section>'
   const modeInfo=p=>['supplier','auto'].includes(p.review_mode)&&['approved','pending_review','returned'].includes(p.status)&&!p.task_public_id
    ? '<form data-kind="tasks/'+esc(p.public_id)+'/review-mode"><p>当前审核方式无法关联任务。更改后项目将重新提交平台审核，预算和份数不变。</p>'+modes+submit('更改并重新提报')+'</form>'
    : '<p>'+esc(({platform:'平台审核',double:'供应商初审，平台终审',supplier:'供应商审核',auto:'自动审核'})[p.review_mode])+'</p>'+summary(p.reward_summary)
   const rows=state.projects.map(p=>'<section class="item"><div class="line"><b>'+esc(p.title)+'</b><span class="tag">'+statuses[p.status]+'</span></div><p>预算 ¥'+(p.budget_cents/100).toFixed(2)+' · '+p.quota+' 份 × ¥'+(p.reward_cents/100).toFixed(2)+'</p><p>'+esc(p.reason||'')+'</p>'+(p.task_public_id?'<p>关联任务 · v'+p.task_version_no+'<br>'+esc(p.task_public_id)+'</p>':'')+modeInfo(p)+(p.status==='pending_review'?button('撤回提报','withdraw/'+p.public_id):'')+'</section>').join('')
   const money='min="0.01" step="0.01" max="21474836.47"'
   body='<div class="grid project-board">'+card('任务与转包', '<p>项目通过后由平台关联任务，可在此核对派发进度与奖励。</p>'+(rows||'<p>还没有任务项目。</p>'))+card('提报任务','<form data-kind="tasks">'+
     input('任务名称','title','text','maxlength="120"')+input('执行要求','description','text','maxlength="5000"')+
     input('总预算（元）','budget','number',money)+input('单份奖励（元）','reward','number',money)+input('份数','quota','number','min="1" max="100000"')+
     '<label>派发方式<select name="dispatch_mode"><option value="public">公开领取</option><option value="assigned">指定派发</option></select></label>'+
     modes+
     submit('提交项目')+'</form><p>仅提交项目方案。通过后仍需安排发布和派发，当前不会扣款。</p>')+'</div>'
 }else if(current==='team'){
   body='<div class="grid">'+card('团队成员','<div>'+state.members.map(m=>'<div class="line item"><span>'+esc(m.login)+'　'+roles[m.role]+'</span>'+(m.role==='owner'?'':m.enabled?button('停用','disable/'+m.id):'<span class="tag">已停用</span>')+'</div>').join('')+'</div>')+
   card('邀请员工','<form data-kind="invite"><label>员工岗位<select name="role">'+Object.entries(roles).slice(1).map(([key,v])=>'<option value="'+key+'">'+v+'</option>').join('')+'</select></label>'+submit('生成邀请码')+'</form><p>邀请码限用一次，48 小时有效。请通过可信渠道发给员工，在登录页选择「员工加入」。</p>'+(invite?'<div class="secret">'+esc(invite)+'</div>':''))+'</div>'
 }else{
   body='<div class="grid">'+card('供货清单','<div>'+(state.offers.map(t=>'<section class="item"><div class="line"><b>'+thumbnail(t)+esc(t.name)+'</b>'+tag(t.status)+'</div><p>'+esc(t.sku)+'　库存 '+t.stock+(t.cost_cents!==undefined?'　¥'+(t.cost_cents/100).toFixed(2):'')+'</p><small>'+esc(t.reason)+'</small></section>').join('')||'<p>还没有供货商品。</p>')+'</div>')+
   (state.role==='warehouse'?'':card('提报新商品','<form data-kind="offers">'+input('商品名称','name','text','maxlength="100"')+'<label>商品图片（选填）<input type="url" name="image_url" maxlength="1024" pattern="https://.+" placeholder="https://"></label>'+input('SKU 编码','sku','text','maxlength="48" placeholder="字母、数字、横线或下划线"')+input('供货单价（元）','price','number','min="0.01" step="0.01" max="10000000"')+input('申报库存','stock','number','min="0" max="1000000000" step="1"')+submit('提交平台审核')+'</form><p>审核通过后进入供货清单，不会自动上架零售商城。</p>'))+'</div>'
 }
 const heading='<div class="work-title"><div><h1>'+tabs[current]+'</h1><small>'+esc(o.name)+'　·　'+esc(o.code)+'　/　'+roles[state.role]+'</small></div>'+tag(o.status)+'</div>'
 return heading+'<nav>'+Object.entries(tabs).map(([k,v])=>'<a class="'+(current===k?'on':'')+'" href="#'+k+'">'+v+'</a>').join('')+'</nav>'+body
}
let preview
async function showProof(trigger,action){
 const previous=token
 trigger.disabled=true
 try{
   const response=await fetch('/api/v1/supplier/'+action,{cache:'no-store',credentials:'omit',headers:{Authorization:'Bearer '+previous,Accept:'application/json'}})
   if(previous!==token||!trigger.isConnected)return
   if(response.status===401){clear();return}
   if(!response.ok)throw Error(({404:'凭证已不在待审队列，请刷新。',409:'附件尚不可用，请稍后再试。',415:'此格式请交由平台核验。'})[response.status]||'附件读取失败，请重试。')
   const file=await response.blob()
   if(previous!==token||!trigger.isConnected)return
   const type=file.type.split(';')[0]
   const tag=({'image/jpeg':'img','image/png':'img','image/webp':'img','video/mp4':'video','video/webm':'video','application/pdf':'iframe','text/plain':'pre'})[type]
   if(!tag||!file.size)throw Error('附件不可预览，请交由平台核验。')
   const text=tag==='pre'?await file.text():null
   if(previous!==token||!trigger.isConnected||preview)return
   const dialog=document.createElement('dialog')
   const body=document.createElement(tag),close=document.createElement('button')
   close.textContent='关闭预览'
   close.onclick=()=>dialog.close()
   body.style.cssText='display:block;max-width:80vw;max-height:70vh;white-space:pre-wrap;overflow-wrap:anywhere;overflow:auto'
   if(tag==='iframe'){body.title='PDF 凭证';body.width=800;body.height=680}
   if(tag==='video')body.controls=true
   const url=URL.createObjectURL(file)
   if(tag==='pre')body.textContent=text
   else body.src=url
   dialog.append(close,body)
   dialog.onclose=()=>{URL.revokeObjectURL(url);dialog.remove();if(preview===dialog)preview=null}
   document.body.append(dialog)
   preview=dialog
   dialog.showModal()
 }catch(err){notify(err.message)}
 finally{trigger.disabled=false}
}
function render(){
 preview?.close()
 root.innerHTML='<header><div class="logo"><b>Q</b>校圈供应链</div><div class="row">'+(token?button('刷新','refresh')+button('退出','logout'):'<small>供应商中心</small>')+'</div></header>'+(token?state?workspace():card('正在获取企业资料','<p>若加载失败，请点击刷新或退出后重新登录。</p>'):access())
}
root.onclick=async e=>{
 const action=e.target.dataset.action
 if(!action)return
 if(action==='copy-product'){
  try{await navigator.clipboard.writeText(e.target.dataset.copy);notify('已复制商品信息')}
  catch{notify('复制失败，请手动选择商品名称与编号')}
  return
 }
 if(/^proofs\/[\w-]+\/files\/\d+$/.test(action))return showProof(e.target,action)
 if(action.startsWith('withdraw/')){
   if(confirm('确认撤回这个待审核项目？')){
     try{await api('tasks/'+action.split('/')[1]+'/withdraw',{});await refresh()}catch(err){notify(err.message)}
   }
   return
 }
 if(action==='refresh')return refresh()
 if(action==='logout'){try{await api('logout',{})}catch{notify('本地已退出，服务端注销未确认')}finally{clear()}return}
 if(action.startsWith('disable/')&&confirm('停用该员工并注销其当前组织的全部会话？')){
   try{await api('members/'+action.split('/')[1]+'/disable',{});await refresh()}catch(err){notify(err.message)}
 }
}
root.onsubmit=async e=>{
 e.preventDefault()
 const form=e.target,kind=form.dataset.kind,fd=new FormData(form),body=Object.fromEntries(fd)
 if(form.querySelector('.picks')){
  body.services=fd.getAll('services')
  if(!body.services.length)return notify('请选择申请业务')
 }
 if(kind.startsWith('purchases/')&&!confirm('确认处理这张整单？'))return
 if(kind==='tasks'){
   for(const key of ['budget','reward']){body[key+'_cents']=Math.round(Number(body[key])*100);delete body[key]}
   if(body.reward_cents*body.quota>body.budget_cents)return notify('总预算不足，请核对份数和单份奖励')
 }
 if(kind==='offers'){body.cost_cents=Math.round(Number(body.price)*100);delete body.price}
 const submitter=form.querySelector('button')
 submitter.disabled=true
 try{
  const result=await api(kind,body)
  if(!form.isConnected)return
  if(kind==='login'){
   if(result.organizations){
    const label=document.createElement('label')
    label.innerHTML='选择企业<select name="code">'+result.organizations.map(o=>'<option value="'+esc(o.code)+'">'+esc(o.name)+'</option>').join('')+'</select>'
    form.insertBefore(label,submitter);return
   }
   token=result.token;sessionStorage.setItem(key,token);history.replaceState(null,'','#home');render();await refresh()
  }else if(kind==='register'){location.hash='login';notify('已提交，请登录查看进度')}
  else if(kind==='invite'){invite=result.invite;render()}
  else{notify('已提交');await refresh()}
 }catch(err){notify(err.message)}
 finally{submitter.disabled=false}
}
window.onhashchange=()=>{invite='';render()}
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})
if(token)refresh()
render()
