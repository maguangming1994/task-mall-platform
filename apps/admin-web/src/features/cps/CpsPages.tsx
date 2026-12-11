import { useCallback, useEffect, useState } from 'react'
import {
  Alert, Button, Form, Input, InputNumber, Modal, Popconfirm, Select, Space, Switch, Table, Tabs, Tag, message,
} from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createCpsLink, createCpsPromotion, createCpsProxyGoods, deleteCpsPromotion, deleteCpsProxyGoods,
  getCpsOverview, getCpsSettings, listCpsBusinesses, listCpsCallbacks, listCpsLinks, listCpsOrders,
  listCpsPromotions, listCpsProxyGoods, listCpsProxyOrders, listCpsSettlements,
  syncCpsBusinesses, syncCpsOrders, syncCpsSettlements, testCpsSettings,
  updateCpsPromotion, updateCpsProxyGoods, updateCpsProxyOrder, updateCpsSettings,
  type CpsBusinessRow, type CpsCallbackRow, type CpsLinkRow, type CpsOrderRow, type CpsOrderSummary, type CpsOverview,
  type CpsPromotionRow, type CpsProxyGoodsRow, type CpsProxyOrderRow, type CpsSettingsSnapshot,
  type CpsSettlementRow,
} from '../../api/admin'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { PageHead, Pill, StatCard } from '../../components/xq'

function money(cents: number): string {
  return `¥${(cents / 100).toFixed(2)}`
}

function time(value: string | null | undefined): string {
  return value ? value.replace('T', ' ').slice(0, 19) : '—'
}

const emptyCpsOrderSummary: CpsOrderSummary = { total: 0, tab_counts: {}, pending_commission_cents: 0 }

const cpsOrderStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  { key: 'pending', label: '待结算' },
  { key: 'settled', label: '已结算' },
]

interface OverviewRow {
  key: string
  feature: string
  capability: string
  status: 'done' | 'next' | 'plan'
}

const overviewRows: OverviewRow[] = [
  { key: 'entry', feature: '板块入口与菜单', capability: '管理后台一级菜单、应用中心入口', status: 'done' },
  { key: 'config', feature: '对接配置与签名', capability: 'app_key / app_secret / 推广位，服务端 MD5 签名', status: 'done' },
  { key: 'promotion', feature: '推广位与转链', capability: '/api/api-list/promotion-link', status: 'done' },
  { key: 'order', feature: 'CPS 订单同步', capability: '/api/api-list/order_list，增量轮询 + 回调优先', status: 'done' },
  { key: 'settlement', feature: '结算单同步', capability: '/api/api-list/order-settle-list', status: 'done' },
  { key: 'callback', feature: '业务回调', capability: '/api/v1/cps/callback，事件去重 + 回写订单', status: 'done' },
  { key: 'proxy', feature: '代购商品与订单管理', capability: '后台商品与订单管理已接入，用户端下单待开发', status: 'next' },
]

const statusMeta: Record<OverviewRow['status'], { tone: 'green' | 'blue' | 'gray'; text: string }> = {
  done: { tone: 'green', text: '已接入' },
  next: { tone: 'blue', text: '待完善' },
  plan: { tone: 'gray', text: '规划中' },
}

const overviewColumns: ColumnsType<OverviewRow> = [
  { title: '功能', width: 180, render: (_, row) => <b>{row.feature}</b> },
  { title: '对应云瞻能力 / 接口', render: (_, row) => row.capability },
  { title: '状态', width: 100, render: (_, row) => <Pill tone={statusMeta[row.status].tone}>{statusMeta[row.status].text}</Pill> },
]

export function CpsOverviewPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [data, setData] = useState<CpsOverview | null>(null)
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await getCpsOverview())
    } catch {
      messageApi.error('CPS 概览加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="CPS/代购" extra={<Button loading={loading} onClick={() => void load()}>刷新</Button>} />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="CPS/代购已接入"
        description="对接配置、推广位、转链、订单、结算、回调与代购管理已可用。当前未配置云瞻凭据时默认使用模拟模式，切换为真实模式后调用云瞻生产接口。"
      />
      <div className="xq-stats">
        <StatCard title="今日预估佣金" value={money(data?.today_commission_cents ?? 0)} delta={`今日 ${data?.today_order_count ?? 0} 单`} />
        <StatCard title="今日付款金额" value={money(data?.today_paid_amount_cents ?? 0)} delta={`累计佣金 ${money(data?.total_commission_cents ?? 0)}`} />
        <StatCard title="待结算佣金" value={money(data?.pending_settlement_cents ?? 0)} delta={`结算单 ${data?.settlement_count ?? 0} 个`} />
        <StatCard title="代购订单" value={data?.proxy_order_count ?? 0} delta={`代购商品 ${data?.proxy_goods_count ?? 0} 个`} />
      </div>
      <div className="xq-card xq-table">
        <p className="xq-card-title">功能与接入状态</p>
        <Table<OverviewRow> rowKey="key" columns={overviewColumns} dataSource={overviewRows} pagination={false} />
      </div>
      <div className="xq-stats" style={{ marginTop: 16 }}>
        <StatCard title="业务平台" value={data?.business_count ?? 0} />
        <StatCard title="推广链接" value={data?.link_count ?? 0} />
        <StatCard title="CPS 订单总数" value={data?.total_order_count ?? 0} />
        <StatCard title="回调日志" value={data?.callback_count ?? 0} />
      </div>
    </div>
  )
}

export function CpsSettingsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [form] = Form.useForm()
  const [snapshot, setSnapshot] = useState<CpsSettingsSnapshot | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await getCpsSettings()
      setSnapshot(result)
      form.setFieldsValue({
        enabled: result.enabled,
        mode: result.mode,
        app_key: result.app_key,
        app_secret: '',
        promotion_id: result.promotion_id,
        base_url: result.base_url,
        alliance_base_url: result.alliance_base_url,
        timeout_seconds: result.timeout_seconds,
      })
    } catch {
      messageApi.error('CPS 配置加载失败。')
    } finally {
      setLoading(false)
    }
  }, [form, messageApi])

  useEffect(() => { void load() }, [load])

  const save = async () => {
    const values = await form.validateFields()
    setSaving(true)
    try {
      const result = await updateCpsSettings(values)
      setSnapshot(result)
      form.setFieldValue('app_secret', '')
      messageApi.success('CPS 配置已保存。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const test = async () => {
    setSaving(true)
    try {
      const result = await testCpsSettings()
      messageApi.success(`连通正常，业务数 ${result.business_count}。`)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '连通测试失败。')
      await load()
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="CPS 对接配置"
        extra={<Space><Button onClick={() => void test()} loading={saving}>连通测试</Button><Button type="primary" onClick={() => void save()} loading={saving}>保存配置</Button></Space>}
      />
      <Alert
        type="warning"
        showIcon
        style={{ marginBottom: 16 }}
        message="密钥仅保存在服务端"
        description="app_secret 以加密方式存储，不会下发到前端。未配置正式凭据时可保持模拟模式，页面使用模拟数据演示完整流程。"
      />
      <Form form={form} layout="vertical" disabled={loading}>
        <div className="xq-card" style={{ marginBottom: 16 }}>
          <p className="xq-card-title">云瞻开放平台</p>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: 16 }}>
            <Form.Item label="运行模式" name="mode" rules={[{ required: true }]}>
              <Select options={[{ value: 'mock', label: '模拟模式' }, { value: 'live', label: '真实模式' }]} />
            </Form.Item>
            <Form.Item label="启用 CPS" name="enabled" valuePropName="checked">
              <Switch />
            </Form.Item>
            <Form.Item label="应用标识 app_key" name="app_key">
              <Input placeholder="云瞻后台申请" />
            </Form.Item>
            <Form.Item label="签名密钥 app_secret" name="app_secret">
              <Input.Password placeholder={snapshot?.app_secret.configured ? `已配置 ${snapshot.app_secret.masked}` : '未配置'} />
            </Form.Item>
            <Form.Item label="默认推广位 promotionId" name="promotion_id">
              <Input placeholder="推广位管理创建" />
            </Form.Item>
            <Form.Item label="请求超时（秒）" name="timeout_seconds">
              <InputNumber min={1} max={120} style={{ width: '100%' }} />
            </Form.Item>
            <Form.Item label="主接口域名" name="base_url">
              <Input />
            </Form.Item>
            <Form.Item label="卡券接口域名" name="alliance_base_url">
              <Input />
            </Form.Item>
          </div>
          <Form.Item label="CPS 回调地址" style={{ marginBottom: 0 }}>
            <Input readOnly value={snapshot?.callback_url ?? ''} />
          </Form.Item>
        </div>
      </Form>
      <div className="xq-card">
        <p className="xq-card-title">运行状态</p>
        <Space direction="vertical">
          <span>凭据状态：{snapshot?.ready ? <Pill tone="green">可用</Pill> : <Pill tone="orange">未就绪</Pill>}</span>
          <span>上次测试：{time(snapshot?.last_tested_at)}</span>
          <span>测试结果：{snapshot?.last_test_result ?? '—'}</span>
        </Space>
      </div>
    </div>
  )
}

export function CpsPromotionsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [promotions, setPromotions] = useState<CpsPromotionRow[]>([])
  const [businesses, setBusinesses] = useState<CpsBusinessRow[]>([])
  const [links, setLinks] = useState<CpsLinkRow[]>([])
  const [loading, setLoading] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<CpsPromotionRow | null>(null)
  const [promotionForm] = Form.useForm()
  const [linkForm] = Form.useForm()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [promotionPage, businessPage, linkPage] = await Promise.all([
        listCpsPromotions({ page_size: 100 }), listCpsBusinesses({ page_size: 100 }), listCpsLinks({ page_size: 50 }),
      ])
      setPromotions(promotionPage.items)
      setBusinesses(businessPage.items)
      setLinks(linkPage.items)
    } catch {
      messageApi.error('CPS 推广数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    promotionForm.resetFields()
    promotionForm.setFieldsValue({ status: 'active' })
    setModalOpen(true)
  }

  const openEdit = (row: CpsPromotionRow) => {
    setEditing(row)
    promotionForm.setFieldsValue(row)
    setModalOpen(true)
  }

  const submitPromotion = async () => {
    const values = await promotionForm.validateFields()
    try {
      if (editing) await updateCpsPromotion(editing.id, values)
      else await createCpsPromotion(values)
      messageApi.success('推广位已保存。')
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    }
  }

  const removePromotion = async (row: CpsPromotionRow) => {
    try {
      await deleteCpsPromotion(row.id)
      messageApi.success('推广位已删除。')
      await load()
    } catch {
      messageApi.error('删除失败。')
    }
  }

  const submitLink = async () => {
    const values = await linkForm.validateFields()
    try {
      await createCpsLink(values)
      messageApi.success('推广链接已生成。')
      linkForm.resetFields()
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '转链失败。')
    }
  }

  const promotionColumns: ColumnsType<CpsPromotionRow> = [
    { title: '推广位 ID', width: 180, dataIndex: 'promotion_id' },
    { title: '名称', dataIndex: 'name' },
    { title: '默认业务', width: 140, dataIndex: 'biz' },
    { title: '状态', width: 90, render: (_, row) => <Pill tone={row.status === 'active' ? 'green' : 'gray'}>{row.status === 'active' ? '启用' : '停用'}</Pill> },
    { title: '操作', width: 120, render: (_, row) => <Space><a onClick={() => openEdit(row)}>编辑</a><Popconfirm title="确认删除该推广位？" onConfirm={() => void removePromotion(row)}><a style={{ color: '#dc2626' }}>删除</a></Popconfirm></Space> },
  ]

  const businessColumns: ColumnsType<CpsBusinessRow> = [
    { title: '业务编码', width: 160, dataIndex: 'platform_code' },
    { title: '业务名称', dataIndex: 'name' },
    { title: '类型', width: 120, dataIndex: 'type' },
    { title: '分组', width: 120, dataIndex: 'group' },
    { title: '同步时间', width: 180, render: (_, row) => time(row.synced_at) },
  ]

  const linkColumns: ColumnsType<CpsLinkRow> = [
    { title: '标题', dataIndex: 'title' },
    { title: '业务', width: 120, dataIndex: 'biz' },
    { title: '推广链接', render: (_, row) => <a href={row.promotion_url} target="_blank" rel="noreferrer">{row.promotion_url.slice(0, 60)}</a> },
    { title: '创建时间', width: 180, render: (_, row) => time(row.created_at) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="推广位与业务" extra={<Button onClick={openCreate}>新增推广位</Button>} />
      <Alert type="info" showIcon style={{ marginBottom: 16 }} message="推广位统一在云瞻后台创建" description="推广位 ID 需与云瞻后台一致；转链时优先使用指定推广位，未指定时使用对接配置中的默认推广位。" />
      <Tabs
        items={[
          {
            key: 'promotions', label: '推广位',
            children: <div className="xq-card xq-table"><Table<CpsPromotionRow> rowKey="id" loading={loading} columns={promotionColumns} dataSource={promotions} pagination={false} /></div>,
          },
          {
            key: 'business', label: '业务平台',
            children: (
              <div className="xq-card xq-table">
                <Space style={{ marginBottom: 12 }}>
                  <Button onClick={async () => { const result = await syncCpsBusinesses(); messageApi.success(`已同步 ${result.synced} 个业务。`); await load() }}>同步业务列表</Button>
                </Space>
                <Table<CpsBusinessRow> rowKey="id" loading={loading} columns={businessColumns} dataSource={businesses} pagination={false} />
              </div>
            ),
          },
          {
            key: 'links', label: '推广转链',
            children: (
              <div className="xq-card">
                <Form form={linkForm} layout="inline" style={{ marginBottom: 16 }}>
                  <Form.Item name="biz" label="业务" rules={[{ required: true }]}><Input placeholder="如 local_life" style={{ width: 160 }} /></Form.Item>
                  <Form.Item name="origin_url" label="原始链接" rules={[{ required: true, type: 'url' }]}><Input placeholder="https://" style={{ width: 320 }} /></Form.Item>
                  <Form.Item name="title" label="标题"><Input placeholder="可选" style={{ width: 160 }} /></Form.Item>
                  <Form.Item><Button type="primary" onClick={() => void submitLink()}>生成链接</Button></Form.Item>
                </Form>
                <Table<CpsLinkRow> rowKey="id" loading={loading} columns={linkColumns} dataSource={links} pagination={false} />
              </div>
            ),
          },
        ]}
      />
      <Modal title={editing ? '编辑推广位' : '新增推广位'} open={modalOpen} onOk={() => void submitPromotion()} onCancel={() => setModalOpen(false)}>
        <Form form={promotionForm} layout="vertical">
          <Form.Item label="推广位 ID" name="promotion_id" rules={[{ required: true }]}><Input disabled={Boolean(editing)} /></Form.Item>
          <Form.Item label="名称" name="name" rules={[{ required: true }]}><Input /></Form.Item>
          <Form.Item label="默认业务" name="biz"><Input placeholder="可选" /></Form.Item>
          <Form.Item label="状态" name="status"><Select options={[{ value: 'active', label: '启用' }, { value: 'inactive', label: '停用' }]} /></Form.Item>
          <Form.Item label="备注" name="remark"><Input.TextArea rows={2} /></Form.Item>
        </Form>
      </Modal>
    </div>
  )
}

export function CpsOrdersPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<CpsOrderRow[]>([])
  const [total, setTotal] = useState(0)
  const [summary, setSummary] = useState<CpsOrderSummary>(emptyCpsOrderSummary)
  const [page, setPage] = useState(1)
  const [keyword, setKeyword] = useState('')
  const [settleStatus, setSettleStatus] = useState<string | undefined>()
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCpsOrders({ keyword, settle_status: settleStatus, page, page_size: 20 })
      setItems(result.items)
      setSummary(result.summary)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('CPS 订单加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, messageApi, page, settleStatus])

  useEffect(() => { void load() }, [load])

  const sync = async () => {
    setLoading(true)
    try {
      const result = await syncCpsOrders()
      messageApi.success(`已同步 ${result.synced} 条订单。`)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '同步失败。')
    } finally {
      setLoading(false)
    }
  }

  const columns: ColumnsType<CpsOrderRow> = [
    { title: '平台订单号', width: 190, dataIndex: 'platform_order_no' },
    { title: '业务/平台', width: 150, render: (_, row) => row.platform ?? row.biz ?? '—' },
    { title: '商品标题', dataIndex: 'title' },
    { title: '付款金额', width: 110, render: (_, row) => money(row.paid_amount_cents) },
    { title: '预估佣金', width: 110, render: (_, row) => money(row.commission_cents) },
    { title: '结算状态', width: 100, render: (_, row) => <Pill tone={row.settle_status === 'settled' ? 'green' : 'orange'}>{row.settle_status === 'settled' ? '已结算' : '待结算'}</Pill> },
    { title: '下单时间', width: 170, render: (_, row) => time(row.ordered_at) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="CPS 订单"
        extra={<Button type="primary" loading={loading} onClick={() => void sync()}>同步订单</Button>}
        loading={loading}
        stats={[
          { title: '订单总数', value: summary.total, delta: '当前筛选范围' },
          { title: '待结算佣金', value: money(summary.pending_commission_cents ?? 0), delta: '待结算合计' },
          { title: '本页预估佣金', value: money(items.reduce((sum, row) => sum + row.commission_cents, 0)), delta: '当前页合计' },
        ]}
        tabs={cpsOrderStatusTabs}
        activeTab={settleStatus || 'all'}
        tabCounts={summary.tab_counts}
        onTabChange={(key) => { setSettleStatus(key === 'all' ? '' : key); setPage(1) }}
      />
      <Alert type="warning" showIcon style={{ marginBottom: 16 }} message="订单同步需限速" description="系统按增量时间窗口轮询云瞻订单接口，并优先消费回调；平台订单号作为唯一键幂等入库。" />
      <div className="xq-card xq-table">
        <Space style={{ marginBottom: 12 }}>
          <Input.Search placeholder="订单号或商品标题" allowClear value={keyword} onChange={(event) => { setKeyword(event.target.value); setPage(1) }} style={{ width: 260 }} />
        </Space>
        <Table<CpsOrderRow> rowKey="id" loading={loading} columns={columns} dataSource={items} pagination={{ current: page, pageSize: 20, total, onChange: setPage }} />
      </div>
    </div>
  )
}

export function CpsSettlementsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<CpsSettlementRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState<string | undefined>()
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCpsSettlements({ status, page, page_size: 20 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('结算单加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, page, status])

  useEffect(() => { void load() }, [load])

  const sync = async () => {
    setLoading(true)
    try {
      const result = await syncCpsSettlements()
      messageApi.success(`已同步 ${result.synced} 个结算单。`)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '同步失败。')
    } finally {
      setLoading(false)
    }
  }

  const columns: ColumnsType<CpsSettlementRow> = [
    { title: '结算单号', width: 210, dataIndex: 'settlement_no' },
    { title: '平台', width: 140, dataIndex: 'platform' },
    { title: '订单数', width: 100, dataIndex: 'order_count' },
    { title: '结算金额', width: 120, render: (_, row) => money(row.amount_cents) },
    { title: '状态', width: 100, render: (_, row) => <Pill tone={row.status === 'settled' ? 'green' : 'orange'}>{row.status === 'settled' ? '已结算' : '待结算'}</Pill> },
    { title: '结算时间', width: 180, render: (_, row) => time(row.settled_at) },
    { title: '同步时间', width: 180, render: (_, row) => time(row.synced_at) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="佣金结算"
        extra={<Button type="primary" loading={loading} onClick={() => void sync()}>同步结算单</Button>}
        loading={loading}
        stats={[
          { title: '结算单总数', value: total, delta: '当前筛选范围' },
          { title: '本页结算金额', value: money(items.reduce((sum, row) => sum + row.amount_cents, 0)), delta: '当前页合计' },
        ]}
      />
      <Alert type="info" showIcon style={{ marginBottom: 16 }} message="结算与退款冲回" description="结算单按结算单号幂等入库；发生退款时保留原始订单并回写结算状态，便于后续佣金冲回核对。" />
      <div className="xq-card xq-table">
        <Select allowClear placeholder="状态" style={{ width: 140, marginBottom: 12 }} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[{ value: 'pending', label: '待结算' }, { value: 'settled', label: '已结算' }]} />
        <Table<CpsSettlementRow> rowKey="id" loading={loading} columns={columns} dataSource={items} pagination={{ current: page, pageSize: 20, total, onChange: setPage }} />
      </div>
    </div>
  )
}

export function CpsProxyPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [goods, setGoods] = useState<CpsProxyGoodsRow[]>([])
  const [orders, setOrders] = useState<CpsProxyOrderRow[]>([])
  const [orderTotal, setOrderTotal] = useState(0)
  const [orderPage, setOrderPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<CpsProxyGoodsRow | null>(null)
  const [goodsForm] = Form.useForm()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [goodsPage, orderPageResult] = await Promise.all([
        listCpsProxyGoods({ page_size: 100 }), listCpsProxyOrders({ page: orderPage, page_size: 20 }),
      ])
      setGoods(goodsPage.items)
      setOrders(orderPageResult.items)
      setOrderTotal(orderPageResult.pagination.total)
    } catch {
      messageApi.error('代购数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, orderPage])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    goodsForm.resetFields()
    goodsForm.setFieldsValue({ price_cents: 0, service_fee_cents: 0, status: 'draft' })
    setModalOpen(true)
  }

  const openEdit = (row: CpsProxyGoodsRow) => {
    setEditing(row)
    goodsForm.setFieldsValue(row)
    setModalOpen(true)
  }

  const submitGoods = async () => {
    const values = await goodsForm.validateFields()
    try {
      if (editing) await updateCpsProxyGoods(editing.id, values)
      else await createCpsProxyGoods(values)
      messageApi.success('代购商品已保存。')
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    }
  }

  const removeGoods = async (row: CpsProxyGoodsRow) => {
    try {
      await deleteCpsProxyGoods(row.id)
      messageApi.success('代购商品已删除。')
      await load()
    } catch {
      messageApi.error('删除失败。')
    }
  }

  const changeOrderStatus = async (row: CpsProxyOrderRow, status: string) => {
    try {
      await updateCpsProxyOrder(row.id, { status })
      messageApi.success('订单状态已更新。')
      await load()
    } catch {
      messageApi.error('更新失败。')
    }
  }

  const goodsColumns: ColumnsType<CpsProxyGoodsRow> = [
    { title: '商品名称', dataIndex: 'name' },
    { title: '来源平台', width: 130, dataIndex: 'source_platform' },
    { title: '代购价', width: 110, render: (_, row) => money(row.price_cents) },
    { title: '服务费', width: 100, render: (_, row) => money(row.service_fee_cents) },
    { title: '状态', width: 100, render: (_, row) => <Pill tone={row.status === 'active' ? 'green' : 'gray'}>{row.status === 'active' ? '上架' : row.status === 'draft' ? '草稿' : '下架'}</Pill> },
    { title: '操作', width: 120, render: (_, row) => <Space><a onClick={() => openEdit(row)}>编辑</a><Popconfirm title="确认删除该商品？" onConfirm={() => void removeGoods(row)}><a style={{ color: '#dc2626' }}>删除</a></Popconfirm></Space> },
  ]

  const orderColumns: ColumnsType<CpsProxyOrderRow> = [
    { title: '代购单号', width: 180, dataIndex: 'order_no' },
    { title: '商品', dataIndex: 'goods_name' },
    { title: '代购价', width: 100, render: (_, row) => money(row.price_cents) },
    { title: '服务费', width: 100, render: (_, row) => money(row.service_fee_cents) },
    { title: '合计', width: 100, render: (_, row) => money(row.total_cents) },
    {
      title: '状态', width: 130,
      render: (_, row) => (
        <Select
          size="small" style={{ width: 110 }} value={row.status}
          onChange={(value) => void changeOrderStatus(row, value)}
          options={[
            { value: 'pending', label: '待处理' }, { value: 'purchasing', label: '采购中' }, { value: 'purchased', label: '已采购' },
            { value: 'shipped', label: '已发货' }, { value: 'completed', label: '已完成' }, { value: 'cancelled', label: '已取消' },
          ]}
        />
      ),
    },
    { title: '创建时间', width: 180, render: (_, row) => time(row.created_at) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="代购中心" extra={<Button onClick={openCreate}>新增代购商品</Button>} />
      <Alert type="info" showIcon style={{ marginBottom: 16 }} message="代购与商城订单隔离" description="代购商品由后台维护，代购订单独立编号并单独管理状态；用户端下单流程可在下一步接入。" />
      <Tabs
        items={[
          {
            key: 'goods', label: '代购商品',
            children: <div className="xq-card xq-table"><Table<CpsProxyGoodsRow> rowKey="id" loading={loading} columns={goodsColumns} dataSource={goods} pagination={false} /></div>,
          },
          {
            key: 'orders', label: '代购订单',
            children: <div className="xq-card xq-table"><Table<CpsProxyOrderRow> rowKey="id" loading={loading} columns={orderColumns} dataSource={orders} pagination={{ current: orderPage, pageSize: 20, total: orderTotal, onChange: setOrderPage }} /></div>,
          },
        ]}
      />
      <Modal title={editing ? '编辑代购商品' : '新增代购商品'} open={modalOpen} onOk={() => void submitGoods()} onCancel={() => setModalOpen(false)}>
        <Form form={goodsForm} layout="vertical">
          <Form.Item label="商品名称" name="name" rules={[{ required: true }]}><Input /></Form.Item>
          <Form.Item label="来源平台" name="source_platform"><Input placeholder="如 淘宝 / 美团" /></Form.Item>
          <Form.Item label="来源商品 ID" name="source_item_id"><Input /></Form.Item>
          <Form.Item label="图片地址" name="image_url"><Input placeholder="https://" /></Form.Item>
          <Form.Item label="代购价（分）" name="price_cents" rules={[{ required: true }]}><InputNumber min={0} style={{ width: '100%' }} /></Form.Item>
          <Form.Item label="服务费（分）" name="service_fee_cents"><InputNumber min={0} style={{ width: '100%' }} /></Form.Item>
          <Form.Item label="状态" name="status"><Select options={[{ value: 'draft', label: '草稿' }, { value: 'active', label: '上架' }, { value: 'inactive', label: '下架' }]} /></Form.Item>
          <Form.Item label="描述" name="description"><Input.TextArea rows={3} /></Form.Item>
        </Form>
      </Modal>
    </div>
  )
}

export function CpsCallbacksPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<CpsCallbackRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState<string | undefined>()
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCpsCallbacks({ status, page, page_size: 20 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('回调日志加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi, page, status])

  useEffect(() => { void load() }, [load])

  const columns: ColumnsType<CpsCallbackRow> = [
    { title: '事件 ID', width: 180, render: (_, row) => row.event_id ?? '—' },
    { title: '业务', width: 120, render: (_, row) => row.business ?? '—' },
    { title: '事件类型', width: 150, render: (_, row) => row.event_type ?? '—' },
    { title: '处理结果', width: 110, render: (_, row) => <Pill tone={row.status === 'processed' ? 'green' : row.status === 'failed' ? 'red' : 'orange'}>{row.status}</Pill> },
    { title: '重试次数', width: 100, dataIndex: 'retry_count' },
    { title: '接收时间', width: 180, render: (_, row) => time(row.received_at) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="回调日志"
        extra={<Tag color="blue">/api/v1/cps/callback</Tag>}
        loading={loading}
        stats={[
          { title: '回调总数', value: total, delta: '当前筛选范围' },
          { title: '本页失败', value: items.filter((row) => row.status === 'failed').length, delta: '当前页合计', valueColor: 'var(--xq-danger)' },
        ]}
      />
      <Alert type="warning" showIcon style={{ marginBottom: 16 }} message="回调安全与幂等" description="当前按事件体哈希去重并记录日志；回调签名/来源 IP 白名单需与云瞻确认后补充。" />
      <div className="xq-card xq-table">
        <Select allowClear placeholder="处理状态" style={{ width: 140, marginBottom: 12 }} value={status} onChange={(value) => { setStatus(value); setPage(1) }} options={[{ value: 'received', label: '已接收' }, { value: 'processed', label: '已处理' }, { value: 'failed', label: '失败' }]} />
        <Table<CpsCallbackRow> rowKey="id" loading={loading} columns={columns} dataSource={items} pagination={{ current: page, pageSize: 20, total, onChange: setPage }} />
      </div>
    </div>
  )
}