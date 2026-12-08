import { DeleteOutlined, EditOutlined, FileTextOutlined, PlusOutlined, ReloadOutlined, SendOutlined, ThunderboltOutlined } from '@ant-design/icons'
import { Alert, Button, Checkbox, Drawer, Form, Input, InputNumber, Modal, Popconfirm, Radio, Select, Space, Switch, Table, Tag, Tooltip, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  bulkCreateXpRobotPostTemplates,
  createXpRobotPostBot,
  createXpRobotPostTemplate,
  deleteXpRobotPostBot,
  deleteXpRobotPostTemplate,
  duplicateXpRobotPostBot,
  generateXpRobotPostTemplates,
  listXpRobotForwardFilterOptions,
  listXpRobotPostBots,
  listXpRobotPostBotLogs,
  listXpRobotPostTemplates,
  publishXpRobotPostBotNow,
  updateXpRobotPostBot,
  updateXpRobotPostBotStatus,
  updateXpRobotPostTemplate,
  type XpRobotForumCategory,
  type XpRobotPostBot,
  type XpRobotPostBotInput,
  type XpRobotPostBotLog,
  type XpRobotPostTemplate,
  type XpRobotPostTemplateDraft,
  type XpRobotSchoolOption,
} from '../../api/admin'
import { formatRobotTime } from './robotUtils'
import { useRobotRecentVerification } from './useRobotRecentVerification'

interface Props {
  canManage: boolean
  requiresMfa: boolean
}

const SOURCE_LABELS: Record<string, string> = {
  pool: '人工帖子池',
  history: '复用历史帖子',
  ai: 'AI 生成',
}

const WEEKDAYS = [
  { label: '周一', value: 1 }, { label: '周二', value: 2 }, { label: '周三', value: 3 }, { label: '周四', value: 4 },
  { label: '周五', value: 5 }, { label: '周六', value: 6 }, { label: '周日', value: 7 },
]

const TIME_RULE = { pattern: /^([01]\d|2[0-3]):[0-5]\d$/, message: '请使用 HH:mm 格式，例如 09:00。' }

export function PostBotPanel({ canManage, requiresMfa }: Props) {
  const [messageApi, messageContext] = message.useMessage()
  const { runWrite, verificationContext } = useRobotRecentVerification(requiresMfa)
  const [form] = Form.useForm<XpRobotPostBotInput>()
  const [templateForm] = Form.useForm<{ title: string; content: string; enabled: boolean; sort: number }>()
  const [items, setItems] = useState<XpRobotPostBot[]>([])
  const [schools, setSchools] = useState<XpRobotSchoolOption[]>([])
  const [categories, setCategories] = useState<XpRobotForumCategory[]>([])
  const [loading, setLoading] = useState(false)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<XpRobotPostBot | null>(null)
  const [saving, setSaving] = useState(false)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [publishingId, setPublishingId] = useState<string | null>(null)
  const [duplicateSource, setDuplicateSource] = useState<XpRobotPostBot | null>(null)
  const [duplicateName, setDuplicateName] = useState('')
  const [duplicating, setDuplicating] = useState(false)
  const [templatesFor, setTemplatesFor] = useState<XpRobotPostBot | null>(null)
  const [templates, setTemplates] = useState<XpRobotPostTemplate[]>([])
  const [templatesLoading, setTemplatesLoading] = useState(false)
  const [templateOpen, setTemplateOpen] = useState(false)
  const [templateEditing, setTemplateEditing] = useState<XpRobotPostTemplate | null>(null)
  const [templateSaving, setTemplateSaving] = useState(false)
  const [aiOpen, setAiOpen] = useState(false)
  const [aiCount, setAiCount] = useState(5)
  const [aiInstruction, setAiInstruction] = useState('')
  const [aiGenerating, setAiGenerating] = useState(false)
  const [aiSaving, setAiSaving] = useState(false)
  const [aiDrafts, setAiDrafts] = useState<Array<XpRobotPostTemplateDraft & { picked: boolean }>>([])
  const [logsFor, setLogsFor] = useState<XpRobotPostBot | null>(null)
  const [logs, setLogs] = useState<XpRobotPostBotLog[]>([])
  const [logsLoading, setLogsLoading] = useState(false)
  const [logsPage, setLogsPage] = useState(1)
  const [logsTotal, setLogsTotal] = useState(0)
  const [logsStatus, setLogsStatus] = useState<'all' | 'success' | 'failed'>('all')

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [result, options] = await Promise.all([listXpRobotPostBots(), listXpRobotForwardFilterOptions()])
      setItems(result.items)
      setSchools(options.schools)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '发帖机器人加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const loadLogs = useCallback(async (
    bot: XpRobotPostBot,
    page = 1,
    status: 'all' | 'success' | 'failed' = 'all',
  ) => {
    setLogsLoading(true)
    try {
      const result = await listXpRobotPostBotLogs(bot.id, {
        page, page_size: 20, status: status === 'all' ? undefined : status,
      })
      setLogs(result.items)
      setLogsTotal(result.pagination.total)
      setLogsPage(page)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '发布日志加载失败。')
    } finally {
      setLogsLoading(false)
    }
  }, [messageApi])

  const openLogs = (record: XpRobotPostBot) => {
    setLogsFor(record)
    setLogsStatus('all')
    setLogs([])
    setLogsTotal(0)
    void loadLogs(record, 1, 'all')
  }

  const loadCategories = async (campusId?: string) => {
    if (!campusId) {
      setCategories([])
      return
    }
    try {
      const options = await listXpRobotForwardFilterOptions(campusId)
      setCategories(options.categories)
    } catch {
      setCategories([])
    }
  }

  const openEditor = (record: XpRobotPostBot | null) => {
    setEditing(record)
    setEditorOpen(true)
    form.resetFields()
    if (record) {
      form.setFieldsValue({
        name: record.name, enabled: record.enabled, campus_id: record.campus_id ?? undefined,
        category_code: record.category_code, content_source: record.content_source,
        posts_per_day: record.posts_per_day, posts_per_run: record.posts_per_run,
        active_weekdays: record.active_weekdays,
        active_start: record.active_start, active_end: record.active_end,
        min_gap_minutes: record.min_gap_minutes, history_min_likes: record.history_min_likes,
        ai_prompt: record.ai_prompt ?? undefined,
      })
      void loadCategories(record.campus_id ?? undefined)
    } else {
      form.setFieldsValue({
        enabled: true, content_source: 'pool', posts_per_day: 3, posts_per_run: 1, active_weekdays: [1, 2, 3, 4, 5, 6, 7],
        active_start: '09:00', active_end: '22:00', min_gap_minutes: 60, history_min_likes: 0,
      } as XpRobotPostBotInput)
    }
  }

  const save = async () => {
    const values = await form.validateFields()
    setSaving(true)
    try {
      const payload = { ...values, ai_prompt: values.ai_prompt?.trim() || null }
      const saved = editing
        ? await runWrite(() => updateXpRobotPostBot(editing.id, payload), '保存失败，请稍后重试。')
        : await runWrite(() => createXpRobotPostBot(payload), '创建失败，请稍后重试。')
      if (!saved) return
      setEditorOpen(false)
      messageApi.success(editing ? '发帖机器人已更新。' : '发帖机器人已创建。')
      void load()
    } finally {
      setSaving(false)
    }
  }

  const toggle = async (record: XpRobotPostBot, enabled: boolean) => {
    setBusyId(record.id)
    try {
      const updated = await runWrite(() => updateXpRobotPostBotStatus(record.id, enabled), '状态调整失败。')
      if (!updated) return
      setItems((current) => current.map((item) => item.id === updated.id ? updated : item))
      messageApi.success(enabled ? '已启用发帖机器人。' : '已停用发帖机器人。')
    } finally {
      setBusyId(null)
    }
  }

  const remove = async (record: XpRobotPostBot) => {
    setBusyId(record.id)
    try {
      const result = await runWrite(() => deleteXpRobotPostBot(record.id), '删除失败。')
      if (!result) return
      setItems((current) => current.filter((item) => item.id !== record.id))
      messageApi.success('发帖机器人已删除。')
    } finally {
      setBusyId(null)
    }
  }

  const openDuplicate = (record: XpRobotPostBot) => {
    setDuplicateSource(record)
    setDuplicateName(`${record.name} · 副本`.slice(0, 100))
  }

  const submitDuplicate = async () => {
    if (!duplicateSource) return
    setDuplicating(true)
    try {
      const copied = await runWrite(
        () => duplicateXpRobotPostBot(duplicateSource.id, { name: duplicateName.trim() || undefined }),
        '复制失败，请稍后重试。',
      )
      if (!copied) return
      messageApi.success(`已复制为「${copied.name}」，副本默认停用，请确认后再启用。`)
      setDuplicateSource(null)
      void load()
    } finally {
      setDuplicating(false)
    }
  }

  const publishNow = async (record: XpRobotPostBot) => {
    setPublishingId(record.id)
    try {
      const result = await runWrite(() => publishXpRobotPostBotNow(record.id), '立即发帖失败。')
      // 手动发布后立即打开日志抽屉，成功/失败原因一目了然。
      openLogs(record)
      if (!result) return
      messageApi.success(`已发布帖子：${result.title}`)
      void load()
    } finally {
      setPublishingId(null)
    }
  }

  const openTemplates = async (record: XpRobotPostBot) => {
    setTemplatesFor(record)
    setTemplatesLoading(true)
    try {
      const result = await listXpRobotPostTemplates(record.id)
      setTemplates(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '帖子池加载失败。')
    } finally {
      setTemplatesLoading(false)
    }
  }

  const openTemplateEditor = (record: XpRobotPostTemplate | null) => {
    setTemplateEditing(record)
    setTemplateOpen(true)
    templateForm.resetFields()
    if (record) {
      templateForm.setFieldsValue({ title: record.title, content: record.content, enabled: record.enabled, sort: record.sort })
    } else {
      templateForm.setFieldsValue({ enabled: true, sort: 0 } as { title: string; content: string; enabled: boolean; sort: number })
    }
  }

  const saveTemplate = async () => {
    if (!templatesFor) return
    const values = await templateForm.validateFields()
    setTemplateSaving(true)
    try {
      const saved = templateEditing
        ? await runWrite(() => updateXpRobotPostTemplate(templatesFor.id, templateEditing.id, values), '保存失败。')
        : await runWrite(() => createXpRobotPostTemplate(templatesFor.id, values), '创建失败。')
      if (!saved) return
      setTemplateOpen(false)
      messageApi.success(templateEditing ? '帖子模板已更新。' : '帖子模板已添加。')
      await openTemplates(templatesFor)
      void load()
    } finally {
      setTemplateSaving(false)
    }
  }

  const removeTemplate = async (record: XpRobotPostTemplate) => {
    if (!templatesFor) return
    const result = await runWrite(() => deleteXpRobotPostTemplate(templatesFor.id, record.id), '删除失败。')
    if (!result) return
    setTemplates((current) => current.filter((item) => item.id !== record.id))
    messageApi.success('帖子模板已删除。')
    void load()
  }

  const openAiGenerator = () => {
    setAiCount(5)
    setAiInstruction(templatesFor?.ai_prompt ?? '')
    setAiDrafts([])
    setAiOpen(true)
  }

  const generateDrafts = async () => {
    if (!templatesFor) return
    setAiGenerating(true)
    try {
      const result = await runWrite(
        () => generateXpRobotPostTemplates(templatesFor.id, {
          count: aiCount,
          instruction: aiInstruction.trim() || null,
        }),
        'AI 生成失败，请检查服务配置后重试。',
      )
      if (!result) return
      setAiDrafts(result.items.map((item) => ({ ...item, picked: true })))
      if (result.items.length < aiCount) {
        messageApi.warning(`AI 仅返回 ${result.items.length} 条可用内容，已全部列出。`)
      }
    } finally {
      setAiGenerating(false)
    }
  }

  const saveDrafts = async () => {
    if (!templatesFor) return
    const picked = aiDrafts.filter((item) => item.picked)
    if (!picked.length) {
      messageApi.warning('请至少选择一条内容。')
      return
    }
    setAiSaving(true)
    try {
      const result = await runWrite(
        () => bulkCreateXpRobotPostTemplates(templatesFor.id, picked.map(({ title, content }) => ({ title, content }))),
        '写入帖子池失败。',
      )
      if (!result) return
      messageApi.success(`已加入帖子池 ${result.items.length} 条。`)
      setAiOpen(false)
      await openTemplates(templatesFor)
      void load()
    } finally {
      setAiSaving(false)
    }
  }

  const columns: ColumnsType<XpRobotPostBot> = [
    {
      title: '机器人', width: 200, fixed: 'left',
      render: (_, record) => <div>
        <Typography.Text strong>{record.name}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', marginTop: 4, fontSize: 12 }}>
          {record.campus_name || '未绑定学校'} · {record.category_name}
        </Typography.Text>
      </div>,
    },
    {
      title: '状态', width: 90,
      render: (_, record) => <Switch
        size="small" checked={record.enabled} disabled={!canManage || busyId === record.id} loading={busyId === record.id}
        checkedChildren="启用" unCheckedChildren="停用" onChange={(enabled) => void toggle(record, enabled)}
      />,
    },
    {
      title: '内容来源', width: 130,
      render: (_, record) => <Space direction="vertical" size={2}>
        <Tag>{SOURCE_LABELS[record.content_source] ?? record.content_source}</Tag>
        {record.content_source === 'pool'
          ? <Typography.Text type="secondary" style={{ fontSize: 12 }}>可用模板 {record.templates_available}/{record.templates_total}</Typography.Text>
          : null}
      </Space>,
    },
    {
      title: '发布节奏', width: 170,
      render: (_, record) => <div>
        <Typography.Text>今日 {record.posted_today}/{record.posts_per_day} 条</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', marginTop: 4, fontSize: 12 }}>
          {record.active_start}–{record.active_end} · 间隔≥{record.min_gap_minutes} 分钟 · 每轮 {record.posts_per_run} 条
        </Typography.Text>
      </div>,
    },
    {
      title: '最近发布', width: 170,
      render: (_, record) => <div>
        {formatRobotTime(record.last_posted_at)}
        {record.last_error
          ? <Tooltip title={record.last_error}>
              <Typography.Link type="danger" style={{ display: 'block', marginTop: 4, fontSize: 12 }} onClick={() => openLogs(record)}>最近一次失败</Typography.Link>
            </Tooltip>
          : null}
      </div>,
    },
    {
      title: '操作', width: 380, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<EditOutlined />} disabled={!canManage} onClick={() => openEditor(record)}>编辑</Button>
        <Button type="link" size="small" disabled={!canManage} onClick={() => openDuplicate(record)}>复制</Button>
        <Button type="link" size="small" disabled={!canManage || record.content_source !== 'pool'} onClick={() => void openTemplates(record)}>帖子池</Button>
        <Button type="link" size="small" icon={<SendOutlined />} loading={publishingId === record.id} disabled={!canManage} onClick={() => void publishNow(record)}>立即发一条</Button>
        <Button type="link" size="small" icon={<FileTextOutlined />} onClick={() => openLogs(record)}>发布日志</Button>
        <Popconfirm title="删除该发帖机器人？" description="已发布的帖子不会删除。" disabled={!canManage} onConfirm={() => void remove(record)}>
          <Button type="link" size="small" danger icon={<DeleteOutlined />} disabled={!canManage} loading={busyId === record.id}>删除</Button>
        </Popconfirm>
      </Space>,
    },
  ]

  const templateColumns: ColumnsType<XpRobotPostTemplate> = [
    { title: '标题', width: 180, render: (_, record) => <Typography.Text strong ellipsis={{ tooltip: record.title }}>{record.title}</Typography.Text> },
    { title: '正文', render: (_, record) => <Typography.Text ellipsis={{ tooltip: record.content }} style={{ maxWidth: 360 }}>{record.content}</Typography.Text> },
    { title: '状态', width: 100, render: (_, record) => <Tag color={record.enabled ? 'green' : 'default'}>{record.enabled ? '启用' : '停用'}</Tag> },
    { title: '已使用', width: 170, render: (_, record) => record.used_at ? formatRobotTime(record.used_at) : '未使用' },
    {
      title: '操作', width: 120,
      render: (_, record) => <Space size={0}>
        <Button type="link" size="small" disabled={!canManage} onClick={() => openTemplateEditor(record)}>编辑</Button>
        <Popconfirm title="删除该模板？" onConfirm={() => void removeTemplate(record)}>
          <Button type="link" size="small" danger disabled={!canManage}>删除</Button>
        </Popconfirm>
      </Space>,
    },
  ]

  const logColumns: ColumnsType<XpRobotPostBotLog> = [
    { title: '时间', width: 160, dataIndex: 'created_at', render: (value: string) => formatRobotTime(value) },
    {
      title: '触发', width: 90, dataIndex: 'trigger',
      render: (value: string) => <Tag color={value === 'manual' ? 'blue' : 'default'}>{value === 'manual' ? '手动' : '调度'}</Tag>,
    },
    {
      title: '状态', width: 90, dataIndex: 'status',
      render: (value: string) => <Tag color={value === 'success' ? 'green' : 'red'}>{value === 'success' ? '成功' : '失败'}</Tag>,
    },
    {
      title: '标题', dataIndex: 'title',
      render: (value: string | null) => value
        ? <Typography.Text ellipsis={{ tooltip: value }}>{value}</Typography.Text>
        : <Typography.Text type="secondary">—</Typography.Text>,
    },
    {
      title: '错误信息', dataIndex: 'error',
      render: (value: string | null) => value
        ? <Typography.Text type="danger" style={{ whiteSpace: 'pre-wrap', display: 'block' }}>{value}</Typography.Text>
        : <Typography.Text type="secondary">—</Typography.Text>,
    },
    {
      title: '关联帖子', width: 190, dataIndex: 'post_id',
      render: (value: string | null) => value
        ? <Typography.Text copyable={{ text: value }} style={{ fontSize: 12 }}>{value}</Typography.Text>
        : <Typography.Text type="secondary">—</Typography.Text>,
    },
  ]

  return (
    <>
      {messageContext}
      {verificationContext}
      <Alert
        type="info" showIcon style={{ marginBottom: 16 }}
        message="发帖机器人按设定频率与时段自动在指定学校论坛发布帖子，用于补充平台活跃度。"
        description="内容来源支持人工帖子池、复用本校高赞历史帖子、AI 生成（需配置 ROBOT_AI_* 环境变量）。发布账号为系统虚拟用户，不影响真实学生。"
      />
      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 12 }}>
        <Space>
          <Button icon={<ReloadOutlined />} onClick={() => void load()} loading={loading}>刷新</Button>
          <Typography.Text type="secondary">共 {items.length} 个发帖机器人</Typography.Text>
        </Space>
        <Button type="primary" icon={<PlusOutlined />} disabled={!canManage} onClick={() => openEditor(null)}>新建发帖机器人</Button>
      </div>
      <Table rowKey="id" size="small" loading={loading} columns={columns} dataSource={items} scroll={{ x: 1200 }} pagination={false} />

      <Modal
        title="复制发帖机器人" open={!!duplicateSource} confirmLoading={duplicating}
        onOk={() => void submitDuplicate()} onCancel={() => setDuplicateSource(null)} okText="复制" destroyOnHidden
      >
        <Alert
          type="info" showIcon style={{ marginBottom: 16 }}
          message="复制会保留学校、分类、内容来源、发布节奏、AI 提示词与帖子池内容。"
          description="副本默认停用，且不会继承已发布数量与最近发布记录。"
        />
        <Form layout="vertical">
          <Form.Item label="副本名称">
            <Input maxLength={100} value={duplicateName} onChange={(event) => setDuplicateName(event.target.value)} placeholder="留空则自动追加“· 副本”" />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title={editing ? '编辑发帖机器人' : '新建发帖机器人'} open={editorOpen} width={640}
        confirmLoading={saving} onOk={() => void save()} onCancel={() => setEditorOpen(false)} okText="保存" destroyOnHidden
      >
        <Form form={form} layout="vertical" requiredMark={false}>
          <Form.Item label="名称" name="name" rules={[{ required: true, message: '请输入名称。' }]}>
            <Input maxLength={100} placeholder="例如：校园活跃小助手" />
          </Form.Item>
          <Space size={12} style={{ width: '100%' }} align="start">
            <Form.Item label="学校" name="campus_id" rules={[{ required: true, message: '请选择学校。' }]} style={{ width: 280 }}>
              <Select
                showSearch optionFilterProp="label" placeholder="选择学校"
                options={schools.map((school) => ({ label: school.name, value: school.id }))}
                onChange={(value: string) => { form.setFieldValue('category_code', undefined); void loadCategories(value) }}
              />
            </Form.Item>
            <Form.Item label="分类" name="category_code" rules={[{ required: true, message: '请选择分类。' }]} style={{ width: 200 }}>
              <Select placeholder="先选择学校" disabled={!categories.length}
                options={categories.map((category) => ({ label: category.name, value: category.code }))} />
            </Form.Item>
            <Form.Item label="启用" name="enabled" valuePropName="checked">
              <Switch checkedChildren="启用" unCheckedChildren="停用" />
            </Form.Item>
          </Space>
          <Form.Item label="内容来源" name="content_source" rules={[{ required: true }]}>
            <Select options={[
              { label: '人工帖子池（推荐，可预览审核）', value: 'pool' },
              { label: '复用本校高赞历史帖子', value: 'history' },
              { label: 'AI 生成（需配置模型服务）', value: 'ai' },
            ]} />
          </Form.Item>
          <Form.Item noStyle shouldUpdate={(prev, next) => prev.content_source !== next.content_source}>
            {({ getFieldValue }) => {
              const source = getFieldValue('content_source')
              if (source === 'history') {
                return <Form.Item label="历史帖子最低点赞数" name="history_min_likes">
                  <InputNumber min={0} max={100000} style={{ width: 200 }} />
                </Form.Item>
              }
              if (source === 'ai') {
                return <Form.Item label="生成要求（可选）" name="ai_prompt">
                  <Input.TextArea maxLength={1000} rows={3} showCount placeholder="例如：围绕食堂、图书馆、选课等校园话题，语气自然，避免广告。" />
                </Form.Item>
              }
              return null
            }}
          </Form.Item>
          <Space size={12} align="start" wrap>
            <Form.Item label="每日最多" name="posts_per_day" rules={[{ required: true }]}>
              <InputNumber min={1} max={10000} style={{ width: 120 }} />
            </Form.Item>
            <Form.Item label="每轮发布（条）" name="posts_per_run" rules={[{ required: true }]} tooltip="调度每分钟执行一次，压测转发链路时可设为 3。">
              <InputNumber min={1} max={20} style={{ width: 130 }} />
            </Form.Item>
            <Form.Item label="最短间隔（分钟）" name="min_gap_minutes" rules={[{ required: true }]}>
              <InputNumber min={1} max={1440} style={{ width: 150 }} />
            </Form.Item>
            <Form.Item label="活跃时段" required style={{ marginBottom: 0 }}>
              <Space.Compact>
                <Form.Item name="active_start" noStyle rules={[{ required: true, ...TIME_RULE }]}>
                  <Input placeholder="09:00" style={{ width: 90 }} />
                </Form.Item>
                <Input style={{ width: 32, pointerEvents: 'none', textAlign: 'center' }} value="—" readOnly />
                <Form.Item name="active_end" noStyle rules={[{ required: true, ...TIME_RULE }]}>
                  <Input placeholder="22:00" style={{ width: 90 }} />
                </Form.Item>
              </Space.Compact>
            </Form.Item>
          </Space>
          <Form.Item label="活跃星期" name="active_weekdays" rules={[{ required: true, message: '请至少选择一天。' }]}>
            <Checkbox.Group options={WEEKDAYS} />
          </Form.Item>
        </Form>
      </Modal>

      <Drawer
        title={templatesFor ? `帖子池 · ${templatesFor.name}` : '帖子池'} width={720} open={Boolean(templatesFor)}
        onClose={() => setTemplatesFor(null)} destroyOnHidden
        extra={<Space size={8}>
          <Button size="small" icon={<ThunderboltOutlined />} disabled={!canManage} onClick={openAiGenerator}>AI 生成</Button>
          <Button type="primary" size="small" icon={<PlusOutlined />} disabled={!canManage} onClick={() => openTemplateEditor(null)}>添加模板</Button>
        </Space>}
      >
        <Typography.Paragraph type="secondary" style={{ fontSize: 12 }}>
          支持变量 {'${campus}'}（学校名）、{'${date}'}（当天日期）、{'${weekday}'}（星期）、{'${category}'}（分类名）。模板用完后会从头循环。
          也可点右上角「AI 生成」按该机器人的学校与分类批量产出候选内容，确认后加入池中。
        </Typography.Paragraph>
        <Table rowKey="id" size="small" loading={templatesLoading} columns={templateColumns} dataSource={templates} pagination={false} />
      </Drawer>

      <Drawer
        title={logsFor ? `发布日志 · ${logsFor.name}` : '发布日志'} width={820} open={Boolean(logsFor)}
        onClose={() => setLogsFor(null)} destroyOnHidden
        extra={<Space size={8}>
          <Radio.Group
            size="small" value={logsStatus} optionType="button" buttonStyle="solid"
            onChange={(event) => {
              const next = event.target.value as 'all' | 'success' | 'failed'
              setLogsStatus(next)
              if (logsFor) void loadLogs(logsFor, 1, next)
            }}
            options={[
              { label: '全部', value: 'all' },
              { label: '成功', value: 'success' },
              { label: '失败', value: 'failed' },
            ]}
          />
          <Button size="small" icon={<ReloadOutlined />} loading={logsLoading} onClick={() => logsFor && void loadLogs(logsFor, logsPage, logsStatus)}>刷新</Button>
        </Space>}
      >
        <Typography.Paragraph type="secondary" style={{ fontSize: 12 }}>
          每次调度或手动发帖都会留痕：成功会关联生成的帖子 ID，失败会记录具体错误。便于排查机器人为何停发。
        </Typography.Paragraph>
        <Table
          rowKey="id" size="small" loading={logsLoading} columns={logColumns} dataSource={logs} scroll={{ x: 760 }}
          pagination={{
            current: logsPage, pageSize: 20, total: logsTotal, showSizeChanger: false,
            onChange: (page) => { if (logsFor) void loadLogs(logsFor, page, logsStatus) },
          }}
        />
      </Drawer>

      <Modal
        title={templatesFor ? `AI 生成帖子池 · ${templatesFor.name}` : 'AI 生成帖子池'} open={aiOpen} width={720}
        onCancel={() => { if (!aiGenerating && !aiSaving) setAiOpen(false) }} destroyOnHidden
        footer={[
          <Button key="cancel" disabled={aiGenerating || aiSaving} onClick={() => setAiOpen(false)}>取消</Button>,
          aiDrafts.length
            ? <Button key="regen" disabled={aiSaving} loading={aiGenerating} onClick={() => void generateDrafts()}>重新生成</Button>
            : null,
          aiDrafts.length
            ? <Button key="save" type="primary" loading={aiSaving} disabled={aiGenerating} onClick={() => void saveDrafts()}>
                加入帖子池（{aiDrafts.filter((item) => item.picked).length}）
              </Button>
            : <Button key="generate" type="primary" loading={aiGenerating} onClick={() => void generateDrafts()}>AI 生成</Button>,
        ]}
      >
        <Alert
          type="info" showIcon style={{ marginBottom: 16 }}
          message="按该机器人的学校与分类生成候选内容，默认覆盖食堂、图书馆、社团等多个校园场景，预览确认后再写入帖子池。"
          description="生成时会避开帖子池已有标题，并过滤高度相似或重复结尾的文案。需要服务端配置 ROBOT_AI_BASE_URL / ROBOT_AI_API_KEY / ROBOT_AI_MODEL。"
        />
        <Space size={12} align="start" style={{ marginBottom: 16 }}>
          <div>
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>生成数量</Typography.Text>
            <InputNumber min={1} max={10} value={aiCount} disabled={aiGenerating || aiSaving}
              onChange={(value) => setAiCount(value ?? 1)} style={{ width: 120, display: 'block' }} />
          </div>
        </Space>
        <Typography.Text type="secondary" style={{ fontSize: 12 }}>生成要求（可选）</Typography.Text>
        <Input.TextArea
          rows={3} maxLength={1000} showCount value={aiInstruction} disabled={aiGenerating || aiSaving}
          onChange={(event) => setAiInstruction(event.target.value)}
          placeholder="例如：多写食堂、图书馆、社团、宿舍等不同场景，语气像普通学生，避免营销腔和套话。"
          style={{ marginBottom: aiDrafts.length ? 16 : 0 }}
        />
        {aiDrafts.length ? (
          <div style={{ maxHeight: 340, overflowY: 'auto' }}>
            {aiDrafts.map((draft, index) => (
              <div key={`${draft.title}-${index}`} style={{ border: '1px solid #f0f0f0', borderRadius: 8, padding: 12, marginBottom: 8 }}>
                <Checkbox
                  checked={draft.picked}
                  onChange={() => setAiDrafts((current) => current.map((item, i) => i === index ? { ...item, picked: !item.picked } : item))}
                >
                  <Typography.Text strong>{draft.title}</Typography.Text>
                </Checkbox>
                <Typography.Paragraph type="secondary" style={{ margin: '6px 0 0', fontSize: 12, whiteSpace: 'pre-wrap' }}>
                  {draft.content}
                </Typography.Paragraph>
              </div>
            ))}
          </div>
        ) : null}
      </Modal>

      <Modal
        title={templateEditing ? '编辑帖子模板' : '添加帖子模板'} open={templateOpen} width={620}
        confirmLoading={templateSaving} onOk={() => void saveTemplate()} onCancel={() => setTemplateOpen(false)} okText="保存" destroyOnHidden
      >
        <Form form={templateForm} layout="vertical" requiredMark={false}>
          <Form.Item label="标题" name="title" rules={[{ required: true, min: 5, max: 100, message: '标题需 5–100 字。' }]}>
            <Input maxLength={100} />
          </Form.Item>
          <Form.Item label="正文" name="content" rules={[{ required: true, min: 10, max: 5000, message: '正文需 10–5000 字。' }]}>
            <Input.TextArea rows={6} maxLength={5000} showCount />
          </Form.Item>
          <Space size={12}>
            <Form.Item label="启用" name="enabled" valuePropName="checked"><Switch /></Form.Item>
            <Form.Item label="排序" name="sort"><InputNumber min={0} max={9999} style={{ width: 120 }} /></Form.Item>
          </Space>
        </Form>
      </Modal>
    </>
  )
}
