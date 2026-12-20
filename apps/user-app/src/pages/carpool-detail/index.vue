<template>
  <view class="page">
    <CampusArt name="landscape" class="scenery" />
    <view v-if="loading" class="state-card">正在加载行程…</view>
    <view v-else-if="error" class="state-card">
      <text class="state-title">行程加载失败</text>
      <text class="state-copy">{{ error }}</text>
      <button class="state-btn" @click="load">重新加载</button>
    </view>

    <template v-else-if="trip">
      <view class="hero">
        <view class="hero-head">
          <text class="route">{{ trip.origin }} → {{ trip.destination }}</text>
          <text :class="['status-tag', `status-${trip.status}`]">{{ statusLabel(trip.status) }}</text>
        </view>
        <view class="ride-map" :aria-label="`路线示意图：${trip.origin}到${trip.destination}`">
          <CampusArt name="journey" class="route-art" />
          <text class="endpoint origin">{{ trip.origin }}</text>
          <text class="endpoint destination">{{ trip.destination }}</text>
        </view>
        <text class="map-note">示意插画 · 起终点与发车时间以行程信息为准</text>
        <view class="depart"><CampusArt name="date" class="field-art" />{{ formatDateTime(trip.depart_at) }} 出发</view>
        <view class="hero-foot">
          <text class="seats">{{ trip.seats_taken }}/{{ trip.seats_total }} 人 · 余 {{ trip.seats_left }} 座</text>
          <text class="price">{{ trip.price_per_person === null ? '费用面议' : `¥${trip.price_per_person}/人` }}</text>
        </view>
      </view>

      <view class="card">
        <text class="section-title">行程信息</text>
        <view class="info-row"><text class="info-label">发起人</text><text class="info-value">{{ trip.creator.nickname }}</text></view>
        <view class="info-row"><text class="info-label">车型</text><text class="info-value">{{ trip.vehicle_type || '未填写' }}</text></view>
        <view class="info-row"><text class="info-label">集合方式</text><text class="info-value">{{ trip.is_mine || trip.joined_by_me ? trip.contact_note || '与发起人沟通' : '报名后可见' }}</text></view>
        <view v-if="trip.description" class="info-row"><text class="info-label">行程说明</text><text class="info-value">{{ trip.description }}</text></view>
      </view>

      <view class="card">
        <text class="section-title">同行成员（{{ trip.seats_taken }}）</text>
        <template v-if="trip.is_mine || trip.joined_by_me">
          <view v-if="trip.participants && trip.participants.length" class="members">
            <view v-for="member in trip.participants" :key="member.user_id || member.nickname" class="member">
              <view class="avatar">{{ member.nickname.slice(0, 1) }}</view>
              <text class="member-name">{{ member.nickname }}</text>
              <text v-if="member.user_id === trip.creator.id" class="owner-tag">发起人</text>
            </view>
          </view>
          <text v-else class="empty-text">还没有其他同学加入</text>
        </template>
        <text v-else class="empty-text">报名后可查看同行成员</text>
      </view>

      <view class="bottom-space" />
      <view class="action-bar">
        <!-- #ifdef MP-WEIXIN -->
        <button v-if="canCancelTrip" class="action primary" open-type="share">分享行程</button>
        <!-- #endif -->
        <!-- #ifdef H5 -->
        <button v-if="canCancelTrip" class="action primary" @click="copyTripLink">复制行程链接</button>
        <!-- #endif -->
        <button v-if="canCancelTrip" class="action danger" :disabled="acting" @click="cancelTrip">{{ acting ? '处理中…' : '取消行程' }}</button>
        <button v-else-if="canJoin" class="action primary" :disabled="acting" @click="join">{{ acting ? '处理中…' : '立即报名' }}</button>
        <button v-else-if="canLeave" class="action ghost" :disabled="acting" @click="leave">{{ acting ? '处理中…' : '取消报名' }}</button>
        <button v-else class="action disabled" disabled>{{ actionHint }}</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
import { computed, ref } from 'vue'
import { onLoad, onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { cancelCarpoolTrip, getCarpoolTrip, joinCarpoolTrip, leaveCarpoolTrip, type CarpoolTrip, type CarpoolTripStatus } from '@/api/carpool'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const id = ref('')
const trip = ref<CarpoolTrip | null>(null)
const loading = ref(true)
const error = ref('')
const acting = ref(false)

const canCancelTrip = computed(() => !!trip.value && trip.value.is_mine && ['open', 'full'].includes(trip.value.status))
const canJoin = computed(() => !!trip.value && !trip.value.is_mine && !trip.value.joined_by_me && trip.value.status === 'open')
const canLeave = computed(() => !!trip.value && !trip.value.is_mine && trip.value.joined_by_me && ['open', 'full'].includes(trip.value.status))
const actionHint = computed(() => {
  if (!trip.value) return ''
  if (trip.value.status === 'cancelled') return '行程已取消'
  if (trip.value.is_mine) return '你发起的行程'
  if (trip.value.status === 'full') return '座位已满'
  return statusLabel(trip.value.status)
})

function sharePath() {
  return '/pages/carpool-detail/index?id=' + encodeURIComponent(id.value)
}

// #ifdef MP-WEIXIN
onShareAppMessage(() => ({
  title: '校园拼车邀请',
  path: canCancelTrip.value ? sharePath() : '/pages/carpool/index',
  imageUrl: '/static/campus-v2/bike.jpg',
}))
// #endif

// #ifdef H5
function copyTripLink() {
  if (!canCancelTrip.value) return
  uni.setClipboardData({
    data: window.location.origin + window.location.pathname + '#' + sharePath(),
    success() { uni.showToast({ title: '行程链接已复制', icon: 'none' }) },
    fail() { uni.showToast({ title: '复制失败，请手动分享行程', icon: 'none' }) },
  })
}
// #endif

onLoad((options?: Record<string, string | undefined>) => {
  id.value = options?.id ?? ''
})
onShow(() => { if (!acting.value) void load() })

async function load() {
  if (!id.value) {
    error.value = '缺少行程编号'
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  try {
    trip.value = await getCarpoolTrip(id.value, auth.accessToken)
  } catch (err) {
    error.value = err instanceof Error ? err.message : '行程不存在或已下架'
  } finally {
    loading.value = false
  }
}

async function join() {
  if (acting.value || !canJoin.value) return
  if (!auth.isAuthenticated) return navigateToLogin(`/pages/carpool-detail/index?id=${id.value}`)
  acting.value = true
  try {
    trip.value = await joinCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '报名成功', icon: 'success' })
  } catch (err) {
    await load()
    uni.showToast({ title: err instanceof Error ? err.message : '报名失败', icon: 'none' })
  } finally {
    acting.value = false
  }
}

async function leave() {
  if (acting.value || !canLeave.value) return
  acting.value = true
  try {
    trip.value = await leaveCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '已取消报名', icon: 'none' })
  } catch (err) {
    await load()
    uni.showToast({ title: err instanceof Error ? err.message : '操作失败', icon: 'none' })
  } finally {
    acting.value = false
  }
}

async function cancelTrip() {
  if (acting.value) return
  // 取消行程会影响已报名乘客，先二次确认再提交。
  const passengers = Math.max(0, (trip.value?.seats_taken ?? 0) - 1)
  const confirmed = await uni.showModal({
    title: '取消行程',
    content: passengers > 0
      ? `已有 ${passengers} 位乘客报名，取消后行程会下架且无法恢复，乘客将无法继续同行。是否继续？`
      : '取消后行程将下架且无法恢复，是否继续？',
    confirmText: '确认取消',
    confirmColor: '#d64545',
    cancelText: '再想想',
  })
  if (!confirmed.confirm) return
  acting.value = true
  try {
    trip.value = await cancelCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '行程已取消', icon: 'none' })
  } catch (err) {
    await load()
    uni.showToast({ title: err instanceof Error ? err.message : '操作失败', icon: 'none' })
  } finally {
    acting.value = false
  }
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
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 0; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #00b875, #38bdf8); border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 12rpx; box-shadow: 0 18rpx 40rpx rgba(0, 154, 93, 0.22); }
.hero-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.route { font-size: 34rpx; font-weight: 700; }
.depart { font-size: 26rpx; opacity: 0.9; }
.hero-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 8rpx; }
.seats { font-size: 26rpx; background: rgba(255, 255, 255, 0.2); padding: 6rpx 20rpx; border-radius: 999rpx; }
.price { font-size: 30rpx; font-weight: 600; }
.status-tag { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background:#ebf8ed; color:#008554; white-space:nowrap; }
.card { background: #fff; border-radius: 24rpx; padding: 28rpx; margin-top: 22rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; gap: 16rpx; }
.section-title { font-size: 29rpx; font-weight: 600; color: #0f172a; }
.info-row { display: flex; gap: 20rpx; font-size: 26rpx; }
.info-label { width: 130rpx; color: #94a3b8; flex-shrink: 0; }
.info-value { flex: 1; color: #334155; line-height: 1.6; }
.members { display: flex; flex-direction: column; gap: 16rpx; }
.member { display: flex; align-items: center; gap: 16rpx; }
.avatar { width: 60rpx; height: 60rpx; border-radius: 50%; background: #e0e7ff; color: #00b875; display: flex; align-items: center; justify-content: center; font-size: 26rpx; font-weight: 600; }
.member-name { font-size: 27rpx; color: #0f172a; flex: 1; }
.owner-tag { font-size: 22rpx; color: #00b875; background: #dbeafe; border-radius: 999rpx; padding: 4rpx 14rpx; }
.empty-text { font-size: 25rpx; color: #94a3b8; }
.bottom-space { height: 180rpx; }
.action-bar { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 28rpx 40rpx; background: rgba(246, 249, 249, 0.96); }
.action { height: 88rpx; line-height: 88rpx; border-radius: 999rpx; font-size: 29rpx; }
.action.primary { background: #00b875; color: #fff; }
.action.ghost { background: #fff; color: #00b875; border: 1rpx solid #bfdbfe; }
.action.danger { background: #fee2e2; color: #b91c1c; }
.action.disabled { background: #e2e8f0; color: #94a3b8; }
.state-card { margin-top: 120rpx; background: #fff; border-radius: 24rpx; padding: 60rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; color: #64748b; }
.state-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.state-copy { font-size: 25rpx; color: #94a3b8; text-align: center; }
.state-btn { margin-top: 10rpx; background: #00b875; color: #fff; border-radius: 999rpx; font-size: 26rpx; padding: 0 40rpx; height: 72rpx; line-height: 72rpx; }

.page { padding: 0 20rpx calc(100rpx + env(safe-area-inset-bottom)); background: linear-gradient(#d5f8f8,#f8faf4 390rpx,#faf8f5); color: #111c29; }
.scenery { height: 152rpx; margin: 0 -20rpx; }
.card,.event-card,.trip-card,.form-panel,.state-panel { border: 1px solid #fff; border-radius: 28rpx; background: #fffefd; box-shadow: 0 8rpx 20rpx #644a2410; }
.section-title,.event-title,.route-text,.field-label { color: #0c1521; font-weight: 700; }
.field-art { width: 48rpx; height: 48rpx; margin-right: 12rpx; display: inline-block; vertical-align: middle; mix-blend-mode: multiply; }
.submit,.fab,.action.primary { background: linear-gradient(110deg,#00c783,#00ad69); font-weight: 700; font-size: 32rpx; border-radius: 54rpx; }
.input,.picker,.textarea { background: #f6f7f6; border-radius: 18rpx; color: #151e2c; }

.hero { background:#fff; color:#101c28; gap:24rpx; box-shadow:0 6rpx 22rpx #40502b10; }
.hero .route { font-weight:800; font-size:34rpx; overflow-wrap:anywhere; }
.hero .price,.hero .seats { color:#08784d; background:#e6f9ed; border-radius:26rpx; padding:8rpx 20rpx; }
.hero .depart { color:#40515b; }
.info-row { padding:22rpx 0; }
.ride-map { display:flex; align-items:center; justify-content:center; gap:20rpx; border-radius:24rpx; background:linear-gradient(120deg,#e5f8e8,#eaf9fb); color:#137449; font-weight:700; } .ride-car { width:150rpx; height:140rpx; mix-blend-mode:multiply; }

.ride-map { position:relative; height:290rpx; overflow:hidden; }
.route-art { width:100%; height:100%; }
.endpoint { position:absolute; box-sizing:border-box; width:42%; max-height:76rpx; padding:8rpx 12rpx; text-align:center; background:#fffef5; color:#14241e; font-size:22rpx; font-weight:700; line-height:1.4; border-radius:14rpx; overflow:hidden; word-break:break-all; box-shadow:0 4rpx 12rpx #233c271a; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; }
.origin { top:33%; left:2%; }
.destination { top:20%; right:1%; }
.map-note { display:block; margin-top:12rpx; color:#7b8b84; font-size:21rpx; }

</style>