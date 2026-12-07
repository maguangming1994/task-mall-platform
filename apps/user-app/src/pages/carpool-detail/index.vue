<template>
  <view class="page">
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
        <text class="depart">{{ formatDateTime(trip.depart_at) }} 出发</text>
        <view class="hero-foot">
          <text class="seats">{{ trip.seats_taken }}/{{ trip.seats_total }} 人</text>
          <text class="price">{{ trip.price_per_person === null ? '费用面议' : `¥${trip.price_per_person}/人` }}</text>
        </view>
      </view>

      <view class="card">
        <text class="section-title">行程信息</text>
        <view class="info-row"><text class="info-label">发起人</text><text class="info-value">{{ trip.creator.nickname }}</text></view>
        <view class="info-row"><text class="info-label">车型</text><text class="info-value">{{ trip.vehicle_type || '未填写' }}</text></view>
        <view class="info-row"><text class="info-label">集合方式</text><text class="info-value">{{ trip.contact_note || '与发起人沟通' }}</text></view>
        <view v-if="trip.description" class="info-row"><text class="info-label">行程说明</text><text class="info-value">{{ trip.description }}</text></view>
      </view>

      <view class="card">
        <text class="section-title">同行成员（{{ trip.participants?.length ?? trip.seats_taken }}）</text>
        <view v-if="trip.participants && trip.participants.length" class="members">
          <view v-for="member in trip.participants" :key="member.user_id || member.nickname" class="member">
            <view class="avatar">{{ member.nickname.slice(0, 1) }}</view>
            <text class="member-name">{{ member.nickname }}</text>
            <text v-if="member.user_id === trip.creator.id" class="owner-tag">发起人</text>
          </view>
        </view>
        <text v-else class="empty-text">还没有其他同学加入</text>
      </view>

      <view class="bottom-space" />
      <view class="action-bar">
        <button v-if="canCancelTrip" class="action danger" :disabled="acting" @click="cancelTrip">{{ acting ? '处理中…' : '取消行程' }}</button>
        <button v-else-if="canJoin" class="action primary" :disabled="acting" @click="join">{{ acting ? '处理中…' : '立即报名' }}</button>
        <button v-else-if="canLeave" class="action ghost" :disabled="acting" @click="leave">{{ acting ? '处理中…' : '取消报名' }}</button>
        <button v-else class="action disabled" disabled>{{ actionHint }}</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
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
const canLeave = computed(() => !!trip.value && !trip.value.is_mine && trip.value.joined_by_me)
const actionHint = computed(() => {
  if (!trip.value) return ''
  if (trip.value.is_mine) return '你发起的行程'
  if (trip.value.status === 'full') return '座位已满'
  return statusLabel(trip.value.status)
})

onLoad((options?: Record<string, string | undefined>) => {
  id.value = options?.id ?? ''
  void load()
})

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
  if (!auth.isAuthenticated) return navigateToLogin(`/pages/carpool-detail/index?id=${id.value}`)
  acting.value = true
  try {
    trip.value = await joinCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '报名成功', icon: 'success' })
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '报名失败', icon: 'none' })
  } finally {
    acting.value = false
  }
}

async function leave() {
  acting.value = true
  try {
    trip.value = await leaveCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '已取消报名', icon: 'none' })
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '操作失败', icon: 'none' })
  } finally {
    acting.value = false
  }
}

async function cancelTrip() {
  acting.value = true
  try {
    trip.value = await cancelCarpoolTrip(auth.accessToken, id.value)
    uni.showToast({ title: '行程已取消', icon: 'none' })
  } catch (err) {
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
.hero { background: linear-gradient(135deg, #1d4ed8, #38bdf8); border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 12rpx; box-shadow: 0 18rpx 40rpx rgba(29, 78, 216, 0.22); }
.hero-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.route { font-size: 34rpx; font-weight: 700; }
.depart { font-size: 26rpx; opacity: 0.9; }
.hero-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 8rpx; }
.seats { font-size: 26rpx; background: rgba(255, 255, 255, 0.2); padding: 6rpx 20rpx; border-radius: 999rpx; }
.price { font-size: 30rpx; font-weight: 600; }
.status-tag { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background: rgba(255, 255, 255, 0.24); }
.card { background: #fff; border-radius: 24rpx; padding: 28rpx; margin-top: 22rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; gap: 16rpx; }
.section-title { font-size: 29rpx; font-weight: 600; color: #0f172a; }
.info-row { display: flex; gap: 20rpx; font-size: 26rpx; }
.info-label { width: 130rpx; color: #94a3b8; flex-shrink: 0; }
.info-value { flex: 1; color: #334155; line-height: 1.6; }
.members { display: flex; flex-direction: column; gap: 16rpx; }
.member { display: flex; align-items: center; gap: 16rpx; }
.avatar { width: 60rpx; height: 60rpx; border-radius: 50%; background: #e0e7ff; color: #1d4ed8; display: flex; align-items: center; justify-content: center; font-size: 26rpx; font-weight: 600; }
.member-name { font-size: 27rpx; color: #0f172a; flex: 1; }
.owner-tag { font-size: 22rpx; color: #1d4ed8; background: #dbeafe; border-radius: 999rpx; padding: 4rpx 14rpx; }
.empty-text { font-size: 25rpx; color: #94a3b8; }
.bottom-space { height: 180rpx; }
.action-bar { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 28rpx 40rpx; background: rgba(246, 249, 249, 0.96); }
.action { height: 88rpx; line-height: 88rpx; border-radius: 999rpx; font-size: 29rpx; }
.action.primary { background: #1d4ed8; color: #fff; }
.action.ghost { background: #fff; color: #1d4ed8; border: 1rpx solid #bfdbfe; }
.action.danger { background: #fee2e2; color: #b91c1c; }
.action.disabled { background: #e2e8f0; color: #94a3b8; }
.state-card { margin-top: 120rpx; background: #fff; border-radius: 24rpx; padding: 60rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; color: #64748b; }
.state-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.state-copy { font-size: 25rpx; color: #94a3b8; text-align: center; }
.state-btn { margin-top: 10rpx; background: #1d4ed8; color: #fff; border-radius: 999rpx; font-size: 26rpx; padding: 0 40rpx; height: 72rpx; line-height: 72rpx; }
</style>