import { Button, Card, Descriptions, Drawer, Form, Input, Modal, Select, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { ApiError, verifyAdminRecent } from '../../api/admin'
import {
  listDealerPrinters,
  listPlatformDealerOrders,
  printDealerOrder,
  shipDealerOrder,
  type DealerOrder,
  type DealerOrderList,
} from '../../api/dealerProcurement'
import { navigate } from '../../routes'
import { useAdminAuth } from '../auth/AdminAuthContext'

const levelNames = { province: '省级', city: '市级', district: '区县级' }
const statusMeta = {
  pending_payment: { label: '待付款', color: 'warning' },
  paid: { label: '待发货', color: 'success' },
  shipped: { label: '已发货', color: 'processing' },
  cancelled: { label: '已取消', color: 'default' },
}
const printStatusMeta: Record<string, { label: string; color: string }> = {
  pending: { label: '打印中', color: 'processing' },
  printed: { label: '已打印', color: 'success' },
  failed: { label: '打印失败', color: 'error' },
}
const CARRIERS = [
  { code: 'SF', name: '顺丰速运' },
  { code: 'ZTO', name: '中通快递' },
  { code: 'YTO', name: '圆通速递' },
  { code: 'YUNDA', name: '韵达快递' },
  { code: 'JTSD', name: '极兔速递' },
  { code: 'EMS', name: 'EMS' },
  { code: 'JD', name: '京东物流' },
  { code: 'OTHER', name: '其他' },
]
const OTHER_CARRIER = '其他'
const timeText = (value: string | null | undefined) => value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

type ShipForm = {
  carrier_name: string
  carrier_other?: string
  tracking_no: string
  reason: string
  current_password: string
  mfa_code?: string
}

export function DealerShippingPage() {
  const { admin } = useAdminAuth()
  const canShip = admin?.permissions.includes('dealer.ship_manage') ?? false
  const canPrint = (admin?.permissions.includes('dealer.printer_manage') || admin?.permissions.includes('dealer.ship_manage')) ?? false
  const canManagePrinters = admin?.permissions.includes('dealer.printer_manage') ?? false

  const [data, setData] = useState<DealerOrderList | null>(null)
  const [keyword, setKeyword] = useState('')
  const [filters, setFilters] = useState({ keyword: '', status: 'paid', page: 1, page_size: 20 })
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [printingId, setPrintingId] = useState<string | null>(null)
  const [target, setTarget] = useState<DealerOrder | null>(null)
  const [detail, setDetail] = useState<DealerOrder | null>(null)
  const [printerMissing, setPrinterMissing] = useState(false)
  const [form] = Form.useForm<ShipForm>()
  const [messageApi, contextHolder] = message.useMessage()
  const carrierName = Form.useWatch('carrier_name', form)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await listPlatformDealerOrders(filters))
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '经销商发货列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [filters, messageApi])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    if (!canManagePrinters) return
    listDealerPrinters()
      .then((result) => setPrinterMissing(result.items.filter((printer) => printer.status === 'enabled').length === 0))
      .catch(() => setPrinterMissing(false))
  }, [canManagePrinters])

  const openShip = (order: DealerOrder) => {
    setTarget(order)
    form.setFieldsValue({
      carrier_name: CARRIERS[0].name,
      carrier_other: '',
      tracking_no: '',
      reason: '已核对进货单并按整单发货',
      current_password: '',
      mfa_code: '',
    })
  }

  const submitShip = async (values: ShipForm) => {
    if (!target) return
    const carrierNameValue = values.carrier_name === OTHER_CARRIER ? (values.carrier_other ?? '').trim() : values.carrier_name
    if (!carrierNameValue) {
      messageApi.warning('请填写物流公司名称。')
      return
    }
    const carrierCode = CARRIERS.find((carrier) => carrier.name === values.carrier_name)?.code ?? null
    setSubmitting(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code || undefined)
      await shipDealerOrder(target.id, {
        carrier_code: carrierCode && carrierCode !== 'OTHER' ? carrierCode : undefined,
        carrier_name: carrierNameValue,
        tracking_no: values.tracking_no.trim(),
        reason: values.reason,
      })
      messageApi.success('已标记发货，发货小票将自动打印。')
      setTarget(null)
      form.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '发货失败。')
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

  const pendingCount = useMemo(
    () => (data?.items ?? []).filter((order) => order.status === 'paid').length,
    [data],
  )

  return <>
    {contextHolder}
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">DEALER SHIPPING</Typography.Text>
        <Typography.Title level={2}>经销商发货</Typography.Title>
        <Typography.Paragraph type="secondary">平台仓库为已付款的经销商进货单录入物流并发货；发货后自动打印发货小票，打印失败不影响发货。</Typography.Paragraph>
      </div>
    </div>

    {printerMissing && <Card variant="borderless" style={{ marginBottom: 16 }}>
      <Space>
        <Typography.Text type="warning">还没有启用中的经销商小票机，发货后将无法自动打印。</Typography.Text>
        <Button type="link" onClick={() => navigate('/dealer/printers')}>去配置经销商小票机</Button>
      </Space>
    </Card>}

    <Card variant="borderless" className="campus-filter-card">
      <Space wrap>
        <Input.Search allowClear value={keyword} onChange={(event) => setKeyword(event.target.value)} onSearch={(value) => setFilters((current) => ({ ...current, keyword: value.trim(), page: 1 }))} placeholder="进货单号 / 经销商账号 / 姓名 / 运单号" style={{ width: 340 }} />
        <Select value={filters.status || 'all'} onChange={(status) => setFilters((current) => ({ ...current, status: status === 'all' ? '' : status, page: 1 }))} style={{ width: 150 }} options={[
          { value: 'all', label: '全部状态' },
          { value: 'paid', label: '待发货' },
          { value: 'shipped', label: '已发货' },
        ]} />
        <Button onClick={() => { setKeyword(''); setFilters({ keyword: '', status: 'paid', page: 1, page_size: 20 }) }}>重置</Button>
        {filters.status === 'paid' && <Typography.Text type="secondary">当前页待发货 {pendingCount} 单</Typography.Text>}
      </Space>
    </Card>

    <Card variant="borderless" className="campus-table-card">
      <Table
        rowKey="id"
        loading={loading}
        dataSource={data?.items ?? []}
        scroll={{ x: 1780 }}
        pagination={{
          current: data?.pagination.page ?? 1,
          pageSize: data?.pagination.page_size ?? 20,
          total: data?.pagination.total ?? 0,
          showTotal: (total) => `共 ${total} 张进货单`,
          onChange: (page, pageSize) => setFilters((current) => ({ ...current, page, page_size: pageSize })),
        }}
        columns={[
          { title: '进货单号', dataIndex: 'order_no', width: 230, fixed: 'left' },
          { title: '经销商', width: 180, render: (_, row) => <><Typography.Text strong>{row.dealer.display_name}</Typography.Text><span className="table-subline">{row.dealer.account} · {levelNames[row.dealer_level]}</span></> },
          { title: '收货人 / 地址', width: 280, render: (_, row) => <><Typography.Text>{row.recipient_name} · {row.recipient_phone}</Typography.Text><span className="table-subline">{row.shipping_address}</span></> },
          { title: '进货金额', dataIndex: 'purchase_amount', width: 120, render: (value: number) => <Typography.Text strong type="danger">¥{(value / 100).toFixed(2)}</Typography.Text> },
          { title: '状态', dataIndex: 'status', width: 100, render: (status: keyof typeof statusMeta) => <Tag color={statusMeta[status].color}>{statusMeta[status].label}</Tag> },
          { title: '物流公司 / 运单号', width: 210, render: (_, row) => row.tracking_no ? <><Typography.Text>{row.carrier_name ?? '快递'}</Typography.Text><span className="table-subline">{row.tracking_no}</span></> : <Typography.Text type="secondary">—</Typography.Text> },
          { title: '付款时间', dataIndex: 'paid_at', width: 170, render: (value: string | null) => timeText(value) },
          { title: '发货时间', dataIndex: 'shipped_at', width: 170, render: (value: string | null) => timeText(value) },
          { title: '小票', width: 100, render: (_, row) => { const meta = row.print ? printStatusMeta[row.print.status] : null; return meta ? <Tag color={meta.color}>{meta.label}</Tag> : <Typography.Text type="secondary">未打印</Typography.Text> } },
          { title: '操作', fixed: 'right', width: 190, render: (_, row) => <Space size={6}>
            {row.status === 'paid' && canShip && <Button type="primary" size="small" onClick={() => openShip(row)}>发货</Button>}
            {(row.status === 'paid' || row.status === 'shipped') && canPrint && <Button size="small" loading={printingId === row.id} onClick={() => void printReceipt(row)}>打印小票</Button>}
            <Button size="small" onClick={() => setDetail(row)}>详情</Button>
          </Space> },
        ]}
      />
    </Card>

    <Modal title={`标记发货${target ? ` · ${target.order_no}` : ''}`} open={Boolean(target)} onCancel={() => setTarget(null)} onOk={() => form.submit()} confirmLoading={submitting} okText="验证并发货" width={640} destroyOnHidden>
      {target && <Typography.Paragraph>经销商：{target.dealer.display_name}；收货人：{target.recipient_name} · {target.recipient_phone}；进货金额：<Typography.Text strong type="danger">¥{(target.purchase_amount / 100).toFixed(2)}</Typography.Text></Typography.Paragraph>}
      <Form form={form} layout="vertical" onFinish={submitShip}>
        <div className="campus-form-grid">
          <Form.Item name="carrier_name" label="物流公司" rules={[{ required: true, message: '请选择物流公司' }]}>
            <Select options={CARRIERS.map((carrier) => ({ value: carrier.name, label: carrier.name }))} />
          </Form.Item>
          <Form.Item name="tracking_no" label="运单号" rules={[{ required: true, message: '请输入运单号' }]}>
            <Input placeholder="快递单号" />
          </Form.Item>
        </div>
        {carrierName === OTHER_CARRIER && <Form.Item name="carrier_other" label="物流公司名称" rules={[{ required: true, message: '请填写物流公司名称' }]}>
          <Input placeholder="如：德邦快递" />
        </Form.Item>}
        <Form.Item name="reason" label="发货说明" rules={[{ required: true, min: 4 }]}><Input.TextArea rows={2} /></Form.Item>
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true }]}><Input.Password autoComplete="current-password" /></Form.Item>
        {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true }]}><Input autoComplete="one-time-code" /></Form.Item>}
      </Form>
    </Modal>

    <Drawer title={detail ? `进货单详情 · ${detail.order_no}` : '进货单详情'} open={detail !== null} onClose={() => setDetail(null)} width={720}>
      {detail && <Space direction="vertical" size={16} style={{ width: '100%' }}>
        <Descriptions column={1} size="small" bordered items={[
          { key: 'status', label: '状态', children: <Tag color={statusMeta[detail.status].color}>{statusMeta[detail.status].label}</Tag> },
          { key: 'dealer', label: '经销商', children: `${detail.dealer.display_name}（${detail.dealer.account}）· ${levelNames[detail.dealer_level]}` },
          { key: 'recipient', label: '收货信息', children: `${detail.recipient_name} · ${detail.recipient_phone} · ${detail.shipping_address}` },
          { key: 'amount', label: '零售合计 / 进货金额', children: `¥${(detail.retail_amount / 100).toFixed(2)} / ¥${(detail.purchase_amount / 100).toFixed(2)}` },
          { key: 'payment', label: '付款时间 / 流水', children: `${timeText(detail.paid_at)} / ${detail.payment_reference ?? '—'}` },
          { key: 'logistics', label: '物流', children: detail.tracking_no ? `${detail.carrier_name ?? '快递'} · ${detail.tracking_no} · ${timeText(detail.shipped_at)}${detail.shipped_by ? ` · 发货人 ${detail.shipped_by.display_name}` : ''}` : '待发货' },
          { key: 'remark', label: '备注', children: detail.remark || '—' },
        ]} />
        <Table rowKey="id" size="small" dataSource={detail.items} pagination={false} columns={[
          { title: '商品 / SKU', render: (_, item) => `${item.product_name} / ${item.sku_name}` },
          { title: '数量', dataIndex: 'quantity', width: 80 },
          { title: '进货单价', dataIndex: 'purchase_unit_amount', width: 110, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
          { title: '小计', dataIndex: 'purchase_subtotal', width: 110, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
        ]} />
      </Space>}
    </Drawer>
  </>
}
