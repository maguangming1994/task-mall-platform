import { Button, Tabs, Typography } from 'antd'
import { PageHead } from '../../components/xq'
import { navigate, useHashPath } from '../../routes'
import { WechatPaymentPanel } from './WechatPaymentPanel'
import { CashierTemplateForm } from './payment-center/CashierTemplateForm'
import { PaymentNotificationsPanel } from './payment-center/PaymentNotificationsPanel'
import { SaobeiSettingsPanel } from './payment-center/SaobeiSettingsPanel'
import { SceneChannelMatrix } from './payment-center/SceneChannelMatrix'
import { SceneCopyEditor } from './payment-center/SceneCopyEditor'
import { SplitRatioTable } from './payment-center/SplitRatioTable'

const tabKeys = ['channels', 'copy', 'cashier', 'notifications', 'wechat', 'saobei', 'ratios'] as const
type PaymentCenterTab = typeof tabKeys[number]

export function PaymentCenterPage() {
  const path = useHashPath()
  const query = path.includes('?') ? path.slice(path.indexOf('?') + 1) : ''
  const requestedTab = new URLSearchParams(query).get('tab')
  const activeTab: PaymentCenterTab = tabKeys.includes(requestedTab as PaymentCenterTab) ? requestedTab as PaymentCenterTab : 'channels'

  const changeTab = (key: string) => {
    navigate(key === 'channels' ? '/config/payment' : `/config/payment?tab=${encodeURIComponent(key)}`)
  }

  const saobeiTab = <>
    <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 8 }}>
      <Button type="link" href="#/finance/saobei-splits">分账计划与收款账户</Button>
    </div>
    <SaobeiSettingsPanel />
  </>

  return <div className="xq-page">
    <PageHead
      title="支付中心"
      extra={<Typography.Text type="secondary">统一维护支付场景、收银台、支付通道与分账默认配置。</Typography.Text>}
    />
    <Tabs
      activeKey={activeTab}
      onChange={changeTab}
      items={[
        { key: 'channels', label: '场景渠道', children: <SceneChannelMatrix /> },
        { key: 'copy', label: '选项文案', children: <SceneCopyEditor /> },
        { key: 'cashier', label: '收银台模板', children: <CashierTemplateForm /> },
        { key: 'notifications', label: '通知模板', children: <PaymentNotificationsPanel /> },
        { key: 'wechat', label: '微信支付', children: <WechatPaymentPanel /> },
        { key: 'saobei', label: '扫呗支付', children: saobeiTab },
        { key: 'ratios', label: '分账比例', children: <SplitRatioTable /> },
      ]}
    />
  </div>
}
