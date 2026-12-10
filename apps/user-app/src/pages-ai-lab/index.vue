<template>
  <view class="page">
    <view class="hero">
      <text class="hero-kicker">AI LAB</text>
      <text class="hero-title">{{ scope === 'store' ? '门店 AI 实验室' : 'AI 实验室' }}</text>
      <text class="hero-desc">文案、图片、视频一站式生成，结果由 AI 生成，请核对后使用。</text>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="error" class="empty">{{ error }}</view>
    <template v-else>
      <view v-if="catalog" class="quota-card">
        <view class="quota-head">
          <text class="quota-title">本月免费额度</text>
          <text class="quota-note">每月 1 日恢复</text>
        </view>
        <view class="quota-items">
          <view v-for="item in catalog.capabilities" :key="`quota-${item.code}`" class="quota-item">
            <text class="quota-value">{{ item.quota.available }}</text>
            <text class="quota-label">{{ item.label }}（{{ quotaUnit(item.code) }}）</text>
          </view>
        </view>
        <view v-if="catalog.credits" class="credit-line">
          <text class="credit-label">创作点余额</text>
          <text class="credit-value">{{ catalog.credits.available }} 点</text>
        </view>
        <text v-if="allQuotaUsed" class="quota-empty">{{ creditBalance > 0 ? '本月免费额度已用完，生成将消耗创作点。' : '本月免费额度已用完，下月 1 日自动恢复。' }}</text>
      </view>

      <view v-if="scope === 'user'" class="buy-credit-card">
        <view class="buy-credit-main">
          <text class="buy-credit-title">创作点</text>
          <text class="buy-credit-desc">免费额度用完后按点计费，购买后立即到账</text>
        </view>
        <button class="buy-credit-btn" @tap="goCredits">{{ creditBalance > 0 ? '购买更多' : '购买套餐' }}</button>
      </view>

      <view class="replica-card" @tap="goReplica">
        <view class="replica-icon">复</view>
        <view class="replica-main">
          <text class="replica-title">复刻爆品视频</text>
          <text class="replica-desc">粘贴抖音/快手链接，分析钩子、节奏和分镜结构</text>
        </view>
        <text class="replica-arrow">›</text>
      </view>

      <view v-for="item in catalog?.capabilities || []" :key="item.code" class="cap-card" :class="{ disabled: item.status !== 'ready' || isExhausted(item) }">
        <view class="cap-head">
          <view>
            <text class="cap-title">{{ item.label }}</text>
            <text class="cap-quota">{{ quotaText(item) }}</text>
          </view>
          <text class="cap-state" :class="item.status">{{ stateLabel(item.status) }}</text>
        </view>
        <text v-if="item.status !== 'ready'" class="cap-reason">{{ item.reason || '暂不可用' }}</text>
        <text v-else-if="isExhausted(item)" class="cap-reason">{{ scope === 'user' ? '创作点不足，请购买创作点套餐。' : '创作点不足，请联系上级代理分配或购买套餐。' }}</text>
        <text v-else-if="needsCredit(item)" class="cap-reason">免费额度已用完，本次预计消耗 {{ creditCostText(item.code) }}。</text>
        <text v-else class="cap-reason">支持 {{ item.templates.length }} 个模板</text>
        <button class="cap-btn" :disabled="item.status !== 'ready' || isExhausted(item)" @tap="open(item.code)">
          {{ item.status !== 'ready' ? '暂不可用' : isExhausted(item) ? '创作点不足' : needsCredit(item) ? `消耗 ${creditCostText(item.code)}生成` : '开始生成' }}
        </button>
      </view>

      <view class="panel">
        <view class="panel-head">
          <text class="panel-title">最近生成</text>
          <text class="panel-link" @tap="openTasks">全部记录 ›</text>
        </view>
        <view v-if="!catalog?.recent_tasks?.length" class="hint">还没有生成记录，选择一个能力开始吧。</view>
        <view v-for="task in catalog?.recent_tasks || []" :key="task.id" class="task-row" @tap="openTask(task.id)">
          <view class="task-main">
            <text class="task-title">{{ task.title }}</text>
            <text class="task-meta">{{ capabilityLabels[task.capability] }} · {{ formatAiLabDate(task.created_at) }}</text>
          </view>
          <text class="task-status" :class="task.status">{{ taskStatusLabels[task.status] || task.status }}</text>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  capabilityLabels,
  formatAiLabDate,
  getAiLabCatalog,
  taskStatusLabels,
  type AiLabCatalog,
  type AiLabCapability,
  type AiLabScope,
} from '@/api/aiLab'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const auth = useAuthStore()
const catalog = ref<AiLabCatalog | null>(null)
const loading = ref(false)
const error = ref('')

const stateLabel = (status: string) => status === 'ready' ? '可用' : status === 'disabled' ? '已关闭' : '未配置'
const quotaUnit = (capability: AiLabCapability) => capability === 'copy' ? '次' : capability === 'image' ? '张' : '条'
const creditBalance = computed(() => catalog.value?.credits?.available ?? 0)
const creditCost = (capability: AiLabCapability) => {
  const prices = catalog.value?.credit_prices
  if (!prices) return capability === 'copy' ? 1 : capability === 'image' ? 10 : 100
  return capability === 'copy' ? prices.copy : capability === 'image' ? prices.image : prices.video_base_5s
}
const canUseCredit = (item: { code: AiLabCapability }) => creditBalance.value >= creditCost(item.code)
const creditCostText = (capability: AiLabCapability) => capability === 'video' ? `${creditCost(capability)} 点起` : `${creditCost(capability)} 创作点`
const needsCredit = (item: { status: string; code: AiLabCapability; quota: { available: number } }) => item.status === 'ready' && item.quota.available <= 0 && canUseCredit(item)
const isExhausted = (item: { status: string; code: AiLabCapability; quota: { available: number } }) => item.status === 'ready' && item.quota.available <= 0 && !canUseCredit(item)
const quotaText = (item: { code: AiLabCapability; quota: { available: number } }) => {
  if (item.quota.available > 0) return `本月剩余 ${item.quota.available} ${quotaUnit(item.code)}`
  return canUseCredit(item) ? `将消耗 ${creditCost(item.code)} 创作点` : '免费额度已用完'
}
const allQuotaUsed = computed(() => {
  const items = catalog.value?.capabilities || []
  return items.length > 0 && items.every((item) => item.status !== 'ready' || item.quota.available <= 0)
})
const goCredits = () => {
  uni.navigateTo({ url: '/pages-ai-lab/credits' })
}
const goReplica = () => {
  uni.navigateTo({ url: `/pages-ai-lab/replica?scope=${scope.value}` })
}

const load = async () => {
  if (scope.value === 'user' && !auth.accessToken) {
    redirectToLogin()
    return
  }
  loading.value = true
  error.value = ''
  try {
    catalog.value = await getAiLabCatalog(scope.value)
    const usedTotal = catalog.value.capabilities.reduce((sum, item) => sum + item.quota.used, 0)
    if (usedTotal > 0 || catalog.value.recent_tasks.length > 0) {
      uni.setStorageSync('ai_lab_used', '1')
      uni.setStorageSync('ai_lab_used_count', String(usedTotal))
    }
    trackAiLab('page_view', { page: 'ai_lab_home', scope: scope.value, entry_source: source.value })
    const allExhausted = catalog.value.capabilities.length > 0
      && catalog.value.capabilities.every((item) => item.status !== 'ready'
        || (item.quota.available <= 0 && creditBalance.value < creditCost(item.code)))
    if (allExhausted) trackAiLab('quota_exhausted', { page: 'ai_lab_home', scope: scope.value, entry_source: source.value })
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : '加载失败，请稍后重试。'
  } finally {
    loading.value = false
  }
}

const withSource = (url: string) => `${url}${url.includes('?') ? '&' : '?'}source=${encodeURIComponent(source.value)}`
const open = (capability: AiLabCapability) => {
  trackAiLab('capability_click', { page: 'ai_lab_home', capability, scope: scope.value, entry_source: source.value })
  uni.navigateTo({ url: withSource(`/pages-ai-lab/${capability}?scope=${scope.value}`) })
}
const openTasks = () => {
  uni.navigateTo({ url: withSource(`/pages-ai-lab/tasks?scope=${scope.value}`) })
}
const openTask = (id: string) => uni.navigateTo({ url: withSource(`/pages-ai-lab/task?scope=${scope.value}&id=${encodeURIComponent(id)}`) })

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  uni.setNavigationBarTitle({ title: scope.value === 'store' ? '门店 AI 实验室' : 'AI 实验室' })
})
onShow(() => { void load() })
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #1f2a44, #4c3fd6); border-radius: 24rpx; padding: 32rpx; color: #fff; }
.hero-kicker { font-size: 20rpx; letter-spacing: 4rpx; opacity: 0.7; }
.hero-title { display: block; font-size: 38rpx; font-weight: 700; margin-top: 10rpx; }
.hero-desc { display: block; margin-top: 12rpx; font-size: 22rpx; line-height: 1.7; opacity: 0.75; }
.quota-card { background: #fff; border-radius: 20rpx; padding: 24rpx 26rpx; margin-top: 20rpx; }
.quota-head { display: flex; justify-content: space-between; align-items: center; }
.quota-title { font-size: 28rpx; font-weight: 700; color: #111827; }
.quota-note { font-size: 20rpx; color: #9ca3af; }
.quota-items { display: flex; gap: 16rpx; margin-top: 20rpx; }
.quota-item { flex: 1; background: #f7f8fb; border-radius: 14rpx; padding: 18rpx 12rpx; text-align: center; }
.quota-value { display: block; font-size: 34rpx; font-weight: 700; color: #2f6bff; }
.quota-label { display: block; margin-top: 6rpx; font-size: 20rpx; color: #6b7280; }
.credit-line { display: flex; justify-content: space-between; align-items: center; margin-top: 18rpx; padding-top: 18rpx; border-top: 1rpx solid #eef1f6; }
.credit-label { font-size: 24rpx; color: #6b7280; }
.credit-value { font-size: 28rpx; font-weight: 700; color: #7c3aed; }
.buy-credit-card { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; margin-top: 20rpx; padding: 24rpx; border-radius: 20rpx; background: #ffffff; box-shadow: 0 8rpx 24rpx rgba(31, 41, 55, 0.05); }
.buy-credit-main { flex: 1; min-width: 0; }
.buy-credit-title { display: block; font-size: 28rpx; font-weight: 600; color: #111827; }
.buy-credit-desc { display: block; margin-top: 8rpx; font-size: 22rpx; color: #9ca3af; line-height: 1.5; }
.buy-credit-btn { flex: 0 0 168rpx; height: 64rpx; line-height: 64rpx; padding: 0; border-radius: 999rpx; background: #7c3aed; color: #ffffff; font-size: 24rpx; font-weight: 600; }
.replica-card { display: flex; align-items: center; gap: 18rpx; margin-top: 20rpx; padding: 24rpx; background: #ffffff; border-radius: 20rpx; box-shadow: 0 8rpx 24rpx rgba(31, 41, 55, 0.05); }
.replica-icon { display: flex; align-items: center; justify-content: center; width: 58rpx; height: 58rpx; flex: 0 0 auto; background: #f5f3ff; border-radius: 16rpx; color: #7c3aed; font-size: 26rpx; font-weight: 700; }
.replica-main { flex: 1; min-width: 0; }
.replica-title { display: block; color: #111827; font-size: 28rpx; font-weight: 600; }
.replica-desc { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 22rpx; line-height: 1.5; }
.replica-arrow { flex: 0 0 auto; color: #c4c9d4; font-size: 36rpx; }
.quota-empty { display: block; margin-top: 16rpx; font-size: 22rpx; color: #d97706; }
.empty { padding: 120rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.cap-card { background: #fff; border-radius: 20rpx; padding: 26rpx; margin-top: 20rpx; }
.cap-card.disabled { opacity: 0.75; }
.cap-head { display: flex; justify-content: space-between; align-items: flex-start; }
.cap-title { font-size: 30rpx; font-weight: 700; color: #111827; }
.cap-quota { display: block; margin-top: 6rpx; font-size: 22rpx; color: #6b7280; }
.cap-state { font-size: 20rpx; padding: 4rpx 12rpx; border-radius: 999rpx; background: #eef2ff; color: #2f6bff; }
.cap-state.not_configured { background: #fff7ed; color: #d97706; }
.cap-state.disabled { background: #f3f4f6; color: #6b7280; }
.cap-reason { display: block; margin-top: 14rpx; font-size: 22rpx; color: #9ca3af; line-height: 1.6; }
.cap-btn { margin-top: 20rpx; background: #2f6bff; color: #fff; border-radius: 999rpx; font-size: 26rpx; line-height: 76rpx; }
.cap-btn[disabled] { background: #e5e7eb; color: #9ca3af; }
.panel { background: #fff; border-radius: 20rpx; padding: 26rpx; margin-top: 20rpx; }
.panel-head { display: flex; justify-content: space-between; align-items: center; }
.panel-title { font-size: 28rpx; font-weight: 700; color: #111827; }
.panel-link { font-size: 22rpx; color: #2f6bff; }
.hint { padding: 30rpx 0; font-size: 24rpx; color: #9ca3af; }
.task-row { display: flex; justify-content: space-between; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #f1f2f5; }
.task-row:last-child { border-bottom: none; }
.task-title { font-size: 26rpx; color: #111827; }
.task-meta { display: block; margin-top: 6rpx; font-size: 20rpx; color: #9ca3af; }
.task-status { font-size: 22rpx; color: #6b7280; }
.task-status.succeeded { color: #059669; }
.task-status.failed { color: #dc2626; }
</style>