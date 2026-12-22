import React,{useEffect,useState,useRef} from 'react'
import {Alert,Input,Modal,Button,Card,Empty,Pagination,Space,Spin,Tag,Typography} from 'antd'
import {ReloadOutlined} from '@ant-design/icons'
import {adminRequest} from '../../admin-web/src/api/admin'

const queues={
 due:['到期重试','已到重试时间的失败单和超时待发单，已排除冻结和未通过的领取记录。与待发、失败列表有重叠。'],
 missing:['待补单','已通过且有奖励预留，未冻结，至少有一笔预留缺少投递单。每条代表一次领取。'],
 failed:['发放失败','包括等待下次重试、风控冻结等情况。请先核对错误码和到期队列。'],
 pending:['等待发放','包括正常排队和长时间未推进的投递单。超时且符合条件的记录也会出现在到期重试中。'],
 delivered:['已发放','每条代表一笔奖励。一次领取可能包含多笔奖励。']
}
const time=value=>value?new Date(value).toLocaleString('zh-CN',{hour12:false}):'—'
function amount(item){
 if(!Number.isSafeInteger(item.amount)||item.amount<=0)return null
 return ({points:item.amount+' 积分',wallet_cash:'¥'+(item.amount/100).toFixed(2),coupon:item.amount+' 张优惠券'})[item.asset_type]
}
function Retry({item,close,finish}){
 const [reason,write]=useState('')
 const [busy,setBusy]=useState(false)
 const sending=useRef(false)
 async function confirm(){
  if(sending.current||reason.trim().length<2)return
  sending.current=true
  setBusy(true)
  try{
   const data=await adminRequest('/admin/task-reward-deliveries/'+encodeURIComponent(item.id)+'/retry',{
    method:'POST',headers:{'Idempotency-Key':'reward-retry-'+crypto.randomUUID()},
    body:JSON.stringify({reason:reason.trim(),expected_attempts:item.attempt_count})
   })
   finish(data.status==='delivered'?['success','投递单 '+item.id+' 已发放，请勿重复操作。']:
    ['warning','投递单 '+item.id+' 尚未发放，请核对最新状态与错误码。'])
  }catch{
   finish(['error','未确认投递单 '+item.id+' 的重试结果。请先核对最新记录，避免重复操作。'])
  }
 }
 return <Modal open title="复核人工重试" onCancel={()=>!busy&&close()} onOk={confirm}
   okText="确认重试" cancelText="取消" confirmLoading={busy} closable={!busy}
   cancelButtonProps={{disabled:busy}} okButtonProps={{disabled:reason.trim().length<2}}>
   <div style={{overflowWrap:'anywhere'}}>
    <strong>{item.task_title} · {amount(item)}</strong>
    <p>领取单 {item.claim_id}<br/>投递单 {item.id}<br/>已尝试 {item.attempt_count} 次 · {item.last_error_code||'原因待核实'}</p>
    <Alert type="warning" message="确认后将立即尝试发放这笔奖励。请先核实失败原因已排除，操作会记入审计日志。"/>
    <p>重试依据</p>
    <Input.TextArea placeholder="填写已核实的情况和处理措施" maxLength={500} rows={3} value={reason} disabled={busy} onChange={e=>write(e.target.value)}/>
   </div>
 </Modal>
}
export default function Rewards(){
 const [target,select]=useState(null)
 const [notice,notify]=useState(null)
 const [query,set]=useState({queue:'due',page:1})
 const [result,show]=useState(null)
 const {queue,page}=query
 function load(next,message=null){select(null);notify(message);show(null);set(next)}
 useEffect(()=>{
  let active=true
  adminRequest('/admin/task-reward-monitor?'+new URLSearchParams(query)).then(data=>{
   if(!active)return
   if(page>1&&!data.items.length)load({queue,page:Math.max(1,Math.ceil(data.total/20))})
   else show(data)
  }).catch(()=>{if(active)show({error:true})})
  return ()=>{active=false}
 },[query])
 return <Card className="nx-rewards" title="奖励对账" extra={<Button icon={<ReloadOutlined/>} onClick={()=>load({...query})}>刷新</Button>}>
  <Space wrap>{Object.entries(queues).map(([key,[label]])=><Button key={key} aria-pressed={queue===key}
    type={queue===key?'primary':'default'} onClick={()=>load({queue:key,page:1})}>{label}</Button>)}</Space>
  <p>{queues[queue][1]}</p>
  <Typography.Text type="secondary">刷新仅查询记录。人工重试需要填写依据并确认。</Typography.Text>
  {notice&&<Alert type={notice[0]} message={notice[1]} showIcon/>}
  {target&&<Retry item={target} close={()=>select(null)} finish={message=>load({...query},message)}/>}
  {!result?<div><Spin/></div>:result.error?<Alert type="error" message="读取失败，请刷新重试"/>:!result.total?<Empty description="当前范围暂无记录"/>:<>
   <h3>共 {result.total} {queue==='missing'?'条领取记录':'笔投递'}</h3>
   {result.items.map(item=><article key={item.id||item.claim_id} style={{borderTop:'1px solid #e6ebf1',padding:'16px 0',overflowWrap:'anywhere',lineHeight:1.9}}>
    <Tag color={({failed:'volcano',pending:'blue',delivered:'green',missing:'gold'})[item.status]}>{item.status==='pending'&&queue==='due'?'等待超时':queues[item.status]?.[0]}</Tag>
    <strong>{item.task_title||'未命名任务'}</strong> {amount(item)}
    <div>领取单 {item.claim_id} {item.id&&<span> · 投递单 {item.id}</span>}</div>
    <Typography.Text type="secondary">创建于 {time(item.created_at)}{item.id&&' · 已尝试 '+item.attempt_count+' 次'}</Typography.Text>
    {item.last_error_code&&item.status==='failed'&&<div>错误码 {item.last_error_code}</div>}
    {item.status==='failed'&&<div>计划重试 {time(item.next_retry_at)}</div>}
    {item.status==='delivered'&&<div>发放时间 {time(item.delivered_at)}</div>}
    {item.retry_blocked_reason&&<Tag color="gold">{item.retry_blocked_reason}</Tag>}
    {item.status==='failed'&&item.can_retry&&amount(item)&&Number.isInteger(item.attempt_count)&&
      <Button onClick={()=>select(item)}>人工重试</Button>}
   </article>)}
   <Pagination simple current={page} total={result.total} pageSize={20} showSizeChanger={false} onChange={page=>load({queue,page})}/>
  </>}
 </Card>
}
