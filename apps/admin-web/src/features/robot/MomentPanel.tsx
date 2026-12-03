import { ClockCircleOutlined, DeleteOutlined, PlusOutlined, ReloadOutlined, SendOutlined, UploadOutlined } from '@ant-design/icons'
import { Alert, Button, DatePicker, Form, Image, Input, InputNumber, Modal, Popconfirm, Segmented, Select, Space, Switch, Table, Tabs, Tag, Typography, Upload, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { UploadFile } from 'antd/es/upload/interface'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  XP_ROBOT_FORWARD_LINK_FORMAT_OPTIONS,
  createXpRobotBotConfig,
  createXpRobotMoment,
  deleteXpRobotMoment,
  deleteXpRobotSentMoment,
  duplicateXpRobotMoment,
  listXpRobotAccounts,
  listXpRobotBotConfigs,
  listXpRobotDevices,
  listXpRobotMomentFilterOptions,
  listXpRobotMomentLogs,
  listXpRobotMoments,
  listXpRobotSentMoments,
  previewXpRobotMoment,
  sendXpRobotMoment,
  testXpRobotMoment,
  updateXpRobotBotConfig,
  updateXpRobotMoment,
  updateXpRobotMomentStatus,
  uploadMediaFile,
  verifyAdminRecent,
  type XpRobotAccount,
  type XpRobotBotConfig,
  type XpRobotBotConfigInput,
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
import { useAdminAuth } from '../auth/AdminAuthContext'
import { rememberBrowserPassword } from '../auth/browserPassword'
import { formatRobotTime, robotAccountName, robotAccountStatusLabel, robotAccountTypeLabel, robotBotConfigStorageKey, robotDeviceName, robotXpErrorHint } from './robotUtils'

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
  agent_share_default: boolean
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
  image_source: 'all' | 'first'
  link_format: 'url_link' | 'short_link'
}

interface BotConfigFormValues {
  name: string
  is_default: boolean
}

const formDefaults: MomentFormValues = {
  name: '',
  description: '',
  enabled: true,
  agent_share_default: false,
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
  image_source: 'all',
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
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [activeTab, setActiveTab] = useState('configs')
  const [configs, setConfigs] = useState<XpRobotMomentConfig[]>([])
  const [configsLoading, setConfigsLoading] = useState(false)
  const [nameFilter, setNameFilter] = useState('')
  const [enabledFilter, setEnabledFilter] = useState<'all' | 'enabled' | 'disabled'>('all')

  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<XpRobotMomentConfig | null>(null)
  const [editorSaving, setEditorSaving] = useState(false)
  const [duplicateSource, setDuplicateSource] = useState<XpRobotMomentConfig | null>(null)
  const [duplicateName, setDuplicateName] = useState('')
  const [duplicating, setDuplicating] = useState(false)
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
  const [configImages, setConfigImages] = useState<string[]>([])
  const [configImageUrlInput, setConfigImageUrlInput] = useState('')
  const [configImageUploading, setConfigImageUploading] = useState(false)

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
  const selectedAccount = accounts.find((item) => item.wxid === wxid)

  const [manualText, setManualText] = useState('')
  const [manualImages, setManualImages] = useState<string[]>([])
  const [manualTiming, setManualTiming] = useState<'now' | 'scheduled'>('now')
  const [manualScheduledAt, setManualScheduledAt] = useState<string | null>(null)
  const [manualSending, setManualSending] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [imageUrlInput, setImageUrlInput] = useState('')

  const [botConfigs, setBotConfigs] = useState<XpRobotBotConfig[]>([])
  const [botConfigsLoading, setBotConfigsLoading] = useState(false)
  const [selectedBotConfigId, setSelectedBotConfigId] = useState('')
  const [botConfigOpen, setBotConfigOpen] = useState(false)
  const [botConfigEditing, setBotConfigEditing] = useState<XpRobotBotConfig | null>(null)
  const [botConfigSaving, setBotConfigSaving] = useState(false)
  const [botConfigForm] = Form.useForm<BotConfigFormValues>()
  const activeBotConfig = botConfigs.find((item) => item.id === selectedBotConfigId) ?? null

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

  const applyBotConfig = async (config: XpRobotBotConfig, notify = true) => {
    const momentSettings = config.settings?.moment
    setSelectedBotConfigId(config.id)
    setDeviceId(config.device_id)
    setWxid(config.wxid)
    setAccounts([{ wxid: config.wxid, nickname: config.account_name ?? null, account_type: config.account_type ?? null, status: null }])
    setSentItems([])
    if (momentSettings) {
      setManualText(momentSettings.text ?? '')
      setManualImages(momentSettings.images ?? [])
    }
    localStorage.setItem(robotBotConfigStorageKey, config.id)
    if (notify) messageApi.success(`已应用配置「${config.name}」。`)
    setAccountsLoading(true)
    try {
      const result = await listXpRobotAccounts(config.device_id)
      const items = [...result.items]
      if (!items.some((item) => item.wxid === config.wxid)) {
        items.unshift({ wxid: config.wxid, nickname: config.account_name ?? null, account_type: config.account_type ?? null, status: null })
      }
      setAccounts(items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '微信账号列表加载失败。')
    } finally {
      setAccountsLoading(false)
    }
    await loadSent({ deviceId: config.device_id, wxid: config.wxid })
  }

  const loadBotConfigs = async (autoApply = true) => {
    if (!configured) return
    setBotConfigsLoading(true)
    try {
      const result = await listXpRobotBotConfigs()
      setBotConfigs(result.items)
      if (!autoApply) return
      const savedId = localStorage.getItem(robotBotConfigStorageKey) ?? ''
      const target = result.items.find((item) => item.id === savedId) ?? result.items.find((item) => item.is_default) ?? null
      if (target) await applyBotConfig(target, false)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '机器人配置加载失败。')
    } finally {
      setBotConfigsLoading(false)
    }
  }

  useEffect(() => {
    void loadBotConfigs()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [configured])

  const openBotConfigModal = (item?: XpRobotBotConfig) => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备与微信账号，再保存配置。'); return }
    const editing = item ?? null
    setBotConfigEditing(editing)
    botConfigForm.setFieldsValue({
      name: editing?.name ?? (selectedAccount ? `${robotAccountName(selectedAccount)}朋友圈配置` : ''),
      is_default: editing?.is_default ?? false,
    })
    setBotConfigOpen(true)
  }

  const saveBotConfig = async (values: BotConfigFormValues) => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备与微信账号。'); return }
    const input: XpRobotBotConfigInput = {
      name: values.name.trim(),
      device_id: deviceId,
      device_name: devices.find((item) => item.device_id === deviceId)?.description ?? null,
      wxid,
      account_name: selectedAccount?.nickname ?? null,
      account_type: selectedAccount?.account_type ?? null,
      settings: {
        ...(botConfigEditing?.settings ?? {}),
        moment: { text: manualText.trim() || null, images: manualImages },
      },
      is_default: values.is_default === true,
    }
    setBotConfigSaving(true)
    try {
      const saved = botConfigEditing
        ? await updateXpRobotBotConfig(botConfigEditing.id, input)
        : await createXpRobotBotConfig(input)
      setBotConfigOpen(false)
      setSelectedBotConfigId(saved.id)
      localStorage.setItem(robotBotConfigStorageKey, saved.id)
      messageApi.success(botConfigEditing ? '机器人配置已更新。' : '机器人配置已保存。')
      await loadBotConfigs(false)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '机器人配置保存失败。')
    } finally {
      setBotConfigSaving(false)
    }
  }

  const runWithRecent = async (action: () => Promise<void>) => {
    if (recentOk) {
      return action()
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
      if (admin?.account) void rememberBrowserPassword(admin.account, recentPassword)
      setRecentOk(true)
      setRecentOpen(false)
      const action = pendingAction
      setPendingAction(null)
      if (action) await action()
    } catch (error) {
      messageApi.error(error instanceof Error && error.message ? error.message : '管理员身份验证失败。')
    }
  }

  const selectDevice = async (value: string) => {
    setSelectedBotConfigId('')
    localStorage.removeItem(robotBotConfigStorageKey)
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

  const selectWxid = (value: string) => {
    setSelectedBotConfigId('')
    localStorage.removeItem(robotBotConfigStorageKey)
    setWxid(value)
    setSentItems([])
  }

  const refreshAccounts = async () => {
    if (!deviceId) return
    setAccountsLoading(true)
    try {
      const result = await listXpRobotAccounts(deviceId, true)
      setAccounts(result.items)
      if (result.items.length === 0) {
        messageApi.warning('未获取到微信账号，请到 XP 控制台确认设备已登录微信。')
      }
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '微信账号刷新失败，请稍后重试。')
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
    setConfigImages(config?.template_config.images ?? [])
    setConfigImageUrlInput('')
    if (config) {
      const filter = config.filter_rules
      setContentType(filter.content_type)
      form.setFieldsValue({
        name: config.name,
        description: config.description ?? '',
        enabled: config.enabled,
        agent_share_default: config.agent_share_default ?? false,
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
        image_source: config.template_config.image_source ?? 'all',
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
      agent_share_default: values.agent_share_default,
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
        image_source: values.image_source,
        images: configImages,
      },
      moment_targets: targets,
    }
  }

  const saveConfig = async (values: MomentFormValues) => {
    if (targets.length === 0) { messageApi.warning('请至少添加一个朋友圈发布账号。'); return }
    const payload = buildPayload(values)
    setEditorSaving(true)
    try {
      await runWithRecent(async () => {
        if (editing) {
          await updateXpRobotMoment(editing.id, payload)
        } else {
          await createXpRobotMoment(payload)
        }
        messageApi.success(editing ? '朋友圈配置已保存。' : '朋友圈配置已创建。')
        setEditorOpen(false)
        await loadConfigs()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存朋友圈配置失败。')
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
    const values = await form.validateFields(['content_type', 'campus_id', 'category_codes', 'aggregate_interval', 'min_messages', 'max_messages', 'active_weekdays', 'template', 'content_max_length', 'image_limit', 'image_source', 'link_format'])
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

  const submitTest = async () => {
    if (!testConfig) return
    if (!testTargetId) { messageApi.warning('请选择测试账号。'); return }
    setTesting(true)
    try {
      await runWithRecent(async () => {
        const result = await testXpRobotMoment(testConfig.id, { target_id: testTargetId, post_count: testCount }, crypto.randomUUID())
        if (result.status === 'SUBMIT_UNKNOWN') {
          messageApi.warning(`XP 未在等待窗口内返回结果${result.error_message ? `：${result.error_message}` : ''}；可能已发布，请到「手动发圈」页的「已发朋友圈」刷新确认，避免重复发送。`, 8)
        } else if (['SUBMIT_FAILED', 'FAILED', 'TIMEOUT'].includes(result.status)) {
          messageApi.error(`测试朋友圈提交失败：${result.error_message || result.status}${result.error_message ? robotXpErrorHint(result.error_message) : ''}`)
        } else {
          messageApi.success(`测试朋友圈已提交，本地状态：${result.status}。`)
        }
        setTestConfig(null)
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '测试发送失败。')
    } finally {
      setTesting(false)
    }
  }

  const toggleConfig = async (config: XpRobotMomentConfig, enabled: boolean) => {
    try {
      await runWithRecent(async () => {
        await updateXpRobotMomentStatus(config.id, enabled)
        messageApi.success(enabled ? '配置已启用。' : '配置已停用。')
        await loadConfigs()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '更新配置状态失败。')
    }
  }

  const removeConfig = async (config: XpRobotMomentConfig) => {
    try {
      await runWithRecent(async () => {
        await deleteXpRobotMoment(config.id)
        messageApi.success('朋友圈配置已删除。')
        await loadConfigs()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '删除配置失败。')
    }
  }

  const openDuplicate = (config: XpRobotMomentConfig) => {
    setDuplicateSource(config)
    setDuplicateName(`${config.name} · 副本`.slice(0, 191))
  }

  const submitDuplicate = async () => {
    if (!duplicateSource) return
    setDuplicating(true)
    try {
      await runWithRecent(async () => {
        const copied = await duplicateXpRobotMoment(duplicateSource.id, { name: duplicateName.trim() || undefined })
        messageApi.success(`已复制为「${copied.name}」，副本默认停用。`)
        setDuplicateSource(null)
        await loadConfigs()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '复制配置失败。')
    } finally {
      setDuplicating(false)
    }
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

  const addImageUrl = () => {
    const url = imageUrlInput.trim()
    if (!url) return
    if (!/^https?:\/\//i.test(url)) {
      messageApi.warning('图片链接必须以 http:// 或 https:// 开头。')
      return
    }
    if (manualImages.length >= 9) {
      messageApi.warning('最多添加 9 张图片。')
      return
    }
    if (manualImages.includes(url)) {
      messageApi.warning('该图片链接已添加。')
      setImageUrlInput('')
      return
    }
    setManualImages((current) => [...current, url])
    setImageUrlInput('')
  }

  const uploadConfigImage = async (file: File) => {
    setConfigImageUploading(true)
    try {
      const asset = await uploadMediaFile(file)
      setConfigImages((current) => current.length >= 9 ? current : [...current, asset.url])
      messageApi.success('配图已上传。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '图片上传失败。')
    } finally {
      setConfigImageUploading(false)
    }
  }

  const addConfigImageUrl = () => {
    const url = configImageUrlInput.trim()
    if (!url) return
    if (!/^https?:\/\//i.test(url)) {
      messageApi.warning('图片链接必须以 http:// 或 https:// 开头。')
      return
    }
    if (configImages.length >= 9) {
      messageApi.warning('最多添加 9 张图片。')
      return
    }
    if (configImages.includes(url)) {
      messageApi.warning('该图片链接已添加。')
      setConfigImageUrlInput('')
      return
    }
    setConfigImages((current) => [...current, url])
    setConfigImageUrlInput('')
  }

  const submitManual = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请选择设备和微信账号。'); return }
    if (selectedAccount?.account_type && !['PERSONAL', 'WECHAT'].includes(selectedAccount.account_type.toUpperCase())) {
      messageApi.warning(`${robotAccountTypeLabel(selectedAccount.account_type)}不支持发朋友圈，请选择个人微信账号。`)
      return
    }
    if (manualImages.length === 0) { messageApi.warning('XP 当前要求朋友圈至少带 1 张图片，请先上传图片。'); return }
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
      } else if (result.status === 'SUBMIT_UNKNOWN') {
        messageApi.warning(`XP 未在等待窗口内返回结果${result.error_message ? `：${result.error_message}` : ''}${result.error_message ? robotXpErrorHint(result.error_message) : ''}；可能已发布，请点击下方「加载已发」刷新确认，避免重复发送。`, 8)
      } else if (['SUBMIT_FAILED', 'FAILED', 'TIMEOUT'].includes(result.status)) {
        messageApi.error(`朋友圈发布失败：${result.error_message || result.status}${result.error_message ? robotXpErrorHint(result.error_message) : ''}`)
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

  const loadSent = async (params?: { deviceId?: string; wxid?: string }) => {
    const targetDevice = params?.deviceId ?? deviceId
    const targetWxid = params?.wxid ?? wxid
    if (!targetDevice || !targetWxid) { messageApi.warning('请选择设备和微信账号。'); return }
    setSentLoading(true)
    try {
      const result = await listXpRobotSentMoments({ device_id: targetDevice, wxid: targetWxid, limit: 30 })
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
    { title: '操作', width: 260, render: (_, item) => <Space size={0}>
      <Button type="link" size="small" disabled={!canManage} onClick={() => void openEditor(item)}>编辑</Button>
      <Button type="link" size="small" disabled={!canManage} onClick={() => openDuplicate(item)}>复制</Button>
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
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginBottom: 16 }}>
                <div>
                  <p className="xq-card-title" style={{ margin: 0 }}>机器人配置</p>
                  <Typography.Text type="secondary">保存设备、账号与朋友圈草稿，下次选择配置即可直接带出。</Typography.Text>
                </div>
                <Space wrap>
                  <Select
                    style={{ width: 300 }}
                    placeholder="选择已保存配置"
                    value={selectedBotConfigId || undefined}
                    loading={botConfigsLoading}
                    allowClear
                    showSearch
                    optionFilterProp="label"
                    onChange={(value) => {
                      if (!value) {
                        setSelectedBotConfigId('')
                        localStorage.removeItem(robotBotConfigStorageKey)
                        return
                      }
                      const target = botConfigs.find((item) => item.id === value)
                      if (target) void applyBotConfig(target)
                    }}
                    options={botConfigs.map((item) => ({ value: item.id, label: `${item.name}${item.is_default ? ' · 默认' : ''} · ${item.account_name || item.wxid}` }))}
                    notFoundContent={botConfigsLoading ? '加载中…' : '暂无保存的配置'}
                  />
                  <Button type="primary" disabled={!canManage} onClick={() => openBotConfigModal()}>保存当前配置</Button>
                  <Button disabled={!canManage || !activeBotConfig} onClick={() => { if (activeBotConfig) openBotConfigModal(activeBotConfig) }}>更新配置</Button>
                  <Button icon={<ReloadOutlined />} loading={botConfigsLoading} onClick={() => void loadBotConfigs()}>刷新</Button>
                </Space>
              </div>
              <p className="xq-card-title">选择发布账号</p>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
                <div>
                  <Select style={{ width: '100%' }} placeholder="选择设备" value={deviceId || undefined} loading={devicesLoading} showSearch optionFilterProp="label" onChange={(value) => void selectDevice(value)} options={devices.map((item) => ({ value: item.device_id, label: `${robotDeviceName(item)} · ${item.online ? '在线' : '离线'}` }))} notFoundContent={configured ? '暂无设备' : '请先配置 XP API Key'} />
                  {deviceId ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 6, fontSize: 12 }}>设备 ID：<Typography.Text code copyable={{ text: deviceId }}>{deviceId}</Typography.Text></Typography.Text> : null}
                </div>
                <Select style={{ width: '100%' }} placeholder="选择微信账号" value={wxid || undefined} disabled={!deviceId} loading={accountsLoading} showSearch optionFilterProp="label" onChange={selectWxid} options={accounts.map((item) => ({ value: item.wxid, label: `${robotAccountName(item)}${item.status ? ` · ${robotAccountStatusLabel(item.status)}` : ''}` }))} notFoundContent={accountsLoading ? '加载中…' : '暂无账号'} />
                <Space wrap>
                  <Button icon={<ReloadOutlined />} loading={devicesLoading} onClick={() => void loadDevices()}>刷新设备</Button>
                  <Button icon={<ReloadOutlined />} disabled={!deviceId} loading={accountsLoading} onClick={() => void refreshAccounts()}>刷新账号</Button>
                </Space>
              </div>
              {selectedAccount?.account_type && !['PERSONAL', 'WECHAT'].includes(selectedAccount.account_type.toUpperCase()) ? (
                <Alert showIcon type="warning" message={`${robotAccountTypeLabel(selectedAccount.account_type)}不支持朋友圈，请改选个人微信账号。`} style={{ marginTop: 14 }} />
              ) : selectedAccount?.status && selectedAccount.status.toUpperCase() !== 'ONLINE' ? (
                <Alert showIcon type="warning" message={`当前微信账号状态：${robotAccountStatusLabel(selectedAccount.status)}。发布朋友圈可能失败，请到 XP 控制台重新登录该账号。`} style={{ marginTop: 14 }} />
              ) : null}
              {!configured ? <Alert showIcon type="warning" message="请先在页面顶部配置 XP API Key。" style={{ marginTop: 14 }} /> : null}
            </section>
            <section className="xq-card">
              <p className="xq-card-title">编辑朋友圈</p>
              <Input.TextArea rows={5} maxLength={5000} showCount value={manualText} onChange={(event) => setManualText(event.target.value)} placeholder="输入朋友圈正文；链接会以文本形式呈现。" />
              <Space wrap style={{ marginTop: 14 }}>
                <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} disabled={manualImages.length >= 9} beforeUpload={(file: UploadFile) => { void uploadImage(file as unknown as File); return false }}>
                  <Button icon={<UploadOutlined />} loading={uploading} disabled={manualImages.length >= 9}>上传配图</Button>
                </Upload>
                <Typography.Text type="secondary">最多 9 张，已添加 {manualImages.length} 张；发布时至少需要 1 张，也可以从内容封面自动获取。</Typography.Text>
              </Space>
              <Space.Compact style={{ width: '100%', maxWidth: 560, marginTop: 10 }}>
                <Input
                  value={imageUrlInput}
                  onChange={(event) => setImageUrlInput(event.target.value)}
                  onPressEnter={() => addImageUrl()}
                  placeholder="或粘贴公网图片链接（https://…）"
                  disabled={manualImages.length >= 9}
                />
                <Button onClick={() => addImageUrl()} disabled={manualImages.length >= 9}>添加链接</Button>
              </Space.Compact>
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

    <Modal title="复制朋友圈转发配置" open={!!duplicateSource} onCancel={() => setDuplicateSource(null)} onOk={() => void submitDuplicate()} okText="复制" cancelText="取消" confirmLoading={duplicating} destroyOnHidden>
      <Alert showIcon type="info" message="复制会保留筛选条件、正文模板、配图设置与发布账号；副本默认停用，并重置转发游标。" style={{ marginBottom: 14 }} />
      <Form layout="vertical">
        <Form.Item label="副本名称">
          <Input maxLength={191} value={duplicateName} onChange={(event) => setDuplicateName(event.target.value)} placeholder="留空则自动追加“· 副本”" />
        </Form.Item>
      </Form>
    </Modal>

    <Modal title={botConfigEditing ? '更新机器人配置' : '保存机器人配置'} open={botConfigOpen} onCancel={() => setBotConfigOpen(false)} onOk={() => botConfigForm.submit()} okText="保存" cancelText="取消" confirmLoading={botConfigSaving} destroyOnHidden>
      <Form<BotConfigFormValues> form={botConfigForm} layout="vertical" initialValues={{ name: '', is_default: false }} onFinish={(values) => void saveBotConfig(values)}>
        <Form.Item name="name" label="配置名称" rules={[{ required: true, message: '请输入配置名称。' }]}><Input maxLength={100} placeholder="例如：运营号朋友圈" /></Form.Item>
        <Form.Item name="is_default" label="设为默认配置（打开页面自动应用）" valuePropName="checked"><Switch /></Form.Item>
        <Typography.Text type="secondary">将保存当前设备、微信账号以及朋友圈正文和配图。</Typography.Text>
      </Form>
    </Modal>

    <Modal title={editing ? '编辑朋友圈转发配置' : '新增朋友圈转发配置'} open={editorOpen} width={960} onCancel={() => setEditorOpen(false)} onOk={() => form.submit()} okText="保存" cancelText="取消" confirmLoading={editorSaving} destroyOnHidden>
      <Form<MomentFormValues> form={form} layout="vertical" initialValues={formDefaults} onFinish={(values) => void saveConfig(values)}>
        <div style={{ display: 'grid', gridTemplateColumns: '2fr 1fr 1fr', gap: 12 }}>
          <Form.Item name="name" label="配置名称" rules={[{ required: true, message: '请输入配置名称。' }]}><Input maxLength={191} /></Form.Item>
          <Form.Item name="enabled" label="启用配置" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item name="agent_share_default" label="代理发圈账号" valuePropName="checked" extra="代理在手机端发圈时使用该配置的设备、微信号与默认配图"><Switch /></Form.Item>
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
          <Form.Item name="image_source" label="配图来源" extra="首图模式只发 1 张；帖子无图时回退固定配图。">
            <Select options={[
              { value: 'all', label: '帖子全部图片' },
              { value: 'first', label: '帖子首图（封面）' },
            ]} />
          </Form.Item>
          <Form.Item name="link_format" label="链接形式"><Select options={XP_ROBOT_FORWARD_LINK_FORMAT_OPTIONS.map((item) => ({ value: item.value, label: item.label }))} /></Form.Item>
        </div>

        <div style={{ marginBottom: 8 }}>
          <Space wrap>
            <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} disabled={configImages.length >= 9} beforeUpload={(file: UploadFile) => { void uploadConfigImage(file as unknown as File); return false }}>
              <Button icon={<UploadOutlined />} loading={configImageUploading} disabled={configImages.length >= 9}>上传配图</Button>
            </Upload>
            <Typography.Text type="secondary">固定配图优先使用（最多 9 张，已添加 {configImages.length} 张）；未配置时自动取内容封面。</Typography.Text>
          </Space>
          <Space.Compact style={{ width: '100%', maxWidth: 560, marginTop: 10 }}>
            <Input
              value={configImageUrlInput}
              onChange={(event) => setConfigImageUrlInput(event.target.value)}
              onPressEnter={() => addConfigImageUrl()}
              placeholder="或粘贴公网图片链接（https://…）"
              disabled={configImages.length >= 9}
            />
            <Button onClick={() => addConfigImageUrl()} disabled={configImages.length >= 9}>添加链接</Button>
          </Space.Compact>
          {configImages.length > 0 ? <Space wrap style={{ marginTop: 10 }}>
            {configImages.map((url) => <div key={url} style={{ position: 'relative' }}>
              <Image src={url} width={72} height={72} style={{ objectFit: 'cover', borderRadius: 4 }} />
              <Button size="small" type="text" danger style={{ position: 'absolute', top: 0, right: 0 }} onClick={() => setConfigImages((current) => current.filter((item) => item !== url))}>×</Button>
            </div>)}
          </Space> : null}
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
      <Alert showIcon type="warning" message="该操作需要重新验证当前管理员身份；验证后 12 小时内不再重复验证。" style={{ marginBottom: 14 }} />
      <input type="text" name="username" autoComplete="username" value={admin?.account ?? ''} readOnly hidden />
      <Input.Password name="admin_current_password" autoComplete="current-password" placeholder="当前管理员密码（浏览器可自动填充）" value={recentPassword} onChange={(event) => setRecentPassword(event.target.value)} onPressEnter={() => void submitRecent()} />
      {requiresMfa ? <Input style={{ marginTop: 12 }} inputMode="numeric" maxLength={6} autoComplete="one-time-code" placeholder="MFA 验证码" value={recentMfa} onChange={(event) => setRecentMfa(event.target.value)} onPressEnter={() => void submitRecent()} /> : null}
    </Modal>
  </div>
}