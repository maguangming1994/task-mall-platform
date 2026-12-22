import React, { useEffect, useRef, useState } from 'react'
import { Alert, Button, Image, Input, Modal, Radio, Select, Table } from 'antd'
import { listSecondHandRefunds, arbitrateSecondHandRefund, getAdminCampusScope } from '../../admin-web/src/api/admin'

const states = {awaiting_arbitration:'全部待仲裁',arbitrating:'买家申请介入',seller_rejected:'卖家已拒绝',arbitrated_approved:'已同意退款',arbitrated_rejected:'已驳回退款'}
const date=value=>value?new Date(value).toLocaleString('zh-CN',{hour12:false}):'未记录'
const money = amount=>'¥'+Number(amount).toFixed(2)

export default function Arbitration({scope}) {
  const [status, filter] = useState('awaiting_arbitration')
  const [page, paginate] = useState(1)
  const [version, reload] = useState(0)
  const [data, setData] = useState(null)
  const [notice, report] = useState(null)
  const [record, open] = useState(null)
  const [decision, choose] = useState(null)
  const [note, edit] = useState('')
  const [saving, save] = useState(false)
  const lock = useRef(false)
  useEffect(()=>{
    let active = true
    setData(null)
    listSecondHandRefunds({status,page,page_size:20}).then(result=>{
      if (!active) return
      if (page>1 && !result.items.length) paginate(page-1)
      else setData(result)
    }).catch(()=>{
      if (active) setData(false)
    })
    return ()=>{active=false}
  },[status,page,version])

  async function submit() {
    if (lock.current || !decision || !note.trim() || !record) return
    if (getAdminCampusScope()!==scope) return window.location.reload()
    lock.current=true
    save(true)
    try {
      const result = await arbitrateSecondHandRefund(record.id,{decision,note:note.trim(),expected_status:record.status,expected_cents:Math.round(Number(record.amount)*100)})
      report({type:'success',title:'订单 '+record.order_id+' · '+(states[result.status] || '已提交，请核对状态')})
    } catch (err) {
      report({type:'warning',title:err.status===409?'记录已变更，请查看最新结果':'未确认裁决结果，请先核对订单再操作',description:err.message})
    } finally {
      open(null)
      save(false)
      lock.current=false
      reload(v=>v+1)
    }
  }

  return <div className="nx-desk"><section>
    <header><h2>闲置退款仲裁</h2>
      <Select aria-label="仲裁状态" value={status} options={Object.entries(states).map(([value,label])=>({value,label}))}
        onChange={value=>{filter(value);paginate(1);report(null)}}/>
      <Button onClick={()=>reload(v=>v+1)}>刷新</Button>
    </header>
    {notice && <Alert {...notice} closable onClose={()=>report(null)}/>}
    {data===false ? <Alert type="error" title="退款单加载失败，请刷新重试"/> :
      <Table rowKey="id" scroll={{x:800}} loading={data===null} dataSource={data?.items || []}
        pagination={{current:page,total:data?.pagination.total || 0,pageSize:20,showSizeChanger:false,onChange:paginate}}
        columns={[
          {title:'订单号',dataIndex:'order_id'},
          {title:'买家',render:(_,r)=>r.buyer?.nickname || '—'},
          {title:'卖家',render:(_,r)=>r.seller?.nickname || '—'},
          {title:'退款金额',dataIndex:'amount',render:money},
          {title:'申请原因',dataIndex:'reason',ellipsis:true},
          {title:'状态',dataIndex:'status',render:s=>states[s]},
          {title:'操作',render:(_,r)=><Button onClick={()=>{open(r);choose(null);edit('')}}>查看详情</Button>}
        ]}/>}
    </section>
    {record && <Modal title={'核对订单 '+record.order_id} open onCancel={()=>!saving && open(null)}
      footer={record.status.startsWith('arbitrated_') ? null : undefined}
      confirmLoading={saving} okButtonProps={{disabled:!decision || !note.trim()}}
      okText={decision==='approve'?'确认退款 '+money(record.amount):decision==='reject'?'确认驳回':'提交裁决'} onOk={submit}>
      <p>{states[record.status]} · 申请时间 {date(record.created_at)}</p>
      <p>买家 {record.buyer?.nickname} · 申请退款 <strong>{money(record.amount)}</strong></p>
      <p>申请原因　{record.reason}</p>
      <Image.PreviewGroup>{record.images?.map((id,i)=><Image key={i} width={72} alt="退款凭证" src={'/api/v1/media/assets/'+encodeURIComponent(id)}/>)}</Image.PreviewGroup>
      <p>卖家 {record.seller?.nickname} · {record.seller_note || '未填写说明'}</p>
      <p>卖家响应时间 {date(record.seller_responded_at)}</p>
      {decision==='approve'&&<Alert type="warning" message={'将退回 '+money(record.amount)+' 至买家钱包，请核对双方说明和凭证。'}/>}
      {record.status.startsWith('arbitrated_') ? <p>{states[record.status]} · {date(record.arbitrated_at)} · {record.admin_note}</p> : <>
        <Radio.Group disabled={saving} value={decision} onChange={e=>choose(e.target.value)}>
          <Radio value="approve">同意退款至买家钱包</Radio><Radio value="reject">驳回退款</Radio>
        </Radio.Group>
        <Input.TextArea disabled={saving} rows={4} maxLength={500} showCount value={note}
          onChange={e=>edit(e.target.value)} placeholder="填写裁决依据（必填）"/>
      </>}
    </Modal>}
  </div>
}
