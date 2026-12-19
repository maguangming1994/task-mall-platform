<template>
  <view class="page">
    <view class="head">
      <text class="head-title">打印记录</text>
      <text class="head-caption">支付后自动打印的任务都会记录在这里，失败可直接重试。</text>
    </view>

    <scroll-view scroll-x class="chips">
      <view v-for="item in filters" :key="item.value" class="chip" :class="{ active: status === item.value }" @tap="selectStatus(item.value)">{{ item.label }}</view>
    </scroll-view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="jobs.length === 0" class="empty">暂无打印记录。</view>
    <view v-else class="list">
      <view v-for="job in jobs" :key="job.id" class="card">
        <view class="card-top">
          <text class="no">{{ job.order_no || '非订单小票' }}</text>
          <text class="status" :class="job.status">{{ statusLabel(job.status) }}</text>
        </view>
        <text class="meta">小票机：{{ job.printer?.name || '已删除的小票机' }}</text>
        <text class="meta">发送时间：{{ formatTime(job.created_at) }}<text v-if="job.printed_at"> · 打印 {{ formatTime(job.printed_at) }}</text></text>
        <text v-if="job.attempts" class="meta">已尝试 {{ job.attempts }} 次</text>
        <text v-if="job.error_message" class="error">{{ job.error_message }}</text>
        <button
          v-if="job.status !== 'pending'"
          class="retry"
          :loading="retryingId === job.id"
          :disabled="retryingId !== ''"
          @tap="retry(job)"
        >{{ job.status === 'failed' ? '重试打印' : '重打小票' }}</button>
      </view>
      <button v-if="hasMore" class="more" :disabled="loadingMore" :loading="loadingMore" @tap="loadMore">加载更多</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { listManagerPrintJobs, retryManagerPrintJob, type StorePrintJobView } from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const jobs = ref<StorePrintJobView[]>([])
const loading = ref(true)
const loadingMore = ref(false)
const retryingId = ref('')
const status = ref('')
const page = ref(1)
const hasMore = ref(false)

const filters = [
  { value: '', label: '全部' },
  { value: 'failed', label: '失败' },
  { value: 'printed', label: '已打印' },
  { value: 'pending', label: '排队中' },
]

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const statusLabel = (value: StorePrintJobView['status']) =>
  ({ pending: '排队中', printed: '已打印', failed: '失败' } as Record<string, string>)[value] || value

const formatTime = (value: string | null) => (value ? value.slice(0, 16).replace('T', ' ') : '-')

const load = async (reset = true) => {
  if (!session) return
  if (reset) {
    page.value = 1
    loading.value = jobs.value.length === 0
  }
  try {
    const result = await listManagerPrintJobs(session.token, { status: status.value || undefined, page: page.value, page_size: 20 })
    jobs.value = reset ? result.items : [...jobs.value, ...result.items]
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

const selectStatus = (value: string) => {
  status.value = value
  void load(true)
}

const loadMore = async () => {
  if (loadingMore.value || !hasMore.value) return
  loadingMore.value = true
  page.value += 1
  await load(false)
}

const retry = async (job: StorePrintJobView) => {
  if (!session || retryingId.value) return
  retryingId.value = job.id
  try {
    await retryManagerPrintJob(session.token, job.id)
    toast(job.status === 'failed' ? '已重新发送打印' : '已重打小票')
    await load(true)
  } catch (error) {
    toast(error instanceof Error ? error.message : '重试失败')
  } finally {
    retryingId.value = ''
  }
}

onShow(() => { void load(true) })
onPullDownRefresh(async () => {
  try { await load(true) } finally { uni.stopPullDownRefresh() }
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.head { padding: 4rpx 4rpx 12rpx; }
.head-title { display: block; color: #111827; font-size: 32rpx; font-weight: 700; }
.head-caption { display: block; margin-top: 8rpx; color: #9ca3af; font-size: 22rpx; line-height: 1.5; }
.chips { margin: 12rpx 0 4rpx; white-space: nowrap; }
.chip { display: inline-flex; align-items: center; height: 52rpx; margin-right: 14rpx; padding: 0 24rpx; border-radius: 26rpx; background: #fff; color: #6b7280; font-size: 23rpx; }
.chip.active { background: #08a152; color: #fff; font-weight: 600; }
.empty { padding: 80rpx 0; color: #9ca3af; font-size: 24rpx; text-align: center; }
.card { margin-top: 16rpx; padding: 22rpx 24rpx; border-radius: 20rpx; background: #fff; }
.card-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.no { color: #111827; font-size: 26rpx; font-weight: 600; }
.status { flex: none; padding: 4rpx 14rpx; border-radius: 999rpx; background: #f2f4f3; color: #6b7280; font-size: 20rpx; }
.status.printed { background: #e7f9ef; color: #08a152; }
.status.failed { background: #fef2f2; color: #dc2626; }
.status.pending { background: #eff6ff; color: #2563eb; }
.meta { display: block; margin-top: 8rpx; color: #9ca3af; font-size: 21rpx; }
.error { display: block; margin-top: 10rpx; padding: 12rpx 16rpx; border-radius: 12rpx; background: #fef2f2; color: #b91c1c; font-size: 21rpx; line-height: 1.5; }
.retry { margin-top: 16rpx; border-radius: 14rpx; background: #eff6ff; color: #1d4ed8; border: 1rpx solid #93c5fd; font-size: 24rpx; }
.retry::after { border: 0; }
.retry[disabled] { background: #f3f4f6; color: #9ca3af; border-color: #e5e7eb; }
.more { margin-top: 24rpx; border-radius: 14rpx; background: #fff; color: #4b5563; font-size: 24rpx; }
.more::after { border: 0; }
</style>
