import type { ReactNode } from 'react'

import { Skeleton, Tabs } from 'antd'

import { PageHead, StatCard } from './xq'

/**
 * 后台列表页统一头部：PageHead → KPI 统计卡行 → 状态页签 Tabs（带计数）。
 * 复用 xq.css 现有样式（.xq-stats / .xq-stat / .xq-card），不新增视觉变量。
 */
export type ListStat = {
  title: string
  value: ReactNode
  delta?: ReactNode
  valueColor?: string
}

export type ListTab = {
  key: string
  label: string
}

export type ListPageHeaderProps = {
  title: string
  extra?: ReactNode
  /** KPI 统计卡；为空则不渲染统计行 */
  stats?: ListStat[]
  /** 统计列数；默认自适应（auto-fit），传数字则固定列 */
  statsColumns?: number
  /** 状态页签；为空则不渲染 Tabs */
  tabs?: ListTab[]
  activeTab?: string
  /** 各页签计数，缺省兜底 0 */
  tabCounts?: Record<string, number | undefined>
  onTabChange?: (key: string) => void
  loading?: boolean
}

export function ListPageHeader({
  title,
  extra,
  stats,
  statsColumns,
  tabs,
  activeTab,
  tabCounts,
  onTabChange,
  loading,
}: ListPageHeaderProps) {
  const gridStyle = statsColumns
    ? { gridTemplateColumns: `repeat(${statsColumns}, 1fr)` }
    : { gridTemplateColumns: 'repeat(auto-fit, minmax(135px, 1fr))' }

  return (
    <>
      <PageHead title={title} extra={extra} />

      {stats ? (
        <div className="xq-stats" style={{ ...gridStyle, marginBottom: 16 }}>
          {loading
            ? stats.map((_, index) => (
                <div className="xq-stat" key={index}>
                  <Skeleton active paragraph={false} title={{ width: 60 }} />
                </div>
              ))
            : stats.map((stat) => (
                <StatCard
                  key={stat.title}
                  title={stat.title}
                  value={stat.value}
                  delta={stat.delta}
                  valueColor={stat.valueColor}
                />
              ))}
        </div>
      ) : null}

      {tabs?.length ? (
        <div className="xq-card" style={{ marginBottom: 16, padding: '0 16px' }}>
          <Tabs
            activeKey={activeTab}
            onChange={(value) => onTabChange?.(value)}
            items={tabs.map((tab) => ({
              key: tab.key,
              label: `${tab.label} ${tabCounts?.[tab.key] ?? 0}`,
            }))}
          />
        </div>
      ) : null}
    </>
  )
}
