import React,{useEffect,useRef,useState} from 'react'
import {Alert,Button,Input,Modal,Select,Space,Table,Tabs,Tag} from 'antd'
import {getAdminCampusScope,listNotificationDeliveries,retryNotificationDelivery} from '../../admin-web/src/api/admin'

const states={sent:'已发送',failed:'投递失败',retrying:'已排队',scheduled:'定时待发',processing:'处理中',pending:'待发送',skipped:'已跳过'}
const channels={in_app:'站内信',wechat_mini:'小程序订阅',wechat_oa:'公众号订阅',sms:'短信'}
const options=dict=>Object.entries(dict).map(([value,label])=>({value,label}))
const date=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'—'

function Queue({scope}){
  const [query,change]=useState({status:'',channel:''})
  const [data,load]=useState(null)
  const [item,open]=useState(null)
  const [reason,edit]=useState('')
  const [busy,save]=useState(false)
  const [notice,report]=useState(null)
  const lock=useRef(false)
  useEffect(()=>{
    let active=true
    load(null)
    listNotificationDeliveries({...query,limit:200}).then(result=>{
      if(active)load(result)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query])
  const valid=Array.from(reason.trim()).length>=5 && item?.status==='failed'
  async function retry(){
    if(!valid || lock.current)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      const result=await retryNotificationDelivery(item.id,reason.trim())
      report({type:'info',title:item.title+' · '+(states[result.status]||'请核对最新状态')})
    }catch{
      report({type:'warning',title:'重试未确认，请查看最新状态，避免重复投递。'})
    }finally{
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Select aria-label="投递状态" style={{width:150}} value={query.status} options={options({'':'失败及已排队',all:'全部状态',...states})}
        onChange={status=>change({...query,status})}/>
      <Select aria-label="投递渠道" style={{width:150}} value={query.channel} options={options({'':'全部渠道',...channels})}
        onChange={channel=>change({...query,channel})}/>
      <Input.Search allowClear maxLength={100} placeholder="标题或场景编码" onSearch={v=>change({...query,keyword:v.trim()})}/>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {data===false?<Alert type="error" title="投递记录加载失败，请刷新"/>:
      <Table rowKey="id" loading={!data} dataSource={data?.items||[]} scroll={{x:1050}}
        footer={()=>'显示筛选后最近 200 条投递记录，每个渠道独立计算结果。'}
        columns={[
          {title:'通知',render:(_,r)=><>{r.title}<br/><small>{r.scene_code}</small></>},
          {title:'渠道',dataIndex:'channel',render:v=>channels[v]||v},
          {title:'状态',dataIndex:'status',render:v=><Tag color={v==='failed'?'red':v==='retrying'?'gold':'default'}>{states[v]||v}</Tag>},
          {title:'重试次数',dataIndex:'retry_count'},
          {title:'下次尝试',dataIndex:'next_retry_at',render:date},
          {title:'渠道反馈',render:(_,r)=>r.error_message||r.error_code||'—'},
          {title:'操作',render:(_,r)=>r.status==='failed'?<Button onClick={()=>{edit('');open(r)}}>重新投递</Button>:'—'}
        ]}/>}
    <Modal open={!!item} title="核对失败渠道" onCancel={()=>{if(!busy)open(null)}} onOk={retry}
      okText="确认重试" okButtonProps={{disabled:!valid}} confirmLoading={busy}>
      {item && <><p>{item.title} · {channels[item.channel]||item.channel}</p>
        <p>{item.error_message||item.error_code||'无失败说明'}</p>
        <Input.TextArea value={reason} disabled={busy} rows={3} maxLength={500} showCount
          placeholder="请填写已核实的情况及重试原因，至少 5 个字" onChange={e=>edit(e.target.value)}/></>}
    </Modal>
  </Space>
}
export default function Deliveries({Original,scope}){
  return <Tabs items={[
    {key:'queue',label:'投递追踪',children:<Queue scope={scope}/>},
    {key:'config',label:'消息运营与模板（兼容页）',children:<Original/>}
  ]}/>
}
