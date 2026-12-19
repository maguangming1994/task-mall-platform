import {
  AccountBookOutlined,
  ArrowLeftOutlined,
  CommentOutlined,
  DashboardOutlined,
  DatabaseOutlined,
  FileTextOutlined,
  GiftOutlined,
  PictureOutlined,
  ReloadOutlined,
  SafetyCertificateOutlined,
  SettingOutlined,
  ShoppingOutlined,
} from '@ant-design/icons'
import {
  Alert,
  Button,
  Card,
  Descriptions,
  Empty,
  Form,
  Input,
  Menu,
  Result,
  Space,
  Statistic,
  Switch,
  Table,
  Tag,
  Typography,
  message,
} from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  getAdminStoreConsoleContext,
  getAdminStoreDetail,
  getAdminStoreStats,
  managerRequest,
  type AdminStoreConsoleContext,
  type AdminStoreDetail,
  type AdminStoreStats,
} from '../../api/admin'
import {
  ActivitiesTab,
  InventoryTab,
  OrdersTab,
  ProductsTab,
  ReviewsTab,
  SettlementsTab,
  SettingsTab,
} from '../manager/StoreManagerWorkspace'
import { StoreCardKeysTab } from '../card-keys/StoreCardKeysTab'
import { navigate } from '../../routes'

const fail = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)
const yuan = (cents: number | null | undefined) => `¥${((cents ?? 0) / 100).toFixed(2)}`

const statusText: Record<string, string> = {
  pending: '审核中',
  active: '营业中',
  rejected: '已驳回',
  suspended: '已暂停',
  closed: '已关闭',
  disabled: '已停用',
}

const statusColor: Record<string, string> = {
  pending: 'processing',
  active: 'success',
  rejected: 'error',
  suspended: 'warning',
  closed: 'default',
  disabled: 'default',
}

const MODULES = [
  { key: 'overview', label: '概览', icon: <DashboardOutlined /> },
  { key: 'products', label: '商品管理', icon: <ShoppingOutlined /> },
  { key: 'inventory', label: '库存', icon: <DatabaseOutlined /> },
  { key: 'card-keys', label: '卡密管理', icon: <SafetyCertificateOutlined /> },
  { key: 'orders', label: '订单', icon: <FileTextOutlined /> },
  { key: 'reviews', label: '评价', icon: <CommentOutlined /> },
  { key: 'activities', label: '营销活动', icon: <GiftOutlined /> },
  { key: 'settlements', label: '结算财务', icon: <AccountBookOutlined /> },
  { key: 'settings', label: '门店设置', icon: <SettingOutlined /> },
  { key: 'credentials', label: '资质证照', icon: <SafetyCertificateOutlined /> },
  { key: 'home', label: '首页装修', icon: <PictureOutlined /> },
]

function currentStoreId(): string {
  const hash = window.location.hash.replace(/^#/, '')
  const query = hash.split('?')[1] ?? ''
  return new URLSearchParams(query).get('store') ?? ''
}

export function StoreConsolePage() {
  const storeId = useMemo(() => currentStoreId(), [])
  const [context, setContext] = useState<AdminStoreConsoleContext | null>(null)
  const [loading, setLoading] = useState(true)
  const [active, setActive] = useState('overview')

  useEffect(() => {
    if (!storeId) return
    setLoading(true)
    getAdminStoreConsoleContext(storeId)
      .then(setContext)
      .catch((error) => message.error(fail(error, '门店信息加载失败。')))
      .finally(() => setLoading(false))
  }, [storeId])

  if (!storeId) {
    return <Result status="404" title="缺少门店参数" subTitle="请从门店管理列表点击「管理」进入。" />
  }
  if (loading) return <Card loading />
  if (!context) {
    return <Result status="403" title="无法进入该门店" subTitle="门店不存在或不在当前账号的校区范围内。" extra={<Button onClick={() => navigate('/stores')}>返回门店列表</Button>} />
  }

  const store = context.store

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Card>
        <Space wrap align="center" size="middle">
          <Button icon={<ArrowLeftOutlined />} onClick={() => navigate('/stores')}>返回门店列表</Button>
          <Typography.Title level={4} style={{ margin: 0 }}>{store.name}</Typography.Title>
          <Tag color={statusColor[store.status]}>{statusText[store.status] ?? store.status}</Tag>
          <Tag color={store.business_status === 'open' ? 'green' : 'orange'}>
            {store.business_status === 'open' ? '营业中' : '休息中'}
          </Tag>
          {store.campus_name && <Tag>{store.campus_name}</Tag>}
          <Typography.Text type="secondary">
            店主：{store.owner?.nickname ?? '—'} {store.owner?.phone ? `(${store.owner.phone})` : ''}
          </Typography.Text>
        </Space>
      </Card>

      {!store.is_active && (
        <Alert
          type="warning"
          showIcon
          title="门店当前不是营业状态，控制台为只读预览"
          description="暂停/关闭/审核中门店只能查看，不能修改商品、库存、订单或门店资料。"
        />
      )}

      <div style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
        <Card style={{ width: 200, flexShrink: 0 }} styles={{ body: { padding: 8 } }}>
          <Menu
            mode="inline"
            selectedKeys={[active]}
            items={MODULES}
            onClick={({ key }) => setActive(key)}
            style={{ borderInlineEnd: 'none' }}
          />
        </Card>
        <Card style={{ flex: 1, minWidth: 0 }}>
          {active === 'overview' && <OverviewPanel storeId={store.id} />}
          {active === 'products' && <ProductsTab storeId={store.id} />}
          {active === 'inventory' && <InventoryTab storeId={store.id} />}
          {active === 'card-keys' && <StoreCardKeysTab storeId={store.id} readOnly={!store.is_active} />}
          {active === 'orders' && <OrdersTab storeId={store.id} />}
          {active === 'reviews' && <ReviewsTab storeId={store.id} />}
          {active === 'activities' && <ActivitiesTab storeId={store.id} />}
          {active === 'settlements' && <SettlementsTab storeId={store.id} />}
          {active === 'settings' && <SettingsTab storeId={store.id} />}
          {active === 'credentials' && <CredentialsPanel storeId={store.id} />}
          {active === 'home' && <HomeSectionsPanel storeId={store.id} />}
        </Card>
      </div>
    </Space>
  )
}

function OverviewPanel({ storeId }: { storeId: string }) {
  const [detail, setDetail] = useState<AdminStoreDetail | null>(null)
  const [stats, setStats] = useState<AdminStoreStats | null>(null)
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [storeDetail, storeStats] = await Promise.all([
        getAdminStoreDetail(storeId),
        getAdminStoreStats(storeId, '30'),
      ])
      setDetail(storeDetail)
      setStats(storeStats)
    } catch (error) {
      message.error(fail(error, '概览加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [storeId])

  useEffect(() => { void load() }, [load])

  if (!detail) return <Card loading={loading} />

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Space wrap size="large">
        <Statistic title="近30天营业额" value={yuan(stats?.summary.gross_amount)} />
        <Statistic title="近30天净收入" value={yuan(stats?.summary.net_amount)} />
        <Statistic title="有效订单" value={stats?.summary.valid_order_count ?? 0} />
        <Statistic title="客单价" value={yuan(stats?.summary.avg_order_amount)} />
      </Space>
      <Descriptions bordered size="small" column={2}>
        <Descriptions.Item label="门店名称">{detail.name}</Descriptions.Item>
        <Descriptions.Item label="校区">{detail.campus_name ?? '—'}</Descriptions.Item>
        <Descriptions.Item label="联系电话">{detail.contact_phone ?? '—'}</Descriptions.Item>
        <Descriptions.Item label="营业时间">{detail.business_hours ?? '—'}</Descriptions.Item>
        <Descriptions.Item label="地址" span={2}>{detail.address ?? '—'}</Descriptions.Item>
        <Descriptions.Item label="评分">{detail.rating_avg.toFixed(1)}（{detail.rating_count} 条）</Descriptions.Item>
        <Descriptions.Item label="月售">{detail.monthly_sales}</Descriptions.Item>
        <Descriptions.Item label="商品数">{detail.product_count}</Descriptions.Item>
        <Descriptions.Item label="配送/自提">
          {detail.support_delivery ? '支持配送' : '不支持配送'} / {detail.support_pickup ? '支持自提' : '不支持自提'}
        </Descriptions.Item>
      </Descriptions>
      <Button icon={<ReloadOutlined />} onClick={() => void load()} loading={loading}>刷新</Button>
    </Space>
  )
}

function CredentialsPanel({ storeId }: { storeId: string }) {
  const [detail, setDetail] = useState<AdminStoreDetail | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<Record<string, unknown>>()

  const load = useCallback(async () => {
    try {
      const result = await getAdminStoreDetail(storeId)
      setDetail(result)
      form.setFieldsValue({
        business_license_url: result.business_license_url,
        license_no: result.license_no,
        license_expire_at: result.license_expire_at,
        food_license_url: result.food_license_url,
        food_license_no: result.food_license_no,
        food_license_expire_at: result.food_license_expire_at,
        environment_images: (result.environment_images ?? []).join('\n'),
      })
    } catch (error) {
      message.error(fail(error, '资质信息加载失败。'))
    }
  }, [form, storeId])

  useEffect(() => { void load() }, [load])

  const submit = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      const images = String(values.environment_images ?? '')
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
      await managerRequest('/store-manager/store/credentials', storeId, {
        method: 'PUT',
        body: JSON.stringify({ ...values, environment_images: images }),
      })
      message.success('资质信息已保存。')
      await load()
    } catch (error) {
      message.error(fail(error, '保存资质失败。'))
    } finally {
      setSaving(false)
    }
  }

  if (!detail) return <Card loading />

  const complete = detail.credential_status.has_business_license
    && detail.credential_status.has_food_license
    && detail.credential_status.has_environment

  return (
    <Space direction="vertical" style={{ width: '100%', maxWidth: 760 }} size="middle">
      <Alert
        type={complete ? 'success' : 'warning'}
        showIcon
        title={complete ? '资质材料已齐全' : '资质材料尚未齐全'}
        description="营业执照、食品经营许可证和店内环境图都上传后会标记为齐全；临近到期会提示续期。"
      />
      <Form form={form} layout="vertical">
        <Form.Item name="business_license_url" label="营业执照图片地址">
          <Input placeholder="https://..." maxLength={1500} />
        </Form.Item>
        <Space wrap size="middle">
          <Form.Item name="license_no" label="营业执照编号"><Input maxLength={60} style={{ width: 260 }} /></Form.Item>
          <Form.Item name="license_expire_at" label="执照有效期"><Input placeholder="YYYY-MM-DD" style={{ width: 180 }} /></Form.Item>
        </Space>
        <Form.Item name="food_license_url" label="食品经营许可证图片地址">
          <Input placeholder="https://..." maxLength={1500} />
        </Form.Item>
        <Space wrap size="middle">
          <Form.Item name="food_license_no" label="食品许可证编号"><Input maxLength={60} style={{ width: 260 }} /></Form.Item>
          <Form.Item name="food_license_expire_at" label="许可证有效期"><Input placeholder="YYYY-MM-DD" style={{ width: 180 }} /></Form.Item>
        </Space>
        <Form.Item name="environment_images" label="店内环境图（每行一个图片地址，最多 6 张）">
          <Input.TextArea rows={4} maxLength={6000} />
        </Form.Item>
        <Button type="primary" loading={saving} onClick={() => void submit()}>保存资质信息</Button>
      </Form>
    </Space>
  )
}

interface HomeSection {
  type: 'banner' | 'notice'
  title?: string | null
  image_url?: string | null
  link_url?: string | null
  enabled?: boolean
}

function HomeSectionsPanel({ storeId }: { storeId: string }) {
  const [sections, setSections] = useState<HomeSection[]>([])
  const [types, setTypes] = useState<Array<{ value: string; label: string }>>([])
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await managerRequest<{ sections: HomeSection[]; types: Array<{ value: string; label: string }> }>(
        '/store-manager/home-sections',
        storeId,
      )
      setSections(result.sections)
      setTypes(result.types)
    } catch (error) {
      message.error(fail(error, '首页装修加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [storeId])

  useEffect(() => { void load() }, [load])

  const update = (index: number, patch: Partial<HomeSection>) => {
    setSections((prev) => prev.map((item, i) => (i === index ? { ...item, ...patch } : item)))
  }

  const save = async () => {
    setSaving(true)
    try {
      const result = await managerRequest<{ sections: HomeSection[] }>('/store-manager/home-sections', storeId, {
        method: 'PUT',
        body: JSON.stringify({ sections }),
      })
      setSections(result.sections)
      message.success('门店主页已保存。')
    } catch (error) {
      message.error(fail(error, '保存首页装修失败。'))
    } finally {
      setSaving(false)
    }
  }

  if (loading && sections.length === 0) return <Card loading />

  return (
    <Space direction="vertical" style={{ width: '100%' }} size="middle">
      <Alert type="info" showIcon title="首页装修区块会按顺序展示在门店首页，最多 10 个。" />
      <Table<HomeSection>
        rowKey={(_, index) => String(index)}
        size="small"
        pagination={false}
        dataSource={sections}
        locale={{ emptyText: <Empty description="暂无装修区块，点击下方新增" /> }}
        columns={[
          {
            title: '类型', dataIndex: 'type', width: 140,
            render: (value: HomeSection['type'], _row, index) => (
              <select
                value={value}
                onChange={(event) => update(index, { type: event.target.value as HomeSection['type'] })}
                style={{ width: '100%', padding: '4px 6px' }}
              >
                {types.map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
              </select>
            ),
          },
          {
            title: '标题', dataIndex: 'title',
            render: (value: string | null, _row, index) => <Input value={value ?? ''} onChange={(event) => update(index, { title: event.target.value })} maxLength={60} />,
          },
          {
            title: '图片地址', dataIndex: 'image_url',
            render: (value: string | null, _row, index) => <Input value={value ?? ''} onChange={(event) => update(index, { image_url: event.target.value })} placeholder="https://..." />,
          },
          {
            title: '跳转链接', dataIndex: 'link_url',
            render: (value: string | null, _row, index) => <Input value={value ?? ''} onChange={(event) => update(index, { link_url: event.target.value })} />,
          },
          {
            title: '启用', dataIndex: 'enabled', width: 80,
            render: (value: boolean | undefined, _row, index) => <Switch checked={value !== false} onChange={(checked) => update(index, { enabled: checked })} />,
          },
          {
            title: '操作', width: 80,
            render: (_value, _row, index) => <Button size="small" danger onClick={() => setSections((prev) => prev.filter((_, i) => i !== index))}>删除</Button>,
          },
        ]}
      />
      <Space>
        <Button onClick={() => setSections((prev) => [...prev, { type: 'banner', title: '', image_url: '', link_url: '', enabled: true }])} disabled={sections.length >= 10}>新增区块</Button>
        <Button type="primary" loading={saving} onClick={() => void save()} disabled={sections.length > 10}>保存首页装修</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()} loading={loading}>刷新</Button>
      </Space>
    </Space>
  )
}
