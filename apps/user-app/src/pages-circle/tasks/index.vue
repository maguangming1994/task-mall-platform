<template>
  <CirclePageShell current="tasks">
    <view v-if="customActive && customPage" class="custom-deco">
      <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
    </view>
    <template v-else>
    <CircleSkeleton v-if="loading" :rows="3" :height="170" />

    <view v-else-if="items.length" class="list">
      <view v-for="task in items" :key="task.id" class="task-card" @click="openTask(task.id)">
        <view class="task-icon">
          <CircleIcon class="task-img" name="task-amber" />
        </view>
        <view class="task-main">
          <text class="task-title">{{ task.title || '圈子任务' }}</text>
          <view class="task-tags">
            <text v-if="task.category" class="tag">{{ categoryLabel(String(task.category)) }}</text>
            <text v-if="task.task_type" class="tag ghost">{{ typeLabel(String(task.task_type)) }}</text>
          </view>
        </view>
        <view class="task-side">
          <text class="task-reward">{{ rewardText(task) }}</text>
          <text class="task-more">去完成 ›</text>
        </view>
      </view>
      <view class="load-more" @click="loadMore">
        {{ hasMore ? (loadingMore ? '加载中…' : '加载更多') : '没有更多了' }}
      </view>
    </view>

    <CircleEmpty
      v-else
      icon="task-muted"
      title="圈内暂时没有任务"
      note="新任务发布后会出现在这里，也包括平台面向所有圈子的任务。"
      action="去任务大厅看看"
      @action="goHall"
    />
    </template>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { listCircleTasks, type CircleTaskItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import CircleEmpty from '@/components/circle/CircleEmpty.vue'
import CircleSkeleton from '@/components/circle/CircleSkeleton.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const items = ref<CircleTaskItem[]>([])

const customPage = computed(() => {
  const circle = circleStore.circle
  if (!circle || decorationStore.circleId !== circle.id) return null
  return decorationStore.page('tasks')
})
const customActive = computed(() => Boolean(customPage.value?.sections.some((section) => isDecorationSectionVisible(section))))

const circleLinkOverrides: Record<string, string> = {
  tasks: '/pages-circle/tasks/index',
  community: '/pages-circle/posts/index',
  mall: '/pages-circle/courses/index',
  material: '/pages-circle/materials/index',
}
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const loadingMore = ref(false)

const categoryLabels: Record<string, string> = {
  onboarding: '新人',
  daily: '日常',
  community: '社区',
  commerce: '商业',
  research: '调研',
  campaign: '活动',
  errand: '跑腿',
  study: '学习',
  skill: '技能',
  lost_found: '失物',
  teamup: '组队',
}

const typeLabels: Record<string, string> = {
  one_time: '一次性',
  daily: '每日',
  weekly: '每周',
  monthly: '每月',
  milestone: '里程碑',
  repeatable: '可重复',
}

onShow(() => {
  if (!ensureCircleEntry()) return
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  page.value = 1
  items.value = []
  loading.value = true
  const circle = circleStore.circle
  if (circle) void decorationStore.ensure(circle.id, auth.accessToken || null)
  await load(true)
}

async function load(reset: boolean) {
  const circle = circleStore.circle
  if (!circle) return
  try {
    const result = await listCircleTasks(circle.id, { page: page.value, page_size: 20 }, auth.accessToken || null)
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '任务加载失败', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

async function loadMore() {
  loadingMore.value = true
  page.value += 1
  await load(false)
  if (!hasMore.value) page.value = Math.max(1, page.value - 1)
}

function rewardText(task: CircleTaskItem) {
  const reward = (task.rewards ?? [])[0] as { type?: string; points?: number; balance_amount?: number } | undefined
  if (!reward) return '任务奖励'
  if (reward.type === 'points') return `+${reward.points ?? 0} 积分`
  if (reward.type === 'wallet_balance') return `+¥${(((reward.balance_amount ?? 0) / 100)).toFixed(2)}`
  return '优惠券奖励'
}

function categoryLabel(value: string) {
  return categoryLabels[value] ?? value
}

function typeLabel(value: string) {
  return typeLabels[value] ?? value
}

function openTask(id: string) {
  uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(id)}` })
}

function goHall() {
  uni.navigateTo({ url: '/pages/tasks/index' })
}
</script>

<style scoped>
.custom-deco { padding-bottom: 8rpx; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.task-card { display: flex; align-items: center; gap: 18rpx; padding: 22rpx 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 32rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.task-icon { display: flex; width: 68rpx; height: 68rpx; align-items: center; justify-content: center; flex: none; border-radius: 22rpx; background: #fff6ce; }
.task-img { width: 36rpx; height: 36rpx; }
.task-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 10rpx; }
.task-title { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; color: var(--tm-theme-ink); font-size: 26rpx; font-weight: 700; line-height: 1.45; }
.task-tags { display: flex; flex-wrap: wrap; gap: 8rpx; }
.tag { height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 17rpx; font-weight: 600; line-height: 32rpx; }
.tag.ghost { background: var(--tm-theme-soft); color: var(--tm-theme-ink-3); }
.task-side { display: flex; flex: none; align-items: flex-end; flex-direction: column; gap: 8rpx; }
.task-reward { color: #e56a16; font-size: 25rpx; font-weight: 800; }
.task-more { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.load-more { padding: 24rpx; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
</style>
