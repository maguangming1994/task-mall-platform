import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Switch, Table, Tabs, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createTaskPublishScenario,
  createTaskPublishTag,
  getTaskPublishOptions,
  updateTaskPublishScenario,
  updateTaskPublishTag,
  type TaskPublishScenario,
  type TaskPublishScenarioInput,
  type TaskPublishTag,
  type TaskPublishTagInput,
} from '../../api/taskPublishOptions'
import { PageHead } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

type PublishOptionTab = 'scenarios' | 'tags'

export function TaskPublishOptionPage() {
  const { admin } = useAdminAuth()
  const canManage = admin?.permissions.includes('task.manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()
  const [activeTab, setActiveTab] = useState<PublishOptionTab>('scenarios')
  const [scenarios, setScenarios] = useState<TaskPublishScenario[]>([])
  const [tags, setTags] = useState<TaskPublishTag[]>([])
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [editingScenario, setEditingScenario] = useState<TaskPublishScenario | null>(null)
  const [scenarioOpen, setScenarioOpen] = useState(false)
  const [editingTag, setEditingTag] = useState<TaskPublishTag | null>(null)
  const [tagOpen, setTagOpen] = useState(false)
  const [scenarioForm] = Form.useForm<TaskPublishScenarioInput>()
  const [tagForm] = Form.useForm<TaskPublishTagInput>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await getTaskPublishOptions()
      setScenarios(result.scenarios)
      setTags(result.tags)
    } catch {
      messageApi.error('任务发布配置加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openScenarioEditor = (row?: TaskPublishScenario) => {
    if (!canManage) return messageApi.warning('当前账号仅可查看任务发布配置，编辑需 task.manage 权限。')
    setEditingScenario(row ?? null)
    scenarioForm.setFieldsValue(row
      ? {
          code: row.code,
          name: row.name,
          description: row.description ?? '',
          talent_only: row.talent_only,
          sort: row.sort,
          enabled: row.enabled,
        }
      : { code: '', name: '', description: '', talent_only: false, sort: Math.max(0, ...scenarios.map((item) => item.sort)) + 10, enabled: true })
    setScenarioOpen(true)
  }

  const openTagEditor = (row?: TaskPublishTag) => {
    if (!canManage) return messageApi.warning('当前账号仅可查看任务发布配置，编辑需 task.manage 权限。')
    setEditingTag(row ?? null)
    tagForm.setFieldsValue(row
      ? { name: row.name, sort: row.sort, enabled: row.enabled }
      : { name: '', sort: Math.max(0, ...tags.map((item) => item.sort)) + 10, enabled: true })
    setTagOpen(true)
  }

  const saveScenario = async (values: TaskPublishScenarioInput) => {
    if (!canManage) return
    setSubmitting(true)
    try {
      if (editingScenario) await updateTaskPublishScenario(editingScenario.id, values)
      else await createTaskPublishScenario(values)
      messageApi.success(editingScenario ? '任务类型已更新' : '任务类型已创建')
      setScenarioOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const saveTag = async (values: TaskPublishTagInput) => {
    if (!canManage) return
    setSubmitting(true)
    try {
      if (editingTag) await updateTaskPublishTag(editingTag.id, values)
      else await createTaskPublishTag(values)
      messageApi.success(editingTag ? '任务标签已更新' : '任务标签已创建')
      setTagOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const scenarioColumns: ColumnsType<TaskPublishScenario> = [
    { title: '名称', dataIndex: 'name', width: 160, render: (value: string) => <Tag color="blue">{value}</Tag> },
    { title: '编码', dataIndex: 'code', width: 140 },
    {
      title: '是否达人任务',
      dataIndex: 'talent_only',
      width: 130,
      render: (value: boolean) => value ? <Tag color="purple">达人任务</Tag> : <Tag>普通任务</Tag>,
    },
    { title: '说明', dataIndex: 'description', render: (value: string | null) => value || '—' },
    { title: '排序', dataIndex: 'sort', width: 80 },
    { title: '启停', dataIndex: 'enabled', width: 90, render: (value: boolean) => value ? <Tag color="green">启用</Tag> : <Tag>停用</Tag> },
    {
      title: '操作',
      width: 100,
      render: (_, row) => canManage
        ? <Button size="small" onClick={() => openScenarioEditor(row)}>编辑</Button>
        : <span style={{ color: '#8c8c8c' }}>仅可查看</span>,
    },
  ]

  const tagColumns: ColumnsType<TaskPublishTag> = [
    { title: '名称', dataIndex: 'name', render: (value: string) => <Tag color="orange">{value}</Tag> },
    { title: '排序', dataIndex: 'sort', width: 100 },
    { title: '启停', dataIndex: 'enabled', width: 100, render: (value: boolean) => value ? <Tag color="green">启用</Tag> : <Tag>停用</Tag> },
    {
      title: '操作',
      width: 100,
      render: (_, row) => canManage
        ? <Button size="small" onClick={() => openTagEditor(row)}>编辑</Button>
        : <span style={{ color: '#8c8c8c' }}>仅可查看</span>,
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <div style={{borderLeft:'4px solid #00ad60',padding:'8px 14px',background:'#f0faf5',color:'#126345',fontWeight:600}}>任务类型 {scenarios.length}　·　任务标签 {tags.length}</div>
      <PageHead
        title="任务发布配置"
        extra={canManage ? (
          <Button type="primary" onClick={() => activeTab === 'scenarios' ? openScenarioEditor() : openTagEditor()}>
            {activeTab === 'scenarios' ? '新增任务类型' : '新增任务标签'}
          </Button>
        ) : undefined}
      />
      <Tabs
        activeKey={activeTab}
        onChange={(key) => setActiveTab(key as PublishOptionTab)}
        items={[
          {
            key: 'scenarios',
            label: '任务类型',
            children: (
              <>
                <p style={{ color: '#6b7280', fontSize: 13, marginTop: 0 }}>
                  只有达人任务类型会在小程序显示达人任务类目和最低参与等级。排序值越小越靠前。
                </p>
                <div className="xq-card xq-table">
                  <Table scroll={{x:true}} rowKey="id" size="middle" loading={loading} columns={scenarioColumns} dataSource={scenarios} pagination={false} />
                </div>
              </>
            ),
          },
          {
            key: 'tags',
            label: '任务标签',
            children: (
              <div className="xq-card xq-table">
                <Table scroll={{x:true}} rowKey="id" size="middle" loading={loading} columns={tagColumns} dataSource={tags} pagination={false} />
              </div>
            ),
          },
        ]}
      />

      <Modal
        title={editingScenario ? '编辑任务类型' : '新增任务类型'}
        open={scenarioOpen}
        onCancel={() => setScenarioOpen(false)}
        onOk={() => scenarioForm.submit()}
        confirmLoading={submitting}
        okText="保存"
        cancelText="取消"
        destroyOnHidden
      >
        <Form form={scenarioForm} layout="vertical" onFinish={saveScenario}>
          <Form.Item name="code" label="类型编码" extra="编码创建后不可修改" rules={[{ required: true, message: '请输入类型编码' }]}>
            <Input placeholder="如 part_time" maxLength={32} disabled={Boolean(editingScenario)} />
          </Form.Item>
          <Form.Item name="name" label="类型名称" rules={[{ required: true, message: '请输入类型名称' }]}>
            <Input placeholder="如 兼职任务" maxLength={40} />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input.TextArea rows={2} maxLength={500} />
          </Form.Item>
          <Form.Item name="talent_only" label="是否达人任务" valuePropName="checked">
            <Switch />
          </Form.Item>
          <Form.Item name="sort" label="排序" rules={[{ required: true, message: '请输入排序值' }]}>
            <InputNumber min={0} max={1000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="enabled" label="启用" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title={editingTag ? '编辑任务标签' : '新增任务标签'}
        open={tagOpen}
        onCancel={() => setTagOpen(false)}
        onOk={() => tagForm.submit()}
        confirmLoading={submitting}
        okText="保存"
        cancelText="取消"
        destroyOnHidden
      >
        <Form form={tagForm} layout="vertical" onFinish={saveTag}>
          <Form.Item name="name" label="标签名称" rules={[{ required: true, message: '请输入标签名称' }]}>
            <Input placeholder="如 急招" maxLength={30} />
          </Form.Item>
          <Form.Item name="sort" label="排序" rules={[{ required: true, message: '请输入排序值' }]}>
            <InputNumber min={0} max={1000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="enabled" label="启用" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
