import { useEffect, useMemo, useState } from 'react'
import { Button, Empty, Skeleton } from 'antd'
import {
  getOperationsAnalytics,
  getOperationsDashboard,
  getReviewWorkbenchSummary,
  type OperationsAnalytics,
  type OperationsMetrics,
  type ReviewWorkbenchSummary,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { navigate, visibleGroups } from '../../routes'

type QueueKey = Exclude<keyof ReviewWorkbenchSummary, 'permissions'>

interface QueueDef {
  key: QueueKey
  label: string
  hint: string
  path: string
  color: string
}

/** 待办队列口径与后端 ReviewWorkbenchController 一致，无权限的键不会下发。 */
const QUEUES: QueueDef[] = [
  { key: 'task_submissions_pending', label: '任务审核', hint: '提交待领取 / 审核中', path: '/tasks/audit', color: '#22c55e' },
  { key: 'community_posts_pending', label: '帖子审核', hint: '社区帖子待审', path: '/content-audit/posts', color: '#ec4899' },
  { key: 'community_comments_pending', label: '评论审核', hint: '评论待复核', path: '/content-audit/comments', color: '#db2777' },
  { key: 'community_reports_pending', label: '举报处理', hint: '用户举报待处理', path: '/community', color: '#f59e0b' },
  { key: 'second_hand_pending', label: '闲置审核', hint: '闲置物品待审', path: '/mall/second-hand', color: '#d97706' },
  { key: 'identity_verifications_pending', label: '实名审核', hint: '认证材料待审', path: '/users/identity-review', color: '#2563eb' },
  { key: 'materials_pending', label: '资料审核', hint: '上传资料待审', path: '/material/audit', color: '#8b5cf6' },
  { key: 'material_reports_pending', label: '资料举报', hint: '资料违规举报', path: '/material/requests', color: '#7c3aed' },
  { key: 'refunds_pending', label: '退款处理', hint: '商城退款待审', path: '/after-sales', color: '#dc2626' },
  { key: 'second_hand_refunds_pending', label: '闲置仲裁', hint: '卖家拒绝 / 仲裁中', path: '/after-sales', color: '#b91c1c' },
]

function Delta({ value, suffix = '较昨日' }: { value?: number | null; suffix?: string }) {
  if (value === undefined || value === null) return <div className="d">&nbsp;</div>
  const up = value >= 0
  return <div className={`d ${up ? 'up' : 'down'}`}>{up ? '↑' : '↓'} {Math.abs(value)}% {suffix}</div>
}

export function DashboardPage() {
  const { admin, navigation } = useAdminAuth()
  const [summary, setSummary] = useState<ReviewWorkbenchSummary | null>(null)
  const [summaryLoading, setSummaryLoading] = useState(true)
  const [metrics, setMetrics] = useState<OperationsMetrics | null>(null)
  const [analytics, setAnalytics] = useState<OperationsAnalytics | null>(null)
  const canViewOps = admin?.permissions.includes('operations.manage') ?? false

  useEffect(() => {
    let alive = true
    void getReviewWorkbenchSummary()
      .then((result) => { if (alive) setSummary(result) })
      .catch(() => { if (alive) setSummary(null) })
      .finally(() => { if (alive) setSummaryLoading(false) })
    return () => { alive = false }
  }, [])

  useEffect(() => {
    if (!canViewOps) return
    void getOperationsDashboard().then(setMetrics).catch(() => setMetrics(null))
    void getOperationsAnalytics().then(setAnalytics).catch(() => setAnalytics(null))
  }, [canViewOps])

  const queues = useMemo(
    () => QUEUES.filter((queue) => typeof summary?.[queue.key] === 'number'),
    [summary],
  )
  const pendingTotal = queues.reduce((sum, queue) => sum + (summary?.[queue.key] ?? 0), 0)

  // 无任何审核权限时，退化为“已授权模块”入口，避免空白页。
  const moduleEntries = useMemo(
    () => visibleGroups(navigation)
      .filter((group) => group.key !== 'apps' && group.key !== 'workbench')
      .flatMap((group) => group.pages.map((page) => ({ group: group.label, ...page }))),
    [navigation],
  )

  const trade = (analytics?.task_claim_trend ?? [])
  const maxCount = Math.max(1, ...trade.map((t) => t.count))
  const hotIdx = trade.reduce((mi, t, i) => (t.count > (trade[mi]?.count ?? -1) ? i : mi), 0)

  const nothingToDo = !summaryLoading && queues.length === 0

  return (
    <div className="xq-page">
      <div className="xq-page-head"><h2>工作台</h2></div>

      {summaryLoading && <Skeleton active paragraph={{ rows: 4 }} />}

      {!summaryLoading && queues.length > 0 && (
        <>
          <div className="xq-stats">
            <div className="xq-stat">
              <div className="t">待办合计</div>
              <div className="v" style={{ color: pendingTotal > 0 ? '#d97706' : '#16a34a' }}>{pendingTotal}</div>
              <div className="d">覆盖 {queues.length} 类审核队列</div>
            </div>
            {queues.slice(0, 3).map((queue) => (
              <div className="xq-stat" key={queue.key} style={{ cursor: 'pointer' }} onClick={() => navigate(queue.path)}>
                <div className="t">{queue.label}</div>
                <div className="v" style={{ color: summary?.[queue.key] ? queue.color : '#16a34a' }}>{summary?.[queue.key] ?? 0}</div>
                <div className="d">{queue.hint}</div>
              </div>
            ))}
          </div>

          <div className="xq-card">
            <p className="xq-card-title" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
              <span>待办队列</span>
              <Button type="link" size="small" style={{ padding: 0 }} onClick={() => navigate('/reviews')}>
                进入审核中心
              </Button>
            </p>
            <div className="xq-todo">
              {queues.map((queue) => {
                const value = summary?.[queue.key] ?? 0
                return (
                  <div className="xq-todo-item" key={queue.key} style={{ cursor: 'pointer' }} onClick={() => navigate(queue.path)}>
                    <span><i className="dot" style={{ background: queue.color }} />{queue.label}<small style={{ marginLeft: 8, color: '#9ca3af' }}>{queue.hint}</small></span>
                    <b style={{ color: value > 0 ? queue.color : '#9ca3af' }}>{value}</b>
                  </div>
                )
              })}
            </div>
          </div>
        </>
      )}

      {!summaryLoading && nothingToDo && (
        <div className="xq-card">
          <p className="xq-card-title">已授权模块</p>
          {moduleEntries.length === 0 ? (
            <Empty description="当前账号还没有被分配业务模块，请联系超级管理员授权。" />
          ) : (
            <div className="xq-quick">
              {moduleEntries.map((entry) => (
                <span key={entry.path} className="green" onClick={() => navigate(entry.path)} title={entry.group}>
                  {entry.title}
                </span>
              ))}
            </div>
          )}
        </div>
      )}

      {canViewOps && (
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 340px', gap: 16, margin: '16px 0' }}>
          <div className="xq-card">
            <p className="xq-card-title">近7天任务领取趋势</p>
            <div className="xq-bars">
              {trade.map((t, i) => (
                <div className="col" key={t.date}>
                  <span className="val">{t.count}</span>
                  <div className={`bar ${i === hotIdx ? 'hot' : ''}`} style={{ height: `${Math.max(6, (t.count / maxCount) * 80)}%` }} title={`任务领取 ${t.count}`} />
                  <span className="date">{t.date.slice(5)}</span>
                </div>
              ))}
              {!trade.length && <div className="xq-empty" style={{ flex: 1 }}>暂无趋势数据</div>}
            </div>
          </div>
          <div className="xq-card">
            <p className="xq-card-title">运营概览</p>
            <div className="xq-todo">
              <div className="xq-todo-item"><span>今日新增任务</span><b>{metrics?.tasks.created_today ?? 0}</b></div>
              <div className="xq-todo-item"><span>今日订单金额</span><b>¥{((analytics?.today.mall_gmv_cents ?? 0) / 100).toLocaleString('zh-CN')}</b></div>
              <div className="xq-todo-item"><span>待处理售后</span><b>{(metrics?.after_sales.pending_refunds ?? 0) + (metrics?.after_sales.pending_exchanges ?? 0)}</b></div>
              <div className="xq-todo-item"><span>待审提现</span><b>{metrics?.finance.pending_withdrawals ?? 0}</b></div>
            </div>
            <Delta value={analytics?.today.mall_gmv_change_pct} />
          </div>
        </div>
      )}
    </div>
  )
}
