import { CopyOutlined, DeleteOutlined, EditOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Form, Input, Modal, Popconfirm, Select, Space, Switch, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useRef, useState } from 'react'
import {
  ApiError,
  createDecorationScheme,
  deleteDecorationScheme,
  duplicateDecorationScheme,
  getDecorationSchemes,
  listDecorationCampuses,
  setDecorationSchemeChannel,
  type DecorationChannel,
  type DecorationPageKey,
  type DecorationScheme,
  type DecorationSchemeOverview,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'
import { SchemeEditor } from './SchemeEditor'

interface Props {
  onOpenLiveEditor?: () => void
  /** 校园代理模式：只能装修本校页面，不允许创建全站方案。 */
  campusScoped?: boolean
}

function errorMessage(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

function formatTime(value: string): string {
  return value ? value.slice(0, 19).replace('T', ' ') : '—'
}

export function SchemeListPage({ onOpenLiveEditor, campusScoped = false }: Props) {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [overview, setOverview] = useState<DecorationSchemeOverview | null>(null)
  const [loading, setLoading] = useState(true)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [editing, setEditing] = useState<DecorationScheme | null>(null)
  const [createOpen, setCreateOpen] = useState(false)
  const [creating, setCreating] = useState(false)
  const [campusOptions, setCampusOptions] = useState<Array<{ value: number; label: string }>>([])
  const [campusLoading, setCampusLoading] = useState(false)
  const campusSearchTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [createForm] = Form.useForm<{ name: string; page_key: DecorationPageKey | 'custom'; campus_id?: number | null }>()
  const { runWrite, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '该操作会启用或修改页面方案，请输入当前管理员密码以继续。',
  )

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setOverview(await getDecorationSchemes())
    } catch (error) {
      messageApi.error(errorMessage(error, '页面方案加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const loadCampuses = useCallback(async (keyword = '') => {
    setCampusLoading(true)
    try {
      const result = await listDecorationCampuses({ keyword, limit: 30 })
      setCampusOptions((current) => {
        const merged = new Map(current.map((item) => [item.value, item]))
        result.items.forEach((item) => merged.set(item.id, { value: item.id, label: item.name }))
        return Array.from(merged.values())
      })
      return result.items
    } catch {
      // 学校列表加载失败不阻断新建流程，可稍后重试。
      return []
    } finally {
      setCampusLoading(false)
    }
  }, [])

  const openCreate = async () => {
    createForm.setFieldsValue({ name: '', page_key: 'home', campus_id: campusScoped ? undefined : null })
    setCreateOpen(true)
    const items = await loadCampuses('')
    if (campusScoped && items.length > 0 && createForm.getFieldValue('campus_id') === undefined) {
      createForm.setFieldValue('campus_id', items[0].id)
    }
  }

  const handleCampusSearch = useCallback((keyword: string) => {
    if (campusSearchTimer.current) window.clearTimeout(campusSearchTimer.current)
    campusSearchTimer.current = window.setTimeout(() => { void loadCampuses(keyword) }, 300)
  }, [loadCampuses])

  useEffect(() => () => {
    if (campusSearchTimer.current) window.clearTimeout(campusSearchTimer.current)
  }, [])

  const pageLabel = (key: DecorationPageKey | 'custom') => overview?.page_types.find((item) => item.key === key)?.label ?? key

  const toggleChannel = async (scheme: DecorationScheme, channel: DecorationChannel, checked: boolean) => {
    setBusyId(scheme.id)
    const result = await runWrite(() => setDecorationSchemeChannel(scheme.id, channel, checked))
    setBusyId(null)
    if (!result) return
    setOverview(result)
    messageApi.success(checked ? '方案已在该渠道生效。' : '方案已在该渠道停用。')
  }

  const handleCreate = async () => {
    const values = await createForm.validateFields()
    setCreating(true)
    const result = await runWrite(() => createDecorationScheme({
      name: values.name.trim(),
      page_key: values.page_key,
      campus_id: values.campus_id ?? null,
    }))
    setCreating(false)
    if (!result) return
    setOverview(result.overview)
    setCreateOpen(false)
    createForm.resetFields()
    setEditing(result.scheme)
    messageApi.success('页面方案已创建，可继续装修。')
  }

  const handleDuplicate = async (scheme: DecorationScheme) => {
    setBusyId(scheme.id)
    const result = await runWrite(() => duplicateDecorationScheme(scheme.id))
    setBusyId(null)
    if (!result) return
    setOverview(result.overview)
    messageApi.success('页面方案已复制。')
  }

  const handleDelete = async (scheme: DecorationScheme) => {
    setBusyId(scheme.id)
    const result = await runWrite(() => deleteDecorationScheme(scheme.id))
    setBusyId(null)
    if (!result) return
    messageApi.success('页面方案已删除。')
    await load()
  }

  if (editing) {
    return <>
      {contextHolder}
      <SchemeEditor
        scheme={editing}
        pageLabel={pageLabel(editing.page_key)}
        onBack={() => { setEditing(null); void load() }}
      />
    </>
  }

  return <>
    {contextHolder}
    {verificationContext}
    <Alert
      showIcon
      type="info"
      style={{ marginBottom: 12 }}
      message={campusScoped
        ? '只能装修本校页面：保存并打开「公众号」开关后立即对本校生效；「小程序」开关只记录状态。其他学校继续沿用全站装修。'
        : '同一页面可以按学校保存多套方案：所属区域选「全站」对所有学校生效，选具体学校则只替换该校页面，未配置的学校自动沿用全站装修。打开「公众号」开关后立即生效；「小程序」开关只记录状态。'}
      action={onOpenLiveEditor ? <Button size="small" onClick={onOpenLiveEditor}>直接编辑线上</Button> : undefined}
    />
    <Card bordered={false}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <Space>
          <Typography.Text strong>页面方案</Typography.Text>
          <Tag>{overview?.schemes.length ?? 0} 套</Tag>
        </Space>
        <Space>
          <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
          <Button type="primary" icon={<PlusOutlined />} disabled={!overview} onClick={() => void openCreate()}>新建页面</Button>
        </Space>
      </div>
      <Table
        rowKey="id"
        size="small"
        loading={loading}
        dataSource={overview?.schemes ?? []}
        pagination={false}
        scroll={{ x: 1400 }}
        columns={[
          {
            title: '页面名称',
            dataIndex: 'name',
            width: 180,
            render: (value: string, record: DecorationScheme) => <Space size={4}>
              <span>{value}</span>
              {record.derived ? <Tag color="default">默认</Tag> : null}
            </Space>,
          },
          { title: '页面类型', dataIndex: 'page_key', width: 110, render: (value: DecorationPageKey | 'custom') => pageLabel(value) },
          {
            title: '视觉风格',
            width: 110,
            render: (_: unknown, record: DecorationScheme) => record.page.style_version === 'v2'
              ? <Tag color="green">风格二 · 新版</Tag>
              : <Tag>风格一 · 经典</Tag>,
          },
          {
            title: '公众号页面状态',
            width: 130,
            render: (_: unknown, record: DecorationScheme) => record.page_key === 'custom'
              ? <Tag>自定义页</Tag>
              : <Switch
                size="small"
                checked={record.active?.h5 ?? false}
                loading={busyId === record.id}
                onChange={(checked) => void toggleChannel(record, 'h5', checked)}
              />,
          },
          {
            title: '小程序页面状态',
            width: 130,
            render: (_: unknown, record: DecorationScheme) => record.page_key === 'custom'
              ? <Tag color="blue">链接直达</Tag>
              : <Switch
                size="small"
                checked={record.active?.miniapp ?? false}
                loading={busyId === record.id}
                onChange={(checked) => void toggleChannel(record, 'miniapp', checked)}
              />,
          },
          {
            title: '所属区域',
            width: 180,
            render: (_: unknown, record: DecorationScheme) => record.campus_name
              ? <Tag color="blue">{record.campus_name}</Tag>
              : <Tag>全站</Tag>,
          },
          {
            title: '小程序链接',
            width: 300,
            render: (_: unknown, record: DecorationScheme) => record.mini_path
              ? <Typography.Text code copyable={{ text: record.mini_path, tooltips: ['复制链接', '已复制'] }} style={{ whiteSpace: 'nowrap' }}>{record.mini_path}</Typography.Text>
              : <Typography.Text type="secondary">—</Typography.Text>,
          },
          { title: '新建时间', dataIndex: 'created_at', width: 160, render: (value: string) => formatTime(value) },
          { title: '最后修改时间', dataIndex: 'updated_at', width: 160, render: (value: string) => formatTime(value) },
          {
            title: '操作',
            width: 230,
            fixed: 'right',
            render: (_: unknown, record: DecorationScheme) => <Space size={4} wrap>
              <Button size="small" type="link" icon={<EditOutlined />} onClick={() => setEditing(record)}>装修</Button>
              <Button size="small" type="link" icon={<CopyOutlined />} loading={busyId === record.id} onClick={() => void handleDuplicate(record)}>复制</Button>
              <Popconfirm
                title="删除后不可恢复，确认删除该页面方案？"
                onConfirm={() => void handleDelete(record)}
                disabled={record.derived}
              >
                <Button size="small" type="link" danger icon={<DeleteOutlined />} disabled={record.derived}>删除</Button>
              </Popconfirm>
            </Space>,
          },
        ]}
      />
    </Card>

    <Modal
      title="新建页面方案"
      open={createOpen}
      confirmLoading={creating}
      onOk={() => void handleCreate()}
      onCancel={() => setCreateOpen(false)}
      destroyOnHidden
    >
      <Form form={createForm} layout="vertical" initialValues={{ page_key: 'home', campus_id: campusScoped ? undefined : null }}>
        <Form.Item name="name" label="页面名称" rules={[{ required: true, message: '请填写页面名称。' }, { max: 40, message: '不能超过 40 个字符。' }]}>
          <Input placeholder="如：国庆活动首页" maxLength={40} />
        </Form.Item>
        <Form.Item name="page_key" label="页面类型" rules={[{ required: true }]}>
          <Select options={(overview?.page_types ?? []).map((item) => ({ value: item.key, label: item.label }))} />
        </Form.Item>
        <Form.Item
          name="campus_id"
          label="所属区域"
          rules={campusScoped ? [{ required: true, message: '请选择本校。' }] : []}
          extra={campusScoped
            ? '只能选择本人负责的学校；方案只对该校生效。'
            : '留空为全站方案；选择学校后只对该校生效，未选择的学校继续使用全站装修。'}
        >
          <Select
            allowClear={!campusScoped}
            showSearch
            filterOption={false}
            loading={campusLoading}
            placeholder={campusScoped ? '选择本校' : '全站（不限学校）'}
            options={campusOptions}
            onSearch={handleCampusSearch}
            notFoundContent={campusLoading ? '加载中…' : '输入学校名称或编码搜索'}
          />
        </Form.Item>
        <Typography.Text type="secondary">创建时会复制该校当前实际看到的页面内容，保存后可随时切换生效。</Typography.Text>
      </Form>
    </Modal>
  </>
}
