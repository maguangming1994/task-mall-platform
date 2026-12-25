import React,{useEffect,useState} from 'react'
import {Alert,Button,Input,Modal,Space,Table,Tabs,Tag,Typography,message} from 'antd'
import {adminRequest} from '../../admin-web/src/api/admin'

const labels={disputed:'待裁决',retained:'退货驳回',placed:'待接单',accepted:'待发货',shipped:'待收货',received:'待对账',confirmed:'待复核',verified:'已复核',returning:'退货中',returnedOrder:'已退货',cancelled:'已取消',linked:'已关联',approved:'已通过',withdrawn:'已撤回',pending_review:'待审核',pending:'待审核',returned:'已退回',active:'已通过',suspended:'已停用'}
const services={goods:'实物',virtual:'虚拟',task:'推广任务',talent:'达人合作',local:'本地生活',dealer:'经销',api:'接口',custom:'其他'}
const actions={link:'关联任务',approve:'通过',return:'退回',suspend:'停用',restore:'恢复'}
const post=(path,data)=>adminRequest('/admin/suppliers/'+path,{method:'POST',body:JSON.stringify(data)})
export default function Suppliers({canLink,finance}){
 const [data,set]=useState({organizations:[],offers:[],projects:[],orders:[],statements:[]})
 const [err,fail]=useState('')
 const [key,search]=useState('')
 const [busy,wait]=useState(false)
 const [selected,choose]=useState(null)
 const [reason,write]=useState('')
 const [invite,show]=useState('')
 const [api,holder]=message.useMessage()
 async function load(){
   try {wait(true);const [base,projects,orders,statements]=await Promise.all([adminRequest('/admin/suppliers'),adminRequest('/admin/suppliers/projects'),adminRequest('/admin/suppliers/purchases'),finance?adminRequest('/admin/suppliers/statements'):{items:[]}]);set({...base,statements:statements.items,projects:projects.items,orders:orders.items});fail('')}
   catch(e){fail(e.message)}
   finally{wait(false)}
 }
 useEffect(()=>{load()},[])
 async function issue(){
  try{wait(true);show((await post('invite',{})).invite)}
  catch(e){api.error(e.message)}finally{wait(false)}
 }
 async function save(){
  try{
   wait(true)
   if(selected.action==='link')await post('projects/'+selected.row.public_id+'/link',{task_id:reason.trim()})
   else if(selected.row.public_id)await post('projects/'+selected.row.public_id+'/review',{action:selected.action,reason:reason.trim(),review_mode:selected.row.review_mode})
   else await post(selected.row.code+'/review',{action:selected.action,offer_id:selected.row.id,reason:reason.trim()})
   choose(null);api.success(selected.action==='link'?'已关联发布版本':'已更新审核结果');await load()
  }catch(e){api.error(e.message)}finally{wait(false)}
 }
 const [purchase,openOrder]=useState(null)
 const [quantity,amount]=useState('1')
 const [ref,reference]=useState('')
 const steps={disputed:['uphold','dismiss'],placed:['cancel'],accepted:['cancel'],shipped:['receive'],received:['return'],confirmed:['verify','return'],verified:['return']}
 const verbs={uphold:'维持退货',dismiss:'驳回退货',place:'创建采购单',cancel:'取消采购',receive:'确认收货',verify:'复核对账',return:'申请退货'}
 function order(row,action){reference('');amount(String(row.quantity||1));openOrder({row,action})}
 async function saveOrder(){
   const {row,action}=purchase
   try{
    wait(true)
    if(action==='place')await post('purchases',{offer_id:row.id,quantity:Number(quantity),reference:ref.trim()})
    else await post('purchases/'+row.public_id,{action,...(['receive','return'].includes(action)?{quantity:Number(quantity)}:{}),...(['dismiss','uphold'].includes(action)?{resolution:ref.trim()}:{}),...(action==='return'?{return_reason:ref.trim(),credit_confirmed:statements.has(row.public_id)}:{})})
    openOrder(null);api.success('采购单已更新');await load()
   }catch(e){api.error(e.message)}finally{wait(false)}
 }
 const [bill,billFor]=useState(null)
 const billActions={refund:'登记退款回执',release:'登记保证金退还',issue:'出结算单',prepare:'登记付款处理中',retry:'登记重新处理',paid:'登记成功回执',failed:'登记付款失败'}
 const stages={voided:'已冲销',refund_due:'待退款',refunded:'已退款',issued:'待发票',invoiced:'待处理',processing:'处理中',failed:'失败',paid:'已登记付款'}
 const statements=new Map(data.statements.map(s=>[s.public_id,s]))
 async function saveBill(){
   const {id,action,...body}=bill
   try{
     wait(true)
     await post('statements/'+id,{action,...body})
     billFor(null);api.success('结算记录已更新');await load()
   }catch(e){api.error(e.message)}finally{wait(false)}
 }
 const financeColumn={title:'结算',render:(_,r)=>{
   const s=statements.get(r.public_id)
   if(!['verified','returned'].includes(r.status)||(!s&&r.status==='returned'))return null
   const actions=s?({refund_due:['refund'],invoiced:['prepare'],processing:['paid','failed'],failed:['retry']}[s.status]||[]):['issue']
   if(s&&Number(s.deposit_balance_cents)>0&&['paid','voided','refunded'].includes(s.status))actions.push('release')
   return <Space direction="vertical">{s&&<span>{stages[s.status]} · 到期 {s.due_on}<br/>{s.contract} · 发票 {s.invoice||'待登记'} {s.receipt&&'付款回执 '+s.receipt}<br/>净额 ¥{((s.amount_cents-s.credit_cents)/100).toFixed(2)} · 冲减 ¥{(s.credit_cents/100).toFixed(2)}<br/>保证金余额 ¥{(s.deposit_balance_cents/100).toFixed(2)} {s.refund_receipt&&'退款回执 '+s.refund_receipt}</span>}
   {actions.map(action=><Button key={action} onClick={()=>billFor({id:r.public_id,action,attempt:s?.attempt})}>{billActions[action]}</Button>)}</Space>
 }}
 const metrics=data.organizations.map(org=>{
   const rows=data.orders.filter(o=>o.code===org.code)
   const disputed=rows.filter(o=>['returning','disputed'].includes(o.status))
   return {...org,failures:data.failures?.[org.code],total:rows.length,returns:rows.filter(o=>o.status==='returned').length,open:disputed.length,
     exposure:disputed.reduce((a,o)=>a+o.cost_cents*(o.return_units||o.quantity),0),
     empty:data.offers.filter(o=>o.code===org.code&&o.status==='active'&&!o.stock).length}
 })
 const [rating,rate]=useState(null)
 async function saveRating(){
   try{wait(true);await post(rating.code+'/rating',rating);rate(null);await load()}
   catch(e){api.error(e.message)}finally{wait(false)}
 }
 const alerts=metrics.filter(r=>r.open||r.empty||r.failures||r.rating?.blocked)
 const risk=[{title:'推送告警',render:(_,r)=>r.failures?<Tag color="red">重试耗尽 {r.failures.count} 条 · 事件 #{r.failures.first_event}</Tag>:'—'},{title:'人工评级',render:(_,r)=><Button onClick={()=>rate({code:r.code,version:r.rating?.id||0,grade:r.rating?.grade||'',blocked:!!r.rating?.blocked,reason:''})}>{r.rating?.grade||'设置评级'}</Button>},{title:'采购管控',render:(_,r)=>r.rating?.blocked?<Tag color="red">暂停新增采购</Tag>:'正常'},{title:'评级依据',render:(_,r)=>r.rating?.reason},{title:'供应商',dataIndex:'name'},{title:'采购单',dataIndex:'total'},{title:'已退货',dataIndex:'returns'},{title:'退货中',dataIndex:'open'},{title:'争议金额',render:(_,r)=>'¥'+(r.exposure/100).toFixed(2)},{title:'缺货 SKU',dataIndex:'empty'},{title:'需关注',render:(_,r)=>r.open||r.empty?<Tag color="orange">{[r.open?'退货待办':'',r.empty?'库存不足':''].filter(Boolean).join('、')}</Tag>:'—'}]
 const orders=[...(finance?[financeColumn]:[]),{title:'原单',dataIndex:'root_reference'},{title:'异议',dataIndex:'dispute'},{title:'裁决',dataIndex:'resolution'},{title:'采购编号',dataIndex:'reference'},{title:'供应商',dataIndex:'supplier_name'},{title:'SKU',dataIndex:'sku'},{title:'数量',dataIndex:'quantity'},{title:'采购金额',render:(_,r)=>'¥'+(r.quantity*r.cost_cents/100).toFixed(2)},{title:'进度',render:(_,r)=>r.status==='returned'?'已退货':labels[r.status]},{title:'物流单号',dataIndex:'tracking'},{title:'退货原因',dataIndex:'return_reason'},{title:'操作',render:(_,r)=><Space>{(steps[r.status]||[]).filter(k=>k!=='return'||(!r.resolution&&!statements.get(r.public_id)?.credit_cents&&statements.get(r.public_id)?.status!=='processing')).map(k=><Button key={k} onClick={()=>order(r,k)}>{verbs[k]}</Button>)}</Space>}]
 const status={title:'状态',dataIndex:'status',render:s=><Tag color={s==='active'?'green':s==='pending'?'orange':'default'}>{labels[s]}</Tag>}
 const review={title:'操作',fixed:'right',render:(_,row)=><Space>{(row.status==='approved'&&row.public_id&&['platform','double'].includes(row.review_mode)&&canLink?['link']:['pending','pending_review'].includes(row.status)?['approve','return']:row.sku?[]:row.status==='active'?['suspend']:row.status==='suspended'?['restore']:[]).map(action=><Button key={action} danger={action==='suspend'} onClick={()=>{write('');choose({action,row})}}>{actions[action]}</Button>)}</Space>}
 const people=[{title:'供应商 / 编号',render:(_,s)=><><b>{s.name}</b><br/><Typography.Text copyable>{s.code}</Typography.Text></>},
 {title:'主体',render:(_,s)=>(s.kind==='company'?'企业':'个人')+' · 尾号 '+s.identity_tail},
 {title:'来源',render:(_,s)=>s.source==='invite'?'招商邀请':'自主申请'},
 {title:'联系方式',dataIndex:'contact'},{title:'业务',render:(_,s)=>s.services.map(k=>services[k]).join('、')},status,{title:'最近意见',dataIndex:'reason'},review]
 const goods=[{title:'供应商',dataIndex:'supplier'},{title:'商品',render:(_,r)=><Space>{r.image_url&&<img src={r.image_url} alt="" referrerPolicy="no-referrer" style={{width:48,height:48,objectFit:'cover',borderRadius:8}}/>}{r.name}</Space>},{title:'SKU',dataIndex:'sku'},
 {title:'供货价',render:(_,o)=>'¥'+(o.cost_cents/100).toFixed(2)},{title:'申报库存',dataIndex:'stock'},status,review,{title:'采购',render:(_,r)=>r.status==='active'&&<Button disabled={!r.stock} onClick={()=>order(r,'place')}>采购下单</Button>}]
 const projects=[{title:'供应商',dataIndex:'supplier_name'},{title:'项目',dataIndex:'title'},
 {title:'执行要求',dataIndex:'description',width:260,render:v=><div style={{maxWidth:260,overflowWrap:'anywhere'}}>{v}</div>},
 {title:'预算 / 奖励 × 份数',render:(_,p)=>'¥'+(p.budget_cents/100).toFixed(2)+' / ¥'+(p.reward_cents/100).toFixed(2)+' × '+p.quota},
 {title:'派发及审核',render:(_,p)=>(p.dispatch_mode==='assigned'?'指定':'公开')+' · '+({platform:'平台',supplier:'供应商',double:'双审',auto:'自动'})[p.review_mode]},status,{title:'关联任务',render:(_,p)=>p.task_public_id?<Typography.Text copyable>{p.task_public_id+' · v'+p.task_version_no}</Typography.Text>:'—'},{title:'意见',dataIndex:'reason'},review]
 const list=(rows,columns,id)=><Table rowKey={id} loading={busy} columns={columns} scroll={{x:'max-content'}} dataSource={rows.filter(s=>[s.code,s.name,s.sku,s.supplier,s.title,s.supplier_name,s.task_public_id,s.root_reference,s.reference].some(v=>v?.toLowerCase().includes(key.trim().toLowerCase())))}/>
 return <div className="xq-page">{holder}
 <div className="nx-page-title"><h2>供应商中心</h2><Space><Button onClick={load} loading={busy}>刷新</Button><Button type="primary" onClick={issue} disabled={busy}>邀请供应商</Button></Space></div>

 {alerts.length>0&&<Alert type="warning" showIcon message={alerts.length+' 家供应商有待处理风险，请查看履约风控'} />}
 {err&&<Alert type="error" message={err}/>}
 <div style={{display:'grid',gridTemplateColumns:'repeat(auto-fit,minmax(138px,1fr))',gap:12}}>
 {['全部供应商','待审核','已通过','已停用'].map((label,i)=><div key={label} style={{background:'white',borderRadius:12,padding:18}}>{label}
 <strong style={{display:'block',fontSize:26,color:i===1?'#d86522':'#15372c'}}>{data.organizations.filter(o=>!i||o.status===['','pending','active','suspended'][i]).length}</strong></div>)}
 </div>
 <div style={{background:"white",borderRadius:14,padding:18}}><Input.Search style={{maxWidth:400}} placeholder="供应商、编号或 SKU" allowClear onChange={e=>search(e.target.value)}/></div>
 <Tabs className="nx-supplier-tabs" items={[{key:'suppliers',label:'入驻与管理',children:list(data.organizations,people,'code')},{key:'offers',label:'商品提报',children:list(data.offers,goods,'id')},{key:'projects',label:'任务项目',children:list(data.projects,projects,'public_id')},{key:'purchases',label:'采购履约',children:list(data.orders,orders,'public_id')},{key:'risk',label:'履约风控',children:list(metrics,risk,'code')}]}/>
 <Modal title="企业评级与管控" open={!!rating} onOk={saveRating} okText="保存评级" cancelText="取消" confirmLoading={busy} onCancel={()=>rate(null)}>
 <Input placeholder="合同评级" value={rating?.grade||''} maxLength={32} onChange={e=>rate({...rating,grade:e.target.value})}/>
 <Input.TextArea placeholder="评级或调整依据" maxLength={300} value={rating?.reason||''} onChange={e=>rate({...rating,reason:e.target.value})}/>
 <label><input type="checkbox" checked={!!rating?.blocked} onChange={e=>rate({...rating,blocked:e.target.checked})}/> 暂停新增采购，已有订单继续履约</label>
 </Modal>
 <Modal title={billActions[bill?.action]} open={!!bill} onCancel={()=>billFor(null)} confirmLoading={busy} onOk={saveBill} okText="确认登记" cancelText="取消">
 <p>仅登记线下结算记录，不会发起转账。结果未知时请先核对银行流水。</p>
 {bill?.action==='issue'&&[['contract','合同编号'],['cycle_days','复核后账期（天）'],['deposit_required_cents','合同保证金（分）'],['deposit_receipt','保证金凭证编号']].map(([k,label])=><label key={k}>{label}<Input value={bill[k]||''} onChange={e=>billFor({...bill,[k]:e.target.value})}/></label>)}
 {['paid','failed','refund','release'].includes(bill?.action)&&<Input placeholder={bill.action==='failed'?'失败原因':'回执编号'} value={bill.note||''} onChange={e=>billFor({...bill,note:e.target.value})}/>}
 </Modal>
 <Modal title={verbs[purchase?.action]} open={!!purchase} confirmLoading={busy} onCancel={()=>openOrder(null)} onOk={saveOrder} okText="确认操作" cancelText="取消">
 <p>{purchase?.row.supplier||purchase?.row.supplier_name} · {purchase?.row.sku} · {purchase?.row.reference}</p>
 {purchase?.action==='place'&&<Space direction="vertical"><Input placeholder="采购编号（唯一）" value={ref} onChange={e=>reference(e.target.value)}/><label>采购数量<Input type="number" min={1} max={purchase.row.stock} value={quantity} onChange={e=>amount(e.target.value)}/></label>合计 ¥{(Number(quantity)*purchase.row.cost_cents/100).toFixed(2)}</Space>}
 {purchase?.action==='return'&&statements.has(purchase.row.public_id)&&<Alert type="warning" message="此单已出账。确认入库后按退货数量冲减，已付部分须另登记退款。每单仅可冲减一次。"/>}
 {purchase?.action==='return'&&<Input placeholder="退货原因" value={ref} onChange={e=>reference(e.target.value)}/>}
 {['receive','return'].includes(purchase?.action)&&<label>本次数量（未出账余量自动拆单）<Input type="number" min={1} max={purchase.row.quantity} value={quantity} onChange={e=>amount(e.target.value)}/></label>}
 {['dismiss','uphold'].includes(purchase?.action)&&<><p>{purchase.row.dispute}</p><Input placeholder="裁决说明" value={ref} onChange={e=>reference(e.target.value)}/></>}
 <p>不会触发实际收付款。</p>
 </Modal>
 <Modal title="招商邀请码"  open={!!invite} onCancel={()=>show('')} footer={null}><p>仅供一家供应商入驻，48 小时有效。关闭前请复制并单独交给受邀人。</p><Typography.Text copyable>{invite}</Typography.Text></Modal>
 <Modal open={!!selected} title={selected&&actions[selected.action]+' · '+(selected.row.title||selected.row.name)} okText="确认" cancelText="取消" confirmLoading={busy} okButtonProps={{disabled:!reason.trim()}} onOk={save} onCancel={()=>choose(null)}>
 {selected?.action==='suspend'&&<Alert type="warning" message="将注销该企业全部会话并撤销未用的员工邀请码。"/>}
 {selected?.action==='link'?<><p>双审须在首次领取前关联。请核对已发布任务的名称、执行要求、派发名单、份数和单份奖励。关联后锁定当前发布版本，无法重复关联。</p>
 <Input value={reason} onChange={e=>write(e.target.value)} maxLength={26} placeholder="输入已发布任务 ID"/></>:<>
 <p>{selected?.row.public_id?'仅审核项目方案，不会发布任务或扣款。':selected?.row.sku?'本次审核仅确认供货资料，不会自动上架商城。':'请先核对主体资料。审核意见将对供应商可见。'}</p>
 <Input.TextArea rows={3} value={reason} onChange={e=>write(e.target.value)} maxLength={300} placeholder="填写审核意见"/></>}
 </Modal></div>
}
