import { ClockCircleOutlined, DeleteOutlined, PlusOutlined, ReloadOutlined, SendOutlined, UploadOutlined } from '@ant-design/icons'
import { Alert, Button, DatePicker, Form, Image, Input, InputNumber, Modal, Popconfirm, Segmented, Select, Space, Switch, Table, Tabs, Tag, Typography, Upload, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { UploadFile } from 'antd/es/upload/interface'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  XP_ROBOT_FORWARD_LINK_FORMAT_OPTIONS,
  createXpRobotMoment,
  deleteXpRobotMoment,
  deleteXpRobotSentMoment,
  listXpRobotAccounts,
  listXpRobotDevices,
  listXpRobotMomentFilterOptions,
  listXpRobotMomentLogs,
  listXpRobotMoments,
  listXpRobotSentMoments,
  previewXpRobotMoment,
  sendXpRobotMoment,
  testXpRobotMoment,
  updateXpRobotMoment,
  updateXpRobotMomentStatus,
  uploadMediaFile,
  verifyAdminRecent,
  type XpRobotAccount,
  type XpRobotDevice,
  type XpRobotForumCategory,
  type XpRobotForwardPostStatus,
  type XpRobotForwardTaskStatus,
  type XpRobotMomentConfig,
  type XpRobotMomentItem,
  type XpRobotMomentLog,
  type XpRobotMomentPreview,
  type XpRobotMomentTarget,
  type XpRobotSchoolOption,
} from '../../api/admin'
import { formatRobotTime, robotAccountName, robotDeviceName } from './robotUtils'

interface Props {
  configured: boolean
  canManage: boolean
  canSend: boolean
  requiresMfa: boolean
}

interface MomentFormValues {
  name: string
  description?: string
  enabled: boolean
  content_type: 'community_post' | 'task'
  campus_id?: string
  category_codes: string[]
  aggregate_interval: number
  min_messages: number
  max_messages: number
  quiet_start?: string
  quiet_end?: string
  active_weekdays: number[]
  template: string
  footer?: string
  content_max_length: number
  image_limit: number
  link_format: 'url_link' | 'short_link'
}

const formDefaults: MomentFormValues = {
  name: '',
  description: '',
  enabled: true,
  content_type: 'community_post',
  campus_id: undefined,
  category_codes: [],
  aggregate_interval: 15,
  min_messages: 1,
  max_messages: 10,
  quiet_start: '',
  quiet_end: '',
  active_weekdays: [1, 2, 3, 4, 5, 6, 7],
  template: '【${campusName}】${title}\n${summary}',
  footer: '',
  content_max_length: 200,
  image_limit: 9,
  link_format: 'url_link',
}

const weekdayOptions = [
  { value: 1, label: '周一' }, { value: 2, label: '周二' }, { value: 3, label: '周三' }, { value: 4, label: '周四' },
  { value: 5, label: '周五' }, { value: 6, label: '周六' }, { value: 7, label: '周日' },
]

const statusLabel: Record<string, { text: string; color: string }> = {
  success: { text: '已发布', color: 'success' },
  failed: { text: '失败', color: 'error' },
  unknown: { text: '结果未知', color: 'warning' },
}

export function MomentPanel({ configured, canManage, canSend, requiresMfa }: Props) {
  const [messageApi, contextHolder] = message.useMessage()
  const [activeTab, setActiveTab] = useState('configs')
  const [configs, setConfigs] = useState<XpRobotMomentConfig[]>([])
  const [configsLoading, setConfigsLoading] = useState(false)
  const [nameFilter, setNameFilter] = useState('')
  const [enabledFilter, setEnabledFilter] = useState<'all' | 'enabled' | 'disabled'>('all')

  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<XpRobotMomentConfig | null>(null)
  const [editorSaving, setEditorSaving] = useState(false)
  const [form] = Form.useForm<MomentFormValues>()
  const [targets, setTargets] = useState<XpRobotMomentTarget[]>([])
  const [schools, setSchools] = useState<XpRobotSchoolOption[]>([])
  const [categories, setCategories] = useState<XpRobotForumCategory[]>([])
  const [taskCategories, setTaskCategories] = useState<XpRobotForumCategory[]>([])
  const [optionsLoading, setOptionsLoading] = useState(false)
  const [contentType, setContentType] = useState<'community_post' | 'task'>('community_post')
  const [preview, setPreview] = useState<XpRobotMomentPreview | null>(null)
  const [previewing, setPreviewing] = useState(false)

  const [editorDevices, setEditorDevices] = useState<XpRobotDevice[]>([])
  const [editorDeviceId, setEditorDeviceId] = useState('')
  const [editorAccounts, setEditorAccounts] = useState<XpRobotAccount[]>([])
  const [editorWxid, setEditorWxid] = useState('')
  const [editorAccountsLoading, setEditorAccountsLoading] = useState(false)

  const [testConfig, setTestConfig] = useState<XpRobotMomentConfig | null>(null)
  const [testTargetId, setTestTargetId] = useState('')
  const [testCount, setTestCount] = useState(1)
  const [testing, setTesting] = useState(false)

  const [devices, setDevices] = useState<XpRobotDevice[]>([])
  const [devicesLoading, setDevicesLoading] = useState(false)
  const [deviceId, setDeviceId] = useState('')
  const [accounts, setAccounts] = useState<XpRobotAccount[]>([])
  const [accountsLoading, setAccountsLoading] = useState(false)
  const [wxid, setWxid] = useState('')

  const [manualText, setManualText] = useState('')
  const [manualImages, setManualImages] = useState<string[]>([])
  const [manualTiming, setManualTiming] = useState<'now' | 'scheduled'>('now')
  const [manualScheduledAt, setManualScheduledAt] = useState<string | null>(null)
  const [manualSending, setManualSending] = useState(false)
  const [uploading, setUploading] = useState(false)

  const [sentItems, setSentItems] = useState<XpRobotMomentItem[]>([])
  const [sentLoading, setSentLoading] = useState(false)
  const [logs, setLogs] = useState<XpRobotMomentLog[]>([])
  const [logsLoading, setLogsLoading] = useState(false)

  const [recentOpen, setRecentOpen] = useState(false)
  const [recentPassword, setRecentPassword] = useState('')
  const [recentMfa, setRecentMfa] = useState('')
  const [recentOk, setRecentOk] = useState(false)
  const [pendingAction, setPendingAction] = useState<(() => Promise<void>) | null>(null)

  const loadConfigs = useCallback(async () => {
    setConfigsLoading(true)
    try {
      const result = await listXpRobotMoments({
        name: nameFilter.trim() || undefined,
        enabled: enabledFilter === 'all' ? undefined : enabledFilter === 'enabled',
      })
      setConfigs(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '朋友圈配置加载失败。')
    } finally {
      setConfigsLoading(false)
    }
  }, [enabledFilter, messageApi, nameFilter])

  useEffect(() => { void loadConfigs() }, [loadConfigs])

  const loadDevices = useCallback(async () => {
    if (!configured) return
    setDevicesLoading(true)
    try {
      const result = await listXpRobotDevices()
      setDevices(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '设备列表加载失败。')
    } finally {
      setDevicesLoading(false)
    }
  }, [configured, messageApi])

  useEffect(() => { void loadDevices() }, [loadDevices])

  const runWithRecent = (action: () => Promise<void>) => {
    if (recentOk) {
      void action()
      return
    }
    setPendingAction(() => action)
    setRecentPassword('')
    setRecentMfa('')
    setRecentOpen(true)
  }

  const submitRecent = async () => {
    if (!recentPassword.trim()) { messageApi.warning('请输入当前管理员密码。'); return }
    try {
      await verifyAdminRecent(recentPassword, recentMfa.trim() || undefined)
      setRecentOk(true)
      setRecentOpen(false)
      const action = pendingAction
      setPendingAction(null)
      if (action) await action()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '管理员身份验证失败。')
    }
  }

  const selectDevice = async (value: string) => {
    setDeviceId(value)
    setWxid('')
    setAccounts([])
    setSentItems([])
    if (!value) return
    setAccountsLoading(true)
    try {
      const result = await listXpRobotAccounts(value)
      setAccounts(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '微信账号列表加载失败。')
    } finally {
      setAccountsLoading(false)
    }
  }

  const loadFilterOptions = async (campusId?: string) => {
    setOptionsLoading(true)
    try {
      const result = await listXpRobotMomentFilterOptions(campusId)
      setSchools(result.schools)
      setCategories(result.categories)
      setTaskCategories(result.task_categories)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '学校与分类加载失败。')
    } finally {
      setOptionsLoading(false)
    }
  }

  const loadEditorDevices = async () => {
    if (!configured) return
    try {
      const result = await listXpRobotDevices()
      setEditorDevices(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '设备列表加载失败。')
    }
  }

  const selectEditorDevice = async (value: string) => {
    setEditorDeviceId(value)
    setEditorWxid('')
    setEditorAccounts([])
    if (!value) return
    setEditorAccountsLoading(true)
    try {
      const result = await listXpRobotAccounts(value)
      setEditorAccounts(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '微信账号列表加载失败。')
    } finally {
      setEditorAccountsLoading(false)
    }
  }

  const openEditor = async (config?: XpRobotMomentConfig) => {
    setEditing(config ?? null)
    setTargets(config?.moment_targets ?? [])
    setPreview(null)
    if (config) {
      const filter = config.filter_rules
      setContentType(filter.content_type)
      form.setFieldsValue({
        name: config.name,
        description: config.description ?? '',
        enabled: config.enabled,
        content_type: filter.content_type,
        campus_id: filter.campus_id ?? undefined,
        category_codes: filter.categories.map((item) => item.code),
        aggregate_interval: filter.aggregate_interval,
        min_messages: filter.min_messages,
        max_messages: filter.max_messages,
        quiet_start: filter.quiet_start ?? '',
        quiet_end: filter.quiet_end ?? '',
        active_weekdays: filter.active_weekdays,
        template: config.template_config.template,
        footer: config.template_config.footer ?? '',
        content_max_length: config.template_config.content_max_length,
        image_limit: config.template_config.image_limit,
        link_format: config.template_config.link_format ?? 'url_link',
      })
      await loadFilterOptions(filter.campus_id ?? undefined)
    } else {
      setContentType('community_post')
      form.setFieldsValue(formDefaults)
      await loadFilterOptions()
    }
    setEditorDeviceId('')
    setEditorWxid('')
    setEditorAccounts([])
    void loadEditorDevices()
    setEditorOpen(true)
  }

  const categoryOptions = contentType === 'task' ? taskCategories : categories

  const buildPayload = (values: MomentFormValues) => {
    const categoryMap = new Map(categoryOptions.map((item) => [item.code, item.name]))
    return {
      name: values.name.trim(),
      description: values.description?.trim() || null,
      enabled: values.enabled,
      filter_rules: {
        content_type: values.content_type,
        platforms: [],
        campus_id: values.campus_id ?? null,
        campus_name: schools.find((item) => item.id === values.campus_id)?.name ?? null,
        categories: values.category_codes.map((code) => ({ code, name: categoryMap.get(code) ?? code })),
        post_statuses: values.content_type === 'task' ? [] : (['published'] as XpRobotForwardPostStatus[]),
        task_statuses: values.content_type === 'task' ? (['published'] as XpRobotForwardTaskStatus[]) : [],
        aggregate_interval: values.aggregate_interval,
        min_messages: values.min_messages,
        max_messages: values.max_messages,
        quiet_start: values.quiet_start?.trim() || null,
        quiet_end: values.quiet_end?.trim() || null,
        active_weekdays: values.active_weekdays,
      },
      template_config: {
        template: values.template,
        footer: values.footer?.trim() || null,
        keywords: [],
        content_max_length: values.content_max_length,
        link_format: values.link_format,
        image_limit: values.image_limit,
      },
      moment_targets: targets,
    }
  }

  const saveConfig = async (values: MomentFormValues) => {
    if (targets.length === 0) { messageApi.warning('请至少添加一个朋友圈发布账号。'); return }
    const payload = buildPayload(values)
    setEditorSaving(true)
    try {
      runWithRecent(async () => {
        if (editing) {
          await updateXpRobotMoment(editing.id, payload)
        } else {
          await createXpRobotMoment(payload)
        }
        messageApi.success(editing ? '朋友圈配置已保存。' : '朋友圈配置已创建。')
        setEditorOpen(false)
        await loadConfigs()
      })
    } finally {
      setEditorSaving(false)
    }
  }

  const addTarget = () => {
    if (!editorDeviceId || !editorWxid) { messageApi.warning('请选择设备和微信账号。'); return }
    const account = editorAccounts.find((item) => item.wxid === editorWxid)
    const device = editorDevices.find((item) => item.device_id === editorDeviceId)
    if (targets.some((item) => item.wxid === editorWxid)) { messageApi.warning('该账号已添加。'); return }
    setTargets((current) => [...current, {
      target_id: crypto.randomUUID(),
      device_id: editorDeviceId,
      device_name: device ? robotDeviceName(device) : null,
      wxid: editorWxid,
      account_name: account ? robotAccountName(account) : null,
    }])
    setEditorWxid('')
  }

  const previewCurrent = async () => {
    const values = await form.validateFields(['content_type', 'campus_id', 'category_codes', 'aggregate_interval', 'min_messages', 'max_messages', 'active_weekdays', 'template', 'content_max_length', 'image_limit', 'link_format'])
    const payload = buildPayload({ ...formDefaults, ...values } as MomentFormValues)
    setPreviewing(true)
    try {
      setPreview(await previewXpRobotMoment({
        filter_rules: payload.filter_rules,
        template_config: payload.template_config,
        post_count: 1,
      }))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '预览生成失败。')
    } finally {
      setPreviewing(false)
    }
  }

  const openTest = (config: XpRobotMomentConfig) => {
    setTestConfig(config)
    setTestTargetId(config.moment_targets[0]?.target_id ?? '')
    setTestCount(1)
  }

  const submitTest = () => {
    if (!testConfig) return
    if (!testTargetId) { messageApi.warning('请选择测试账号。'); return }
    setTesting(true)
    runWithRecent(async () => {
      try {
        const result = await testXpRobotMoment(testConfig.id, { target_id: testTargetId, post_count: testCount }, crypto.randomUUID())
        messageApi.success(`测试朋友圈已提交，本地状态：${result.status}。`)
        setTestConfig(null)
      } catch (error) {
        messageApi.error(error instanceof ApiError ? error.message : '测试发送失败。')
      } finally {
        setTesting(false)
      }
    })
  }

  const toggleConfig = (config: XpRobotMomentConfig, enabled: boolean) => {
    runWithRecent(async () => {
      try {
        await updateXpRobotMomentStatus(config.id, enabled)
        messageApi.success(enabled ? '配置已启用。' : '配置已停用。')
        await loadConfigs()
      } catch (error) {
        messageApi.error(error instanceof ApiError ? error.message : '更新配置状态失败。')
      }
    })
  }

  const removeConfig = (config: XpRobotMomentConfig) => {
    runWithRecent(async () => {
      try {
        await deleteXpRobotMoment(config.id)
        messageApi.success('朋友圈配置已删除。')
        await loadConfigs()
      } catch (error) {
        messageApi.error(error instanceof ApiError ? error.message : '删除配置失败。')
      }
    })
  }

  const uploadImage = async (file: File) => {
    setUploading(true)
    try {
      const asset = await uploadMediaFile(file)
      setManualImages((current) => current.length >= 9 ? current : [...current, asset.url])
      messageApi.success('图片已上传。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '图片上传失败。')
    } finally {
      setUploading(false)
    }
  }

  const submitManual = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请选择设备和微信账号。'); return }
    if (!manualText.trim() && manualImages.length === 0) { messageApi.warning('朋友圈正文和图片至少填写一项。'); return }
    if (manualTiming === 'scheduled' && (!manualScheduledAt || new Date(manualScheduledAt).getTime() <= Date.now())) {
      messageApi.warning('请选择晚于当前时间的定时时间。')
      return
    }
    setManualSending(true)
    try {
      const result = await sendXpRobotMoment({
        device_id: deviceId,
        wxid,
        text: manualText.trim() || null,
        images: manualImages,
        scheduled_at: manualTiming === 'scheduled' ? manualScheduledAt : null,
      }, crypto.randomUUID())
      if (result.status === 'SCHEDULED') {
        messageApi.success('朋友圈定时发布计划已保存。')
      } else {
        messageApi.success(`朋友圈已提交，状态：${result.status}。请在微信中确认。`)
      }
      setManualText('')
      setManualImages([])
      setManualTiming('now')
      setManualScheduledAt(null)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '朋友圈发布失败。')
    } finally {
      setManualSending(false)
    }
  }

  const loadSent = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请选择设备和微信账号。'); return }
    setSentLoading(true)
    try {
      const result = await listXpRobotSentMoments({ device_id: deviceId, wxid, limit: 30 })
      setSentItems(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '已发朋友圈加载失败。')
    } finally {
      setSentLoading(false)
    }
  }

  const removeSent = async (item: XpRobotMomentItem) => {
    try {
      await deleteXpRobotSentMoment({ device_id: deviceId, wxid, sns_id: item.sns_id })
      messageApi.success('删除请求已提交，请在微信中确认。')
      await loadSent()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '删除朋友圈失败。')
    }
  }

  const loadLogs = async () => {
    setLogsLoading(true)
    try {
      const result = await listXpRobotMomentLogs({ limit: 100 })
      setLogs(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '转发记录加载失败。')
    } finally {
      setLogsLoading(false)
    }
  }

  const configColumns: ColumnsType<XpRobotMomentConfig> = [
    { title: '配置', render: (_, item) => <div><Typography.Text strong>{item.name}</Typography.Text>{item.description ? <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.description}</Typography.Text> : null}<Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.filter_rules.content_type === 'task' ? '校园任务' : '社区帖子'} · 每 {item.filter_rules.aggregate_interval} 分钟聚合</Typography.Text></div> },
    { title: '发布账号', width: 240, render: (_, item) => <Space direction="vertical" size={2}>{item.moment_targets.map((target) => <Typography.Text key={target.wxid} style={{ fontSize: 12 }}>{target.account_name || target.wxid} · {target.device_name || target.device_id}</Typography.Text>)}</Space> },
    { title: '配图', width: 80, render: (_, item) => `${item.template_config.image_limit} 张` },
    { title: '最近转发', width: 170, render: (_, item) => formatRobotTime(item.last_forwarded_at) },
    { title: '状态', width: 80, render: (_, item) => <Switch size="small" checked={item.enabled} disabled={!canManage} onChange={(checked) => toggleConfig(item, checked)} /> },
    { title: '操作', width: 210, render: (_, item) => <Space size={0}>
      <Button type="link" size="small" disabled={!canManage} onClick={() => void openEditor(item)}>编辑</Button>
      <Button type="link" size="small" disabled={!canSend} onClick={() => openTest(item)}>测试</Button>
      <Popconfirm title="删除该朋友圈配置？" okText="删除" cancelText="取消" onConfirm={() => removeConfig(item)}>
        <Button type="link" size="small" danger disabled={!canManage}>删除</Button>
      </Popconfirm>
    </Space> },
  ]

  const sentColumns: ColumnsType<XpRobotMomentItem> = [
    { title: '正文', render: (_, item) => <Typography.Text ellipsis={{ tooltip: item.text ?? '' }} style={{ maxWidth: 320, whiteSpace: 'pre-wrap' }}>{item.text || '—'}</Typography.Text> },
    { title: '图片', width: 220, render: (_, item) => (item.images?.length ?? 0) > 0 ? <Image.PreviewGroup>{item.images?.slice(0, 3).map((url) => <Image key={url} src={url} width={48} height={48} style={{ objectFit: 'cover', borderRadius: 4 }} />)}</Image.PreviewGroup> : <Typography.Text type="secondary">无</Typography.Text> },
    { title: '发布时间', width: 180, render: (_, item) => item.create_time ? formatRobotTime(new Date(item.create_time * 1000).toISOString()) : '—' },
    { title: 'SNS ID', width: 180, render: (_, item) => <Typography.Text copyable={{ text: item.sns_id }} style={{ fontSize: 12 }}>{item.sns_id}</Typography.Text> },
    { title: '操作', width: 80, render: (_, item) => <Popconfirm title="删除这条朋友圈？" okText="删除" cancelText="取消" onConfirm={() => void removeSent(item)}>
      <Button type="link" size="small" danger icon={<DeleteOutlined />} disabled={!canSend}>删除</Button>
    </Popconfirm> },
  ]

  const logColumns: ColumnsType<XpRobotMomentLog> = [
    { title: '时间', width: 170, render: (_, item) => formatRobotTime(item.forwarded_at) },
    { title: '配置', width: 160, render: (_, item) => item.config_name || item.config_id || '手动' },
    { title: '内容', width: 150, render: (_, item) => `${item.content_type === 'task' ? '任务' : '帖子'} #${item.content_id}` },
    { title: '账号', width: 220, render: (_, item) => <div><Typography.Text>{item.wxid}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.device_id}</Typography.Text></div> },
    { title: '状态', width: 120, render: (_, item) => <div><Tag color={statusLabel[item.status]?.color ?? 'default'}>{statusLabel[item.status]?.text ?? item.status}</Tag>{item.error_message ? <Typography.Text type="danger" style={{ display: 'block', fontSize: 12 }}>{item.error_message}</Typography.Text> : null}</div> },
    { title: 'SNS ID', width: 160, render: (_, item) => item.sns_id ? <Typography.Text copyable={{ text: item.sns_id }} style={{ fontSize: 12 }}>{item.sns_id}</Typography.Text> : <Typography.Text type="secondary">—</Typography.Text> },
  ]

  const categoryHint = useMemo(() => {
    if (contentType === 'task') return '任务分类由平台统一维护，可留空表示全部。'
    return '社区分类依赖学校，请先选择学校；留空表示全部。'
  }, [contentType])

  const isReady = configured && !!deviceId && !!wxid

  return <div>
    {contextHolder}
    <Tabs
      activeKey={activeTab}
      onChange={(key) => {
        setActiveTab(key)
        if (key === 'logs') void loadLogs()
      }}
      items={[
        {
          key: 'configs',
          label: '自动转发',
          children: <section className="xq-card xq-table">
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
              <div>
                <p className="xq-card-title" style={{ margin: 0 }}>朋友圈自动转发配置</p>
                <Typography.Text type="secondary">按筛选聚合社区帖子或校园任务，定时发布到个人微信朋友圈；正文使用模板渲染，配图取内容封面。</Typography.Text>
              </div>
              <Space wrap>
                <Input.Search allowClear placeholder="配置名称" value={nameFilter} onChange={(event) => setNameFilter(event.target.value)} style={{ width: 180 }} />
                <Select value={enabledFilter} onChange={setEnabledFilter} style={{ width: 120 }} options={[{ value: 'all', label: '全部状态' }, { value: 'enabled', label: '已启用' }, { value: 'disabled', label: '已停用' }]} />
                <Button icon={<ReloadOutlined />} loading={configsLoading} onClick={() => void loadConfigs()}>刷新</Button>
                <Button type="primary" icon={<PlusOutlined />} disabled={!canManage || !configured} onClick={() => void openEditor()}>新增配置</Button>
              </Space>
            </div>
            <Table rowKey="id" size="middle" columns={configColumns} dataSource={configs} loading={configsLoading} pagination={{ pageSize: 10 }} locale={{ emptyText: '暂无朋友圈转发配置' }} />
          </section>,
        },
        {
          key: 'manual',
          label: '手动发圈',
          children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
            <section className="xq-card">
              <p className="xq-card-title">选择发布账号</p>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
                <Select style={{ width: '100%' }} placeholder="选择设备" value={deviceId || undefined} loading={devicesLoading} showSearch optionFilterProp="label" onChange={(value) => void selectDevice(value)} options={devices.map((item) => ({ value: item.device_id, label: `${robotDeviceName(item)} · ${item.online ? '在线' : '离线'}` }))} notFoundContent={configured ? '暂无设备' : '请先配置 XP API Key'} />
                <Select style={{ width: '100%' }} placeholder="选择微信账号" value={wxid || undefined} disabled={!deviceId} loading={accountsLoading} showSearch optionFilterProp="label" onChange={setWxid} options={accounts.map((item) => ({ value: item.wxid, label: robotAccountName(item) }))} notFoundContent={accountsLoading ? '加载中…' : '暂无账号'} />
                <Button icon={<ReloadOutlined />} loading={devicesLoading} onClick={() => void loadDevices()}>刷新设备</Button>
              </div>
              {!configured ? <Alert showIcon type="warning" message="请先在页面顶部配置 XP API Key。" style={{ marginTop: 14 }} /> : null}
            </section>
            <section className="xq-card">
              <p className="xq-card-title">编辑朋友圈</p>
              <Input.TextArea rows={5} maxLength={5000} showCount value={manualText} onChange={(event) => setManualText(event.target.value)} placeholder="输入朋友圈正文；链接会以文本形式呈现。" />
              <Space wrap style={{ marginTop: 14 }}>
                <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} disabled={manualImages.length >= 9} beforeUpload={(file: UploadFile) => { void uploadImage(file as unknown as File); return false }}>
                  <Button icon={<UploadOutlined />} loading={uploading} disabled={manualImages.length >= 9}>上传配图</Button>
                </Upload>
                <Typography.Text type="secondary">最多 9 张，已添加 {manualImages.length} 张；也可以在上传后从内容封面自动获取。</Typography.Text>
              </Space>
              {manualImages.length > 0 ? <Space wrap style={{ marginTop: 12 }}>{manualImages.map((url) => <div key={url} style={{ position: 'relative' }}>
                <Image src={url} width={88} height={88} style={{ objectFit: 'cover', borderRadius: 6 }} />
                <Button size="small" type="text" danger style={{ position: 'absolute', top: 0, right: 0 }} onClick={() => setManualImages((current) => current.filter((item) => item !== url))}>×</Button>
              </div>)}</Space> : null}
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginTop: 16 }}>
                <Space wrap>
                  <Segmented value={manualTiming} onChange={(value) => setManualTiming(value as 'now' | 'scheduled')} options={[{ label: <span><SendOutlined /> 立即发布</span>, value: 'now' }, { label: <span><ClockCircleOutlined /> 定时发布</span>, value: 'scheduled' }]} />
                  {manualTiming === 'scheduled' ? <DatePicker showTime disabledDate={(current) => !!current && current.endOf('day').valueOf() < Date.now()} onChange={(value) => setManualScheduledAt(value ? value.toISOString() : null)} placeholder="选择发布时间" style={{ width: 220 }} /> : null}
                </Space>
                <Button type="primary" icon={<SendOutlined />} loading={manualSending} disabled={!canSend || !isReady} onClick={() => void submitManual()}>发布朋友圈</Button>
              </div>
            </section>
            <section className="xq-card xq-table">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, marginBottom: 12 }}>
                <p className="xq-card-title" style={{ margin: 0 }}>已发朋友圈</p>
                <Button icon={<ReloadOutlined />} loading={sentLoading} disabled={!isReady} onClick={() => void loadSent()}>加载已发</Button>
              </div>
              <Table rowKey="sns_id" size="small" columns={sentColumns} dataSource={sentItems} loading={sentLoading} pagination={{ pageSize: 8 }} locale={{ emptyText: '选择账号后点击“加载已发”' }} />
            </section>
          </Space>,
        },
        {
          key: 'logs',
          label: '转发记录',
          children: <section className="xq-card xq-table">
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, marginBottom: 12 }}>
              <p className="xq-card-title" style={{ margin: 0 }}>朋友圈转发记录</p>
              <Button icon={<ReloadOutlined />} loading={logsLoading} onClick={() => void loadLogs()}>刷新</Button>
            </div>
            <Table rowKey="id" size="small" columns={logColumns} dataSource={logs} loading={logsLoading} pagination={{ pageSize: 15 }} locale={{ emptyText: '暂无转发记录' }} />
          </section>,
        },
      ]}
    />

    <Modal title={editing ? '编辑朋友圈转发配置' : '新增朋友圈转发配置'} open={editorOpen} width={960} onCancel={() => setEditorOpen(false)} onOk={() => form.submit()} okText="保存" cancelText="取消" confirmLoading={editorSaving} destroyOnHidden>
      <Form<MomentFormValues> form={form} layout="vertical" initialValues={formDefaults} onFinish={(values) => void saveConfig(values)}>
        <div style={{ display: 'grid', gridTemplateColumns: '2fr 1fr', gap: 12 }}>
          <Form.Item name="name" label="配置名称" rules={[{ required: true, message: '请输入配置名称。' }]}><Input maxLength={191} /></Form.Item>
          <Form.Item name="enabled" label="启用配置" valuePropName="checked"><Switch /></Form.Item>
        </div>
        <Form.Item name="description" label="说明"><Input maxLength={2000} placeholder="例如：每天把校园招聘帖同步到运营号朋友圈" /></Form.Item>

        <Typography.Title level={5}>内容筛选</Typography.Title>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 12 }}>
          <Form.Item name="content_type" label="内容类型">
            <Select options={[{ value: 'community_post', label: '社区帖子' }, { value: 'task', label: '校园任务' }]} onChange={(value) => { setContentType(value); form.setFieldValue('category_codes', []) }} />
          </Form.Item>
          <Form.Item name="campus_id" label="学校">
            <Select allowClear showSearch optionFilterProp="label" loading={optionsLoading} placeholder="全部学校" options={schools.map((item) => ({ value: item.id, label: item.name }))} onChange={(value) => { form.setFieldValue('category_codes', []); void loadFilterOptions(value) }} />
          </Form.Item>
          <Form.Item name="category_codes" label="分类" extra={categoryHint}>
            <Select mode="multiple" allowClear optionFilterProp="label" placeholder="全部分类" options={categoryOptions.map((item) => ({ value: item.code, label: item.name }))} />
          </Form.Item>
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
          <Form.Item name="aggregate_interval" label="聚合间隔（分钟）"><InputNumber min={1} max={1440} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="min_messages" label="最少条数"><InputNumber min={1} max={1000} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="max_messages" label="最多条数"><InputNumber min={1} max={1000} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="quiet_start" label="免打扰开始"><Input placeholder="23:00" maxLength={5} /></Form.Item>
          <Form.Item name="quiet_end" label="免打扰结束"><Input placeholder="07:00" maxLength={5} /></Form.Item>
        </div>
        <Form.Item name="active_weekdays" label="生效星期"><Select mode="multiple" options={weekdayOptions} /></Form.Item>

        <Typography.Title level={5}>正文模板与配图</Typography.Title>
        <Form.Item name="template" label="正文模板" rules={[{ required: true, message: '请输入正文模板。' }]} extra="支持 ${title} ${summary} ${campusName} ${categoryName} ${wappLink} 等变量；一条朋友圈最多 9 张配图。">
          <Input.TextArea rows={5} maxLength={5000} />
        </Form.Item>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 12 }}>
          <Form.Item name="footer" label="结尾文案"><Input maxLength={500} placeholder="可选" /></Form.Item>
          <Form.Item name="content_max_length" label="摘要截断长度"><InputNumber min={0} max={5000} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="image_limit" label="配图数量（0-9）"><InputNumber min={0} max={9} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="link_format" label="链接形式"><Select options={XP_ROBOT_FORWARD_LINK_FORMAT_OPTIONS.map((item) => ({ value: item.value, label: item.label }))} /></Form.Item>
        </div>

        <Typography.Title level={5}>发布账号</Typography.Title>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 12, alignItems: 'end' }}>
          <Select placeholder="选择设备" value={editorDeviceId || undefined} showSearch optionFilterProp="label" onChange={(value) => void selectEditorDevice(value)} options={editorDevices.map((item) => ({ value: item.device_id, label: robotDeviceName(item) }))} notFoundContent="暂无设备" />
          <Select placeholder="选择微信账号" value={editorWxid || undefined} disabled={!editorDeviceId} loading={editorAccountsLoading} showSearch optionFilterProp="label" onChange={setEditorWxid} options={editorAccounts.map((item) => ({ value: item.wxid, label: robotAccountName(item) }))} notFoundContent="暂无账号" />
          <Button icon={<PlusOutlined />} onClick={addTarget}>添加账号</Button>
        </div>
        <Space direction="vertical" style={{ width: '100%', marginTop: 12 }}>
          {targets.length === 0 ? <Typography.Text type="secondary">尚未添加发布账号。</Typography.Text> : targets.map((target) => <div key={target.target_id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', border: '1px solid #f0f0f0', borderRadius: 6, padding: '8px 12px' }}>
            <Typography.Text>{target.account_name || target.wxid} · {target.device_name || target.device_id}</Typography.Text>
            <Button type="link" size="small" danger onClick={() => setTargets((current) => current.filter((item) => item.wxid !== target.wxid))}>移除</Button>
          </div>)}
        </Space>

        <div style={{ marginTop: 16 }}>
          <Space wrap>
            <Button onClick={() => void previewCurrent()} loading={previewing}>预览正文与配图</Button>
            <Typography.Text type="secondary">预览使用真实内容；发布前建议先测试一次。</Typography.Text>
          </Space>
          {preview ? <div style={{ marginTop: 12, border: '1px solid #f0f0f0', borderRadius: 8, padding: 14 }}>
            <Typography.Text strong>预览（{preview.content_count} 条内容）</Typography.Text>
            <Typography.Paragraph style={{ whiteSpace: 'pre-wrap', marginTop: 8 }}>{preview.message || '暂无内容'}</Typography.Paragraph>
            {preview.images.length > 0 ? <Space wrap>{preview.images.map((url) => <Image key={url} src={url} width={72} height={72} style={{ objectFit: 'cover', borderRadius: 4 }} />)}</Space> : <Typography.Text type="secondary">无配图</Typography.Text>}
          </div> : null}
        </div>
      </Form>
    </Modal>

    <Modal title={`测试朋友圈 · ${testConfig?.name ?? ''}`} open={!!testConfig} onCancel={() => setTestConfig(null)} onOk={submitTest} okText="发送测试" cancelText="取消" confirmLoading={testing}>
      <Alert showIcon type="info" message="测试会立即向所选个人微信号发布一条真实朋友圈。" style={{ marginBottom: 14 }} />
      <Typography.Text strong>测试账号</Typography.Text>
      <Select style={{ width: '100%', marginTop: 8 }} value={testTargetId || undefined} onChange={setTestTargetId} options={(testConfig?.moment_targets ?? []).map((target) => ({ value: target.target_id, label: `${target.account_name || target.wxid} · ${target.device_name || target.device_id}` }))} placeholder="选择测试账号" />
      <Typography.Text strong style={{ display: 'block', marginTop: 14 }}>内容条数</Typography.Text>
      <InputNumber min={1} max={10} value={testCount} onChange={(value) => setTestCount(value ?? 1)} style={{ width: 120, marginTop: 8 }} />
    </Modal>

    <Modal title="验证管理员身份" open={recentOpen} onCancel={() => { setRecentOpen(false); setPendingAction(null) }} onOk={() => void submitRecent()} okText="验证并继续" cancelText="取消">
      <Alert showIcon type="warning" message="该操作需要重新验证当前管理员身份。" style={{ marginBottom: 14 }} />
      <Input.Password autoComplete="current-password" placeholder="当前管理员密码" value={recentPassword} onChange={(event) => setRecentPassword(event.target.value)} />
      {requiresMfa ? <Input style={{ marginTop: 12 }} inputMode="numeric" maxLength={6} autoComplete="one-time-code" placeholder="MFA 验证码" value={recentMfa} onChange={(event) => setRecentMfa(event.target.value)} /> : null}
    </Modal>
  </div>
}