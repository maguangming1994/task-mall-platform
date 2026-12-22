import React, {useEffect, useState} from 'react'
import {Alert, Button, Card, Empty, Select, Spin, Tabs} from 'antd'
import {listAdminManagerStores} from '../../admin-web/src/api/admin'
import {OrdersTab, ProductsTab, InventoryTab, SettingsTab, ReviewsTab, ActivitiesTab, SettlementsTab} from '../../admin-web/src/features/manager/StoreManagerWorkspace'
import {StoreCardKeysTab} from '../../admin-web/src/features/card-keys/StoreCardKeysTab'

const tabs = [
  ['orders','订单',OrdersTab], ['products','商品',ProductsTab],
  ['inventory','库存',InventoryTab], ['card-keys','卡密',StoreCardKeysTab],
  ['settings','门店设置',SettingsTab], ['reviews','评价',ReviewsTab],
  ['activities','活动',ActivitiesTab], ['settlements','结算',SettlementsTab]
]

export default function Manager() {
  const [stores,setStores] = useState(null)
  const [storeId,select] = useState(null)
  const [version,retry] = useState(0)
  const [active,activate] = useState('orders')
  useEffect(()=>{
    let current=true
    setStores(null)
    listAdminManagerStores().then(items=>{
      if(!current) return
      const previous=localStorage.getItem('xq-manager-store')
      select(items.find(s=>s.id===previous)?.id ?? items[0]?.id)
      setStores(items)
    }).catch(()=>{if(current)setStores(false)})
    return ()=>{current=false}
  },[version])
  if(stores===null)return <Spin/>
  if(!stores)return <Alert type="error" title="授权门店加载失败" action={<Button onClick={()=>retry(v=>v+1)}>重试</Button>}/>
  if(!stores.length)return <Empty description="暂无授权门店，请核对店长绑定关系"/>
  return <Card title="店长工作台" extra={
    <Select aria-label="当前门店" style={{minWidth:180}} value={storeId}
      options={stores.map(s=>({value:s.id,label:s.name+(s.business_status==='resting'?'（休息中）':'')}))}
      onChange={id=>{select(id);localStorage.setItem('xq-manager-store',id)}}/>
  }>
    {/* Preserve the tab name, never the prior store's requests, forms, or drawers. */}
    <Tabs key={storeId} destroyOnHidden activeKey={active} onChange={activate}
      items={tabs.map(([key,label,Panel])=>({key,label,children:<Panel storeId={storeId}/>}))}/>
  </Card>
}
