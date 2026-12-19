import { ReloadOutlined } from '@ant-design/icons'
import {
  Alert,
  Button,
  Card,
  Drawer,
  Empty,
  Form,
  Input,
  InputNumber,
  Modal,
  Popconfirm,
  Select,
  Space,
  Statistic,
  Table,
  Tabs,
  Tag,
  Typography,
  message,
} from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  listAdminManagerStores,
  managerRequest,
  type AdminManagerStore,
} from '../../api/admin'
import { orderStatusLabels } from '../../constants/businessLabels'
import { StoreCardKeysTab } from '../card-keys/StoreCardKeysTab'

const yuan = (cents: number | null | undefined) => ((cents ?? 0) / 100).toFixed(2)
const fail = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)

interface Pagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

interface ManagerOrderItem {
  id: string
  product_name: string
  sku_name: string
  quantity: number
  paid_cash_amount: number
}

interface ManagerOrder {
  id: string
  order_no: string
  status: string
  store_fulfillment_mode: string | null
  pickup_code: string | null
  pickup_verified_at: string | null
  created_at: string | null
  paid_at: string | null
  store_gross_amount: number
  items: ManagerOrderItem[]
}

interface ManagerProductSku {
  id: string
  name: string
  cash_amount: number
  available_quantity: number
}

interface ManagerProduct {
  id: string
  name: string
  status: string
  cover_url: string | null
  skus: ManagerProductSku[]
}

interface InventoryItem {
  sku_id: string
  product_name: string
  sku_name: string
  on_hand_quantity: number
  reserved_quantity: number
  available_quantity: number
  version: number
  low_stock: boolean
}

interface ManagerStoreProfile {
  store: {
    id: string
    name: string
    logo_url: string | null
    description: string | null
    contact_phone: string | null
    address: string | null
    business_hours: string | null
    business_status: string | null
    status: string
    shipping_fee_amount: number
    package_fee_amount: number
    free_shipping_threshold: number | null
    low_stock_threshold: number
    delivery_radius_meters: number
    latitude: number | null
    longitude: number | null
  }
  member: { role: 'owner' | 'manager' | string; role_label: string; nickname: string | null }
}

interface ManagerReview {
  id: string
  rating: number
  content: string
  nickname: string
  order_no: string | null
  reply_content: string | null
  replied_at: string | null
  status: string
  created_at: string | null
}

interface ManagerActivity {
  id: string
  type: string
  title: string
  threshold_amount: number
  discount_amount: number
  enabled: boolean
  running: boolean
  starts_at: string | null
  ends_at: string | null
}

interface ManagerSettlement {
  id: string
  batch_no: string
  period_start: string | null
  period_end: string | null
  net_amount: number
  status: string
  item_count: number
  payment_reminded_at: string | null
}

const productStatusLabels: Record<string, string> = {
  draft: '草稿',
  on_sale: '销售中',
  off_shelf: '已下架',
}

const activityTypeLabels: Record<string, string> = {
  full_reduction: '满减',
  new_customer: '新客立减',
  pickup_discount: '自提优惠',
}

const settlementStatusLabels: Record<string, string> = {
  pending: '待确认',
  confirmed: '待打款',
  paid: '已打款',
  void: '已作废',
}

const formatTime = (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN') : '—')

export function StoreManagerWorkspace() {
  const [stores, setStores] = useState<AdminManagerStore[]>([])
  const [storeId, setStoreId] = useState<string>()
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    listAdminManagerStores()
      .then((items) => {
        setStores(items)
        const stored = window.localStorage.getItem('xq-manager-store')
        const next = items.find((item) => item.id === stored)?.id ?? items[0]?.id
        setStoreId(next)
      })
      .catch((error) => message.error(fail(error, '门店列表加载失败。')))
      .finally(() => setLoading(false))
  }, [])

  const switchStore = (value: string) => {
    setStoreId(value)
    window.localStorage.setItem('xq-manager-store', value)
  }

  if (loading) return <Card loading />
  if (!storeId) {
    return (
      <Card>
        <Empty description="暂无可管理的门店。请确认平台已将该手机号绑定为门店店主或店长。" />
      </Card>
    )
  }

  return (
    <Card
      title="店长工作台"
      extra={
        <Select
          style={{ minWidth: 240 }}
          value={storeId}
          onChange={switchStore}
          options={stores.map((store) => ({
            value: store.id,
            label: `${store.name}${store.business_status === 'resting' ? '（休息中）' : ''}`,
          }))}
        />
      }
    >
      <Tabs
        destroyInactiveTabPane
        items={[
          { key: 'orders', label: '订单', children: <OrdersTab storeId={storeId} /> },
          { key: 'products', label: '商品', children: <ProductsTab storeId={storeId} /> },
          { key: 'inventory', label: '库存', children: <InventoryTab storeId={storeId} /> },
          { key: 'card-keys', label: '卡密', children: <StoreCardKeysTab storeId={storeId} /> },
          { key: 'settings', label: '门店设置', children: <SettingsTab storeId={storeId} /> },
          { key: 'reviews', label: '评价', children: <ReviewsTab storeId={storeId} /> },
          { key: 'activities', label: '活动', children: <ActivitiesTab storeId={storeId} /> },
          { key: 'settlements', label: '结算', children: <SettlementsTab storeId={storeId} /> },
        ]}
      />
    </Card>
  )
}

export function OrdersTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<ManagerOrder[]>([])
  const [pagination, setPagination] = useState<Pagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [status, setStatus] = useState<string>()
  const [keyword, setKeyword] = useState('')
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<ManagerOrder | null>(null)
  const [pickupTarget, setPickupTarget] = useState<ManagerOrder | null>(null)
  const [busy, setBusy] = useState(false)
  const [pickupForm] = Form.useForm<{ pickup_code: string }>()

  const load = useCallback(async (page = 1, pageSize = pagination.page_size) => {
    setLoading(true)
    try {
      const query = new URLSearchParams({ page: String(page), page_size: String(pageSize) })
      if (status) query.set('status', status)
      if (keyword.trim()) query.set('keyword', keyword.trim())
      const result = await managerRequest<{ items: ManagerOrder[]; pagination: Pagination }>(
        `/store-manager/orders?${query.toString()}`,
        storeId,
      )
      setItems(result.items)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '订单加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [keyword, pagination.page_size, status, storeId])

  useEffect(() => { void load(1, pagination.page_size) }, [storeId, status]) // eslint-disable-line react-hooks/exhaustive-deps

  const verifyPickup = async () => {
    if (!pickupTarget) return
    const values = await pickupForm.validateFields().catch(() => null)
    if (!values) return
    setBusy(true)
    try {
      await managerRequest(`/store-manager/orders/${pickupTarget.id}/verify-pickup`, storeId, {
        method: 'POST',
        body: JSON.stringify(values),
      })
      message.success('自提核销成功。')
      setPickupTarget(null)
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '核销失败。'))
    } finally {
      setBusy(false)
    }
  }

  const cancelOrder = async (order: ManagerOrder) => {
    try {
      await managerRequest(`/store-manager/orders/${order.id}/cancel`, storeId, {
        method: 'POST',
        body: JSON.stringify({ reason: '门店工作台取消未支付订单' }),
      })
      message.success('订单已取消。')
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '取消失败。'))
    }
  }

  const canVerify = (order: ManagerOrder) => order.store_fulfillment_mode === 'pickup'
    && Boolean(order.paid_at)
    && !order.pickup_verified_at
    && ['pending_fulfillment', 'partially_refunded'].includes(order.status)

  const columns: ColumnsType<ManagerOrder> = [
    { title: '订单号', dataIndex: 'order_no', width: 200 },
    { title: '状态', dataIndex: 'status', width: 110, render: (value: string) => <Tag>{orderStatusLabels[value] ?? value}</Tag> },
    { title: '门店金额', dataIndex: 'store_gross_amount', width: 120, render: (value: number) => `¥${yuan(value)}` },
    { title: '商品数', key: 'count', width: 90, render: (_, row) => row.items.reduce((sum, item) => sum + item.quantity, 0) },
    { title: '下单时间', dataIndex: 'created_at', width: 180, render: formatTime },
    {
      title: '操作',
      key: 'action',
      width: 220,
      render: (_, row) => (
        <Space size={4}>
          <Button size="small" onClick={() => setDetail(row)}>查看</Button>
          {canVerify(row) && <Button size="small" type="primary" onClick={() => { pickupForm.resetFields(); setPickupTarget(row) }}>核销</Button>}
          {row.status === 'pending_payment' && (
            <Popconfirm title="取消该未支付订单？" okText="确认取消" onConfirm={() => void cancelOrder(row)}>
              <Button size="small" danger>取消</Button>
            </Popconfirm>
          )}
        </Space>
      ),
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="订单状态"
          style={{ width: 150 }}
          value={status}
          onChange={(value) => setStatus(value)}
          options={Object.entries(orderStatusLabels).map(([value, label]) => ({ value, label }))}
        />
        <Input.Search
          allowClear
          placeholder="按订单号搜索"
          style={{ width: 240 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={() => void load(1, pagination.page_size)}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<ManagerOrder>
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          showTotal: (count) => `共 ${count} 笔订单`,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />

      <Drawer open={Boolean(detail)} title={detail?.order_no} width={560} onClose={() => setDetail(null)}>
        {detail && (
          <Space direction="vertical" style={{ width: '100%' }} size="middle">
            <Space wrap>
              <Tag>{orderStatusLabels[detail.status] ?? detail.status}</Tag>
              <Typography.Text>门店金额：¥{yuan(detail.store_gross_amount)}</Typography.Text>
              <Typography.Text>下单：{formatTime(detail.created_at)}</Typography.Text>
              {detail.pickup_code && <Typography.Text>自提码：{detail.pickup_code}</Typography.Text>}
              {detail.pickup_verified_at && <Typography.Text type="success">已核销 {formatTime(detail.pickup_verified_at)}</Typography.Text>}
            </Space>
            <Table<ManagerOrderItem>
              rowKey="id"
              size="small"
              pagination={false}
              dataSource={detail.items}
              columns={[
                { title: '商品', dataIndex: 'product_name' },
                { title: '规格', dataIndex: 'sku_name' },
                { title: '数量', dataIndex: 'quantity', width: 80 },
                { title: '金额', dataIndex: 'paid_cash_amount', width: 100, render: (value: number) => `¥${yuan(value)}` },
              ]}
            />
          </Space>
        )}
      </Drawer>

      <Modal
        open={Boolean(pickupTarget)}
        title="核对自提码并核销"
        okText="确认核销"
        confirmLoading={busy}
        onOk={() => void verifyPickup()}
        onCancel={() => setPickupTarget(null)}
        destroyOnHidden
      >
        <Form form={pickupForm} layout="vertical" onFinish={() => void verifyPickup()}>
          <Form.Item name="pickup_code" label="买家出示的 6 位自提码" rules={[{ required: true, message: '请输入自提码' }, { pattern: /^\d{6}$/, message: '自提码为 6 位数字' }]}>
            <Input maxLength={6} autoFocus />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

export function ProductsTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<ManagerProduct[]>([])
  const [pagination, setPagination] = useState<Pagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [status, setStatus] = useState<string>()
  const [keyword, setKeyword] = useState('')
  const [loading, setLoading] = useState(false)
  const [busyId, setBusyId] = useState<string>()

  const load = useCallback(async (page = 1, pageSize = pagination.page_size) => {
    setLoading(true)
    try {
      const query = new URLSearchParams({ page: String(page), page_size: String(pageSize) })
      if (status) query.set('status', status)
      if (keyword.trim()) query.set('keyword', keyword.trim())
      const result = await managerRequest<{ items: ManagerProduct[]; pagination: Pagination }>(
        `/store-manager/products?${query.toString()}`,
        storeId,
      )
      setItems(result.items)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '商品加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [keyword, pagination.page_size, status, storeId])

  useEffect(() => { void load(1, pagination.page_size) }, [storeId, status]) // eslint-disable-line react-hooks/exhaustive-deps

  const toggleStatus = async (product: ManagerProduct) => {
    setBusyId(product.id)
    try {
      const action = product.status === 'on_sale' ? 'off_shelf' : 'publish'
      await managerRequest(`/store-manager/products/${product.id}/status`, storeId, {
        method: 'POST',
        body: JSON.stringify({ action }),
      })
      message.success(action === 'publish' ? '商品已上架。' : '商品已下架。')
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '操作失败。'))
    } finally {
      setBusyId(undefined)
    }
  }

  const columns: ColumnsType<ManagerProduct> = [
    { title: '商品', dataIndex: 'name' },
    { title: '状态', dataIndex: 'status', width: 110, render: (value: string) => <Tag>{productStatusLabels[value] ?? value}</Tag> },
    {
      title: '售价',
      key: 'price',
      width: 120,
      render: (_, row) => {
        const prices = row.skus.map((sku) => sku.cash_amount)
        return prices.length ? `¥${yuan(Math.min(...prices))} 起` : '—'
      },
    },
    {
      title: '可售库存',
      key: 'stock',
      width: 110,
      render: (_, row) => row.skus.reduce((sum, sku) => sum + sku.available_quantity, 0),
    },
    {
      title: '操作',
      key: 'action',
      width: 120,
      render: (_, row) => (
        <Button
          size="small"
          loading={busyId === row.id}
          onClick={() => void toggleStatus(row)}
        >
          {row.status === 'on_sale' ? '下架' : '上架'}
        </Button>
      ),
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Select
          allowClear
          placeholder="商品状态"
          style={{ width: 140 }}
          value={status}
          onChange={(value) => setStatus(value)}
          options={Object.entries(productStatusLabels).map(([value, label]) => ({ value, label }))}
        />
        <Input.Search
          allowClear
          placeholder="按商品名称搜索"
          style={{ width: 240 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={() => void load(1, pagination.page_size)}
        />
        <Button icon={<ReloadOutlined />} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<ManagerProduct>
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          showTotal: (count) => `共 ${count} 个商品`,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />
    </>
  )
}

export function InventoryTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<InventoryItem[]>([])
  const [pagination, setPagination] = useState<Pagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [keyword, setKeyword] = useState('')
  const [lowStockOnly, setLowStockOnly] = useState(false)
  const [loading, setLoading] = useState(false)
  const [target, setTarget] = useState<InventoryItem | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<{ action: 'increase' | 'decrease' | 'set'; quantity: number; reason?: string }>()

  const load = useCallback(async (page = 1, pageSize = pagination.page_size) => {
    setLoading(true)
    try {
      const query = new URLSearchParams({ page: String(page), page_size: String(pageSize) })
      if (keyword.trim()) query.set('keyword', keyword.trim())
      if (lowStockOnly) query.set('low_stock', '1')
      const result = await managerRequest<{ items: InventoryItem[]; pagination: Pagination }>(
        `/store-manager/inventory?${query.toString()}`,
        storeId,
      )
      setItems(result.items)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '库存加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [keyword, lowStockOnly, pagination.page_size, storeId])

  useEffect(() => { void load(1, pagination.page_size) }, [storeId, lowStockOnly]) // eslint-disable-line react-hooks/exhaustive-deps

  const submit = async () => {
    if (!target) return
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      await managerRequest(`/store-manager/inventory/${target.sku_id}/adjust`, storeId, {
        method: 'POST',
        body: JSON.stringify({ ...values, version: target.version }),
      })
      message.success('库存已更新。')
      setTarget(null)
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '库存调整失败。'))
    } finally {
      setSaving(false)
    }
  }

  const columns: ColumnsType<InventoryItem> = [
    { title: '商品', key: 'product', render: (_, row) => `${row.product_name} / ${row.sku_name}` },
    { title: '在库', dataIndex: 'on_hand_quantity', width: 90 },
    { title: '预占', dataIndex: 'reserved_quantity', width: 90 },
    { title: '可售', dataIndex: 'available_quantity', width: 100, render: (value: number, row) => <Typography.Text type={row.low_stock ? 'danger' : undefined}>{value}</Typography.Text> },
    { title: '状态', key: 'low', width: 90, render: (_, row) => row.low_stock ? <Tag color="red">低库存</Tag> : <Tag color="green">正常</Tag> },
    {
      title: '操作',
      key: 'action',
      width: 100,
      render: (_, row) => (
        <Button size="small" onClick={() => { form.setFieldsValue({ action: 'increase', quantity: 0, reason: '' }); setTarget(row) }}>调整</Button>
      ),
    },
  ]

  return (
    <>
      <Space wrap style={{ marginBottom: 12 }}>
        <Input.Search
          allowClear
          placeholder="按规格名称搜索"
          style={{ width: 240 }}
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          onSearch={() => void load(1, pagination.page_size)}
        />
        <Button type={lowStockOnly ? 'primary' : 'default'} onClick={() => setLowStockOnly((value) => !value)}>只看低库存</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<InventoryItem>
        rowKey="sku_id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          showTotal: (count) => `共 ${count} 个规格`,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />

      <Modal
        open={Boolean(target)}
        title={`调整库存：${target?.product_name ?? ''}`}
        okText="保存"
        confirmLoading={saving}
        onOk={() => void submit()}
        onCancel={() => setTarget(null)}
        destroyOnHidden
      >
        <Form form={form} layout="vertical">
          <Form.Item name="action" label="调整方式" rules={[{ required: true }]}>
            <Select options={[
              { value: 'increase', label: '增加' },
              { value: 'decrease', label: '减少' },
              { value: 'set', label: '设置为' },
            ]} />
          </Form.Item>
          <Form.Item name="quantity" label="数量" rules={[{ required: true, message: '请输入数量' }]}>
            <InputNumber min={0} max={1000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="reason" label="备注">
            <Input maxLength={200} placeholder="例如：到货补货 / 盘点修正" />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

export function SettingsTab({ storeId }: { storeId: string }) {
  const [profile, setProfile] = useState<ManagerStoreProfile | null>(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<Record<string, unknown>>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await managerRequest<ManagerStoreProfile>('/store-manager/profile', storeId)
      setProfile(result)
      form.setFieldsValue(result.store)
    } catch (error) {
      message.error(fail(error, '门店资料加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [form, storeId])

  useEffect(() => { void load() }, [load])

  const submit = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      await managerRequest('/store-manager/store', storeId, {
        method: 'PUT',
        body: JSON.stringify({ ...values, delivery_radius_meters: values.delivery_radius_meters ?? 0 }),
      })
      message.success('门店资料已保存。')
      await load()
    } catch (error) {
      message.error(fail(error, '保存失败。'))
    } finally {
      setSaving(false)
    }
  }

  if (loading && !profile) return <Card loading />
  const isOwner = profile?.member.role === 'owner'

  return (
    <Space direction="vertical" style={{ width: '100%', maxWidth: 720 }} size="middle">
      <Alert
        type={profile?.store.business_status === 'resting' ? 'warning' : 'info'}
        showIcon
        message={profile?.store.business_status === 'resting' ? '门店处于休息中，买家暂时无法下单。' : '门店营业中。'}
        description="休息中会立即停止接单；恢复营业后买家可继续下单。"
      />
      <Form form={form} layout="vertical">
        <Form.Item name="name" label="门店名称（仅店主可改）">
          <Input disabled={!isOwner} maxLength={80} />
        </Form.Item>
        <Form.Item name="contact_phone" label="联系电话（仅店主可改）" rules={[{ pattern: /^(1[3-9]\d{9}|0\d{2,3}-?\d{7,8})$/, message: '电话格式不正确' }]}>
          <Input disabled={!isOwner} maxLength={20} />
        </Form.Item>
        <Form.Item name="description" label="门店简介">
          <Input.TextArea maxLength={500} rows={3} />
        </Form.Item>
        <Form.Item name="address" label="门店地址">
          <Input maxLength={255} />
        </Form.Item>
        <Form.Item name="business_hours" label="营业时间">
          <Input maxLength={60} placeholder="例如 09:00-21:00" />
        </Form.Item>
        <Form.Item name="business_status" label="营业状态">
          <Select options={[{ value: 'open', label: '营业中' }, { value: 'resting', label: '休息中' }]} />
        </Form.Item>
        <Space wrap size="middle">
          <Form.Item name="shipping_fee_amount" label="配送费（分）"><InputNumber min={0} max={100000} style={{ width: 160 }} /></Form.Item>
          <Form.Item name="package_fee_amount" label="餐盒费（分）"><InputNumber min={0} max={100000} style={{ width: 160 }} /></Form.Item>
          <Form.Item name="free_shipping_threshold" label="免配送门槛（分）"><InputNumber min={0} max={100000000} style={{ width: 180 }} /></Form.Item>
          <Form.Item name="low_stock_threshold" label="低库存阈值"><InputNumber min={0} max={1000} style={{ width: 140 }} /></Form.Item>
          <Form.Item name="delivery_radius_meters" label="配送半径（米）"><InputNumber min={0} max={50000} style={{ width: 160 }} /></Form.Item>
        </Space>
        <Space wrap size="middle">
          <Form.Item name="latitude" label="纬度"><InputNumber min={-90} max={90} step={0.000001} style={{ width: 180 }} /></Form.Item>
          <Form.Item name="longitude" label="经度"><InputNumber min={-180} max={180} step={0.000001} style={{ width: 180 }} /></Form.Item>
        </Space>
        <Button type="primary" loading={saving} onClick={() => void submit()}>保存门店资料</Button>
      </Form>
    </Space>
  )
}

export function ReviewsTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<ManagerReview[]>([])
  const [pagination, setPagination] = useState<Pagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [summary, setSummary] = useState<{ rating_avg: number; rating_count: number }>({ rating_avg: 0, rating_count: 0 })
  const [loading, setLoading] = useState(false)
  const [target, setTarget] = useState<ManagerReview | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<{ content: string }>()

  const load = useCallback(async (page = 1, pageSize = pagination.page_size) => {
    setLoading(true)
    try {
      const result = await managerRequest<{ items: ManagerReview[]; summary: { rating_avg: number; rating_count: number }; pagination: Pagination }>(
        `/store-manager/reviews?page=${page}&page_size=${pageSize}`,
        storeId,
      )
      setItems(result.items)
      setSummary(result.summary)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '评价加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [pagination.page_size, storeId])

  useEffect(() => { void load(1, pagination.page_size) }, [storeId]) // eslint-disable-line react-hooks/exhaustive-deps

  const reply = async () => {
    if (!target) return
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      await managerRequest(`/store-manager/reviews/${target.id}/reply`, storeId, {
        method: 'POST',
        body: JSON.stringify(values),
      })
      message.success('评价回复已保存。')
      setTarget(null)
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '回复失败。'))
    } finally {
      setSaving(false)
    }
  }

  const columns: ColumnsType<ManagerReview> = [
    { title: '用户', dataIndex: 'nickname', width: 130 },
    { title: '评分', dataIndex: 'rating', width: 90, render: (value: number) => `${value} 星` },
    { title: '内容', dataIndex: 'content', ellipsis: true },
    { title: '订单号', dataIndex: 'order_no', width: 180, render: (value: string | null) => value || '—' },
    { title: '回复', dataIndex: 'reply_content', width: 200, ellipsis: true, render: (value: string | null) => value || '—' },
    { title: '时间', dataIndex: 'created_at', width: 170, render: formatTime },
    {
      title: '操作',
      key: 'action',
      width: 100,
      render: (_, row) => (
        <Button size="small" onClick={() => { form.setFieldsValue({ content: row.reply_content ?? '' }); setTarget(row) }}>
          {row.reply_content ? '修改回复' : '回复'}
        </Button>
      ),
    },
  ]

  return (
    <>
      <Space style={{ marginBottom: 12 }}>
        <Statistic title="平均评分" value={summary.rating_avg} precision={1} suffix="星" />
        <Statistic title="评价数" value={summary.rating_count} />
        <Button icon={<ReloadOutlined />} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<ManagerReview>
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />
      <Modal
        open={Boolean(target)}
        title="回复评价"
        okText="保存回复"
        confirmLoading={saving}
        onOk={() => void reply()}
        onCancel={() => setTarget(null)}
        destroyOnHidden
      >
        <Form form={form} layout="vertical">
          <Form.Item name="content" label="回复内容" rules={[{ required: true, message: '请输入回复内容' }]}>
            <Input.TextArea maxLength={500} rows={4} />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

export function ActivitiesTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<ManagerActivity[]>([])
  const [loading, setLoading] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [target, setTarget] = useState<ManagerActivity | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<Record<string, unknown>>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await managerRequest<{ items: ManagerActivity[] }>('/store-manager/activities', storeId)
      setItems(result.items)
    } catch (error) {
      message.error(fail(error, '活动加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [storeId])

  useEffect(() => { void load() }, [load])

  const openEditor = (activity: ManagerActivity | null) => {
    setTarget(activity)
    form.resetFields()
    if (activity) {
      form.setFieldsValue({
        type: activity.type,
        title: activity.title,
        threshold_amount: activity.threshold_amount,
        discount_amount: activity.discount_amount,
        enabled: activity.enabled,
      })
    } else {
      form.setFieldsValue({ type: 'full_reduction', enabled: true })
    }
    setModalOpen(true)
  }

  const submit = async () => {
    const values = await form.validateFields().catch(() => null)
    if (!values) return
    setSaving(true)
    try {
      const payload: Record<string, unknown> = { ...values }
      if (payload.starts_at === '') delete payload.starts_at
      if (payload.ends_at === '') delete payload.ends_at
      if (target) {
        await managerRequest(`/store-manager/activities/${target.id}`, storeId, { method: 'PUT', body: JSON.stringify(payload) })
      } else {
        await managerRequest('/store-manager/activities', storeId, { method: 'POST', body: JSON.stringify(payload) })
      }
      message.success('活动已保存。')
      setModalOpen(false)
      await load()
    } catch (error) {
      message.error(fail(error, '保存活动失败。'))
    } finally {
      setSaving(false)
    }
  }

  const remove = async (activity: ManagerActivity) => {
    try {
      await managerRequest(`/store-manager/activities/${activity.id}`, storeId, { method: 'DELETE' })
      message.success('活动已删除。')
      await load()
    } catch (error) {
      message.error(fail(error, '删除活动失败。'))
    }
  }

  const columns: ColumnsType<ManagerActivity> = [
    { title: '活动', dataIndex: 'title' },
    { title: '类型', dataIndex: 'type', width: 110, render: (value: string) => activityTypeLabels[value] ?? value },
    { title: '门槛', dataIndex: 'threshold_amount', width: 110, render: (value: number) => value ? `¥${yuan(value)}` : '—' },
    { title: '优惠', dataIndex: 'discount_amount', width: 110, render: (value: number) => `¥${yuan(value)}` },
    { title: '状态', key: 'status', width: 110, render: (_, row) => row.running ? <Tag color="green">进行中</Tag> : row.enabled ? <Tag>未开始</Tag> : <Tag color="default">已停用</Tag> },
    {
      title: '操作',
      key: 'action',
      width: 150,
      render: (_, row) => (
        <Space size={4}>
          <Button size="small" onClick={() => openEditor(row)}>编辑</Button>
          <Popconfirm title="删除该活动？" okText="删除" okButtonProps={{ danger: true }} onConfirm={() => void remove(row)}>
            <Button size="small" danger>删除</Button>
          </Popconfirm>
        </Space>
      ),
    },
  ]

  return (
    <>
      <Space style={{ marginBottom: 12 }}>
        <Button type="primary" onClick={() => openEditor(null)}>新建活动</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      </Space>
      <Table<ManagerActivity> rowKey="id" size="small" loading={loading} columns={columns} dataSource={items} pagination={false} />
      <Modal
        open={modalOpen}
        title={target ? '编辑活动' : '新建活动'}
        okText="保存"
        confirmLoading={saving}
        onOk={() => void submit()}
        onCancel={() => setModalOpen(false)}
        destroyOnHidden
      >
        <Form form={form} layout="vertical">
          <Form.Item name="type" label="活动类型" rules={[{ required: true }]}>
            <Select options={Object.entries(activityTypeLabels).map(([value, label]) => ({ value, label }))} />
          </Form.Item>
          <Form.Item name="title" label="活动名称" rules={[{ required: true, message: '请输入活动名称' }]}>
            <Input maxLength={80} />
          </Form.Item>
          <Form.Item name="threshold_amount" label="满减门槛（分，满减活动必填）">
            <InputNumber min={0} max={100000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="discount_amount" label="优惠金额（分）" rules={[{ required: true, message: '请输入优惠金额' }]}>
            <InputNumber min={1} max={100000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="starts_at" label="开始时间">
            <Input placeholder="例如 2026-12-10 00:00:00" />
          </Form.Item>
          <Form.Item name="ends_at" label="结束时间">
            <Input placeholder="例如 2026-12-20 23:59:59" />
          </Form.Item>
          <Form.Item name="enabled" label="启用">
            <Select options={[{ value: true, label: '启用' }, { value: false, label: '停用' }]} />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}

export function SettlementsTab({ storeId }: { storeId: string }) {
  const [items, setItems] = useState<ManagerSettlement[]>([])
  const [pagination, setPagination] = useState<Pagination>({ page: 1, page_size: 20, total: 0, last_page: 1 })
  const [unbilled, setUnbilled] = useState<Record<string, unknown> | null>(null)
  const [loading, setLoading] = useState(false)

  const load = useCallback(async (page = 1, pageSize = pagination.page_size) => {
    setLoading(true)
    try {
      const result = await managerRequest<{ items: ManagerSettlement[]; unbilled: Record<string, unknown>; pagination: Pagination }>(
        `/store-manager/settlements?page=${page}&page_size=${pageSize}`,
        storeId,
      )
      setItems(result.items)
      setUnbilled(result.unbilled)
      setPagination(result.pagination)
    } catch (error) {
      message.error(fail(error, '结算加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [pagination.page_size, storeId])

  useEffect(() => { void load(1, pagination.page_size) }, [storeId]) // eslint-disable-line react-hooks/exhaustive-deps

  const remind = async (settlement: ManagerSettlement) => {
    try {
      await managerRequest(`/store-manager/settlements/${settlement.id}/remind`, storeId, { method: 'POST', body: JSON.stringify({}) })
      message.success('已提醒平台财务尽快打款。')
      await load(pagination.page, pagination.page_size)
    } catch (error) {
      message.error(fail(error, '提醒失败。'))
    }
  }

  const columns: ColumnsType<ManagerSettlement> = [
    { title: '对账单号', dataIndex: 'batch_no', width: 200 },
    { title: '账期', key: 'period', width: 200, render: (_, row) => `${row.period_start ?? '—'} ~ ${row.period_end ?? '—'}` },
    { title: '订单项', dataIndex: 'item_count', width: 90 },
    { title: '应结金额', dataIndex: 'net_amount', width: 130, render: (value: number) => `¥${yuan(value)}` },
    { title: '状态', dataIndex: 'status', width: 110, render: (value: string) => <Tag>{settlementStatusLabels[value] ?? value}</Tag> },
    { title: '已提醒', dataIndex: 'payment_reminded_at', width: 170, render: formatTime },
    {
      title: '操作',
      key: 'action',
      width: 110,
      render: (_, row) => (
        ['paid', 'void'].includes(row.status)
          ? <Typography.Text type="secondary">—</Typography.Text>
          : <Button size="small" onClick={() => void remind(row)}>提醒打款</Button>
      ),
    },
  ]

  const unbilledData = useMemo(() => unbilled as { item_count?: number; net_amount?: number } | null, [unbilled])

  return (
    <>
      <Space style={{ marginBottom: 12 }}>
        {unbilledData && (
          <Typography.Text type="secondary">
            待生成对账：{unbilledData.item_count ?? 0} 个订单项，预估应结 ¥{yuan(unbilledData.net_amount)}
          </Typography.Text>
        )}
        <Button icon={<ReloadOutlined />} onClick={() => void load(pagination.page, pagination.page_size)}>刷新</Button>
      </Space>
      <Table<ManagerSettlement>
        rowKey="id"
        size="small"
        loading={loading}
        columns={columns}
        dataSource={items}
        pagination={{
          current: pagination.page,
          pageSize: pagination.page_size,
          total: pagination.total,
          onChange: (page, pageSize) => void load(page, pageSize),
        }}
      />
    </>
  )
}
