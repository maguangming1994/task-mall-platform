import React,{useEffect,useState} from 'react'
import {Alert,Button,Checkbox,Descriptions,Input,Space,Table,Tabs} from 'antd'
import {adminRequest,listReconciliationRuns,listAdminDistributionCommissions,getAdminDistributionCommission} from '../../admin-web/src/api/admin'
import {withdrawalStatusLabels,reconciliationResolutionLabels,reconciliationResultLabels} from '../../admin-web/src/constants/businessLabels'

const money=n=>n==null?'—':'¥'+(n/100).toFixed(2)
const date=t=>t?new Date(t).toLocaleString('zh-CN',{hour12:false}):'—'
const operations={freeze:'冻结',withdrawal:'扣账',unfreeze:'解冻'}
function useRead(request,query){
  const [data,set]=useState(null)
  useEffect(()=>{
    let active=true
    set(null)
    if(query)request(query).then(result=>{if(active)set(result)}).catch(()=>{if(active)set(false)})
    return ()=>{active=false}
  },[request,query])
  return data
}
const failure=<Alert type="error" title="未能读取记录，请核对查询条件和权限后重试"/>
export default function FinanceCheck({Original,path,commission,exactOnly}){
  return <Tabs defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:commission?'分销明细':'资产与提现处理',children:<Original/>},
    ...(exactOnly?[{key:'order',label:'按单号查账',children:<ExactOrder/>}]:[]),
    {key:'check',label:commission?'佣金冲回核对':'提现资金追踪',children:commission?<Commissions/>:<Withdrawal/>},
    ...commission?[]:[{key:'bill',label:'对账差异',children:<Differences/>}]
  ]}/>
}

const readExact=q=>adminRequest('/admin/orders?order_no='+encodeURIComponent(q.number))
function ExactOrder(){
  const [query,search]=useState(null)
  const data=useRead(readExact,query)
  const row=data?.items?.[0]
  return <Space orientation="vertical" style={{width:'100%'}}>
    <Input.Search placeholder="完整商城订单号" maxLength={100} allowClear enterButton="核对订单"
      onChange={()=>search(null)} onSearch={v=>search(v.trim()?{number:v.trim()}:null)}/>
    {data===false && <Alert type="warning" title="未查到可见订单，请核对完整单号及校区"/>}
    {query && data===null && <p>正在核对…</p>}
    {query && row && <Descriptions title={row.order_no} bordered items={[
      {key:'paid',label:'现金实付',children:money(row.paid_wallet_amount+row.paid_external_amount)},
      {key:'refund',label:'现金实退',children:money(row.refunded_wallet_amount+row.refunded_external_amount)},
      {key:'points',label:'积分支付 / 退回',children:row.paid_points+' / '+row.refunded_points}
    ]}/>}
  </Space>
}

const readWithdrawal=q=>adminRequest('/admin/wallet-withdrawals?withdrawal_no='+encodeURIComponent(q.number))
function Withdrawal(){
  const [query,search]=useState(null)
  const row=useRead(readWithdrawal,query)
  const entries=row?.entries||[]
  const released=['rejected','failed','cancelled'].includes(row?.status)
  const paid=['completed','succeeded'].includes(row?.status)
  const amount=row?.requested_amount
  const valid=row && entries.length===(paid||released?2:1) &&
    entries[0].transaction_type==='freeze' && entries[0].change_available_cents===-amount &&
    entries[0].change_frozen_cents===amount && amount===row.fee_amount+row.received_amount &&
    (!(released||paid) || (entries[1].transaction_type===(paid?'withdrawal':'unfreeze') &&
      entries[1].change_frozen_cents===-amount && entries[1].change_available_cents===(paid?0:amount)))
  return <Space orientation="vertical" style={{width:'100%'}} size="middle">
    <Input.Search style={{maxWidth:440}} maxLength={100} placeholder="完整提现单号" allowClear enterButton="查询流水"
      loading={!!query && row===null} onSearch={value=>search(value.trim()?{number:value.trim()}:null)}/>
    {row===false && failure}
    {row && <>
      <h3>{row.withdrawal_no} · {withdrawalStatusLabels[row.status]||row.status}</h3>
      <Descriptions bordered items={[
        {key:'amount',label:'申请金额',children:money(amount)},
        {key:'fee',label:'手续费',children:money(row.fee_amount)},
        {key:'net',label:'应付金额',children:money(row.received_amount)}
      ]}/>
      <Alert type={valid?'info':'warning'} showIcon title={!valid?'流水与申请不符，请复核原始记录':released?'已核对冻结与原额解冻':paid?'已核对冻结与扣账':'已冻结，尚未确认出款'}/>
      <Table rowKey="public_id" dataSource={entries} pagination={false} scroll={{x:700}} columns={[
        {title:'流水号',dataIndex:'public_id'},
        {title:'动作',dataIndex:'transaction_type',render:v=>operations[v]||v},
        {title:'可用变动',dataIndex:'change_available_cents',render:money},
        {title:'冻结变动',dataIndex:'change_frozen_cents',render:money},
        {title:'时间',dataIndex:'created_at',render:date}
      ]}/>
    </>}
  </Space>
}

function Differences(){
  const [query,refresh]=useState({})
  const [all,include]=useState(false)
  const data=useRead(listReconciliationRuns,query)
  const rows=(data?.items||[]).flatMap(run=>run.entries.filter(e=>e.result!=='matched' && (all||e.resolution_status==='open'))
    .map(e=>({...e,day:run.business_date,provider:run.provider})))
  return <Space orientation="vertical" style={{width:'100%'}}>
    <Space><Checkbox checked={all} onChange={e=>include(e.target.checked)}>包含已处理差异</Checkbox>
      <Button onClick={()=>refresh({})}>刷新对账</Button></Space>
    {data===false?failure:<Table rowKey="id" loading={!data} dataSource={rows} scroll={{x:1020}} columns={[
      {title:'账单日期',dataIndex:'day'},{title:'渠道',dataIndex:'provider'},{title:'支付单号',dataIndex:'payment_no'},
      {title:'渠道流水',dataIndex:'provider_trade_no',render:v=>v||'—'},
      {title:'渠道金额',dataIndex:'provider_amount',render:money},{title:'本地金额',dataIndex:'local_amount',render:money},
      {title:'渠道 / 本地状态',render:(_,r)=>(r.provider_state||'—')+' / '+(r.local_state||'—')},
      {title:'差异',dataIndex:'result',render:v=>reconciliationResultLabels[v]||v},
      {title:'处理',dataIndex:'resolution_status',render:v=>reconciliationResolutionLabels[v]||v}
    ]}/>}
  </Space>
}

function Reversals({id}){
  const data=useRead(getAdminDistributionCommission,id)
  return data===false?failure:<Table rowKey="refund_item_id" size="small" loading={!data} dataSource={data?.reversals||[]} columns={[
    {title:'退款明细编号',dataIndex:'refund_item_id'},{title:'退款金额',dataIndex:'refund_cash_amount',render:money},
    {title:'冲回金额',dataIndex:'reversal_amount',render:money},{title:'回收金额',dataIndex:'recovered_amount',render:money},
    {title:'发生时间',dataIndex:'created_at',render:date}
  ]}/>
}
function Commissions(){
  const [query,change]=useState({page:1,page_size:20,unrecovered:1})
  const data=useRead(listAdminDistributionCommissions,query)
  return <Space orientation="vertical" style={{width:'100%'}}>
    <Space wrap>
      <Input.Search allowClear placeholder="订单号" onSearch={v=>change({...query,page:1,order_no:v.trim()})}/>
      <Checkbox checked={!!query.unrecovered} onChange={e=>change({...query,page:1,unrecovered:e.target.checked?1:undefined})}>仅看未追回</Checkbox>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {data===false?failure:<Table rowKey="id" loading={!data} dataSource={data?.items||[]} scroll={{x:960}}
      expandable={{expandedRowRender:r=><Reversals id={r.id}/>,rowExpandable:r=>r.reversal_amount>0}}
      pagination={{current:query.page,pageSize:20,showSizeChanger:false,total:data?.pagination.total||0,onChange:page=>change({...query,page})}}
      columns={[
        {title:'订单号',dataIndex:'order_no'},{title:'商品',dataIndex:'product_name'},{title:'层级',dataIndex:'level'},
        {title:'原佣金',dataIndex:'commission_amount',render:money},{title:'钱包入账',dataIndex:'wallet_credited_amount',render:money},
        {title:'应冲回',dataIndex:'reversal_amount',render:money},{title:'已追回',dataIndex:'recovered_amount',render:money},
        {title:'未追回',dataIndex:'unrecovered_amount',render:money}
      ]}/>}
  </Space>
}
