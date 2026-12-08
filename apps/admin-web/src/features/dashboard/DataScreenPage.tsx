import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from 'react'
import { message } from 'antd'
import {
  ApiError,
  getDataScreen,
  listOperationsCampusOptions,
  type DataScreenData,
} from '../../api/admin'
import '../../styles/data-screen.css'

const PLATFORM_COLORS = ['#2de08a', '#38bdf8', '#a78bfa', '#f59e0b', '#f472b6']
const FEED_COLORS: Record<string, string> = {
  talent: '#2de08a',
  task: '#38bdf8',
  completed: '#a78bfa',
  like: '#f472b6',
  comment: '#f59e0b',
}

const numberFmt = new Intl.NumberFormat('zh-CN')

function fmt(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—'
  return numberFmt.format(value)
}

function compact(value: number): string {
  if (value >= 100000000) return `${(value / 100000000).toFixed(2)}亿`
  if (value >= 10000) return `${(value / 10000).toFixed(1)}万`
  return numberFmt.format(value)
}

function changeText(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—'
  return `${value >= 0 ? '+' : ''}${value.toFixed(1)}%`
}

function formatClock(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return date.toLocaleTimeString('zh-CN', { hour12: false })
}

function linePath(values: number[], max: number): string {
  if (!values.length) return ''
  const step = values.length > 1 ? 100 / (values.length - 1) : 100
  return values
    .map((value, index) => {
      const x = values.length > 1 ? index * step : 50
      const y = 40 - 3 - (value / Math.max(max, 1)) * 32
      return `${index === 0 ? 'M' : 'L'}${x.toFixed(2)} ${y.toFixed(2)}`
    })
    .join(' ')
}

function areaPath(values: number[], max: number): string {
  const line = linePath(values, max)
  return line ? `${line} L100 40 L0 40 Z` : ''
}

function axisLabels(items: Array<{ date: string }>): string[] {
  const count = items.length
  if (!count) return []
  const step = count <= 7 ? 1 : Math.ceil(count / 6)
  return items.map((item, index) => (index === 0 || index === count - 1 || index % step === 0 ? item.date : ''))
}

function donutGradient(rows: Array<{ ratio: number }>): string {
  let cursor = 0
  const stops = rows.map((row, index) => {
    const start = cursor
    cursor = Math.min(100, cursor + row.ratio)
    return `${PLATFORM_COLORS[index % PLATFORM_COLORS.length]} ${start}% ${cursor}%`
  })
  if (cursor < 100) stops.push(`rgba(255,255,255,0.06) ${cursor}% 100%`)
  return `conic-gradient(${stops.join(',')})`
}

function Panel({ title, meta, children }: { title: string; meta?: string; children: ReactNode }) {
  return (
    <section className="ds-panel">
      <div className="ds-panel-head">
        <h3>{title}</h3>
        {meta ? <span>{meta}</span> : null}
      </div>
      <div className="ds-panel-body">{children}</div>
    </section>
  )
}

function KpiCard({
  label,
  value,
  accent,
  foot,
}: {
  label: string
  value: string
  accent: string
  foot: ReactNode
}) {
  return (
    <div className="ds-kpi" style={{ '--accent': accent } as CSSProperties}>
      <div className="ds-kpi-label">{label}</div>
      <div className="ds-kpi-value">{value}</div>
      <div className="ds-kpi-foot">{foot}</div>
    </div>
  )
}

export function DataScreenPage() {
  const [data, setData] = useState<DataScreenData | null>(null)
  const [campuses, setCampuses] = useState<Array<{ id: string; name: string }>>([])
  const [campusPublicId, setCampusPublicId] = useState<string | undefined>()
  const [days, setDays] = useState(7)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [messageApi, contextHolder] = message.useMessage()
  const pageRef = useRef<HTMLDivElement>(null)
  const requestSeq = useRef(0)

  const load = useCallback(async (force = false) => {
    const seq = ++requestSeq.current
    setLoading(true)
    try {
      const result = await getDataScreen({ campus_public_id: campusPublicId, days, refresh: force })
      if (seq !== requestSeq.current) return
      setData(result)
      setError('')
    } catch (err) {
      if (seq !== requestSeq.current) return
      const text = err instanceof ApiError ? err.message : '数字大屏数据加载失败。'
      setError(text)
      messageApi.error(text)
    } finally {
      if (seq === requestSeq.current) setLoading(false)
    }
  }, [campusPublicId, days, messageApi])

  useEffect(() => {
    void load()
  }, [load])

  useEffect(() => {
    const timer = window.setInterval(() => { void load() }, 60000)
    return () => window.clearInterval(timer)
  }, [load])

  useEffect(() => {
    listOperationsCampusOptions({ limit: 100 })
      .then((result) => setCampuses(result.items))
      .catch(() => undefined)
  }, [])

  const toggleFullscreen = () => {
    const element = pageRef.current
    if (!element) return
    if (!document.fullscreenElement) {
      void element.requestFullscreen().catch(() => messageApi.warning('当前浏览器不支持全屏。'))
    } else {
      void document.exitFullscreen()
    }
  }

  const talentLabels = useMemo(() => axisLabels(data?.trends.talents ?? []), [data])
  const taskLabels = useMemo(() => axisLabels(data?.trends.tasks ?? []), [data])
  const engagementLabels = useMemo(() => axisLabels(data?.trends.engagement ?? []), [data])

  const platformRows = data?.distributions.platforms ?? []
  const categoryRows = data?.distributions.categories ?? []
  const campusRows = data?.rankings.campuses ?? []
  const talentRows = data?.rankings.talents ?? []
  const feedRows = (data?.feed ?? []).slice(0, 5)
  const summary = data?.summary
  const taskSummary = summary?.tasks
  const completedSummary = summary?.completed

  const talentTotalMax = Math.max(1, ...(data?.trends.talents.map((item) => item.total) ?? [1]))
  const talentNewMax = Math.max(1, ...(data?.trends.talents.map((item) => item.new) ?? [1]))
  const taskMax = Math.max(1, ...(data?.trends.tasks.flatMap((item) => [item.published, item.completed]) ?? [1]))
  const engagementMax = Math.max(1, ...(data?.trends.engagement.flatMap((item) => [item.likes, item.comments]) ?? [1]))
  const campusMax = Math.max(1, ...campusRows.map((item) => item.dau))
  const categoryMax = Math.max(1, ...categoryRows.map((item) => item.count))
  const rangeLabel = days === 1 ? '今日' : `近 ${days} 天`

  return (
    <div className="ds-page" ref={pageRef}>
      {contextHolder}
      <header className="ds-head">
        <div className="ds-brand">
          <div className="ds-logo">校</div>
          <div>
            <div className="ds-title">校园任务商城</div>
            <div className="ds-sub">OPERATIONS DATA SCREEN</div>
          </div>
        </div>
        <div className="ds-head-center">
          <h1>运营数据大屏</h1>
          <div className="ds-updated">
            <span className="ds-live-dot" />
            数据更新于 {data ? formatClock(data.meta.generated_at) : '—'} · 每 60 秒自动刷新
          </div>
        </div>
        <div className="ds-tools">
          <select
            className="ds-select"
            aria-label="选择校区"
            title="选择校区"
            value={campusPublicId ?? ''}
            onChange={(event) => setCampusPublicId(event.target.value || undefined)}
          >
            <option value="">全部校区</option>
            {campuses.map((campus) => (
              <option key={campus.id} value={campus.id}>{campus.name}</option>
            ))}
          </select>
          <select
            className="ds-select"
            aria-label="选择时间范围"
            title="选择时间范围"
            value={days}
            onChange={(event) => setDays(Number(event.target.value))}
          >
            <option value={1}>今日</option>
            <option value={7}>近 7 天</option>
            <option value={30}>近 30 天</option>
          </select>
          <button className="ds-btn" type="button" onClick={() => void load(true)} disabled={loading}>刷新</button>
          <button className="ds-btn" type="button" onClick={toggleFullscreen}>全屏</button>
        </div>
      </header>

      {error ? <div className="ds-error" style={{ marginTop: 12 }}>{error}</div> : null}

      {!data ? (
        <div className="ds-empty" style={{ minHeight: 420 }}>{loading ? '数据加载中…' : '暂无数据'}</div>
      ) : (
        <div className="ds-body">
          <div className="ds-kpis">
            <KpiCard
              label="达人数"
              value={fmt(summary?.talents.total)}
              accent="#2de08a"
              foot={<><span>今日 <b>{fmt(summary?.talents.today)}</b></span><i /><span>较昨日 <b>{changeText(summary?.talents.change_pct)}</b></span></>}
            />
            <KpiCard
              label="任务数"
              value={fmt(summary?.tasks.total)}
              accent="#38bdf8"
              foot={<><span>今日 <b>{fmt(taskSummary?.today)}</b></span><i /><span>已发布 <b>{fmt(taskSummary?.published)}</b></span></>}
            />
            <KpiCard
              label="浏览数"
              value={fmt(summary?.views.total)}
              accent="#a78bfa"
              foot={<span>累计浏览 · 今日增量暂未接入</span>}
            />
            <KpiCard
              label="点赞数"
              value={fmt(summary?.likes.total)}
              accent="#f472b6"
              foot={<><span>今日 <b>{fmt(summary?.likes.today)}</b></span><i /><span>较昨日 <b>{changeText(summary?.likes.change_pct)}</b></span></>}
            />
            <KpiCard
              label="评论数"
              value={fmt(summary?.comments.total)}
              accent="#f59e0b"
              foot={<><span>今日 <b>{fmt(summary?.comments.today)}</b></span><i /><span>较昨日 <b>{changeText(summary?.comments.change_pct)}</b></span></>}
            />
            <KpiCard
              label="任务完成数"
              value={fmt(summary?.completed.total)}
              accent="#22d3ee"
              foot={<><span>今日 <b>{fmt(completedSummary?.today)}</b></span><i /><span>完成率 <b>{completedSummary ? `${completedSummary.rate}%` : '—'}</b></span></>}
            />
          </div>

          <div className="ds-grid">
            <div className="ds-col">
              <Panel title="达人平台分布" meta={`TOP ${platformRows.length}`}>
                {platformRows.length ? (
                  <div className="ds-donut-wrap">
                    <div className="ds-donut" style={{ background: donutGradient(platformRows) }}>
                      <div className="ds-donut-center">
                        <b>{fmt(summary?.talents.total)}</b>
                        <span>达人总数</span>
                      </div>
                    </div>
                    <div className="ds-legend">
                      {platformRows.map((row, index) => (
                        <div className="ds-legend-row" key={row.code}>
                          <i style={{ background: PLATFORM_COLORS[index % PLATFORM_COLORS.length] }} />
                          <span>{row.label}</span>
                          <b>{row.count}</b>
                        </div>
                      ))}
                    </div>
                  </div>
                ) : <div className="ds-empty">暂无平台分布数据</div>}
              </Panel>

              <Panel title="任务分类占比" meta="按已发布任务">
                {categoryRows.length ? (
                  <>
                    <div className="ds-cat-total">
                      <b>{fmt(data.distributions.category_total)}</b>
                      <span>已发布任务</span>
                    </div>
                    <div className="ds-cat-list">
                      {categoryRows.map((row, index) => (
                        <div key={row.category}>
                          <div className="ds-cat-top">
                            <span>{row.label}</span>
                            <b>{row.ratio}%</b>
                          </div>
                          <div className="ds-track">
                            <i style={{ width: `${Math.max(3, (row.count / categoryMax) * 100)}%`, '--bar-color': PLATFORM_COLORS[index % PLATFORM_COLORS.length] } as CSSProperties} />
                          </div>
                        </div>
                      ))}
                    </div>
                  </>
                ) : <div className="ds-empty">暂无任务分类数据</div>}
              </Panel>
            </div>

            <div className="ds-col ds-col-center">
              <Panel title="达人增长趋势" meta={rangeLabel}>
                <div className="ds-chart-legend">
                  <span><i style={{ background: '#2de08a' }} />累计达人</span>
                  <span><i style={{ background: '#38bdf8' }} />新增达人</span>
                </div>
                <div className="ds-line-chart">
                  <svg viewBox="0 0 100 40" preserveAspectRatio="none">
                    <defs>
                      <linearGradient id="dsTalentFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stopColor="#2de08a" stopOpacity="0.3" />
                        <stop offset="1" stopColor="#2de08a" stopOpacity="0" />
                      </linearGradient>
                    </defs>
                    {[10, 20, 30].map((y) => (
                      <line key={y} x1="0" y1={y} x2="100" y2={y} stroke="rgba(255,255,255,0.055)" strokeWidth="0.3" />
                    ))}
                    <path d={areaPath((data.trends.talents ?? []).map((item) => item.total), talentTotalMax)} fill="url(#dsTalentFill)" />
                    <path d={linePath((data.trends.talents ?? []).map((item) => item.total), talentTotalMax)} fill="none" stroke="#2de08a" strokeWidth="1" vectorEffect="non-scaling-stroke" />
                    <path d={linePath((data.trends.talents ?? []).map((item) => item.new), talentNewMax)} fill="none" stroke="#38bdf8" strokeWidth="0.8" strokeDasharray="2 2" vectorEffect="non-scaling-stroke" />
                  </svg>
                  <div className="ds-x-axis">
                    {talentLabels.map((label, index) => <span key={`${label}-${index}`}>{label}</span>)}
                  </div>
                </div>
              </Panel>

              <Panel title="任务发布 / 完成趋势" meta={`${rangeLabel} · 已发布 ${fmt(taskSummary?.published)}`}>
                <div className="ds-chart-legend">
                  <span><i style={{ background: '#2de08a' }} />发布</span>
                  <span><i style={{ background: '#38bdf8' }} />完成</span>
                </div>
                <div className="ds-bar-chart">
                  {data.trends.tasks.map((item) => (
                    <div className="ds-bar-group" key={item.date}>
                      <div className="ds-bar-pair">
                        <i style={{ height: `${Math.max(2, (item.published / taskMax) * 100)}%`, width: days === 1 || days > 14 ? 5 : 10 }} title={`发布 ${item.published}`} />
                        <i style={{ height: `${Math.max(2, (item.completed / taskMax) * 100)}%`, width: days === 1 || days > 14 ? 5 : 10 }} title={`完成 ${item.completed}`} />
                      </div>
                    </div>
                  ))}
                </div>
                <div className="ds-x-axis">
                  {taskLabels.map((label, index) => <span key={`${label}-${index}`}>{label}</span>)}
                </div>
              </Panel>

              <Panel title="内容互动趋势" meta={`${rangeLabel} · 点赞 / 评论`}>
                <div className="ds-chart-legend">
                  <span><i style={{ background: '#f472b6' }} />点赞</span>
                  <span><i style={{ background: '#f59e0b' }} />评论</span>
                </div>
                <div className="ds-line-chart">
                  <svg viewBox="0 0 100 40" preserveAspectRatio="none">
                    <defs>
                      <linearGradient id="dsEngagementFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stopColor="#f472b6" stopOpacity="0.22" />
                        <stop offset="1" stopColor="#f472b6" stopOpacity="0" />
                      </linearGradient>
                    </defs>
                    {[10, 20, 30].map((y) => (
                      <line key={y} x1="0" y1={y} x2="100" y2={y} stroke="rgba(255,255,255,0.055)" strokeWidth="0.3" />
                    ))}
                    <path d={areaPath((data.trends.engagement ?? []).map((item) => item.likes), engagementMax)} fill="url(#dsEngagementFill)" />
                    <path d={linePath((data.trends.engagement ?? []).map((item) => item.likes), engagementMax)} fill="none" stroke="#f472b6" strokeWidth="1" vectorEffect="non-scaling-stroke" />
                    <path d={linePath((data.trends.engagement ?? []).map((item) => item.comments), engagementMax)} fill="none" stroke="#f59e0b" strokeWidth="1" vectorEffect="non-scaling-stroke" />
                  </svg>
                  <div className="ds-x-axis">
                    {engagementLabels.map((label, index) => <span key={`${label}-${index}`}>{label}</span>)}
                  </div>
                </div>
              </Panel>
            </div>

            <div className="ds-col">
              <Panel title="校区活跃 TOP5" meta="DAU / 任务">
                {campusRows.length ? (
                  <div className="ds-rank-list">
                    {campusRows.map((row, index) => (
                      <div className="ds-rank-row" key={row.name}>
                        <span className="ds-rank-no">{index + 1}</span>
                        <span className="ds-rank-name" title={row.name}>{row.name}</span>
                        <span className="ds-rank-bar"><i style={{ width: `${Math.max(4, (row.dau / campusMax) * 100)}%` }} /></span>
                        <b>{fmt(row.dau)}</b>
                        <span className="ds-rank-sub">{fmt(row.task_count)}</span>
                      </div>
                    ))}
                  </div>
                ) : <div className="ds-empty">暂无校区数据</div>}
              </Panel>

              <Panel title="达人粉丝 TOP5" meta="粉丝量">
                {talentRows.length ? (
                  <div className="ds-talent-list">
                    {talentRows.map((row, index) => (
                      <div className="ds-talent-row" key={`${row.name}-${index}`}>
                        <span className="ds-talent-av">{row.name.slice(0, 1)}</span>
                        <span className="ds-talent-name">
                          <b>{row.name}</b>
                          <span>{row.platform}</span>
                        </span>
                        <span className="ds-talent-fans">
                          <b>{compact(row.followers)}</b>
                          <span>粉丝</span>
                        </span>
                      </div>
                    ))}
                  </div>
                ) : <div className="ds-empty">暂无达人数据</div>}
              </Panel>

              <Panel title="实时动态" meta="最新 5 条">
                {feedRows.length ? (
                  <div className="ds-feed-list">
                    {feedRows.map((row, index) => (
                      <div className="ds-feed-row" key={`${row.at}-${index}`}>
                        <span className="ds-feed-time">{formatClock(row.at)}</span>
                        <span className="ds-feed-label" style={{ color: FEED_COLORS[row.type] ?? '#2de08a' }}>{row.label}</span>
                        <span className="ds-feed-dot" style={{ background: FEED_COLORS[row.type] ?? '#2de08a' }} />
                        <span className="ds-feed-text" title={row.text}>{row.text}</span>
                      </div>
                    ))}
                  </div>
                ) : <div className="ds-empty">暂无实时动态</div>}
              </Panel>
            </div>
          </div>
        </div>
      )}

      {loading && data ? <div className="ds-loading">数据刷新中…</div> : null}
    </div>
  )
}