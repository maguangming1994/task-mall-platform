import DetailPage from './DetailPage.jsx'
import AccountReview from './AccountReview.jsx'
import React,{useEffect,useState,useRef} from 'react'
import {Alert,Button,Drawer,Empty,Input,Pagination,Radio,Select,Spin,Tag} from 'antd'
import {ReloadOutlined,SearchOutlined} from '@ant-design/icons'
import {adminRequest,listTaskReviewReasons,reviewTaskSubmission} from '../../admin-web/src/api/admin'
import {SubmissionEvidenceGallery} from '../../admin-web/src/features/tasks/SubmissionEvidenceGallery'
import './audit.css'

const statuses={submitted:'待审核',reviewing:'审核中',approved:'已通过',rejected:'已驳回',withdrawn:'已撤回',cancelled:'已取消'}
const pending=row=>['submitted','reviewing'].includes(row.status)
const format=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'未设置'
const locked=(row,admin)=>row.reviewer&&row.reviewer.id!==admin.id&&Date.parse(row.review_lock_expires_at)>Date.now()
const late=row=>pending(row)&&Date.parse(row.review_due_at)<=Date.now()
const revision=row=>Boolean(row.supersedes_submission_id)
const answer=(row,id)=>row?.content?.fields?.steps?.[id]
function Evidence({row}){
 const labels={}
 for(const step of row.task_steps){
  const ids=row.content?.fields?.step_files?.[step.id]
  if(Array.isArray(ids))for(const id of ids)labels[id]=step.title
 }
 return row.file_ids?.length?<SubmissionEvidenceGallery submissionId={row.id} fileIds={row.file_ids} labels={labels}/>:null
}

function Review({row,previous,admin,close,done,context}){
 const canRevise=context?.revision_window&&Date.parse(context.completion_deadline_at)>Date.now()
 const rejectLabel=canRevise?'需补交':'不通过'
 const appeal=context?.appeal
 const consequence=canRevise?'用户可在完成期限内补交未通过的材料。':
   context?.appeals_left?'用户无法继续补交，可在申诉期限内申请其他审核员复核。':'用户无法继续补交，且没有剩余申诉次数。'
 const [choices,choose]=useState({})
 const [reasons,setReasons]=useState(null)
 const [reason,setReason]=useState()
 const [note,write]=useState('')
 const [confirm,preview]=useState(false)
 const [busy,wait]=useState(false)
 const [error,fail]=useState('')
 const sending=useRef(false)
 const scope=row.revision_step_ids?.length?row.revision_step_ids:row.task_steps.map(s=>s.id)
 const invalid=scope.some(id=>!row.task_steps.some(step=>step.id===id))||new Set(scope).size!==scope.length
 const first=context?.supplier_review
 const canAct=first?.decision!=='pending'&&context?.is_latest&&pending(row)&&!locked(row,admin)&&!invalid
 const reject=scope.length?scope.some(id=>choices[id]==='reject'):choices.whole==='reject'
 const valid=canAct&&(first?.decision!=='reject'||reject)&&(scope.length?scope.every(id=>choices[id]):choices.whole)&&
  (reject?reason&&Array.from(note.trim()).length>=2:!row.blocking_case)
 const loadReasons=()=>{setReasons(null);listTaskReviewReasons().then(r=>setReasons(r.items)).catch(()=>setReasons([]))}
 useEffect(()=>{if(reject){setReason(undefined);loadReasons()}},[reject])
 const decision=id=><Radio.Group value={choices[id]} onChange={e=>choose({...choices,[id]:e.target.value})}>
  <Radio value="approve">通过</Radio><Radio value="reject">{rejectLabel}</Radio>
 </Radio.Group>
 async function submit(){
  if(!valid||sending.current)return
  sending.current=true
  wait(true)
  const steps=scope.map(step_id=>choices[step_id]==='reject'?
    {step_id,decision:'reject',reason_code:reason,note:note.trim()}:{step_id,decision:'approve'})
  try{
   await reviewTaskSubmission(row.id,reject?'reject':'approve',reject?reason:null,reject?note.trim():'材料核对通过。',steps)
   done(reject?'已驳回，请在历史记录中查看用户当前可用操作。':'审核已通过，发放结果请查看奖励对账。')
  }catch(e){
   fail((e.message||'提交未确认')+' 请关闭并刷新列表，核实状态后再处理。')
   wait(false)
  }
 }
 const feedback=previous?.latest_review
 const Surface=context?.batch?DetailPage:Drawer
 return <Surface open width="min(620px,100vw)" title={context?.batch?'交单审核与结算 · '+(row.task_title||'批次详情'):row.task_title||'交单详情'} onClose={()=>!busy&&close()} closable={!busy}
  footer={canAct&&!error?<div className="qa-actions">
   {confirm&&<Button disabled={busy} onClick={()=>preview(false)}>返回修改</Button>}
   <Button type="primary" danger={reject} disabled={!valid} loading={busy} onClick={()=>confirm?submit():preview(true)}>
    {confirm?(reject?'确认驳回':'确认通过'):'预览审核结果'}
   </Button></div>:null}>
  <div className="qa-detail">
   {first&&<Alert type={first.decision==='approve'?'success':'warning'} message={first.decision==='pending'?'等待供应商初审':first.decision==='approve'?'供应商初审通过，待平台确认':'供应商初审未通过，请核实后退回补交'} description={first.note}/>}
   {row.selected_account&&<Alert type="info" message={'交单账号 '+row.selected_account.nickname+' · '+row.selected_account.handle}/>}
   {context?.batch&&<BatchProgress key={context.batch.id} batch={context.batch} row={row}/>}
   <b>提交用户 {row.user_id||'未知'} · 第 {row.submission_no} 次</b>
   <p>交单号 {row.id}<br/>提交于 {format(row.submitted_at)}{pending(row)&&<><br/>审核截止 {format(row.review_due_at)}</>}</p>
   {context&&!context.is_latest&&<Alert type="info" message="这是历史版本，用户已提交更新的材料。"/>}
   {context?.is_latest&&<section>
    <b>领取进度</b>
    <p>剩余提交次数 {context.submissions_left} · 剩余申诉次数 {context.appeals_left}<br/>完成期限 {format(context.completion_deadline_at)}</p>
    {pending(row)?<Alert type={canRevise?'info':'warning'} message={'若本次驳回，'+consequence}/>:
     <><div>{context.workflow.message}</div>
      {context.workflow.allowed_actions.includes('appeal')&&<div>申诉截止 {format(context.workflow.appeal_deadline_at)}</div>}</>}
   </section>}
   {appeal&&<section>
    <b>本次申诉 · {({submitted:'等待复核',approved:'复核通过',rejected:'维持驳回',cancelled:'已取消'})[appeal.status]||appeal.status}</b>
    {appeal.reviewed_at&&<p>{format(appeal.reviewed_at)}</p>}
    {appeal.result_reason&&<p>{appeal.result_reason}</p>}
   </section>}
   {row.blocking_case&&<Alert type="warning" message={'风险冻结，禁止通过 · '+row.blocking_case}/>}
   {pending(row)&&locked(row,admin)&&<Alert type="info" message={(row.reviewer.display_name||'其他审核员')+' 正在处理，锁定至 '+format(row.review_lock_expires_at)}/>}
   {invalid&&<Alert type="error" message="审核范围与步骤不一致，请核查任务快照"/>}
   {error&&<Alert type="error" message={error}/>}
   {confirm?<section>
    <h3>{reject?'将驳回本次交单':'通过后系统将处理奖励'}</h3>
    {row.task_steps.filter(s=>scope.includes(s.id)).map(s=><p key={s.id}>{s.title} · {choices[s.id]==='reject'?rejectLabel:'通过'}</p>)}
    {reject&&<p>用户可见说明 · {reasons?.find(r=>r.code===reason)?.label}<br/>{note.trim()}</p>}
   </section>:<>
    {revision(row)&&<section><b>上次审核意见</b><p>{feedback?.note||'暂无上次说明'}</p>
     {previous?.file_ids?.length>0&&<details><summary>查看上次附件</summary><Evidence row={previous}/></details>}</section>}
    {row.content?.text&&<p>{row.content.text}</p>}
    {row.public_data_verification&&<p>作品链接 {row.public_data_verification.original_url} · 数据预警 {row.public_data_verification.warning_count} 项</p>}
    <Evidence row={row}/>
    {row.task_steps.map(step=>{
     const current=scope.includes(step.id)
     const past=feedback?.step_results?.find(r=>r.step_id===step.id)
     const result=row.latest_review?.step_results?.find(r=>r.step_id===step.id)
     return <section key={step.id}>
      <b>{step.title}</b> {pending(row)&&!current&&<Tag color="green">沿用已通过材料</Tag>}
      {past?.decision==='reject'&&<p>上次要求 · {past.note||feedback.note}</p>}
      {current&&typeof answer(previous,step.id)==='string'&&<p>上次提交 · {answer(previous,step.id)}</p>}
      {typeof answer(row,step.id)==='string'&&<p>本次材料 · {answer(row,step.id)}</p>}
      {row.content?.fields?.completed_steps?.[step.id]&&<p>用户已确认</p>}
      {result&&<p>{result.decision==='approve'?'原审通过':'原审未通过'} {result.note}</p>}
      {canAct&&current&&<div>{decision(step.id)}</div>}
     </section>
    })}
    {canAct&&!scope.length&&decision('whole')}
    {row.latest_review&&<p>本次审核 · {row.latest_review.note}</p>}
    {canAct&&reject&&<section>
     <h4>驳回说明 · 用户可见</h4>
     {reasons?.length===0?<Button onClick={loadReasons}>暂无可用原因，重新加载</Button>:
      <Select style={{width:'100%'}} placeholder="选择驳回原因" loading={!reasons} value={reason} onChange={setReason}
       options={reasons?.map(r=>({label:r.label,value:r.code}))}/>}
     <Input.TextArea rows={3} value={note} onChange={e=>write(e.target.value)} maxLength={500} placeholder={canRevise?'说明缺失的材料和补交方式，至少两个字':'说明未通过的依据，至少两个字'}/>
    </section>}
   </>}
  </div>
 </Surface>
}

const queues=[['待处理','pending'],['已超时','late'],['补交复审','revision'],['风险冻结','frozen'],['历史记录','history']]

function Detail({id,talent,admin,close,done}){
 const [data,show]=useState(null)
 useEffect(()=>{
  let live=true
  adminRequest('/admin/task-audit/'+encodeURIComponent(id)+(talent?'?talent_only=1':'')).then(result=>{
   if(live)show(result)
  }).catch(()=>{if(live)show(false)})
  return ()=>{live=false}
 },[id,talent])
 if(!data)return <Drawer open onClose={close} title="交单详情">{data===null?<Spin/>:<Alert type="error" message="无法读取交单，请关闭后刷新重试"/>}</Drawer>
 return <Review row={data.current} context={data.context} previous={data.previous} admin={admin} close={close} done={done}/>
}

export default function Audit({admin,talent=false}){
 const [result,set]=useState(null)
 const [query,search]=useState('')
 const [filters,update]=useState({queue:'pending',page:1,keyword:''})
 const {queue,page}=filters
 const [row,open]=useState(null)
 const [message,notify]=useState('')
 const [,tick]=useState(0)
 useEffect(()=>{
  const timer=setInterval(()=>tick(n=>n+1),30000)
  return ()=>clearInterval(timer)
 },[])
 useEffect(()=>{
  let active=true
  const timer=setTimeout(()=>{
   adminRequest('/admin/task-audit?'+new URLSearchParams({...filters,talent_only:talent?'1':'0'})).then(data=>{
    if(!active)return
    if(!data.items.length&&page>1)update({...filters,page:Math.max(1,Math.ceil(data.counts[queue]/10))})
    else set(data)
   }).catch(()=>{if(active)set(false)})
  },filters.keyword?250:0)
  return ()=>{active=false;clearTimeout(timer)}
 },[filters,talent])
 function load(changes,text=''){
  open(null);notify(text);set(null);update({...filters,...changes})
 }
 const rows=result?.items
 return <div className="qa">
  <header><div><h2>交单审核</h2>{talent?'达人专属任务':'普通任务'} · 按审核截止时间优先处理</div>
   <AccountReview/>
   <Button icon={<ReloadOutlined/>} onClick={()=>load({})}>刷新</Button></header>
  {message&&<Alert type="success" message={message} action={<a href="#/tasks/rewards">奖励对账</a>}/>}
  <div className="qa-filter">
   <Input prefix={<SearchOutlined/>} placeholder="任务名称、交单号、领取单号或用户 ID" allowClear maxLength={100} value={query} onChange={e=>{search(e.target.value);load({keyword:e.target.value.trim(),page:1})}}/>
   <div>{queues.map(([name,key])=><button key={name} aria-pressed={key===queue} onClick={()=>load({queue:key,page:1})}>{name} {result?result.counts[key]:'—'}</button>)}</div>
  </div>
  {result===null?<Spin/>:result===false?<Alert type="error" message="读取失败，请刷新重试"/>:!rows.length?<Empty description="暂无匹配的交单"/>:
   <div className="qa-list">
    {rows.map(r=><article key={r.id}>
     <div><strong>{r.task_title||'未命名任务'}</strong>
      <p>提交用户 {r.user_id||'未知'} · 第 {r.submission_no} 次</p>
      <Tag>{statuses[r.status]||r.status}</Tag>{revision(r)&&<Tag color="blue">补交</Tag>}
      {r.blocking_case&&<Tag color="red">冻结</Tag>}
      {pending(r)&&locked(r,admin)&&<Tag>他人处理中</Tag>}
     </div>
     <div className={late(r)?'qa-late':''}>{pending(r)?late(r)?'已超时':'审核截止':'提交时间'}<br/>{format(pending(r)?r.review_due_at:r.submitted_at)}</div>
     <Button onClick={()=>open(r)}>{pending(r)&&!locked(r,admin)?'核对材料':'查看详情'}</Button>
    </article>)}
    <Pagination simple current={page} pageSize={10} total={result.counts[queue]} onChange={page=>load({page})} showSizeChanger={false} hideOnSinglePage/>
   </div>}
  {row&&<Detail talent={talent} id={row.id} admin={admin} close={()=>open(null)} done={text=>load({},text)}/>}
 </div>
}

function BatchProgress({batch,row}){
 const [filter,setFilter]=useState('')
 const orders=batch.orders
 const states=[...new Set(orders.map(item=>item.status))]
 return <section className="nx-batch-review">
  <div className="nx-batch-summary">
   <span>领取用户　<b>{row.user_id}</b></span>
   <span>批次　<b>{batch.id}</b></span>
   <span>共 <b>{orders.length}</b> 份</span>
   <span>已发奖 <b>{orders.filter(item=>item.reward==='奖励已发放').length}</b> 份</span>
  </div>
  <Radio.Group size="small" value={filter} onChange={e=>setFilter(e.target.value)}>
   <Radio.Button value="">全部</Radio.Button>
   {states.map(state=><Radio.Button key={state} value={state}>{state} {orders.filter(item=>item.status===state).length}</Radio.Button>)}
  </Radio.Group>
  <div className="nx-order-scroll">
   <table><thead><tr>{['份号','平台账号','素材','交单次数','审核状态','结算状态'].map(v=><th key={v}>{v}</th>)}</tr></thead>
   <tbody>{orders.map((item,index)=>{
    if(filter&&filter!==item.status)return null
    const current=row.claim_id?item.id===row.claim_id:Boolean(item.handle&&item.handle===row.selected_account?.handle)
    return <tr key={item.id} className={current?'current':''}>
     <td>第 {index+1} 份 {current&&<Tag color="green">当前</Tag>}</td>
     <td><b>{item.nickname}</b> · {item.handle}</td>
     <td>{item.material}</td><td>{item.submissions} 次</td>
     <td><Tag color={item.status==='已通过'?'green':item.status==='已驳回'?'red':'orange'}>{item.status}</Tag></td>
     <td className={item.reward==='奖励已发放'?'nx-paid':''}>{item.reward}</td>
    </tr>
   })}</tbody></table>
  </div>
  <small>审核只处理当前交单，其他账号独立结算。</small>
 </section>
}
