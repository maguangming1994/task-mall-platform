import DetailPage from './DetailPage.jsx'
import './meals.css'
import dayjs from 'dayjs'
import React, {useEffect, useState} from 'react'
import {Alert, Popconfirm, Drawer, Button, Card, DatePicker, Form, Input, InputNumber, Modal, Select, Space, Table, Tabs, Tag, Typography} from 'antd'
import {adminRequest, adminRequestBlob} from '../../admin-web/src/api/admin'

const base='/admin/meal-draws'
const states={active:'报名中',hidden:'已下架',paused:'暂停报名',ended:'已结束报名',won:'待核销',joined:'待开奖',approved:'已完成',returned:'待补交',pending:'审核中',lost:'未中奖',expired:'已失效',waiting:'候补',redeemed:'待提交',block:'限制报名',unblock:'解除黑名单',waive:'解除逾期限制',reject:'驳回申诉',submitted:'提交凭证',expiry:'到期提醒',due:'任务催交',overdue:'逾期提醒'}
function Evidence({entry}){
  const [src,setSrc]=useState('')
  useEffect(()=>{
    let current=true, url
    adminRequestBlob(base+'/'+entry.id+'/proof?proof='+encodeURIComponent(entry.proof)).then(blob=>{
      if(current){url=URL.createObjectURL(blob);setSrc(url)}
    }).catch(()=>{if(current)setSrc('failed')})
    return ()=>{current=false;if(url)URL.revokeObjectURL(url)}
  },[entry])
  return src==='failed'?<Alert type="error" message="凭证加载失败"/>:src?<img style={{maxWidth:'100%'}} src={src} alt="任务凭证"/>:'正在读取凭证…'
}

export function Activities(){
  const [data,setData]=useState({stores:[],items:[],pending:[]})
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState('')
  const [create,setCreate]=useState(false)
  const [entry,setEntry]=useState(null)
  const [feedback,setFeedback]=useState('')
  const [editing,edit]=useState(null)
  const [list,show]=useState(null)
  const [action,act]=useState(null)
  const [reason,setReason]=useState('')
  const [search,setSearch]=useState('')
  const [activityState,setActivityState]=useState('all')
  const [person,setPerson]=useState('')
  const [filter,setFilter]=useState('all')
  const [form]=Form.useForm()
  const mode=Form.useWatch('mode',form)
  async function records(d){
    setBusy(true);setError('')
    try{
      const result=await adminRequest(base+'/'+d.id+'/records')
      show({...d,rows:result.items});setFilter('all');setPerson('')
    }catch(e){setError(e.message)}
    finally{setBusy(false)}
  }
  function open(d,copy=false){
    edit(copy?null:d)
    setCreate(true)
    setTimeout(()=>{
      form.resetFields()
      if(d)form.setFieldsValue({...d,store:d.shop,price:d.price_cents==null?null:d.price_cents/100,draw_at:copy?null:dayjs(d.draw_at),expires_at:copy?null:dayjs(d.expires_at)})
    },0)
  }
  async function load(){
    setBusy(true);setError('')
    try{setData(await adminRequest(base))}
    catch(e){setError(e.message)}
    finally{setBusy(false)}
  }
  useEffect(()=>{void load()},[])
  async function save(path,body,method='POST'){
    if(busy)return
    setBusy(true);setError('')
    try{
      await adminRequest(base+path,{method,body:JSON.stringify(body)})
      if(action){act(null);await records(list)}
      setCreate(false);setEntry(null);form.resetFields()
      await load()
    }catch(e){setError(e.message);setBusy(false)}
  }
  const required=[{required:true,message:'请填写此项'}]
  const alert=error&&<Alert type="error" message={error}/>
  return <Space direction="vertical" size="large" style={{width:'100%'}}>
    {alert}
    {data.appeals?.map(a=><Alert key={a.id} type="warning" message={'待处理申诉 #'+a.id+' · '+a.appeal} action={<Button onClick={()=>records(data.items.find(d=>d.id===a.draw_id))}>查看名单</Button>}/>)}
    <div className="nx-page-title"><h2>霸王餐活动</h2><Space><Button onClick={load} disabled={busy}>刷新</Button><Button type="primary" disabled={busy} onClick={()=>open(null)}>发布活动</Button></Space></div>
      <div className="nx-metrics">
       {[['活动数',data.items.length],...Object.entries({participants:'报名人次',issued:'已发券',redeemed:'已核销'}).map(([key,name])=>[name,data.items.reduce((n,r)=>n+Number(r[key]||0),0)])].map(([name,n])=>
        <div key={name}>{name}<b>{n}</b></div>)}
      </div>
      <Card size="small"><Space wrap><Input allowClear style={{width:260}} placeholder="搜索活动或核销门店" value={search} onChange={e=>setSearch(e.target.value)}/><Select aria-label="活动状态" style={{width:154}} value={activityState} onChange={setActivityState} options={['all','active','ended','paused','hidden'].map(value=>({value,label:states[value]||'全部状态'}))}/>
      <Button onClick={()=>{setSearch('');setActivityState('all')}}>重置</Button></Space></Card>
      <Card>
      <Table rowKey="id" loading={busy} dataSource={data.items.filter(r=>activityState==='all'||activityState===(r.status==='active'&&dayjs(r.draw_at).isBefore(dayjs())?'ended':r.status)).filter(r=>[r.title,r.store].some(v=>String(v||'').toLowerCase().includes(search.trim().toLowerCase())))} scroll={{x:1050}} columns={[
        {title:'活动',dataIndex:'title',width:180},
        {title:'状态',render:(_,r)=><Tag color={r.status==='active'?'green':'default'}>{r.status==='active'&&dayjs(r.draw_at).isBefore(dayjs())?'报名截止':states[r.status]}</Tag>},{title:'核销门店',dataIndex:'store'},
        {title:'开奖方式',render:(_,r)=><Tag>{r.mode==='instant'?'即抽 '+r.chance+'%':r.drawn_at?'已统一开奖':'定时开奖'}</Tag>},
        {title:'报名人数',dataIndex:'participants'},{title:'已发券 / 名额',render:(_,r)=>r.issued+' / '+r.quota},
        {title:'报名截止 / 餐券到期',width:154,render:(_,r)=><>{r.draw_at}<br/>{r.expires_at}</>},
        {title:'管理',fixed:'right',width:220,render:(_,r)=><Space wrap>
          <Button size="small" onClick={()=>records(r)}>名单与履约</Button>
          <Button size="small" onClick={()=>open(r,true)}>复制</Button>
          {r.status!=='ended'&&dayjs(r.draw_at).isAfter(dayjs())&&<>
            <Button size="small" disabled={Number(r.participants)>0} onClick={()=>open(r)}>编辑</Button>
            {(r.status==='active'?['paused','hidden','ended']:['active','ended']).map(status=><Popconfirm key={status} title="确认变更报名状态？" description="已有报名仍按原计划开奖，已发券继续有效。结束后不可恢复。" onConfirm={()=>save('/'+r.id+'/status',{status,revision:r.revision})}>
              <Button size="small" disabled={busy}>{status==='active'?'上架恢复':status==='hidden'?'下架':status==='ended'?'结束':states[status]}</Button>
            </Popconfirm>)}
          </>}
        </Space>}
      ]}/>
    </Card>
    <Card title={'餐后任务待审核 · '+data.pending.length}>
      <Table rowKey="id" dataSource={data.pending} columns={[
        {title:'活动',dataIndex:'title'},{title:'用餐核销时间',dataIndex:'redeemed_at'},
        {title:'任务说明',dataIndex:'note',ellipsis:true},
        {title:'操作',render:(_,r)=><Button onClick={()=>{setFeedback('');setEntry(r)}}>查看图文</Button>}
      ]}/>
    </Card>
    <DetailPage open={!!list} onClose={()=>show(null)} title={'报名与履约 · '+list?.title}>
      {alert}
      {list&&<>
        <div className="nx-metrics">{[['报名人次',list.rows.length],['已中奖',list.rows.filter(r=>r.won_at).length],['已核销',list.rows.filter(r=>r.redeemed_at).length],['已完成',list.rows.filter(r=>r.state==='approved').length]].map(([label,n])=><div key={label}>{label}<b>{n}</b></div>)}</div>
        <Space wrap>
          <Input allowClear placeholder="用户昵称、编号" value={person} onChange={e=>setPerson(e.target.value)}/>
          <Select style={{width:180}} value={filter} onChange={setFilter} options={Object.entries({all:'全部报名',won:'中奖名单',used:'核销记录',late:'逾期记录',appeal:'待处理申诉'}).map(([value,label])=>({value,label}))}/>
          <Button onClick={()=>{setFilter('all');setPerson('')}}>重置</Button>
          <span>已核销 {list.rows.filter(r=>r.redeemed_at).length} · 已完成 {list.rows.filter(r=>r.state==='approved').length}</span>
        </Space>
        <Table scroll={{x:780}} rowKey="id" dataSource={list.rows.filter(r=>[r.nickname,r.id,r.public_id].some(v=>String(v??"").toLowerCase().includes(person.trim().toLowerCase()))).filter(r=>({all:true,won:r.won_at,used:r.redeemed_at,late:r.overdue_at,appeal:r.appeal&&!r.decision})[filter])}
          expandable={{expandedRowRender:r=><>
            <p>报名 {r.created_at} · 中奖 {r.won_at||'—'} · 核销人员 {r.redeemer||'—'}</p>
            {r.appeal&&<p>申诉 · {r.appeal} · {r.decision||'待处理'}</p>}
            {r.events.map(e=><p key={e.id}>{e.created_at} · {({won:'发放餐券',returned:'退回补交',approved:'审核通过'})[e.kind]||states[e.kind]||e.kind} {e.admin_id?' · 管理员 '+e.admin_id:''} {e.detail}</p>)}
          </>}}
          columns={[
            {title:'用户',render:(_,r)=><span title={r.public_id}>{r.nickname} #{r.id}</span>},
            {title:'状态',render:(_,r)=><>{states[r.state]} {r.reason&&<Tag color="red">黑名单</Tag>}</>},
            {title:'核销时间',dataIndex:'redeemed_at'},
            {title:'任务截止',dataIndex:'due_at'},
            {title:'处理',render:(_,r)=><Space wrap>{[r.reason?'unblock':'block',r.overdue_at&&!r.waived_at&&r.state!=='approved'?'waive':null,r.appeal&&!r.decision?'reject':null].filter(Boolean).map(k=><Button size="small" key={k} onClick={()=>{act({k,id:r.id});setReason('')}}>{states[k]}</Button>)}</Space>}
          ]}/>
      </>}
    </DetailPage>
    <Modal open={!!action} title={states[action?.k]} confirmLoading={busy} okButtonProps={{disabled:!reason.trim()}} onCancel={()=>act(null)} onOk={()=>save('/'+action.id+'/resolve',{reason,action:action.k})}>
      {alert}<Input.TextArea value={reason} maxLength={200} onChange={e=>setReason(e.target.value)} placeholder="填写处理原因，用户可见"/>
    </Modal>
    <Modal centered width={780} styles={{body:{maxHeight:'72vh',overflowY:'auto',paddingRight:8}}} title={editing?'编辑霸王餐活动':'发布霸王餐活动'} open={create} onCancel={()=>setCreate(false)} confirmLoading={busy} okText={editing?"保存修改":"确认发布"} onOk={()=>form.submit()}>
      {alert}
      <Form className="meal-activity-form" scrollToFirstError layout="vertical" form={form} initialValues={{mode:'scheduled',quota:10,hours:24}} onFinish={v=>save(editing?'/'+editing.id:'',{...v,revision:editing?.revision,price_cents:v.price==null?null:Math.round(v.price*100),draw_at:v.draw_at.format('YYYY-MM-DD HH:mm:ss'),expires_at:v.expires_at.format('YYYY-MM-DD HH:mm:ss')},editing?'PUT':'POST')}>
        <Form.Item name="title" label="活动名称与套餐内容" rules={required}><Input maxLength={80}/></Form.Item>
        <Form.Item name="cover" label="套餐图片（HTTPS 地址）"><Input placeholder="https://"/></Form.Item>
        <Form.Item name="price" label="套餐原价（元）"><InputNumber min={0} precision={2}/></Form.Item>
        <Form.Item name="rules" label="用餐规则"><Input.TextArea placeholder="可用时段、预约方式、人数及限制" maxLength={1000}/></Form.Item>
        <Form.Item name="store" label="指定核销门店" rules={required}><Select showSearch optionFilterProp="label" options={data.stores.map(s=>({label:s.name,value:s.public_id}))}/></Form.Item>
        <Form.Item name="mode" label="开奖方案" rules={required}><Select options={[{value:'scheduled',label:'报名截止后统一随机开奖'},{value:'instant',label:'报名即抽，名额发完即止'}]}/></Form.Item>
        <Space wrap>
          <Form.Item name="quota" label="中奖名额" rules={required}><InputNumber min={1} max={1000} precision={0}/></Form.Item>
          {mode==='instant'&&<Form.Item name="chance" label="每次中奖概率（%）" rules={required} preserve={false}><InputNumber min={1} max={100} precision={0}/></Form.Item>}
        </Space>
        <Space wrap>
          <Form.Item name="hours" label="交任务时限（小时）" rules={required}><InputNumber min={1} max={720} precision={0}/></Form.Item>
          <Form.Item name="win_limit" label="近30天中奖上限"><InputNumber min={1} precision={0} placeholder="不限"/></Form.Item>
          {mode!=='instant'&&<Form.Item name="reserve_hours" label="候补轮次（小时）" preserve={false}><InputNumber min={1} max={720} precision={0} placeholder="不开启"/></Form.Item>}
        </Space>
        <Form.Item name="draw_at" label="报名截止（北京时间）" rules={required}><DatePicker showTime/></Form.Item>
        <Form.Item name="expires_at" label="用餐核销截止（北京时间）" rules={required}><DatePicker showTime/></Form.Item>
        <Form.Item name="requirements" label="餐后任务要求（用户报名前可见）" rules={required}><Input.TextArea rows={4} maxLength={1500} placeholder="说明要完成的任务，以及需提交的文字和图片凭证"/></Form.Item>
      </Form>
    </Modal>
    <Modal open={!!entry} title={entry?.title} onCancel={()=>setEntry(null)} footer={<Space>
      <Button disabled={busy||!feedback.trim()} onClick={()=>save('/'+entry.id+'/review',{state:'returned',feedback,proof:entry.proof})}>退回补交</Button>
      <Button type="primary" disabled={busy} onClick={()=>save('/'+entry.id+'/review',{state:'approved',proof:entry.proof})}>审核通过</Button>
    </Space>}>
      {alert}
      {entry&&<><Typography.Paragraph>任务要求 · {entry.requirements}</Typography.Paragraph><Typography.Paragraph>用户提交 · {entry.note}</Typography.Paragraph><Evidence key={entry.proof} entry={entry}/></>}
      <Input.TextArea placeholder="退回时必须填写补交原因" maxLength={200} value={feedback} onChange={e=>setFeedback(e.target.value)}/>
    </Modal>
  </Space>
}
export default function MealDraws({Original}){
  return <Tabs items={[{key:'wheel',label:'幸运大转盘',children:<Original/>},{key:'meal',label:'霸王餐抽奖任务',children:<Activities/>}]}/>
}
