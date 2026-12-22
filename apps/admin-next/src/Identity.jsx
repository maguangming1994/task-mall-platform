import React,{useEffect,useRef,useState} from 'react'
import {Alert,Button,Descriptions,Input,Modal,Radio,Space,Table,Tag} from 'antd'
import {getAdminCampusScope,listIdentityVerifications,reviewIdentityVerification} from '../../admin-web/src/api/admin'

const states={pending:'待人工复核',provider_error:'服务商异常',failed:'未通过',verified:'已认证'}
const failures={identity_mismatch:'姓名与证件不匹配',manual_rejected:'人工驳回',superseded:'已由新申请替代'}
const time=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'—'
function outcome(row){
  if(row.status==='provider_error')return '核验服务不可用，恢复后可让用户重试'
  if(row.status==='pending')return row.failure_code==='provider_unavailable'?'自动核验异常，已转人工':'人工审核申请'
  if(row.status==='verified')return row.reviewed_at?'人工通过':'自动通过'
  return failures[row.failure_code]||'未记录具体原因'
}

export default function Identity({scope}){
  const [query,change]=useState({page:1})
  const [data,load]=useState(null)
  const [row,open]=useState(null)
  const [decision,choose]=useState(null)
  const [note,edit]=useState('')
  const [notice,report]=useState(null)
  const [busy,save]=useState(false)
  const lock=useRef(false)
  useEffect(()=>{
    let active=true
    load(null)
    listIdentityVerifications({...query,page_size:20}).then(result=>{
      if(!active)return
      if(!result.items.length && query.page>1)change({...query,page:query.page-1})
      else load(result)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query])
  const pending=row?.status==='pending'
  const valid=pending && decision && (decision==='approve'||note.trim())
  async function review(){
    if(!valid || lock.current)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      const result=await reviewIdentityVerification(row.id,{decision,note:note.trim()||undefined})
      report({type:'success',title:'复核完成 · '+states[result.status]})
    }catch(error){
      report({type:'warning',title:'请核对最新申请状态',description:error.message})
    }finally{
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      <Radio.Group value={query.status||'all'} onChange={e=>change({page:1,status:e.target.value==='all'?undefined:e.target.value})}>
        {Object.entries({all:'全部记录',...states}).map(([key,label])=><Radio.Button value={key} key={key}>{label}</Radio.Button>)}
      </Radio.Group>
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {data===false?<Alert type="error" title="实名记录读取失败，请刷新"/>:
      <Table rowKey="id" loading={data===null} dataSource={data?.items||[]} scroll={{x:980}}
        pagination={{current:query.page,pageSize:20,total:data?.pagination.total||0,showSizeChanger:false,onChange:page=>change({...query,page})}}
        columns={[
          {title:'提交时间',dataIndex:'submitted_at',render:time},
          {title:'用户编号',render:(_,r)=>r.user?.id||'—'},
          {title:'姓名',dataIndex:'real_name_masked'},
          {title:'证件号码',dataIndex:'identity_number_masked'},
          {title:'状态',dataIndex:'status',render:v=><Tag color={v==='provider_error'?'gold':v==='verified'?'green':'default'}>{states[v]||v}</Tag>},
          {title:'核验说明',render:(_,r)=>outcome(r)},
          {title:'操作',render:(_,r)=><Button type="link" onClick={()=>{choose(null);edit('');open(r)}}>{r.status==='pending'?'人工复核':'查看记录'}</Button>}
        ]}/>}
    <Modal title="实名核验记录" open={!!row} footer={pending?undefined:null} onCancel={()=>{if(!busy)open(null)}}
      onOk={review} confirmLoading={busy} okText={decision==='approve'?'确认通过':decision==='reject'?'确认驳回':'确认复核'}
      okButtonProps={{disabled:!valid,danger:decision==='reject'}}>
      {row && <Space orientation="vertical" style={{width:'100%'}}>
        <Descriptions column={1} items={[
          {key:'ref',label:'申请编号',children:row.id},
          {key:'name',label:'申请资料',children:[row.real_name_masked,row.identity_number_masked].join(' · ')},
          {key:'status',label:'核验说明',children:outcome(row)},
          {key:'time',label:'处理时间',children:time(row.reviewed_at||row.verified_at)},
          {key:'review',label:'复核人',children:row.reviewed_by_name||'—'},
          {key:'note',label:'复核说明',children:row.review_note||'—'}
        ]}/>
        {pending && <>
          <Alert type="info" title="请依据已核实的资料作出决定。服务商异常不能作为身份不符的依据。"/>
          <Radio.Group disabled={busy} value={decision} onChange={e=>choose(e.target.value)}>
            <Radio value="approve">通过</Radio><Radio value="reject">驳回</Radio>
          </Radio.Group>
          <Input.TextArea disabled={busy} value={note} onChange={e=>edit(e.target.value)} rows={3} maxLength={500} placeholder="填写核实依据，驳回时必填"/>
        </>}
      </Space>}
    </Modal>
  </Space>
}
