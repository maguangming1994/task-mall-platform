import React,{useEffect,useState} from 'react'
import {Alert,Button,Descriptions,Space,Table,Tabs,Tag} from 'antd'
import {getCpsSettings,getOperationsAnalytics,getReleaseControl,listNotificationCampaigns} from '../../admin-web/src/api/admin'
import {listAiLabTasks} from '../../admin-web/src/api/aiLab'

const time=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'无记录'
const channels={in_app:'站内信',wechat:'微信',sms:'短信'}
const statuses={failed:'失败',scheduled:'定时待发',sent:'已发送',sending:'发送中',cancelled:'已取消',completed:'已完成'}
const modes={enabled:'开启',disabled:'关闭',inherit:'继承',percentage:'按比例'}
const cost=n=>n==null?'无记录':'¥'+(n/1000000).toFixed(6)
const plans={
  '/operations/campaigns':{name:'营销触达核对',permission:'operations.manage',read:listNotificationCampaigns,
    rows:d=>d.items,columns:[
      {title:'活动',dataIndex:'name'},{title:'通知标题',dataIndex:'title'},
      {title:'渠道',dataIndex:'channels',render:values=>values.map(v=>channels[v]||v).join('、')},
      {title:'计划时间',dataIndex:'scheduled_at',render:time},
      {title:'状态',dataIndex:'status',render:v=>statuses[v]||v},
      {title:'目标人数',dataIndex:'recipient_count'},{title:'已发送',dataIndex:'sent_count'}
    ],note:'平台活动按批次统计，单个渠道的结果请查消息投递记录。'},
  '/operations/data-board':{name:'平台告警',permission:'operations.manage',read:getOperationsAnalytics,
    rows:d=>d.alerts.map((a,i)=>({...a,id:i})),columns:[
      {title:'级别',dataIndex:'level',render:v=><Tag color={v==='critical'?'red':v==='warning'?'orange':'blue'}>{{critical:'紧急',warning:'警告',info:'提示'}[v]||v}</Tag>},
      {title:'告警内容',dataIndex:'text'},{title:'发生时间',dataIndex:'at',render:time}
    ],note:'以下为平台汇总，不按当前校区拆分。'},
  '/operations/release-control':{name:'各端开关核对',permission:'deployment.manage',read:getReleaseControl,
    rows:d=>d.feature_flags.map(r=>({...r,id:r.code})),columns:[
      {title:'功能',dataIndex:'name'},{title:'编码',dataIndex:'code'},
      {title:'基础配置',render:(_,r)=>r.mode==='percentage'?r.rollout_percentage+'%':modes[r.mode]||r.mode},
      ...['h5','wechat-mini'].map(k=>({title:k==='h5'?'H5':'小程序',key:k,render:(_,r)=>modes[r.platform_modes?.[k]||'inherit']})),
      {title:'版本',dataIndex:'version'},{title:'更新时间',dataIndex:'updated_at',render:time}
    ],note:'显示各端配置，实际可用性还取决于投放人群和灰度规则。'},
  '/ai-lab/tasks':{name:'失败与成本核对',permission:'ai_lab.task_view',read:page=>listAiLabTasks({status:'failed',page,page_size:20}),
    rows:d=>d.items,columns:[
      {title:'任务',dataIndex:'title'},{title:'能力',dataIndex:'capability'},
      {title:'失败阶段',dataIndex:'stage'},{title:'错误码',dataIndex:'error_code'},
      {title:'预估成本',dataIndex:'estimated_cost_micros',render:cost},
      {title:'实际成本',dataIndex:'actual_cost_micros',render:cost},
      {title:'结束时间',dataIndex:'finished_at',render:time}
    ],note:'仅显示失败任务。发起新任务前请核实上游结果及额度退回记录。'},
  '/cps/settings':{name:'接入状态',permission:'cps.view',read:getCpsSettings}
}
function Check({plan}){
  const [query,change]=useState({page:1})
  const [data,load]=useState(null)
  useEffect(()=>{
    let active=true
    load(null)
    plan.read(query.page).then(result=>{if(active)load(result)}).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query,plan])
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap><Button onClick={()=>change({...query})}>刷新记录</Button>{plan.note}</Space>
    {data===false?<Alert type="error" title="读取失败，请检查权限并刷新"/>:!data?<p>读取中…</p>:
      plan.rows?<>{data.generated_at && <p>数据生成时间 {time(data.generated_at)}</p>}
        <Table rowKey="id" columns={plan.columns} dataSource={plan.rows(data)} scroll={{x:900}}
          pagination={data.pagination?{pageSize:20,current:query.page,total:data.pagination.total,showSizeChanger:false,onChange:page=>change({page})}:{}}/></>:
      <><Alert type={data.ready && data.enabled && data.mode==='live'?'info':'warning'} showIcon
          title={data.mode==='mock'?'模拟模式，未连接真实渠道':!data.enabled?'渠道未启用':data.ready?'配置已就绪，需另行核实连通性':'配置尚未就绪'}/>
        <Descriptions bordered items={[
          {key:'mode',label:'运行模式',children:data.mode==='live'?'正式':'模拟'},
          {key:'key',label:'签名密钥',children:data.app_secret?.configured?'已配置':'未配置'},
          {key:'slot',label:'推广位',children:data.promotion_id?'已配置':'未配置'},
          {key:'callback',label:'回调地址',children:data.callback_url?'已配置':'未配置'},
          {key:'timeout',label:'超时',children:data.timeout_seconds+' 秒'},
          {key:'tested',label:'上次测试',children:time(data.last_tested_at)}
        ]}/>
      </>}
  </Space>
}
export default function OperationsCheck({Original,path,route,permissions}){
  const plan=plans[route.path]
  if(!plan || !permissions.includes(plan.permission))return <Original/>
  return <Tabs defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:route.title,children:<Original/>},
    {key:'check',label:plan.name,children:<Check plan={plan}/>}
  ]}/>
}
