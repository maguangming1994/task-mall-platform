<template>
  <view class="zy-root">
    <ZyMiniHeader title="我的作品" />

    <view class="zy-content">
      <!-- 保存期限提示 -->
      <view class="zy-card zy-card--soft zy-works-retention">
        <text class="zy-works-retention__text">作品保存期限：免费 1 天，会员 7 天</text>
        <text class="zy-works-retention__link" @tap="goCredits">升级会员 ›</text>
      </view>

      <!-- 状态筛选 -->
      <scroll-view scroll-x class="zy-filter-scroll" show-scrollbar="false">
        <view
          v-for="g in groups"
          :key="g.key"
          class="zy-filter"
          :class="{ 'zy-filter--on': activeGroup === g.key }"
          @tap="switchGroup(g.key)"
        >{{ g.label }}</view>
      </scroll-view>

      <!-- 列表 -->
      <view v-if="loading && !allTasks.length" class="zy-empty">加载中…</view>
      <view v-else-if="!visibleTasks.length" class="zy-empty">
        <view class="zy-empty__icon"><image src="/static/community-ui/video.svg" mode="aspectFit" style="width:68rpx;height:68rpx;vertical-align:middle;flex:none" /></view>
        <text class="zy-empty__text">还没有作品，去创作页生成第一个吧</text>
      </view>

      <view v-for="task in visibleTasks" :key="task.id" class="zy-card zy-work">
        <view class="zy-work__top">
          <view class="zy-work__thumb" :class="`tone-${toneOf(task.status)}`">
            <text class="zy-work__thumb-glyph">{{ glyphOf(task.status) }}</text>
          </view>
          <view class="zy-work__main">
            <text class="zy-work__title">{{ task.title || '未命名作品' }}</text>
            <text class="zy-work__meta">{{ formatAiLabDate(task.created_at) }} · 视频</text>
            <view class="zy-work__status">
              <text class="zy-badge" :class="badgeClass(task.status)">{{ taskStatusLabels[task.status] || task.status }}</text>
              <text v-if="reviewLabel(task.review_status)" class="zy-work__review">{{ reviewLabel(task.review_status) }}</text>
            </view>
          </view>
        </view>

        <!-- 生成中：进度 -->
        <view v-if="isRunning(task.status)" class="zy-work__progress">
          <view class="zy-work__progress-track"><view class="zy-work__progress-bar" :style="{ width: `${task.progress}%` }" /></view>
          <text class="zy-work__progress-text">{{ task.progress }}% · 预计还需片刻</text>
        </view>

        <!-- 失败：错误 -->
        <view v-if="task.status === 'failed' && task.error_message" class="zy-work__error">{{ task.error_message }}</view>

        <!-- 操作 -->
        <view class="zy-work__actions">
          <view v-if="isRunning(task.status)" class="zy-btn zy-btn--ghost zy-work__btn" @tap="cancelTask(task)">取消生成</view>
          <template v-else-if="task.status === 'succeeded'">
            <view class="zy-btn zy-btn--primary zy-work__btn" @tap="openTask(task)">预览</view>
            <view class="zy-work__icon-btn" @tap="openTask(task)"><text>⋯</text></view>
          </template>
          <view v-else-if="task.status === 'failed'" class="zy-btn zy-btn--primary zy-work__btn" @tap="regenerate(task)">重新生成</view>
          <view v-else class="zy-work__muted">已取消</view>
        </view>
      </view>

      <view v-if="visibleTasks.length && hasMore" class="zy-more" @tap="loadMore">加载更多</view>
    </view>

    <ZyTabBar active="works" />
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onReachBottom, onUnload } from '@dcloudio/uni-app'
import ZyMiniHeader from './components/ZyMiniHeader.vue'
import ZyTabBar from './components/ZyTabBar.vue'
import {
  cancelAiLabTask,
  formatAiLabDate,
  getAiLabTask,
  listAiLabTasks,
  regenerateAiLabTask,
  taskStatusLabels,
  type AiLabScope,
  type AiLabTask,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const allTasks = ref<AiLabTask[]>([])
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
const activeGroup = ref('all')
const freshId = ref('')

const groups = [
  { key: 'all', label: '全部', statuses: [] as string[] },
  { key: 'running', label: '生成中', statuses: ['queued', 'running', 'finalizing'] },
  { key: 'succeeded', label: '已完成', statuses: ['succeeded'] },
  { key: 'failed', label: '失败', statuses: ['failed'] },
  { key: 'canceled', label: '已取消', statuses: ['canceled'] },
]

const visibleTasks = computed(() => {
  const g = groups.find((item) => item.key === activeGroup.value)
  if (!g || !g.statuses.length) return allTasks.value
  return allTasks.value.filter((t) => g.statuses.includes(t.status))
})

const isRunning = (status: string) => ['queued', 'running', 'finalizing'].includes(status)
const toneOf = (status: string) => {
  if (status === 'succeeded') return 'green'
  if (status === 'failed') return 'red'
  if (isRunning(status)) return 'amber'
  return 'gray'
}
const glyphOf = (status: string) => (status === 'succeeded' ? '▶' : isRunning(status) ? '⏳' : status === 'failed' ? '!' : '○')
const badgeClass = (status: string) => {
  if (status === 'succeeded') return 'zy-badge--green'
  if (status === 'failed') return 'zy-badge--red'
  if (isRunning(status)) return 'zy-badge--amber'
  return 'zy-badge--gray'
}
const reviewLabel = (status: string) => {
  if (status === 'approved') return '已通过审核'
  if (status === 'pending') return '待审核'
  if (status === 'rejected') return '未通过审核'
  return ''
}

const load = async (reset = false) => {
  if (loading.value) return
  loading.value = true
  if (reset) { page.value = 1; allTasks.value = [] }
  try {
    const result = await listAiLabTasks(scope.value, {
      capability: 'video',
      page: page.value,
      page_size: 20,
    })
    allTasks.value = reset ? result.items : [...allTasks.value, ...result.items]
    hasMore.value = result.pagination.page < result.pagination.last_page
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
    uni.stopPullDownRefresh()
  }
}

const switchGroup = (key: string) => { activeGroup.value = key }
const loadMore = () => {
  if (!hasMore.value) return
  page.value += 1
  void load()
}

const openTask = (task: AiLabTask) => {
  trackAiLab('entry_click', { entry: 'zaoying_task', task_id: task.id, status: task.status })
  uni.navigateTo({ url: `/pages-ai-lab/task?scope=${scope.value}&id=${encodeURIComponent(task.id)}` })
}
const goCredits = () => uni.navigateTo({ url: '/pages-ai-lab/credits' })

const cancelTask = async (task: AiLabTask) => {
  try {
    await cancelAiLabTask(scope.value, task.id)
    uni.showToast({ title: '已取消', icon: 'none' })
    void load(true)
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '取消失败', icon: 'none' })
  }
}
const regenerate = async (task: AiLabTask) => {
  try {
    await regenerateAiLabTask(scope.value, task.id)
    uni.showToast({ title: '已重新生成', icon: 'none' })
    void load(true)
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '操作失败', icon: 'none' })
  }
}

// 轮询进行中的任务
let timer: ReturnType<typeof setInterval> | null = null
const pollRunning = async () => {
  const running = allTasks.value.filter((t) => isRunning(t.status))
  if (!running.length) return
  await Promise.all(running.map(async (t) => {
    try {
      const latest = await getAiLabTask(scope.value, t.id)
      const idx = allTasks.value.findIndex((item) => item.id === t.id)
      if (idx >= 0) allTasks.value[idx] = latest
    } catch { /* ignore */ }
  }))
}
const startPolling = () => {
  stopPolling()
  timer = setInterval(() => { void pollRunning() }, 5000)
}
const stopPolling = () => { if (timer) { clearInterval(timer); timer = null } }

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  freshId.value = options?.fresh || ''
  trackAiLab('page_view', { page: 'zaoying_works', scope: scope.value, entry_source: source.value })
  void load(true).then(() => {
    if (freshId.value && !allTasks.value.some((t) => t.id === freshId.value)) {
      // 新任务可能还没落库，主动拉一次详情塞进去
      getAiLabTask(scope.value, freshId.value).then((t) => {
        allTasks.value = [t, ...allTasks.value]
      }).catch(() => { /* ignore */ })
    }
    startPolling()
  })
})
onPullDownRefresh(() => { void load(true) })
onReachBottom(loadMore)
onUnload(stopPolling)
</script>

<style lang="scss">
page {
  background: #F5F6F0;
  color: #20241D;
}

.zy-works-retention {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 22rpx 26rpx;
  margin-bottom: 24rpx;
}
.zy-works-retention__text { font-size: 24rpx; color: #4E7A14; font-weight: 600; }
.zy-works-retention__link { font-size: 24rpx; color: #6FA51F; font-weight: 700; }

.zy-filter-scroll {
  white-space: nowrap;
  margin: 0 -32rpx 24rpx;
  padding: 0 32rpx;
}
.zy-filter {
  display: inline-block;
  padding: 14rpx 30rpx;
  margin-right: 16rpx;
  border-radius: 999rpx;
  background: #FFFFFF;
  border: 1rpx solid #E3E7DA;
  color: #6B6F60;
  font-size: 26rpx;
  font-weight: 600;
}
.zy-filter--on {
  background: #EFF8DD;
  border-color: #B9EF62;
  color: #4E7A14;
}

.zy-empty {
  padding: 160rpx 0;
  text-align: center;
}
.zy-empty__icon { display: block; font-size: 72rpx; }
.zy-empty__text { display: block; margin-top: 20rpx; font-size: 26rpx; color: #8A8F80; }

.zy-work__top { display: flex; gap: 20rpx; }
.zy-work__thumb {
  flex: none;
  width: 120rpx;
  height: 120rpx;
  border-radius: 18rpx;
  display: flex;
  align-items: center;
  justify-content: center;
}
.zy-work__thumb.tone-green { background: linear-gradient(135deg, #D6F5A0, #9BD95C); }
.zy-work__thumb.tone-amber { background: linear-gradient(135deg, #FFE9B0, #FFC861); }
.zy-work__thumb.tone-red { background: linear-gradient(135deg, #FBD5D0, #F19A8E); }
.zy-work__thumb.tone-gray { background: #EEF0E6; }
.zy-work__thumb-glyph { font-size: 44rpx; color: #FFFFFF; font-weight: 800; }
.zy-work__thumb.tone-gray .zy-work__thumb-glyph { color: #8A8F80; }
.zy-work__main { flex: 1; min-width: 0; }
.zy-work__title {
  display: block;
  font-size: 30rpx;
  font-weight: 700;
  color: #20241D;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.zy-work__meta { display: block; margin-top: 8rpx; font-size: 22rpx; color: #8A8F80; }
.zy-work__status { display: flex; align-items: center; gap: 14rpx; margin-top: 12rpx; }
.zy-work__review { font-size: 22rpx; color: #8A8F80; }

.zy-work__progress { margin-top: 20rpx; }
.zy-work__progress-track {
  height: 12rpx;
  border-radius: 999rpx;
  background: #EEF0E6;
  overflow: hidden;
}
.zy-work__progress-bar {
  height: 100%;
  border-radius: 999rpx;
  background: linear-gradient(90deg, #B9EF62, #9BD95C);
}
.zy-work__progress-text { display: block; margin-top: 10rpx; font-size: 22rpx; color: #6B6F60; }

.zy-work__error {
  margin-top: 16rpx;
  padding: 16rpx 20rpx;
  border-radius: 14rpx;
  background: #FDECEC;
  color: #C0392B;
  font-size: 24rpx;
  line-height: 1.5;
}

.zy-work__actions { display: flex; align-items: center; gap: 16rpx; margin-top: 22rpx; }
.zy-work__btn { flex: 1; height: 76rpx; line-height: 76rpx; font-size: 28rpx; }
.zy-work__icon-btn {
  width: 76rpx;
  height: 76rpx;
  border-radius: 50%;
  background: #F5F6F0;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 36rpx;
  color: #6B6F60;
}
.zy-work__muted { font-size: 24rpx; color: #8A8F80; }

.zy-more { padding: 30rpx 0; text-align: center; font-size: 26rpx; color: #6FA51F; font-weight: 600; }
</style>

<style src="@/styles/zaoying-shell.css"></style>
