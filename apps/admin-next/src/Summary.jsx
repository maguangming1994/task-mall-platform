import React,{useEffect,useState} from 'react'
import {Alert,Button,Select,Skeleton} from 'antd'
import {TeamOutlined,UserAddOutlined,ShoppingOutlined,TrophyOutlined} from '@ant-design/icons'
import {getOperationsAnalytics} from '../../admin-web/src/api/admin'

const trends=[
 ['task_claim_trend','任务领取'],['order_trend','订单'],['dau_trend','活跃用户'],['new_user_trend','新增用户']
]
const number=value=>Number.isFinite(value)?value.toLocaleString('zh-CN'):'—'
export default function Summary({version,pages}){
 const [data,setData]=useState(null)
 const [key,choose]=useState('task_claim_trend')
 const [attempt,retry]=useState(0)
 useEffect(()=>{
   let current=true
   setData(null)
   getOperationsAnalytics().then(result=>{if(current)setData(result?.today?result:false)})
     .catch(()=>{if(current)setData(false)})
   return ()=>{current=false}
 },[version,attempt])
 if(data===null)return <Skeleton active/>
 if(!data)return <Alert type="warning" title="平台趋势暂时无法加载，仍可处理待办" action={<Button onClick={()=>retry(v=>v+1)}>重试</Button>}/>
 const today=data.today
 const list=[
  ['今日活跃用户',number(today.dau),TeamOutlined],
  ['今日新增用户',number(today.new_users),UserAddOutlined],
  ['今日任务积分',number(today.task_points_turnover),TrophyOutlined],
  ['今日商城交易额',Number.isFinite(today.mall_gmv_cents)?'¥'+(today.mall_gmv_cents/100).toLocaleString('zh-CN',{minimumFractionDigits:2,maximumFractionDigits:2}):'—',ShoppingOutlined]
 ]
 const points=data[key]||[]
 const max=Math.max(1,...points.map(p=>p.count))
 return <div className="nx-summary">
  <div className="nx-metrics">{list.map(([title,value,Icon])=>
   <div key={title}><Icon/><span>{title}</span><strong>{value}</strong></div>)}</div>
  <section>
   <header><h2>近七日趋势 <small>全平台</small></h2>
    <Select aria-label="趋势指标" value={key} onChange={choose} options={trends.map(([value,label])=>({value,label}))}/>
    {pages.some(p=>p.path==='/operations/data-board')&&<a href="#/operations/data-board">数据看板 →</a>}
   </header>
   {points.length?<div className="nx-plot">{points.map(p=><div key={p.date}>
     <strong>{number(p.count)}</strong>
     <i style={{height:Math.max(2,p.count/max*105)+'px'}}/>
     <small>{p.date}</small>
   </div>)}</div>:<p>当前指标暂无趋势数据</p>}
  </section>
 </div>
}
