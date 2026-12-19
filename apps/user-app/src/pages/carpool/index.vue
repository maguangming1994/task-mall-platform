<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_carpool" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="life-heading">
      <view class="life-name">校园拼车</view>
      <view class="life-sub">校内出行 · 绿色共享 · 安全便捷</view>
      <CampusArt name="landscape" class="life-sky" />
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
        <CampusArt :name="trip.vehicle_type?.toUpperCase().includes('SUV') ? 'suv' : 'car'" class="ride-icon" />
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
      <image src="/static/mine/svc/service-carpool.svg" mode="aspectFit" style="width:72rpx;height:72rpx;vertical-align:middle;flex:none" />
      <text class="empty-title">暂时没有匹配的行程</text>
      <text class="empty-sub">换个日期或目的地看看，也可以自己发起一趟</text>
    </view>

    <view class="fab" @click="goPublish"><CampusArt name="vehicle" class="publish-icon" />发布拼车</view>
  </template>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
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
.hero { background: linear-gradient(135deg, #00b875, #38bdf8); border-radius: 28rpx; padding: 32rpx; color: #fff; box-shadow: 0 18rpx 40rpx rgba(0, 154, 93, 0.22); }
.hero-head { display: flex; align-items: center; justify-content: space-between; }
.hero-title { font-size: 38rpx; font-weight: 700; }
.hero-badge { background: rgba(255, 255, 255, 0.22); border-radius: 999rpx; padding: 6rpx 20rpx; font-size: 23rpx; }
.hero-sub { display: block; margin-top: 10rpx; font-size: 25rpx; opacity: 0.9; }
.tabs { display: flex; gap: 14rpx; margin: 24rpx 0 18rpx; }
.tab { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 16rpx; background: #fff; color: #64748b; font-size: 26rpx; border: 1rpx solid #e2e8f0; }
.tab.on { background: #00b875; color: #fff; border-color: #00b875; }
.filter-row { display: flex; gap: 16rpx; margin-bottom: 22rpx; }
.search { flex: 1; height: 76rpx; background: #fff; border-radius: 16rpx; padding: 0 24rpx; font-size: 26rpx; border: 1rpx solid #e2e8f0; }
.date-btn { height: 76rpx; line-height: 76rpx; padding: 0 24rpx; background: #fff; border-radius: 16rpx; font-size: 25rpx; color: #334155; border: 1rpx solid #e2e8f0; white-space: nowrap; }
.list { display: flex; flex-direction: column; gap: 20rpx; }
.trip-card { background: #fff; border-radius: 24rpx; padding: 26rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; gap: 14rpx; }
.trip-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.route { display: flex; align-items: center; gap: 10rpx; flex: 1; overflow: hidden; }
.route-text { font-size: 30rpx; font-weight: 600; color: #0f172a; max-width: 220rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.route-arrow { color: #00b875; font-size: 28rpx; }
.status-tag { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; flex-shrink: 0; }
.status-open { background: #dcfce7; color: #15803d; }
.status-full { background: #ffedd5; color: #c2410c; }
.status-closed, .status-cancelled { background: #fee2e2; color: #b91c1c; }
.status-completed { background: #e0e7ff; color: #4338ca; }
.trip-meta-row { display: flex; align-items: center; gap: 8rpx; color: #64748b; font-size: 24rpx; }
.meta-icon { color: #00b875; }
.dot { color: #cbd5e1; }
.trip-foot { display: flex; align-items: center; justify-content: space-between; }
.seats { display: flex; align-items: baseline; gap: 6rpx; }
.seats-now { font-size: 34rpx; font-weight: 700; color: #00b875; }
.seats-total { font-size: 24rpx; color: #94a3b8; }
.seats-left { margin-left: 10rpx; font-size: 22rpx; color: #00b875; background: #ecfdf5; padding: 4rpx 12rpx; border-radius: 999rpx; }
.price { font-size: 28rpx; font-weight: 600; color: #f97316; }
.trip-tags { display: flex; align-items: center; gap: 14rpx; }
.creator { font-size: 24rpx; color: #94a3b8; flex: 1; }
.tag { font-size: 22rpx; padding: 4rpx 14rpx; border-radius: 999rpx; }
.tag-blue { background: #dbeafe; color: #00b875; }
.tag-green { background: #dcfce7; color: #15803d; }
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.skel-card { height: 240rpx; border-radius: 24rpx; }
.empty { background: #fff; border-radius: 24rpx; padding: 80rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.empty-icon { font-size: 60rpx; }
.empty-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.empty-sub { font-size: 25rpx; color: #94a3b8; text-align: center; }
.fab { position: fixed; left: 50%; bottom: 48rpx; transform: translateX(-50%); background: #00b875; color: #fff; font-size: 28rpx; padding: 24rpx 52rpx; border-radius: 999rpx; box-shadow: 0 16rpx 32rpx rgba(0, 154, 93, 0.32); }

.page { padding: 0 20rpx calc(100rpx + env(safe-area-inset-bottom)); background: linear-gradient(#d5f8f8,#f8faf4 390rpx,#faf8f5); color: #111c29; }
.scenery { height: 152rpx; margin: 0 -20rpx; }
.card,.event-card,.trip-card,.form-panel,.state-panel { border: 1px solid #fff; border-radius: 28rpx; background: #fffefd; box-shadow: 0 8rpx 20rpx #644a2410; }
.section-title,.event-title,.route-text,.field-label { color: #0c1521; font-weight: 700; }
.field-art { width: 48rpx; height: 48rpx; margin-right: 12rpx; display: inline-block; vertical-align: middle; mix-blend-mode: multiply; }
.submit,.fab,.action.primary { background: linear-gradient(110deg,#00c783,#00ad69); font-weight: 700; font-size: 32rpx; border-radius: 54rpx; }
.input,.picker,.textarea { background: #f6f7f6; border-radius: 18rpx; color: #151e2c; }

.life-heading { position: relative; height: 312rpx; margin: 0 -20rpx; padding: 48rpx 32rpx 0; box-sizing: border-box; background: linear-gradient(120deg,#dffafb,#eefeff); }
.life-name { font-size: 52rpx; font-weight: 800; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.life-sub { font-size: 24rpx; color: #394b52; margin-top: 6rpx; }
.life-sky { position: absolute; bottom: 0; left: 0; width: 100%; height: 162rpx; mask-image: linear-gradient(transparent,#000 22%); }

.page { padding-bottom: 184rpx; }
.tabs { display:flex; gap:0; padding:8rpx; background:#f1f1ed; border-radius:50rpx; margin:22rpx 0; }
.tab { flex:1; background:transparent; border:0; text-align:center; padding:14rpx 0; font-size:27rpx; font-weight:650; }
.filter-row { flex-direction:column; gap:14rpx; align-items:stretch; }
.search,.date-btn { display:block; flex:none; height:80rpx; padding:0 28rpx; line-height:80rpx; background:#fff; border-radius:38rpx; }
.trip-card { position:relative; padding:28rpx 20rpx 24rpx 158rpx; }
.ride-icon { position:absolute; width:128rpx; height:118rpx; top:34rpx; left:16rpx; }
.trip-head { flex-wrap:wrap; }
.route { flex-wrap:wrap; }
.route-text { font-size:29rpx; overflow-wrap:anywhere; }
.price { background:#e5f9e8; color:#08863c; padding:6rpx 16rpx; border-radius:32rpx; }
.fab { width:90%; padding:0; text-align:center; line-height:100rpx; bottom:calc(30rpx + env(safe-area-inset-bottom)); }


.publish-icon { display:inline-block; vertical-align:middle; width:52rpx; height:52rpx; margin-right:14rpx; filter:grayscale(1) invert(1) brightness(3); mix-blend-mode:screen; }
.page .price { color:#00834d; font-size:30rpx; font-weight:750; }

</style>