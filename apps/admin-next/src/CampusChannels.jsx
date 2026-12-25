import React, {useEffect, useState} from 'react'
import {Alert, Button, Card, Form, Input, Modal, Select, Space, Spin, Switch, Table, Tag, message} from 'antd'
import {adminRequest, verifyAdminRecent} from '../../admin-web/src/api/admin'

const endpoint = '/admin/campus-channels'
const required = {required:true, message:'请填写此项'}
const secretRule = {pattern:/^[A-Za-z0-9]{32}$/, message:'请输入 32 位字母或数字'}
export default function CampusChannels(){
  const [applications,setApplications]=useState(false)
  const [query,setQuery]=useState('')
  const [schoolState,setSchoolState]=useState('all')
  const [applicant,setApplicant]=useState('')
  const [data,setData] = useState(null)
  const [error,setError] = useState('')
  const [draft,edit] = useState(null)
  const [busy,setBusy] = useState(false)
  const [notice,holder] = message.useMessage()
  const [form] = Form.useForm()
  async function load(){
    setError('')
    try {
      const [config,queue] = await Promise.all([adminRequest(endpoint),adminRequest(endpoint+'/memberships')])
      setData({...config,pending:queue.items})
    }
    catch(e){setError(e.message || '读取失败，请检查数据库迁移')}
  }
  useEffect(()=>{load()},[])
  if(error) return <Alert type="error" title={error} action={<Button onClick={load}>重新加载</Button>}/>
  if(!data) return <Spin/>
  const switching = draft?.action==='switch'
  const creating = draft?.action==='create'
  const reviewing = ['approve','reject'].includes(draft?.action)
  const available = data.campuses.filter(c=>!data.channels.some(ch=>ch.campus_id===c.id))
  const active = data.channels.filter(ch=>ch.enabled && ch.campus_status==='active').length
  const match=(q,...values)=>values.some(v=>String(v??'').toLowerCase().includes(q.trim().toLowerCase()))
  const channels=data.channels.filter(row=>match(query,row.campus_name,row.name,row.appid)&&
    (schoolState==='all'||(schoolState==='enabled')===Boolean(row.enabled&&row.campus_status==='active')))
  const requests=data.pending.filter(row=>match(applicant,row.nickname,row.school,row.account))
  function open(action,row){
    edit({action,id:row?.id,version:data.version,request_key:crypto.randomUUID(),
      name:row?.name,enabled:action==='switch'?!data.enabled:!!row?.enabled})
  }
  async function save({password,mfa,...values}){
    if(busy) return
    setBusy(true)
    try {
      await verifyAdminRecent(password,mfa||undefined)
      const {action,id,version,request_key} = draft
      const payload={action,id,version,request_key,...values}
      if(switching) payload.enabled=draft.enabled
      const url=reviewing?endpoint+'/memberships/'+id:endpoint
      await adminRequest(url,{method:'POST',body:JSON.stringify(reviewing?{decision:action,reason:values.reason}:payload)})
      notice.success(reviewing?'审核结果已保存':'配置已保存')
      edit(null)
      await load()
    } catch(e){
      notice.error(e.message||'保存失败，请刷新核对配置')
      form.resetFields(['password','mfa'])
    } finally {setBusy(false)}
  }
  return <div style={{display:'grid',gap:16,minWidth:0,gridTemplateColumns:'minmax(0,1fr)'}}>
    {holder}
    <div className="nx-page-title"><h2>{applications?'入校申请':'学校渠道管理'}</h2><Space wrap>
     <Button type={applications?'default':'primary'} onClick={()=>setApplications(false)}>学校渠道</Button>
     <Button type={applications?'primary':'default'} onClick={()=>setApplications(true)}>入校申请 · {data.pending.length}</Button>
    </Space></div>
    <div style={{display:'grid',gridTemplateColumns:'repeat(auto-fit,minmax(145px,1fr))',gap:14}}>
      {(applications?[['当前待审',data.pending.length],['涉及学校',new Set(data.pending.map(r=>r.school)).size],['符合搜索',requests.length],['总开关',data.enabled?'已开启':'已关闭']]:[['学校渠道',data.channels.length],['当前生效',data.enabled?active:0],['未生效',data.channels.length-(data.enabled?active:0)],['待审申请',data.pending.length===100?'100+':data.pending.length]]).map(([name,count])=>
        <Card key={name}>{name}<strong style={{display:'block',fontSize:26,color:name==='待审申请'?'#bb5818':'#17291e'}}>{count}</strong></Card>)}
    </div>
    {!applications?<>
    <details style={{background:"white",borderRadius:14,padding:16}}><summary style={{cursor:"pointer"}}>多校小程序总开关与配置 · {data.enabled?"已开启":"已关闭"}</summary><Card title="多校小程序" extra={<Tag color={data.enabled?'green':'default'}>{data.enabled?'总开关已开启':'总开关已关闭'}</Tag>}>
      <Space wrap>
        <Button danger={data.enabled} type={data.enabled?'default':'primary'} onClick={()=>open('switch')}>{data.enabled?'关闭总开关':'开启总开关'}</Button>
        <span>平台全局 · 生效 {data.enabled?active:0} / {data.channels.length} 所 · 配置版本 {data.version}</span>
      </Space>
      <p>开启后，已启用学校可进行分校登录和入校申请。关闭后分校会话失效，原小程序不受影响。</p>
    </Card></details>
    <Card title="学校渠道" extra={<Space><Button onClick={load}>刷新</Button><Button type="primary" disabled={!available.length} onClick={()=>open('create')}>新增渠道</Button></Space>}>
      <Space wrap style={{marginBottom:16}}>
        <Input allowClear placeholder="搜索学校、品牌或 AppID" value={query} onChange={e=>setQuery(e.target.value)}/>
        <Select value={schoolState} onChange={setSchoolState} options={[{value:'all',label:'全部渠道'},{value:'enabled',label:'学校与渠道已启用'},{value:'off',label:'学校或渠道停用'}]}/>
        <Button onClick={()=>{setQuery('');setSchoolState('all')}}>重置</Button>
      </Space>
      <Table rowKey="id" dataSource={channels} scroll={{x:680}} locale={{emptyText:query||schoolState!=='all'?'没有匹配的学校渠道':available.length?'暂无配置，可先新增学校渠道':'暂无可配置的在用学校'}} columns={[
        {title:'学校',dataIndex:'campus_name'},
        {title:'品牌名称',dataIndex:'name'},
        {title:'AppID',dataIndex:'appid'},
        {title:'渠道状态',render:(_,r)=>r.campus_status!=='active'?'学校停用':!r.enabled?'未启用':!data.enabled?'总开关关闭':<Tag color="green">已启用</Tag>},
        {title:'操作',render:(_,r)=><Button type="link" onClick={()=>open('update',r)}>编辑</Button>}
      ]}/>
    </Card>
    </>:<Card title="待审核名单" extra={<Space wrap><span>按提交时间显示前 100 条</span><Button onClick={load}>刷新列表</Button></Space>}>
      {!data.enabled&&<Alert type="warning" message="总开关关闭，暂时不能处理申请"/>}
      <Space wrap style={{marginBottom:20}}><Input style={{width:320,maxWidth:"68vw"}} allowClear placeholder="搜索当前列表中的学校、申请人或账号" value={applicant} onChange={e=>setApplicant(e.target.value)}/><Button onClick={()=>setApplicant('')}>重置</Button></Space>
      <Table rowKey="id" dataSource={requests} scroll={{x:720}} locale={{emptyText:applicant?'没有匹配的申请':'暂无待审核申请'}} columns={[
        {title:'学校',dataIndex:'school'},
        {title:'申请人',dataIndex:'nickname'},
        {title:'平台账号编号',dataIndex:'account'},
        {title:'申请时间',dataIndex:'created_at'},
        {title:'审核',render:(_,r)=><Space>{['approve','reject'].map(action=>
          <Button key={action} danger={action==='reject'} disabled={!data.enabled}
            onClick={()=>edit({action,id:r.id,request_key:crypto.randomUUID(),summary:r.school+' · '+r.nickname+' · '+r.account})}>
            {action==='approve'?'通过申请':'驳回申请'}
          </Button>)}</Space>}
      ]}/>
    </Card>}
    <Modal open={!!draft} title={reviewing?(draft.action==='approve'?'通过入校申请':'驳回入校申请'):switching?(draft.enabled?'开启分校入口':'关闭全部分校入口'):creating?'新增学校渠道':'编辑学校渠道'}
      okText="确认保存" cancelText="取消" destroyOnHidden confirmLoading={busy} onOk={()=>form.submit()} onCancel={()=>!busy&&edit(null)}>
      {draft&&<Form key={draft.request_key} form={form} clearOnDestroy layout="vertical" initialValues={{enabled:draft.enabled,name:draft.name}} onFinish={save} autoComplete="off">
        {reviewing?<Alert showIcon title={draft.summary} description="请核对学校和账号编号。通过后该账号可访问本校成员入口。"/>:
          switching?<Alert type={draft.enabled?'info':'warning'} showIcon title={draft.enabled?'将恢复 '+active+' 所学校的入口':'将暂停 '+active+' 所学校的入口，分校账号需重新登录'}/>:
          <>
            {creating&&<>
              <Form.Item name="campus_id" label="学校" rules={[required]}><Select showSearch optionFilterProp="label" placeholder="选择学校" options={available.map(c=>({value:c.id,label:c.name}))}/></Form.Item>
              <Form.Item name="appid" label="AppID" rules={[required,{pattern:/^wx[a-f0-9]{16}$/,message:'请核对 AppID 格式'}]}><Input placeholder="wx 开头的 18 位 AppID"/></Form.Item>
            </>}
            <Form.Item name="name" label="品牌名称" rules={[required]}><Input maxLength={60}/></Form.Item>
            <Form.Item name="secret" label={creating?'AppSecret':'轮换 AppSecret（留空保留原值）'} rules={creating?[required,secretRule]:[secretRule]}><Input.Password autoComplete="new-password"/></Form.Item>
            <Form.Item name="enabled" label="启用本校入口" valuePropName="checked" extra={!data.enabled?'总开关关闭期间可预配置，不能新启用。':'停用或轮换密钥后，本校用户需重新登录。'}><Switch disabled={!data.enabled&&!draft.enabled}/></Form.Item>
          </>}
        <Form.Item name="reason" label="变更原因" rules={[required,{min:2,message:'至少输入两个字'}]}><Input maxLength={200}/></Form.Item>
        <Form.Item name="password" label="管理员密码" rules={[required]}><Input.Password autoComplete="current-password"/></Form.Item>
        <Form.Item name="mfa" label="动态验证码（已启用时填写）"><Input autoComplete="one-time-code"/></Form.Item>
      </Form>}
    </Modal>
  </div>
}
