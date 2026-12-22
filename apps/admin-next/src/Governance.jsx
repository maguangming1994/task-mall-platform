import React,{useEffect,useRef,useState} from 'react'
import {Alert,Button,Card,Drawer,Input,Popconfirm,Select,Space,Table,Tabs} from 'antd'
import {adminRequest,getAdminCampusScope,listCommunityReports} from '../../admin-web/src/api/admin'
import {listCircleModerationLogs} from '../../admin-web/src/api/campusServices'

const time=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'未记录'
const actors={user:'用户',admin:'管理员',system:'系统'}
const reasons={spam:'垃圾广告',sexual:'色情内容',fraud:'欺诈',abuse:'辱骂',infringement:'侵权',illegal:'违法',other:'其他'}
function Compare({row,done}){
  const id=row.id
  const [scope]=useState(getAdminCampusScope)
  const [reason,choose]=useState(null)
  const [note,edit]=useState('')
  const [busy,save]=useState(false)
  const lock=useRef(false)
  const [data,load]=useState(null)
  useEffect(()=>{
    let active=true
    adminRequest('/admin/community/reports?report_id='+encodeURIComponent(id)).then(result=>{
      if(active)load(result)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[id])
  if(!data)return data===false?<Alert type="warning" title="举报可能已处理或权限变化，请刷新列表"/>:<p>读取版本中…</p>
  const before=data.reported_version,after=data.published_version
  const ready=!!reason && !!note.trim() && after?.status==='published' && !!row.content_id
  async function submit(decision){
    if(lock.current || !ready)return
    if(scope!==getAdminCampusScope())return window.location.reload()
    lock.current=true
    save(true)
    try{
      await adminRequest('/admin/community/post/'+encodeURIComponent(row.content_id)+'/moderate',{
        method:'POST',headers:{'Idempotency-Key':'report-'+crypto.randomUUID()},
        body:JSON.stringify({report_id:id,expected_version:after.version_no,decision,reason_code:reason,note:note.trim()})
      })
      done({type:'success',title:decision==='hide'?'已隐藏帖子':'已警告作者'})
    }catch{
      done({type:'warning',title:'处置未确认，请重新核对举报状态和最新版本'})
    }finally{
      lock.current=false
      save(false)
    }
  }
  return <Space orientation="vertical" style={{width:'100%'}}>
    {before && after && before.version_no!==after.version_no && <Alert showIcon type="warning" title="举报后帖子已更新，请分别核对两个版本"/>}
    {[[before,'首次举报时'],[after,'最近发布']].map(([v,label])=><Card key={label} title={label+(v?' · v'+v.version_no:'')} size="small">
      {v?<><strong>{v.title}</strong><p style={{whiteSpace:'pre-wrap',overflowWrap:'anywhere'}}>{v.content}</p></>:<p>缺少版本记录，无法还原</p>}
    </Card>)}
    {after?.status==='published' && <>
      <Select aria-label="核实原因" placeholder="选择核实后的原因" style={{width:'100%'}} disabled={busy}
        options={Object.entries(reasons).map(([value,label])=>({value,label}))} onChange={choose}/>
      <Input.TextArea placeholder="填写处置依据" rows={3} maxLength={500} disabled={busy} value={note} onChange={e=>edit(e.target.value)}/>
      <Space>{[['warning','警告作者'],['hide','隐藏帖子']].map(([decision,label])=>
        <Popconfirm key={decision} title={label+' · v'+after.version_no} okText="确认处置"
          description="将一并结束该帖全部待处理举报。隐藏帖子可能撤回发帖奖励。"
          onConfirm={()=>submit(decision)}>
          <Button danger={decision==='hide'} disabled={!ready||busy}>{label}</Button>
        </Popconfirm>)}</Space>
    </>}
  </Space>
}
function Records({logs}){
  const [query,change]=useState({page:1})
  const [rows,load]=useState(null)
  const [row,open]=useState(null)
  const [notice,report]=useState(null)
  useEffect(()=>{
    let active=true
    load(null)
    const request=logs?listCircleModerationLogs({...query,page_size:20}):listCommunityReports()
    request.then(result=>{if(active)load(result)}).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query,logs])
  const fields=logs?[
    {title:'圈子',dataIndex:'circle_name'},{title:'帖子',dataIndex:'post_title'},
    {title:'操作',dataIndex:'action_label'},{title:'执行人',render:(_,r)=>r.actor_name||actors[r.actor_type]}
  ]:[
    {title:'内容编号',dataIndex:'content_id'},
    {title:'类型',render:(_,r)=>r.content_type==='post'?'帖子':'评论'},
    {title:'原因',dataIndex:'reason_code'},
    {title:'举报说明',dataIndex:'description',ellipsis:true},
    {title:'操作',render:(_,r)=><Button type="link" onClick={()=>open(r)}>核对举报</Button>}
  ]
  return <Space orientation="vertical" style={{width:'100%'}}>
    <Space>{logs?<Select aria-label="执行人类型" style={{width:160}} value={query.actor_type||''}
      options={Object.entries({'':'全部执行人',...actors}).map(([value,label])=>({value,label}))}
      onChange={v=>change({actor_type:v||undefined,page:1})}/>:<span>最近 100 条待处理举报</span>}
      <Button onClick={()=>change({...query})}>刷新</Button></Space>
    {notice && <Alert {...notice} showIcon/>}
    {rows===false?<Alert type="error" title="读取失败，请刷新"/>:<Table rowKey="id" loading={!rows} dataSource={rows?.items||[]}
      pagination={logs?{pageSize:20,current:query.page,total:rows?.pagination.total||0,showSizeChanger:false,onChange:page=>change({...query,page})}:{}}
      scroll={{x:900}} columns={[{title:'时间',dataIndex:'created_at',render:time},...fields]}/>}
    <Drawer title="举报核对" size="large" open={!!row} onClose={()=>open(null)}>
      {row && <><p>{row.content_id} · {row.reason_code}</p><p>{row.description}</p>
        {row.content_type==='post'?<Compare key={row.id} row={row} done={result=>{open(null);report(result);change(q=>({...q}))}}/>:<a href="#/content-audit/comments">打开评论管理</a>}</>}
    </Drawer>
  </Space>
}
export default function Governance({Original,path}){
  const logs=path.startsWith('/community/circles')
  return <Tabs destroyOnHidden defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:logs?'校园圈子':'社区运营',children:<Original/>},
    {key:'check',label:logs?'圈子操作追踪':'举报版本核对',children:<Records logs={logs}/>}
  ]}/>
}
