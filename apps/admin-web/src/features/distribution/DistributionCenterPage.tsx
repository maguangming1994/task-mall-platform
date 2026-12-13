import { lazy, Suspense, type ComponentType } from 'react'
import { Spin, Tabs } from 'antd'
import { PageHead } from '../../components/xq'

const page = <K extends string>(loader: () => Promise<Record<K, ComponentType>>, name: K) =>
  lazy(() => loader().then((module) => ({ default: module[name] })))

const DistributionCommissionsPage = page(() => import('../products/DistributionCommissionsPage'), 'DistributionCommissionsPage')
const DistributionApplicationsPage = page(() => import('../products/DistributionApplicationsPage'), 'DistributionApplicationsPage')
const DistributionMembersPage = page(() => import('../products/DistributionMembersPage'), 'DistributionMembersPage')
const DistributionLevelsPage = page(() => import('../products/DistributionLevelsPage'), 'DistributionLevelsPage')
const DistributionSettingsPage = page(() => import('../products/DistributionSettingsPage'), 'DistributionSettingsPage')

const tabs = [
  { key: 'commissions', label: '佣金明细', element: <DistributionCommissionsPage /> },
  { key: 'applications', label: '申请审核', element: <DistributionApplicationsPage /> },
  { key: 'members', label: '分销员', element: <DistributionMembersPage /> },
  { key: 'levels', label: '分销级别', element: <DistributionLevelsPage /> },
  { key: 'settings', label: '分销设置', element: <DistributionSettingsPage /> },
]

/** 分销管理：把原本分散在商城中心的 5 个分销页合并为一页多 Tab */
export function DistributionCenterPage() {
  return (
    <div className="xq-page">
      <PageHead title="分销管理" />
      <p style={{ marginTop: -8, marginBottom: 16, color: '#6b7280' }}>
        佣金明细、分销员、级别与分销设置集中管理，减少侧栏层级。
      </p>
      <Tabs
        items={tabs.map((tab) => ({
          key: tab.key,
          label: tab.label,
          children: (
            <Suspense fallback={<Spin style={{ display: 'block', margin: '48px auto' }} />}>
              {tab.element}
            </Suspense>
          ),
        }))}
      />
    </div>
  )
}