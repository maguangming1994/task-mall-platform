<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_carpool" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="hero">
      <view class="hero-head">
        <text class="hero-title">校园拼车</text>
        <text class="hero-badge">同路同行</text>
      </view>
      <text class="hero-sub">发布行程、按时间与路线匹配同学，分摊出行成本</text>
    </view>

    <view class="tabs">
      <text v-for="tab in tabs" :key="tab.value" :class="['tab', { on: scope === tab.value }]" @click="selectScope(tab.value)">{{ tab.label }}</text>
    </view>

    <view class="filter-row">
      <input v-model="destination" class="search" placeholder="搜索目的地，如：高铁站" confirm-type="search" @confirm="load" />
      <picker mode="date" :value="date" @change="onDateChange">
        <view class="date-btn">{{ date || '出发日期' }}</view>
      </picker>
    </view>

    <view v-if="loading" class="skeleton">
      <view v-for="i in 3" :key="i" class="skel-card tm-skeleton" />
    </view>

    <view v-else-if="items.length" class="list">
      <view v-for="trip in items" :key="trip.id" class="trip-card" @click="openDetail(trip.id)">
        <view class="trip-head">
          <view class="route">
            <text class="route-text">{{ trip.origin }}</text>
            <text class="route-arrow">→</text>
            <text class="route-text">{{ trip.destination }}</text>
          </view>
          <text :class="['status-tag', `status-${trip.status}`]">{{ statusLabel(trip.status) }}</text>
        </view>
        <view class="trip-meta-row">
          <text class="meta-icon">◷</text>
          <text class="meta-text">{{ formatDateTime(trip.depart_at) }}</text>
          <text class="dot">·</text>
          <text class="meta-text">{{ trip.vehicle_type || '车型不限' }}</text>
        </view>
        <view class="trip-foot">
          <view class="seats">
            <text class="seats-now">{{ trip.seats_taken }}</text>
            <text class="seats-total">/{{ trip.seats_total }} 人</text>
            <text v-if="trip.seats_left > 0" class="seats-left">余 {{ trip.seats_left }} 座</text>
          </view>
          <text class="price">{{ trip.price_per_person === null ? '费用面议' : `¥${trip.price_per_person}/人` }}</text>
        </view>
        <view class="trip-tags">
          <text class="creator">发起人：{{ trip.creator.nickname }}</text>
          <text v-if="trip.is_mine" class="tag tag-blue">我发起的</text>
          <text v-else-if="trip.joined_by_me" class="tag tag-green">已报名</text>
        </view>
      </view>
    </view>

    <view v-else class="empty">
      <text class="empty-icon">🚗</text>
      <text class="empty-title">暂时没有匹配的行程</text>
      <text class="empty-sub">换个日期或目的地看看，也可以自己发起一趟</text>
    </view>

    <view class="fab" @click="goPublish">＋ 发布拼车</view>
  </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { listCarpoolTrips, type CarpoolTrip, type CarpoolTripStatus } from '@/api/carpool'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_carpool'))
type Scope = '' | 'created' | 'joined'
const scope = ref<Scope>('')
const destination = ref('')
const date = ref('')
const loading = ref(true)
const items = ref<CarpoolTrip[]>([])

const tabs: Array<{ value: Scope; label: string }> = [
  { value: '', label: '全部行程' },
  { value: 'created', label: '我发起的' },
  { value: 'joined', label: '我加入的' },
]

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})
onPullDownRefresh(async () => {
  try {
    await load()
  } finally {
    uni.stopPullDownRefresh()
  }
})

async function load() {
  if (scope.value !== '' && !auth.isAuthenticated) {
    items.value = []
    loading.value = false
    return
  }
  loading.value = true
  try {
    const result = await listCarpoolTrips({
      scope: scope.value || undefined,
      destination: destination.value.trim() || undefined,
      date: date.value || undefined,
    }, auth.accessToken)
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '拼车行程加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function selectScope(value: Scope) {
  if (value !== '' && !auth.isAuthenticated) {
    navigateToLogin('/pages/carpool/index')
    return
  }
  scope.value = value
  void load()
}

function onDateChange(event: { detail: { value: string } }) {
  date.value = event.detail.value
  void load()
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/carpool-detail/index?id=${id}` })
}

function goPublish() {
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages/carpool/index')
    return
  }
  uni.navigateTo({ url: '/pages/carpool-publish/index' })
}

function statusLabel(status: CarpoolTripStatus) {
  return {
    open: '招募中',
    full: '已满员',
    closed: '已关闭',
    cancelled: '已取消',
    completed: '已完成',
  }[status] ?? status
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 160rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #1d4ed8, #38bdf8); border-radius: 28rpx; padding: 32rpx; color: #fff; box-shadow: 0 18rpx 40rpx rgba(29, 78, 216, 0.22); }
.hero-head { display: flex; align-items: center; justify-content: space-between; }
.hero-title { font-size: 38rpx; font-weight: 700; }
.hero-badge { background: rgba(255, 255, 255, 0.22); border-radius: 999rpx; padding: 6rpx 20rpx; font-size: 23rpx; }
.hero-sub { display: block; margin-top: 10rpx; font-size: 25rpx; opacity: 0.9; }
.tabs { display: flex; gap: 14rpx; margin: 24rpx 0 18rpx; }
.tab { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 16rpx; background: #fff; color: #64748b; font-size: 26rpx; border: 1rpx solid #e2e8f0; }
.tab.on { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
.filter-row { display: flex; gap: 16rpx; margin-bottom: 22rpx; }
.search { flex: 1; height: 76rpx; background: #fff; border-radius: 16rpx; padding: 0 24rpx; font-size: 26rpx; border: 1rpx solid #e2e8f0; }
.date-btn { height: 76rpx; line-height: 76rpx; padding: 0 24rpx; background: #fff; border-radius: 16rpx; font-size: 25rpx; color: #334155; border: 1rpx solid #e2e8f0; white-space: nowrap; }
.list { display: flex; flex-direction: column; gap: 20rpx; }
.trip-card { background: #fff; border-radius: 24rpx; padding: 26rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; gap: 14rpx; }
.trip-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.route { display: flex; align-items: center; gap: 10rpx; flex: 1; overflow: hidden; }
.route-text { font-size: 30rpx; font-weight: 600; color: #0f172a; max-width: 220rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.route-arrow { color: #1d4ed8; font-size: 28rpx; }
.status-tag { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; flex-shrink: 0; }
.status-open { background: #dcfce7; color: #15803d; }
.status-full { background: #ffedd5; color: #c2410c; }
.status-closed, .status-cancelled { background: #fee2e2; color: #b91c1c; }
.status-completed { background: #e0e7ff; color: #4338ca; }
.trip-meta-row { display: flex; align-items: center; gap: 8rpx; color: #64748b; font-size: 24rpx; }
.meta-icon { color: #1d4ed8; }
.dot { color: #cbd5e1; }
.trip-foot { display: flex; align-items: center; justify-content: space-between; }
.seats { display: flex; align-items: baseline; gap: 6rpx; }
.seats-now { font-size: 34rpx; font-weight: 700; color: #1d4ed8; }
.seats-total { font-size: 24rpx; color: #94a3b8; }
.seats-left { margin-left: 10rpx; font-size: 22rpx; color: #0f766e; background: #ecfdf5; padding: 4rpx 12rpx; border-radius: 999rpx; }
.price { font-size: 28rpx; font-weight: 600; color: #f97316; }
.trip-tags { display: flex; align-items: center; gap: 14rpx; }
.creator { font-size: 24rpx; color: #94a3b8; flex: 1; }
.tag { font-size: 22rpx; padding: 4rpx 14rpx; border-radius: 999rpx; }
.tag-blue { background: #dbeafe; color: #1d4ed8; }
.tag-green { background: #dcfce7; color: #15803d; }
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.skel-card { height: 240rpx; border-radius: 24rpx; }
.empty { background: #fff; border-radius: 24rpx; padding: 80rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.empty-icon { font-size: 60rpx; }
.empty-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.empty-sub { font-size: 25rpx; color: #94a3b8; text-align: center; }
.fab { position: fixed; left: 50%; bottom: 48rpx; transform: translateX(-50%); background: #1d4ed8; color: #fff; font-size: 28rpx; padding: 24rpx 52rpx; border-radius: 999rpx; box-shadow: 0 16rpx 32rpx rgba(29, 78, 216, 0.32); }
</style>