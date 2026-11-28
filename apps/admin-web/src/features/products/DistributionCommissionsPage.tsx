import { ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Descriptions, Drawer, Input, Select, Table, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  getAdminDistributionCommission,
  listAdminDistributionCommissions,
  listManagedCampuses,
  type AdminDistributionCommission,
  type AdminDistributionCommissionDetail,
  type AdminDistributionCommissionList,
  type AdminDistributionCommissionStatus,
  type AdminDistributionProductType,
} from '../../api/admin'
import { PageHead, Pill, StatCard, UCell, type PillTone } from '../../components/xq'

const money = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : `¥${(cents / 100).toFixed(2)}`)
const timeText = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const statusMeta: Record<AdminDistributionCommissionStatus, { label: string; tone: PillTone }> = {
  settled: { label: '已入账', tone: 'green' },
  partially_reversed: { label: '部分冲回', tone: 'orange' },
  reversed: { label: '全部冲回', tone: 'gray' },
}
const productTypeText: Record<AdminDistributionProductType, string> = { platform: '平台商品', store: '校区商品' }

function failText(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

export function DistributionCommissionsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [data, setData] = useState<AdminDistributionCommissionList | null>(null)
  const [loading, setLoading] = useState(false)
  const [page, setPage] = useState(1)
  const [level, setLevel] = useState<1 | 2 | undefined>(undefined)
  const [status, setStatus] = useState<AdminDistributionCommissionStatus | undefined>(undefined)
  const [productType, setProductType] = useState<AdminDistributionProductType | undefined>(undefined)
  const [campusId, setCampusId] = useState<string | undefined>(undefined)
  const [unrecoveredOnly, setUnrecoveredOnly] = useState(false)
  const [orderNoInput, setOrderNoInput] = useState('')
  const [beneficiaryInput, setBeneficiaryInput] = useState('')
  const [orderNo, setOrderNo] = useState('')
  const [beneficiary, setBeneficiary] = useState('')
  const [campusOptions, setCampusOptions] = useState<Array<{ value: string; label: string }>>([])
  const [campusLoading, setCampusLoading] = useState(false)
  const [detailOpen, setDetailOpen] = useState(false)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detail, setDetail] = useState<AdminDistributionCommissionDetail | null>(null)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await listAdminDistributionCommissions({
        level,
        status,
        product_type: productType,
        order_no: orderNo || undefined,
        beneficiary: beneficiary || undefined,
        campus_id: campusId,
        unrecovered: unrecoveredOnly || undefined,
        page,
        page_size: 20,
      }))
    } catch (error) {
      messageApi.error(failText(error, '分销佣金加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [beneficiary, campusId, level, messageApi, orderNo, page, productType, status, unrecoveredOnly])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    let active = true
    setCampusLoading(true)
    listManagedCampuses({ page: 1, page_size: 100 })
      .then((result) => {
        if (active) setCampusOptions(result.items.map((campus) => ({ value: campus.id, label: campus.name })))
      })
      .catch(() => {
        if (active) setCampusOptions([])
      })
      .finally(() => {
        if (active) setCampusLoading(false)
      })
    return () => { active = false }
  }, [])

  const applyKeywordFilters = () => {
    setOrderNo(orderNoInput.trim())
    setBeneficiary(beneficiaryInput.trim())
    setPage(1)
  }

  const resetFilters = () => {
    setLevel(undefined)
    setStatus(undefined)
    setProductType(undefined)
    setCampusId(undefined)
    setUnrecoveredOnly(false)
    setOrderNoInput('')
    setBeneficiaryInput('')
    setOrderNo('')
    setBeneficiary('')
    setPage(1)
  }

  const openDetail = async (record: AdminDistributionCommission) => {
    setDetailOpen(true)
    setDetail(null)
    setDetailLoading(true)
    try {
      setDetail(await getAdminDistributionCommission(record.id))
    } catch (error) {
      messageApi.error(failText(error, '佣金明细加载失败。'))
    } finally {
      setDetailLoading(false)
    }
  }

  const columns: ColumnsType<AdminDistributionCommission> = [
    {
      title: '订单 / 商品', width: 260, fixed: 'left',
      render: (_, record) => <div>
        <Typography.Text strong>{record.product_name || '—'}</Typography.Text>
        <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12 }}>{record.sku_name || '—'} · {productTypeText[record.product_type]}</Typography.Text>
        <Typography.Text copyable={Boolean(record.order_no)} style={{ display: 'block', fontSize: 12 }}>{record.order_no || '—'}</Typography.Text>
      </div>,
    },
    {
      title: '佣金受益人', width: 180,
      render: (_, record) => <UCell name={record.beneficiary.nickname || '未知用户'} sub={record.beneficiary.id || '—'} />,
    },
    { title: '级别', width: 80, render: (_, record) => <Pill tone={record.level === 1 ? 'blue' : 'orange'}>{record.level} 级</Pill> },
    { title: '比例', width: 90, render: (_, record) => `${(record.rate_bps / 100).toFixed(2)}%` },
    { title: '计佣基数', width: 110, render: (_, record) => money(record.basis_cash_amount) },
    { title: '佣金', width: 110, render: (_, record) => <Typography.Text strong>{money(record.commission_amount)}</Typography.Text> },
    { title: '已冲回', width: 110, render: (_, record) => money(record.reversal_amount) },
    { title: '净佣金', width: 110, render: (_, record) => <Typography.Text strong>{money(record.commission_amount - record.reversal_amount)}</Typography.Text> },
    {
      title: '回收情况', width: 140,
      render: (_, record) => <div>
        <span style={{ display: 'block', fontSize: 12 }}>钱包已入账 {money(record.wallet_credited_amount)}</span>
        <span style={{ display: 'block', fontSize: 12, color: record.unrecovered_amount > 0 ? '#dc2626' : '#6b7280' }}>待抵扣 {money(record.unrecovered_amount)}</span>
      </div>,
    },
    {
      title: '状态', width: 110,
      render: (_, record) => {
        const meta = statusMeta[record.status]
        return <Pill tone={meta.tone}>{meta.label}</Pill>
      },
    },
    { title: '入账时间', width: 170, render: (_, record) => timeText(record.settled_at) },
    { title: '操作', width: 80, fixed: 'right', render: (_, record) => <Button type="link" size="small" onClick={() => void openDetail(record)}>明细</Button> },
  ]

  const reversalColumns: ColumnsType<AdminDistributionCommissionDetail['reversals'][number]> = [
    { title: '退款明细 ID', dataIndex: 'refund_item_id', width: 130 },
    { title: '退款现金', dataIndex: 'refund_cash_amount', width: 120, render: money },
    { title: '本次冲回', dataIndex: 'reversal_amount', width: 120, render: money },
    { title: '余额回收', dataIndex: 'recovered_amount', width: 120, render: money },
    { title: '冲回时间', dataIndex: 'created_at', render: timeText },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="商品分销" extra={<Pill tone="blue">二级分佣 · 钱包入账 · 退款冲回</Pill>} />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="订单完成后按下单快照结算佣金"
        description="一级为直接分享人，二级为分享人的永久推荐人。自购不产生佣金；退款按现金比例冲回，钱包余额不足部分由后续佣金抵扣。"
      />
      <div className="xq-stats" style={{ marginBottom: 16 }}>
        <StatCard title="佣金总额" value={money(data?.summary.commission_amount)} />
        <StatCard title="一级佣金" value={money(data?.summary.level1_amount)} />
        <StatCard title="二级佣金" value={money(data?.summary.level2_amount)} />
        <StatCard title="退款冲回" value={money(data?.summary.reversal_amount)} valueColor="#d97706" />
        <StatCard title="净佣金" value={money(data?.summary.net_amount)} valueColor="#059669" />
        <StatCard title="待后续抵扣" value={money(data?.summary.unrecovered_amount)} valueColor="#dc2626" />
      </div>
      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          allowClear
          placeholder="全部级别"
          style={{ width: 110 }}
          value={level}
          onChange={(value) => { setLevel(value); setPage(1) }}
          options={[{ value: 1, label: '一级' }, { value: 2, label: '二级' }]}
        />
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 130 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={Object.entries(statusMeta).map(([value, meta]) => ({ value, label: meta.label }))}
        />
        <Select
          allowClear
          placeholder="全部商品"
          style={{ width: 120 }}
          value={productType}
          onChange={(value) => { setProductType(value); setPage(1) }}
          options={Object.entries(productTypeText).map(([value, label]) => ({ value, label }))}
        />
        <Select
          allowClear
          showSearch
          optionFilterProp="label"
          placeholder="全部校区"
          style={{ width: 160 }}
          loading={campusLoading}
          value={campusId}
          onChange={(value) => { setCampusId(value); setPage(1) }}
          options={campusOptions}
        />
        <Select
          value={unrecoveredOnly ? 'yes' : 'all'}
          style={{ width: 130 }}
          onChange={(value) => { setUnrecoveredOnly(value === 'yes'); setPage(1) }}
          options={[{ value: 'all', label: '全部回收状态' }, { value: 'yes', label: '仅看待抵扣' }]}
        />
        <Input placeholder="订单号" allowClear style={{ width: 180 }} value={orderNoInput} onChange={(event) => setOrderNoInput(event.target.value)} onPressEnter={applyKeywordFilters} />
        <Input placeholder="受益人昵称 / ID" allowClear style={{ width: 170 }} value={beneficiaryInput} onChange={(event) => setBeneficiaryInput(event.target.value)} onPressEnter={applyKeywordFilters} />
        <Button type="primary" onClick={applyKeywordFilters}>查询</Button>
        <Button onClick={resetFilters}>重置</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
      </div>
      <div className="xq-card xq-table">
        <Table<AdminDistributionCommission>
          rowKey="id"
          size="small"
          loading={loading}
          columns={columns}
          dataSource={data?.items ?? []}
          scroll={{ x: 1750 }}
          pagination={{
            current: page,
            pageSize: data?.pagination.page_size ?? 20,
            total: data?.pagination.total ?? 0,
            showSizeChanger: false,
            showTotal: (total) => `共 ${total} 条佣金`,
            onChange: setPage,
          }}
        />
      </div>

      <Drawer
        title={detail ? `佣金明细 · ${detail.order_no || detail.id}` : '佣金明细'}
        width={780}
        open={detailOpen}
        loading={detailLoading}
        onClose={() => setDetailOpen(false)}
      >
        {detail ? <>
          <Descriptions column={2} size="small" bordered items={[
            { key: 'order', label: '订单号', children: detail.order_no || '—' },
            { key: 'beneficiary', label: '受益人', children: `${detail.beneficiary.nickname || '未知用户'}（${detail.beneficiary.id || '—'}）` },
            { key: 'product', label: '商品', children: detail.product_name || '—' },
            { key: 'sku', label: 'SKU / 类型', children: `${detail.sku_name || '—'} · ${productTypeText[detail.product_type]}` },
            { key: 'level', label: '分销级别', children: `${detail.level} 级` },
            { key: 'rate', label: '订单快照比例', children: `${(detail.rate_bps / 100).toFixed(2)}%` },
            { key: 'basis', label: '计佣现金基数', children: money(detail.basis_cash_amount) },
            { key: 'commission', label: '佣金', children: money(detail.commission_amount) },
            { key: 'wallet', label: '钱包实际入账', children: money(detail.wallet_credited_amount) },
            { key: 'net', label: '净佣金', children: money(detail.commission_amount - detail.reversal_amount) },
            { key: 'reversal', label: '累计冲回', children: money(detail.reversal_amount) },
            { key: 'recovered', label: '余额已回收', children: money(detail.recovered_amount) },
            { key: 'unrecovered', label: '待后续抵扣', children: <Typography.Text type={detail.unrecovered_amount > 0 ? 'danger' : undefined}>{money(detail.unrecovered_amount)}</Typography.Text> },
            { key: 'settled', label: '入账时间', children: timeText(detail.settled_at) },
          ]} />
          <Typography.Title level={5} style={{ marginTop: 24 }}>退款冲回记录</Typography.Title>
          <Table
            rowKey="refund_item_id"
            size="small"
            columns={reversalColumns}
            dataSource={detail.reversals}
            pagination={false}
            locale={{ emptyText: '暂无退款冲回记录' }}
          />
        </> : null}
      </Drawer>
    </div>
  )
}
