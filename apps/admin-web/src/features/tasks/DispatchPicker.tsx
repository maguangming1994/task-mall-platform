import { useState } from 'react'
import { Alert, Button, Form, Input, InputNumber, Radio, Select, Space, message } from 'antd'
import { adminRequest } from '../../api/admin'

type Method = 'user' | 'talent' | 'filter' | 'group' | 'random' | 'smart'
const methods = [
  ['user', '指定用户'], ['talent', '指定达人'], ['filter', '条件筛选'],
  ['group', '分组派发'], ['random', '随机派发'], ['smart', '智能派发'],
].map(([value, label]) => ({ value, label }))
const request = (body: Record<string, unknown>) => adminRequest<{ ids: string[]; names: string[] }>(
  '/admin/task-dispatch/preview', { method: 'POST', body: JSON.stringify(body) },
)

export function DispatchPicker({ levels }: { levels: {name:string;code:string}[] }) {
  const form = Form.useFormInstance()
  const method: Method = Form.useWatch('dispatch_strategy', form) ?? 'user'
  const accept = Form.useWatch('dispatch_accept', form) ?? 'race'
  const ids: string[] = Form.useWatch('assignee_ids', form) ?? []
  const [groups, setGroups] = useState<string[]>([])
  const [name,setName] = useState('')
  const [school,setSchool] = useState('')
  const [level,setLevel] = useState<string>()
  const [type,setType] = useState('')
  const [followers,setFollowers] = useState<number|null>(null)
  const [limit,setLimit] = useState<number|null>(20)
  const [busy,setBusy] = useState(false)
  const [notice,holder] = message.useMessage()
  async function run(action:string) {
    setBusy(true)
    try {
      const data = await request(action === 'save' ? {method:action, name:name.trim(), ids}
        : action === 'groups' ? {method:action}
        : action === 'group' ? {method:action, name}
        : {method:action, school:school.trim() || undefined, level, type:type.trim() || undefined,
          followers:followers || undefined, limit:limit ?? 20, talent_only:!!form.getFieldValue('talent_only')})
      if (action === 'groups') setGroups(data.names)
      else if (action === 'save') { notice.success('已保存到我的分组'); setName('') }
      else {
        form.setFieldValue('assignee_ids',data.ids)
        if (!data.ids.length) notice.warning('没有符合条件的用户，请调整筛选条件')
        else notice.success('已选出 '+data.ids.length+' 人，请核对下方 UID')
      }
    } catch (error) { notice.error(error instanceof Error ? error.message : '请检查选人条件') }
    finally { setBusy(false) }
  }
  return <>
    {holder}
    <Form.Item label="派发对象" name="dispatch_strategy" initialValue="user">
      <Radio.Group options={methods} disabled={busy} onChange={e=>{
        form.setFieldValue('assignee_ids',[])
        setName('')
        if(e.target.value==='talent') form.setFieldValue('talent_only',true)
        if(e.target.value==='group') void run('groups')
      }}/>
    </Form.Item>
    {method==='group' ? <Form.Item label="我的分组" extra="在指定用户模式添加 UID 后，可以另存为自己的分组。">
      <Space><Select style={{width:240}} placeholder="选择已保存的分组" value={name || undefined} onChange={setName}
        options={groups.map(value=>({value,label:value}))}/><Button disabled={!name} loading={busy} onClick={()=>run('group')}>载入名单</Button></Space>
    </Form.Item> : ['filter','random','smart'].includes(method) ? <Form.Item label="候选范围"
      extra={(method==='smart'?'按历史提交率、审核通过率和履约率综合排序。':'')+'生成名单会替换下方 UID。调整条件后请重新生成，发布以最终名单为准。'}>
      <Space wrap>
        <Input placeholder="学校全称（不限）" value={school} onChange={e=>setSchool(e.target.value)}/>
        <Select placeholder="达人等级" allowClear style={{width:140}} value={level} onChange={setLevel}
          options={levels.map(v=>({value:v.code,label:v.name}))}/>
        <Input placeholder="达人类型编码" value={type} onChange={e=>setType(e.target.value)}/>
        <InputNumber placeholder="最低粉丝量" min={0} precision={0} style={{width:135}} value={followers} onChange={setFollowers}/>
        最多 <InputNumber min={1} max={200} precision={0} value={limit} onChange={setLimit}/> 人
        <Button loading={busy} onClick={()=>run(method)}>生成名单</Button>
      </Space>
    </Form.Item> : <Form.Item label="保存分组（选填）">
      <Space><Input placeholder="分组名称" maxLength={60} value={name} onChange={e=>setName(e.target.value)}/>
        <Button disabled={!ids.length || !name.trim()} loading={busy} onClick={()=>run('save')}>保存当前名单</Button></Space>
    </Form.Item>}
    <Form.Item name="dispatch_accept" label="接单机制" initialValue="race">
      <Radio.Group options={[{value:'direct',label:'直接指派'},{value:'race',label:'邀请抢单'},{value:'confirm',label:'邀请确认'}]}/>
    </Form.Item>
    <Alert showIcon type="info" message={'已选 '+ids.length+' 人 · '+(accept==='race'?'先到先得，领完即止。':accept==='direct'?'每人预留一份，等待接单。':'每人预留一份，可接受或拒绝。拒绝后可在任务列表补派。')}/>
  </>
}
