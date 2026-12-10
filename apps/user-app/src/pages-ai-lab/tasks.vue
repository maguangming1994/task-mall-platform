<template>
  <view class="page">
    <view class="filters">
      <view
        v-for="item in filters"
        :key="item.value"
        class="filter"
        :class="{ active: capability === item.value }"
        @tap="switchFilter(item.value)"
      >
        {{ item.label }}
      </view>
    </view>

    <view v-if="loading && !tasks.length" class="empty">加载中…</view>
    <view v-else-if="!tasks.length" class="empty">暂无生成记录</view>

    <view v-for="task in tasks" :key="task.id" class="row" @tap="open(task.id)">
      <view class="row-main">
        <text class="row-title">{{ task.title }}</text>
        <text class="row-meta">{{ capabilityLabels[task.capability] }} · {{ formatAiLabDate(task.created_at) }}</text>
      </view>
      <view class="row-side">
        <text class="row-status" :class="task.status">{{ taskStatusLabels[task.status] || task.status }}</text>
        <text class="row-review">{{ reviewLabel(task.review_status) }}</text>
      </view>
    </view>

    <view v-if="tasks.length && hasMore" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onLoad, onPullDownRefresh, onReachBottom } from '@dcloudio/uni-app'
import {
  capabilityLabels,
  formatAiLabDate,
  listAiLabTasks,
  taskStatusLabels,
  type AiLabScope,
  type AiLabTask,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const capability = ref('')
const tasks = ref<AiLabTask[]>([])
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
const filters = [
  { value: '', label: '全部' },
  { value: 'copy', label: '文案' },
  { value: 'image', label: '图片' },
  { value: 'video', label: '视频' },
]

const reviewLabel = (status: string) => {
  if (status === 'approved') return '已通过审核'
  if (status === 'pending') return '待审核'
  if (status === 'rejected') return '未通过审核'
  return ''
}

const load = async (reset = false) => {
  if (loading.value) return
  loading.value = true
  if (reset) {
    page.value = 1
    tasks.value = []
  }
  try {
    const result = await listAiLabTasks(scope.value, {
      capability: capability.value || undefined,
      page: page.value,
      page_size: 20,
    })
    tasks.value = reset ? result.items : [...tasks.value, ...result.items]
    hasMore.value = result.pagination.page < result.pagination.last_page
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
    uni.stopPullDownRefresh()
  }
}

const switchFilter = (value: string) => {
  capability.value = value
  void load(true)
}
const loadMore = () => {
  if (!hasMore.value) return
  page.value += 1
  void load()
}
const open = (id: string) => uni.navigateTo({ url: `/pages-ai-lab/task?scope=${scope.value}&id=${encodeURIComponent(id)}` })

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  trackAiLab('tasks_view', { page: 'ai_lab_tasks', scope: scope.value, entry_source: source.value })
  void load(true)
})
onPullDownRefresh(() => { void load(true) })
onReachBottom(loadMore)
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.filters { display: flex; gap: 16rpx; margin-bottom: 20rpx; }
.filter { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 999rpx; background: #fff; color: #6b7280; font-size: 24rpx; }
.filter.active { background: #2f6bff; color: #fff; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.row { display: flex; justify-content: space-between; align-items: center; background: #fff; border-radius: 18rpx; padding: 24rpx; margin-bottom: 16rpx; }
.row-main { flex: 1; min-width: 0; }
.row-title { display: block; font-size: 28rpx; font-weight: 600; color: #111827; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.row-meta { display: block; margin-top: 8rpx; font-size: 20rpx; color: #9ca3af; }
.row-side { text-align: right; margin-left: 16rpx; }
.row-status { display: block; font-size: 24rpx; color: #6b7280; }
.row-status.succeeded { color: #059669; }
.row-status.failed { color: #dc2626; }
.row-review { display: block; margin-top: 6rpx; font-size: 20rpx; color: #9ca3af; }
.more { padding: 24rpx 0; text-align: center; color: #2f6bff; font-size: 24rpx; }
</style>