<template>
  <AiLabPageShell title="生成记录">
    <view class="ai-page tasks-page">
      <image class="history-bg" src="/static/ai-lab/history.jpg" mode="widthFix" />
      <view class="tasks-filters">
        <view
          v-for="item in filters"
          :key="item.value"
          class="tasks-filter"
          :class="{ active: capability === item.value }"
          @tap="switchFilter(item.value)"
        >
          {{ item.label }}
        </view>
      </view>

      <RequestFeedback v-if="loading && !tasks.length" loading message="正在加载生成记录" />
      <RequestFeedback v-else-if="failed && !tasks.length" message="生成记录加载失败" @retry="load(true)" />
      <view v-else-if="!tasks.length" class="ai-empty">暂无生成记录</view>

      <view v-else class="tasks-list">
        <view v-for="task in tasks" :key="task.id" class="tasks-row" @tap="open(task.id)">
          <image v-if="taskThumb(task)" class="tasks-thumb" :src="taskThumb(task)" mode="aspectFill" />
          <view v-else class="tasks-thumb tasks-thumb-icon">
            <image :src="capabilityArt(task.capability)" mode="aspectFit" />
          </view>
          <view class="tasks-main">
            <text class="tasks-title">{{ task.title }}</text>
            <text class="tasks-meta">{{ capabilityLabels[task.capability] }} · {{ formatAiLabDate(task.created_at) }}</text>
            <text v-if="reviewLabel(task.review_status)" class="tasks-review">{{ reviewLabel(task.review_status) }}</text>
          </view>
          <text class="tasks-status" :class="task.status">{{ taskStatusLabels[task.status] || task.status }}</text>
        </view>
      </view>

      <RequestFeedback v-if="failed && tasks.length" message="更多记录加载失败" @retry="loadMore" />
      <view v-else-if="tasks.length && hasMore" class="tasks-more" @tap="loadMore">{{ loading ? '加载中…' : '加载更多' }}</view>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import RequestFeedback from '@/components/RequestFeedback.vue'
import { ref } from 'vue'
import { onLoad, onPullDownRefresh, onReachBottom } from '@dcloudio/uni-app'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
import {
  capabilityLabels,
  formatAiLabDate,
  listAiLabTasks,
  taskStatusLabels,
  type AiLabCapability,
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
const failed = ref(false)
const loading = ref(false)
const filters = [
  { value: '', label: '全部' },
  { value: 'copy', label: '文案' },
  { value: 'image', label: '图片' },
  { value: 'video', label: '视频' },
]

const capabilityArt = (value: AiLabCapability) => `/static/ai-lab/${value === 'copy' ? 'quill' : value === 'image' ? 'image-art' : 'video-art'}.jpg`
const taskThumb = (task: AiLabTask) => task.capability === 'image' && task.result?.asset?.kind === 'image' ? task.result.asset.url : ''
const reviewLabel = (status: string) => {
  if (status === 'approved') return '已通过审核'
  if (status === 'pending') return '待审核'
  if (status === 'rejected') return '未通过审核'
  return ''
}

const load = async (reset = false) => {
  if (loading.value) return
  loading.value = true
  failed.value = false
  if (reset) {
    page.value = 0
    tasks.value = []
  }
  try {
    const result = await listAiLabTasks(scope.value, {
      capability: capability.value || undefined,
      page: page.value + 1,
      page_size: 20,
    })
    tasks.value = reset ? result.items : [...tasks.value, ...result.items]
    page.value = result.pagination.page
    hasMore.value = result.pagination.page < result.pagination.last_page
  } catch {
    failed.value = true
  } finally {
    loading.value = false
    uni.stopPullDownRefresh()
  }
}

const switchFilter = (value: string) => {
  if (loading.value) return
  capability.value = value
  void load(true)
}
const loadMore = () => {
  if (loading.value || !hasMore.value) return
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
.tasks-page { min-height: 70vh; }
.tasks-filters { display: flex; gap: 14rpx; margin: 2rpx 0 18rpx; }
.tasks-filter { flex: 1; height: 66rpx; border: 1rpx solid #e3eee6; border-radius: 999rpx; background: rgba(255, 255, 255, .86); color: #6f7f74; font-size: 24rpx; line-height: 66rpx; text-align: center; }
.tasks-filter.active { border-color: #079653; background: #079653; box-shadow: 0 8rpx 18rpx rgba(7, 150, 83, .14); color: #fff; font-weight: 600; }
.tasks-list { padding: 0 4rpx; }
.tasks-row { display: flex; min-height: 154rpx; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #e6eee8; box-sizing: border-box; }
.tasks-thumb { width: 138rpx; height: 108rpx; flex: 0 0 auto; margin-right: 20rpx; border-radius: 14rpx; background: #eaf5ed; }
.tasks-thumb-icon { display: flex; align-items: center; justify-content: center; }
.tasks-thumb-icon image { width: 112rpx; height: 92rpx; }
.tasks-main { flex: 1; min-width: 0; }
.tasks-title { display: block; overflow: hidden; color: #1b2b21; font-size: 27rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.tasks-meta { display: block; margin-top: 10rpx; color: #91a097; font-size: 20rpx; }
.tasks-review { display: block; margin-top: 6rpx; color: #87958b; font-size: 20rpx; }
.tasks-status { flex: 0 0 auto; margin-left: 14rpx; color: #718078; font-size: 22rpx; }
.tasks-status.succeeded { color: #138653; }
.tasks-status.failed { color: #c35a4d; }
.tasks-more { padding: 28rpx 0; color: #168c55; font-size: 23rpx; text-align: center; }

.history-bg{position:absolute;bottom:0;left:0;width:100%;pointer-events:none;mask-image:linear-gradient(transparent,#000 24%)}
.tasks-filters,.tasks-list,.ai-empty,.tasks-more{position:relative}
.tasks-filters{margin:12rpx 0 28rpx;gap:12rpx}
.tasks-filter{font-size:27rpx;color:#374338;border-color:#dde5e0}
.tasks-list{padding:0}
.tasks-row{padding:18rpx 22rpx;margin:0 0 18rpx;background:#fffffff0;border:1rpx solid #ecf0ed;border-radius:26rpx;box-shadow:0 8rpx 26rpx #16433108}
.tasks-thumb{width:178rpx;height:118rpx;border-radius:16rpx}
.tasks-title{font-size:29rpx}.tasks-meta{font-size:22rpx;color:#717c76}
.tasks-status{flex:none;padding:6rpx 14rpx;border-radius:24rpx;background:#eff3f7;color:#495d70;font-size:24rpx;font-weight:600}
.tasks-status.succeeded{background:#e2f8ec}
.tasks-status.failed{background:#fff0ec}

</style>
