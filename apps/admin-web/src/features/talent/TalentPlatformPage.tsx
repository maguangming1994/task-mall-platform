import { useCallback, useEffect, useState } from 'react'
import { Button, Form, Input, InputNumber, Modal, Space, Switch, Table, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { createTalentPlatform, listTalentPlatforms, sortTalentPlatforms, updateTalentPlatform, type TalentPlatformRow } from '../../api/talent'
import { PageHead } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

interface PlatformFormValues {
  code: string
  name: string
  sort: number
  enabled: boolean
}

export function TalentPlatformPage() {
  const { admin } = useAdminAuth()
  const canManage = admin?.permissions.includes('talent.manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<TalentPlatformRow[]>([])
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<TalentPlatformRow | null>(null)
  const [open, setOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [sortOpen, setSortOpen] = useState(false)
  const [sortItems, setSortItems] = useState<TalentPlatformRow[]>([])
  const [form] = Form.useForm<PlatformFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setItems((await listTalentPlatforms()).items)
    } catch {
      messageApi.error('平台分类加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openEditor = (row?: TalentPlatformRow) => {
    if (!canManage) return messageApi.warning('当前账号仅可查看平台分类，编辑需 talent.manage 权限。')
    setEditing(row ?? null)
    form.setFieldsValue(row
      ? { code: row.code, name: row.name, sort: row.sort, enabled: row.enabled }
      : { code: '', name: '', sort: items.length + 1, enabled: true })
    setOpen(true)
  }

  const submit = async () => {
    if (!canManage) return
    const values = await form.validateFields()
    setSubmitting(true)
    try {
      if (editing) await updateTalentPlatform(editing.id, values)
      else await createTalentPlatform(values)
      messageApi.success(editing ? '平台分类已更新' : '平台分类已创建')
      setOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const openSort = () => {
    if (!canManage) return messageApi.warning('当前账号仅可查看平台分类，排序需 talent.manage 权限。')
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
      const result = await sortTalentPlatforms(sortItems.map((item, index) => ({ id: item.id, sort: index + 1 })))
      setItems(result.items)
      setSortOpen(false)
      messageApi.success('平台排序已保存')
    } catch {
      messageApi.error('排序保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<TalentPlatformRow> = [
    { title: '平台编码', dataIndex: 'code', width: 160 },
    { title: '平台名称', dataIndex: 'name', width: 160, render: (v: string) => <Tag color="purple">{v}</Tag> },
    { title: '排序', dataIndex: 'sort', width: 80 },
    { title: '状态', dataIndex: 'enabled', width: 90, render: (v: boolean) => (v ? <Tag color="green">启用</Tag> : <Tag>停用</Tag>) },
    { title: '操作', width: 100, render: (_, row) => canManage ? <Button size="small" onClick={() => openEditor(row)}>编辑</Button> : <span style={{ color: '#8c8c8c' }}>仅可查看</span> },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="达人平台分类"
        extra={canManage ? (
          <Space>
            <Button onClick={openSort}>批量排序</Button>
            <Button type="primary" onClick={() => openEditor()}>新增平台</Button>
          </Space>
        ) : undefined}
      />
      <p style={{ color: '#6b7280', fontSize: 13, marginTop: -8 }}>
        平台分类用于达人入驻时选择主营平台、绑定各平台账号以及达人库筛选。停用后不再出现在入驻表单与筛选项中，已入驻达人的历史平台数据保留。排序值越小越靠前。
      </p>
      <div className="xq-card xq-table">
        <Table rowKey="id" size="middle" loading={loading} columns={columns} dataSource={items} pagination={false} />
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
            { title: '平台', dataIndex: 'name', render: (value: string, row) => <span>{value} <Tag style={{ marginLeft: 6 }}>{row.code}</Tag></span> },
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

      <Modal title={editing ? '编辑平台分类' : '新增平台分类'} open={open} onCancel={() => setOpen(false)} onOk={() => void submit()} confirmLoading={submitting} okText="保存" cancelText="取消">
        <Form form={form} layout="vertical">
          <Form.Item name="code" label="平台编码" extra="编码创建后不可修改，已用于历史申请与账号指纹" rules={[{ required: true, message: '请输入平台编码，如 xiaohongshu' }]}>
            <Input placeholder="如 xiaohongshu" maxLength={24} disabled={Boolean(editing)} />
          </Form.Item>
          <Form.Item name="name" label="平台名称" rules={[{ required: true, message: '请输入平台名称' }]}>
            <Input placeholder="如 小红书" maxLength={40} />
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