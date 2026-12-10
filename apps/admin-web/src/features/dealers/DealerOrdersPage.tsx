import { Button, Card, Form, Input, Modal, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { ApiError, verifyAdminRecent } from '../../api/admin'
import {
  confirmDealerOrderPayment,
  listPlatformDealerOrders,
  printDealerOrder,
  type DealerOrder,
  type DealerOrderList,
} from '../../api/dealerProcurement'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { useAdminAuth } from '../auth/AdminAuthContext'

const levelNames = { province: '省级', city: '市级', district: '区县级' }
const statusMeta = {
  pending_payment: { label: '待付款', color: 'warning' },
  paid: { label: '待发货', color: 'success' },
  shipped: { label: '已发货', color: 'processing' },
  cancelled: { label: '已取消', color: 'default' },
}
const dealerOrderStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  ...Object.entries(statusMeta).map(([value, item]) => ({ key: value, label: item.label })),
]
const printStatusMeta: Record<string, { label: string; color: string }> = {
  pending: { label: '打印中', color: 'processing' },
  printed: { label: '已打印', color: 'success' },
  failed: { label: '打印失败', color: 'error' },
}
const timeText = (value: string | null | undefined) => value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

type PaymentForm = {
  payment_reference: string
  reason: string
  current_password: string
  mfa_code?: string
}

export function DealerOrdersPage() {
  const { admin } = useAdminAuth()
  const canConfirm = admin?.permissions.includes('dealer.order_manage') ?? false
  const canPrint = (admin?.permissions.includes('dealer.printer_manage') || admin?.permissions.includes('dealer.ship_manage')) ?? false
  const [data, setData] = useState<DealerOrderList | null>(null)
  const [keyword, setKeyword] = useState('')
  const [filters, setFilters] = useState({ keyword: '', status: '', page: 1, page_size: 20 })
  const [target, setTarget] = useState<DealerOrder | null>(null)
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [printingId, setPrintingId] = useState<string | null>(null)
  const [form] = Form.useForm<PaymentForm>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await listPlatformDealerOrders(filters))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '经销商进货单加载失败。')
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  useEffect(() => { void load() }, [load])

  const confirm = async (values: PaymentForm) => {
    if (!target) return
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      await confirmDealerOrderPayment(target.id, { payment_reference: values.payment_reference, reason: values.reason })
      messageApi.success('已确认线下收款，库存已转为实际出库。')
      setTarget(null)
      form.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '确认收款失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const printReceipt = async (order: DealerOrder) => {
    setPrintingId(order.id)
    try {
      await printDealerOrder(order.id)
      messageApi.success('小票已发送打印。')
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '打印小票失败。')
    } finally {
      setPrintingId(null)
    }
  }

  return <div className="xq-page">
    {contextHolder}
    <ListPageHeader
      title="经销商订单"
      loading={loading}
      stats={[
        { title: '进货单总数', value: data?.summary?.total ?? 0, delta: '当前筛选范围' },
        { title: '待收款', value: `¥${((data?.summary?.pending_payment_amount_cents ?? 0) / 100).toFixed(2)}`, delta: '待付款进货单合计', valueColor: 'var(--xq-danger)' },
        { title: '本页应收货款', value: `¥${((data?.items ?? []).reduce((sum, order) => sum + order.purchase_amount, 0) / 100).toFixed(2)}`, delta: '当前页合计' },
      ]}
      tabs={dealerOrderStatusTabs}
      activeTab={filters.status || 'all'}
      tabCounts={data?.summary?.tab_counts ?? {}}
      onTabChange={(key) => setFilters((current) => ({ ...current, status: key === 'all' ? '' : key, page: 1 }))}
    />
    <Typography.Paragraph type="secondary" style={{ marginTop: -8, marginBottom: 16 }}>
      管理经销商向平台提交的进货单：确认收款、查看物流、补打发货小票。
    </Typography.Paragraph>

    <Card variant="borderless" className="campus-filter-card">
      <Space wrap>
        <Input.Search allowClear value={keyword} onChange={(event) => setKeyword(event.target.value)} onSearch={(value) => setFilters((current) => ({ ...current, keyword: value.trim(), page: 1 }))} placeholder="进货单号 / 经销商账号 / 姓名" style={{ width: 320 }} />
        <Button onClick={() => { setKeyword(''); setFilters({ keyword: '', status: '', page: 1, page_size: 20 }) }}>重置</Button>
      </Space>
    </Card>

    <Card variant="borderless" className="campus-table-card">
      <Table
        rowKey="id"
        loading={loading}
        dataSource={data?.items ?? []}
        scroll={{ x: 1650 }}
        expandable={{ expandedRowRender: (order) => <Space direction="vertical">
          {order.items.map((item) => <span key={item.id}>{item.product_name} / {item.sku_name} × {item.quantity}，零售单价 ¥{(item.retail_unit_amount / 100).toFixed(2)}，进货单价 ¥{(item.purchase_unit_amount / 100).toFixed(2)}</span>)}
          <Typography.Text>收货信息：{order.recipient_name} · {order.recipient_phone} · {order.shipping_address}</Typography.Text>
          {order.remark && <Typography.Text type="secondary">备注：{order.remark}</Typography.Text>}
          {order.payment_reference && <Typography.Text type="secondary">转账流水：{order.payment_reference}</Typography.Text>}
          {order.tracking_no && <Typography.Text type="secondary">物流：{order.carrier_name ?? '快递'} · {order.tracking_no}{order.shipped_at ? ` · ${timeText(order.shipped_at)}` : ''}{order.shipped_by ? ` · 发货人 ${order.shipped_by.display_name}` : ''}</Typography.Text>}
        </Space> }}
        pagination={{
          current: data?.pagination.page ?? 1,
          pageSize: data?.pagination.page_size ?? 20,
          total: data?.pagination.total ?? 0,
          showTotal: (total) => `共 ${total} 张进货单`,
          onChange: (page, pageSize) => setFilters((current) => ({ ...current, page, page_size: pageSize })),
        }}
        columns={[
          { title: '进货单号', dataIndex: 'order_no', width: 230, fixed: 'left' },
          { title: '经销商', width: 180, render: (_, row) => <><Typography.Text strong>{row.dealer.display_name}</Typography.Text><span className="table-subline">{row.dealer.account}</span></> },
          { title: '进货等级 / 折扣', width: 155, render: (_, row) => `${levelNames[row.dealer_level]} · ${(row.discount_bps / 1000).toFixed(2)} 折` },
          { title: '零售合计', dataIndex: 'retail_amount', width: 120, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
          { title: '应收进货款', dataIndex: 'purchase_amount', width: 130, render: (value: number) => <Typography.Text strong type="danger">¥{(value / 100).toFixed(2)}</Typography.Text> },
          { title: '状态', dataIndex: 'status', width: 100, render: (status: keyof typeof statusMeta) => <Tag color={statusMeta[status].color}>{statusMeta[status].label}</Tag> },
          { title: '物流', width: 190, render: (_, row) => row.tracking_no ? <><Typography.Text>{row.carrier_name ?? '快递'}</Typography.Text><span className="table-subline">{row.tracking_no}</span></> : <Typography.Text type="secondary">待发货</Typography.Text> },
          { title: '小票', width: 100, render: (_, row) => { const meta = row.print ? printStatusMeta[row.print.status] : null; return meta ? <Tag color={meta.color}>{meta.label}</Tag> : <Typography.Text type="secondary">未打印</Typography.Text> } },
          { title: '创建时间', dataIndex: 'created_at', width: 175, render: (value: string) => new Date(value).toLocaleString('zh-CN') },
          { title: '操作', fixed: 'right', width: 160, render: (_, row) => <Space size={6}>
            {row.status === 'pending_payment' && canConfirm && <Button type="primary" size="small" onClick={() => { setTarget(row); form.setFieldsValue({ reason: '核对经销商线下转账无误', current_password: '', mfa_code: '', payment_reference: '' }) }}>确认收款</Button>}
            {(row.status === 'paid' || row.status === 'shipped') && canPrint && <Button size="small" loading={printingId === row.id} onClick={() => void printReceipt(row)}>打印小票</Button>}
            {row.status !== 'pending_payment' && !canPrint && <Typography.Text type="secondary">—</Typography.Text>}
          </Space> },
        ]}
      />
    </Card>

    <Modal title={`确认收款${target ? ` · ${target.order_no}` : ''}`} open={Boolean(target)} onCancel={() => setTarget(null)} onOk={() => form.submit()} confirmLoading={submitting} okText="验证并确认收款" width={600} destroyOnHidden>
      {target && <Typography.Paragraph>经销商：{target.dealer.display_name}；应收进货款：<Typography.Text strong type="danger">¥{(target.purchase_amount / 100).toFixed(2)}</Typography.Text></Typography.Paragraph>}
      <Form form={form} layout="vertical" onFinish={confirm}>
        <Form.Item name="payment_reference" label="线下转账流水号" rules={[{ required: true, min: 4 }]}><Input placeholder="银行或第三方支付流水号" /></Form.Item>
        <Form.Item name="reason" label="确认说明" rules={[{ required: true, min: 4 }]}><Input.TextArea rows={2} /></Form.Item>
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
        {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
      </Form>
    </Modal>
  </div>
}
