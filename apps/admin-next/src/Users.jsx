import {RecordsTable, RecordDetails} from './Records.jsx'
import React,{useEffect,useState} from 'react'
import {Alert,Button,Descriptions,Empty,Input,Pagination,Select,Spin,Tag,Timeline} from 'antd'
import {SearchOutlined,ReloadOutlined,TeamOutlined,UserAddOutlined,CheckCircleOutlined,StopOutlined} from '@ant-design/icons'
import {adminRequest,userCampusHistory} from '../../admin-web/src/api/admin'
import {useAdminAuth} from '../../admin-web/src/features/auth/AdminAuthContext'
import './users.css'

const states={active:'正常',disabled:'禁用',cancelled:'注销中',merged:'已合并'}
const verification={verified:'已实名',pending:'待审核',failed:'未通过',rejected:'已驳回',not_collected:'未提交',superseded:'已替换'}
const defaults={status:'',keyword:'',verification:'',page:1,page_size:20}
const cash=value=>Number.isFinite(value)?'¥'+(value/100).toFixed(2):'—'
const date=value=>value?new Date(value).toLocaleDateString('zh-CN'):'—'
const flag=value=>value==null?'待确认':value?'是':'否'
const status=value=><Tag color={value==='active'?'green':'default'}>{states[value]||'待核对'}</Tag>

function History({id}){
 const [result,set]=useState(null)
 const [attempt,retry]=useState(0)
 useEffect(()=>{
   let live=true
   set(null)
   userCampusHistory(id).then(r=>{if(live)set(r.items)}).catch(()=>{if(live)set(false)})
   return ()=>{live=false}
 },[id,attempt])
 if(result===null)return <Spin/>
 if(!result)return <Alert type="warning" title="换校历史暂不可用" action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>
 if(!result.length)return <p>暂无换校记录</p>
 return <Timeline items={result.map(entry=>({content:<div>
   <strong>{entry.from?.name||'未绑定'} → {entry.to?.name||'未绑定'}</strong>
   <p>{date(entry.created_at)} · {entry.changed_by_admin?'管理员调整':'用户变更'}</p>
   {entry.reason}
 </div>}))}/>
}

function Profile({user,close}){
 const [history,expand]=useState(false)
 const {admin}=useAdminAuth()
 const showAssets=admin.permissions.includes('finance.manage')
 const entries=[
  ['所属学校',user.campus?.name||'未绑定'],['手机号',user.phone_masked],
  ['实名状态',verification[user.real_name_status]||'待核对'],['资料已完善',flag(user.verification?.profile)],
  ['手机已验证',flag(user.verification?.phone)],['微信已绑定',flag(user.verification?.wechat)],
  ['任务发布授权',flag(user.task_publishing_permission?.granted)],['用户等级',user.level?.name],
  ['已领取任务',user.task_metrics?.claimed],['审核通过',user.task_metrics?.approved],
  ['注册时间',date(user.created_at)],['最后登录',date(user.last_login_at)]
 ]
 if(showAssets)entries.push(['可用余额',cash(user.assets?.wallet_available_cents)],['冻结余额',cash(user.assets?.wallet_frozen_cents)],
    ['可用积分',user.assets?.points_available],['冻结积分',user.assets?.points_frozen],['可用优惠券',user.assets?.coupons_available])
 return <RecordDetails open title="用户档案" size={540} onClose={close}>
   <div className="nx-user-intro"><strong>{user.nickname||'未设置昵称'}</strong>{status(user.status)}<div>UID {user.id}</div></div>
   <Descriptions bordered size="small" column={{xs:1,sm:1,md:2,lg:2,xl:2,xxl:2}}
     items={entries.map(([label,value])=>({key:label,label,children:value??'—'}))}/>
   <Button style={{margin:'18px 0'}} onClick={()=>expand(v=>!v)}>{history?'收起换校历史':'查看换校历史'}</Button>
   {history&&<History id={user.id}/>}
 </RecordDetails>
}

export default function Users({legacy}){
 const [filters,apply]=useState(defaults)
 const [input,edit]=useState('')
 const [version,retry]=useState(0)
 const [data,set]=useState(null)
 const [user,show]=useState(null)
 const {admin}=useAdminAuth()
 const authorized=admin.permissions.some(p=>['user.view_masked','user.view_sensitive'].includes(p))
 useEffect(()=>{
   if(!authorized)return
   let live=true
   set(null)
   const params=new URLSearchParams(Object.entries(filters).filter(([,value])=>value!==''))
   adminRequest('/admin/user-center/directory?'+params).then(result=>{
     if(!live)return
     if(filters.page>1&&!result.items.length){
       apply({...filters,page:Math.max(1,Math.ceil(result.pagination.total/filters.page_size))})
       return
     }
     set(result)
   }).catch(()=>{if(live)set(false)})
   return ()=>{live=false}
 },[filters,version,authorized])
 if(!authorized)return <Alert type="warning" title="当前账号没有用户查询权限"/>
 const query=changes=>{show(null);apply({...filters,page:1,...changes})}
 const summary=data?.summary
 const counts=summary?.tab_counts
 const metrics=[['匹配用户',summary?.total,TeamOutlined],['今日注册',summary?.today_new,UserAddOutlined],
   ['正常',counts?.active,CheckCircleOutlined],['禁用',counts?.disabled,StopOutlined]]
 const columns=[
   {title:'用户 / UID',render:(_,r)=><div className="nx-uid"><strong>{r.nickname||'未设置昵称'}</strong><small>{r.id}</small></div>},
   {title:'所属学校',render:(_,r)=>r.campus?.name||'未绑定'},
   {title:'手机号',dataIndex:'phone_masked',render:v=>v||'—'},
   {title:'实名认证',dataIndex:'real_name_status',render:v=>verification[v]||'待核对'},
   {title:'账号状态',dataIndex:'status',render:status},
   {title:'注册时间',dataIndex:'created_at',render:date},
   {title:'操作',render:(_,r)=><Button type="link" onClick={()=>show(r)}>查看档案</Button>}
 ]
 return <div className="nx-users">
  <div className="nx-heading"><div><h1>用户档案</h1><span>统计按搜索词与资料条件汇总，状态筛选只影响列表。</span></div>
    <Button icon={<ReloadOutlined/>} onClick={()=>retry(n=>n+1)}>刷新</Button>
    <a href={legacy+'#/users'} target="_blank" rel="noreferrer">旧版用户管理 ↗</a>
  </div>
  <div className="nx-metrics">{metrics.map(([label,value,Icon])=><div key={label}><Icon/>{label}<strong>{value??'—'}</strong></div>)}</div>
  <section>
    <form onSubmit={e=>{e.preventDefault();query({keyword:input.trim()})}}>
      <Input prefix={<SearchOutlined/>} allowClear placeholder="昵称、UID 或手机号" maxLength={100} value={input} onChange={e=>edit(e.target.value)}/>
      <Button type="primary" htmlType="submit">搜索用户</Button>
      <Select aria-label="资料条件" value={filters.verification} onChange={verification=>query({verification})}
       options={[['','全部资料'],['verified','手机已验证且资料完整'],['partial','手机已验证，资料未完善'],['unverified','手机未验证且资料未完善']].map(([value,label])=>({value,label}))}/>
      <Button onClick={()=>{edit('');apply(defaults);retry(n=>n+1)}}>清空条件</Button>
    </form>
    <div className="nx-user-tabs">{Object.entries({'':'全部',...states}).map(([key,label])=>
      <Button type={key===filters.status?'primary':'text'} key={key} onClick={()=>query({status:key})}>{label} {counts?.[key||'all']??'—'}</Button>)}</div>
    {data===false?<Alert type="error" title="用户列表加载失败" action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:<>
     <div className="nx-wide-users"><RecordsTable label="用户档案列表" minWidth={850} columns={columns} pagination={false} dataSource={data?.items||[]} loading={data===null}/></div>
     <div className="nx-compact-users">{!data?<Spin/>:data.items.length?data.items.map(r=>
       <button key={r.id} onClick={()=>show(r)}><strong>{r.nickname||'未设置昵称'}</strong>{status(r.status)}
       <small>{r.campus?.name||'未绑定'} · {r.phone_masked||'—'}</small><small>UID {r.id}</small></button>):<Empty description="没有匹配用户"/>}</div>
     <Pagination size="small" disabled={!data} current={filters.page} pageSize={filters.page_size} total={data?.pagination.total||0}
      showSizeChanger={false} showTotal={n=>'共 '+n+' 人'} onChange={page=>query({page})}/>
    </>}
  </section>
  {user&&<Profile key={user.id} user={user} close={()=>show(null)}/>}
 </div>
}
