<script setup lang="ts">
import { computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import TalentArt from '@/components/TalentArt.vue'
import TalentBanner from '@/components/TalentBanner.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import type { ModuleCode } from '@/platform/modules'

type Target = 'task_hall' | 'my_tasks'

interface HubEntry {
  id: string
  title: string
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
      { id: 'talent_center', title: '达人中心', module: 'module_talent', url: '/pages-talent/center' },
      { id: 'talent_apply', title: '入驻申请', module: 'module_talent', url: '/pages-talent/apply' },
      { id: 'talent_progress', title: '入驻进度', module: 'module_talent', url: '/pages-talent/progress' },
      { id: 'talent_accounts', title: '资料与账号', module: 'module_talent', url: '/pages-talent/accounts' },
    ],
  },
  {
    title: '达人任务',
    kicker: 'TASKS',
    items: [
      { id: 'task_hall', title: '任务大厅', module: 'module_tasks', target: 'task_hall' },
      { id: 'my_tasks', title: '我的任务', module: 'module_tasks', target: 'my_tasks' },
      { id: 'exclusive_tasks', title: '专属任务', module: 'module_talent', url: '/pages-talent/center?tab=exclusive' },
      { id: 'growth_level', title: '成长等级', module: 'module_talent', url: '/pages-talent/center?tab=level' },
      { id: 'cooperations', title: '商务合作', module: 'module_talent', url: '/pages-talent/center?tab=cooperations' },
    ],
  },
  {
    title: '发布管理',
    kicker: 'PUBLISH',
    items: [
      { id: 'talent_publisher', title: '达人任务发布人', module: 'module_talent', url: '/pages/talent-publisher/index' },
      { id: 'publish_task', title: '发布达人任务', module: 'module_task_publish', url: '/pages/publisher/index?kind=talent' },
    ],
  },
  {
    title: '收益与账户',
    kicker: 'EARNINGS',
    items: [
      { id: 'talent_earnings', title: '达人收益', module: 'module_talent', url: '/pages-talent/center?tab=earnings' },
      { id: 'assets', title: '我的资产', module: 'module_wallet', url: '/pages/assets/index' },
      { id: 'withdraw', title: '余额提现', module: 'module_withdraw', url: '/pages/withdraw/index' },
      { id: 'identity_verification', title: '实名认证', module: 'module_identity_verification', url: '/pages/identity-verification/index' },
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
    uni.setStorageSync('task_mall_open_my_tasks', 'talent')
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
      <TalentBanner title="达人专区" />
      <view v-for="group in groups" :key="group.kicker" class="section">
        <view class="section-title">{{ group.title }}</view>
        <view :class="['entries', { publish: group.kicker === 'PUBLISH' }]">
          <view v-for="entry in group.items" :key="entry.id" class="entry" hover-class="entry-hover" @click="openEntry(entry)">
            <view class="icon"><TalentArt :name="entry.id" /></view>
            <text>{{ entry.title }}</text>
            <text v-if="group.kicker === 'PUBLISH'" class="arrow">›</text>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { min-height: 100vh; box-sizing: border-box; padding: 0 18rpx 60rpx; background: #eaf2ff; color: #09132d; }
.section, .loading-card, .loading-bar { background: #fafcff; border-radius: 26rpx; padding: 24rpx 14rpx; margin-bottom: 20rpx; box-shadow: 0 5rpx 14rpx #254f9510; }
.loading-card { height: 220rpx; }
.loading-bar { height: 260rpx; }
.section-title { font-size: 40rpx; font-weight: 800; margin: 0 0 18rpx 14rpx; }
.entries { display: flex; }
.entry { display: flex; flex: 1; flex-direction: column; align-items: center; padding: 6rpx 0; font-size: 28rpx; font-weight: 600; }
.icon { width: 128rpx; height: 118rpx; margin-bottom: 4rpx; border-radius: 20rpx; }
.publish { display: block; }
.publish .entry { flex-direction: row; gap: 20rpx; margin: 10rpx; padding: 10rpx 30rpx; background: #e8f0ff; font-size: 34rpx; border-radius: 20rpx; }
.publish .icon { height: 120rpx; margin: 0; mix-blend-mode: multiply; }
.arrow { margin-left: auto; font-size: 40rpx; }
.entry-hover { opacity: .65; }

.section:nth-child(3) .entry { font-size: 26rpx; }
.section:nth-child(3) .icon { width: 122rpx; height: 112rpx; }

</style>
