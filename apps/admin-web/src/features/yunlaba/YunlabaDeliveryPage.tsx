import { BellOutlined, CheckCircleOutlined, CloseCircleOutlined, EyeOutlined, HistoryOutlined, PlusOutlined, RedoOutlined, ReloadOutlined, SendOutlined } from '@ant-design/icons'
import {
  Alert,
  Button,
  Descriptions,
  Drawer,
  Empty,
  Form,
  Input,
  Modal,
  Select,
  Space,
  Switch,
  Table,
  Tabs,
  Tag,
  Timeline,
  Typography,
  message,
} from 'antd'
import type { MessageInstance } from 'antd/es/message/interface'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  authorizeYunlabaCampus,
  batchPushYunlabaDeliveries,
  cancelYunlabaDelivery,
  completeYunlabaDelivery,
  getYunlabaDelivery,
  getYunlabaDeliveryChannels,
  getYunlabaMapping,
  listCampusOptions,
  listYunlabaDeliveries,
  listYunlabaMappings,
  pushYunlabaDelivery,
  recreateYunlabaDelivery,
  replayYunlabaCallback,
  retryYunlabaPushRecord,
  revokeYunlabaMapping,
  saveYunlabaDeliveryChannels,
  updateYunlabaMappingExternalShopId,
  urgeYunlabaDelivery,
  verifyAdminRecent,
  type YunlabaBusinessType,
  type YunlabaCallbackLog,
  type YunlabaDeliveryChannels,
  type YunlabaDelivery,
  type YunlabaDeliveryDetail,
  type YunlabaDeliveryFilters,
  type YunlabaDeliveryItem,
  type YunlabaDeliveryStatus,
  type YunlabaList,
  type YunlabaMappingFilters,
  type YunlabaMappingKind,
  type YunlabaMappingStatus,
  type YunlabaPushAction,
  type YunlabaPushRecordDetail,
  type YunlabaPushStatus,
  type YunlabaStoreMapping,
} from '../../api/admin'
import { PageHead, Pill } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

interface TagMeta {
  label: string
  color: string
}

const mappingStatusMeta = {
  pending: { label: '待授权', color: 'warning' },
  active: { label: '已授权', color: 'success' },
  revoked: { label: '已解绑', color: 'default' },
} satisfies Record<YunlabaMappingStatus, TagMeta>

const mappingKindMeta = {
  store: { label: '门店', color: 'blue' },
  campus: { label: '校区', color: 'purple' },
} satisfies Record<YunlabaMappingKind, TagMeta>

const deliveryStatusMeta = {
  pending: { label: '待推送', color: 'warning' },
  awaiting_confirmation: { label: '待门店确认', color: 'gold' },
  accepted: { label: '已接单', color: 'processing' },
  arrived: { label: '骑手已到店', color: 'cyan' },
  picked_up: { label: '骑手已取货', color: 'geekblue' },
  delivering: { label: '配送中', color: 'blue' },
  delivered: { label: '已送达', color: 'success' },
  cancelled: { label: '已取消', color: 'default' },
  exception: { label: '配送异常', color: 'error' },
  refunded: { label: '已退款', color: 'volcano' },
  timeout: { label: '配送超时', color: 'orange' },
} satisfies Record<YunlabaDeliveryStatus, TagMeta>

const businessTypeMeta = {
  express_pickup: { label: '快递代取', color: 'cyan' },
  store_order: { label: '门店订单', color: 'geekblue' },
} satisfies Record<YunlabaBusinessType, TagMeta>

const pushStatusMeta = {
  pending: { label: '待处理', color: 'default' },
  processing: { label: '推送中', color: 'processing' },
  retrying: { label: '待重试', color: 'warning' },
  succeeded: { label: '推送成功', color: 'success' },
  failed: { label: '推送失败', color: 'error' },
} satisfies Record<YunlabaPushStatus, TagMeta>

const pushActionMeta = {
  create: { label: '创建配送', color: 'blue' },
  urge: { label: '催单', color: 'orange' },
  cancel: { label: '取消配送', color: 'default' },
} satisfies Record<YunlabaPushAction, TagMeta>

const callbackResultMeta: Record<string, TagMeta> = {
  processed: { label: '已处理', color: 'success' },
  duplicate: { label: '重复回调', color: 'default' },
  stale: { label: '过期事件', color: 'default' },
  ignored: { label: '已忽略', color: 'warning' },
  ignored_unknown: { label: '未知状态', color: 'warning' },
  not_found: { label: '未匹配配送单', color: 'warning' },
  rejected: { label: '已拒绝', color: 'error' },
  failed: { label: '处理失败', color: 'error' },
  error_notified: { label: '异常通知', color: 'warning' },
  received: { label: '已接收', color: 'processing' },
}

const timeText = (value: string | null | undefined) => value
  ? new Date(value).toLocaleString('zh-CN', { hour12: false })
  : '—'

const failText = (error: unknown, fallback: string) => error instanceof ApiError ? error.message : fallback
const canManualPush = (delivery: YunlabaDelivery) => ['pending', 'awaiting_confirmation'].includes(delivery.status)
const canUrge = (delivery: YunlabaDelivery) => ['accepted', 'arrived', 'picked_up', 'delivering'].includes(delivery.status)
const canCancel = (delivery: YunlabaDelivery) => !['delivered', 'cancelled', 'refunded', 'timeout'].includes(delivery.status)
const canComplete = (delivery: YunlabaDelivery) => !['delivered', 'cancelled', 'exception', 'refunded', 'timeout'].includes(delivery.status)

function LabelTag<T extends string>({ value, meta }: { value: T; meta: Record<T, TagMeta> }) {
  const current = meta[value] ?? { label: value, color: 'default' }
  return <Tag color={current.color}>{current.label}</Tag>
}

function JsonBlock({ title, value }: { title: string; value: unknown }) {
  return <div style={{ marginTop: 8 }}>
    <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 4, fontSize: 12 }}>{title}（只读 JSON）</Typography.Text>
    <Input.TextArea
      readOnly
      autoSize={{ minRows: 3, maxRows: 12 }}
      value={JSON.stringify(value ?? null, null, 2)}
      style={{ fontFamily: 'monospace', fontSize: 12, background: '#fafafa' }}
    />
  </div>
}

export function YunlabaDeliveryPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [deepLink] = useState(() => {
    const query = window.location.hash.replace(/^#/, '').split('?')[1] ?? ''
    const params = new URLSearchParams(query)
    return { tab: params.get('tab'), deliveryId: params.get('delivery_id') ?? '' }
  })
  const [activeTab, setActiveTab] = useState(deepLink.tab === 'deliveries' || deepLink.deliveryId ? 'deliveries' : 'mappings')
  const canManage = admin?.permissions.includes('yunlaba.manage') ?? false
  const canManageChannels = admin?.permissions.includes('settings.manage') ?? false

  return <div className="xq-page">
    {contextHolder}
    <PageHead title="云喇叭配送" extra={<Pill tone="blue">店铺授权 · 配送推送 · 状态回调</Pill>} />
    <DeliveryChannelsCard canManage={canManageChannels} messageApi={messageApi} />
    <Tabs
      activeKey={activeTab}
      onChange={setActiveTab}
      items={[
        { key: 'mappings', label: '店铺映射', children: <MappingsTab messageApi={messageApi} canManage={canManage} requiresMfa={admin?.requires_mfa ?? false} /> },
        { key: 'deliveries', label: '配送单', children: <DeliveriesTab messageApi={messageApi} canManage={canManage} requiresMfa={admin?.requires_mfa ?? false} initialDeliveryId={deepLink.deliveryId} /> },
      ]}
    />
  </div>
}

function DeliveryChannelsCard({ canManage, messageApi }: { canManage: boolean; messageApi: MessageInstance }) {
  const [data, setData] = useState<YunlabaDeliveryChannels | null>(null)
  const [saving, setSaving] = useState<'express_external_enabled' | 'store_external_enabled' | null>(null)

  useEffect(() => {
    void getYunlabaDeliveryChannels()
      .then(setData)
      .catch((error) => messageApi.error(failText(error, '配送渠道开关加载失败。')))
  }, [messageApi])

  const toggle = async (key: 'express_external_enabled' | 'store_external_enabled', checked: boolean) => {
    if (!data || !canManage || saving !== null) return
    setSaving(key)
    try {
      const next = await saveYunlabaDeliveryChannels({ [key]: checked })
      setData(next)
      messageApi.success('配送渠道已更新')
    } catch (error) {
      messageApi.error(failText(error, '配送渠道更新失败。'))
    } finally {
      setSaving(null)
    }
  }

  if (data === null) return null

  const rows: Array<{ key: 'express_external_enabled' | 'store_external_enabled'; title: string; hint: string }> = [
    { key: 'express_external_enabled', title: '快递代取 / 跑腿', hint: '开启后由云喇叭外部骑手配送；关闭后回到校内跑腿接单。' },
    { key: 'store_external_enabled', title: '商城 / 小店门店配送', hint: '开启后门店配送单推送云喇叭；关闭后不再外推，由门店自行配送。' },
  ]

  return <div style={{ background: '#fff', border: '1px solid #e5e7eb', borderRadius: 12, padding: '16px 20px', marginBottom: 16 }}>
    <Space direction="vertical" size="middle" style={{ width: '100%' }}>
      <Space wrap>
        <Typography.Text strong>配送渠道开关</Typography.Text>
        <Tag color={data.yunlaba_enabled ? 'blue' : 'default'}>{data.yunlaba_enabled ? '云喇叭已启用' : '云喇叭未启用'}</Tag>
        <Typography.Text type="secondary" style={{ fontSize: 12 }}>每个业务可单独选择是否使用云喇叭外部配送</Typography.Text>
      </Space>
      {!data.yunlaba_enabled && <Alert type="warning" showIcon message="云喇叭总开关未启用，以下渠道开关暂不生效。" />}
      {rows.map((row) => (
        <div key={row.key} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 16, borderTop: '1px solid #f1f5f9', paddingTop: 12 }}>
          <div>
            <div style={{ fontWeight: 600, color: '#0f172a' }}>{row.title}</div>
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.hint}</Typography.Text>
          </div>
          <Space>
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>{data[row.key] ? '外部配送' : '内部配送'}</Typography.Text>
            <Switch
              checked={data[row.key]}
              loading={saving === row.key}
              disabled={!canManage || saving !== null}
              onChange={(checked) => void toggle(row.key, checked)}
            />
          </Space>
        </div>
      ))}
      {!canManage && <Typography.Text type="secondary" style={{ fontSize: 12 }}>需要「系统设置」权限才能调整配送渠道。</Typography.Text>}
    </Space>
  </div>
}

function MappingsTab({ messageApi, canManage, requiresMfa }: { messageApi: MessageInstance; canManage: boolean; requiresMfa: boolean }) {
  const [data, setData] = useState<YunlabaList<YunlabaStoreMapping> | null>(null)
  const [keyword, setKeyword] = useState('')
  const [filters, setFilters] = useState<YunlabaMappingFilters>({ page: 1, page_size: 20 })
  const [loading, setLoading] = useState(false)
  const [detailId, setDetailId] = useState<string | null>(null)
  const [detail, setDetail] = useState<YunlabaStoreMapping | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [campusOpen, setCampusOpen] = useState(false)
  const [campuses, setCampuses] = useState<Array<{ id: string; name: string }>>([])
  const [campusLoading, setCampusLoading] = useState(false)
  const [campusSubmitting, setCampusSubmitting] = useState(false)
  const [campusForm] = Form.useForm()
  const [revokeTarget, setRevokeTarget] = useState<YunlabaStoreMapping | null>(null)
  const [revokeSubmitting, setRevokeSubmitting] = useState(false)
  const [revokeForm] = Form.useForm<{ reason: string; current_password: string; mfa_code?: string }>()
  const [shopIdDraft, setShopIdDraft] = useState('')
  const [shopIdSaving, setShopIdSaving] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await listYunlabaMappings(filters))
    } catch (error) {
      messageApi.error(failText(error, '店铺映射加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  useEffect(() => { void load() }, [load])

  const openCampusModal = async () => {
    campusForm.resetFields()
    setCampusOpen(true)
    setCampusLoading(true)
    try {
      const result = await listCampusOptions({ limit: 5000 })
      setCampuses(result.items)
    } catch (error) {
      messageApi.error(failText(error, '校区列表加载失败。'))
    } finally {
      setCampusLoading(false)
    }
  }

  const submitCampus = async (values: { campus_id: string; uuid: string; reason: string; current_password: string; mfa_code?: string }) => {
    setCampusSubmitting(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      await authorizeYunlabaCampus({ campus_id: values.campus_id, uuid: values.uuid.trim(), reason: values.reason.trim() })
      messageApi.success('校区授权成功。')
      setCampusOpen(false)
      campusForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(failText(error, '校区授权失败。'))
    } finally {
      setCampusSubmitting(false)
    }
  }

  const submitRevoke = async (values: { reason: string; current_password: string; mfa_code?: string }) => {
    if (!revokeTarget) return
    setRevokeSubmitting(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      await revokeYunlabaMapping(revokeTarget.id, values.reason.trim())
      messageApi.success('已解除授权，可重新绑定。')
      setRevokeTarget(null)
      revokeForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(failText(error, '解除授权失败。'))
    } finally {
      setRevokeSubmitting(false)
    }
  }

  const submitExternalShopId = async () => {
    if (!detail) return
    const value = shopIdDraft.trim()
    if (!value) {
      messageApi.warning('请输入云喇叭店铺 ID。')
      return
    }
    setShopIdSaving(true)
    try {
      const updated = await updateYunlabaMappingExternalShopId(detail.id, value, '后台校正云喇叭店铺 ID')
      setDetail(updated)
      messageApi.success('外部店铺 ID 已更新，可重新推送订单。')
      await load()
    } catch (error) {
      messageApi.error(failText(error, '外部店铺 ID 更新失败。'))
    } finally {
      setShopIdSaving(false)
    }
  }

  const openDetail = async (record: YunlabaStoreMapping) => {    setDetailId(record.id)
    setDetail(null)
    setShopIdDraft(record.external_shop_id ?? '')
    setDetailLoading(true)
    try {
      const result = await getYunlabaMapping(record.id)
      setDetail(result)
      setShopIdDraft(result.external_shop_id ?? '')
    } catch (error) {
      messageApi.error(failText(error, '店铺映射详情加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const columns: ColumnsType<YunlabaStoreMapping> = [
    { title: '类型', width: 90, render: (_, record) => <LabelTag value={record.kind} meta={mappingKindMeta} /> },
    {
      title: '门店 / 校区', width: 220,
      render: (_, record) => <div>
        <Typography.Text strong>{record.store_name ?? '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.campus_name ?? '—'}</Typography.Text>
      </div>,
    },
    {
      title: '授权账号 / UUID', width: 230,
      render: (_, record) => <div>
        <Typography.Text>{record.source}</Typography.Text>
        <Typography.Text type="secondary" ellipsis style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.uuid ?? '—'}</Typography.Text>
      </div>,
    },
    { title: '外部店铺 ID', dataIndex: 'external_shop_id', width: 180, ellipsis: true, render: (value: string | null) => value ?? '—' },
    { title: '状态', width: 100, render: (_, record) => <LabelTag value={record.status} meta={mappingStatusMeta} /> },
    {
      title: '授权人 / 时间', width: 200,
      render: (_, record) => <div>
        <Typography.Text>{record.authorized_by ?? '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{timeText(record.authorized_at)}</Typography.Text>
      </div>,
    },
    { title: '创建时间', width: 180, render: (_, record) => timeText(record.created_at) },
    {
      title: '操作', width: 170, fixed: 'right',
      render: (_, record) => <Space size={4}>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => void openDetail(record)}>详情</Button>
        {canManage && record.status !== 'revoked' && (
          <Button type="link" danger size="small" onClick={() => { revokeForm.resetFields(); setRevokeTarget(record) }}>解除授权</Button>
        )}
      </Space>,
    },
  ]

  return <>
    <Space wrap style={{ marginBottom: 12 }}>
      <Select<YunlabaMappingStatus>
        allowClear
        placeholder="全部状态"
        style={{ width: 140 }}
        value={filters.status}
        onChange={(status) => setFilters((current) => ({ ...current, status, page: 1 }))}
        options={Object.entries(mappingStatusMeta).map(([value, item]) => ({ value, label: item.label }))}
      />
      <Select<YunlabaMappingKind>
        allowClear
        placeholder="全部类型"
        style={{ width: 130 }}
        value={filters.kind}
        onChange={(kind) => setFilters((current) => ({ ...current, kind, page: 1 }))}
        options={Object.entries(mappingKindMeta).map(([value, item]) => ({ value, label: item.label }))}
      />
      <Input.Search
        allowClear
        placeholder="门店 / UUID / 外部店铺 ID"
        style={{ width: 280 }}
        value={keyword}
        onChange={(event) => setKeyword(event.target.value)}
        onSearch={(value) => setFilters((current) => ({ ...current, keyword: value.trim(), page: 1 }))}
      />
      <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      <Button onClick={() => { setKeyword(''); setFilters({ page: 1, page_size: 20 }) }}>重置</Button>
      {canManage && <Button type="primary" icon={<PlusOutlined />} onClick={() => void openCampusModal()}>授权校区</Button>}
    </Space>
    <Table
      rowKey="id"
      size="small"
      loading={loading}
      columns={columns}
      dataSource={data?.items ?? []}
      scroll={{ x: 1360 }}
      pagination={{
        current: data?.pagination.page ?? filters.page,
        pageSize: data?.pagination.page_size ?? filters.page_size,
        total: data?.pagination.total ?? 0,
        showSizeChanger: true,
        pageSizeOptions: [10, 20, 50],
        showTotal: (total) => `共 ${total} 条映射`,
        onChange: (page, pageSize) => setFilters((current) => ({ ...current, page, page_size: pageSize })),
      }}
    />

    <Drawer
      open={detailId !== null}
      width={680}
      title={detail?.store_name ? `店铺映射 · ${detail.store_name}` : '店铺映射详情'}
      loading={detailLoading}
      onClose={() => { setDetailId(null); setDetail(null) }}
    >
      {detail ? <Space direction="vertical" size={16} style={{ width: '100%' }}>
        <Descriptions
          column={1}
          size="small"
          bordered
          items={[
            { key: 'id', label: '映射 ID', children: <Typography.Text copyable>{detail.id}</Typography.Text> },
            { key: 'kind', label: '映射类型', children: <LabelTag value={detail.kind} meta={mappingKindMeta} /> },
            { key: 'store', label: '门店', children: detail.store_name ?? '—' },
            { key: 'campus', label: '校区', children: detail.campus_name ?? '—' },
            { key: 'source', label: '开发者账号', children: detail.source },
            { key: 'uuid', label: 'UUID', children: detail.uuid ?? '—' },
            { key: 'external', label: '外部店铺 ID', children: detail.external_shop_id ?? '—' },
            { key: 'status', label: '状态', children: <LabelTag value={detail.status} meta={mappingStatusMeta} /> },
            { key: 'authorized_by', label: '授权人', children: detail.authorized_by ?? '—' },
            { key: 'authorized_at', label: '授权时间', children: timeText(detail.authorized_at) },
            { key: 'last_sync', label: '资料同步', children: detail.last_sync ? <Space size={4}><Tag color={detail.last_sync.ok ? 'success' : 'error'}>{detail.last_sync.ok ? '成功' : '失败'}</Tag><Typography.Text type="secondary">{timeText(detail.last_sync.at)}</Typography.Text>{detail.last_sync.error ? <Typography.Text type="danger">{detail.last_sync.error}</Typography.Text> : null}</Space> : '暂无同步记录' },
            { key: 'created_at', label: '创建时间', children: timeText(detail.created_at) },
          ]}
        />
        {canManage && (
          <Space.Compact style={{ width: '100%' }}>
            <Input
              addonBefore="云喇叭店铺 ID"
              value={shopIdDraft}
              onChange={(event) => setShopIdDraft(event.target.value)}
              placeholder="云喇叭商家端店铺列表中的编号，例如 633768"
            />
            <Button type="primary" loading={shopIdSaving} onClick={() => void submitExternalShopId()}>保存</Button>
          </Space.Compact>
        )}
        <div>
          <Typography.Title level={5}>授权过程</Typography.Title>
          <JsonBlock title="授权记录" value={detail.authorization} />
        </div>
      </Space> : null}
    </Drawer>

    <Modal
      title="授权校区虚拟店"
      open={campusOpen}
      confirmLoading={campusSubmitting}
      onCancel={() => setCampusOpen(false)}
      onOk={() => void campusForm.submit()}
      width={520}
    >
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="校区虚拟店用于快递代取订单的云喇叭配送。授权后，该校区的新快递代取订单将自动推送给云喇叭。"
      />
      <Form
        form={campusForm}
        layout="vertical"
        onFinish={(values) => void submitCampus(values)}
        disabled={campusLoading}
      >
        <Form.Item name="campus_id" label="选择校区" rules={[{ required: true, message: '请选择校区' }]}>
          <Select
            showSearch
            optionFilterProp="label"
            placeholder={campusLoading ? '加载校区中…' : '请选择需要授权的校区'}
            loading={campusLoading}
            options={campuses.map((c) => ({ value: c.id, label: c.name }))}
          />
        </Form.Item>
        <Form.Item name="uuid" label="云喇叭店铺 ID" rules={[{ required: true, message: '请输入云喇叭侧的店铺 ID' }]}>
          <Input placeholder="云喇叭平台分配的校区虚拟店 shopId" />
        </Form.Item>
        <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 4, message: '请填写操作原因（至少 4 个字）' }]}>
          <Input.TextArea rows={2} placeholder="例如：开通 2026 春季学期快递代取云喇叭配送" />
        </Form.Item>
        <Form.Item name="current_password" label="当前密码" rules={[{ required: true, message: '请输入当前登录密码以二次确认' }]}>
          <Input.Password placeholder="当前管理员密码" />
        </Form.Item>
        {requiresMfa && (
          <Form.Item name="mfa_code" label="MFA 动态码" rules={[{ required: true, message: '请输入 MFA 动态码' }]}>
            <Input placeholder="6 位动态码" maxLength={6} />
          </Form.Item>
        )}
      </Form>
    </Modal>

    <Modal
      open={revokeTarget !== null}
      title={revokeTarget?.store_name ? `解除授权 · ${revokeTarget.store_name}` : '解除云喇叭授权'}
      confirmLoading={revokeSubmitting}
      onCancel={() => { if (!revokeSubmitting) { setRevokeTarget(null); revokeForm.resetFields() } }}
      onOk={() => void revokeForm.submit()}
      width={520}
    >
      <Alert
        type="warning"
        showIcon
        style={{ marginBottom: 16 }}
        message="解除后该门店将无法再向云喇叭推单，需要重新走云喇叭授权流程。"
      />
      <Form
        form={revokeForm}
        layout="vertical"
        onFinish={(values) => void submitRevoke(values)}
      >
        <Form.Item name="reason" label="解除原因" rules={[{ required: true, min: 4, message: '请填写解除原因（至少 4 个字）' }]}>
          <Input.TextArea rows={2} placeholder="例如：云喇叭商家端已删除授权，本地同步解绑" />
        </Form.Item>
        <Form.Item name="current_password" label="当前密码" rules={[{ required: true, message: '请输入当前登录密码以二次确认' }]}>
          <Input.Password placeholder="当前管理员密码" />
        </Form.Item>
        {requiresMfa && (
          <Form.Item name="mfa_code" label="MFA 动态码" rules={[{ required: true, message: '请输入 MFA 动态码' }]}>
            <Input placeholder="6 位动态码" maxLength={6} />
          </Form.Item>
        )}
      </Form>
    </Modal>
  </>
}

type WriteTarget =
  | { kind: 'push'; deliveryId: string; orderLabel: string }
  | { kind: 'batch_push'; deliveryIds: string[]; orderLabel: string }
  | { kind: 'cancel'; deliveryId: string; orderLabel: string }
  | { kind: 'urge'; deliveryId: string; orderLabel: string }
  | { kind: 'complete'; deliveryId: string; orderLabel: string }
  | { kind: 'replay'; deliveryId: string; orderLabel: string }
  | { kind: 'recreate'; deliveryId: string; orderLabel: string }
  | { kind: 'retry'; recordId: number; deliveryId: string; orderLabel: string }

const writeActionMeta: Record<WriteTarget['kind'], { title: string; okText: string; alert: string; success: string; fail: string }> = {
  push: {
    title: '人工推送',
    okText: '验证并推送',
    alert: '将按配送单当前状态提交创建推送，操作会写入审计日志。',
    success: '已受理人工推送。',
    fail: '人工推送失败。',
  },
  batch_push: {
    title: '批量人工推送',
    okText: '验证并批量推送',
    alert: '将为选中的订单逐单提交人工推送，操作会逐单写入审计日志。',
    success: '已受理批量人工推送。',
    fail: '批量人工推送失败。',
  },
  cancel: {
    title: '人工撤单',
    okText: '验证并撤单',
    alert: '将向云喇叭下发撤单指令，操作会写入审计日志。',
    success: '已受理人工撤单。',
    fail: '人工撤单失败。',
  },
  urge: {
    title: '人工催单',
    okText: '验证并催单',
    alert: '将向云喇叭下发催单指令，同一次冷却窗口内只生效一次。',
    success: '已受理人工催单。',
    fail: '人工催单失败。',
  },
  complete: {
    title: '标记送达',
    okText: '验证并标记送达',
    alert: '将人工把配送单标记为已送达，并同步门店履约或快递代取订单状态；仅用于回调丢失等异常场景。',
    success: '已标记送达。',
    fail: '标记送达失败。',
  },
  replay: {
    title: '重放最近回调',
    okText: '验证并重放',
    alert: '将重新处理该配送单最近一次回调报文，用于修复回调处理失败或状态未更新的问题。',
    success: '已重放最近一次回调。',
    fail: '回调重放失败。',
  },
  recreate: {
    title: '重建推送（生成新云喇叭单）',
    okText: '验证并重建推送',
    alert: '将生成一个新的云喇叭订单号并重新下单，配送单状态会重置为待推送，旧单号会保留在配送单历史里。用于已完成订单联调或重复单号导致商家端不可见的场景。',
    success: '已生成新的云喇叭订单号并重新推送。',
    fail: '重建推送失败。',
  },
  retry: {
    title: '失败重试',
    okText: '验证并重试',
    alert: '将重新加入失败推送的队列，操作会写入审计日志。',
    success: '已重新加入推送队列。',
    fail: '失败重试提交失败。',
  },
}

interface WriteFormValues {
  reason: string
  current_password: string
  mfa_code?: string
}

function DeliveriesTab({ messageApi, canManage, requiresMfa, initialDeliveryId }: { messageApi: MessageInstance; canManage: boolean; requiresMfa: boolean; initialDeliveryId?: string }) {
  const [data, setData] = useState<YunlabaList<YunlabaDelivery> | null>(null)
  const [keyword, setKeyword] = useState('')
  const [filters, setFilters] = useState<YunlabaDeliveryFilters>({ page: 1, page_size: 20 })
  const [loading, setLoading] = useState(false)
  const [detailId, setDetailId] = useState<string | null>(null)
  const [detail, setDetail] = useState<YunlabaDeliveryDetail | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [writeTarget, setWriteTarget] = useState<WriteTarget | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [selectedIds, setSelectedIds] = useState<string[]>([])
  const [form] = Form.useForm<WriteFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    setSelectedIds([])
    try {
      setData(await listYunlabaDeliveries(filters))
    } catch (error) {
      messageApi.error(failText(error, '云喇叭配送单加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  const loadDetail = useCallback(async (publicId: string) => {
    setDetailLoading(true)
    try {
      setDetail(await getYunlabaDelivery(publicId))
    } catch (error) {
      setDetail(null)
      messageApi.error(failText(error, '配送详情加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    if (!initialDeliveryId) return
    setDetailId(initialDeliveryId)
    setDetail(null)
    void loadDetail(initialDeliveryId)
  }, [initialDeliveryId, loadDetail])

  const openDetail = (record: YunlabaDelivery) => {
    setDetailId(record.id)
    setDetail(null)
    void loadDetail(record.id)
  }

  const openWrite = (target: WriteTarget) => {
    form.resetFields()
    setWriteTarget(target)
  }

  const closeWrite = () => {
    if (submitting) return
    setWriteTarget(null)
    form.resetFields()
  }

  const submitWrite = async (values: WriteFormValues) => {
    if (!writeTarget) return
    const meta = writeActionMeta[writeTarget.kind]
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      const reason = values.reason.trim()
      if (writeTarget.kind === 'batch_push') {
        const result = await batchPushYunlabaDeliveries(writeTarget.deliveryIds, reason)
        if (result.failed > 0) {
          messageApi.warning(`批量推送完成：成功 ${result.succeeded} 单，失败 ${result.failed} 单。`)
        } else {
          messageApi.success(`批量推送完成：成功 ${result.succeeded} 单。`)
        }
      } else {
        if (writeTarget.kind === 'push') await pushYunlabaDelivery(writeTarget.deliveryId, reason)
        else if (writeTarget.kind === 'cancel') await cancelYunlabaDelivery(writeTarget.deliveryId, reason)
        else if (writeTarget.kind === 'urge') await urgeYunlabaDelivery(writeTarget.deliveryId, reason)
        else if (writeTarget.kind === 'complete') await completeYunlabaDelivery(writeTarget.deliveryId, reason)
        else if (writeTarget.kind === 'replay') await replayYunlabaCallback(writeTarget.deliveryId, reason)
        else if (writeTarget.kind === 'recreate') await recreateYunlabaDelivery(writeTarget.deliveryId, reason)
        else await retryYunlabaPushRecord(writeTarget.recordId, reason)
        messageApi.success(meta.success)
      }
      setWriteTarget(null)
      form.resetFields()
      await load()
      if (detailId) await loadDetail(detailId)
    } catch (error) {
      messageApi.error(failText(error, meta.fail))
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<YunlabaDelivery> = [
    {
      title: '业务订单 / 配送单', width: 240,
      render: (_, record) => <div>
        <Typography.Text strong>{record.order_no ?? '—'}</Typography.Text>
        <Typography.Text type="secondary" copyable={{ text: record.id }} style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.id}</Typography.Text>
      </div>,
    },
    { title: '业务', width: 110, render: (_, record) => <LabelTag value={record.business_type} meta={businessTypeMeta} /> },
    { title: '配送状态', width: 120, render: (_, record) => <LabelTag value={record.status} meta={deliveryStatusMeta} /> },
    {
      title: '门店 / 校区', width: 200,
      render: (_, record) => <div>
        <Typography.Text>{record.store?.name ?? '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.campus?.name ?? '—'}</Typography.Text>
      </div>,
    },
    {
      title: '商品 / 收件人', width: 220,
      render: (_, record) => <div>
        <Typography.Text ellipsis style={{ display: 'block' }}>{record.items[0] ? `${record.items[0].name} × ${record.items[0].quantity}${record.items.length > 1 ? ` 等 ${record.items.length} 项` : ''}` : '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{record.receiver.name ?? '—'} {record.receiver.phone ?? ''}</Typography.Text>
      </div>,
    },
    {
      title: '最近推送', width: 150,
      render: (_, record) => record.latest_push ? <Space size={4} direction="vertical">
        <LabelTag value={record.latest_push.status} meta={pushStatusMeta} />
        <Typography.Text type="secondary" style={{ fontSize: 12 }}>第 {record.latest_push.attempts} 次尝试</Typography.Text>
      </Space> : <Typography.Text type="secondary">暂无推送</Typography.Text>,
    },
    {
      title: '骑手 / 最近事件', width: 190,
      render: (_, record) => <div>
        <Typography.Text>{record.rider.name ?? '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 4 }}>{timeText(record.last_event_at)}</Typography.Text>
      </div>,
    },
    { title: '创建时间', width: 180, render: (_, record) => timeText(record.created_at) },
    {
      title: '操作', width: 360, fixed: 'right',
      render: (_, record) => <Space size={0} wrap>
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => openDetail(record)}>详情</Button>
        <Button type="link" size="small" icon={<SendOutlined />} disabled={!canManage || !canManualPush(record)} onClick={() => openWrite({ kind: 'push', deliveryId: record.id, orderLabel: record.order_no ?? record.id })}>人工推送</Button>
        <Button type="link" size="small" icon={<BellOutlined />} disabled={!canManage || !canUrge(record)} onClick={() => openWrite({ kind: 'urge', deliveryId: record.id, orderLabel: record.order_no ?? record.id })}>催单</Button>
        <Button type="link" size="small" danger icon={<CloseCircleOutlined />} disabled={!canManage || !canCancel(record)} onClick={() => openWrite({ kind: 'cancel', deliveryId: record.id, orderLabel: record.order_no ?? record.id })}>撤单</Button>
        <Button type="link" size="small" icon={<CheckCircleOutlined />} disabled={!canManage || !canComplete(record)} onClick={() => openWrite({ kind: 'complete', deliveryId: record.id, orderLabel: record.order_no ?? record.id })}>标记送达</Button>
        {record.latest_push?.status === 'failed' ? <Button type="link" size="small" icon={<RedoOutlined />} disabled={!canManage} onClick={() => openWrite({ kind: 'retry', recordId: record.latest_push!.id, deliveryId: record.id, orderLabel: record.order_no ?? record.id })}>失败重试</Button> : null}
      </Space>,
    },
  ]

  return <>
    <Space wrap style={{ marginBottom: 12 }}>
      <Select<YunlabaDeliveryStatus>
        allowClear
        placeholder="全部配送状态"
        style={{ width: 160 }}
        value={filters.status}
        onChange={(status) => setFilters((current) => ({ ...current, status, page: 1 }))}
        options={Object.entries(deliveryStatusMeta).map(([value, item]) => ({ value, label: item.label }))}
      />
      <Select<YunlabaPushStatus>
        allowClear
        placeholder="全部推送状态"
        style={{ width: 150 }}
        value={filters.push_status}
        onChange={(push_status) => setFilters((current) => ({ ...current, push_status, page: 1 }))}
        options={Object.entries(pushStatusMeta).map(([value, item]) => ({ value, label: item.label }))}
      />
      <Select<YunlabaBusinessType>
        allowClear
        placeholder="全部业务"
        style={{ width: 140 }}
        value={filters.business_type}
        onChange={(business_type) => setFilters((current) => ({ ...current, business_type, page: 1 }))}
        options={Object.entries(businessTypeMeta).map(([value, item]) => ({ value, label: item.label }))}
      />
      <Input.Search
        allowClear
        placeholder="业务订单号 / 外部配送单号"
        style={{ width: 270 }}
        value={keyword}
        onChange={(event) => setKeyword(event.target.value)}
        onSearch={(value) => setFilters((current) => ({ ...current, keyword: value.trim(), page: 1 }))}
      />
      <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      <Button onClick={() => { setKeyword(''); setFilters({ page: 1, page_size: 20 }) }}>重置</Button>
      <Button
        type="primary"
        icon={<SendOutlined />}
        disabled={!canManage || selectedIds.length === 0}
        onClick={() => openWrite({ kind: 'batch_push', deliveryIds: selectedIds, orderLabel: `已选 ${selectedIds.length} 单` })}
      >
        批量人工推送
      </Button>
    </Space>
    <Table
      rowKey="id"
      size="small"
      loading={loading}
      columns={columns}
      dataSource={data?.items ?? []}
      scroll={{ x: 1660 }}
      rowSelection={{
        selectedRowKeys: selectedIds,
        onChange: (keys) => setSelectedIds(keys.map(String)),
        getCheckboxProps: (record) => ({ disabled: !canManage || !canManualPush(record) }),
      }}
      pagination={{
        current: data?.pagination.page ?? filters.page,
        pageSize: data?.pagination.page_size ?? filters.page_size,
        total: data?.pagination.total ?? 0,
        showSizeChanger: true,
        pageSizeOptions: [10, 20, 50],
        showTotal: (total) => `共 ${total} 张配送单`,
        onChange: (page, pageSize) => setFilters((current) => ({ ...current, page, page_size: pageSize })),
      }}
    />

    <Drawer
      open={detailId !== null}
      width={920}
      title={detail ? `配送详情 · ${detail.order_no ?? detail.id}` : '配送详情'}
      loading={detailLoading}
      onClose={() => { setDetailId(null); setDetail(null) }}
      extra={detail ? <Space size={4}>
        <Button size="small" type="primary" icon={<SendOutlined />} disabled={!canManage || !canManualPush(detail)} onClick={() => openWrite({ kind: 'push', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>人工推送</Button>
        <Button size="small" icon={<BellOutlined />} disabled={!canManage || !canUrge(detail)} onClick={() => openWrite({ kind: 'urge', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>催单</Button>
        <Button size="small" danger icon={<CloseCircleOutlined />} disabled={!canManage || !canCancel(detail)} onClick={() => openWrite({ kind: 'cancel', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>撤单</Button>
        <Button size="small" icon={<CheckCircleOutlined />} disabled={!canManage || !canComplete(detail)} onClick={() => openWrite({ kind: 'complete', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>标记送达</Button>
        <Button size="small" icon={<HistoryOutlined />} disabled={!canManage || detail.callback_logs.length === 0} onClick={() => openWrite({ kind: 'replay', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>重放回调</Button>
        <Button size="small" icon={<ReloadOutlined />} disabled={!canManage} onClick={() => openWrite({ kind: 'recreate', deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}>重建推送</Button>
      </Space> : null}
    >
      {detail ? <Space direction="vertical" size={20} style={{ width: '100%' }}>
        <Descriptions
          column={2}
          size="small"
          bordered
          items={[
            { key: 'id', label: '配送单 ID', children: <Typography.Text copyable>{detail.id}</Typography.Text> },
            { key: 'order_no', label: '业务订单号', children: detail.order_no ?? '—' },
            { key: 'external', label: '外部配送单号', children: detail.external_order_no ?? '—' },
            { key: 'business', label: '业务类型', children: <LabelTag value={detail.business_type} meta={businessTypeMeta} /> },
            { key: 'status', label: '配送状态', children: <LabelTag value={detail.status} meta={deliveryStatusMeta} /> },
            { key: 'store', label: '门店 / 校区', children: `${detail.store?.name ?? '—'} / ${detail.campus?.name ?? '—'}` },
            { key: 'mapping', label: '店铺映射', children: detail.mapping ? <Space size={4} wrap><LabelTag value={detail.mapping.status} meta={mappingStatusMeta} /><Typography.Text>{detail.mapping.external_shop_id ?? detail.mapping.id}</Typography.Text></Space> : '—' },
            { key: 'latest_push', label: '最近推送', children: detail.latest_push ? <Space size={4}><LabelTag value={detail.latest_push.status} meta={pushStatusMeta} /><Typography.Text type="secondary">尝试 {detail.latest_push.attempts} 次</Typography.Text></Space> : '—' },
            { key: 'created', label: '创建时间', children: timeText(detail.created_at) },
            { key: 'last_event', label: '最近事件', children: timeText(detail.last_event_at) },
          ]}
        />

        <div>
          <Typography.Title level={5}>商品 / 包裹</Typography.Title>
          <Table<YunlabaDeliveryItem>
            rowKey={(item, index) => item.id ?? `${item.name}-${index ?? 0}`}
            size="small"
            pagination={false}
            dataSource={detail.items}
            columns={[
              { title: '名称', dataIndex: 'name' },
              { title: '规格', dataIndex: 'sku_name', width: 180, render: (value: string | null | undefined) => value ?? '—' },
              { title: '数量', dataIndex: 'quantity', width: 90 },
              { title: '金额', dataIndex: 'amount', width: 120, render: (value: number | undefined) => value === undefined ? '—' : `¥${(value / 100).toFixed(2)}` },
            ]}
          />
        </div>

        <div>
          <Typography.Title level={5}>收件与骑手</Typography.Title>
          <Descriptions
            column={1}
            size="small"
            bordered
            items={[
              { key: 'receiver', label: '收件人', children: `${detail.receiver.name ?? '—'} ${detail.receiver.phone ?? ''}` },
              { key: 'address', label: '收件地址', children: detail.receiver.address || '—' },
              { key: 'rider', label: '骑手', children: `${detail.rider.name ?? '—'} ${detail.rider.phone ?? ''}` },
              { key: 'location', label: '骑手位置', children: detail.rider.latitude && detail.rider.longitude ? `${detail.rider.latitude}, ${detail.rider.longitude}` : '—' },
            ]}
          />
        </div>

        <PushTimeline
          records={detail.push_records}
          canManage={canManage}
          onRetry={(record) => openWrite({ kind: 'retry', recordId: record.id, deliveryId: detail.id, orderLabel: detail.order_no ?? detail.id })}
        />
        <CallbackTimeline logs={detail.callback_logs} />
      </Space> : null}
    </Drawer>

    <Modal
      open={writeTarget !== null}
      title={writeTarget ? `${writeActionMeta[writeTarget.kind].title} · ${writeTarget.orderLabel}` : ''}
      okText={writeTarget ? writeActionMeta[writeTarget.kind].okText : undefined}
      confirmLoading={submitting}
      cancelButtonProps={{ disabled: submitting }}
      maskClosable={!submitting}
      onCancel={closeWrite}
      onOk={() => form.submit()}
      destroyOnHidden
    >
      <Alert
        showIcon
        type="warning"
        message={writeTarget ? writeActionMeta[writeTarget.kind].alert : ''}
        style={{ marginBottom: 16 }}
      />
      <Form<WriteFormValues> form={form} layout="vertical" onFinish={(values) => void submitWrite(values)}>
        <Form.Item name="reason" label="操作原因" rules={[{ required: true, message: '请填写操作原因。' }, { min: 4, max: 500, message: '操作原因需为 4 至 500 个字符。' }]}>
          <Input.TextArea rows={3} maxLength={500} showCount placeholder="请说明人工处理原因" />
        </Form.Item>
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}>
          <Input.Password autoComplete="current-password" />
        </Form.Item>
        <Form.Item name="mfa_code" label="MFA 验证码（已启用时必填）" rules={[{ required: requiresMfa, message: '请输入动态验证码或恢复码。' }]}>
          <Input autoComplete="one-time-code" maxLength={32} />
        </Form.Item>
      </Form>
    </Modal>
  </>
}

function PushTimeline({ records, canManage, onRetry }: { records: YunlabaPushRecordDetail[]; canManage: boolean; onRetry: (record: YunlabaPushRecordDetail) => void }) {
  return <div>
    <Typography.Title level={5}>推送时间线</Typography.Title>
    {records.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="暂无推送记录" /> : <Timeline
      items={records.map((record) => ({
        key: record.id,
        color: record.status === 'succeeded' ? 'green' : record.status === 'failed' ? 'red' : 'blue',
        children: <div>
          <Space size={8} wrap>
            <LabelTag value={record.action} meta={pushActionMeta} />
            <LabelTag value={record.status} meta={pushStatusMeta} />
            <Typography.Text type="secondary">记录 #{record.id} · 尝试 {record.attempts} 次</Typography.Text>
            {record.status === 'failed' ? <Button size="small" icon={<RedoOutlined />} disabled={!canManage} onClick={() => onRetry(record)}>失败重试</Button> : null}
          </Space>
          <Typography.Text type="secondary" style={{ display: 'block', marginTop: 6, fontSize: 12 }}>创建：{timeText(record.created_at)} · 发送：{timeText(record.dispatched_at)} · 成功：{timeText(record.succeeded_at)}</Typography.Text>
          {record.next_retry_at ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 4, fontSize: 12 }}>下次自动重试：{timeText(record.next_retry_at)}</Typography.Text> : null}
          {record.last_error ? <Alert type="error" showIcon message={record.last_error} style={{ marginTop: 8 }} /> : null}
          <JsonBlock title="请求报文" value={record.payload} />
          <JsonBlock title="响应报文" value={record.response} />
        </div>,
      }))}
    />}
  </div>
}

function CallbackTimeline({ logs }: { logs: YunlabaCallbackLog[] }) {
  return <div>
    <Typography.Title level={5}>回调时间线</Typography.Title>
    {logs.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="暂无回调记录" /> : <Timeline
      items={logs.map((log) => ({
        key: log.id,
        color: log.signature_valid ? 'green' : 'red',
        children: <div>
          <Space size={8} wrap>
            <LabelTag value={log.result} meta={callbackResultMeta} />
            <Tag color={log.signature_valid ? 'success' : 'error'}>{log.signature_valid ? '签名有效' : '签名无效'}</Tag>
            <Typography.Text type="secondary">{timeText(log.created_at)}</Typography.Text>
          </Space>
          {log.message ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 6 }}>{log.message}</Typography.Text> : null}
          <JsonBlock title="回调报文" value={log.payload} />
        </div>,
      }))}
    />}
  </div>
}
