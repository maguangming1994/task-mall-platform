import { useCallback, useEffect, useMemo, useState } from 'react'
import { Alert, Button, Form, Input, InputNumber, Modal, Popconfirm, Segmented, Select, Space, Steps, Table, Tag, Typography, message } from 'antd'
import {
  createXpOrderBot,
  deleteXpOrderBot,
  listXpOrderBots,
  listXpRobotAccounts,
  listXpRobotDevices,
  listXpRobotForwardFilterOptions,
  listXpRobotGroups,
  testXpOrderBot,
  testXpOrderBotConnection,
  updateXpOrderBot,
  updateXpOrderBotStatus,
  type XpOrderBot,
  type XpOrderBotInput,
  type XpOrderBotSourceType,
  type XpRobotAccount,
  type XpRobotDevice,
  type XpRobotGroup,
  type XpRobotSchoolOption,
} from '../../api/admin'

const DEFAULT_TEMPLATE = '【新订单】\n订单号：{order_no}\n金额：{amount}\n商品：{items}\n买家：{buyer}\n学校：{campus}\n时间：{paid_at}\n详情：{link}'
const DEFAULT_QUERY = "SELECT id, order_no, total_amount AS amount, status, buyer_name AS buyer, created_at\nFROM orders\nWHERE id > :last_id AND status = 'paid'\nORDER BY id ASC LIMIT 50"
const INTERVAL_OPTIONS = [60, 300, 600, 900, 1800].map((value) => ({ value, label: value < 60 ? `${value} 秒` : `${value / 60} 分钟` }))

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
  start_from: 'latest' | 'earliest'
  sync_mode: 'incremental' | 'full'
  sync_interval_seconds: number
}

export default function OrderBotPanel() {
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

  const [testBot, setTestBot] = useState<XpOrderBot | null>(null)
  const [testGroupId, setTestGroupId] = useState<string>()
  const [testing, setTesting] = useState(false)

  const steps = useMemo(
    () => (isExternal
      ? [
          { title: '基本信息', key: 'basic' },
          { title: '数据连接', key: 'connection' },
          { title: '推送配置', key: 'push' },
          { title: '同步设置', key: 'sync' },
        ]
      : [
          { title: '基本信息', key: 'basic' },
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

  const openCreate = () => {
    setEditing(null)
    setStep(0)
    form.resetFields()
    form.setFieldsValue({
      enabled: false,
      source_type: 'internal',
      driver: 'mysql',
      port: 3306,
      template: DEFAULT_TEMPLATE,
      amount_unit: 'yuan',
      external_query: DEFAULT_QUERY,
      start_from: 'latest',
      sync_mode: 'incremental',
      sync_interval_seconds: 60,
      group_ids: [],
    })
    setAccounts([])
    setGroups([])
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
      template: bot.template_config.template || DEFAULT_TEMPLATE,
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
    })
    setAccounts([])
    setGroups([])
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
      sync_mode: isExternal ? values.sync_mode : undefined,
      sync_interval_seconds: isExternal ? values.sync_interval_seconds : undefined,
      start_from: isExternal ? values.start_from : undefined,
    }
  }

  const submit = async () => {
    const required: (keyof FormValues)[] = ['name', 'device_id', 'wxid', 'group_ids', 'template']
    if (isExternal) {
      required.push('host', 'database', 'username', 'external_query')
    }
    await form.validateFields(required)
    const values = form.getFieldsValue(true) as FormValues
    const input = buildInput(values)

    setSaving(true)
    try {
      if (editing) {
        await updateXpOrderBot(editing.id, input)
        message.success('订单机器人已保存')
      } else {
        await createXpOrderBot(input)
        message.success('订单机器人已创建')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      message.error((error as Error).message || '保存失败')
    } finally {
      setSaving(false)
    }
  }

  const handleTestConnection = async () => {
    const values = await form.validateFields(['driver', 'host', 'port', 'database', 'username'])
    setConnecting(true)
    try {
      const result = await testXpOrderBotConnection({
        bot_id: editing?.id,
        external: {
          driver: values.driver ?? 'mysql',
          host: values.host ?? '',
          port: values.port ?? 3306,
          database: values.database ?? '',
          username: values.username ?? '',
          password: form.getFieldValue('password') ?? '',
        },
      })
      if (result.ok) {
        message.success(`连接成功，服务端版本 ${result.server_version ?? '未知'}`)
      } else {
        message.error(`连接失败：${result.error ?? '未知错误'}`)
      }
    } catch (error) {
      message.error((error as Error).message || '连接测试失败')
    } finally {
      setConnecting(false)
    }
  }

  const nextStep = async () => {
    const fieldsByKey: Record<string, (keyof FormValues)[]> = {
      basic: ['name'],
      connection: ['driver', 'host', 'port', 'database', 'username'],
      push: ['device_id', 'wxid', 'group_ids', 'template'],
      sync: [],
    }
    const fields = fieldsByKey[currentKey] ?? []
    if (fields.length > 0) {
      await form.validateFields(fields)
    }
    setStep((current) => Math.min(current + 1, steps.length - 1))
  }

  const toggle = async (bot: XpOrderBot, enabled: boolean) => {
    try {
      await updateXpOrderBotStatus(bot.id, enabled)
      message.success(enabled ? '已启用' : '已停用')
      await load()
    } catch (error) {
      message.error((error as Error).message || '操作失败')
    }
  }

  const remove = async (bot: XpOrderBot) => {
    try {
      await deleteXpOrderBot(bot.id)
      message.success('已删除')
      await load()
    } catch (error) {
      message.error((error as Error).message || '删除失败')
    }
  }

  const openTest = (bot: XpOrderBot) => {
    setTestBot(bot)
    setTestGroupId(bot.robot_targets[0]?.groups?.[0]?.group_id)
  }

  const sendTest = async () => {
    if (!testBot || !testGroupId) return
    setTesting(true)
    try {
      await testXpOrderBot(testBot.id, { target_id: testBot.robot_targets[0]?.target_id ?? '', group_id: testGroupId })
      message.success('测试消息已提交，请到群里确认')
      setTestBot(null)
    } catch (error) {
      message.error((error as Error).message || '测试发送失败')
    } finally {
      setTesting(false)
    }
  }

  const isLastStep = step >= steps.length - 1

  return (
    <div>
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
          { title: '累计推送', width: 100, render: (_, row) => row.dispatched_total },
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
            width: 200,
            render: (_, row) => (
              <Space size={4}>
                <Button size="small" onClick={() => openTest(row)}>测试</Button>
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
              <Form.Item name="campus_id" label="学校（为空则接收全部学校订单）">
                <Select allowClear showSearch optionFilterProp="label" placeholder="全部学校" options={schools.map((school) => ({ value: school.id, label: school.name }))} />
              </Form.Item>
              <Form.Item name="source_type" label="订单来源">
                <Segmented options={[{ value: 'internal', label: '本系统订单' }, { value: 'external', label: '外部系统' }]} />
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
              <Form.Item name="template" label="消息模板" rules={[{ required: true, message: '请填写模板' }]}>
                <Input.TextArea rows={7} maxLength={2000} />
              </Form.Item>
              <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12, fontSize: 12 }}>
                可用变量：{'{order_no}'} 订单号、{'{amount}'} 金额、{'{items}'} 商品、{'{buyer}'} 买家、{'{campus}'} 学校、{'{paid_at}'} 时间、{'{status}'} 状态、{'{link}'} 详情链接
              </Typography.Text>
              <Form.Item name="footer" label="落款（选填）">
                <Input maxLength={300} placeholder="例如：本消息由系统自动发送" />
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
              <Form.Item name="sync_interval_seconds" label="同步间隔">
                <Select options={INTERVAL_OPTIONS} />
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
                查询必须包含 :last_id 占位符并按 id 升序。可用列别名：id、order_no、amount、status、buyer、items、created_at。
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
          options={(testBot?.robot_targets.flatMap((target) => target.groups) ?? []).map((group) => ({
            value: group.group_id,
            label: group.group_name ?? group.group_id,
          }))}
        />
      </Modal>
    </div>
  )
}