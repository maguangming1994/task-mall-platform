import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Alert, Button, Drawer, Form, Input, InputNumber, Modal, Popconfirm, Segmented, Select, Space, Steps, Table, Tag, Tooltip, Typography, message } from 'antd'
import type { TextAreaRef } from 'antd/es/input/TextArea'
import {
  createXpOrderBot,
  deleteXpOrderBot,
  listAdminStores,
  duplicateXpOrderBot,
  listXpOrderBotMessages,
  listXpOrderBotScopeOptions,
  listXpOrderBots,
  listXpRobotAccounts,
  listXpRobotDevices,
  listXpRobotForwardFilterOptions,
  listXpRobotGroups,
  refreshXpRobotMessage,
  testXpOrderBot,
  testXpOrderBotConnection,
  updateXpOrderBot,
  updateXpOrderBotStatus,
  type XpOrderBot,
  type XpOrderBotInput,
  type XpOrderBotSourceType,
  type XpOrderBotScopeOption,
  type XpRobotAccount,
  type XpRobotDevice,
  type XpRobotGroup,
  type XpRobotMessage,
  type XpRobotSchoolOption,
} from '../../api/admin'
import { useRobotRecentVerification } from './useRobotRecentVerification'

const DEFAULT_TEMPLATE = '所属平台：{platform}\n代理区域：{agent}\n门店：{store}\n收货人：{buyer}\n手机号：{mobile}\n详细地址：{address}\n预约送达：{reserve}\n商品名称：{goods_name}\n规格/属性：{goods_spec}\n该门店当前订单号：{store_serial}'
// 本系统订单只使用平台自有字段，避免出现外部库专属的空参数
const INTERNAL_DEFAULT_TEMPLATE = '学校：{campus}\n门店：{store}\n收货人：{buyer}\n手机号：{mobile}\n详细地址：{address}\n预约送达：{reserve}\n商品名称：{goods_name}\n规格/属性：{goods_spec}\n订单号：{order_no}\n金额：{amount}'
// 外部库（lala）默认查询：合并门店、代理商、平台信息，并带上 data 用于解析商品与备餐时间
// 只取已支付订单；近 5 分钟新建的未支付订单也取出用于占住游标等待支付，未支付不会推送
const DEFAULT_QUERY = `SELECT
  o.id,
  o.ordersn AS order_no,
  o.serial_sn,
  o.final_fee AS amount,
  o.status,
  o.username,
  o.sex,
  o.mobile,
  o.address,
  o.delivery_day,
  o.delivery_time,
  o.data,
  o.is_pay,
  o.paytime,
  o.addtime,
  FROM_UNIXTIME(o.paytime) AS created_at,
  o.uniacid,
  o.agentid AS agent_id,
  la.name AS platform,
  a.title AS agent,
  o.sid AS store_id,
  s.title AS store_name
FROM dx_tiny_wmall_order o
LEFT JOIN dx_tiny_wmall_store s ON s.id = o.sid
LEFT JOIN dx_tiny_wmall_agent a ON a.id = o.agentid
LEFT JOIN dx_lala_account la ON la.uniacid = o.uniacid
WHERE o.id > :last_id AND o.is_delete = 0
  AND FIND_IN_SET(o.sid, COALESCE(NULLIF(:scope_stores, ''), o.sid))
  AND ((o.is_pay = 1 AND o.paytime > 0) OR o.addtime >= UNIX_TIMESTAMP() - 300)
ORDER BY o.id ASC
LIMIT 50`
const INTERVAL_MIN_SECONDS = 10
const INTERVAL_MAX_SECONDS = 3600

function messageStatusColor(status?: string | null): string {
  const value = (status ?? '').toUpperCase()
  if (['SUCCESS', 'SENT', 'DELIVERED'].includes(value)) return 'green'
  if (['QUEUED', 'PROCESSING', 'SUBMITTED', 'INITIATED'].includes(value)) return 'blue'
  if (['FAILED', 'ERROR', 'CANCELED'].includes(value)) return 'red'
  return 'default'
}

/** 机器人绑定的门店 ID 列表，兼容旧的单门店字段。 */
function botStoreIds(bot: XpOrderBot): number[] {
  const scope = bot.external?.scope
  if (scope?.store_ids?.length) return scope.store_ids
  return scope?.store_id ? [scope.store_id] : []
}

// 订单消息模板可插入的变量，点击后插入到模板光标位置
const orderTemplateVariables = [
  { variable: '{uniacid}', label: '平台编号', source: '订单所属平台的 uniacid。' },
  { variable: '{platform}', label: '所属平台', source: '平台名称，取自 lala 平台表 dx_lala_account。' },
  { variable: '{agent}', label: '代理区域', source: '订单所属代理区域名称。' },
  { variable: '{store}', label: '门店', source: '门店 id / 门店名称。' },
  { variable: '{buyer}', label: '收货人', source: '收货人姓名，包含性别。' },
  { variable: '{mobile}', label: '手机号', source: '收货人手机号。' },
  { variable: '{address}', label: '详细地址', source: '订单收货地址。' },
  { variable: '{reserve}', label: '预约送达', source: '预约送达时间，包含备餐时间。' },
  { variable: '{goods_name}', label: '商品名称', source: '订单商品名称，自动过滤 0 元小料。' },
  { variable: '{goods_spec}', label: '规格/属性', source: '订单商品规格。' },
  { variable: '{store_serial}', label: '门店订单号', source: '该门店当前订单号。' },
  { variable: '{order_no}', label: '订单号', source: '外部系统订单号。' },
  { variable: '{amount}', label: '金额', source: '订单实付金额。' },
  { variable: '{items}', label: '商品明细', source: '商品名称、规格与数量的完整明细。' },
] as const

// 本系统订单可插入的变量，全部取自平台真实订单数据
const internalTemplateVariables = [
  { variable: '{campus}', label: '学校', source: '订单所属学校；未绑定学校显示「全部学校」。' },
  { variable: '{store}', label: '门店', source: '订单所属门店（门店 ID / 名称）。' },
  { variable: '{buyer}', label: '收货人', source: '收货人姓名；自提订单取用户昵称。' },
  { variable: '{mobile}', label: '手机号', source: '收货人手机号；自提订单无手机号时显示「—」。' },
  { variable: '{address}', label: '详细地址', source: '收货地址；自提订单显示「到店自提」。' },
  { variable: '{reserve}', label: '预约送达', source: '预约送达时间；未预约显示「尽快送达」。' },
  { variable: '{goods_name}', label: '商品名称', source: '订单商品名称。' },
  { variable: '{goods_spec}', label: '规格/属性', source: '商品规格；无规格显示「无」。' },
  { variable: '{store_serial}', label: '门店订单号', source: '本系统订单号（与订单号一致）。' },
  { variable: '{order_no}', label: '订单号', source: '本系统订单号。' },
  { variable: '{amount}', label: '金额', source: '订单实付金额。' },
  { variable: '{items}', label: '商品明细', source: '商品名称、规格与数量的完整明细。' },
] as const

interface FormValues {
  name: string
  description?: string
  enabled: boolean
  campus_id?: string
  source_type: XpOrderBotSourceType
  device_id: string
  wxid: string
  group_ids: string[]
  template: string
  footer?: string
  amount_unit: 'yuan' | 'cents'
  driver: 'mysql' | 'pgsql'
  host?: string
  port?: number
  database?: string
  username?: string
  password?: string
  external_query?: string
  external_table?: string
  platform_uniacid?: number
  agent_id?: number
  store_ids?: number[]
  internal_store_ids?: string[]
  start_from: 'latest' | 'earliest'
  sync_mode: 'incremental' | 'full'
  sync_interval_seconds: number
}

interface Props {
  requiresMfa: boolean
}

export default function OrderBotPanel({ requiresMfa }: Props) {
  const { runWrite, verificationContext } = useRobotRecentVerification(
    requiresMfa,
    '订单机器人配置涉及外部数据库与群推送，请输入当前管理员密码以继续。',
  )
  const [items, setItems] = useState<XpOrderBot[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<XpOrderBot | null>(null)
  const [saving, setSaving] = useState(false)
  const [step, setStep] = useState(0)
  const [connecting, setConnecting] = useState(false)
  const [form] = Form.useForm<FormValues>()
  const sourceType = Form.useWatch('source_type', form) ?? 'internal'
  const isExternal = sourceType === 'external'

  const [schools, setSchools] = useState<XpRobotSchoolOption[]>([])
  const [devices, setDevices] = useState<XpRobotDevice[]>([])
  const [accounts, setAccounts] = useState<XpRobotAccount[]>([])
  const [groups, setGroups] = useState<XpRobotGroup[]>([])
  const [scopePlatforms, setScopePlatforms] = useState<XpOrderBotScopeOption[]>([])
  const [scopeAgents, setScopeAgents] = useState<XpOrderBotScopeOption[]>([])
  const [scopeStores, setScopeStores] = useState<XpOrderBotScopeOption[]>([])
  const [scopeLoading, setScopeLoading] = useState(false)
  const [internalStores, setInternalStores] = useState<Array<{ value: string; label: string }>>([])
  const [internalStoresLoading, setInternalStoresLoading] = useState(false)
  const templateRef = useRef<TextAreaRef>(null)
  const platformUniacid = Form.useWatch('platform_uniacid', form)
  const agentId = Form.useWatch('agent_id', form)
  const internalCampusId = Form.useWatch('campus_id', form)

  const [testBot, setTestBot] = useState<XpOrderBot | null>(null)
  const [testGroupId, setTestGroupId] = useState<string>()
  const [testing, setTesting] = useState(false)
  const [duplicateSource, setDuplicateSource] = useState<XpOrderBot | null>(null)
  const [duplicateName, setDuplicateName] = useState('')
  const [duplicating, setDuplicating] = useState(false)
  const [logBot, setLogBot] = useState<XpOrderBot | null>(null)
  const [logRows, setLogRows] = useState<XpRobotMessage[]>([])
  const [logLoading, setLogLoading] = useState(false)
  const [logRefreshing, setLogRefreshing] = useState<string>()
  const [storeBot, setStoreBot] = useState<XpOrderBot | null>(null)
  const [storeNames, setStoreNames] = useState<Record<number, string>>({})
  const [storeLoading, setStoreLoading] = useState(false)

  const steps = useMemo(
    () => (isExternal
      ? [
          { title: '基本信息', key: 'basic' },
          { title: '数据连接', key: 'connection' },
          { title: '店铺范围', key: 'scope' },
          { title: '推送配置', key: 'push' },
          { title: '同步设置', key: 'sync' },
        ]
      : [
          { title: '基本信息', key: 'basic' },
          { title: '学校与门店', key: 'scope_internal' },
          { title: '推送配置', key: 'push' },
        ]),
    [isExternal],
  )
  const currentKey = steps[Math.min(step, steps.length - 1)]?.key ?? 'basic'

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listXpOrderBots({ name: keyword })
      setItems(result.items)
    } catch (error) {
      message.error((error as Error).message || '加载订单机器人失败')
    } finally {
      setLoading(false)
    }
  }, [keyword])

  useEffect(() => {
    void load()
  }, [load])

  useEffect(() => {
    void listXpRobotForwardFilterOptions().then((result) => setSchools(result.schools)).catch(() => undefined)
    void listXpRobotDevices('enabled').then((result) => setDevices(result.items)).catch(() => undefined)
  }, [])

  // 切换订单来源后步骤数变化，回到合理位置
  useEffect(() => {
    setStep((current) => Math.min(current, steps.length - 1))
  }, [steps.length])

  // 进入「店铺范围」步骤时，按已选平台/代理加载级联选项
  useEffect(() => {
    if (!modalOpen || !isExternal || currentKey !== 'scope') return
    const platform = form.getFieldValue('platform_uniacid') as number | undefined
    const agent = form.getFieldValue('agent_id') as number | undefined
    void loadScopePlatforms()
    if (platform) void loadScopeAgents(platform)
    if (platform && agent) void loadScopeStores(platform, agent)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [modalOpen, isExternal, currentKey])

  // 本系统门店范围：按所选学校加载平台内门店
  useEffect(() => {
    if (!modalOpen || currentKey !== 'scope_internal' || !internalCampusId) {
      setInternalStores([])
      return
    }
    let cancelled = false
    setInternalStoresLoading(true)
    void listAdminStores({ campus_id: internalCampusId, status: 'active', page_size: 50 })
      .then((result) => {
        if (!cancelled) setInternalStores(result.items.map((store) => ({ value: store.id, label: store.name })))
      })
      .catch(() => {
        if (!cancelled) message.error('加载本系统门店失败，请稍后重试')
      })
      .finally(() => {
        if (!cancelled) setInternalStoresLoading(false)
      })

    return () => { cancelled = true }
  }, [modalOpen, currentKey, internalCampusId])

  const loadAccounts = async (deviceId: string) => {
    setAccounts([])
    setGroups([])
    if (!deviceId) return
    try {
      const result = await listXpRobotAccounts(deviceId)
      setAccounts(result.items)
    } catch {
      message.error('加载机器人账号失败')
    }
  }

  const loadGroups = async (deviceId: string, wxid: string) => {
    setGroups([])
    if (!deviceId || !wxid) return
    try {
      const result = await listXpRobotGroups(deviceId, wxid)
      setGroups(result.items)
    } catch {
      message.error('加载群列表失败')
    }
  }

  const currentConnection = () => {
    const values = form.getFieldsValue(['driver', 'host', 'port', 'database', 'username', 'password'])
    return {
      driver: values.driver ?? 'mysql',
      host: values.host ?? '',
      port: values.port ?? 3306,
      database: values.database ?? '',
      username: values.username ?? '',
      password: values.password ?? '',
    }
  }

  const loadScopePlatforms = async () => {
    setScopeLoading(true)
    try {
      const result = await listXpOrderBotScopeOptions({ bot_id: editing?.id, external: currentConnection(), level: 'platform' })
      setScopePlatforms(result.items)
    } catch (error) {
      message.error((error as Error).message || '加载平台列表失败')
    } finally {
      setScopeLoading(false)
    }
  }

  const loadScopeAgents = async (uniacid: number) => {
    try {
      const result = await listXpOrderBotScopeOptions({ bot_id: editing?.id, external: currentConnection(), level: 'agent', uniacid })
      setScopeAgents(result.items)
    } catch {
      message.error('加载代理区域失败')
    }
  }

  const loadScopeStores = async (uniacid: number, agent: number) => {
    try {
      const result = await listXpOrderBotScopeOptions({ bot_id: editing?.id, external: currentConnection(), level: 'store', uniacid, agent_id: agent })
      setScopeStores(result.items)
    } catch {
      message.error('加载门店列表失败')
    }
  }

  const handlePlatformChange = (value?: number) => {
    form.setFieldValue('agent_id', undefined)
    form.setFieldValue('store_ids', undefined)
    setScopeAgents([])
    setScopeStores([])
    if (value) void loadScopeAgents(value)
  }

  const handleAgentChange = (value?: number) => {
    form.setFieldValue('store_ids', undefined)
    setScopeStores([])
    if (value) void loadScopeStores(form.getFieldValue('platform_uniacid'), value)
  }

  // 切换订单来源时同步默认模板与范围字段，避免沿用另一套变量导致空参数
  const handleSourceTypeChange = (value: XpOrderBotSourceType) => {
    const current = (form.getFieldValue('template') as string | undefined) ?? ''
    if (current === '' || current === DEFAULT_TEMPLATE || current === INTERNAL_DEFAULT_TEMPLATE) {
      form.setFieldValue('template', value === 'external' ? DEFAULT_TEMPLATE : INTERNAL_DEFAULT_TEMPLATE)
    }
    if (value === 'external') {
      form.setFieldValue('internal_store_ids', [])
    } else {
      form.setFieldValue('platform_uniacid', undefined)
      form.setFieldValue('agent_id', undefined)
      form.setFieldValue('store_ids', undefined)
      setScopeAgents([])
      setScopeStores([])
    }
  }

  const insertTemplateVariable = (variable: string) => {
    const currentValue = (form.getFieldValue('template') as string | undefined) ?? ''
    const textarea = templateRef.current?.resizableTextArea?.textArea
    const start = textarea?.selectionStart ?? currentValue.length
    const end = textarea?.selectionEnd ?? start
    const nextValue = `${currentValue.slice(0, start)}${variable}${currentValue.slice(end)}`
    form.setFieldValue('template', nextValue)
    requestAnimationFrame(() => {
      textarea?.focus()
      textarea?.setSelectionRange(start + variable.length, start + variable.length)
    })
  }

  const openCreate = () => {
    setEditing(null)
    setStep(0)
    form.resetFields()
    form.setFieldsValue({
      enabled: false,
      source_type: 'internal',
      driver: 'mysql',
      port: 3306,
      template: INTERNAL_DEFAULT_TEMPLATE,
      amount_unit: 'yuan',
      external_query: DEFAULT_QUERY,
      external_table: 'dx_tiny_wmall_order',
      start_from: 'latest',
      sync_mode: 'incremental',
      sync_interval_seconds: 60,
      group_ids: [],
      platform_uniacid: undefined,
      agent_id: undefined,
      store_ids: undefined,
      internal_store_ids: [],
    })
    setAccounts([])
    setGroups([])
    setScopePlatforms([])
    setScopeAgents([])
    setScopeStores([])
    setModalOpen(true)
  }

  const openEdit = (bot: XpOrderBot) => {
    const target = bot.robot_targets[0]
    setEditing(bot)
    setStep(0)
    form.resetFields()
    form.setFieldsValue({
      name: bot.name,
      description: bot.description ?? undefined,
      enabled: bot.enabled,
      campus_id: bot.campus_id ?? undefined,
      source_type: bot.source_type,
      device_id: target?.device_id,
      wxid: target?.wxid,
      group_ids: (target?.groups ?? []).map((group) => group.group_id),
      template: bot.template_config.template || (bot.source_type === 'external' ? DEFAULT_TEMPLATE : INTERNAL_DEFAULT_TEMPLATE),
      footer: bot.template_config.footer ?? undefined,
      amount_unit: bot.template_config.amount_unit ?? 'yuan',
      driver: bot.external.driver,
      host: bot.external.host,
      port: bot.external.port,
      database: bot.external.database,
      username: bot.external.username,
      password: '',
      external_query: bot.external.query ?? DEFAULT_QUERY,
      external_table: bot.external.table ?? undefined,
      start_from: 'latest',
      sync_mode: bot.sync_mode,
      sync_interval_seconds: bot.sync_interval_seconds,
      platform_uniacid: bot.external.scope?.uniacid ?? undefined,
      agent_id: bot.external.scope?.agent_id ?? undefined,
      store_ids: bot.external.scope?.store_ids ?? (bot.external.scope?.store_id ? [bot.external.scope.store_id] : undefined),
      internal_store_ids: bot.internal_stores?.map((store) => store.id) ?? [],
    })
    setAccounts([])
    setGroups([])
    setScopeAgents([])
    setScopeStores([])
    if (target?.device_id) void loadAccounts(target.device_id)
    if (target?.device_id && target?.wxid) void loadGroups(target.device_id, target.wxid)
    setModalOpen(true)
  }

  const buildInput = (values: FormValues): XpOrderBotInput => {
    const targetGroups = (values.group_ids ?? []).map((groupId) => {
      const found = groups.find((group) => group.group_id === groupId)
      return { group_id: groupId, group_name: found?.name ?? found?.group_name ?? null }
    })
    const device = devices.find((item) => item.device_id === values.device_id)
    const account = accounts.find((item) => item.wxid === values.wxid)

    return {
      name: values.name,
      description: values.description ?? null,
      enabled: values.enabled,
      campus_id: values.campus_id ?? null,
      source_type: values.source_type,
      robot_targets: [{
        device_id: values.device_id,
        device_name: device?.description || device?.device_id || null,
        wxid: values.wxid,
        account_name: account?.nickname ?? null,
        groups: targetGroups,
      }],
      template_config: { template: values.template, footer: values.footer ?? null, amount_unit: values.amount_unit },
      external: isExternal
        ? {
            driver: values.driver,
            host: values.host ?? '',
            port: values.port ?? 3306,
            database: values.database ?? '',
            username: values.username ?? '',
            password: values.password ?? '',
            query: values.external_query ?? '',
          }
        : null,
      external_query: isExternal ? (values.external_query ?? '') : null,
      external_table: isExternal ? (values.external_table ?? null) : null,
      external_scope: isExternal
        ? {
            uniacid: values.platform_uniacid ?? null,
            agent_id: values.agent_id ?? null,
            store_ids: values.store_ids ?? [],
          }
        : null,
      internal_scope: isExternal ? null : { store_ids: values.internal_store_ids ?? [] },
      sync_mode: isExternal ? values.sync_mode : undefined,
      sync_interval_seconds: isExternal ? values.sync_interval_seconds : undefined,
      start_from: isExternal ? values.start_from : undefined,
    }
  }

  const submit = async () => {
    const required: (keyof FormValues)[] = ['name', 'device_id', 'wxid', 'group_ids', 'template']
    if (isExternal) {
      required.push('host', 'database', 'username', 'external_query', 'platform_uniacid', 'agent_id', 'store_ids')
    }
    await form.validateFields(required)
    const values = form.getFieldsValue(true) as FormValues
    const input = buildInput(values)

    setSaving(true)
    try {
      const saved = editing
        ? await runWrite(() => updateXpOrderBot(editing.id, input), '保存失败，请稍后重试。')
        : await runWrite(() => createXpOrderBot(input), '创建失败，请稍后重试。')
      if (!saved) return
      message.success(editing ? '订单机器人已保存' : '订单机器人已创建')
      setModalOpen(false)
      await load()
    } finally {
      setSaving(false)
    }
  }

  const handleTestConnection = async () => {
    const values = await form.validateFields(['driver', 'host', 'port', 'database', 'username'])
    setConnecting(true)
    try {
      const result = await runWrite(() => testXpOrderBotConnection({
        bot_id: editing?.id,
        external: {
          driver: values.driver ?? 'mysql',
          host: values.host ?? '',
          port: values.port ?? 3306,
          database: values.database ?? '',
          username: values.username ?? '',
          password: form.getFieldValue('password') ?? '',
        },
      }), '连接测试失败，请稍后重试。')
      if (!result) return
      if (result.ok) {
        message.success(`连接成功，服务端版本 ${result.server_version ?? '未知'}`)
      } else {
        message.error(`连接失败：${result.error ?? '未知错误'}`)
      }
    } finally {
      setConnecting(false)
    }
  }

  const nextStep = async () => {
    const fieldsByKey: Record<string, (keyof FormValues)[]> = {
      basic: ['name'],
      connection: ['driver', 'host', 'port', 'database', 'username'],
      push: ['device_id', 'wxid', 'group_ids', 'template'],
      scope: ['platform_uniacid', 'agent_id', 'store_ids'],
      scope_internal: [],
      sync: [],
    }
    const fields = fieldsByKey[currentKey] ?? []
    if (fields.length > 0) {
      await form.validateFields(fields)
    }
    setStep((current) => Math.min(current + 1, steps.length - 1))
  }

  const toggle = async (bot: XpOrderBot, enabled: boolean) => {
    const updated = await runWrite(() => updateXpOrderBotStatus(bot.id, enabled), '状态调整失败，请稍后重试。')
    if (!updated) return
    message.success(enabled ? '已启用' : '已停用')
    await load()
  }

  const remove = async (bot: XpOrderBot) => {
    const result = await runWrite(() => deleteXpOrderBot(bot.id), '删除失败，请稍后重试。')
    if (!result) return
    message.success('已删除')
    await load()
  }

  const openTest = (bot: XpOrderBot) => {
    setTestBot(bot)
    setTestGroupId(bot.robot_targets[0]?.groups?.[0]?.group_id)
    const target = bot.robot_targets[0]
    if (target?.device_id && target.wxid) void loadGroups(target.device_id, target.wxid)
  }

  const loadLogs = async (bot: XpOrderBot) => {
    setLogLoading(true)
    try {
      const result = await listXpOrderBotMessages(bot.id)
      setLogRows(result.items)
    } catch {
      message.error('加载推送记录失败，请稍后重试。')
    } finally {
      setLogLoading(false)
    }
  }

  const openStores = async (bot: XpOrderBot) => {
    setStoreBot(bot)
    setStoreNames({})
    const scope = bot.external.scope
    if (!scope?.uniacid || !scope.agent_id) return
    setStoreLoading(true)
    try {
      const result = await listXpOrderBotScopeOptions({
        bot_id: bot.id,
        external: { ...bot.external, password: '' },
        level: 'store',
        uniacid: scope.uniacid,
        agent_id: scope.agent_id,
      })
      setStoreNames(Object.fromEntries(result.items.map((item) => [item.value, item.label])))
    } catch {
      // 读取门店名称失败时，弹窗内退化为只显示门店 ID
    } finally {
      setStoreLoading(false)
    }
  }

  const openLogs = (bot: XpOrderBot) => {
    setLogBot(bot)
    setLogRows([])
    void loadLogs(bot)
  }

  const refreshLog = async (row: XpRobotMessage) => {
    setLogRefreshing(row.id)
    try {
      await refreshXpRobotMessage(row.id)
      if (logBot) await loadLogs(logBot)
    } catch {
      message.error('刷新投递状态失败，请稍后重试。')
    } finally {
      setLogRefreshing(undefined)
    }
  }

  const openDuplicate = (bot: XpOrderBot) => {
    setDuplicateSource(bot)
    setDuplicateName(`${bot.name} · 副本`.slice(0, 100))
  }

  const submitDuplicate = async () => {
    if (!duplicateSource) return
    setDuplicating(true)
    try {
      const copied = await runWrite(
        () => duplicateXpOrderBot(duplicateSource.id, { name: duplicateName.trim() || undefined }),
        '复制失败，请稍后重试。',
      )
      if (!copied) return
      message.success(`已复制为「${copied.name}」，副本默认停用，请确认推送群后再启用。`)
      setDuplicateSource(null)
      await load()
    } finally {
      setDuplicating(false)
    }
  }

  const sendTest = async () => {
    if (!testBot || !testGroupId) return
    setTesting(true)
    try {
      const result = await runWrite(
        () => testXpOrderBot(testBot.id, { target_id: testBot.robot_targets[0]?.target_id ?? '', group_id: testGroupId }),
        '测试发送失败，请稍后重试。',
      )
      if (!result) return
      message.success('测试消息已提交，请到群里确认')
      setTestBot(null)
    } finally {
      setTesting(false)
    }
  }

  const isLastStep = step >= steps.length - 1

  return (
    <div>
      {verificationContext}
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 12 }}
        message="订单机器人"
        description="本系统订单：支付成功实时推送到群。外部系统订单：按设定间隔读取外部数据库，用 :last_id 增量拉取新订单。每个机器人可绑定一所学校实现按学校分群。"
      />
      <Space style={{ marginBottom: 12 }} wrap>
        <Input.Search placeholder="搜索名称" allowClear style={{ width: 220 }} value={keyword} onChange={(event) => setKeyword(event.target.value)} onSearch={() => void load()} />
        <Button type="primary" onClick={openCreate}>新建订单机器人</Button>
      </Space>
      <Table<XpOrderBot>
        rowKey="id"
        loading={loading}
        dataSource={items}
        pagination={false}
        columns={[
          {
            title: '名称',
            render: (_, row) => (
              <>
                <Typography.Text strong>{row.name}</Typography.Text>
                <Tag color={row.source_type === 'external' ? 'orange' : 'blue'} style={{ marginLeft: 8 }}>
                  {row.source_type === 'external' ? '外部系统' : '本系统'}
                </Tag>
                {row.description ? <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{row.description}</Typography.Text> : null}
              </>
            ),
          },
          { title: '学校', width: 150, render: (_, row) => row.campus_name ?? <Typography.Text type="secondary">全部学校</Typography.Text> },
          {
            title: '同步',
            width: 130,
            render: (_, row) => (row.source_type === 'external'
              ? <><Tag color="blue">{row.sync_mode === 'full' ? '全量' : '增量'}</Tag><Typography.Text type="secondary" style={{ fontSize: 12 }}>每 {row.sync_interval_seconds} 秒</Typography.Text></>
              : <Tag color="green">支付后实时</Tag>),
          },
          { title: '推送群', width: 90, render: (_, row) => row.robot_targets.reduce((total, target) => total + target.groups.length, 0) },
          {
            title: '推送门店',
            width: 100,
            render: (_, row) => {
              if (row.source_type !== 'external') {
                const stores = row.internal_stores ?? []
                if (stores.length === 0) return <Typography.Text type="secondary">全部</Typography.Text>
                return (
                  <Tooltip title={stores.map((store) => store.name).join('、')}>
                    <Tag color="blue">{stores.length}</Tag>
                  </Tooltip>
                )
              }
              const ids = botStoreIds(row)
              if (ids.length === 0) return <Typography.Text type="secondary">全部</Typography.Text>
              return <Button type="link" size="small" style={{ padding: 0 }} onClick={() => void openStores(row)}>{ids.length}</Button>
            },
          },
          { title: '累计推送', width: 100, render: (_, row) => <Button type="link" size="small" style={{ padding: 0 }} onClick={() => openLogs(row)}>{row.dispatched_total}</Button> },
          {
            title: '状态',
            width: 100,
            render: (_, row) => (
              <Tag color={row.enabled ? 'green' : 'default'} style={{ cursor: 'pointer' }} onClick={() => void toggle(row, !row.enabled)}>
                {row.enabled ? '已启用' : '已停用'}
              </Tag>
            ),
          },
          {
            title: '最近同步',
            width: 190,
            render: (_, row) => (
              <>
                <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>
                  {row.source_type === 'external' ? `游标 ${row.last_order_id}` : '实时推送'}
                </Typography.Text>
                <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.last_synced_at ?? '—'}</Typography.Text>
                {row.last_error ? <Typography.Text type="danger" style={{ display: 'block', fontSize: 12 }}>{row.last_error}</Typography.Text> : null}
              </>
            ),
          },
          {
            title: '操作',
            width: 260,
            render: (_, row) => (
              <Space size={4}>
                <Button size="small" onClick={() => openTest(row)}>测试</Button>
                <Button size="small" onClick={() => openDuplicate(row)}>复制</Button>
                <Button size="small" onClick={() => openEdit(row)}>编辑</Button>
                <Popconfirm title="确认删除该订单机器人？" onConfirm={() => void remove(row)}>
                  <Button size="small" danger>删除</Button>
                </Popconfirm>
              </Space>
            ),
          },
        ]}
      />

      <Modal
        title={editing ? '编辑订单机器人' : '新建订单机器人'}
        open={modalOpen}
        width={720}
        onCancel={() => setModalOpen(false)}
        destroyOnClose
        footer={[
          <Button key="cancel" onClick={() => setModalOpen(false)}>取消</Button>,
          step > 0 ? <Button key="prev" onClick={() => setStep((current) => Math.max(0, current - 1))}>上一步</Button> : null,
          isLastStep
            ? <Button key="save" type="primary" loading={saving} onClick={() => void submit().catch(() => undefined)}>{editing ? '保存' : '完成创建'}</Button>
            : <Button key="next" type="primary" onClick={() => void nextStep().catch(() => undefined)}>下一步</Button>,
        ]}
      >
        <Steps size="small" current={step} items={steps} style={{ marginBottom: 20 }} />
        <Form form={form} layout="vertical">
          <div style={{ display: currentKey === 'basic' ? undefined : 'none' }}>
            <>
              <Form.Item name="name" label="配置名称" rules={[{ required: true, message: '请输入配置名称' }]}>
                <Input placeholder="例如：南昌大学订单群" maxLength={191} />
              </Form.Item>
              <Form.Item name="description" label="说明">
                <Input maxLength={500} placeholder="选填，便于识别" />
              </Form.Item>
              <Form.Item name="enabled" label="启用状态">
                <Segmented options={[{ value: true, label: '启用' }, { value: false, label: '禁用' }]} />
              </Form.Item>
              {isExternal ? (
                <Form.Item name="campus_id" label="学校（为空则接收全部学校订单）">
                  <Select allowClear showSearch optionFilterProp="label" placeholder="全部学校" options={schools.map((school) => ({ value: school.id, label: school.name }))} />
                </Form.Item>
              ) : null}
              <Form.Item name="source_type" label="订单来源">
                <Segmented
                  options={[{ value: 'internal', label: '本系统订单' }, { value: 'external', label: '外部系统' }]}
                  onChange={(value: XpOrderBotSourceType) => handleSourceTypeChange(value)}
                />
              </Form.Item>
            </>
          </div>

          <div style={{ display: currentKey === 'connection' ? undefined : 'none' }}>
            <>
              <Alert type="warning" showIcon style={{ marginBottom: 12 }} message="外部数据库只读连接" description="建议使用只读账号。密码加密存储，保存后接口不回显明文。" />
              <Space style={{ display: 'flex' }} size={12}>
                <Form.Item name="driver" label="数据库类型" style={{ width: 150 }}>
                  <Select options={[{ value: 'mysql', label: 'MySQL' }, { value: 'pgsql', label: 'PostgreSQL' }]} />
                </Form.Item>
                <Form.Item name="host" label="数据库地址" rules={[{ required: true, message: '请输入数据库地址' }]} style={{ flex: 1 }}>
                  <Input placeholder="10.0.0.5" />
                </Form.Item>
                <Form.Item name="port" label="端口" style={{ width: 110 }}>
                  <InputNumber min={1} max={65535} style={{ width: '100%' }} />
                </Form.Item>
              </Space>
              <Space style={{ display: 'flex' }} size={12}>
                <Form.Item name="database" label="数据库名" rules={[{ required: true, message: '请输入数据库名' }]} style={{ flex: 1 }}>
                  <Input />
                </Form.Item>
                <Form.Item name="username" label="用户名" rules={[{ required: true, message: '请输入用户名' }]} style={{ flex: 1 }}>
                  <Input />
                </Form.Item>
                <Form.Item name="password" label="密码" style={{ flex: 1 }} extra={editing?.external.password_configured ? '留空则沿用原密码' : undefined}>
                  <Input.Password autoComplete="new-password" />
                </Form.Item>
              </Space>
              <Button onClick={() => void handleTestConnection().catch(() => undefined)} loading={connecting}>测试数据库连接</Button>
            </>
          </div>

          <div style={{ display: currentKey === 'push' ? undefined : 'none' }}>
            <>
              <Form.Item name="device_id" label="机器人设备" rules={[{ required: true, message: '请选择设备' }]}>
                <Select
                  showSearch
                  optionFilterProp="label"
                  placeholder="选择 XP 机器人设备"
                  options={devices.map((device) => ({ value: device.device_id, label: device.description || device.device_id }))}
                  onChange={(value: string) => {
                    form.setFieldValue('wxid', undefined)
                    form.setFieldValue('group_ids', [])
                    void loadAccounts(value)
                  }}
                />
              </Form.Item>
              <Form.Item name="wxid" label="发送账号" rules={[{ required: true, message: '请选择发送账号' }]}>
                <Select
                  showSearch
                  optionFilterProp="label"
                  placeholder="选择机器人账号"
                  options={accounts.map((account) => ({ value: account.wxid, label: account.nickname || account.wxid }))}
                  onChange={(value: string) => {
                    form.setFieldValue('group_ids', [])
                    void loadGroups(form.getFieldValue('device_id'), value)
                  }}
                />
              </Form.Item>
              <Form.Item name="group_ids" label="推送群（可多选）" rules={[{ required: true, message: '请选择至少一个群' }]}>
                <Select
                  mode="multiple"
                  placeholder="选择要推送的微信群"
                  options={groups.map((group) => ({ value: group.group_id, label: group.name ?? group.group_name ?? group.group_id }))}
                />
              </Form.Item>
              <Form.Item label="插入模板变量" extra="变量取自真实订单数据，点击后插入到模板光标位置。">
                <Space wrap>
                  {(isExternal ? orderTemplateVariables : internalTemplateVariables).map((item) => (
                    <Tooltip key={item.variable} title={item.source}>
                      <Button size="small" onClick={() => insertTemplateVariable(item.variable)}>{item.label} {item.variable}</Button>
                    </Tooltip>
                  ))}
                </Space>
              </Form.Item>
              <Form.Item name="template" label="消息模板" rules={[{ required: true, message: '请填写模板' }]}>
                <Input.TextArea ref={templateRef} rows={7} maxLength={2000} />
              </Form.Item>
              <Form.Item name="footer" label="落款（选填）">
                <Input maxLength={300} placeholder="例如：本消息由系统自动发送" />
              </Form.Item>
            </>
          </div>

          <div style={{ display: currentKey === 'scope' ? undefined : 'none' }}>
            <>
              <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12, fontSize: 12 }}>
                按「平台 → 代理区域 → 门店」选择，机器人只推送该门店的订单。
              </Typography.Text>
              <Form.Item name="platform_uniacid" label="所属平台" rules={[{ required: true, message: '请选择平台' }]}>
                <Select
                  loading={scopeLoading}
                  showSearch
                  optionFilterProp="label"
                  placeholder="选择平台"
                  options={scopePlatforms}
                  onChange={(value?: number) => handlePlatformChange(value)}
                  onOpenChange={(open) => { if (open) void loadScopePlatforms() }}
                />
              </Form.Item>
              <Form.Item name="agent_id" label="代理区域" rules={[{ required: true, message: '请选择代理区域' }]}>
                <Select
                  showSearch
                  optionFilterProp="label"
                  disabled={!platformUniacid}
                  placeholder={platformUniacid ? '选择代理区域' : '请先选择平台'}
                  options={scopeAgents}
                  onChange={(value?: number) => handleAgentChange(value)}
                  onOpenChange={(open) => { if (open && platformUniacid) void loadScopeAgents(platformUniacid) }}
                />
              </Form.Item>
              <Form.Item
                name="store_ids"
                label="门店（可多选）"
                extra="可同时选择多个门店，所选门店的订单都会推送到同一批群，方便骑手集中查看和配送。"
                rules={[{ required: true, message: '请至少选择一个门店' }]}
              >
                <Select
                  mode="multiple"
                  showSearch
                  optionFilterProp="label"
                  disabled={!agentId}
                  placeholder={agentId ? '选择门店，可多选' : '请先选择代理区域'}
                  options={scopeStores}
                  onOpenChange={(open) => { if (open && platformUniacid && agentId) void loadScopeStores(platformUniacid, agentId) }}
                />
              </Form.Item>
            </>
          </div>

          <div style={{ display: currentKey === 'scope_internal' ? undefined : 'none' }}>
            <>
              <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12, fontSize: 12 }}>
                按「学校 → 门店」选择本系统订单范围，机器人只推送所选门店的订单。
              </Typography.Text>
              <Form.Item name="campus_id" label="学校（可按需接收全校或指定店铺订单）">
                <Select
                  allowClear
                  showSearch
                  optionFilterProp="label"
                  placeholder="全部学校"
                  options={schools.map((school) => ({ value: school.id, label: school.name }))}
                  onChange={() => form.setFieldValue('internal_store_ids', [])}
                />
              </Form.Item>
              <Form.Item
                name="internal_store_ids"
                label="门店（可多选）"
                extra="不选门店时推送该校全部门店的订单；所选门店的订单都会推送到同一批群，方便骑手集中查看和配送。"
              >
                <Select
                  mode="multiple"
                  showSearch
                  optionFilterProp="label"
                  loading={internalStoresLoading}
                  disabled={!internalCampusId}
                  placeholder={internalCampusId ? '选择门店，可多选' : '请先选择学校'}
                  options={internalStores}
                />
              </Form.Item>
            </>
          </div>

          <div style={{ display: currentKey === 'sync' ? undefined : 'none' }}>
            <>
              <Form.Item name="sync_mode" label="同步模式">
                <Segmented options={[{ value: 'incremental', label: '增量同步' }, { value: 'full', label: '全量同步' }]} />
              </Form.Item>
              <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12, fontSize: 12 }}>
                增量同步只拉取游标之后的新订单；全量同步从最早订单开始扫描，跑完一轮自动转回增量，重复订单不会重复推送。
              </Typography.Text>
              <Form.Item
                name="sync_interval_seconds"
                label="同步间隔"
                extra="可自定义秒数（10–3600）；调度器每 10 秒检查一次，保存后下一轮立即生效，无需重启。"
                rules={[{ required: true, message: '请填写同步间隔' }]}
              >
                <InputNumber min={INTERVAL_MIN_SECONDS} max={INTERVAL_MAX_SECONDS} precision={0} step={10} addonAfter="秒" style={{ width: 220 }} />
              </Form.Item>
              <Form.Item name="amount_unit" label="金额单位" extra="外部库金额字段是「元」就选元，是「分」就选分，选错会导致金额差 100 倍">
                <Segmented options={[{ value: 'yuan', label: '元' }, { value: 'cents', label: '分' }]} />
              </Form.Item>
              <Form.Item name="external_query" label="订单查询语句" rules={[{ required: true, message: '请填写查询语句' }]}>
                <Input.TextArea rows={6} maxLength={5000} />
              </Form.Item>
              <Space style={{ display: 'flex' }} size={12} align="start">
                <Form.Item name="external_table" label="订单表名" extra="用于定位初始游标" style={{ flex: 1 }}>
                  <Input placeholder="dx_tiny_wmall_order" maxLength={191} />
                </Form.Item>
                <Form.Item name="start_from" label="首次同步起点" style={{ width: 240 }}>
                  <Select options={[{ value: 'latest', label: '从最新订单开始（推荐）' }, { value: 'earliest', label: '从最早订单开始' }]} />
                </Form.Item>
              </Space>
              <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>
                查询必须包含 :last_id 占位符并按 id 升序；默认查询里的 :scope_stores 会自动带入所选门店（逗号分隔），实现 SQL 层多门店过滤。可用列别名：id、order_no、serial_sn、amount、status、username、sex、mobile、address、delivery_day、delivery_time、created_at、uniacid、agent_id、platform、agent、store_id、store_name、data、goods_name、goods_spec。
              </Typography.Text>
            </>
          </div>
        </Form>
      </Modal>

      <Modal
        title="测试订单机器人"
        open={testBot !== null}
        confirmLoading={testing}
        onCancel={() => setTestBot(null)}
        onOk={() => void sendTest()}
      >
        <Typography.Paragraph type="secondary">将发送一条样例订单消息到所选群，用于确认机器人配置是否可用。</Typography.Paragraph>
        <Select
          style={{ width: '100%' }}
          value={testGroupId}
          onChange={setTestGroupId}
          placeholder="选择测试群"
          options={(testBot?.robot_targets.flatMap((target) => target.groups) ?? []).map((group) => {
            const fresh = groups.find((item) => item.group_id === group.group_id)
            return {
              value: group.group_id,
              label: fresh?.group_name ?? fresh?.name ?? group.group_name ?? group.group_id,
            }
          })}
        />
      </Modal>

      <Modal
        title="复制订单机器人"
        open={duplicateSource !== null}
        width={520}
        onCancel={() => setDuplicateSource(null)}
        onOk={() => void submitDuplicate()}
        okText="复制"
        cancelText="取消"
        confirmLoading={duplicating}
        destroyOnClose
      >
        <Alert
          showIcon
          type="info"
          message="复制会保留外部数据库连接密码、查询语句、门店范围、消息模板和推送群。"
          description="副本默认停用，并沿用源机器人的同步游标，不会重复推送历史订单；确认推送群后再启用即可。"
          style={{ marginBottom: 16 }}
        />
        <Typography.Text strong>副本名称</Typography.Text>
        <Input
          style={{ marginTop: 8 }}
          maxLength={100}
          showCount
          value={duplicateName}
          onChange={(event) => setDuplicateName(event.target.value)}
          placeholder="输入副本名称"
        />
      </Modal>

      <Modal
        title={storeBot ? `${storeBot.name} · 推送门店` : '推送门店'}
        open={storeBot !== null}
        width={480}
        footer={null}
        onCancel={() => setStoreBot(null)}
        destroyOnClose
      >
        <Table
          size="small"
          rowKey="id"
          loading={storeLoading}
          pagination={false}
          dataSource={storeBot ? botStoreIds(storeBot).map((id) => ({ id, name: storeNames[id] ?? '' })) : []}
          columns={[
            { title: '门店 ID', dataIndex: 'id', width: 120 },
            { title: '门店名称', dataIndex: 'name', render: (value: string) => value || '—' },
          ]}
        />
      </Modal>

      <Drawer
        title={logBot ? `${logBot.name} · 推送记录` : '推送记录'}
        width={960}
        open={logBot !== null}
        onClose={() => setLogBot(null)}
        extra={<Button size="small" loading={logLoading} onClick={() => logBot && void loadLogs(logBot)}>刷新列表</Button>}
      >
        <Table
          size="small"
          rowKey="id"
          loading={logLoading}
          dataSource={logRows}
          scroll={{ x: 900 }}
          pagination={{ pageSize: 20, hideOnSinglePage: true }}
          columns={[
            {
              title: '时间',
              dataIndex: 'created_at',
              width: 150,
              render: (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'),
            },
            { title: '群', width: 150, ellipsis: true, render: (_, row) => row.group_name ?? row.group_id },
            {
              title: '状态',
              width: 110,
              render: (_, row) => (
                <Space direction="vertical" size={0}>
                  <Tag color={messageStatusColor(row.status)}>{row.status || '—'}</Tag>
                  {row.provider_status ? <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.provider_status}</Typography.Text> : null}
                </Space>
              ),
            },
            {
              title: '消息',
              width: 340,
              render: (_, row) => (
                <Typography.Paragraph style={{ margin: 0, whiteSpace: 'pre-wrap' }} ellipsis={{ rows: 3, expandable: true, symbol: '展开' }}>
                  {row.message ?? '—'}
                </Typography.Paragraph>
              ),
            },
            { title: '错误', width: 130, ellipsis: true, render: (_, row) => row.error_message ?? '—' },
            {
              title: '操作',
              width: 70,
              render: (_, row) => (
                <Button type="link" size="small" loading={logRefreshing === row.id} onClick={() => void refreshLog(row)}>
                  刷新
                </Button>
              ),
            },
          ]}
        />
      </Drawer>
    </div>
  )
}