import React,{useState,useEffect,useRef} from 'react'
import {Alert,Button,DatePicker,Input,Modal,Select,Space,Table,Tabs} from 'antd'
import {adminRequest,getAdminCampusScope,listManagedTasks,transitionManagedTask} from '../../admin-web/src/api/admin'
import {listCarpoolTrips} from '../../admin-web/src/api/campusServices'
import {listRewardBudgetPools} from '../../admin-web/src/api/admin'
import {amounts,summarizePools} from './pools.mjs'

function Budgets(){
  const [version,refresh]=useState(0)
  const [rows,set]=useState(null)
  useEffect(()=>{
    let active=true
    set(null)
    listRewardBudgetPools().then(data=>{
      if(active)set(summarizePools(data.items))
    }).catch(()=>{if(active)set(false)})
    return ()=>{active=false}
  },[version])
  const columns=amounts.map((key,i)=>({title:['总额','锁定','已发','可用'][i],dataIndex:key,
    render:(v,r)=>r.asset_type==='wallet_cash'?'¥'+(v/100).toFixed(2):v+(r.asset_type==='points'?' 积分':' 张')}))
  return <Space orientation="vertical" style={{width:'100%'}}>
    <Space wrap><Button onClick={()=>refresh(n=>n+1)}>刷新预算</Button>共享池按编号只计一次，可用额取自预算服务。</Space>
    {rows===false?<Alert type="error" title="预算读取失败或快照不一致，请刷新后核对"/>:
      <Table rowKey="id" loading={!rows} dataSource={rows||[]} scroll={{x:800}}
        expandable={{expandedRowRender:r=><Table rowKey="id" size="small" dataSource={r.items}
          columns={[{title:'池名称',dataIndex:'name'},{title:'编号',dataIndex:'id'},...columns]}/>}}
        columns={[{title:'资产',render:(_,r)=>r.asset_type==='coupon'?'券模板 '+r.coupon_template_id:r.asset_type==='points'?'积分':'钱包余额'},
          {title:'预算池数',render:(_,r)=>r.items.length},...columns]}/>}
  </Space>
}

const kinds={errand:'普通跑腿',lost_found:'失物招领',teamup:'组队拼单'}
const trips={open:'招募中',full:'已满员',closed:'已关闭',cancelled:'已取消',completed:'已完成'}
const tasks={draft:'草稿',pending_approval:'待复核',scheduled:'已排期',published:'发布中',paused:'已暂停',closed:'已结束',archived:'已归档'}
const stamp=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'—'
const route=r=>r.origin+' → '+r.destination
const seats=r=>r.seats_taken+' / '+r.seats_total
const actions={close:'关闭行程',pause:'暂停发布',resume:'恢复发布'}

import {Activities} from '../../admin-web/src/features/growth/MealDraws'
export default function CampusLife({Tasks,meals,...props}){
  if(!Tasks)return <Records {...props}/>
  return <Tabs destroyOnHidden items={[
    {key:'all',label:'全部任务',children:<Tasks/>},
    ...(meals?[{key:'meals',label:'霸王餐抽奖',children:<Activities key={props.scope}/>}]:[]),
    {key:'pools',label:'预算总览',children:<Budgets/>},
    ...Object.entries(kinds).map(([key,label])=>({key,label,children:<Records {...props} kind={key}/>}))
  ]}/>
}

function Records({kind,allowed,scope}){
  const [query,change]=useState({})
  const [rows,load]=useState(null)
  const [record,open]=useState(null)
  const [reason,edit]=useState('')
  const [busy,save]=useState(false)
  const [notice,report]=useState(null)
  const lock=useRef(false)
  const states=kind?tasks:trips
  useEffect(()=>{
    let active=true
    load(null)
    const request=kind?listManagedTasks():listCarpoolTrips(query)
    request.then(({items})=>{
      if(!active)return
      load(kind?items.filter(r=>r.category===kind && (!query.status || r.status===query.status) &&
        (!query.keyword || r.title.includes(query.keyword))):items)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[kind,query])
  const action=allowed && record && (kind?
    (record.status==='paused'?'resume':['published','scheduled'].includes(record.status)?'pause':null):
    (['open','full'].includes(record.status)?'close':null))
  async function submit(){
    if(!action || !reason.trim() || lock.current)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      if(kind)await transitionManagedTask(record.id,action,reason.trim())
      else await adminRequest('/admin/carpool/trips/'+encodeURIComponent(record.id)+'/close',{
        method:'POST',body:JSON.stringify({reason:reason.trim(),expected_status:record.status,expected_seats:record.seats_taken})
      })
      report({type:'success',title:actions[action]+'成功'})
    }catch(error){
      report({type:'warning',title:'操作未确认，请核对最新状态',description:error.message})
    }finally{
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  const fields=kind?[
    {title:'任务名称',dataIndex:'title'},
    {title:'奖励名额',dataIndex:'reward_quota_total'},
    {title:'领取截止',dataIndex:'claim_ends_at',render:stamp},
    {title:'提交截止',dataIndex:'submit_ends_at',render:stamp}
  ]:[
    {title:'行程',render:(_,r)=>route(r)},
    {title:'发起人',render:(_,r)=>r.creator?.nickname || '—'},
    {title:'出发时间',dataIndex:'depart_at',render:stamp},
    {title:'报名 / 座位',render:(_,r)=>seats(r)}
  ]
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Input.Search allowClear maxLength={60} placeholder={kind?'任务名称':'出发地或目的地'} onSearch={v=>change({...query,keyword:v.trim()||undefined})}/>
      <Select aria-label="筛选状态" value={query.status||''} style={{width:140}}
        options={Object.entries({'':'全部状态',...states}).map(([value,label])=>({value,label}))}
        onChange={status=>change({...query,status:status||undefined})}/>
      {!kind && <DatePicker placeholder="出发日期" onChange={d=>change({...query,date:d?.format('YYYY-MM-DD')})}/>}
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {rows===false && <Alert title="加载失败，请刷新重试" type="error"/>}
    <Table key={JSON.stringify(query)} loading={rows===null} rowKey="id" dataSource={rows||[]} scroll={{x:850}}
      footer={kind?undefined:()=>'显示筛选结果中最近创建的 200 条行程'}
      columns={[...fields,{title:'状态',dataIndex:'status',render:s=>states[s]||s},
      {title:'操作',render:(_,r)=><Button type="link" onClick={()=>{open(r);edit('')}}>查看详情</Button>}]}/>
    <Modal open={!!record} title={record && (kind?record.title:route(record))}
      onCancel={()=>{if(!busy)open(null)}} onOk={submit} footer={action?undefined:null}
      okText={actions[action]} confirmLoading={busy} okButtonProps={{disabled:!reason.trim(),danger:action!=='resume'}}>
      {record && (kind?<><p>{kinds[kind]} · {states[record.status]} · {record.reward_quota_total} 个奖励名额</p>
        <p>{record.description}</p><p>领取截止 {stamp(record.claim_ends_at)} · 提交截止 {stamp(record.submit_ends_at)}</p></>:
        <><p>{stamp(record.depart_at)} 出发 · 已报名 {seats(record)}</p>
          <p>{record.description}</p>
          <Table size="small" rowKey="user_id" dataSource={record.participants} pagination={{pageSize:5}}
            columns={[{title:'报名用户编号',dataIndex:'user_id'},{title:'备注',dataIndex:'remark',render:v=>v||'—'}]}/>
          {action && <Alert type="warning" title="关闭后将停止报名，请先核实已报名人员的安排。"/>}</>)}
      {action && <Input.TextArea rows={3} maxLength={255} disabled={busy} placeholder="填写处理原因（必填）" value={reason} onChange={e=>edit(e.target.value)}/>}
    </Modal>
  </Space>
}
