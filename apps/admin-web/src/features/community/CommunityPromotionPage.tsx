import { Typography } from 'antd'
import { useState } from 'react'
import { PageHead } from '../../components/xq'
import { CommunityAdCampaignsPanel } from './CommunityAdCampaignsPanel'
import { CommunityAdPackagesPanel } from './CommunityAdPackagesPanel'
import { CommunityPostPinsPanel } from './CommunityPostPinsPanel'

type PromotionTab = 'packages' | 'post-pins' | 'ad-campaigns'

const tabs: Array<{ key: PromotionTab; label: string }> = [
  { key: 'packages', label: '套餐配置' },
  { key: 'post-pins', label: '置顶审核' },
  { key: 'ad-campaigns', label: '广告审核' },
]

export function CommunityPromotionPage() {
  const [tab, setTab] = useState<PromotionTab>('packages')

  return <div className="xq-page">
    <PageHead
      title="社区推广"
      extra={<Typography.Text type="secondary">配置帖子置顶与社区广告套餐，审核置顶申请与广告投放；审核操作会写入审计日志。</Typography.Text>}
    />
    <div className="xq-tabs">
      {tabs.map((item) => <div key={item.key} className={tab === item.key ? 'it on' : 'it'} onClick={() => setTab(item.key)}>{item.label}</div>)}
    </div>
    {tab === 'packages' && <CommunityAdPackagesPanel />}
    {tab === 'post-pins' && <CommunityPostPinsPanel />}
    {tab === 'ad-campaigns' && <CommunityAdCampaignsPanel />}
  </div>
}
