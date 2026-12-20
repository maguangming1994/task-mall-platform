<template>
  <view :style="circleSafeArea" class="cu cu-wide">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToCampus">
          <text>‹</text>
          <text>校园版</text>
          <text>›</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="home?.announcement_unread" class="cu-bell-dot" />
          </view>
          <view v-if="circleStore.isManager" class="cu-pill" @click="go('/pages-circle/mine/index')">
            <CircleIcon class="cu-pill-icon" name="settings-ink" />
            <text>圈子管理</text>
          </view>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
        <text class="cu-role">{{ circleStore.roleLabel || '圈成员' }}</text>
        <view class="cu-members" @click="openMembers">
          <view class="cu-faces">
            <view v-for="(m, faceIndex) in (home?.member_preview || []).slice(0, 6)" :key="m.user_id || m.nickname" class="cu-face">
              <CircleFace :src="m.avatar_url" :index="faceIndex" />
            </view>
          </view>
          <text class="cu-members-text">{{ circleStore.circle?.member_count || 0 }} 位成员</text>
          <text class="cu-members-chev">›</text>
        </view>
      </view>

      <view v-if="customActive && customPage" class="custom-deco">
        <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
      </view>

      <template v-else>
        <view class="cu-card task-card">
          <image class="task-art" src="/static/circle-ui/04/clipboard.png" mode="aspectFit" />
          <view class="task-head">
            <text class="cu-h2">圈内任务</text>
            <text class="task-head-note">完成任务获取积分，一起坚持上岸！</text>
          </view>

          <view class="task-item">
            <image class="task-item-art" src="/static/circle-ui/02/cal_checkin.png" mode="aspectFit" />
            <view class="task-item-main">
              <view class="task-item-title-row">
                <text class="task-item-title">学习打卡分享</text>
                <text v-if="checkinStatus && (checkinStatus.reward_points || checkinStatus.daily_reward_claimed)" class="task-item-reward">{{ checkinStatus.daily_reward_claimed && !checkinStatus.reward_points ? '今日积分已领' : `+${checkinStatus.reward_points} 积分` }}</text>
              </view>
              <text class="task-item-note">分享今日学习内容和学习照片，记录备考进度</text>
            </view>
            <view
              class="task-item-btn"
              :class="{ done: checkinStatus?.today_checked }"
              @click="openCheckin"
            >{{ checkinStatus?.today_checked ? '已打卡' : '去完成' }}</view>
          </view>
          <text class="task-item-foot">
            {{ !checkinStatus ? '暂未获取打卡状态，进入查看' : checkinStatus.today_checked ? `今日已打卡，已连续 ${checkinStatus.streak_days} 天` : checkinStatus.daily_reward_claimed ? '今日打卡积分已在其他圈子领取，本圈打卡不再加积分' : checkinStatus.reward_points ? `完成后可获得 ${checkinStatus.reward_points} 积分` : '记录今日学习，分享备考进度' }}
          </text>

          <view v-if="loading" class="task-skeleton">
            <view class="tm-skeleton skel-row" />
            <view class="tm-skeleton skel-row" />
          </view>
          <template v-else-if="items.length">
            <view class="card-divider" />
            <view v-for="task in items" :key="task.id" class="task-row" @click="openTask(task)">
              <view class="task-row-icon">
                <CircleIcon class="task-row-img" name="task-amber" />
              </view>
              <view class="task-row-main">
                <text class="task-row-title">{{ task.title || '圈子任务' }}</text>
                <text class="task-row-note">{{ categoryLabel(String(task.category || '')) }} · {{ typeLabel(String(task.task_type || '')) }}</text>
              </view>
              <text class="task-row-reward">{{ rewardText(task) }}</text>
              <text class="task-row-more">{{ task.my_claim_id && !task.can_claim ? '查看进度' : task.can_claim === false ? '查看详情' : '去完成' }} ›</text>
            </view>
          </template>
        </view>

        <view class="cu-card entry-card" @click="go('/pages-circle/materials/index')">
          <image class="entry-art" src="/static/circle-ui/06/books-stack.png" mode="aspectFit" />
          <view class="entry-main">
            <text class="entry-title">圈内资料</text>
            <text class="entry-note">政治、英语、真题等网盘资料，圈友一起共享</text>
          </view>
          <text class="entry-more">去看看 ›</text>
        </view>

        <view class="cu-card history-card">
          <view class="history-head">
            <text class="history-title">已完成记录</text>
            <text v-if="history.length > 3" class="history-more" @click="expandHistory">
              {{ expanded ? '收起' : '查看全部' }} ›
            </text>
          </view>
          <view v-if="historyLoading" class="history-empty">正在加载打卡记录…</view>
          <view v-else-if="historyError && !history.length" class="history-empty" @click="reload">打卡记录加载失败，点此重试</view>
          <view v-else-if="!history.length" class="history-empty">还没有打卡记录，完成第一次学习打卡吧。</view>
          <view v-for="record in visibleHistory" v-else :key="record.id" class="history-row">
            <view class="history-icon">
              <CircleIcon class="history-icon-img" name="calendar-check-green" />
            </view>
            <view class="history-main">
              <text class="history-row-title">{{ record.content || '学习打卡' }}</text>
              <text class="history-row-note">{{ record.reward_points ? '+' + record.reward_points + ' 积分 · ' : '' }}{{ historySyncLabel(record) }}</text>
              <text class="history-row-note">{{ completedLabel(record.created_at) }}</text>
            </view>
            <view class="history-pill">
              <text class="history-pill-check">✓</text>
              <text>已完成</text>
            </view>
          </view>
          <view v-if="expanded && hasMoreHistory" class="history-empty" @click="loadMoreHistory">
            {{ loadingMore ? '加载中…' : historyError ? '加载失败，点此重试' : '加载更多记录' }}
          </view>
        </view>
      </template>
    </view>
    <CircleTabBar current="tasks" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import {
  getCircleCheckinStatus,
  getCircleHome,
  listCircleCheckins,
  listCircleTasks,
  type CircleCheckinRecord,
  type CircleCheckinStatus,
  type CircleHomeResult,
  type CircleTaskItem,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()

const home = ref<CircleHomeResult | null>(null)
const checkinStatus = ref<CircleCheckinStatus | null>(null)
const history = ref<CircleCheckinRecord[]>([])
const items = ref<CircleTaskItem[]>([])
const loading = ref(true)
const historyLoading = ref(true)
const expanded = ref(false)
const historyError = ref(false)
const hasMoreHistory = ref(false)
const loadingMore = ref(false)
let historyPage = 1
let reloadId = 0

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

const visibleHistory = computed(() => (expanded.value ? history.value : history.value.slice(0, 3)))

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

async function reload() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  const requestId = ++reloadId
  historyLoading.value = true
  loadingMore.value = false
  void decorationStore.ensure(circle.id, auth.accessToken || null)
  const [homeResult, checkinResult, historyResult, taskResult] = await Promise.allSettled([
    getCircleHome(circle.id, auth.accessToken || null),
    getCircleCheckinStatus(circle.id, auth.accessToken || null),
    listCircleCheckins(circle.id, { page: 1, page_size: 30 }, auth.accessToken || null),
    listCircleTasks(circle.id, { page: 1, page_size: 20 }, auth.accessToken || null),
  ])
  if (requestId !== reloadId || circleStore.circle?.id !== circle.id) return
  historyPage = 1
  historyError.value = historyResult.status === 'rejected'
  hasMoreHistory.value = historyResult.status === 'fulfilled' && Boolean(historyResult.value.pagination.has_more)
  if (homeResult.status === 'fulfilled') {
    home.value = homeResult.value
    circleStore.updateMeta({ member_count: homeResult.value.circle.member_count })
  }
  checkinStatus.value = checkinResult.status === 'fulfilled' ? checkinResult.value : null
  history.value = historyResult.status === 'fulfilled' ? historyResult.value.items : []
  items.value = taskResult.status === 'fulfilled' ? taskResult.value.items : []
  historyLoading.value = false
  loading.value = false
}

function historySyncLabel(item: CircleCheckinRecord) {
  if (!item.synced_post_id) return '仅自己可见'
  if (item.synced_post_status === 'published') return '动态已发布'
  if (item.synced_post_status === 'pending_review') return '动态审核中'
  return '动态暂未公开'
}

async function loadMoreHistory() {
  const circle = circleStore.circle
  if (!circle || historyLoading.value || loadingMore.value || !hasMoreHistory.value) return
  const requestId = reloadId
  loadingMore.value = true
  historyError.value = false
  try {
    const result = await listCircleCheckins(circle.id, { page: historyPage + 1, page_size: 30 }, auth.accessToken || null)
    if (requestId !== reloadId || circleStore.circle?.id !== circle.id) return
    const seen = new Set(history.value.map(item => item.id))
    history.value.push(...result.items.filter(item => !seen.has(item.id)))
    historyPage = result.pagination.page
    hasMoreHistory.value = result.pagination.has_more
  } catch {
    if (requestId === reloadId) historyError.value = true
  } finally {
    if (requestId === reloadId) loadingMore.value = false
  }
}

function expandHistory() {
  expanded.value = !expanded.value
}

function completedLabel(value: string | null) {
  if (!value) return '已完成'
  const time = new Date(value.replace(' ', 'T'))
  if (Number.isNaN(time.getTime())) return `完成于 ${value.slice(5, 16)}`
  const hh = String(time.getHours()).padStart(2, '0')
  const mm = String(time.getMinutes()).padStart(2, '0')
  const today = new Date()
  const start = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime()
  const day = new Date(time.getFullYear(), time.getMonth(), time.getDate()).getTime()
  const diff = Math.round((start - day) / 86400000)
  if (diff === 0) return `完成于 今天 ${hh}:${mm}`
  if (diff === 1) return `完成于 昨天 ${hh}:${mm}`
  if (diff === 2) return `完成于 前天 ${hh}:${mm}`
  return `完成于 ${time.getMonth() + 1}月${time.getDate()}日 ${hh}:${mm}`
}

function rewardText(task: CircleTaskItem) {
  const reward = (task.rewards ?? [])[0] as { type?: string; points?: number; balance_amount?: number } | undefined
  if (!reward) return Array.isArray(task.rewards) ? '无奖励' : '查看详情'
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

function openCheckin() {
  uni.navigateTo({ url: '/pages-circle/checkin/index' })
}

function openTask(task: CircleTaskItem) {
  if (task.my_claim_id && !task.can_claim) {
    uni.navigateTo({ url: '/pages/task-claim/index?id=' + encodeURIComponent(task.my_claim_id) })
    return
  }
  uni.navigateTo({ url: '/pages/task-detail/index?from=circle&id=' + encodeURIComponent(task.id) })
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function go(url: string) {
  uni.reLaunch({ url })
}

function backToCampus() {
  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}
</script>

<style scoped>
@import "../circle-ui.css";

.custom-deco { margin-top: 30rpx; padding-bottom: 8rpx; }

.task-card { position: relative; margin-top: 26rpx; padding: 28rpx 26rpx 24rpx; }
.task-art {
  position: absolute;
  top: 6rpx;
  right: 18rpx;
  width: 176rpx;
  height: 164rpx;
  pointer-events: none;
}
.task-head { display: flex; flex-direction: column; gap: 12rpx; padding-top: 6rpx; }
.task-head-note { width: 66%; color: #4a566e; font-size: 26rpx; line-height: 1.4; }

.task-item { display: flex; margin-top: 70rpx; align-items: center; gap: 18rpx; }
.task-item-art { width: 116rpx; height: 88rpx; flex: none; }
.task-item-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.task-item-title-row { display: flex; align-items: baseline; gap: 12rpx; }
.task-item-title { color: #16233b; font-size: 32rpx; font-weight: 800; }
.task-item-reward { color: #f0862c; font-size: 27rpx; font-weight: 800; }
.task-item-note { color: #6c7a94; font-size: 24rpx; line-height: 1.45; }
.task-item-btn {
  display: flex;
  width: 140rpx;
  height: 58rpx;
  align-items: center;
  justify-content: center;
  flex: none;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 10rpx 22rpx rgba(11, 91, 255, .24);
  color: #fff;
  font-size: 26rpx;
  font-weight: 700;
}
.task-item-btn.done { background: #cfe0ff; box-shadow: none; color: #4d76bd; }
.task-item-foot { display: block; margin-top: 36rpx; color: #6c7a94; font-size: 24rpx; text-align: right; }

.task-skeleton { margin-top: 24rpx; }
.skel-row { height: 96rpx; border-radius: 20rpx; }
.skel-row + .skel-row { margin-top: 14rpx; }
.card-divider { height: 2rpx; margin: 24rpx 0 8rpx; background: #eff3fb; }

.task-row { display: flex; padding: 18rpx 0; align-items: center; gap: 16rpx; }
.task-row-icon { display: flex; width: 64rpx; height: 64rpx; align-items: center; justify-content: center; flex: none; border-radius: 20rpx; background: #fff6ce; }
.task-row-img { width: 34rpx; height: 34rpx; }
.task-row-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 6rpx; }
.task-row-title { overflow: hidden; color: #16233b; font-size: 28rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.task-row-note { color: #8b99b0; font-size: 22rpx; }
.task-row-reward { flex: none; color: #e56a16; font-size: 25rpx; font-weight: 800; }
.task-row-more { flex: none; color: #0b5bff; font-size: 23rpx; font-weight: 700; }

.entry-card { display: flex; margin-top: 18rpx; padding: 22rpx 24rpx; align-items: center; gap: 14rpx; }
.entry-card:active { opacity: .88; }
.entry-art { width: 86rpx; height: 82rpx; flex: none; }
.entry-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.entry-title { color: #0d1b3e; font-size: 30rpx; font-weight: 800; }
.entry-note { color: #8b99b0; font-size: 22rpx; }
.entry-more { flex: none; color: #0b5bff; font-size: 24rpx; font-weight: 700; }

.history-card { margin-top: 18rpx; padding: 28rpx 26rpx 20rpx; }
.history-head { display: flex; align-items: center; justify-content: space-between; }
.history-title { color: #0d1b3e; font-size: 34rpx; font-weight: 800; }
.history-more { color: #0b5bff; font-size: 24rpx; font-weight: 700; }
.history-empty { padding: 40rpx 0 30rpx; color: #8b99b0; font-size: 25rpx; text-align: center; }
.history-row {
  display: flex;
  margin-top: 16rpx;
  padding: 20rpx 22rpx;
  align-items: center;
  gap: 16rpx;
  border-radius: 26rpx;
  background: #f7f9fd;
}
.history-icon {
  display: flex;
  width: 64rpx;
  height: 64rpx;
  align-items: center;
  justify-content: center;
  flex: none;
  border-radius: 20rpx;
  background: #e2f7ea;
}
.history-icon-img { width: 38rpx; height: 38rpx; }
.history-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.history-row-title { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; color: #16233b; font-size: 28rpx; font-weight: 700; }
.history-row-note { color: #8b99b0; font-size: 22rpx; }
.history-pill {
  display: inline-flex;
  height: 52rpx;
  padding: 0 18rpx;
  align-items: center;
  gap: 4rpx;
  flex: none;
  border-radius: 999rpx;
  background: #dbf9e7;
  color: #17a35c;
  font-size: 24rpx;
  font-weight: 700;
}
.history-pill-check { font-size: 26rpx; font-weight: 800; }
</style>
