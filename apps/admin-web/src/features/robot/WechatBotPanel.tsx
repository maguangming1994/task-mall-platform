import { ClockCircleOutlined, LinkOutlined, PictureOutlined, ReloadOutlined, SendOutlined, UploadOutlined, UserAddOutlined } from '@ant-design/icons'
import { Alert, Button, DatePicker, Form, Input, InputNumber, Modal, Popconfirm, Segmented, Select, Space, Switch, Table, Tabs, Tag, Typography, Upload, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { UploadFile } from 'antd/es/upload/interface'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  acceptXpRobotFriend,
  broadcastXpRobotMessage,
  createXpRobotBotConfig,
  createXpRobotFunnel,
  createXpRobotReplyRule,
  deleteXpRobotBotConfig,
  deleteXpRobotFunnel,
  deleteXpRobotReplyRule,
  getXpRobotWebhookInfo,
  listXpRobotBotConfigs,
  listXpRobotAccounts,
  listXpRobotDevices,
  listXpRobotFriendRequests,
  listXpRobotFriends,
  listXpRobotFunnelRuns,
  listXpRobotFunnels,
  listXpRobotGroups,
  listXpRobotReplyLogs,
  listXpRobotReplyRules,
  regenerateXpRobotWebhook,
  updateXpRobotBotConfig,
  updateXpRobotFunnel,
  updateXpRobotReplyRule,
  updateXpRobotReplyRuleStatus,
  uploadMediaFile,
  verifyAdminRecent,
  type XpRobotAccount,
  type XpRobotBotConfig,
  type XpRobotBotConfigInput,
  type XpRobotBroadcastTarget,
  type XpRobotDevice,
  type XpRobotFriend,
  type XpRobotFriendRequestItem,
  type XpRobotFunnel,
  type XpRobotFunnelInput,
  type XpRobotMsgType,
  type XpRobotReplyLog,
  type XpRobotReplyRule,
  type XpRobotReplyRuleInput,
  type XpRobotWebhookInfo,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { rememberBrowserPassword } from '../auth/browserPassword'
import { formatRobotTime, robotAccountName, robotAccountStatusLabel, robotAccountTypeLabel, robotBotConfigStorageKey, robotDeviceName, robotGroupName, robotXpErrorHint } from './robotUtils'

interface Props {
  configured: boolean
  canSend: boolean
  canManage: boolean
  requiresMfa: boolean
}

interface FunnelFormValues {
  name: string
  enabled: boolean
  auto_accept: boolean
  accept_interval_seconds: number
  max_accepts_per_day: number
  welcome_enabled: boolean
  welcome_msg_type: 'text' | 'image' | 'link'
  welcome_content: string
  follow_up_enabled: boolean
  follow_up_delay_seconds: number
  follow_up_content: string
}

const funnelDefaults: FunnelFormValues = {
  name: '',
  enabled: true,
  auto_accept: true,
  accept_interval_seconds: 60,
  max_accepts_per_day: 50,
  welcome_enabled: true,
  welcome_msg_type: 'text',
  welcome_content: '',
  follow_up_enabled: false,
  follow_up_delay_seconds: 3600,
  follow_up_content: '',
}

interface RuleFormValues {
  name: string
  enabled: boolean
  account_wxid: string
  match_type: 'contains' | 'exact'
  keyword: string
  reply_content: string
  priority: number
  is_fallback: boolean
}

const ruleDefaults: RuleFormValues = {
  name: '',
  enabled: true,
  account_wxid: '',
  match_type: 'contains',
  keyword: '',
  reply_content: '',
  priority: 0,
  is_fallback: false,
}

interface BotConfigFormValues {
  name: string
  is_default: boolean
  private_message: string
}

export function WechatBotPanel({ configured, canSend, canManage, requiresMfa }: Props) {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [activeTab, setActiveTab] = useState('friends')
  const [devices, setDevices] = useState<XpRobotDevice[]>([])
  const [devicesLoading, setDevicesLoading] = useState(false)
  const [deviceId, setDeviceId] = useState('')
  const [accounts, setAccounts] = useState<XpRobotAccount[]>([])
  const [accountsLoading, setAccountsLoading] = useState(false)
  const [accountsError, setAccountsError] = useState('')
  const [accountsHint, setAccountsHint] = useState('')
  const [wxid, setWxid] = useState('')
  const selectedAccount = accounts.find((item) => item.wxid === wxid)

  const [friends, setFriends] = useState<XpRobotFriend[]>([])
  const [requests, setRequests] = useState<XpRobotFriendRequestItem[]>([])
  const [friendLoading, setFriendLoading] = useState(false)
  const [friendError, setFriendError] = useState('')
  const [requestsLoaded, setRequestsLoaded] = useState(false)
  const [requestLoading, setRequestLoading] = useState(false)
  const [privateTarget, setPrivateTarget] = useState<XpRobotFriend | null>(null)
  const [privateText, setPrivateText] = useState('')
  const [privateSending, setPrivateSending] = useState(false)

  const [funnels, setFunnels] = useState<XpRobotFunnel[]>([])
  const [funnelLoading, setFunnelLoading] = useState(false)
  const [funnelOpen, setFunnelOpen] = useState(false)
  const [funnelEditing, setFunnelEditing] = useState<XpRobotFunnel | null>(null)
  const [funnelSaving, setFunnelSaving] = useState(false)
  const [funnelForm] = Form.useForm<FunnelFormValues>()
  const [runsOpen, setRunsOpen] = useState(false)
  const [runs, setRuns] = useState<Array<Record<string, unknown>>>([])
  const [runsLoading, setRunsLoading] = useState(false)
  const [runsTitle, setRunsTitle] = useState('')

  const [webhook, setWebhook] = useState<XpRobotWebhookInfo | null>(null)
  const [webhookLoading, setWebhookLoading] = useState(false)
  const [rules, setRules] = useState<XpRobotReplyRule[]>([])
  const [rulesLoading, setRulesLoading] = useState(false)
  const [ruleOpen, setRuleOpen] = useState(false)
  const [ruleEditing, setRuleEditing] = useState<XpRobotReplyRule | null>(null)
  const [ruleSaving, setRuleSaving] = useState(false)
  const [ruleForm] = Form.useForm<RuleFormValues>()
  const [replyLogs, setReplyLogs] = useState<XpRobotReplyLog[]>([])
  const [replyLogsLoading, setReplyLogsLoading] = useState(false)

  const [groups, setGroups] = useState<Array<{ group_id: string; name?: string | null; nickname?: string | null; group_name?: string | null }>>([])
  const [broadcastFriends, setBroadcastFriends] = useState<XpRobotFriend[]>([])
  const [targets, setTargets] = useState<XpRobotBroadcastTarget[]>([])
  const [broadcastLoading, setBroadcastLoading] = useState(false)
  const [broadcastMsgType, setBroadcastMsgType] = useState<XpRobotMsgType>('text')
  const [broadcastText, setBroadcastText] = useState('')
  const [broadcastImage, setBroadcastImage] = useState('')
  const [broadcastLink, setBroadcastLink] = useState({ link_url: '', title: '', desc: '', image_url: '' })
  const [broadcastScheduledAt, setBroadcastScheduledAt] = useState<string | null>(null)
  const [broadcastTiming, setBroadcastTiming] = useState<'now' | 'scheduled'>('now')
  const [broadcasting, setBroadcasting] = useState(false)
  const [uploading, setUploading] = useState(false)

  const [botConfigs, setBotConfigs] = useState<XpRobotBotConfig[]>([])
  const [botConfigsLoading, setBotConfigsLoading] = useState(false)
  const [selectedBotConfigId, setSelectedBotConfigId] = useState('')
  const [botConfigOpen, setBotConfigOpen] = useState(false)
  const [botConfigEditing, setBotConfigEditing] = useState<XpRobotBotConfig | null>(null)
  const [botConfigSaving, setBotConfigSaving] = useState(false)
  const [botConfigForm] = Form.useForm<BotConfigFormValues>()
  const activeBotConfig = botConfigs.find((item) => item.id === selectedBotConfigId) ?? null
  const savedPrivateMessage = activeBotConfig?.settings?.private_message ?? null

  const [recentOpen, setRecentOpen] = useState(false)
  const [recentPassword, setRecentPassword] = useState('')
  const [recentMfa, setRecentMfa] = useState('')
  const [recentOk, setRecentOk] = useState(false)
  const [pendingAction, setPendingAction] = useState<(() => Promise<void>) | null>(null)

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

  const fetchAccounts = async (value: string, forceRealtime: boolean, fallback?: XpRobotAccount | null) => {
    if (!value) return
    setAccountsLoading(true)
    setAccountsError('')
    setAccountsHint('')
    try {
      const result = await listXpRobotAccounts(value, forceRealtime)
      const items = [...result.items]
      if (fallback && !items.some((item) => item.wxid === fallback.wxid)) {
        items.unshift(fallback)
      }
      setAccounts(items)
      if (items.length === 0) {
        setAccountsHint('未获取到微信账号。设备刚注册或缓存为空时可点击「刷新账号」从设备实时拉取；仍为空请到 XP 控制台确认设备已登录微信。')
      }
    } catch (error) {
      setAccounts([])
      setAccountsError(error instanceof ApiError ? error.message : '微信账号列表加载失败。')
    } finally {
      setAccountsLoading(false)
    }
  }

  const selectDevice = async (value: string) => {
    setSelectedBotConfigId('')
    localStorage.removeItem(robotBotConfigStorageKey)
    setDeviceId(value)
    setWxid('')
    setAccounts([])
    setAccountsError('')
    setAccountsHint('')
    setFriends([])
    setFriendError('')
    setRequests([])
    setRequestsLoaded(false)
    setFunnels([])
    setGroups([])
    setBroadcastFriends([])
    setTargets([])
    if (!value) return
    await fetchAccounts(value, false)
  }

  const selectWxid = (value: string) => {
    setSelectedBotConfigId('')
    localStorage.removeItem(robotBotConfigStorageKey)
    setWxid(value)
    setFriends([])
    setFriendError('')
    setRequests([])
    setRequestsLoaded(false)
    setFunnels([])
    setGroups([])
    setBroadcastFriends([])
    setTargets([])
    setRules([])
    setReplyLogs([])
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
    if (!recentPassword.trim()) {
      messageApi.warning('请输入当前管理员密码。')
      return
    }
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

  const loadFriends = async (params?: { deviceId?: string; wxid?: string; accountType?: string | null }) => {
    const targetDevice = params?.deviceId ?? deviceId
    const targetWxid = params?.wxid ?? wxid
    const accountType = params?.accountType ?? selectedAccount?.account_type
    if (!targetDevice || !targetWxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    if (accountType && !['PERSONAL', 'WECHAT'].includes(accountType.toUpperCase())) {
      messageApi.warning(`${robotAccountTypeLabel(accountType)}不支持好友列表，请选择个人微信账号。`)
      return
    }
    setFriendLoading(true)
    setFriendError('')
    try {
      const result = await listXpRobotFriends({ device_id: targetDevice, wxid: targetWxid, limit: 100 })
      setFriends(result.items)
    } catch (error) {
      const text = error instanceof ApiError ? error.message : '好友列表加载失败。'
      setFriendError(text)
      messageApi.error(text)
    } finally {
      setFriendLoading(false)
    }
  }

  const loadRequests = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    if (selectedAccount?.account_type && !['PERSONAL', 'WECHAT'].includes(selectedAccount.account_type.toUpperCase())) {
      messageApi.warning(`${robotAccountTypeLabel(selectedAccount.account_type)}不支持好友申请，请选择个人微信账号。`)
      return
    }
    setRequestLoading(true)
    try {
      const result = await listXpRobotFriendRequests({ device_id: deviceId, wxid, limit: 50 })
      setRequests(result.items)
      setRequestsLoaded(true)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '好友申请加载失败。')
    } finally {
      setRequestLoading(false)
    }
  }

  const acceptRequest = async (item: XpRobotFriendRequestItem) => {
    try {
      await acceptXpRobotFriend({ device_id: deviceId, wxid, encrypt_talker: item.encrypt_talker })
      messageApi.success('已提交同意好友申请。')
      await loadRequests()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '同意好友申请失败。')
    }
  }

  const sendPrivate = async () => {
    if (!privateTarget) return
    if (!privateText.trim()) { messageApi.warning('请输入私信内容。'); return }
    setPrivateSending(true)
    try {
      await broadcastXpRobotMessage({
        device_id: deviceId,
        wxid,
        targets: [{ target_type: 'friend', target_id: privateTarget.wxid, target_name: privateTarget.nickname ?? privateTarget.wxid }],
        msg_type: 'text',
        message: privateText.trim(),
      }, crypto.randomUUID())
      messageApi.success('私信已提交。')
      setPrivateTarget(null)
      setPrivateText('')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '私信发送失败。')
    } finally {
      setPrivateSending(false)
    }
  }

  const loadFunnels = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    setFunnelLoading(true)
    try {
      const result = await listXpRobotFunnels({ device_id: deviceId, wxid })
      setFunnels(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '好友自动接待规则加载失败。')
    } finally {
      setFunnelLoading(false)
    }
  }

  const openFunnel = (item?: XpRobotFunnel) => {
    setFunnelEditing(item ?? null)
    funnelForm.setFieldsValue(item ? {
      name: String(item.name ?? ''),
      enabled: item.enabled !== false,
      auto_accept: item.auto_accept !== false,
      accept_interval_seconds: Number(item.accept_interval_seconds ?? 60),
      max_accepts_per_day: Number(item.max_accepts_per_day ?? 50),
      welcome_enabled: item.welcome_enabled !== false,
      welcome_msg_type: (item.welcome_msg_type ?? 'text') as 'text' | 'image' | 'link',
      welcome_content: String(item.welcome_content ?? ''),
      follow_up_enabled: item.follow_up_enabled === true,
      follow_up_delay_seconds: Number(item.follow_up_delay_seconds ?? 3600),
      follow_up_content: String(item.follow_up_content ?? ''),
    } : funnelDefaults)
    setFunnelOpen(true)
  }

  const saveFunnel = async (values: FunnelFormValues) => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    const input: XpRobotFunnelInput = {
      device_id: deviceId,
      wxid,
      name: values.name.trim(),
      enabled: values.enabled,
      auto_accept: values.auto_accept,
      accept_interval_seconds: values.accept_interval_seconds,
      max_accepts_per_day: values.max_accepts_per_day,
      welcome_enabled: values.welcome_enabled,
      welcome_msg_type: values.welcome_msg_type,
      welcome_content: values.welcome_content?.trim() || null,
      follow_up_enabled: values.follow_up_enabled,
      follow_up_delay_seconds: values.follow_up_delay_seconds,
      follow_up_content: values.follow_up_content?.trim() || null,
    }
    setFunnelSaving(true)
    try {
      await runWithRecent(async () => {
        if (funnelEditing) {
          await updateXpRobotFunnel({ ...input, id: String(funnelEditing.id) })
        } else {
          await createXpRobotFunnel(input)
        }
        messageApi.success(funnelEditing ? '好友自动接待规则已保存。' : '好友自动接待规则已创建。')
        setFunnelOpen(false)
        await loadFunnels()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存好友自动接待规则失败。')
    } finally {
      setFunnelSaving(false)
    }
  }

  const removeFunnel = async (item: XpRobotFunnel) => {
    try {
      await runWithRecent(async () => {
        await deleteXpRobotFunnel({ id: String(item.id), device_id: deviceId, wxid })
        messageApi.success('好友自动接待规则已删除。')
        await loadFunnels()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '删除规则失败。')
    }
  }

  const openRuns = async (item: XpRobotFunnel) => {
    setRunsTitle(String(item.name ?? item.id))
    setRunsOpen(true)
    setRunsLoading(true)
    try {
      const result = await listXpRobotFunnelRuns({ device_id: deviceId, wxid, rule_id: String(item.id), limit: 50 })
      setRuns(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '执行记录加载失败。')
    } finally {
      setRunsLoading(false)
    }
  }

  const loadWebhook = async () => {
    setWebhookLoading(true)
    try {
      setWebhook(await getXpRobotWebhookInfo())
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : 'Webhook 信息加载失败。')
    } finally {
      setWebhookLoading(false)
    }
  }

  const loadRules = async () => {
    setRulesLoading(true)
    try {
      const result = await listXpRobotReplyRules()
      setRules(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '关键词回复规则加载失败。')
    } finally {
      setRulesLoading(false)
    }
  }

  const loadReplyLogs = async () => {
    setReplyLogsLoading(true)
    try {
      const result = await listXpRobotReplyLogs()
      setReplyLogs(result.items)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '回复记录加载失败。')
    } finally {
      setReplyLogsLoading(false)
    }
  }

  const loadReplyTab = async () => {
    await Promise.all([loadWebhook(), loadRules(), loadReplyLogs()])
  }

  const applyBotConfig = async (config: XpRobotBotConfig, notify = true) => {
    const privateMessage = config.settings?.private_message
    const broadcastSettings = config.settings?.broadcast ?? privateMessage
    setSelectedBotConfigId(config.id)
    setDeviceId(config.device_id)
    setWxid(config.wxid)
    setAccounts([{ wxid: config.wxid, nickname: config.account_name ?? null, account_type: config.account_type ?? null, status: null }])
    setAccountsError('')
    setAccountsHint('')
    setFriends([])
    setFriendError('')
    setRequests([])
    setRequestsLoaded(false)
    setFunnels([])
    setGroups([])
    setBroadcastFriends([])
    setTargets([])
    setRules([])
    setReplyLogs([])
    if (broadcastSettings) {
      setBroadcastMsgType(broadcastSettings.msg_type ?? 'text')
      setBroadcastText(broadcastSettings.message ?? '')
      setBroadcastImage(broadcastSettings.image ?? '')
      setBroadcastLink({
        link_url: broadcastSettings.link?.link_url ?? '',
        title: broadcastSettings.link?.title ?? '',
        desc: broadcastSettings.link?.desc ?? '',
        image_url: broadcastSettings.link?.image_url ?? '',
      })
    }
    localStorage.setItem(robotBotConfigStorageKey, config.id)
    if (notify) messageApi.success(`已应用配置「${config.name}」。`)
    await fetchAccounts(config.device_id, false, {
      wxid: config.wxid,
      nickname: config.account_name ?? null,
      account_type: config.account_type ?? null,
      status: null,
    })
    await loadFriends({ deviceId: config.device_id, wxid: config.wxid, accountType: config.account_type })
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
      name: editing?.name ?? (selectedAccount ? `${robotAccountName(selectedAccount)}配置` : ''),
      is_default: editing?.is_default ?? false,
      private_message: editing?.settings?.private_message?.message ?? (privateText.trim() || ''),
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
        private_message: {
          msg_type: 'text',
          message: values.private_message?.trim() || null,
        },
        broadcast: {
          msg_type: broadcastMsgType,
          message: broadcastMsgType === 'text' ? broadcastText.trim() : null,
          image: broadcastMsgType === 'image' ? broadcastImage.trim() : null,
          link: broadcastMsgType === 'link' ? broadcastLink : undefined,
        },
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

  const removeBotConfig = async (item: XpRobotBotConfig) => {
    try {
      await deleteXpRobotBotConfig(item.id)
      if (selectedBotConfigId === item.id) {
        setSelectedBotConfigId('')
        localStorage.removeItem(robotBotConfigStorageKey)
      }
      messageApi.success('机器人配置已删除。')
      await loadBotConfigs(false)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '删除机器人配置失败。')
    }
  }

  const openRule = (item?: XpRobotReplyRule) => {
    setRuleEditing(item ?? null)
    ruleForm.setFieldsValue(item ? {
      name: item.name,
      enabled: item.enabled,
      account_wxid: item.account_wxid ?? '',
      match_type: item.match_type,
      keyword: item.keyword,
      reply_content: item.reply_content,
      priority: item.priority,
      is_fallback: item.is_fallback,
    } : ruleDefaults)
    setRuleOpen(true)
  }

  const saveRule = async (values: RuleFormValues) => {
    const input: XpRobotReplyRuleInput = {
      name: values.name.trim(),
      enabled: values.enabled,
      account_wxid: values.account_wxid.trim() || null,
      match_type: values.match_type,
      keyword: values.is_fallback ? '' : values.keyword.trim(),
      reply_content: values.reply_content.trim(),
      priority: values.priority,
      is_fallback: values.is_fallback,
    }
    setRuleSaving(true)
    try {
      await runWithRecent(async () => {
        if (ruleEditing) {
          await updateXpRobotReplyRule(ruleEditing.id, input)
        } else {
          await createXpRobotReplyRule(input)
        }
        messageApi.success(ruleEditing ? '回复规则已保存。' : '回复规则已创建。')
        setRuleOpen(false)
        await loadRules()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存回复规则失败。')
    } finally {
      setRuleSaving(false)
    }
  }

  const toggleRule = async (item: XpRobotReplyRule, enabled: boolean) => {
    try {
      await runWithRecent(async () => {
        await updateXpRobotReplyRuleStatus(item.id, enabled)
        messageApi.success(enabled ? '规则已启用。' : '规则已停用。')
        await loadRules()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '更新规则状态失败。')
    }
  }

  const removeRule = async (item: XpRobotReplyRule) => {
    try {
      await runWithRecent(async () => {
        await deleteXpRobotReplyRule(item.id)
        messageApi.success('回复规则已删除。')
        await loadRules()
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '删除回复规则失败。')
    }
  }

  const regenerateWebhook = async () => {
    try {
      await runWithRecent(async () => {
        setWebhook(await regenerateXpRobotWebhook())
        messageApi.success('Webhook 令牌已重新生成，请同步更新 XP 控制台。')
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '重新生成令牌失败。')
    }
  }

  const loadBroadcastTargets = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    setBroadcastLoading(true)
    try {
      const [groupResult, friendResult] = await Promise.all([
        listXpRobotGroups(deviceId, wxid, false),
        listXpRobotFriends({ device_id: deviceId, wxid, limit: 200 }),
      ])
      setGroups(groupResult.items)
      setBroadcastFriends(friendResult.items)
      messageApi.success(`已加载 ${groupResult.items.length} 个群、${friendResult.items.length} 个好友。`)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '群与好友列表加载失败。')
    } finally {
      setBroadcastLoading(false)
    }
  }

  const targetOptions = useMemo(() => [
    ...groups.map((item) => ({
      value: `group:${item.group_id}`,
      label: `群 · ${robotGroupName(item)}`,
      target: { target_type: 'group' as const, target_id: item.group_id, target_name: robotGroupName(item) },
    })),
    ...broadcastFriends.map((item) => ({
      value: `friend:${item.wxid}`,
      label: `好友 · ${item.nickname?.trim() || item.wxid}`,
      target: { target_type: 'friend' as const, target_id: item.wxid, target_name: item.nickname?.trim() || item.wxid },
    })),
  ], [groups, broadcastFriends])

  const selectedKeys = targets.map((item) => `${item.target_type}:${item.target_id}`)

  const changeTargets = (keys: string[]) => {
    const next: XpRobotBroadcastTarget[] = []
    for (const key of keys) {
      const found = targetOptions.find((item) => item.value === key)
      if (found) next.push(found.target)
    }
    setTargets(next)
  }

  const uploadBroadcastImage = async (file: File, onDone: (url: string) => void) => {
    setUploading(true)
    try {
      const asset = await uploadMediaFile(file)
      onDone(asset.url)
      messageApi.success('图片已上传。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '图片上传失败。')
    } finally {
      setUploading(false)
    }
  }

  const submitBroadcast = async () => {
    if (!deviceId || !wxid) { messageApi.warning('请先选择设备和微信账号。'); return }
    if (targets.length === 0) { messageApi.warning('请至少选择一个群或好友。'); return }
    if (broadcastMsgType === 'text' && !broadcastText.trim()) { messageApi.warning('请输入文本内容。'); return }
    if (broadcastMsgType === 'image' && !/^https?:\/\//i.test(broadcastImage.trim())) { messageApi.warning('图片必须是 http(s) 开头的公网 URL。'); return }
    if (broadcastMsgType === 'link') {
      if (!/^https?:\/\//i.test(broadcastLink.link_url.trim()) || !broadcastLink.title.trim()) {
        messageApi.warning('链接卡片需要填写 http(s) 链接和标题。')
        return
      }
    }
    if (broadcastTiming === 'scheduled' && (!broadcastScheduledAt || new Date(broadcastScheduledAt).getTime() <= Date.now())) {
      messageApi.warning('请选择晚于当前时间的定时发送时间。')
      return
    }
    setBroadcasting(true)
    try {
      const result = await broadcastXpRobotMessage({
        device_id: deviceId,
        wxid,
        targets,
        msg_type: broadcastMsgType,
        message: broadcastMsgType === 'text' ? broadcastText.trim() : broadcastMsgType === 'image' ? broadcastImage.trim() : null,
        ...(broadcastMsgType === 'link' ? {
          link_url: broadcastLink.link_url.trim(),
          title: broadcastLink.title.trim(),
          ...(broadcastLink.desc.trim() ? { desc: broadcastLink.desc.trim() } : {}),
          ...(broadcastLink.image_url.trim() ? { image_url: broadcastLink.image_url.trim() } : {}),
        } : {}),
        scheduled_at: broadcastTiming === 'scheduled' ? broadcastScheduledAt : null,
      }, crypto.randomUUID())
      const failed = result.items.filter((item) => ['SUBMIT_FAILED', 'FAILED', 'TIMEOUT'].includes(item.status))
      if (failed.length > 0) {
        messageApi.error(`群发已提交，其中 ${failed.length} 条失败，请到手动发送记录查看状态。`)
      } else {
        messageApi.success(broadcastTiming === 'scheduled' ? '群发定时计划已保存。' : `群发已提交，共 ${result.items.length} 个目标。`)
      }
      setTargets([])
      setBroadcastText('')
      setBroadcastImage('')
      setBroadcastLink({ link_url: '', title: '', desc: '', image_url: '' })
      setBroadcastTiming('now')
      setBroadcastScheduledAt(null)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '群发失败。')
    } finally {
      setBroadcasting(false)
    }
  }

  const friendColumns: ColumnsType<XpRobotFriend> = [
    { title: '好友', render: (_, item) => <div><Typography.Text strong>{item.nickname?.trim() || item.wxid}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.wxid}</Typography.Text></div> },
    { title: '备注', width: 180, render: (_, item) => item.remark?.trim() || <Typography.Text type="secondary">—</Typography.Text> },
    { title: '操作', width: 120, render: (_, item) => <Button type="link" size="small" icon={<SendOutlined />} disabled={!canSend} onClick={() => { setPrivateTarget(item); setPrivateText(savedPrivateMessage?.msg_type === 'text' ? (savedPrivateMessage.message ?? '') : '') }}>发私信</Button> },
  ]

  const requestColumns: ColumnsType<XpRobotFriendRequestItem> = [
    { title: '申请好友', render: (_, item) => <div><Typography.Text strong>{item.nickname?.trim() || item.wxid || item.encrypt_talker}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.wxid || item.encrypt_talker}</Typography.Text></div> },
    { title: '验证消息', width: 220, render: (_, item) => item.content?.trim() || <Typography.Text type="secondary">—</Typography.Text> },
    { title: '操作', width: 110, render: (_, item) => <Button type="link" size="small" icon={<UserAddOutlined />} disabled={!canSend} onClick={() => void acceptRequest(item)}>同意</Button> },
  ]

  const funnelColumns: ColumnsType<XpRobotFunnel> = [
    { title: '规则', render: (_, item) => <div><Typography.Text strong>{String(item.name ?? `规则 #${item.id}`)}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>ID：{String(item.id)}</Typography.Text></div> },
    { title: '能力', width: 260, render: (_, item) => <Space wrap size={[4, 4]}>
      {item.auto_accept !== false ? <Tag color="green">自动同意</Tag> : null}
      {item.welcome_enabled !== false ? <Tag color="blue">欢迎语</Tag> : null}
      {item.follow_up_enabled ? <Tag color="purple">延迟跟进</Tag> : null}
    </Space> },
    { title: '状态', width: 90, render: (_, item) => <Tag color={item.enabled !== false ? 'success' : 'default'}>{item.enabled !== false ? '启用' : '停用'}</Tag> },
    { title: '操作', width: 210, render: (_, item) => <Space size={0}>
      <Button type="link" size="small" onClick={() => openRuns(item)}>记录</Button>
      <Button type="link" size="small" disabled={!canManage} onClick={() => openFunnel(item)}>编辑</Button>
      <Popconfirm title="删除该自动接待规则？" okText="删除" cancelText="取消" onConfirm={() => removeFunnel(item)}>
        <Button type="link" size="small" danger disabled={!canManage}>删除</Button>
      </Popconfirm>
    </Space> },
  ]

  const ruleColumns: ColumnsType<XpRobotReplyRule> = [
    { title: '规则', render: (_, item) => <div><Typography.Text strong>{item.name}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.is_fallback ? '兜底回复' : `${item.match_type === 'exact' ? '完全匹配' : '包含'}：${item.keyword}`}</Typography.Text></div> },
    { title: '回复内容', width: 300, render: (_, item) => <Typography.Text ellipsis={{ tooltip: item.reply_content }} style={{ maxWidth: 280 }}>{item.reply_content}</Typography.Text> },
    { title: '账号', width: 170, render: (_, item) => item.account_wxid || <Typography.Text type="secondary">全部账号</Typography.Text> },
    { title: '优先级', width: 80, render: (_, item) => item.priority },
    { title: '状态', width: 90, render: (_, item) => <Switch size="small" checked={item.enabled} disabled={!canManage} onChange={(checked) => toggleRule(item, checked)} /> },
    { title: '操作', width: 130, render: (_, item) => <Space size={0}>
      <Button type="link" size="small" disabled={!canManage} onClick={() => openRule(item)}>编辑</Button>
      <Popconfirm title="删除该回复规则？" okText="删除" cancelText="取消" onConfirm={() => removeRule(item)}>
        <Button type="link" size="small" danger disabled={!canManage}>删除</Button>
      </Popconfirm>
    </Space> },
  ]

  const replyLogColumns: ColumnsType<XpRobotReplyLog> = [
    { title: '时间', width: 170, render: (_, item) => formatRobotTime(item.replied_at ?? item.created_at) },
    { title: '账号 / 联系人', width: 220, render: (_, item) => <div><Typography.Text>{item.account_wxid}</Typography.Text><Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{item.talker}</Typography.Text></div> },
    { title: '收到', width: 220, render: (_, item) => <Typography.Text ellipsis={{ tooltip: item.incoming ?? '' }} style={{ maxWidth: 200 }}>{item.incoming ?? '—'}</Typography.Text> },
    { title: '回复', width: 240, render: (_, item) => <Typography.Text ellipsis={{ tooltip: item.reply ?? '' }} style={{ maxWidth: 220 }}>{item.reply ?? '—'}</Typography.Text> },
    { title: '状态', width: 120, render: (_, item) => <div><Tag color={item.status === 'success' ? 'success' : 'error'}>{item.status === 'success' ? '已回复' : '失败'}</Tag>{item.error_message ? <Typography.Text type="danger" style={{ display: 'block', fontSize: 12 }}>{item.error_message}</Typography.Text> : null}</div> },
  ]

  const isReady = configured && !!deviceId && !!wxid

  return <div>
    {contextHolder}
    <section className="xq-card" aria-label="机器人配置">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap' }}>
        <div>
          <p className="xq-card-title" style={{ margin: 0 }}>机器人配置</p>
          <Typography.Text type="secondary">保存常用设备与微信账号；选择配置后自动带出账号、群发与私信内容，并加载好友列表。</Typography.Text>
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
          <Popconfirm title="删除该机器人配置？" okText="删除" cancelText="取消" onConfirm={() => { if (activeBotConfig) void removeBotConfig(activeBotConfig) }}>
            <Button danger disabled={!canManage || !activeBotConfig}>删除配置</Button>
          </Popconfirm>
          <Button icon={<ReloadOutlined />} loading={botConfigsLoading} onClick={() => void loadBotConfigs()}>刷新</Button>
        </Space>
      </div>
      {activeBotConfig ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 10, fontSize: 12 }}>当前配置：{activeBotConfig.name} · {activeBotConfig.device_name || activeBotConfig.device_id} · {activeBotConfig.account_name || activeBotConfig.wxid}</Typography.Text> : null}
    </section>

    <section className="xq-card" aria-label="选择机器人账号" style={{ marginTop: 16 }}>
      <p className="xq-card-title">选择机器人账号</p>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
        <div>
          <Typography.Text strong>设备</Typography.Text>
          <Select style={{ width: '100%', marginTop: 8 }} placeholder="选择设备" value={deviceId || undefined} loading={devicesLoading} showSearch optionFilterProp="label" onChange={(value) => void selectDevice(value)} options={devices.map((item) => ({ value: item.device_id, label: `${robotDeviceName(item)} · ${item.online ? '在线' : '离线'}` }))} notFoundContent={configured ? '暂无设备' : '请先配置 XP API Key'} />
          {deviceId ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 6, fontSize: 12 }}>设备 ID：<Typography.Text code copyable={{ text: deviceId }}>{deviceId}</Typography.Text></Typography.Text> : null}
        </div>
        <div>
          <Typography.Text strong>微信账号</Typography.Text>
          <Select style={{ width: '100%', marginTop: 8 }} placeholder="选择账号" value={wxid || undefined} disabled={!deviceId} loading={accountsLoading} showSearch optionFilterProp="label" onChange={selectWxid} options={accounts.map((item) => ({ value: item.wxid, label: `${robotAccountName(item)}${item.account_type ? ` · ${robotAccountTypeLabel(item.account_type)}` : ''}${item.status ? ` · ${robotAccountStatusLabel(item.status)}` : ''}` }))} notFoundContent={accountsLoading ? '加载中…' : '暂无账号'} />
        </div>
        <div style={{ display: 'flex', alignItems: 'flex-end' }}>
          <Space wrap>
            <Button icon={<ReloadOutlined />} onClick={() => void loadDevices()} loading={devicesLoading}>刷新设备</Button>
            <Button icon={<ReloadOutlined />} disabled={!deviceId} loading={accountsLoading} onClick={() => void fetchAccounts(deviceId, true)}>刷新账号</Button>
          </Space>
        </div>
      </div>
      {accountsError || accountsHint ? (
        <Alert
          showIcon
          type={accountsError ? 'error' : 'info'}
          message={accountsError || accountsHint}
          description={accountsError ? robotXpErrorHint(accountsError) || undefined : undefined}
          action={deviceId ? <Button size="small" loading={accountsLoading} onClick={() => void fetchAccounts(deviceId, true)}>重试</Button> : null}
          style={{ marginTop: 14 }}
        />
      ) : null}
      {selectedAccount?.account_type && !['PERSONAL', 'WECHAT'].includes(selectedAccount.account_type.toUpperCase()) ? (
        <Alert
          showIcon
          type="warning"
          message={`${robotAccountTypeLabel(selectedAccount.account_type)}账号不支持好友列表、好友申请与朋友圈，请选择个人微信账号。`}
          style={{ marginTop: 14 }}
        />
      ) : selectedAccount?.status && selectedAccount.status.toUpperCase() !== 'ONLINE' ? (
        <Alert
          showIcon
          type="warning"
          message={`当前微信账号状态：${robotAccountStatusLabel(selectedAccount.status)}。加载好友、发消息可能失败，请到 XP 控制台重新登录该账号。`}
          style={{ marginTop: 14 }}
        />
      ) : null}
      {!configured ? <Alert showIcon type="warning" message="请先在页面顶部配置 XP API Key。" style={{ marginTop: 14 }} /> : null}
    </section>

    <Tabs
      style={{ marginTop: 16 }}
      activeKey={activeTab}
      onChange={setActiveTab}
      items={[
        {
          key: 'friends',
          label: '账号与好友',
          children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
            <section className="xq-card xq-table">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
                <p className="xq-card-title" style={{ margin: 0 }}>好友列表</p>
                <Space>
                  <Button icon={<ReloadOutlined />} loading={friendLoading} disabled={!isReady} onClick={() => void loadFriends()}>加载好友</Button>
                  <Button icon={<ReloadOutlined />} loading={requestLoading} disabled={!isReady} onClick={() => void loadRequests()}>好友申请</Button>
                </Space>
              </div>
              {friendError ? (
                <Alert
                  showIcon
                  type="error"
                  message={friendError}
                  description={robotXpErrorHint(friendError) || undefined}
                  action={<Button size="small" loading={friendLoading} onClick={() => void loadFriends()}>重试</Button>}
                  style={{ marginBottom: 12 }}
                />
              ) : null}
              <Table rowKey="wxid" size="small" columns={friendColumns} dataSource={friends} loading={friendLoading} pagination={{ pageSize: 10 }} locale={{ emptyText: friendError ? '好友列表加载失败，请点击“重试”' : wxid ? '暂无好友数据，点击“加载好友”重试' : '选择账号后点击“加载好友”' }} />
            </section>
            <section className="xq-card xq-table">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, marginBottom: 12 }}>
                <p className="xq-card-title" style={{ margin: 0 }}>好友申请</p>
                <Typography.Text type="secondary">同意后建议在「好友自动接待」中配置欢迎语。</Typography.Text>
              </div>
              <Table rowKey="encrypt_talker" size="small" columns={requestColumns} dataSource={requests} loading={requestLoading} pagination={false} locale={{ emptyText: requestsLoaded ? '暂无好友申请' : '点击右上角“好友申请”加载' }} />
            </section>
          </Space>,
        },
        {
          key: 'funnels',
          label: '好友自动接待',
          children: <section className="xq-card xq-table">
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
              <div>
                <p className="xq-card-title" style={{ margin: 0 }}>好友自动接待规则</p>
                <Typography.Text type="secondary">规则保存在 XP 侧：自动同意好友申请、发送欢迎语，并按延迟时间跟进。</Typography.Text>
              </div>
              <Space>
                <Button icon={<ReloadOutlined />} loading={funnelLoading} disabled={!isReady} onClick={() => void loadFunnels()}>加载规则</Button>
                <Button type="primary" disabled={!isReady || !canManage} onClick={() => openFunnel()}>新增规则</Button>
              </Space>
            </div>
            <Table rowKey={(item) => String(item.id)} size="middle" columns={funnelColumns} dataSource={funnels} loading={funnelLoading} pagination={false} locale={{ emptyText: '暂无自动接待规则' }} />
          </section>,
        },
        {
          key: 'replies',
          label: '关键词回复',
          children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
            <section className="xq-card">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap' }}>
                <div>
                  <p className="xq-card-title" style={{ margin: 0 }}>XP 入站 Webhook</p>
                  <Typography.Text type="secondary">在 XP 控制台订阅 CHAT_MESSAGE 事件，把该地址填入回调地址。</Typography.Text>
                </div>
                <Space>
                  <Button icon={<ReloadOutlined />} loading={webhookLoading} onClick={() => void loadWebhook()}>刷新</Button>
                  <Button disabled={!canManage} onClick={regenerateWebhook}>重新生成令牌</Button>
                </Space>
              </div>
              <Typography.Paragraph copyable={webhook ? { text: webhook.url } : false} style={{ margin: '12px 0 0', wordBreak: 'break-all' }}>{webhook?.url ?? '加载中…'}</Typography.Paragraph>
              {webhook?.notice ? <Alert showIcon type="info" message={webhook.notice} /> : null}
            </section>
            <section className="xq-card xq-table">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
                <p className="xq-card-title" style={{ margin: 0 }}>关键词回复规则</p>
                <Space>
                  <Button icon={<ReloadOutlined />} loading={rulesLoading} onClick={() => void loadReplyTab()}>刷新</Button>
                  <Button type="primary" disabled={!canManage} onClick={() => openRule()}>新增规则</Button>
                </Space>
              </div>
              <Table rowKey="id" size="middle" columns={ruleColumns} dataSource={rules} loading={rulesLoading} pagination={false} locale={{ emptyText: '暂无关键词回复规则' }} />
            </section>
            <section className="xq-card xq-table">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, marginBottom: 12 }}>
                <p className="xq-card-title" style={{ margin: 0 }}>最近回复记录</p>
                <Button icon={<ReloadOutlined />} loading={replyLogsLoading} onClick={() => void loadReplyLogs()}>刷新记录</Button>
              </div>
              <Table rowKey="id" size="small" columns={replyLogColumns} dataSource={replyLogs} loading={replyLogsLoading} pagination={{ pageSize: 10 }} locale={{ emptyText: '暂无自动回复记录' }} />
            </section>
          </Space>,
        },
        {
          key: 'broadcast',
          label: '群发助手',
          children: <Space direction="vertical" size={16} style={{ width: '100%' }}>
            <section className="xq-card">
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                <p className="xq-card-title" style={{ margin: 0 }}>1. 选择群发目标</p>
                <Button icon={<ReloadOutlined />} loading={broadcastLoading} disabled={!isReady} onClick={() => void loadBroadcastTargets()}>加载群与好友</Button>
              </div>
              <Select
                mode="multiple"
                style={{ width: '100%', marginTop: 14 }}
                placeholder="选择要群发的群或好友"
                value={selectedKeys}
                disabled={!isReady}
                optionFilterProp="label"
                onChange={changeTargets}
                options={targetOptions}
                notFoundContent="先加载群与好友"
              />
              <Typography.Text type="secondary" style={{ display: 'block', marginTop: 8 }}>已选 {targets.length} 个目标；群发按顺序逐个投递，单个失败不影响其他目标。</Typography.Text>
            </section>
            <section className="xq-card">
              <p className="xq-card-title">2. 编辑消息</p>
              <Segmented value={broadcastMsgType} onChange={(value) => setBroadcastMsgType(value as XpRobotMsgType)} options={[{ label: <span><SendOutlined /> 文本</span>, value: 'text' }, { label: <span><PictureOutlined /> 图片</span>, value: 'image' }, { label: <span><LinkOutlined /> 链接卡片</span>, value: 'link' }]} />
              {broadcastMsgType === 'text' ? <Input.TextArea style={{ marginTop: 14 }} rows={4} maxLength={5000} showCount value={broadcastText} onChange={(event) => setBroadcastText(event.target.value)} placeholder="输入要发送的文本" /> : broadcastMsgType === 'image' ? <Space direction="vertical" style={{ width: '100%', marginTop: 14 }}>
                <Space wrap>
                  <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} beforeUpload={(file: UploadFile) => { void uploadBroadcastImage(file as unknown as File, setBroadcastImage); return false }}>
                    <Button icon={<UploadOutlined />} loading={uploading}>上传图片</Button>
                  </Upload>
                  <Typography.Text type="secondary">或粘贴公网图片 URL</Typography.Text>
                </Space>
                <Input value={broadcastImage} onChange={(event) => setBroadcastImage(event.target.value)} placeholder="https://example.com/image.jpg" />
              </Space> : <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 12, marginTop: 14 }}>
                <Input value={broadcastLink.link_url} onChange={(event) => setBroadcastLink({ ...broadcastLink, link_url: event.target.value })} placeholder="跳转链接 *" />
                <Input value={broadcastLink.title} onChange={(event) => setBroadcastLink({ ...broadcastLink, title: event.target.value })} placeholder="标题 *" />
                <Input value={broadcastLink.desc} onChange={(event) => setBroadcastLink({ ...broadcastLink, desc: event.target.value })} placeholder="描述（可选）" />
                <Input value={broadcastLink.image_url} onChange={(event) => setBroadcastLink({ ...broadcastLink, image_url: event.target.value })} placeholder="封面图 URL（可选）" />
              </div>}
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginTop: 16 }}>
                <Space wrap>
                  <Segmented value={broadcastTiming} onChange={(value) => setBroadcastTiming(value as 'now' | 'scheduled')} options={[{ label: <span><SendOutlined /> 立即发送</span>, value: 'now' }, { label: <span><ClockCircleOutlined /> 定时发送</span>, value: 'scheduled' }]} />
                  {broadcastTiming === 'scheduled' ? <DatePicker showTime disabledDate={(current) => !!current && current.endOf('day').valueOf() < Date.now()} onChange={(value) => setBroadcastScheduledAt(value ? value.toISOString() : null)} placeholder="选择发送时间" style={{ width: 220 }} /> : null}
                </Space>
                <Button type="primary" icon={<SendOutlined />} loading={broadcasting} disabled={!canSend || !isReady} onClick={() => void submitBroadcast()}>提交群发</Button>
              </div>
            </section>
          </Space>,
        },
      ]}
    />

    <Modal title={botConfigEditing ? '更新机器人配置' : '保存机器人配置'} open={botConfigOpen} onCancel={() => setBotConfigOpen(false)} onOk={() => botConfigForm.submit()} okText="保存" cancelText="取消" confirmLoading={botConfigSaving} destroyOnHidden>
      <Form<BotConfigFormValues> form={botConfigForm} layout="vertical" initialValues={{ name: '', is_default: false, private_message: '' }} onFinish={(values) => void saveBotConfig(values)}>
        <Form.Item name="name" label="配置名称" rules={[{ required: true, message: '请输入配置名称。' }]}><Input maxLength={100} placeholder="例如：校园号 A" /></Form.Item>
        <Form.Item name="is_default" label="设为默认配置（打开页面自动应用）" valuePropName="checked"><Switch /></Form.Item>
        <Form.Item name="private_message" label="默认私信内容"><Input.TextArea rows={3} maxLength={4000} showCount placeholder="点击好友「发私信」时自动带出该内容" /></Form.Item>
        <Typography.Text type="secondary">将保存当前设备、微信账号，以及群发/私信的默认内容。</Typography.Text>
      </Form>
    </Modal>

    <Modal title="发送私信" open={!!privateTarget} onCancel={() => setPrivateTarget(null)} onOk={() => void sendPrivate()} okText="发送" cancelText="取消" confirmLoading={privateSending}>
      <Typography.Paragraph type="secondary">发给：{privateTarget?.nickname?.trim() || privateTarget?.wxid}</Typography.Paragraph>
      <Input.TextArea rows={4} maxLength={5000} showCount value={privateText} onChange={(event) => setPrivateText(event.target.value)} placeholder="输入私信内容" />
    </Modal>

    <Modal title={funnelEditing ? '编辑好友自动接待规则' : '新增好友自动接待规则'} open={funnelOpen} width={620} onCancel={() => setFunnelOpen(false)} onOk={() => funnelForm.submit()} okText="保存" cancelText="取消" confirmLoading={funnelSaving} destroyOnHidden>
      <Form<FunnelFormValues> form={funnelForm} layout="vertical" initialValues={funnelDefaults} onFinish={(values) => void saveFunnel(values)}>
        <Form.Item name="name" label="规则名称" rules={[{ required: true, message: '请输入规则名称。' }]}><Input maxLength={191} /></Form.Item>
        <Space size={24} wrap>
          <Form.Item name="enabled" label="启用规则" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item name="auto_accept" label="自动同意好友" valuePropName="checked"><Switch /></Form.Item>
        </Space>
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
          <Form.Item name="accept_interval_seconds" label="同意间隔（秒）"><InputNumber min={10} max={86400} style={{ width: '100%' }} /></Form.Item>
          <Form.Item name="max_accepts_per_day" label="每日最多同意"><InputNumber min={1} max={1000} style={{ width: '100%' }} /></Form.Item>
        </div>
        <Space size={24} wrap>
          <Form.Item name="welcome_enabled" label="发送欢迎语" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item name="welcome_msg_type" label="欢迎语类型"><Select style={{ width: 140 }} options={[{ value: 'text', label: '文本' }, { value: 'image', label: '图片' }, { value: 'link', label: '链接' }]} /></Form.Item>
        </Space>
        <Form.Item name="welcome_content" label="欢迎语内容（图片/链接填 URL）"><Input.TextArea rows={2} maxLength={2000} /></Form.Item>
        <Space size={24} wrap>
          <Form.Item name="follow_up_enabled" label="延迟跟进" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item name="follow_up_delay_seconds" label="跟进延迟（秒）"><InputNumber min={10} max={604800} style={{ width: 180 }} /></Form.Item>
        </Space>
        <Form.Item name="follow_up_content" label="跟进内容"><Input.TextArea rows={2} maxLength={2000} /></Form.Item>
      </Form>
    </Modal>

    <Modal title={`执行记录 · ${runsTitle}`} open={runsOpen} width={760} footer={null} onCancel={() => setRunsOpen(false)}>
      <Table
        rowKey={(_, index) => String(index)}
        size="small"
        loading={runsLoading}
        dataSource={runs}
        pagination={false}
        columns={[{ title: '记录', render: (_, item) => <Typography.Text code style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-all' }}>{JSON.stringify(item, null, 2)}</Typography.Text> }]}
        locale={{ emptyText: '暂无执行记录' }}
      />
    </Modal>

    <Modal title={ruleEditing ? '编辑关键词回复' : '新增关键词回复'} open={ruleOpen} width={620} onCancel={() => setRuleOpen(false)} onOk={() => ruleForm.submit()} okText="保存" cancelText="取消" confirmLoading={ruleSaving} destroyOnHidden>
      <Form<RuleFormValues> form={ruleForm} layout="vertical" initialValues={ruleDefaults} onFinish={(values) => void saveRule(values)}>
        <Form.Item name="name" label="规则名称" rules={[{ required: true, message: '请输入规则名称。' }]}><Input maxLength={191} /></Form.Item>
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
          <Form.Item name="account_wxid" label="限定账号（留空=全部账号）"><Input maxLength={191} /></Form.Item>
          <Form.Item name="priority" label="优先级"><InputNumber min={0} max={1000} style={{ width: '100%' }} /></Form.Item>
        </div>
        <Space size={24} wrap>
          <Form.Item name="enabled" label="启用" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item name="is_fallback" label="无匹配时兜底回复" valuePropName="checked"><Switch /></Form.Item>
          <Form.Item noStyle shouldUpdate={(prev, next) => prev.is_fallback !== next.is_fallback}>
            {({ getFieldValue }) => <Form.Item name="match_type" label="匹配方式"><Select disabled={getFieldValue('is_fallback')} style={{ width: 140 }} options={[{ value: 'contains', label: '包含关键词' }, { value: 'exact', label: '完全匹配' }]} /></Form.Item>}
          </Form.Item>
        </Space>
        <Form.Item noStyle shouldUpdate={(prev, next) => prev.is_fallback !== next.is_fallback}>
          {({ getFieldValue }) => <Form.Item name="keyword" label="关键词" rules={getFieldValue('is_fallback') ? [] : [{ required: true, message: '请输入关键词。' }]}><Input disabled={getFieldValue('is_fallback')} maxLength={191} /></Form.Item>}
        </Form.Item>
        <Form.Item name="reply_content" label="回复内容" rules={[{ required: true, message: '请输入回复内容。' }]}><Input.TextArea rows={3} maxLength={2000} /></Form.Item>
      </Form>
    </Modal>

    <Modal title="验证管理员身份" open={recentOpen} onCancel={() => { setRecentOpen(false); setPendingAction(null) }} onOk={() => void submitRecent()} okText="验证并继续" cancelText="取消">
      <Alert showIcon type="warning" message="该操作需要重新验证当前管理员身份；验证后 12 小时内不再重复验证。" style={{ marginBottom: 14 }} />
      <input type="text" name="username" autoComplete="username" value={admin?.account ?? ''} readOnly hidden />
      <Input.Password name="admin_current_password" autoComplete="current-password" placeholder="当前管理员密码（浏览器可自动填充）" value={recentPassword} onChange={(event) => setRecentPassword(event.target.value)} onPressEnter={() => void submitRecent()} />
      {requiresMfa ? <Input style={{ marginTop: 12 }} inputMode="numeric" maxLength={6} autoComplete="one-time-code" placeholder="MFA 验证码" value={recentMfa} onChange={(event) => setRecentMfa(event.target.value)} onPressEnter={() => void submitRecent()} /> : null}
    </Modal>
  </div>
}