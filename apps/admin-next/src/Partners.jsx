import React,{useEffect,useRef,useState} from 'react'
import {Alert,Button,Input,Modal,Space,Table,Tabs} from 'antd'
import {getAdminCampusScope,listAdminStoreOrders,printAdminStoreOrder} from '../../admin-web/src/api/admin'
import {listCampusAgentBindings} from '../../admin-web/src/api/campusAgent'
import {listDealerPrintJobs,reprintDealerPrintJob} from '../../admin-web/src/api/dealerProcurement'

const time=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'未记录'
const printed={printed:'已打印',pending:'打印中',not_printed:'未打印',failed:'打印失败'}
const agentFields=[
  {title:'管理员',dataIndex:'admin_name'},
  {title:'绑定渠道',dataIndex:'channel',render:v=>({wechat_mini:'微信小程序',wechat_oa:'微信公众号'})[v]||v},
  {title:'绑定时间',dataIndex:'bound_at',render:time},
  {title:'最近使用',dataIndex:'last_used_at',render:time},
  {title:'绑定编号',dataIndex:'public_id'}
]
function Records({agent,dealer,canPrint,scope}){
  const [query,change]=useState({page:1})
  const [rows,load]=useState(null)
  const [target,open]=useState(null)
  const [busy,save]=useState(false)
  const [notice,report]=useState(null)
  const lock=useRef(false)
  useEffect(()=>{
    let active=true
    load(null)
    const request=agent?listCampusAgentBindings(query.page):dealer?
      listDealerPrintJobs({page:query.page,status:'failed',order_no:query.keyword}):listAdminStoreOrders({...query,page_size:20})
    request.then(data=>{if(active)load(data)}).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query,agent,dealer])
  const job=r=>dealer?r:r.print
  const eligible=r=>canPrint && job(r)?.status==='failed' && (dealer?!!r.order_id:r.print.eligible)
  async function retry(){
    if(lock.current || !target || !eligible(target))return
    if(getAdminCampusScope()!==scope)return window.location.reload()
    lock.current=true
    save(true)
    try{
      const result=await (dealer?reprintDealerPrintJob:printAdminStoreOrder)(target.id)
      report({type:result.status==='printed'?'success':'warning',title:target.order_no+' · '+(printed[result.status]||'请核对打印记录')})
    }catch{
      report({type:'warning',title:'补打结果未确认，请核对小票机和记录后再操作。'})
    }finally{
      lock.current=false
      save(false)
      open(null)
      change({...query})
    }
  }
  const fields=agent?agentFields:[
    {title:'订单号',dataIndex:'order_no'},
    ...(dealer?[{title:'尝试次数',dataIndex:'attempts'}]:[
      {title:'门店',dataIndex:'store_names',render:n=>n.join('、')},
      {title:'履约',render:(_,r)=>r.fulfillment_stage?.label||r.status_label||r.status}
    ]),
    {title:'小票机',render:(_,r)=>(dealer?r.printer?.name:r.print?.printer_name)||'—'},
    {title:'打印状态',render:(_,r)=>printed[job(r)?.status]||'未记录'},
    {title:'失败原因',render:(_,r)=>job(r)?.error_message||'—'},
    {title:'操作',render:(_,r)=>eligible(r)?<Button onClick={()=>open(r)}>补打小票</Button>:'—'}
  ]
  return <Space orientation="vertical" size="middle" style={{width:'100%'}}>
    <Space wrap>
      {!agent && <Input.Search placeholder="订单号" allowClear onSearch={v=>change({page:1,keyword:v.trim()})}/>}
      <Button onClick={()=>change({...query})}>刷新</Button>
    </Space>
    {notice && <Alert {...notice} showIcon/>}
    {rows===false?<Alert type="error" title="读取失败，请刷新"/>:
      <Table rowKey={agent?'public_id':'id'} loading={!rows} dataSource={rows?.items||[]} columns={fields} scroll={{x:940}}
        pagination={{current:query.page,total:rows?.pagination.total||0,pageSize:20,showSizeChanger:false,onChange:page=>change({...query,page})}}/>}
    <Modal open={!!target} title="核对补打订单" okText="确认补打" confirmLoading={busy} onOk={retry} onCancel={()=>{if(!busy)open(null)}}>
      <p>{target?.order_no} · {dealer?target?.printer?.name:target?.store_names.join('、')}</p>
      仅重新打印小票，不重新收款或发货。
    </Modal>
  </Space>
}
export default function Partners({Original,path,permissions,scope}){
  const agent=path.startsWith('/security/')
  const dealer=path.startsWith('/dealer/')
  const has=(...keys)=>keys.some(key=>permissions.includes(key))
  const allowed=agent?has('rbac.manage'):dealer?has('dealer.printer_manage','dealer.ship_manage'):has('store.view','store.manage','store.settle')
  if(!allowed)return <Original/>
  return <Tabs defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:agent?'代理管理':dealer?'经销商小票机':'门店订单',children:<Original/>},
    {key:'check',label:agent?'绑定使用记录':dealer?'失败任务':'履约与打印',children:<Records agent={agent} dealer={dealer} scope={scope} canPrint={dealer||has('store.printer_manage')}/>}
  ]}/>
}
