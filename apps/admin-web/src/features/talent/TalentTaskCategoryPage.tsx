import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Space, Switch, Table, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { createTalentTaskCategory, listTalentTaskCategories, sortTalentTaskCategories, updateTalentTaskCategory, type TalentTaskCategoryRow } from '../../api/talent'
import { PageHead } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

interface CategoryFormValues {
  code: string
  name: string
  color: string
  description: string
  sort: number
  enabled: boolean
}

export function TalentTaskCategoryPage() {
  const { admin } = useAdminAuth()
  const canManage = admin?.permissions.includes('talent.manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<TalentTaskCategoryRow[]>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<TalentTaskCategoryRow | null>(null)
  const [open, setOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [sortOpen, setSortOpen] = useState(false)
  const [sortItems, setSortItems] = useState<TalentTaskCategoryRow[]>([])
  const [form] = Form.useForm<CategoryFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setItems((await listTalentTaskCategories()).items)
    } catch {
      messageApi.error('任务类目加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openEditor = (row?: TalentTaskCategoryRow) => {
    if (!canManage) return messageApi.warning('当前账号仅可查看任务类目，编辑需 talent.manage 权限。')
    setEditing(row ?? null)
    form.setFieldsValue(row
      ? { code: row.code, name: row.name, color: row.color ?? '', description: row.description ?? '', sort: row.sort, enabled: row.enabled }
      : { code: '', name: '', color: '', description: '', sort: items.length + 1, enabled: true })
    setOpen(true)
  }

  const submit = async () => {
    if (!canManage) return
    const values = await form.validateFields()
    setSubmitting(true)
    try {
      if (editing) await updateTalentTaskCategory(editing.id, values)
      else await createTalentTaskCategory(values)
      messageApi.success(editing ? '任务类目已更新' : '任务类目已创建')
      setOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const openSort = () => {
    if (!canManage) return messageApi.warning('当前账号仅可查看任务类目，排序需 talent.manage 权限。')
    setSortItems([...items].sort((a, b) => a.sort - b.sort || a.id - b.id))
    setSortOpen(true)
  }

  const moveSortItem = (index: number, direction: -1 | 1) => {
    const target = index + direction
    if (target < 0 || target >= sortItems.length) return
    const next = [...sortItems]
    ;[next[index], next[target]] = [next[target], next[index]]
    setSortItems(next)
  }

  const saveSort = async () => {
    setSubmitting(true)
    try {
      const result = await sortTalentTaskCategories(sortItems.map((item, index) => ({ id: item.id, sort: index + 1 })))
      setItems(result.items)
      setSortOpen(false)
      messageApi.success('类目排序已保存')
    } catch {
      messageApi.error('排序保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<TalentTaskCategoryRow> = [
    { title: '类目编码', dataIndex: 'code', width: 120 },
    { title: '类目名称', dataIndex: 'name', width: 140, render: (v: string) => <Tag color="orange">{v}</Tag> },
    { title: '颜色标识', dataIndex: 'color', width: 110, render: (v: string | null) => v || '—' },
    { title: '说明', dataIndex: 'description', render: (v: string | null) => v || '—' },
    { title: '排序', dataIndex: 'sort', width: 80 },
    { title: '状态', dataIndex: 'enabled', width: 90, render: (v: boolean) => (v ? <Tag color="green">启用</Tag> : <Tag>停用</Tag>) },
    { title: '操作', width: 100, render: (_, row) => canManage ? <Button size="small" onClick={() => openEditor(row)}>编辑</Button> : <span style={{ color: '#8c8c8c' }}>仅可查看</span> },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <div style={{borderLeft:'4px solid #00ad60',padding:'8px 14px',background:'#f0faf5',color:'#126345',fontWeight:600}}>全部类目 {items.length}　·　排序值越小越靠前</div>
      <PageHead
        title="达人任务类目"
        extra={canManage ? (
          <Space>
            <Button onClick={openSort}>批量排序</Button>
            <Button type="primary" onClick={() => openEditor()}>新增类目</Button>
          </Space>
        ) : undefined}
      />
      <p style={{ color: '#6b7280', fontSize: 13, marginTop: -8 }}>
        类目只用于达人专属任务，发布方只能选择启用中的类目；停用后不再出现在发布表单和任务大厅筛选中。排序值越小越靠前。
      </p>
      <div className="xq-card xq-table">
        <Table scroll={{x:true}} rowKey="id" size="middle" loading={loading} columns={columns} dataSource={items} pagination={false} />
      </div>

      <Modal title="批量排序" open={sortOpen} onCancel={() => setSortOpen(false)} onOk={() => void saveSort()} confirmLoading={submitting} okText="保存排序" cancelText="取消">
        <p style={{ color: '#6b7280', fontSize: 13 }}>按从上到下的顺序保存，排序值将自动重排为 1、2、3…</p>
        <Table
          rowKey="id"
          size="small"
          pagination={false}
          dataSource={sortItems}
          columns={[
            { title: '顺序', width: 70, render: (_, __, index) => index + 1 },
            { title: '类目', dataIndex: 'name', render: (value: string, row) => <span>{value} <Tag style={{ marginLeft: 6 }}>{row.code}</Tag></span> },
            {
              title: '调整',
              width: 120,
              render: (_, __, index) => (
                <Space>
                  <Button size="small" disabled={index === 0} onClick={() => moveSortItem(index, -1)}>↑</Button>
                  <Button size="small" disabled={index === sortItems.length - 1} onClick={() => moveSortItem(index, 1)}>↓</Button>
                </Space>
              ),
            },
          ]}
        />
      </Modal>

      <Modal title={editing ? '编辑任务类目' : '新增任务类目'} open={open} onCancel={() => setOpen(false)} onOk={() => void submit()} confirmLoading={submitting} okText="保存" cancelText="取消">
        <Form form={form} layout="vertical">
          <Form.Item name="code" label="类目编码" extra="编码创建后不可修改" rules={[{ required: true, message: '请输入类目编码，如 vlog' }]}>
            <Input placeholder="如 vlog" maxLength={24} disabled={Boolean(editing)} />
          </Form.Item>
          <Form.Item name="name" label="类目名称" rules={[{ required: true, message: '请输入类目名称' }]}>
            <Input placeholder="如 Vlog 类" maxLength={40} />
          </Form.Item>
          <Form.Item name="color" label="颜色标识">
            <Input placeholder="如 green / purple" maxLength={16} />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input.TextArea rows={2} maxLength={200} />
          </Form.Item>
          <Form.Item name="sort" label="排序">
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