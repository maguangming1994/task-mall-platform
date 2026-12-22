import React,{useEffect,useRef,useState} from 'react'
import {Alert,Button,Modal,Space,Table,Tabs} from 'antd'
import {getAdminCampusScope,getDecorationSchemes,setDecorationSchemeChannel} from '../../admin-web/src/api/admin'

function Channels({scope}){
  const [data,load]=useState(null)
  const [version,refresh]=useState(0)
  const [target,open]=useState(null)
  const [notice,report]=useState(null)
  const [busy,save]=useState(false)
  const lock=useRef(false)
  useEffect(()=>{
    let active=true
    load(null)
    getDecorationSchemes().then(result=>{if(active)load(result)}).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[version])
  const campus=data?.selected_campus_id
  const schemes=(data?.schemes||[]).filter(s=>campus && s.campus_id===campus && s.page_key!=='custom')
  const pages=Object.fromEntries((data?.page_types||[]).map(type=>[type.key,type.label]))
  function channel(s,c){
    const current=data.pages[campus]?.[s.page_key]?.[c.key]
    const enabled=current!==s.id
    return <Button disabled={!s.campus_name || busy} type={enabled?'default':'primary'}
      onClick={()=>open({s,c,enabled,current})}>{enabled?'启用':'恢复继承'}</Button>
  }
  async function apply(){
    if(lock.current || !target || !campus || target.s.campus_id!==campus)return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    const {s,c,enabled}=target
    lock.current=true
    save(true)
    try{
      const fresh=await getDecorationSchemes()
      if(fresh.version!==data.version || fresh.selected_campus_id!==campus){
        report({type:'warning',title:'配置或校区已变化，请重新核对'})
        return
      }
      const result=await setDecorationSchemeChannel(s.id,c.key,enabled)
      const actual=result.pages[campus]?.[s.page_key]?.[c.key]
      const ok=enabled?actual===s.id:actual===null
      report({type:ok?'success':'warning',title:ok?s.campus_name+' · '+c.label+(enabled?'已启用 '+s.name:'已恢复继承'):'生效方案与预期不符，请核对'})
    }catch{
      report({type:'warning',title:'更新未确认，请核对最新生效方案'})
    }finally{
      lock.current=false
      save(false)
      open(null)
      refresh(n=>n+1)
    }
  }
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Button disabled={busy} onClick={()=>refresh(n=>n+1)}>刷新生效方案</Button>
    {notice && <Alert {...notice} showIcon/>}
    {data!==null && !campus?<Alert type="warning" title="无法确认当前校区，已停用渠道切换"/>:
      <Table rowKey="id" loading={!data} dataSource={schemes} scroll={{x:800}} columns={[
        {title:'校区',dataIndex:'campus_name'},{title:'页面',dataIndex:'page_key',render:key=>pages[key]||key},
        {title:'方案名称',dataIndex:'name'},
        ...(data?.channels||[]).map(c=>({title:c.label,key:c.key,render:(_,s)=><Space orientation="vertical">
          <span>{s.active[c.key]?'本方案生效':data.pages[campus]?.[s.page_key]?.[c.key]?'其他本校方案生效':'继承全站'}</span>
          {channel(s,c)}
        </Space>}))
      ]}/>}
    <Modal title="确认装修生效范围" open={!!target} onOk={apply} onCancel={()=>{if(!busy)open(null)}} confirmLoading={busy} okText="确认变更">
      {target && <><p>{target.s.campus_name} · {pages[target.s.page_key]} · {target.c.label}</p>
        <p>{schemes.find(s=>s.id===target.current)?.name||'继承全站'} → {target.enabled?target.s.name:'继承全站'}</p>
        仅变更该校区和渠道，不删除本校方案。</>}
    </Modal>
  </Space>
}
export default function CampusSchemes({Original,scope}){
  return <Tabs destroyOnHidden items={[
    {key:'active',label:'校区生效范围',children:<Channels scope={scope}/>},
    {key:'edit',label:'方案编辑',children:<Original/>}
  ]}/>
}
