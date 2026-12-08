import { DownloadOutlined, ReloadOutlined } from '@ant-design/icons'
import { Button, Col, DatePicker, Row, Select, Space, Statistic, Table, Tag } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import type { MessageInstance } from 'antd/es/message/interface'
import { useCallback, useEffect, useState } from 'react'
import type { ChainBreakdownRow, ChainSettlementItem, ChainSettlementsResponse, ChainSettlementSummary } from '../../api/admin'

const money = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : `¥${(cents / 100).toFixed(2)}`)
const timeText = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const statusColor = (status: string): string => ({ pending: 'orange', confirmed: 'blue', paid: 'green' } as Record<string, string>)[status] ?? 'default'

const settlementColumns: ColumnsType<ChainSettlementItem> = [
  { title: '结算单号', width: 160, render: (_, r) => r.batch_no },
  { title: '门店', width: 160, render: (_, r) => r.store?.name ?? '—' },
  { title: '校区', width: 140, render: (_, r) => r.campus?.name ?? '—' },
  { title: '账期', width: 200, render: (_, r) => `${r.period_start ?? '—'} ~ ${r.period_end ?? '—'}` },
  { title: '营业额', width: 110, render: (_, r) => money(r.gross_amount) },
  { title: '退款', width: 100, render: (_, r) => money(r.refunded_amount) },
  { title: '净额', width: 110, render: (_, r) => <strong>{money(r.net_amount)}</strong> },
  { title: '平台佣金', width: 110, render: (_, r) => money(r.commission_amount) },
  { title: '分销佣金', width: 110, render: (_, r) => money(r.distribution_amount) },
  { title: '订单数', width: 90, render: (_, r) => r.item_count },
  { title: '状态', width: 90, render: (_, r) => <Tag color={statusColor(r.status)}>{r.status}</Tag> },
  { title: '确认时间', width: 170, render: (_, r) => timeText(r.confirmed_at) },
  { title: '打款时间', width: 170, render: (_, r) => timeText(r.paid_at) },
]

interface Props {
  id: string
  breakdownKey: 'campus_breakdown' | 'store_breakdown'
  breakdownLabel: string
  canSettle: boolean
  messageApi: MessageInstance
  fetch: (filters: Record<string, unknown>) => Promise<ChainSettlementsResponse>
  exportBlob: (filters: Record<string, unknown>) => Promise<Blob>
}

export function ChainSettlementPanel({ id, breakdownKey, breakdownLabel, canSettle, messageApi, fetch, exportBlob }: Props) {
  const [loading, setLoading] = useState(false)
  const [data, setData] = useState<ChainSettlementsResponse | null>(null)
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState<string | undefined>(undefined)
  const [period, setPeriod] = useState<[string, string] | null>(null)
  const [exportBusy, setExportBusy] = useState(false)

  const buildFilters = useCallback((): Record<string, unknown> => {
    const filters: Record<string, unknown> = { status, page, page_size: 20 }
    if (period) { filters.period_start = period[0]; filters.period_end = period[1] }
    return filters
  }, [period, status, page])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setData(await fetch(buildFilters()))
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '结算数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [buildFilters, fetch, messageApi])

  useEffect(() => { void load() }, [load])

  const summary: ChainSettlementSummary | null = data?.summary ?? null
  const breakdown: ChainBreakdownRow[] = (data?.[breakdownKey] as ChainBreakdownRow[] | undefined) ?? []

  const doExport = async () => {
    setExportBusy(true)
    try {
      const blob = await exportBlob(buildFilters())
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `${breakdownLabel}-结算汇总-${id}.xlsx`
      anchor.click()
      URL.revokeObjectURL(url)
      messageApi.success('结算汇总已导出。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '导出失败。')
    } finally {
      setExportBusy(false)
    }
  }

  const breakdownColumns: ColumnsType<ChainBreakdownRow> = [
    { title: breakdownLabel, dataIndex: 'label', render: (v: string) => v || '—' },
    { title: '结算笔数', dataIndex: 'settlement_count', width: 110 },
    { title: '营业额', width: 120, render: (_, r) => money(r.gross_amount) },
    { title: '净额', width: 120, render: (_, r) => <strong>{money(r.net_amount)}</strong> },
    { title: '平台佣金', width: 120, render: (_, r) => money(r.commission_amount) },
  ]

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Row gutter={12}>
        <Col xs={12} md={6}><Statistic title="营业额" value={money(summary?.gross_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="净额" value={money(summary?.net_amount)} valueStyle={{ color: '#16a34a' }} /></Col>
        <Col xs={12} md={6}><Statistic title="平台佣金" value={money(summary?.commission_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="分销佣金" value={money(summary?.distribution_amount)} /></Col>
        <Col xs={12} md={6}><Statistic title="订单数" value={summary?.item_count ?? 0} /></Col>
        <Col xs={12} md={6}><Statistic title="结算笔数" value={summary?.settlement_count ?? 0} /></Col>
        <Col xs={12} md={6}><Statistic title="待结算" value={summary?.pending_count ?? 0} valueStyle={{ color: '#ea580c' }} /></Col>
        <Col xs={12} md={6}><Statistic title="已打款" value={summary?.paid_count ?? 0} valueStyle={{ color: '#16a34a' }} /></Col>
      </Row>

      <div>
        <div style={{ fontWeight: 600, marginBottom: 8 }}>按{breakdownLabel}汇总</div>
        <Table
          rowKey="dimension_id"
          size="small"
          columns={breakdownColumns}
          dataSource={breakdown}
          pagination={false}
          locale={{ emptyText: `暂无${breakdownLabel}结算数据` }}
        />
      </div>

      <Space wrap>
        <Select
          allowClear
          placeholder="全部状态"
          style={{ width: 140 }}
          value={status}
          onChange={(value) => { setStatus(value); setPage(1) }}
          options={[{ value: 'pending', label: '待结算' }, { value: 'confirmed', label: '已确认' }, { value: 'paid', label: '已打款' }]}
        />
        <DatePicker.RangePicker
          onChange={(dates) => {
            const range = dates as any
            if (range && range[0] && range[1]) {
              setPeriod([range[0].format('YYYY-MM-DD'), range[1].format('YYYY-MM-DD')])
            } else {
              setPeriod(null)
            }
            setPage(1)
          }}
        />
        <Button type="primary" onClick={() => { setPage(1); void load() }}>查询</Button>
        <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        <Button icon={<DownloadOutlined />} loading={exportBusy} disabled={!canSettle} onClick={() => void doExport()}>导出汇总</Button>
      </Space>

      <Table
        rowKey="id"
        size="small"
        loading={loading}
        columns={settlementColumns}
        dataSource={data?.items ?? []}
        scroll={{ x: 1700 }}
        pagination={{ current: page, pageSize: 20, total: data?.pagination.total ?? 0, showSizeChanger: false, showTotal: (v) => `共 ${v} 笔结算`, onChange: setPage }}
      />
    </Space>
  )
}
