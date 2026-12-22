import {RecordsTable, RecordDetails} from './Records.jsx'
import React,{useEffect,useState} from 'react'
import {Alert,Button,Card,Descriptions,Input,Space,Table,Tabs} from 'antd'
import {adminRequest,getManagedOrder,listManagedOrders} from '../../admin-web/src/api/admin'
import {businessLabel,orderStatusLabels} from '../../admin-web/src/constants/businessLabels'

const money=n=>'¥'+(n/100).toFixed(2)
const refundStates={submitted:'待审核',awaiting_return:'待退货',return_in_transit:'退货在途',processing:'渠道处理中',succeeded:'退款完成',failed:'退款失败',cancelled:'已撤销',closed:'已关闭',rejected:'已拒绝'}
const paid=o=>o.paid_wallet_amount+o.paid_external_amount
const returned=o=>o.refunded_wallet_amount+o.refunded_external_amount
const summary=o=>[
  {key:'paid',label:'实付',children:money(paid(o))},
  {key:'returned',label:'累计实退',children:money(returned(o))},
  {key:'net',label:'净额',children:money(paid(o)-returned(o))},
  {key:'wallet',label:'钱包实付 / 实退',children:money(o.paid_wallet_amount)+' / '+money(o.refunded_wallet_amount)},
  {key:'external',label:'渠道实付 / 实退',children:money(o.paid_external_amount)+' / '+money(o.refunded_external_amount)},
  {key:'points',label:'积分支付 / 退回',children:o.paid_points+' / '+o.refunded_points}
]

export default function OrderCheck({Original,sales,review,path}){
  return <Tabs destroyOnHidden defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:sales?'售后处理':'订单处理',children:<Original/>},
    {key:'check',label:'订单与退款核对',children:<Lookup review={review}/>}
  ]}/>
}

function Lookup({review}){
  const [query,change]=useState({page:1})
  const [rows,load]=useState(null)
  const [target,open]=useState(null)
  const [detail,show]=useState(null)
  const [refunds,report]=useState(null)
  useEffect(()=>{
    let active=true
    load(null)
    listManagedOrders({...query,page_size:20}).then(data=>{
      if(active)load(data)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query])
  useEffect(()=>{
    if(!target)return
    let active=true
    getManagedOrder(target.id).then(data=>{
      if(active)show(data)
    }).catch(()=>{if(active)show(false)})
    if(review)adminRequest('/admin/refunds?order_no='+encodeURIComponent(target.order_no)).then(data=>{
      if(active)report(data.order_no===target.order_no?data:false)
    }).catch(()=>{if(active)report(false)})
    return ()=>{active=false}
  },[target,review])
  function inspect(row){
    report(null)
    show(null)
    open({...row})
  }
  const completed=refunds?.items?.filter(r=>r.status==='succeeded') || []
  const checks=detail && refunds ? [
    ['现金合计','refund_cash_amount',returned(detail)],
    ['钱包','refund_wallet_amount',detail.refunded_wallet_amount],
    ['外部渠道','refund_external_amount',detail.refunded_external_amount],
    ['积分','refund_points',detail.refunded_points]
  ] : []
  const differences=checks.flatMap(([label,key,expected])=>{
    if(!Number.isSafeInteger(expected) || completed.some(r=>!Number.isSafeInteger(r[key])))return [label+'数据不完整']
    const actual=completed.reduce((sum,r)=>sum+r[key],0)
    const format=key==='refund_points'?String:money
    return actual===expected?[]:[label+'不一致，已完成明细 '+format(actual)+'，订单累计 '+format(expected)]
  })
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Input.Search maxLength={100} placeholder="输入订单号" allowClear onSearch={v=>change({keyword:v.trim(),page:1})}/>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {rows===false && <Alert type="error" title="订单加载失败，请刷新或核对权限"/>}
    <RecordsTable label="订单核对列表" minWidth={800} dataSource={rows?.items||[]} loading={rows===null}
      pagination={{current:query.page,pageSize:20,total:rows?.pagination?.total||0,showSizeChanger:false,onChange:page=>change({...query,page})}}
      columns={[
        {title:'订单号',dataIndex:'order_no'},
        {title:'状态',dataIndex:'status',render:v=>businessLabel(orderStatusLabels,v)},
        {title:'实付',render:(_,o)=>money(paid(o))},
        {title:'累计实退',render:(_,o)=>money(returned(o))},
        {title:'净额',render:(_,o)=>money(paid(o)-returned(o))},
        {title:'操作',render:(_,o)=><Button type="link" onClick={()=>inspect(o)}>核对流水</Button>}
      ]}/>
    <RecordDetails open={!!target} title={target?.order_no} size="large" onClose={()=>open(null)}
      extra={<Button onClick={()=>inspect(target)}>重新核对</Button>}>
      {detail===false?<Alert type="error" title="订单详情不可用"/>:!detail?<p>读取订单中…</p>:<>
        <Descriptions bordered column={{xs:1,sm:2,lg:3}} items={summary(detail)}/>
        <h3>商品与售后数量</h3>
        <Table size="small" rowKey="id" dataSource={detail.items} pagination={false} scroll={{x:540}} columns={[
          {title:'商品',dataIndex:'product_name'},
          {title:'购买',dataIndex:'quantity'},
          {title:'已退',dataIndex:'refunded_quantity'},
          {title:'退款中',dataIndex:'pending_refund_quantity'},
          {title:'换货中',dataIndex:'active_exchange_quantity'}
        ]}/>
        <h3>退款与库存回补</h3>
        {!review?<Alert title="查看退款明细需要售后审核权限"/>:refunds===false?
          <Alert type="error" title="退款明细读取失败，请重新核对"/>:!refunds?<p>读取退款中…</p>:<>
          {differences.map(text=><Alert key={text} type="warning" title={text}/>)}
          {!refunds.items.length && <p>当前订单无退款记录</p>}
          {refunds.items.map(r=><Card key={r.refund_no} size="small" title={r.refund_no}
            extra={refundStates[r.status]||r.status} style={{marginBottom:12}}>
            <p>申请金额 {money(r.refund_cash_amount)} · {r.refund_points} 积分 · {r.coupon_returned?'已退券':refunds.coupon_used?'暂无退券记录':'未用券'}</p>
            <p>库存回补流水 · 平台 {r.platform_restock} 件 · 门店 {r.store_restock} 件</p>
            {r.completed_at && <p>完成时间 {new Date(r.completed_at).toLocaleString('zh-CN')}</p>}
          </Card>)}
        </>}
      </>}
    </RecordDetails>
  </Space>
}
