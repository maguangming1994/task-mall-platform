import { Button, DatePicker, Descriptions, Drawer, Input, Select, Space, Table, Tooltip, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  listAdminStoreOrders,
  listAdminStores,
  printAdminStoreOrder,
  type AdminStore,
  type AdminStoreOrder,
  type AdminStoreOrderItem,
  type AdminStoreOrderSummary,
} from '../../api/admin'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { Links, Pill, UCell, type PillTone } from '../../components/xq'
import { businessLabel, fulfillmentLabel, orderStatusLabels } from '../../constants/businessLabels'
import { useAdminAuth } from '../auth/AdminAuthContext'

const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const formatDate = (value: string | null | undefined) =>
  value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

const printReasonLabels: Record<string, string> = {
  no_store_items: '无门店商品',
  mixed_items: '含非门店商品',
  multi_store: '多门店订单',
  unpaid: '未支付',
  no_printer: '未配置小票机',
}

const printStatusLabels: Record<string, string> = {
  not_printed: '未打印',
  pending: '打印中',
  printed: '已打印',
  failed: '打印失败',
}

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

const stageTone: Record<string, PillTone> = {
  pending_payment: 'orange',
  ready: 'orange',
  accepted: 'blue',
  arrived: 'blue',
  picked_up: 'blue',
  delivering: 'blue',
  delivered: 'green',
  completed: 'green',
  cancelled: 'gray',
  refunded: 'gray',
  partially_refunded: 'gray',
  delivery_cancelled: 'gray',
  delivery_refunded: 'gray',
  delivery_exception: 'orange',
  delivery_timeout: 'orange',
}

const emptyStoreOrderSummary: AdminStoreOrderSummary = { total: 0, tab_counts: {}, paid_cash_amount_cents: 0 }

const storeOrderStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  ...Object.entries(orderStatusLabels).map(([value, label]) => ({ key: value, label })),
]

export function StoreOrdersPage() {
  const { admin } = useAdminAuth()
  const canPrint = admin?.permissions.includes('store.printer_manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<AdminStoreOrder[]>([])
  const [total, setTotal] = useState(0)
  const [summary, setSummary] = useState<AdminStoreOrderSummary>(emptyStoreOrderSummary)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [stores, setStores] = useState<AdminStore[]>([])
  const [storeId, setStoreId] = useState(() => {
    const hash = window.location.hash.replace(/^#/, '')
    const query = hash.split('?')[1] ?? ''
    return new URLSearchParams(query).get('store_id') ?? ''
  })
  const [status, setStatus] = useState('')
  const [keywordInput, setKeywordInput] = useState('')
  const [keyword, setKeyword] = useState('')
  const [range, setRange] = useState<[string, string] | null>(null)
  const [pickerKey, setPickerKey] = useState(0)
  const [detail, setDetail] = useState<AdminStoreOrder | null>(null)
  const [printingId, setPrintingId] = useState<string | null>(null)

  useEffect(() => {
    listAdminStores({ page: 1, page_size: 100 })
      .then((result) => setStores(result.items))
      .catch(() => setStores([]))
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminStoreOrders({
        store_id: storeId || undefined,
        status: status || undefined,
        keyword: keyword || undefined,
        created_from: range?.[0],
        created_to: range?.[1],
        page,
        page_size: 10,
      })
      setItems(result.items)
      setSummary(result.summary)
      setTotal(result.pagination.total)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '门店订单加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, messageApi, page, range, status, storeId])

  useEffect(() => { void load() }, [load])

  const printReceipt = async (order: AdminStoreOrder) => {
    setPrintingId(order.id)
    try {
      await printAdminStoreOrder(order.id)
      messageApi.success('门店小票已重打。')
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '打印小票失败。')
    } finally {
      setPrintingId(null)
    }
  }

  const reset = () => {
    setStoreId('')
    setStatus('')
    setKeywordInput('')
    setKeyword('')
    setRange(null)
    setPickerKey((value) => value + 1)
    setPage(1)
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="门店订单"
        extra={<Pill tone="blue">跨门店查询 · 金额与商品明细</Pill>}
        loading={loading}
        stats={[
          { title: '订单总数', value: summary.total, delta: '当前筛选范围' },
          { title: '门店金额', value: money(summary.paid_cash_amount_cents ?? 0), delta: '当前筛选范围合计' },
          { title: '本页门店金额', value: money(items.reduce((sum, order) => sum + order.store_amount, 0)), delta: '当前页合计' },
        ]}
        tabs={storeOrderStatusTabs}
        activeTab={status || 'all'}
        tabCounts={summary.tab_counts}
        onTabChange={(key) => { setStatus(key === 'all' ? '' : key); setPage(1) }}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={storeId || 'all'}
          style={{ minWidth: 200 }}
          showSearch
          optionFilterProp="label"
          onChange={(value) => { setStoreId(value === 'all' ? '' : value); setPage(1) }}
          options={[
            { value: 'all', label: '全部门店' },
            ...stores.map((store) => ({ value: store.id, label: store.name })),
          ]}
        />
        <DatePicker.RangePicker
          key={pickerKey}
          onChange={(_, strings) => {
            const [from, to] = strings
            setRange(from && to ? [from, to] : null)
            setPage(1)
          }}
        />
        <Input
          placeholder="订单号/用户昵称"
          style={{ maxWidth: 220 }}
          value={keywordInput}
          onChange={(event) => setKeywordInput(event.target.value)}
          onPressEnter={() => { setKeyword(keywordInput.trim()); setPage(1) }}
          allowClear
        />
        <Button type="primary" onClick={() => { setKeyword(keywordInput.trim()); setPage(1) }}>查询</Button>
        <Button onClick={reset}>重置</Button>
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
            { title: '订单号', dataIndex: 'order_no', width: 190, render: (value: string) => <span style={{ fontWeight: 600 }}>{value}</span> },
            { title: '门店', width: 180, render: (_, order: AdminStoreOrder) => order.store_names.join('、') || '—' },
            {
              title: '买家',
              width: 160,
              render: (_, order: AdminStoreOrder) => (
                <UCell name={order.user.nickname || '用户'} sub={order.user.id ? `ID:${order.user.id}` : undefined} />
              ),
            },
            {
              title: '商品',
              render: (_, order: AdminStoreOrder) => {
                const first = order.items[0]
                if (!first) return '—'
                const extra = order.items.length - 1
                return `${first.product_name} x${first.quantity}${extra > 0 ? ` 等${order.items.length}件` : ''}`
              },
            },
            {
              title: '门店金额',
              width: 150,
              render: (_, order: AdminStoreOrder) => (
                <div>
                  <span style={{ fontWeight: 600 }}>{money(order.store_amount)}</span>
                  {order.store_refunded_amount > 0 && (
                    <span style={{ display: 'block', color: '#9ca3af', fontSize: 12 }}>已退 {money(order.store_refunded_amount)}</span>
                  )}
                </div>
              ),
            },
            {
              title: '状态',
              width: 150,
              render: (_, order: AdminStoreOrder) => (
                <div>
                  <Pill tone={stageTone[order.fulfillment_stage?.code ?? order.status] ?? statusTone[order.status] ?? 'gray'}>
                    {order.status_label ?? businessLabel(orderStatusLabels, order.status)}
                  </Pill>
                  {order.delivery && (
                    <span style={{ display: 'block', marginTop: 2, color: '#6b7280', fontSize: 12 }}>
                      {order.delivery.status_label}
                      {order.delivery.rider_name ? ` · ${order.delivery.rider_name}` : ''}
                    </span>
                  )}
                </div>
              ),
            },
            {
              title: '小票',
              width: 120,
              render: (_, order: AdminStoreOrder) => {
                const print = order.print
                if (!print) return '—'
                if (!print.eligible) {
                  return (
                    <span title={printReasonLabels[print.reason ?? ''] ?? '当前订单暂不支持打印'}>
                      <Pill tone="gray">不可打印</Pill>
                    </span>
                  )
                }
                const label = printStatusLabels[print.status] ?? print.status
                const tone: PillTone = print.status === 'printed' ? 'green' : print.status === 'failed' ? 'orange' : print.status === 'pending' ? 'blue' : 'gray'
                return <span title={print.error_message || print.printer_name || ''}><Pill tone={tone}>{label}</Pill></span>
              },
            },
            { title: '下单时间', width: 180, dataIndex: 'created_at', render: (value: string) => formatDate(value) },
            {
              title: '操作',
              width: 220,
              render: (_, order: AdminStoreOrder) => (
                <Space size={8}>
                  <Links items={[{ label: '详情', onClick: () => setDetail(order) }]} />
                  {canPrint ? (
                    <Tooltip title={order.print?.eligible ? (order.print.error_message || '重新打印该订单小票') : (printReasonLabels[order.print?.reason ?? ''] ?? '当前订单暂不支持打印')}>
                      <Button
                        size="small"
                        type="primary"
                        ghost
                        loading={printingId === order.id}
                        disabled={!order.print?.eligible}
                        onClick={() => void printReceipt(order)}
                      >
                        重打订单
                      </Button>
                    </Tooltip>
                  ) : null}
                </Space>
              ),
            },
          ]}
        />
      </div>

      <Drawer title={detail ? `门店订单 · ${detail.order_no}` : '门店订单'} width={640} open={detail !== null} onClose={() => setDetail(null)}>
        {detail && (
          <>
            <Descriptions
              column={1}
              size="small"
              bordered
              items={[
                { key: 'status', label: '订单状态', children: <Pill tone={stageTone[detail.fulfillment_stage?.code ?? detail.status] ?? statusTone[detail.status] ?? 'gray'}>{detail.status_label ?? businessLabel(orderStatusLabels, detail.status)}</Pill> },
                {
                  key: 'delivery',
                  label: '配送进度',
                  children: detail.delivery
                    ? `${detail.delivery.status_label}${detail.delivery.rider_name ? ` · ${detail.delivery.rider_name}` : ''}${detail.delivery.rider_phone ? `（${detail.delivery.rider_phone}）` : ''}`
                    : '—',
                },
                { key: 'stores', label: '门店', children: detail.store_names.join('、') || '—' },
                { key: 'buyer', label: '买家', children: detail.user.id ? `${detail.user.nickname || '用户'}（ID:${detail.user.id}）` : (detail.user.nickname || '用户') },
                { key: 'fulfillment', label: '履约方式', children: fulfillmentLabel(detail.fulfillment_type, (detail as { store_fulfillment_mode?: string | null }).store_fulfillment_mode) },
                { key: 'amount', label: '门店实付金额', children: money(detail.store_amount) },
                { key: 'package', label: '餐盒费', children: money(detail.package_fee_amount) },
                { key: 'packing', label: '打包费', children: money(detail.packing_fee_amount) },
                { key: 'refunded', label: '门店已退金额', children: money(detail.store_refunded_amount) },
                { key: 'created', label: '下单时间', children: formatDate(detail.created_at) },
                { key: 'paid', label: '支付时间', children: formatDate(detail.paid_at) },
                {
                  key: 'print',
                  label: '小票',
                  children: (
                    <Space>
                      {detail.print?.eligible
                        ? <Pill tone={detail.print.status === 'printed' ? 'green' : detail.print.status === 'failed' ? 'orange' : 'gray'}>{printStatusLabels[detail.print.status] ?? detail.print.status}</Pill>
                        : <Pill tone="gray">不可打印（{printReasonLabels[detail.print?.reason ?? ''] ?? '不支持'}）</Pill>}
                      {canPrint && detail.print?.eligible ? (
                        <Button size="small" loading={printingId === detail.id} onClick={() => void printReceipt(detail)}>重打订单</Button>
                      ) : null}
                    </Space>
                  ),
                },
              ]}
            />
            <p className="xq-card-title" style={{ marginTop: 20 }}>商品明细</p>
            <Table
              rowKey="id"
              size="small"
              dataSource={detail.items}
              pagination={false}
              columns={[
                { title: '门店', dataIndex: ['store', 'name'], width: 150, render: (value: string | null) => value || '—' },
                { title: '商品', dataIndex: 'product_name' },
                { title: '规格', render: (_: unknown, item) => <>{item.sku_name || '—'}{item.options_text ? <><br /><span style={{ color: '#8c8c8c' }}>{item.options_text}</span></> : null}</> },
                { title: '数量', dataIndex: 'quantity', width: 70 },
                { title: '实付', width: 110, render: (_: unknown, item: AdminStoreOrderItem) => money(item.paid_cash_amount) },
                { title: '已退', width: 110, render: (_: unknown, item: AdminStoreOrderItem) => money(item.refunded_cash_amount) },
              ]}
            />
          </>
        )}
      </Drawer>
    </div>
  )
}
