<template>
  <AiLabPageShell :title="scope === 'store' ? '门店 AI 实验室' : 'AI 实验室'">
    <view class="ai-page home-page">
      <view class="home-banner">
        <text class="home-banner-title">AI 生成内容，请核对后使用</text>
        <view class="home-banner-line" />
        <image class="home-banner-robot" src="/static/ai-lab/robot.jpg" mode="aspectFill" />
      </view>

      <view v-if="loading" class="ai-empty">加载中…</view>
      <view v-else-if="error" class="ai-empty">{{ error }}</view>
      <template v-else>
        <view v-if="catalog" class="ai-soft-card home-quota">
          <view class="home-quota-head">
            <view class="home-quota-heading">
              <image class="home-gift" src="/static/ai-lab/gift.svg" mode="aspectFit" />
              <text>本月免费额度</text>
            </view>
            <text class="home-quota-note">每月 1 日恢复</text>
          </view>
          <view class="home-quota-grid">
            <view v-for="item in catalog.capabilities" :key="`quota-${item.code}`" class="home-quota-item">
              <view class="home-quota-label">
                <image :src="capabilityArt(item.code)" mode="aspectFit" />
                <text>{{ item.label.replace(/^AI\s*/i, '') }}</text>
              </view>
              <view class="home-quota-value">
                <text>{{ item.quota.available }}</text>
                <text class="home-quota-unit">{{ quotaUnit(item.code) }}</text>
              </view>
            </view>
          </view>
          <text v-if="allQuotaUsed" class="home-quota-empty">{{ creditBalance > 0 ? '免费额度已用完，生成将消耗创作点。' : '免费额度已用完，下月 1 日自动恢复。' }}</text>
        </view>

        <view v-if="catalog?.credits" class="ai-soft-card home-credit">
          <image class="home-credit-icon" src="/static/ai-lab/wallet.jpg" mode="aspectFit" />
          <view class="home-credit-main">
            <text class="home-credit-label">创作点余额</text>
            <text class="home-credit-value">{{ creditBalance }} <text>点</text></text>
          </view>
          <button v-if="scope === 'user'" class="home-credit-btn" @tap="goCredits">{{ creditBalance > 0 ? '购买更多' : '购买套餐' }}</button>
        </view>

        <view class="home-capabilities">
          <view class="home-cap-row" @tap="goReplica">
            <image class="home-cap-art" src="/static/ai-lab/video-art.jpg" mode="aspectFit" />
            <view class="home-cap-main">
              <text class="home-cap-title">复刻爆品视频</text>
              <text class="home-cap-subtitle">分析钩子、节奏与分镜</text>
            </view>
            <text class="home-cap-arrow">›</text>
          </view>

          <view v-for="item in catalog?.capabilities || []" :key="item.code" class="home-cap-row" :class="{ 'is-disabled': item.status !== 'ready' }">
            <image class="home-cap-art" :src="capabilityArt(item.code)" mode="aspectFit" />
            <view class="home-cap-main">
              <text class="home-cap-title">{{ item.label }}</text>
              <text v-if="item.status !== 'ready'" class="home-cap-subtitle">{{ item.reason || '服务暂不可用' }}</text>
              <text v-else-if="isExhausted(item)" class="home-cap-subtitle">{{ scope === 'user' ? '创作点不足，请购买套餐' : '创作点不足，请联系上级代理' }}</text>
              <text v-else-if="needsCredit(item)" class="home-cap-subtitle">本次预计消耗 {{ creditCostText(item.code) }}</text>
              <text v-else class="home-cap-subtitle">支持 {{ item.templates.length }} 个模板</text>
            </view>
            <button v-if="item.status === 'ready'" class="home-cap-btn" :disabled="isExhausted(item)" @tap="open(item.code)">
              {{ isExhausted(item) ? '创作点不足' : '开始生成' }}
            </button>
            <view v-else class="home-cap-disabled">
              <text>暂不可用</text>
              <text class="ai-info-icon">i</text>
            </view>
          </view>
        </view>

        <view class="home-recent">
          <view class="home-recent-head">
            <text class="ai-section-title">最近生成</text>
            <text class="home-recent-link" @tap="openTasks">全部记录 <text>›</text></text>
          </view>
          <view v-if="!catalog?.recent_tasks?.length" class="home-recent-empty">还没有生成记录，选择一个能力开始吧。</view>
          <view v-for="task in catalog?.recent_tasks || []" :key="task.id" class="home-task-row" @tap="openTask(task.id)">
            <image v-if="taskThumb(task)" class="home-task-thumb" :src="taskThumb(task)" mode="aspectFill" />
            <view v-else class="home-task-icon">
              <image :src="capabilityArt(task.capability)" mode="aspectFit" />
            </view>
            <text class="home-task-title">{{ task.title }}</text>
            <text class="home-task-status" :class="task.status">{{ taskStatusLabels[task.status] || task.status }}</text>
          </view>
        </view>
      </template>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
import {
  getAiLabCatalog,
  taskStatusLabels,
  type AiLabCatalog,
  type AiLabCapability,
  type AiLabScope,
  type AiLabTask,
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

const quotaUnit = (capability: AiLabCapability) => capability === 'copy' ? '次' : capability === 'image' ? '张' : '条'
const capabilityArt = (capability: AiLabCapability) => `/static/ai-lab/${capability === 'copy' ? 'quill' : capability === 'image' ? 'image-art' : 'video-art'}.jpg`
const taskThumb = (task: AiLabTask) => task.capability === 'image' && task.result?.asset?.kind === 'image' ? task.result.asset.url : ''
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
})
onShow(() => { void load() })
</script>

<style scoped>
.home-banner { position: relative; height: 156rpx; overflow: hidden; padding: 38rpx 0 0 32rpx; border: 1rpx solid rgba(57, 163, 96, .08); border-radius: 24rpx; background: linear-gradient(105deg, #e4f9e8 0%, #f4fff3 58%, #dcf6e6 100%); box-sizing: border-box; }
.home-banner-title { position: relative; z-index: 1; color: #078b4e; font-size: 29rpx; font-weight: 800; font-style: italic; letter-spacing: -1rpx; }
.home-banner-line { width: 252rpx; height: 12rpx; margin: 10rpx 0 0 12rpx; border-bottom: 4rpx solid #6bd495; border-radius: 50%; transform: rotate(-3deg); }
.home-banner-robot { position: absolute; right: -4rpx; bottom: -2rpx; width: 224rpx; height: 152rpx; }
.home-quota { margin-top: 16rpx; padding: 22rpx 24rpx 18rpx; }
.home-quota-head { display: flex; align-items: center; justify-content: space-between; }
.home-quota-heading { display: flex; align-items: center; gap: 10rpx; color: #17291d; font-size: 27rpx; font-weight: 700; }
.home-gift { width: 32rpx; height: 32rpx; }
.home-quota-note { color: #92a097; font-size: 20rpx; }
.home-quota-grid { display: flex; margin-top: 18rpx; }
.home-quota-item { flex: 1; min-width: 0; text-align: center; }
.home-quota-item + .home-quota-item { border-left: 1rpx solid #e8efe9; }
.home-quota-label { display: flex; align-items: center; justify-content: center; gap: 8rpx; color: #5c6c61; font-size: 22rpx; }
.home-quota-label image { width: 32rpx; height: 28rpx; }
.home-quota-value { margin-top: 4rpx; color: #17291d; font-size: 34rpx; font-weight: 800; }
.home-quota-unit { margin-left: 5rpx; font-size: 22rpx; font-weight: 500; }
.home-quota-empty { display: block; margin-top: 14rpx; color: #b07a2a; font-size: 21rpx; line-height: 1.5; }
.home-credit { display: flex; align-items: center; margin-top: 14rpx; padding: 18rpx 24rpx; }
.home-credit-icon { width: 56rpx; height: 48rpx; margin-right: 12rpx; }
.home-credit-main { display: flex; flex: 1; align-items: baseline; gap: 18rpx; }
.home-credit-label { color: #2c3b31; font-size: 25rpx; font-weight: 600; }
.home-credit-value { color: #07894e; font-size: 32rpx; font-weight: 800; }
.home-credit-value text { font-size: 21rpx; font-weight: 500; }
.home-credit-btn { width: 170rpx; height: 62rpx; margin: 0; padding: 0; border-radius: 999rpx; background: #079653; color: #fff; font-size: 24rpx; font-weight: 600; line-height: 62rpx; }
.home-capabilities { margin-top: 14rpx; padding: 2rpx 24rpx; }
.home-cap-row { display: flex; min-height: 116rpx; align-items: center; border-bottom: 1rpx solid #edf1ed; }
.home-cap-row:last-child { border-bottom: 0; }
.home-cap-row.is-disabled { opacity: .52; }
.home-cap-art { width: 68rpx; height: 62rpx; flex: 0 0 auto; margin-right: 14rpx; }
.home-cap-main { flex: 1; min-width: 0; }
.home-cap-title { display: block; color: #19291f; font-size: 28rpx; font-weight: 700; }
.home-cap-subtitle { display: block; overflow: hidden; margin-top: 5rpx; color: #89968d; font-size: 21rpx; text-overflow: ellipsis; white-space: nowrap; }
.home-cap-arrow { margin-left: 18rpx; color: #a8b4aa; font-size: 40rpx; font-weight: 300; }
.home-cap-btn { width: 166rpx; height: 62rpx; margin: 0 0 0 14rpx; padding: 0; border-radius: 999rpx; background: #079653; color: #fff; font-size: 23rpx; font-weight: 600; line-height: 62rpx; }
.home-cap-btn[disabled] { background: #d5dad6; color: #929d95; }
.home-cap-disabled { display: flex; align-items: center; gap: 12rpx; margin-left: 14rpx; color: #89958c; font-size: 23rpx; }
.home-cap-disabled .ai-info-icon { width: 26rpx; height: 26rpx; border-color: #b6c0b8; color: #a4afa7; }
.home-recent { margin-top: 24rpx; }
.home-recent-head { display: flex; align-items: center; justify-content: space-between; margin: 0 2rpx 10rpx; }
.home-recent-link { color: #408663; font-size: 22rpx; }
.home-recent-link text { margin-left: 4rpx; font-size: 30rpx; }
.home-recent-empty { padding: 36rpx 12rpx; color: #95a299; font-size: 23rpx; }
.home-task-row { display: flex; min-height: 82rpx; align-items: center; border-bottom: 1rpx solid #e4ece6; }
.home-task-thumb,
.home-task-icon { width: 50rpx; height: 50rpx; flex: 0 0 auto; margin-right: 18rpx; border-radius: 12rpx; }
.home-task-icon { display: flex; align-items: center; justify-content: center; background: #e9f6ed; }
.home-task-icon image { width: 46rpx; height: 42rpx; }
.home-task-title { overflow: hidden; flex: 1; color: #26362b; font-size: 24rpx; text-overflow: ellipsis; white-space: nowrap; }
.home-task-status { margin-left: 12rpx; color: #7e8c82; font-size: 21rpx; }
.home-task-status.succeeded { color: #18895a; }
.home-task-status.failed { color: #c65b4e; }

.home-banner{height:164rpx;padding:46rpx 0 0 34rpx;background:linear-gradient(120deg,#e6ffdd,#d5f9e9)}
.home-banner-robot{height:100%;width:240rpx;mask-image:linear-gradient(90deg,transparent,black 25%)}
.home-banner-title{font-size:32rpx;letter-spacing:0}
.home-quota{padding:0;overflow:hidden;margin-top:20rpx}
.home-quota-head{background:#eaf8ef;justify-content:flex-start;gap:26rpx;padding:14rpx 28rpx}
.home-quota-heading{font-size:29rpx}.home-gift{width:40rpx;height:40rpx}
.home-quota-grid{margin:16rpx 0 20rpx}.home-quota-label{font-size:26rpx;color:#183329}
.home-quota-label image{width:40rpx;height:36rpx}.home-quota-value{font-size:38rpx}
.home-quota-empty{padding:0 26rpx 18rpx}
.home-credit{background:linear-gradient(100deg,#effbf3,#e0f7e9);padding:18rpx 22rpx}
.home-credit-label{font-size:28rpx}.home-credit-value{font-size:44rpx}
.home-credit-main{flex-wrap:wrap;gap:8rpx 18rpx}
.home-credit-icon{mix-blend-mode:multiply}
.home-capabilities{padding:0}
.home-cap-row,.home-task-row,.home-recent-empty{padding:0 26rpx;background:#fff;box-sizing:border-box}
.home-cap-row{margin-top:16rpx;border-radius:24rpx;box-shadow:0 4rpx 18rpx #243a270a;border:1rpx solid #ecf0ed}
.home-cap-art{width:62rpx;height:58rpx;mix-blend-mode:multiply}
.home-cap-row.is-disabled{opacity:1;background:#f1f3f5;min-height:82rpx}
.is-disabled .home-cap-title,.is-disabled .home-cap-disabled{color:#79848b}
.is-disabled .home-cap-art{filter:grayscale(1);opacity:.6}
.is-disabled .home-cap-subtitle{white-space:normal;line-height:1.25;margin-bottom:8rpx}
.home-cap-btn,.home-credit-btn{width:184rpx;font-size:26rpx}
.home-recent{margin-top:34rpx}.home-recent-empty{border-radius:24rpx;padding:28rpx}
.home-task-row:nth-child(2){border-radius:24rpx 24rpx 0 0}
.home-task-row:last-child{border-radius:0 0 24rpx 24rpx;border:0}

</style>
