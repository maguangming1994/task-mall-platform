import { Button, Descriptions, Drawer, Form, Input, Modal, Select, Table, Tabs, Timeline, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  cancelManagedOrder,
  createManagedFulfillment,
  getManagedOrder,
  listManagedOrders,
  printAdminStoreOrder,
  type ManagedOrder,
  type ManagedOrderSummary,
  type ManagedOrderTab,
} from '../../api/admin'
import { Links, PageHead, Pill, StatCard, UCell, type PillTone } from '../../components/xq'
import { businessLabel, fulfillmentLabel, orderStatusLabels } from '../../constants/businessLabels'
import { navigate } from '../../routes'
import { useAdminAuth } from '../auth/AdminAuthContext'

const formatMoney = (cents = 0) => `¥${(cents / 100).toFixed(2)}`
const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const statusTone: Record<string, PillTone> = {
  pending_payment: 'orange',
  pending_fulfillment: 'blue',
  partially_fulfilled: 'blue',
  shipped: 'blue',
  delivered: 'blue',
  fulfilled: 'blue',
  completed: 'green',
  cancelled: 'gray',
  closed: 'gray',
  refund_processing: 'orange',
  refunded: 'gray',
  partially_refunded: 'gray',
}

const deliveryTone: Record<string, PillTone> = {
  pending: 'orange', awaiting_confirmation: 'orange', accepted: 'blue', arrived: 'blue',
  picked_up: 'blue', delivering: 'blue', delivered: 'green', cancelled: 'gray',
  refunded: 'gray', exception: 'orange', timeout: 'orange',
}

const orderTabs: Array<{ key: ManagedOrderTab; label: string }> = [
  { key: 'all', label: '全部' },
  { key: 'pending_payment', label: '待付款' },
  { key: 'pending_fulfillment', label: '已付款 · 待履约' },
  { key: 'shipped', label: '已发货' },
  { key: 'completed', label: '已完成' },
  { key: 'after_sale', label: '售后 · 退款' },
  { key: 'store_delivery', label: '门店配送' },
]

const fulfillable = (order: ManagedOrder) =>
  order.store_fulfillment_mode !== 'delivery' &&
  ['pending_fulfillment', 'partially_fulfilled'].includes(order.status) &&
  order.items.some((item) => item.remaining_fulfillment_quantity > 0)

const cancellable = (order: ManagedOrder) =>
  order.status === 'pending_payment' || (order.status === 'pending_fulfillment' && !order.shipped_at)

const printableReceipt = (order: ManagedOrder) =>
  ['pending_fulfillment', 'fulfilled', 'completed', 'partially_refunded'].includes(order.status) &&
  order.paid_at !== null

interface ShipForm {
  method: 'logistics' | 'no_logistics'
  carrier_code?: string
  tracking_no?: string
  no_logistics_reason?: string
}

function orderAddress(order: ManagedOrder) {
  const address = order.address_snapshot
  if (!address) return '无需收货地址'
  const name = String(address.recipient_name ?? address.name ?? '')
  const phone = String(address.phone_masked ?? address.phone ?? '')
  const detail = [address.province, address.city, address.district, address.detail].filter(Boolean).join(' ')
  return [name, phone, detail].filter(Boolean).join(' · ') || '地址快照已保存'
}

export function OrdersPage() {
  const { admin } = useAdminAuth()
  const canPrintReceipt = admin?.permissions.includes('store.printer_manage') ?? false
  const canViewDelivery = Boolean(admin?.permissions.includes('yunlaba.view') || admin?.permissions.includes('yunlaba.manage'))
  const [items, setItems] = useState<ManagedOrder[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [tab, setTab] = useState<ManagedOrderTab>('all')
  const [summary, setSummary] = useState<ManagedOrderSummary | null>(null)
  const [keywordInput, setKeywordInput] = useState('')
  const [keyword, setKeyword] = useState('')
  const [detail, setDetail] = useState<ManagedOrder | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [shipTarget, setShipTarget] = useState<ManagedOrder | null>(null)
  const [shipForm] = Form.useForm<ShipForm>()
  const shipMethod = Form.useWatch('method', shipForm)
  const [cancelTarget, setCancelTarget] = useState<ManagedOrder | null>(null)
  const [cancelReason, setCancelReason] = useState('')
  const [cancelling, setCancelling] = useState(false)
  const [printingId, setPrintingId] = useState<string | null>(null)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listManagedOrders({ keyword, tab, page, page_size: 10 })
      setItems(result.items)
      setSummary(result.summary ?? null)
      setTotal(result.pagination?.total ?? result.items.length)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '订单列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, tab, page, messageApi])

  useEffect(() => { void load() }, [load])

  const openDetail = async (order: ManagedOrder) => {
    setDetail(order)
    setDetailLoading(true)
    try {
      setDetail(await getManagedOrder(order.id))
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '订单详情加载失败。')
    } finally {
      setDetailLoading(false)
    }
  }

  const ship = async (values: ShipForm) => {
    if (!shipTarget) return
    const shipItems = shipTarget.items
      .filter((item) => item.remaining_fulfillment_quantity > 0)
      .map((item) => ({ order_item_id: item.id, quantity: item.remaining_fulfillment_quantity }))
    if (!shipItems.length) return messageApi.warning('该订单没有可发货的商品。')
    setSubmitting(true)
    try {
      await createManagedFulfillment(shipTarget.id, {
        method: values.method,
        carrier_code: values.carrier_code,
        tracking_no: values.tracking_no,
        no_logistics_reason: values.no_logistics_reason,
        items: shipItems,
      })
      messageApi.success('发货成功。')
      setShipTarget(null)
      shipForm.resetFields()
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '发货失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const submitCancel = async () => {
    if (!cancelTarget) return
    setCancelling(true)
    try {
      const updated = await cancelManagedOrder(cancelTarget.id, cancelReason.trim())
      messageApi.success(
        updated.status === 'refunded'
          ? '订单已取消并完成退款。'
          : updated.status === 'refund_processing'
            ? '订单已取消，退款处理中。'
            : '订单已取消。',
      )
      setCancelTarget(null)
      setCancelReason('')
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '取消订单失败。')
    } finally {
      setCancelling(false)
    }
  }

  const reprintReceipt = async (order: ManagedOrder) => {
    setPrintingId(order.id)
    try {
      await printAdminStoreOrder(order.id)
      messageApi.success('小票已重新提交打印。')
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '小票打印失败。')
    } finally {
      setPrintingId(null)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="订单管理" />

      <div className="xq-stats" style={{ marginBottom: 16 }}>
        <StatCard title="订单总数" value={summary?.total ?? 0} delta="当前筛选范围" />
        <StatCard title="待付款" value={summary?.tab_counts.pending_payment ?? 0} delta="等待买家支付" valueColor="var(--xq-warning)" />
        <StatCard title="待履约" value={summary?.pending_fulfillment ?? 0} delta="待发货 / 待配送" />
        <StatCard title="已付金额" value={formatMoney(summary?.paid_cash_amount ?? 0)} delta={`已退款 ${formatMoney(summary?.refunded_cash_amount ?? 0)}`} />
      </div>

      <div className="xq-card" style={{ marginBottom: 16, padding: '0 16px' }}>
        <Tabs
          activeKey={tab}
          onChange={(value) => { setTab(value as ManagedOrderTab); setPage(1) }}
          items={orderTabs.map((item) => ({ key: item.key, label: `${item.label} ${summary?.tab_counts[item.key] ?? 0}` }))}
        />
      </div>
      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Input
          placeholder="订单号/用户"
          style={{ maxWidth: 220 }}
          value={keywordInput}
          onChange={(event) => setKeywordInput(event.target.value)}
          onPressEnter={() => { setKeyword(keywordInput.trim()); setPage(1) }}
          allowClear
        />
        <Button type="primary" onClick={() => { setKeyword(keywordInput.trim()); setPage(1) }}>查询</Button>
        <Button onClick={() => { setTab('all'); setKeywordInput(''); setKeyword(''); setPage(1) }}>重置</Button>
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          dataSource={items}
          pagination={{
            current: page,
            pageSize: 10,
            total,
            showTotal: (value) => `共 ${value} 条`,
            onChange: (next) => setPage(next),
          }}
          columns={[
            { title: '订单号', dataIndex: 'order_no', render: (value: string) => <span style={{ fontWeight: 600 }}>{value}</span> },
            {
              title: '买家',
              render: (_: unknown, order: ManagedOrder) => (
                <UCell name={order.user.nickname || '用户'} sub={`ID:${order.user.id}`} />
              ),
            },
            {
              title: '商品',
              render: (_: unknown, order: ManagedOrder) => {
                const first = order.items[0]
                if (!first) return '—'
                const extra = order.items.length - 1
                return `${first.product_name} x${first.quantity}${extra > 0 ? ` 等${order.items.length}件` : ''}`
              },
            },
            {
              title: '金额',
              render: (_: unknown, order: ManagedOrder) => (
                <span>
                  {formatMoney(order.payable_cash_amount)}
                  {order.payable_points > 0 && <span style={{ color: '#6b7280', fontSize: 12 }}> + {order.payable_points} 积分</span>}
                </span>
              ),
            },
            {
              title: '订单状态',
              render: (_: unknown, order: ManagedOrder) => (
                <Pill tone={statusTone[order.status] ?? 'gray'}>{businessLabel(orderStatusLabels, order.status)}</Pill>
              ),
            },
            {
              title: '配送状态',
              render: (_: unknown, order: ManagedOrder) => {
                if (order.delivery) return <Pill tone={deliveryTone[order.delivery.status] ?? 'gray'}>{order.delivery.status_label}</Pill>
                if (order.store_fulfillment_mode === 'delivery') return <Pill tone="orange">未生成配送单</Pill>
                return '—'
              },
            },
            { title: '下单时间', dataIndex: 'created_at', render: (value: string) => formatDate(value) },
            {
              title: '操作',
              render: (_: unknown, order: ManagedOrder) => (
                <Links items={[
                  { label: '详情', onClick: () => void openDetail(order) },
                  canViewDelivery && order.delivery ? { label: '配送管理', onClick: () => navigate(`/yunlaba/deliveries?tab=deliveries&delivery_id=${encodeURIComponent(order.delivery!.id)}`) } : false,
                  fulfillable(order) && { label: '发货', onClick: () => { shipForm.resetFields(); shipForm.setFieldsValue({ method: order.fulfillment_type === 'no_logistics' ? 'no_logistics' : 'logistics' }); setShipTarget(order) } },
                  canPrintReceipt && printableReceipt(order) && { label: printingId === order.id ? '打印中' : '重打小票', onClick: () => void reprintReceipt(order) },
                  cancellable(order) && { label: '取消订单', danger: true, onClick: () => { setCancelReason(''); setCancelTarget(order) } },
                ]} />
              ),
            },
          ]}
        />
      </div>

      <Drawer
        title={detail ? `订单详情 · ${detail.order_no}` : '订单详情'}
        width={560}
        open={detail !== null}
        onClose={() => setDetail(null)}
        loading={detailLoading}
        extra={detail?.delivery && canViewDelivery ? <Button size="small" onClick={() => navigate(`/yunlaba/deliveries?tab=deliveries&delivery_id=${encodeURIComponent(detail.delivery!.id)}`)}>配送管理</Button> : null}
      >
        {detail && (
          <>
            <Descriptions
              column={1}
              size="small"
              bordered
              items={[
                { key: 'status', label: '订单状态', children: <Pill tone={statusTone[detail.status] ?? 'gray'}>{businessLabel(orderStatusLabels, detail.status)}</Pill> },
                { key: 'buyer', label: '买家', children: `${detail.user.nickname}（ID:${detail.user.id}）` },
                { key: 'fulfillment', label: '履约方式', children: fulfillmentLabel(detail.fulfillment_type, detail.store_fulfillment_mode) },
                { key: 'delivery', label: '配送状态', children: detail.delivery
                  ? <Pill tone={deliveryTone[detail.delivery.status] ?? 'gray'}>{detail.delivery.status_label}</Pill>
                  : detail.store_fulfillment_mode === 'delivery' ? <Pill tone="orange">未生成配送单</Pill> : '—' },
                { key: 'rider', label: '配送骑手', children: detail.delivery ? [detail.delivery.rider_name, detail.delivery.rider_phone].filter(Boolean).join(' · ') || '—' : '—' },
                { key: 'last_delivery_event', label: '最近配送事件', children: detail.delivery ? formatDate(detail.delivery.last_event_at) : '—' },
                { key: 'amount', label: '应付金额', children: `${formatMoney(detail.payable_cash_amount)}${detail.payable_points > 0 ? ` + ${detail.payable_points} 积分` : ''}` },
                { key: 'address', label: '收货信息', children: orderAddress(detail) },
                { key: 'created', label: '下单时间', children: formatDate(detail.created_at) },
                { key: 'paid', label: '支付时间', children: formatDate(detail.paid_at) },
              ]}
            />
            <p className="xq-card-title" style={{ marginTop: 20 }}>商品清单</p>
            <Table
              rowKey="id"
              size="small"
              dataSource={detail.items}
              pagination={false}
              columns={[
                { title: '商品', dataIndex: 'product_name' },
                { title: '规格', render: (_: unknown, item) => <>{item.sku_name}{item.options_text ? <><br /><span style={{ color: '#8c8c8c' }}>{item.options_text}</span></> : null}</> },
                { title: '数量', dataIndex: 'quantity', width: 70 },
                { title: '单价', render: (_: unknown, item) => item.unit_cash_amount ? formatMoney(item.unit_cash_amount) : `${item.unit_points} 积分`, width: 100 },
              ]}
            />
            {detail.status_changes && detail.status_changes.length > 0 && (
              <>
                <p className="xq-card-title" style={{ marginTop: 20 }}>订单时间线</p>
                <Timeline
                  items={detail.status_changes.map((change) => ({
                    children: (
                      <>
                        <b>{businessLabel(orderStatusLabels, change.to_status)}</b>
                        <br />
                        <span style={{ color: '#6b7280', fontSize: 12 }}>{change.reason} · {formatDate(change.created_at)}</span>
                      </>
                    ),
                  }))}
                />
              </>
            )}
          </>
        )}
      </Drawer>

      <Modal
        title={shipTarget ? `订单发货 · ${shipTarget.order_no}` : '订单发货'}
        open={shipTarget !== null}
        onCancel={() => setShipTarget(null)}
        onOk={() => shipForm.submit()}
        okText="确认发货"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <Form form={shipForm} layout="vertical" onFinish={ship} initialValues={{ method: 'logistics' }}>
          <Form.Item name="method" label="履约方式" rules={[{ required: true }]}>
            <Select options={[{ value: 'logistics', label: '物流配送' }, { value: 'no_logistics', label: '无需物流' }]} />
          </Form.Item>
          {shipMethod === 'logistics' && (
            <>
              <Form.Item name="carrier_code" label="承运商编码" rules={[{ required: true, message: '请填写承运商编码' }]}>
                <Input placeholder="例如 SF / ZTO / YTO" />
              </Form.Item>
              <Form.Item name="tracking_no" label="物流单号" rules={[{ required: true, message: '请填写物流单号' }]}>
                <Input placeholder="请输入物流单号" />
              </Form.Item>
            </>
          )}
          {shipMethod === 'no_logistics' && (
            <Form.Item name="no_logistics_reason" label="无需物流原因" rules={[{ required: true, min: 4, message: '请填写无需物流原因' }]}>
              <Input.TextArea rows={3} placeholder="例如 线下交付、到店自取" />
            </Form.Item>
          )}
        </Form>
      </Modal>

      <Modal
        title={cancelTarget ? `取消订单 · ${cancelTarget.order_no}` : '取消订单'}
        open={cancelTarget !== null}
        onCancel={() => setCancelTarget(null)}
        onOk={() => void submitCancel()}
        okText="确认取消"
        cancelText="返回"
        okButtonProps={{ danger: true }}
        confirmLoading={cancelling}
        destroyOnHidden
      >
        <p style={{ marginTop: 0, color: '#6b7280' }}>
          {cancelTarget?.status === 'pending_payment'
            ? '取消后将释放该订单占用的库存、积分与优惠券。'
            : '该订单已付款，取消后将自动发起全额退款，退款完成前订单不可发货。'}
        </p>
        <Input.TextArea
          rows={3}
          maxLength={200}
          showCount
          value={cancelReason}
          onChange={(event) => setCancelReason(event.target.value)}
          placeholder="请填写取消原因（选填）"
        />
      </Modal>
    </div>
  )
}
