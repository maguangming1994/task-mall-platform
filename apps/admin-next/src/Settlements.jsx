import React, {useEffect,useRef,useState} from 'react'
import {Alert,Button,DatePicker,Modal,Select,Space,Table} from 'antd'
import {createExpressPickupSettlement,confirmExpressPickupSettlement,payExpressPickupSettlement,listExpressPickupSettlements,getAdminCampusScope} from '../../admin-web/src/api/admin'

const labels={draft:'待确认',pending:'待打款',paid:'已打款'}
const money=cents=>'¥'+(cents/100).toFixed(2)
const period=row=>row.period_start+' 至 '+row.period_end
function balanced(row){
  const items=row.items
  return items.length>0 && new Set(items.map(i=>i.runner_user_id)).size===row.runner_count &&
    items.length===row.runner_count && items.every(i=>i.status==='pending' && i.amount_cents>=0 && i.order_count>0) &&
    items.reduce((n,i)=>n+i.order_count,0)===row.order_count &&
    items.reduce((n,i)=>n+i.amount_cents,0)===row.total_cents
}

export default function Settlements({scope,allowed}){
  const [status,filter]=useState('')
  const [rows,setRows]=useState(null)
  const [version,reload]=useState(0)
  const [dates,range]=useState(null)
  const [row,select]=useState(null)
  const [notice,report]=useState(null)
  const [saving,save]=useState(false)
  const lock=useRef(false)
  useEffect(()=>{
    let active=true
    setRows(null)
    listExpressPickupSettlements({status}).then(data=>{
      if(active) setRows(data.items)
    }).catch(()=>{if(active)setRows(false)})
    return ()=>{active=false}
  },[version,status])
  const action=row?.create?'生成批次':row?.status==='draft'?'确认批次':row?.status==='pending'?'打款到钱包':null
  const mismatch=action && !row.create && !balanced(row)
  async function submit(){
    if(!allowed || lock.current || !action || mismatch)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      const result=row.create ? await createExpressPickupSettlement({period_start:row.period_start,period_end:row.period_end})
        : row.status==='draft'?await confirmExpressPickupSettlement(row.id):await payExpressPickupSettlement(row.id)
      report({type:'success',title:result.batch_no+' · '+labels[result.status]})
      filter(result.status)
    }catch(error){
      report({type:'warning',title:'请核对最新批次状态后再操作',description:error.message})
    }finally{
      lock.current=false
      save(false)
      select(null)
      reload(n=>n+1)
    }
  }
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Select aria-label="结算状态" value={status} onChange={filter} style={{width:160}}
        options={Object.entries({'':'全部状态',...labels}).map(([value,label])=>({value,label}))}/>
      <Button onClick={()=>reload(n=>n+1)}>刷新</Button>
      {allowed && <><DatePicker.RangePicker value={dates} onChange={range}/>
        <Button disabled={!dates} type="primary" onClick={()=>select({create:true,period_start:dates[0].format('YYYY-MM-DD'),period_end:dates[1].format('YYYY-MM-DD')})}>新建结算</Button></>}
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {rows===false && <Alert type="error" title="批次加载失败，请刷新"/>}
    <Table rowKey="id" loading={rows===null} dataSource={rows||[]} scroll={{x:820}} footer={()=>'显示当前筛选下最近 50 个批次'} columns={[
      {title:'批次号',dataIndex:'batch_no'},
      {title:'结算周期',render:(_,r)=>period(r)},
      {title:'跑腿员',dataIndex:'runner_count'},
      {title:'订单数',dataIndex:'order_count'},
      {title:'应付',dataIndex:'total_cents',render:money},
      {title:'状态',dataIndex:'status',render:s=>labels[s]||s},
      {title:'操作',render:(_,r)=><Button type="link" onClick={()=>select(r)}>核对明细</Button>}
    ]}/>
    <Modal open={!!row} title={row?.batch_no || '新建结算'} onCancel={()=>{if(!saving)select(null)}}
      footer={allowed && action ? undefined:null} okText={action} confirmLoading={saving}
      okButtonProps={{disabled:!!mismatch,danger:row?.status==='pending'}} onOk={submit}>
      {row && <><p>{period(row)} · {row.create?(scope?'当前校区':'全部校区'):row.campus_id==null?'跨校区':'校区 #'+row.campus_id}</p>
        {row.create?<Alert title="按完成日期归集尚未结算的代取单，生成草稿后需单独确认和打款。"/>:<>
          <p>{row.runner_count} 人 · {row.order_count} 单 · 合计 <strong>{money(row.total_cents)}</strong></p>
          <Table size="small" rowKey="id" dataSource={row.items} pagination={{pageSize:6}} columns={[
            {title:'跑腿员编号',dataIndex:'runner_user_id'},
            {title:'单数',dataIndex:'order_count'},
            {title:'金额',dataIndex:'amount_cents',render:money},
            {title:'入账',dataIndex:'status',render:s=>s==='paid'?'已入账':'待入账'}
          ]}/>
          {mismatch?<Alert type="error" title="批次与明细不一致，已禁止操作"/>:row.status==='pending' && allowed && <Alert type="warning" title="确认打款将直接增加跑腿员钱包余额，请核对每笔金额。"/>}
        </>}
      </>}
    </Modal>
  </Space>
}
