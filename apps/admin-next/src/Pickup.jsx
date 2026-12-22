import Settlements from './Settlements.jsx'
import React, {useEffect, useRef, useState} from 'react'
import {Alert, Button, Input, Modal, Popconfirm, Select, Space, Table, Tabs, Timeline} from 'antd'
import {adminRequest, getExpressPickupOrder, reprintExpressPickupOrder, getAdminCampusScope, listExpressPickupOrders} from '../../admin-web/src/api/admin'

const states = {pending_payment:'待支付', pending_accept:'待接单', accepted:'已接单', picked_up:'已取件', delivered:'已送达', completed:'已完成', cancelled:'已取消'}
const refunds = {pending:'待退款', processing:'退款中', refunded:'已退款', failed:'退款失败'}
const refundLabel = row => row.refunded_at ? '已退款' : refunds[row.refund_status]
const milestones = {created_at:'下单',paid_at:'付款',accepted_at:'接单',picked_up_at:'取件',delivered_at:'送达',completed_at:'完成',cancelled_at:'取消'}
const time = value => value ? new Date(value).toLocaleString('zh-CN',{hour12:false}) : '未指定'
const amount = row => '¥'+(row.total_cents/100).toFixed(2)

export default function Pickup({Operations,...props}) {
  return <Tabs destroyOnHidden items={[
    {key:'flow',label:'跑腿履约',children:<Flow {...props}/>},
    {key:'settle',label:'跑腿结算',children:<Settlements scope={props.scope} allowed={props.settle}/>},
    {key:'operations',label:'综合管理（含跑腿员与小票机）',children:<Operations/>}
  ]}/>
}

function Flow({scope,manage}) {
  const [query,change] = useState({page:1,status:'',keyword:''})
  const [data,setData] = useState(null)
  const [order,open] = useState(null)
  const [reason,edit] = useState('')
  const [notice,report] = useState(null)
  const [busy,save] = useState(false)
  const lock = useRef(false)
  useEffect(()=>{
    let active=true
    setData(null)
    listExpressPickupOrders({...query,page_size:20}).then(result=>{
      if (!active) return
      if (!result.items.length && query.page>1) change({...query,page:1})
      else setData(result)
    }).catch(()=>{if(active) setData(false)})
    return ()=>{active=false}
  },[query])

  const [detail,inspect] = useState(null)
  useEffect(()=>{
    if(!order)return
    let active=true
    getExpressPickupOrder(order.id).then(result=>{
      if(active)inspect(result)
    }).catch(()=>{if(active)inspect(false)})
    return ()=>{active=false}
  },[order])
  async function reprint(){
    if(lock.current || !manage || !detail)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      const job=await reprintExpressPickupOrder(order.id)
      report({type:job.status==='failed'?'warning':'info',title:order.order_no+' · 补打任务 '+job.job_id+' · '+job.status})
    }catch{
      report({type:'warning',title:'补打结果未确认，请先核对打印记录。'})
    }finally{
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  const allowed = manage && detail && detail.status===order?.status && detail.total_cents===order?.total_cents && ['pending_payment','pending_accept','accepted','picked_up','delivered'].includes(order?.status)
  async function cancel(action='cancel'){
    if (!allowed || lock.current || !reason.trim()) return
    if (getAdminCampusScope()!==scope) return window.location.reload()
    lock.current=true
    save(true)
    try {
      const result=await adminRequest('/admin/express-pickup/orders/'+encodeURIComponent(order.id)+(action==='cancel'?'/cancel':'/dispute'),{
        method:'POST',body:JSON.stringify({reason:reason.trim(),...(action==='cancel'?{expected_status:order.status}:{action})})
      })
      report({type:'success',title:action!=='cancel'?(action==='open'?'已开启争议，暂停确认和结算':'已驳回争议，恢复计时'):order.order_no+' 已取消 · '+(refundLabel(result) || (result.paid_at?'请核对退款记录':'未支付'))})
    } catch {
      report({type:'warning',title:'操作结果未确认，请核对刷新后的履约状态及退款记录。'})
    } finally {
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  return <Space orientation="vertical" style={{width:'100%'}} size="middle">
    <Space wrap>
      <Select aria-label="履约状态" style={{width:150}} value={query.status}
        options={Object.entries({'':'全部状态',...states}).map(([value,label])=>({value,label}))}
        onChange={status=>change({...query,status,page:1})}/>
      <Input.Search allowClear placeholder="订单号、姓名或电话" onSearch={value=>change({...query,keyword:value.trim(),page:1})}/>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {data===false && <Alert type="error" title="订单加载失败，请刷新重试"/>}
    <Table rowKey="id" loading={data===null} dataSource={data?.items || []} scroll={{x:950}}
      pagination={{current:query.page,total:data?.pagination.total || 0,pageSize:20,showSizeChanger:false,onChange:page=>change({...query,page})}}
      columns={[
        {title:'订单号',dataIndex:'order_no'},
        {title:'取送路线',render:(_,r)=>r.pickup_site+' → '+r.deliver_building},
        {title:'跑腿员',render:(_,r)=>r.runner_name || '—'},
        {title:'期望送达',dataIndex:'expected_at',render:time},
        {title:'订单金额',render:(_,r)=>amount(r)},
        {title:'履约状态',render:(_,r)=>states[r.status] || r.status},
        {title:'退款状态',render:(_,r)=>refundLabel(r) || '—'},
        {title:'操作',fixed:'right',render:(_,r)=><Button type="link" onClick={()=>{edit('');inspect(null);open(r)}}>查看履约</Button>}
      ]}/>
    <Modal title={order?.order_no} open={!!order} onCancel={()=>{if(!busy) open(null)}}
      cancelText="关闭" okText="确认异常取消" onOk={()=>cancel()} confirmLoading={busy}
      footer={allowed ? undefined : null} okButtonProps={{danger:true,disabled:!reason.trim()}}>
      {order && <>
        <p>{states[order.status]} · {order.package_count} 件 · {amount(order)} · {order.payment_method || '未支付'}</p>
        <Timeline items={Object.entries(milestones).filter(([key])=>order[key]).map(([key,label])=>({content:label+' · '+time(order[key])}))}/>
        {order.status==='delivered' && order.delivered_at && <Alert type="warning"
          title={detail?.dispute_opened_at?'争议中 · 已暂停确认和结算':'预计进入自动确认队列 · '+time(detail?.confirmation_due_at || Date.parse(order.delivered_at)+86400000)}
          description="普通客服工单不会自动暂停计时，请及时核实是否收到包裹。"/>}
        {detail===null?<p>正在核对订单…</p>:!detail?<Alert type="error" title="明细加载失败，请重新打开"/>:
          detail.status!==order.status || detail.total_cents!==order.total_cents?<Alert type="warning" title="订单已变化，请刷新后重新核对"/>:<>
          <details><summary>履约事件与打印记录</summary>
            {detail.events?.map((event,i)=><p key={i}>{time(event.created_at)} · {states[event.to_status] || event.event} · {event.actor_type} {event.reason}</p>)}
            {detail.print_jobs?.map(job=><p key={job.id}>{job.id} · {job.status} {job.error_message}</p>)}
          </details>
          <Space wrap>
            <Button onClick={()=>navigator.clipboard.writeText(order.order_no).then(()=>report({type:'info',title:'已复制客服核对单号'})).catch(()=>report({type:'warning',title:'请手动复制订单号'}))}>复制客服核对单号</Button>
            {manage && detail.paid_at && detail.status!=='cancelled' && <Popconfirm title="仅补打小票，不会重新扣款" onConfirm={reprint}>
              <Button disabled={busy}>补打小票</Button>
            </Popconfirm>}
          </Space>
        </>}
        {order.cancel_reason && <p>取消原因 · {order.cancel_reason}</p>}
        {allowed && <>
          <Alert type="warning" showIcon title="请先核实包裹去向并联系双方。取消将终止履约，已支付订单会触发退款流程，请另行核对到账情况。"/>
          <Input.TextArea rows={3} maxLength={200} disabled={busy} placeholder="填写争议处理或取消原因（必填）" value={reason} onChange={e=>edit(e.target.value)}/>
          {detail.status==='delivered' && <Popconfirm
            title={detail.dispute_opened_at?'驳回争议并恢复剩余确认时间？':'发起正式争议并暂停确认和结算？'}
            onConfirm={()=>cancel(detail.dispute_opened_at?'reject':'open')}>
            <Button disabled={busy || !reason.trim()}>{detail.dispute_opened_at?'驳回争议':'发起争议'}</Button>
          </Popconfirm>}
        </>}
      </>}
    </Modal>
  </Space>
}
