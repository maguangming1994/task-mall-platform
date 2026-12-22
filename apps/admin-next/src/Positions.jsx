import React,{useEffect,useState} from 'react'
import {Alert,Button,Input,Select,Space,Table,Tabs} from 'antd'
import {adminRequest} from '../../admin-web/src/api/admin'

const reasons={released:'主动放弃',expired:'到期关闭',task_closed:'任务关闭',team_closed:'团队停用',membership_ended:'成员资格结束',unknown:'原因未记录'}
const statuses={pending:'待审核',approved:'已通过',rejected:'已驳回'}
const format=value=>value?new Date(value).toLocaleString('zh-CN',{hour12:false}):'未记录'
function deadline(r){
  const dates=[r.expires_at,r.task_end].filter(Boolean).map(Date.parse).filter(Number.isFinite)
  return dates.length?Math.min(...dates):null
}
function Submissions({row}){
  return <>
    <p>推广位期限 {format(row.expires_at)} · 任务期限 {format(row.task_end)} · 关闭时间 {format(row.closed_at)}</p>
    <Table rowKey="public_id" size="small" dataSource={row.submissions} pagination={{pageSize:5}} columns={[
      {title:'交单编号',dataIndex:'public_id'},
      {title:'提交时间',dataIndex:'created_at',render:format},
      {title:'审核',dataIndex:'status',render:v=>statuses[v]||v},
      {title:'已核定佣金',render:(_,r)=>r.status==='approved'?'¥'+(r.commission_cents/100).toFixed(2):'—'},
      {title:'结算',render:(_,r)=>r.settled_at?format(r.settled_at):r.status==='approved'?'待结算':'—'}
    ]}/>
  </>
}

function History(){
  const [query,change]=useState({page:1})
  const [data,load]=useState(null)
  useEffect(()=>{
    let active=true
    load(null)
    const params=new URLSearchParams(Object.entries(query).filter(([,v])=>v))
    adminRequest('/admin/push/positions?'+params).then(result=>{
      if(active)load(result)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query])
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Input.Search placeholder="推广任务或关键词" maxLength={60} allowClear onSearch={v=>change({...query,page:1,keyword:v.trim()})}/>
      <Select aria-label="推广位状态" style={{width:170}} value={query.reason||query.status||''}
        options={Object.entries({'':'全部推广位',active:'占用中',closed:'全部已关闭',...reasons}).map(([value,label])=>({value,label}))}
        onChange={v=>change({page:1,keyword:query.keyword,...(v in reasons?{reason:v}:{status:v})})}/>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {data===false?<Alert type="error" title="推广位读取失败，请刷新"/>:
      <Table dataSource={data?.items||[]} rowKey="id" loading={!data} scroll={{x:960}}
        expandable={{expandedRowRender:r=><Submissions row={r}/>}}
        pagination={{pageSize:20,current:query.page,total:data?.pagination.total||0,showSizeChanger:false,onChange:page=>change({...query,page})}}
        columns={[
          {title:'推广任务',dataIndex:'task'},{title:'成员',dataIndex:'member'},{title:'关键词',dataIndex:'keyword'},
          {title:'最早截止',render:(_,r)=>format(deadline(r))},
          {title:'推广位状态',render:(_,r)=>r.status==='closed'?(reasons[r.close_reason]||reasons.unknown):
            deadline(r)!=null && deadline(r)<=Date.now()?'已到期，待关闭':'占用中'},
          {title:'关闭时间',dataIndex:'closed_at',render:v=>v?format(v):'—'},
          {title:'交单 / 待审核',render:(_,r)=>r.submissions.length+' / '+r.submissions.filter(s=>s.status==='pending').length}
        ]}/>}
  </Space>
}
export default function Positions({Original,path}){
  return <Tabs defaultActiveKey={path.endsWith('?positions')?'history':'manage'} items={[
    {key:'manage',label:'申请与交单审核',children:<Original/>},
    {key:'history',label:'推广位追踪',children:<History/>}
  ]}/>
}
