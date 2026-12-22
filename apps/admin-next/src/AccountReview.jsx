import React,{useState} from 'react'
import {Alert,Button,Drawer,Empty,Input,Space,Spin} from 'antd'
import {adminRequest} from '../../admin-web/src/api/admin'

const names={xiaohongshu:'小红书',douyin:'抖音',kuaishou:'快手',wechat_channels:'视频号'}
export default function AccountReview(){
 const [open,toggle]=useState(false)
 const [items,set]=useState(null)
 const [notes,edit]=useState({})
 const [busy,wait]=useState(false)
 const [error,fail]=useState('')
 async function load(){
  toggle(true);set(null);fail('')
  try{set((await adminRequest('/admin/task-accounts')).items)}
  catch{fail('读取失败，请重新打开。')}
 }
 async function decide(id,status){
  if(busy)return
  wait(true)
  try{
   await adminRequest('/admin/task-accounts/'+id+'/review',{method:'POST',body:JSON.stringify({status,note:notes[id].trim()})})
   await load()
  }catch{fail('未确认审核结果，请关闭后重新核对。')}
  finally{wait(false)}
 }
 return <>
  <Button onClick={load}>平台账号审核</Button>
  <Drawer title="平台账号审核" open={open} width="min(540px,100vw)" onClose={()=>!busy&&toggle(false)}>
   <p>请在对应平台核对账号 ID、主页简介核验码和粉丝数。每次显示最早的 100 条待审记录。</p>
   {error?<Alert type="error" message={error}/>:!items?<Spin/>:!items.length?<Empty description="暂无待审账号"/>:items.map(a=>
    <section key={a.id} style={{padding:'18px 0',borderTop:'1px solid #ddd',overflowWrap:'anywhere'}}>
     <b>{names[a.platform]} · {a.nickname} · {a.handle}</b>
     <p>{a.homepage}</p><p>核验码 <strong>{a.challenge}</strong> · 申报粉丝 {a.followers}</p>
     <Input.TextArea placeholder="填写核验依据或退回原因" maxLength={300} value={notes[a.id]||''} onChange={e=>edit({...notes,[a.id]:e.target.value})}/>
     <Space style={{marginTop:10}}><Button disabled={busy||!notes[a.id]?.trim()} type="primary" onClick={()=>decide(a.id,'approved')}>核实通过</Button>
     <Button disabled={busy||!notes[a.id]?.trim()} onClick={()=>decide(a.id,'rejected')}>退回</Button></Space>
    </section>)}
  </Drawer>
 </>
}
