import React,{useEffect,useState} from 'react'
import {Alert,Button,Input,Select,Space,Table,Tabs,Tag} from 'antd'
import {adminRequest} from '../../admin-web/src/api/admin'
import {listExamQualifications} from '../../admin-web/src/api/exam'

const status={active:'已报名',learning:'学习中',completed:'已完成',pending_payment:'待支付',cancelled:'已取消'}
const courses={published:'已上架',suspended:'已下架',archived:'已归档',draft:'草稿',pending:'待审核',rejected:'已驳回'}
const sources={free:'免费',points:'积分',cash:'现金',permission:'授权',package:'课程包'}
const qualifications={valid:'有效',expired:'已过期',revoked:'已撤销'}
const time=v=>v?new Date(v).toLocaleString('zh-CN',{hour12:false}):'—'
const fields=[
  {title:'课程',dataIndex:'title'},
  {title:'开课校区',dataIndex:'course_campus',render:v=>v||'未记录'},
  {title:'报名校区',dataIndex:'student_campus',render:v=>v||'未记录'},
  {title:'课程状态',dataIndex:'course_status',render:v=>courses[v]||v},
  {title:'来源',dataIndex:'source',render:v=>sources[v]||v},
  {title:'报名状态',dataIndex:'status',render:v=>status[v]||v},
  {title:'学习进度',dataIndex:'progress',render:v=>v==null?'—':v+'%'},
  {title:'报名编号',dataIndex:'public_id'}
]
const exams=[
  {title:'学员',render:(_,r)=>r.user?.nickname||'—'},
  {title:'资格要求',dataIndex:'requirement'},
  {title:'试卷',dataIndex:'paper'},
  {title:'得分',dataIndex:'score'},
  {title:'通过时间',dataIndex:'passed_at',render:time},
  {title:'有效期至',dataIndex:'expires_at',render:time},
  {title:'资格状态',dataIndex:'status',render:v=><Tag color={v==='valid'?'green':'default'}>{qualifications[v]||v}</Tag>}
]
function Records({exam}){
  const [form,edit]=useState({})
  const [query,change]=useState({page:1})
  const [rows,load]=useState(null)
  useEffect(()=>{
    let active=true
    load(null)
    const params=new URLSearchParams(Object.entries(query).filter(([,value])=>value))
    const request=exam?listExamQualifications(query.category):adminRequest('/admin/course-enrollments?'+params)
    request.then(result=>{
      if(active)load(exam && query.status?{items:result.items.filter(r=>r.status===query.status)}:result)
    }).catch(()=>{if(active)load(false)})
    return ()=>{active=false}
  },[query,exam])
  const filters=exam?{category:'任务分类编码'}:{title:'课程名称',course_campus:'开课校区',student_campus:'报名校区'}
  return <Space orientation="vertical" style={{width:'100%'}} size="middle">
    <form onSubmit={event=>{event.preventDefault();change({...form,page:1})}}>
      <Space wrap>
        {Object.entries(filters).map(([key,label])=><Input key={key} placeholder={label} allowClear maxLength={exam?32:80}
          value={form[key]||''} onChange={e=>edit({...form,[key]:e.target.value})}/>)}
        <Select aria-label="记录状态" style={{width:130}} value={form.status||''} onChange={v=>edit({...form,status:v})}
          options={Object.entries({'':'全部状态',...(exam?qualifications:status)}).map(([value,label])=>({value,label}))}/>
        <Button type="primary" htmlType="submit">查询</Button>
        <Button onClick={()=>{edit({});change({page:1})}}>重置</Button>
      </Space>
    </form>
    {!exam && <span>按报名编号统计 · 共 {rows?.pagination?.total??'—'} 条，课程状态与学员学习进度分别展示</span>}
    {rows===false?<Alert type="error" title="加载失败，请重新查询"/>:<Table key={JSON.stringify(query)}
      rowKey={exam?'id':'public_id'} loading={!rows} dataSource={rows?.items||[]} scroll={{x:1030}}
      pagination={exam?{}:{pageSize:20,showSizeChanger:false,current:query.page,total:rows?.pagination.total||0,onChange:page=>change({...query,page})}}
      columns={exam?exams:fields}/>}
  </Space>
}
export default function Learning({exam,path,Original}){
  return <Tabs defaultActiveKey={path.endsWith('?check')?'check':'manage'} items={[
    {key:'manage',label:exam?'培训考核':'课程管理',children:<Original/>},
    {key:'check',label:exam?'考试资格核对':'报名与学习记录',children:<Records exam={exam}/>}
  ]}/>
}
