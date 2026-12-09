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
      <view v-for="item in catalog?.capabilities || []" :key="item.code" class="cap-card" :class="{ disabled: item.status !== 'ready' }">
        <view class="cap-head">
          <view>
            <text class="cap-title">{{ item.label }}</text>
            <text class="cap-quota">本月剩余 {{ item.quota.available }} 次</text>
          </view>
          <text class="cap-state" :class="item.status">{{ stateLabel(item.status) }}</text>
        </view>
        <text v-if="item.status !== 'ready'" class="cap-reason">{{ item.reason || '暂不可用' }}</text>
        <text v-else class="cap-reason">支持 {{ item.templates.length }} 个模板</text>
        <button class="cap-btn" :disabled="item.status !== 'ready'" @tap="open(item.code)">
          {{ item.status === 'ready' ? '开始生成' : '暂不可用' }}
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
import { ref } from 'vue'
import {
  capabilityLabels,
  formatAiLabDate,
  getAiLabCatalog,
  taskStatusLabels,
  type AiLabCatalog,
  type AiLabCapability,
  type AiLabScope,
} from '@/api/aiLab'

const scope = ref<AiLabScope>('user')
const catalog = ref<AiLabCatalog | null>(null)
const loading = ref(false)
const error = ref('')

const stateLabel = (status: string) => status === 'ready' ? '可用' : status === 'disabled' ? '已关闭' : '未配置'

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    catalog.value = await getAiLabCatalog(scope.value)
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : '加载失败，请稍后重试。'
  } finally {
    loading.value = false
  }
}

const open = (capability: AiLabCapability) => {
  uni.navigateTo({ url: `/pages-ai-lab/${capability}?scope=${scope.value}` })
}
const openTasks = () => uni.navigateTo({ url: `/pages-ai-lab/tasks?scope=${scope.value}` })
const openTask = (id: string) => uni.navigateTo({ url: `/pages-ai-lab/task?scope=${scope.value}&id=${encodeURIComponent(id)}` })

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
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