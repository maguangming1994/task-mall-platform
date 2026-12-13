import { lazy, Suspense, type ComponentType } from 'react'
import { Spin, Tabs } from 'antd'
import { PageHead } from '../../components/xq'

const page = <K extends string>(loader: () => Promise<Record<K, ComponentType>>, name: K) =>
  lazy(() => loader().then((module) => ({ default: module[name] })))

const CpsOverviewPage = page(() => import('../cps/CpsPages'), 'CpsOverviewPage')
const CpsSettingsPage = page(() => import('../cps/CpsPages'), 'CpsSettingsPage')
const CpsPromotionsPage = page(() => import('../cps/CpsPages'), 'CpsPromotionsPage')
const CpsOrdersPage = page(() => import('../cps/CpsPages'), 'CpsOrdersPage')
const CpsSettlementsPage = page(() => import('../cps/CpsPages'), 'CpsSettlementsPage')
const CpsProxyPage = page(() => import('../cps/CpsPages'), 'CpsProxyPage')
const CpsCallbacksPage = page(() => import('../cps/CpsPages'), 'CpsCallbacksPage')

const tabs = [
  { key: 'overview', label: '运营概览', element: <CpsOverviewPage /> },
  { key: 'settings', label: '对接配置', element: <CpsSettingsPage /> },
  { key: 'promotions', label: '推广位与业务', element: <CpsPromotionsPage /> },
  { key: 'orders', label: 'CPS 订单', element: <CpsOrdersPage /> },
  { key: 'settlements', label: '佣金结算', element: <CpsSettlementsPage /> },
  { key: 'proxy', label: '代购中心', element: <CpsProxyPage /> },
  { key: 'callbacks', label: '回调日志', element: <CpsCallbacksPage /> },
]

/** CPS 工作台：7 个 CPS 页面合并为一页多 Tab */
export function CpsCenterPage() {
  return (
    <div className="xq-page">
      <PageHead title="CPS 工作台" />
      <p style={{ marginTop: -8, marginBottom: 16, color: '#6b7280' }}>
        概览、对接配置、推广位、订单、结算、代购与回调日志集中在此。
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