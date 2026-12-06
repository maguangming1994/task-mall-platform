import { ShoppingCartOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Form, Input, InputNumber, Modal, Space, Statistic, Table, Tabs, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { ApiError } from '../../api/admin'
import {
  cancelDealerOrder,
  createDealerOrder,
  getDealerCatalog,
  listDealerOrders,
  previewDealerOrder,
  type DealerCatalog,
  type DealerOrderList,
  type DealerQuote,
} from '../../api/dealerProcurement'

const levelNames = { province: '省级经销商', city: '市级经销商', district: '区县级经销商' }
const statusMeta = {
  pending_payment: { label: '待付款', color: 'warning' },
  paid: { label: '待发货', color: 'success' },
  shipped: { label: '已发货', color: 'processing' },
  cancelled: { label: '已取消', color: 'default' },
}

type DeliveryForm = {
  recipient_name: string
  recipient_phone: string
  shipping_address: string
  remark?: string
}

export function DealerProcurementPage() {
  const [catalog, setCatalog] = useState<DealerCatalog | null>(null)
  const [orders, setOrders] = useState<DealerOrderList | null>(null)
  const [quantities, setQuantities] = useState<Record<string, number>>({})
  const [quote, setQuote] = useState<DealerQuote | null>(null)
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [form] = Form.useForm<DeliveryForm>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [catalogResult, orderResult] = await Promise.all([getDealerCatalog(), listDealerOrders()])
      setCatalog(catalogResult)
      setOrders(orderResult)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '经销商采购数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const selectedItems = useMemo(() => Object.entries(quantities)
    .filter(([, quantity]) => quantity > 0)
    .map(([sku_id, quantity]) => ({ sku_id, quantity })), [quantities])

  const openCheckout = async () => {
    if (!selectedItems.length) {
      messageApi.warning('请先填写至少一个商品规格的进货数量。')
      return
    }
    setSubmitting(true)
    try {
      setQuote(await previewDealerOrder(selectedItems))
      form.resetFields()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '进货报价获取失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const submitOrder = async (values: DeliveryForm) => {
    setSubmitting(true)
    try {
      await createDealerOrder({ items: selectedItems, ...values })
      messageApi.success('进货单已创建，请线下转账并等待平台确认收款。')
      setQuote(null)
      setQuantities({})
      form.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '进货单提交失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const cancel = (id: string, orderNo: string) => Modal.confirm({
    title: `取消进货单 ${orderNo}`,
    content: '仅待付款进货单可以取消，取消后预占库存将立即释放。',
    okButtonProps: { danger: true },
    onOk: async () => {
      await cancelDealerOrder(id, '经销商主动取消待付款进货单')
      messageApi.success('进货单已取消。')
      await load()
    },
  })

  return <>
    {contextHolder}
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">REGION DEALER PROCUREMENT</Typography.Text>
        <Typography.Title level={2}>经销商独立采购后台</Typography.Title>
        <Typography.Paragraph type="secondary">此处为经销商向平台进货，不影响普通商城用户按零售价购买。</Typography.Paragraph>
      </div>
      <Button type="primary" icon={<ShoppingCartOutlined />} loading={submitting} onClick={() => void openCheckout()}>核对并提交进货</Button>
    </div>

    {catalog && <Alert
      showIcon
      type="info"
      title={`当前身份：${levelNames[catalog.dealer_level]} · ${catalog.region_label}`}
      description={`本单按零售价的 ${(catalog.discount_bps / 100).toFixed(2)}% 进货；多个负责区域自动采用最低进货价。`}
      style={{ marginBottom: 16 }}
    />}

    <Tabs items={[
      {
        key: 'catalog', label: '经销商商品目录', children: <Card variant="borderless">
          <Table
            rowKey="sku_id"
            loading={loading}
            dataSource={catalog?.items ?? []}
            pagination={false}
            scroll={{ x: 950 }}
            columns={[
              { title: '经销商商品 / SKU', width: 320, render: (_, row) => <><Typography.Text strong>{row.product_name}</Typography.Text><span className="table-subline">{row.sku_name}</span><span className="table-subline">{Object.entries(row.specs).map(([key, value]) => `${key}：${value}`).join(' / ') || '默认规格'}</span></> },
              { title: '零售价（元）', width: 130, render: (_, row) => `¥${(row.retail_amount / 100).toFixed(2)}` },
              { title: '我的进货价（元）', width: 150, render: (_, row) => <Typography.Text strong type="danger">¥{(row.purchase_amount / 100).toFixed(2)}</Typography.Text> },
              { title: '可进货库存', dataIndex: 'available_quantity', width: 120, render: (value: number) => <Tag color={value > 0 ? 'success' : 'error'}>{value} 件</Tag> },
              { title: '进货数量', width: 170, render: (_, row) => <InputNumber min={0} max={row.available_quantity} precision={0} value={quantities[row.sku_id] ?? 0} disabled={row.available_quantity < 1} onChange={(value) => setQuantities((current) => ({ ...current, [row.sku_id]: value ?? 0 }))} /> },
            ]}
          />
          <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 20 }}>
            <Space size="large"><Statistic title="已选规格" value={selectedItems.length} suffix="种" /><Button type="primary" size="large" onClick={() => void openCheckout()}>获取进货报价</Button></Space>
          </div>
        </Card>,
      },
      {
        key: 'orders', label: '我的进货单', children: <Card variant="borderless">
          <Table
            rowKey="id"
            loading={loading}
            dataSource={orders?.items ?? []}
            pagination={{ pageSize: orders?.pagination.page_size ?? 20, total: orders?.pagination.total ?? 0 }}
            scroll={{ x: 1050 }}
            expandable={{ expandedRowRender: (order) => <Space direction="vertical">{order.items.map((item) => <span key={item.id}>{item.product_name} / {item.sku_name} × {item.quantity}，小计 ¥{(item.purchase_subtotal / 100).toFixed(2)}</span>)}<Typography.Text type="secondary">收货：{order.recipient_name} {order.recipient_phone} · {order.shipping_address}</Typography.Text>{order.tracking_no && <Typography.Text type="secondary">物流：{order.carrier_name ?? '快递'} · {order.tracking_no}{order.shipped_at ? ` · 发货时间 ${new Date(order.shipped_at).toLocaleString('zh-CN')}` : ''}</Typography.Text>}</Space> }}
            columns={[
              { title: '进货单号', dataIndex: 'order_no', width: 230 },
              { title: '进货等级', dataIndex: 'dealer_level', width: 140, render: (level: keyof typeof levelNames, row) => `${levelNames[level]} · ${(row.discount_bps / 1000).toFixed(2)} 折` },
              { title: '应付金额', dataIndex: 'purchase_amount', width: 130, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
              { title: '状态', dataIndex: 'status', width: 110, render: (status: keyof typeof statusMeta) => <Tag color={statusMeta[status].color}>{statusMeta[status].label}</Tag> },
              { title: '创建时间', dataIndex: 'created_at', width: 180, render: (value: string) => new Date(value).toLocaleString('zh-CN') },
              { title: '操作', fixed: 'right', width: 100, render: (_, row) => row.status === 'pending_payment' ? <Button danger size="small" onClick={() => cancel(row.id, row.order_no)}>取消</Button> : <Typography.Text type="secondary">—</Typography.Text> },
            ]}
          />
        </Card>,
      },
    ]} />

    <Modal title="确认进货单" open={Boolean(quote)} onCancel={() => setQuote(null)} onOk={() => form.submit()} confirmLoading={submitting} okText="确认创建进货单" width={760} destroyOnHidden>
      {quote && <>
        <Alert showIcon type="warning" title="采用线下转账，平台确认收款后订单生效" description={`${levelNames[quote.dealer_level]} · ${(quote.discount_bps / 1000).toFixed(2)} 折，零售价合计 ¥${(quote.retail_amount / 100).toFixed(2)}，本次应付 ¥${(quote.purchase_amount / 100).toFixed(2)}。`} style={{ marginBottom: 16 }} />
        <Table rowKey="sku_id" dataSource={quote.items} pagination={false} size="small" columns={[
          { title: '商品 / SKU', render: (_, row) => `${row.product_name} / ${row.sku_name}` },
          { title: '数量', dataIndex: 'quantity', width: 80 },
          { title: '进货单价', dataIndex: 'purchase_unit_amount', width: 120, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
          { title: '小计', dataIndex: 'purchase_subtotal', width: 120, render: (value: number) => `¥${(value / 100).toFixed(2)}` },
        ]} />
      </>}
      <Form form={form} layout="vertical" onFinish={submitOrder} style={{ marginTop: 20 }}>
        <div className="campus-form-grid">
          <Form.Item name="recipient_name" label="收货人" rules={[{ required: true }]}><Input /></Form.Item>
          <Form.Item name="recipient_phone" label="联系电话" rules={[{ required: true, pattern: /^[0-9+\-\s]{5,30}$/ }]}><Input /></Form.Item>
        </div>
        <Form.Item name="shipping_address" label="收货地址" rules={[{ required: true, min: 5 }]}><Input.TextArea rows={2} /></Form.Item>
        <Form.Item name="remark" label="备注"><Input.TextArea rows={2} maxLength={500} /></Form.Item>
      </Form>
    </Modal>
  </>
}
