<script setup lang="ts">
import { computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import type { ModuleCode } from '@/platform/modules'

type Tone = 'green' | 'violet' | 'blue' | 'orange' | 'slate'
type Target = 'task_hall' | 'my_tasks'

interface HubEntry {
  id: string
  title: string
  desc: string
  mark: string
  tone: Tone
  module?: ModuleCode
  url?: string
  target?: Target
}

interface HubGroup {
  title: string
  kicker: string
  items: HubEntry[]
}

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent_hub'))
const canPublishTalent = computed(() => auth.user?.can_publish_talent_tasks === true)

const groups = computed<HubGroup[]>(() => {
  const source: HubGroup[] = [
  {
    title: '身份与资料',
    kicker: 'IDENTITY',
    items: [
      { id: 'talent_center', title: '达人中心', desc: '查看达人身份与成长概览', mark: '达', tone: 'green', module: 'module_talent', url: '/pages-talent/center' },
      { id: 'talent_apply', title: '入驻申请', desc: '提交资料，申请成为达人', mark: '入', tone: 'violet', module: 'module_talent', url: '/pages-talent/apply' },
      { id: 'talent_progress', title: '入驻进度', desc: '审核状态与驳回原因', mark: '进', tone: 'blue', module: 'module_talent', url: '/pages-talent/progress' },
      { id: 'talent_accounts', title: '资料与账号', desc: '管理平台账号与达人资料', mark: '资', tone: 'slate', module: 'module_talent', url: '/pages-talent/accounts' },
    ],
  },
  {
    title: '达人任务',
    kicker: 'TASKS',
    items: [
      { id: 'task_hall', title: '任务大厅', desc: '浏览达人专属任务', mark: '厅', tone: 'green', module: 'module_tasks', target: 'task_hall' },
      { id: 'my_tasks', title: '我的任务', desc: '提交、审核与执行进度', mark: '我', tone: 'blue', module: 'module_tasks', target: 'my_tasks' },
      { id: 'exclusive_tasks', title: '专属任务', desc: '达人等级专属任务', mark: '专', tone: 'violet', module: 'module_talent', url: '/pages-talent/center?tab=exclusive' },
      { id: 'growth_level', title: '成长等级', desc: '等级权益与成长积分', mark: '级', tone: 'orange', module: 'module_talent', url: '/pages-talent/center?tab=level' },
      { id: 'cooperations', title: '商务合作', desc: '合作记录与结算状态', mark: '合', tone: 'slate', module: 'module_talent', url: '/pages-talent/center?tab=cooperations' },
    ],
  },
  {
    title: '发布管理',
    kicker: 'PUBLISH',
    items: [
      { id: 'talent_publisher', title: '达人任务发布人', desc: '申请权限与保证金账户', mark: '发', tone: 'violet', module: 'module_talent', url: '/pages/talent-publisher/index' },
      { id: 'publish_task', title: '发布达人任务', desc: '创建与管理达人任务', mark: '创', tone: 'green', module: 'module_task_publish', url: '/pages/publisher/index' },
    ],
  },
  {
    title: '收益与账户',
    kicker: 'EARNINGS',
    items: [
      { id: 'talent_earnings', title: '达人收益', desc: '累计收益与入账记录', mark: '益', tone: 'green', module: 'module_talent', url: '/pages-talent/center?tab=earnings' },
      { id: 'assets', title: '我的资产', desc: '钱包余额与资金流水', mark: '产', tone: 'blue', module: 'module_wallet', url: '/pages/assets/index' },
      { id: 'withdraw', title: '余额提现', desc: '将收益提现到银行卡', mark: '提', tone: 'orange', module: 'module_withdraw', url: '/pages/withdraw/index' },
      { id: 'identity_verification', title: '实名认证', desc: '达人入驻的前置认证', mark: '证', tone: 'slate', module: 'module_identity_verification', url: '/pages/identity-verification/index' },
    ],
  },
  ]
  return source.map((group) => ({
    ...group,
    items: group.items
      .filter((item) => !item.module || modules.isEnabled(item.module))
      .filter((item) => item.id !== 'publish_task' || canPublishTalent.value),
  })).filter((group) => group.items.length > 0)
})

onLoad(async () => {
  await modules.ensureReady()
})

function openEntry(entry: HubEntry) {
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/hub')
    return
  }
  if (entry.target === 'task_hall') {
    uni.navigateTo({ url: '/pages-talent/tasks' })
    return
  }
  if (entry.target === 'my_tasks') {
    uni.setStorageSync('task_mall_open_my_tasks', true)
    uni.reLaunch({ url: '/pages/tasks/index' })
    return
  }
  if (entry.url) uni.navigateTo({ url: entry.url })
}
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent_hub" />
    <view v-else-if="!modules.resolved" class="page-loading">
      <view class="loading-bar" />
      <view class="loading-card" />
      <view class="loading-card" />
    </view>
    <template v-else>
      <view class="hero">
        <text class="hero-kicker">TALENT HUB</text>
        <text class="hero-title">达人专区</text>
        <text class="hero-desc">入驻、任务、发布、收益，一个页面直达。</text>
      </view>

      <view v-for="group in groups" :key="group.kicker" class="section">
        <view class="section-head">
          <view>
            <text class="section-kicker">{{ group.kicker }}</text>
            <text class="section-title">{{ group.title }}</text>
          </view>
          <text class="section-count">{{ group.items.length }}</text>
        </view>
        <view class="entries">
          <view
            v-for="entry in group.items"
            :key="entry.id"
            class="entry"
            hover-class="entry-hover"
            @click="openEntry(entry)"
          >
            <view class="entry-head">
              <view :class="['entry-mark', `tone-${entry.tone}`]">{{ entry.mark }}</view>
              <text class="entry-arrow">›</text>
            </view>
            <text class="entry-title">{{ entry.title }}</text>
            <text class="entry-desc">{{ entry.desc }}</text>
          </view>
        </view>
      </view>

      <view class="footnote">
        <text>入口由后台“达人专区”开关控制，关闭后本页与入口会一起隐藏。</text>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page {
  min-height: 100vh;
  padding: 24rpx 24rpx 60rpx;
  background: #f4f6f8;
  box-sizing: border-box;
}
.page-loading { padding-top: 40rpx; }
.loading-bar { width: 280rpx; height: 48rpx; border-radius: 12rpx; background: #e9edf2; }
.loading-card { height: 220rpx; margin-top: 24rpx; border-radius: 24rpx; background: #e9edf2; }
.hero {
  position: relative;
  overflow: hidden;
  padding: 36rpx 34rpx;
  border-radius: 28rpx;
  background: linear-gradient(135deg, #101828 0%, #1f2937 64%, #0f3d2e 100%);
  box-shadow: 0 18rpx 44rpx rgba(16, 24, 40, 0.18);
}
.hero-kicker {
  display: block;
  color: rgba(255, 255, 255, 0.48);
  font-size: 19rpx;
  font-weight: 700;
  letter-spacing: 5rpx;
}
.hero-title {
  display: block;
  margin-top: 14rpx;
  color: #fff;
  font-size: 46rpx;
  font-weight: 900;
  letter-spacing: 2rpx;
}
.hero-desc {
  display: block;
  margin-top: 12rpx;
  color: rgba(255, 255, 255, 0.72);
  font-size: 23rpx;
  line-height: 1.6;
}
.section { margin-top: 34rpx; }
.section-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  padding: 0 4rpx 16rpx;
}
.section-kicker {
  display: block;
  color: #98a2b3;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}
.section-title {
  display: block;
  margin-top: 4rpx;
  color: #10213a;
  font-size: 31rpx;
  font-weight: 900;
}
.section-count {
  min-width: 42rpx;
  height: 42rpx;
  padding: 0 12rpx;
  border-radius: 21rpx;
  background: #e7f9ef;
  color: #08a152;
  font-size: 21rpx;
  font-weight: 800;
  line-height: 42rpx;
  text-align: center;
}
.entries { display: flex; flex-wrap: wrap; justify-content: space-between; }
.entry {
  width: calc(50% - 8rpx);
  min-height: 168rpx;
  margin-bottom: 16rpx;
  padding: 22rpx 20rpx 20rpx;
  border: 1rpx solid #edf0f3;
  border-radius: 22rpx;
  background: #fff;
  box-sizing: border-box;
  transition: transform 0.16s ease, box-shadow 0.16s ease;
}
.entry-hover {
  transform: translateY(2rpx);
  box-shadow: 0 10rpx 24rpx rgba(16, 33, 58, 0.08);
}
.entry-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.entry-mark {
  width: 52rpx;
  height: 52rpx;
  border-radius: 16rpx;
  font-size: 24rpx;
  font-weight: 900;
  line-height: 52rpx;
  text-align: center;
}
.entry-arrow { color: #b6bec9; font-size: 32rpx; font-weight: 300; }
.entry-title {
  display: block;
  margin-top: 18rpx;
  color: #10213a;
  font-size: 26rpx;
  font-weight: 800;
  line-height: 1.3;
}
.entry-desc {
  display: block;
  margin-top: 8rpx;
  color: #748099;
  font-size: 20rpx;
  line-height: 1.5;
}
.tone-green { background: #e7f9ef; color: #08a152; }
.tone-violet { background: #f1eaff; color: #6d28d9; }
.tone-blue { background: #eaf2ff; color: #1d4ed8; }
.tone-orange { background: #fff3e8; color: #c2410c; }
.tone-slate { background: #eef1f5; color: #475569; }
.footnote {
  margin-top: 36rpx;
  padding: 22rpx 24rpx;
  border-radius: 18rpx;
  background: #eef1f5;
  color: #748099;
  font-size: 20rpx;
  line-height: 1.6;
}
</style>
