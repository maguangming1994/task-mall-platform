<template>
  <view class="page">
    <view v-if="!task" class="empty">
      {{ loading ? '加载中…' : loadError || '缺少任务编号' }}
      <button v-if="!loading && id" size="mini" @click="load">重新加载</button>
    </view>
    <template v-else>
      <view class="card">
        <view class="head">
          <text class="title">{{ task.title }}</text>
          <text class="status" :class="task.status">{{ taskStatusLabels[task.status] || task.status }}</text>
        </view>
        <view class="progress-line">
          <view class="progress-track"><view class="progress-bar" :style="{ width: `${task.progress}%` }" /></view>
          <text class="progress-text">{{ task.progress }}%</text>
        </view>
        <view class="meta">
          <text>{{ capabilityLabels[task.capability] }}</text>
          <text>{{ formatAiLabDate(task.created_at) }}</text>
        </view>
        <view v-if="task.error_message" class="notice">
          <text class="notice-code">{{ task.error_code }}</text>
          <text>{{ task.error_message }}</text>
        </view>
      </view>

      <view v-if="task.result?.content" class="card">
        <text class="section">生成文案</text>
        <text class="content">{{ task.result.content }}</text>
        <text class="disclosure">内容由 AI 生成，请核对后使用。</text>
        <button class="soft-btn" @tap="copyContent">复制文案</button>
      </view>

      <view v-if="task.result?.asset" class="card">
        <text class="section">生成结果</text>
        <image
          v-if="task.result.asset.kind === 'image'"
          class="result-image"
          :src="task.result.asset.url"
          mode="widthFix"
          @tap="preview"
        />
        <video v-else class="result-video" :src="task.result.asset.url" controls />
        <text class="disclosure">内容由 AI 生成，公开使用前需通过内容审核。</text>
      </view>

      <view class="card">
        <text class="section">任务信息</text>
        <view class="kv"><text>任务号</text><text class="kv-value">{{ task.id }}</text></view>
        <view class="kv"><text>审核状态</text><text class="kv-value">{{ reviewLabel(task.review_status) }}</text></view>
        <view class="kv">
          <text>{{ task.credit_units ? '创作点' : '免费额度' }}</text>
          <text class="kv-value">{{ task.credit_units ? task.credit_units + ' 点' : task.quota_units + ' 次' }}{{ task.billing_refunded ? '（已退回）' : isActive ? '（预占中）' : '' }}</text>
        </view>
        <view class="kv"><text>完成时间</text><text class="kv-value">{{ formatAiLabDate(task.finished_at) }}</text></view>
      </view>

      <view v-if="isActive" class="actions">
        <button class="danger-btn" @tap="cancel">取消任务</button>
      </view>
      <view v-else-if="task.status === 'succeeded' || task.status === 'failed'" class="actions">
        <button class="soft-btn" @tap="regenerate">重新生成</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import {
  cancelAiLabTask,
  capabilityLabels,
  formatAiLabDate,
  getAiLabTask,
  regenerateAiLabTask,
  taskStatusLabels,
  type AiLabScope,
  type AiLabTask,
} from '@/api/aiLab'

const scope = ref<AiLabScope>('user')
const id = ref('')
const task = ref<AiLabTask | null>(null)
const loading = ref(false)
const loadError = ref('')
let timer: ReturnType<typeof setInterval> | null = null

const isActive = computed(() => Boolean(task.value && ['queued', 'running', 'finalizing'].includes(task.value.status)))
const reviewLabel = (status: string) => {
  if (status === 'approved') return '已通过'
  if (status === 'pending') return '待审核'
  if (status === 'rejected') return '未通过'
  return '—'
}

const stopPolling = () => {
  if (timer) clearInterval(timer)
  timer = null
}
const startPolling = () => {
  stopPolling()
  timer = setInterval(async () => {
    if (!id.value) return
    try {
      const latest = await getAiLabTask(scope.value, id.value)
      task.value = latest
      if (!['queued', 'running', 'finalizing'].includes(latest.status)) stopPolling()
    } catch {
      stopPolling()
    }
  }, 3000)
}

const load = async () => {
  if (!id.value) return
  loading.value = true
  try {
    task.value = await getAiLabTask(scope.value, id.value)
    if (isActive.value) startPolling()
  } catch (cause) {
    loadError.value = cause instanceof Error ? cause.message : '加载失败'
  } finally {
    loading.value = false
  }
}

const cancel = () => {
  uni.showModal({
    title: '取消生成',
    content: '取消后额度会退回，确定继续吗？',
    success: async (result) => {
      if (!result.confirm || !id.value) return
      try {
        task.value = await cancelAiLabTask(scope.value, id.value)
        stopPolling()
        uni.showToast({ title: '已取消', icon: 'none' })
      } catch (cause) {
        uni.showToast({ title: cause instanceof Error ? cause.message : '取消失败', icon: 'none' })
      }
    },
  })
}

const regenerate = async () => {
  if (!id.value) return
  try {
    const created = await regenerateAiLabTask(scope.value, id.value)
    uni.redirectTo({ url: `/pages-ai-lab/task?scope=${scope.value}&id=${encodeURIComponent(created.id)}` })
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '重新生成失败', icon: 'none' })
  }
}

const copyContent = () => {
  if (task.value?.result?.content) {
    uni.setClipboardData({ data: task.value.result.content, success: () => uni.showToast({ title: '已复制', icon: 'none' }) })
  }
}
const preview = () => {
  const url = task.value?.result?.asset?.url
  if (url) uni.previewImage({ urls: [url] })
}

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  id.value = options?.id || ''
  void load()
})
onUnload(stopPolling)
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 26rpx; margin-bottom: 20rpx; }
.head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16rpx; }
.title { flex: 1; font-size: 30rpx; font-weight: 700; color: #111827; }
.status { font-size: 22rpx; color: #6b7280; }
.status.succeeded { color: #059669; }
.status.failed { color: #dc2626; }
.progress-line { display: flex; align-items: center; gap: 16rpx; margin-top: 20rpx; }
.progress-track { flex: 1; height: 10rpx; border-radius: 999rpx; background: #eef0f4; overflow: hidden; }
.progress-bar { height: 100%; background: #2f6bff; }
.progress-text { font-size: 22rpx; color: #6b7280; }
.meta { display: flex; justify-content: space-between; margin-top: 16rpx; font-size: 22rpx; color: #9ca3af; }
.notice { margin-top: 18rpx; padding: 18rpx; border-radius: 12rpx; background: #fef2f2; color: #b91c1c; font-size: 22rpx; line-height: 1.6; }
.notice-code { display: block; font-size: 20rpx; opacity: 0.8; }
.section { display: block; font-size: 26rpx; font-weight: 700; color: #111827; margin-bottom: 14rpx; }
.content { display: block; font-size: 26rpx; line-height: 1.8; color: #374151; white-space: pre-wrap; }
.result-image { display: block; width: 100%; border-radius: 16rpx; }
.result-video { width: 100%; border-radius: 16rpx; }
.disclosure { display: block; margin-top: 14rpx; font-size: 20rpx; color: #9ca3af; }
.soft-btn { margin-top: 20rpx; background: #eef2ff; color: #2f6bff; border-radius: 999rpx; font-size: 26rpx; line-height: 76rpx; }
.danger-btn { background: #fef2f2; color: #dc2626; border-radius: 999rpx; font-size: 26rpx; line-height: 76rpx; }
.kv { display: flex; justify-content: space-between; padding: 12rpx 0; font-size: 24rpx; color: #6b7280; }
.kv-value { color: #111827; }
.actions { margin-top: 10rpx; }
</style>
