import { DownloadOutlined } from '@ant-design/icons'
import { Button, Card, DatePicker, Segmented, Select, Space, Table, Tooltip } from 'antd'
import * as echarts from 'echarts/core'
import { BarChart, LineChart } from 'echarts/charts'
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  ApiError,
  getAdminStoreAnalytics,
  listManagedCampuses,
  type AdminStoreAnalyticsOverview,
  type AdminStoreAnalyticsRankingItem,
  type AdminStoreAnalyticsRow,
  type ManagedCampus,
} from '../../api/admin'
import { PageHead, Pill, UCell, type PillTone } from '../../components/xq'
import { navigate } from '../../routes'
import { useAdminAuth } from '../auth/AdminAuthContext'

echarts.use([BarChart, LineChart, GridComponent, TooltipComponent, LegendComponent, CanvasRenderer])

const money = (cents: number) => `¥${(cents / 100).toLocaleString('zh-CN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
const shortDate = (value: string) => value.slice(5)
const number = (value: number) => value.toLocaleString('zh-CN')

const statusTone: Record<string, PillTone> = {
  pending: 'blue',
  active: 'green',
  suspended: 'orange',
  rejected: 'gray',
  closed: 'gray',
}

const storeBusinessLabels: Record<string, string> = { open: '营业中', resting: '休息中' }
const storeStatusLabels: Record<string, string> = { pending: '待审核', suspended: '已暂停', rejected: '已驳回', closed: '已关闭' }

const statusText = (row: AdminStoreAnalyticsRow) => {
  if (row.status !== 'active') {
    return { text: storeStatusLabels[row.status] ?? row.status, tone: statusTone[row.status] ?? 'gray' as PillTone }
  }
  return row.business_status === 'open'
    ? { text: '营业中', tone: 'green' as PillTone }
    : { text: storeBusinessLabels[row.business_status] ?? '休息中', tone: 'orange' as PillTone }
}

const delta = (value: number) => ({
  text: `${value > 0 ? '↑' : value < 0 ? '↓' : '—'} ${Math.abs(value).toFixed(1)}%`,
  color: value > 0 ? '#16a34a' : value < 0 ? '#dc2626' : '#9ca3af',
})

const ranges = [
  { label: '今日', value: 'today' },
  { label: '昨日', value: 'yesterday' },
  { label: '近 7 天', value: '7d' },
  { label: '近 30 天', value: '30d' },
]

export function StoreAnalyticsPage() {
  const { admin } = useAdminAuth()
  const isPlatformView = !(admin?.roles.includes('campus_agent') || admin?.roles.includes('region_agent'))
  const [range, setRange] = useState('today')
  const [custom, setCustom] = useState<[string, string] | null>(null)
  const [campusId, setCampusId] = useState('')
  const [campuses, setCampuses] = useState<ManagedCampus[]>([])
  const [pickerKey, setPickerKey] = useState(0)
  const [sort, setSort] = useState<'revenue' | 'orders'>('revenue')
  const [rankKey, setRankKey] = useState<'revenue' | 'orders'>('revenue')
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(10)
  const [data, setData] = useState<AdminStoreAnalyticsOverview | null>(null)
  const [loading, setLoading] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [error, setError] = useState('')
  const chartRef = useRef<HTMLDivElement | null>(null)
  const chart = useRef<echarts.ECharts | null>(null)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const result = await getAdminStoreAnalytics({
        range,
        from: range === 'custom' ? custom?.[0] : undefined,
        to: range === 'custom' ? custom?.[1] : undefined,
        campus_id: campusId || undefined,
        sort,
        page,
        page_size: pageSize,
      })
      setData(result)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : '营业统计加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [campusId, custom, page, pageSize, range, sort])

  useEffect(() => {
    if (!isPlatformView) return
    listManagedCampuses({ page: 1, page_size: 200 })
      .then((result) => setCampuses(result.items))
      .catch(() => setCampuses([]))
  }, [isPlatformView])

  useEffect(() => {
    void load()
  }, [load])

  const trend = useMemo(() => data?.trend ?? [], [data])
  const trendOption = useMemo(() => ({
    grid: { left: 46, right: 46, top: 24, bottom: 30 },
    tooltip: { trigger: 'axis' },
    legend: { show: false },
    xAxis: {
      type: 'category',
      data: trend.map((item) => shortDate(item.date)),
      axisLine: { lineStyle: { color: '#e5e7eb' } },
      axisTick: { show: false },
      axisLabel: { color: '#9ca3af' },
    },
    yAxis: [
      {
        type: 'value',
        splitLine: { lineStyle: { color: '#f1f5f2' } },
        axisLabel: { color: '#9ca3af', formatter: (value: number) => `${Math.round(value / 100)}` },
      },
      {
        type: 'value',
        splitLine: { show: false },
        axisLabel: { color: '#9ca3af' },
      },
    ],
    series: [
      {
        name: '营业额',
        type: 'bar',
        barMaxWidth: 34,
        itemStyle: { borderRadius: [5, 5, 0, 0], color: '#22c55e' },
        data: trend.map((item) => item.gross_amount),
      },
      {
        name: '有效订单',
        type: 'line',
        yAxisIndex: 1,
        smooth: true,
        symbolSize: 6,
        lineStyle: { width: 2.4, color: '#f59e0b' },
        itemStyle: { color: '#f59e0b' },
        data: trend.map((item) => item.order_count),
      },
    ],
  }), [trend])

  useEffect(() => {
    if (!chartRef.current) return
    chart.current ??= echarts.init(chartRef.current)
    chart.current.setOption(trendOption, true)
  }, [trendOption])

  useEffect(() => {
    const onResize = () => chart.current?.resize()
    window.addEventListener('resize', onResize)
    return () => {
      window.removeEventListener('resize', onResize)
      chart.current?.dispose()
      chart.current = null
    }
  }, [])

  const summary = data?.summary
  const compare = data?.compare
  const ranking = data?.ranking[rankKey] ?? []
  const maxRank = Math.max(1, ...ranking.map((item) => rankKey === 'revenue' ? item.gross_amount : item.order_count))

  const exportCsv = async () => {
    if (!data?.store_rows.pagination.total) return
    setExporting(true)
    try {
      const size = 100
      const rows: AdminStoreAnalyticsRow[] = []
      let current = 1
      let lastPage = 1
      do {
        const result = await getAdminStoreAnalytics({
          range,
          from: range === 'custom' ? custom?.[0] : undefined,
          to: range === 'custom' ? custom?.[1] : undefined,
          campus_id: campusId || undefined,
          sort,
          page: current,
          page_size: size,
        })
        rows.push(...result.store_rows.items)
        lastPage = result.store_rows.pagination.last_page
        current += 1
      } while (current <= lastPage)

      if (!rows.length) return
      const head = ['门店ID', '门店', '状态', '有效订单', '营业额(元)', '退款(元)', '净营业额(元)', '客单价(元)', '会员数']
      const body = rows.map((row) => [
        row.store_id,
        row.name,
        statusText(row).text,
        row.order_count,
        (row.gross_amount / 100).toFixed(2),
        (row.refunded_amount / 100).toFixed(2),
        (row.net_amount / 100).toFixed(2),
        (row.avg_order_amount / 100).toFixed(2),
        row.member_count,
      ])
      const csv = [head, ...body].map((line) => line.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\n')
      const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `门店营业统计-${data.range.from}-${data.range.to}.csv`
      link.click()
      URL.revokeObjectURL(url)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : '导出失败，请稍后重试。')
    } finally {
      setExporting(false)
    }
  }

  const rankBadge = (index: number) => {
    const medals = ['#f59e0b', '#94a3b8', '#f97316']
    return (
      <span style={{
        width: 20, height: 20, borderRadius: 6, display: 'inline-grid', placeItems: 'center', flex: '0 0 20px',
        fontSize: 11, fontWeight: 700, color: '#fff',
        background: medals[index] ?? '#cbd5cd',
      }}>{index + 1}</span>
    )
  }

  const columns = [
    {
      title: '门店',
      dataIndex: 'name',
      render: (_: unknown, row: AdminStoreAnalyticsRow) => <UCell name={row.name} sub={`ID ${row.store_id}`} avatar={row.logo_url} />,
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 96,
      render: (_: unknown, row: AdminStoreAnalyticsRow) => {
        const state = statusText(row)
        return <Pill tone={state.tone}>{state.text}</Pill>
      },
    },
    { title: '有效订单', dataIndex: 'order_count', align: 'right' as const, render: (value: number) => number(value) },
    { title: '营业额', dataIndex: 'gross_amount', align: 'right' as const, render: (value: number) => money(value) },
    { title: '退款', dataIndex: 'refunded_amount', align: 'right' as const, render: (value: number) => money(value) },
    { title: '净营业额', dataIndex: 'net_amount', align: 'right' as const, render: (value: number) => money(value) },
    { title: '客单价', dataIndex: 'avg_order_amount', align: 'right' as const, render: (value: number) => money(value) },
    { title: '会员', dataIndex: 'member_count', align: 'right' as const, render: (value: number) => number(value) },
    {
      title: '操作',
      key: 'actions',
      align: 'right' as const,
      render: (_: unknown, row: AdminStoreAnalyticsRow) => (
        <Button type="link" size="small" onClick={() => navigate(`/stores/orders?store_id=${encodeURIComponent(row.store_id)}`)}>查看订单</Button>
      ),
    },
  ]

  return (
    <div className="xq-page">
      <PageHead
        title="营业统计"
        extra={
          <Space wrap>
            {isPlatformView ? (
              <Select
                value={campusId}
                style={{ width: 190 }}
                placeholder="全部校区"
                onChange={(value) => {
                  setCampusId(value)
                  setPage(1)
                }}
                options={[{ label: '全部校区', value: '' }, ...campuses.map((campus) => ({ label: campus.name, value: campus.id }))]}
              />
            ) : null}
            <Segmented
              options={ranges}
              value={range}
              onChange={(value) => {
                setRange(String(value))
                setPage(1)
              }}
            />
            <DatePicker.RangePicker
              key={pickerKey}
              onChange={(_, strings) => {
                if (!strings[0] || !strings[1]) return
                setCustom([strings[0], strings[1]])
                setRange('custom')
                setPage(1)
              }}
            />
            <Select
              value={sort}
              style={{ width: 132 }}
              onChange={(value) => {
                setSort(value)
                setPage(1)
              }}
              options={[
                { label: '按营业额排序', value: 'revenue' },
                { label: '按订单量排序', value: 'orders' },
              ]}
            />
            <Button onClick={() => { setPickerKey((key) => key + 1); setCustom(null); setRange('today'); setPage(1) }}>重置</Button>
          </Space>
        }
      />

      {!data?.campus && isPlatformView ? (
        <div style={{ marginBottom: 12, color: '#6b7280', fontSize: 12 }}>当前为全部校区汇总视图，可在顶部选择单个校区查看。</div>
      ) : null}
      {error ? <div style={{ marginBottom: 12, color: '#dc2626', fontSize: 12 }}>{error}</div> : null}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: 14, marginBottom: 14 }}>
        {[
          { label: '营业额', value: money(summary?.gross_amount ?? 0), change: compare?.gross_amount, note: '已支付门店商品现金实付' },
          { label: '净营业额', value: money(summary?.net_amount ?? 0), change: compare?.gross_amount, note: `退款 ${money(summary?.refunded_amount ?? 0)}` },
          { label: '有效订单', value: number(summary?.valid_order_count ?? 0), change: compare?.valid_order_count, note: `取消/退款 ${summary?.invalid_order_count ?? 0} 单` },
          { label: '客单价', value: money(summary?.avg_order_amount ?? 0), change: compare?.avg_order_amount, note: '净营业额 ÷ 有效订单' },
        ].map((item) => {
          const trendValue = delta(item.change ?? 0)
          return (
            <Card key={item.label} loading={loading && !data} styles={{ body: { padding: 16 } }}>
              <div style={{ color: '#6b7280', fontSize: 12 }}>{item.label}</div>
              <div style={{ fontSize: 26, fontWeight: 650, letterSpacing: '-0.02em', margin: '8px 0 6px', fontVariantNumeric: 'tabular-nums' }}>{item.value}</div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 11, color: '#9ca3af' }}>
                <span style={{ color: trendValue.color, fontWeight: 600 }}>{trendValue.text}</span>
                <span>{item.note}</span>
              </div>
            </Card>
          )
        })}
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: 14, marginBottom: 14 }}>
        <Card title="门店概况" style={{ height: '100%' }} styles={{ body: { paddingTop: 8 } }}>
          <MiniGrid items={[
            { label: '全部门店', value: data?.stores.total ?? 0, color: '#3b82f6' },
            { label: '营业中', value: data?.stores.active ?? 0, color: '#22c55e' },
            { label: '休息中', value: data?.stores.resting ?? 0, color: '#f59e0b' },
            { label: '待审核', value: data?.stores.pending ?? 0, color: '#9ca3af' },
          ]} />
        </Card>
        <Card title="订单概况" style={{ height: '100%' }} styles={{ body: { paddingTop: 8 } }}>
          <MiniGrid items={[
            { label: '待接单', value: data?.orders.pending_accept ?? 0, color: '#f59e0b' },
            { label: '待配送', value: data?.orders.pending_delivery ?? 0, color: '#3b82f6' },
            { label: '已完成', value: data?.orders.completed ?? 0, color: '#22c55e' },
            { label: '退款中', value: data?.orders.refunding ?? 0, color: '#ef4444' },
          ]} />
        </Card>
        <Card title="配送概况" style={{ height: '100%' }} styles={{ body: { paddingTop: 8 } }}>
          <MiniGrid items={[
            { label: '待接单', value: data?.delivery.pending ?? 0, color: '#f59e0b' },
            { label: '配送中', value: data?.delivery.delivering ?? 0, color: '#3b82f6' },
            { label: '已送达', value: data?.delivery.delivered ?? 0, color: '#22c55e' },
            { label: '异常', value: data?.delivery.exception ?? 0, color: '#ef4444' },
          ]} />
        </Card>
        <Card title="会员概况" style={{ height: '100%' }} styles={{ body: { paddingTop: 8 } }}>
          <MiniGrid items={[
            { label: '会员总数', value: number(data?.members.total ?? 0), color: '#3b82f6' },
            { label: '今日新增', value: number(data?.members.new_today ?? 0), color: '#22c55e' },
            { label: '复购率', value: `${data?.members.repurchase_rate ?? 0}%`, color: '#f59e0b' },
            { label: '会员消费占比', value: `${data?.members.consumption_share ?? 0}%`, color: '#9ca3af' },
          ]} />
        </Card>
      </div>

      <Card
        title="营业趋势"
        extra={<span style={{ fontSize: 12, color: '#9ca3af' }}>营业额（元） / 有效订单（单）</span>}
        style={{ marginBottom: 14 }}
      >
        <div ref={chartRef} style={{ width: '100%', height: 260 }} />
        {!trend.length ? <div style={{ textAlign: 'center', color: '#9ca3af', fontSize: 12, marginTop: -150, marginBottom: 120 }}>当前时间段暂无数据</div> : null}
      </Card>

      <div style={{ display: 'grid', gridTemplateColumns: '1.55fr 1fr', gap: 14, marginBottom: 14 }}>
        <Card
          title="门店排行榜"
          extra={
            <Segmented
              size="small"
              value={rankKey}
              onChange={(value) => setRankKey(value as 'revenue' | 'orders')}
              options={[{ label: '营业额', value: 'revenue' }, { label: '订单量', value: 'orders' }]}
            />
          }
        >
          <div style={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
            {ranking.length ? ranking.map((item: AdminStoreAnalyticsRankingItem, index: number) => {
              const value = rankKey === 'revenue' ? item.gross_amount : item.order_count
              return (
                <div key={`${item.store_id}-${index}`} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 6px', borderRadius: 9 }}>
                  {rankBadge(index)}
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ fontSize: 12.5, fontWeight: 500, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{item.name}</div>
                    <div style={{ height: 4, borderRadius: 3, background: '#eef3ef', marginTop: 5, overflow: 'hidden' }}>
                      <div style={{ height: '100%', width: `${Math.max(4, (value / maxRank) * 100)}%`, borderRadius: 3, background: 'linear-gradient(90deg,#4ade80,#16a34a)' }} />
                    </div>
                  </div>
                  <div style={{ textAlign: 'right', flex: '0 0 86px' }}>
                    <div style={{ fontSize: 12.5, fontWeight: 600, fontVariantNumeric: 'tabular-nums' }}>
                      {rankKey === 'revenue' ? money(item.gross_amount) : `${number(item.order_count)} 单`}
                    </div>
                    <div style={{ fontSize: 10.5, color: '#9ca3af', marginTop: 2 }}>
                      {rankKey === 'revenue' ? `${number(item.order_count)} 单` : money(item.gross_amount)}
                    </div>
                  </div>
                </div>
              )
            }) : <div style={{ textAlign: 'center', color: '#9ca3af', fontSize: 12, padding: '24px 0' }}>暂无排行数据</div>}
          </div>
        </Card>

        <Card title="待办提醒" extra={<span style={{ fontSize: 12, color: '#9ca3af' }}>本校区</span>}>
          <TodoRow label="门店待审核" note="新提交入驻申请" count={data?.todos.store_review ?? 0} bg="#eff6ff" color="#1d4ed8" onClick={() => navigate('/stores')} />
          <TodoRow label="待处理退款" note="超过 24 小时需优先处理" count={data?.todos.refunds ?? 0} bg="#fef2f2" color="#dc2626" onClick={() => navigate('/after-sales')} />
          <TodoRow label="配送异常" note="骑手未接单 / 配送超时" count={data?.todos.delivery_exceptions ?? 0} bg="#fff7ed" color="#c2410c" onClick={() => navigate('/yunlaba/deliveries')} />
          <TodoRow label="待结算批次" note="生成并确认门店结算" count={data?.todos.settlements ?? 0} bg="#ecfdf3" color="#15803d" onClick={() => navigate('/stores')} />
        </Card>
      </div>

      <Card
        title="门店明细"
        extra={
          <Space size={12}>
            <Tooltip title="营业额口径：已支付门店商品现金实付，退款单列"><span style={{ fontSize: 12, color: '#9ca3af' }}>共 {data?.store_rows.pagination.total ?? 0} 家门店</span></Tooltip>
            <Button size="small" icon={<DownloadOutlined />} loading={exporting} disabled={!data?.store_rows.pagination.total} onClick={exportCsv}>导出</Button>
          </Space>
        }
      >
        <Table
          rowKey="store_id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={data?.store_rows.items ?? []}
          pagination={{
            current: page,
            pageSize,
            total: data?.store_rows.pagination.total ?? 0,
            showSizeChanger: true,
            pageSizeOptions: [10, 20, 50, 100],
            showTotal: (total) => `共 ${total} 家门店`,
            onChange: (nextPage, nextSize) => {
              setPage(nextPage)
              if (nextSize !== pageSize) {
                setPageSize(nextSize)
                setPage(1)
              }
            },
          }}
          scroll={{ x: 980 }}
        />
      </Card>
    </div>
  )
}

function MiniGrid({ items }: { items: Array<{ label: string; value: number | string; color: string }> }) {
  return (
    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10 }}>
      {items.map((item) => (
        <div key={item.label} style={{ background: '#fafbfa', border: '1px solid #eef1ef', borderRadius: 10, padding: '10px 11px' }}>
          <div style={{ fontSize: 20, fontWeight: 650, fontVariantNumeric: 'tabular-nums', lineHeight: 1.1 }}>{item.value}</div>
          <div style={{ fontSize: 11, color: '#6b7280', marginTop: 3, display: 'flex', alignItems: 'center', gap: 5 }}>
            <i style={{ width: 6, height: 6, borderRadius: '50%', background: item.color }} />
            {item.label}
          </div>
        </div>
      ))}
    </div>
  )
}

function TodoRow({ label, note, count, bg, color, onClick }: { label: string; note: string; count: number; bg: string; color: string; onClick: () => void }) {
  return (
    <div
      role="button"
      tabIndex={0}
      onClick={onClick}
      onKeyDown={(event) => event.key === 'Enter' && onClick()}
      style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '11px 8px', borderRadius: 9, cursor: 'pointer' }}
    >
      <div style={{ width: 28, height: 28, borderRadius: 8, display: 'grid', placeItems: 'center', fontSize: 12, background: bg, color, flex: '0 0 28px' }}>{label.slice(0, 1)}</div>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: 12.5, fontWeight: 500 }}>{label}</div>
        <div style={{ fontSize: 11, color: '#9ca3af', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{note}</div>
      </div>
      <div style={{ fontSize: 12, fontWeight: 700, color: count > 0 ? '#dc2626' : '#9ca3af', fontVariantNumeric: 'tabular-nums' }}>{count}</div>
    </div>
  )
}
