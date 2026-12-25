import React,{useLayoutEffect,useRef} from 'react'
import {createPortal} from 'react-dom'
import {Button} from 'antd'

export default function DetailPage({open,title,onClose,closable=true,children,footer}){
 const panel=useRef(null)
 useLayoutEffect(()=>{
  if(!open)return
  const trigger=document.activeElement
  const scroll=window.scrollY
  panel.current?.focus({preventScroll:true})
  window.scrollTo(0,0)
  return ()=>requestAnimationFrame(()=>{
   if(trigger?.isConnected&&document.querySelector('#nx-detail:empty')){
    trigger.focus({preventScroll:true})
    window.scrollTo(0,scroll)
   }
  })
 },[open])
 if(!open)return null
 const page=<section className="nx-detail-page" ref={panel} tabIndex={-1}
   onKeyDown={e=>{if(e.key==='Escape'&&closable&&!e.defaultPrevented&&e.target===panel.current)onClose()}}>
  <div className="nx-page-title"><h2>{title}</h2><Button disabled={!closable} onClick={onClose}>返回列表</Button></div>
  {children}
  {footer&&<footer>{footer}</footer>}
 </section>
 const target=document.getElementById('nx-detail')
 return target?createPortal(page,target):page
}

export function MaterialUpload({open,title,onCancel,onOk,children,confirmLoading,okText,okButtonProps}){
 return <DetailPage open={open} title={String(title).replace('上传素材','素材分组与分配')} onClose={onCancel} closable={!confirmLoading}
  footer={<Button type="primary" {...okButtonProps} loading={confirmLoading} onClick={onOk}>{okText}</Button>}>
  <div className="nx-material">{children}</div>
 </DetailPage>
}
