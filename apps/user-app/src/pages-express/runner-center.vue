<template>
  <view v-if="modules.resolved && !moduleEnabled" class="page">
    <ModulePlaceholder code="module_rider" />
  </view>
  <view v-else class="page pickup-surface">
    <CampusArt class="parcel-scene" name="parcelSky" />
    <template v-if="!loadFailed">
      <view class="profile"><CampusArt name="pack" class="runner-pack" />
        <text class="profile-title">{{ runner ? runner.real_name : '暂未申请跑腿' }}</text>
        <text class="profile-status">{{ runner ? statusText : '通过认证后即可接单赚酬劳' }}</text>
        <text v-if="statusHint" class="profile-hint">{{ statusHint }}</text>
        <view class="profile-actions">
          <button v-if="!runner || runner.status === 'rejected'" class="mini primary" @tap="goApply">申请跑腿</button>
          <button v-else-if="runner.status === 'pending'" class="mini primary" @tap="goApply">查看申请进度</button>
          <button v-else-if="runner.status === 'active'" class="mini primary" @tap="goHall">去接单</button>
          <button v-if="runner?.status === 'suspended'" class="mini ghost" @tap="contactSupport">联系客服</button>
        </view>
      </view>

      <view class="filters">
        <view v-for="item in filters" :key="item.value" class="chip" :class="{ active: status === item.value }" @tap="selectFilter(item.value)">
          {{ item.label }}
        </view>
      </view>
    </template>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="loadFailed" class="empty error-card">
      <text class="empty-title">跑腿信息加载失败</text>
      <text class="empty-desc">{{ loadError || '请检查网络后重试' }}</text>
      <button class="mini primary" @tap="load">重新加载</button>
    </view>
    <view v-else-if="orders.length === 0" class="empty"><CampusArt name="emptyParcel" class="no-orders" />还没有接单记录</view>
    <view v-else class="list">
      <view v-for="order in orders" :key="order.id" class="card">
        <view class="card-top">
          <text class="card-no">{{ order.order_no }}</text>
          <text class="status">{{ expressStatusLabel(order.status) }}</text>
        </view>
        <view class="row"><text class="label">取件</text><text class="value">{{ order.pickup_site }}（{{ order.pickup_code }}）</text></view>
        <view class="row"><text class="label">送达</text><text class="value">{{ order.campus_address_path || order.deliver_building }} {{ order.deliver_address }}</text></view>
        <view class="row"><text class="label">联系</text><text class="value">{{ order.contact_name }} {{ order.contact_phone }}</text></view>
        <view class="card-bottom">
          <text class="reward">￥{{ expressMoney(order.reward_cents) }}</text>
          <view class="ops">
            <button v-if="order.status === 'accepted'" class="mini" :loading="busyId === order.id" @tap="act(order.id, 'pickup')">确认取件</button>
            <button v-else-if="order.status === 'picked_up'" class="mini" :loading="busyId === order.id" @tap="act(order.id, 'deliver')">标记送达</button>
            <text v-else-if="order.status === 'delivered'" class="hint">等待用户确认</text>
            <text v-else-if="order.status === 'completed'" class="hint done">已完成</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  deliverExpressPickupOrder,
  expressMoney,
  expressStatusLabel,
  getExpressPickupRunnerProfile,
  listMyRunnerOrders,
  pickupExpressPickupOrder,
  type ExpressPickupOrder,
  type ExpressPickupRunnerProfile,
} from '@/api/express-pickup'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const runner = ref<ExpressPickupRunnerProfile | null>(null)
const orders = ref<ExpressPickupOrder[]>([])
const loading = ref(false)
const busyId = ref<string | null>(null)
const status = ref('')
const loadFailed = ref(false)
const loadError = ref('')
const filters = [
  { value: '', label: '全部' },
  { value: 'accepted', label: '待取件' },
  { value: 'picked_up', label: '配送中' },
  { value: 'delivered', label: '待确认' },
  { value: 'completed', label: '已完成' },
]

const statusText = computed(() => {
  switch (runner.value?.status) {
    case 'active': return '跑腿资格已启用'
    case 'pending': return '申请审核中'
    case 'rejected': return runner.value.reject_reason || '申请未通过'
    case 'suspended': return '资格已挂起'
    default: return ''
  }
})

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

// 审核中与暂停时补充进度说明，与跑腿大厅保持一致的处理口径。
const statusHint = computed(() => {
  switch (runner.value?.status) {
    case 'pending': return '资料已提交，校区管理员审核通过后即可接单，可先查看申请进度。'
    case 'suspended': return runner.value.reject_reason ? `暂停原因：${runner.value.reject_reason}` : '资格已暂停，请联系客服申请复核。'
    case 'rejected': return runner.value.reject_reason || '可修改资料后重新申请。'
    default: return ''
  }
})

const contactSupport = () => uni.navigateTo({ url: '/pages/support/index?panel=contact' })

const load = async () => {
  if (!auth.accessToken) {
    // 登录后回到我的跑腿页。
    navigateToLogin('/pages-express/runner-center')
    return
  }
  const first = orders.value.length === 0
  loading.value = first
  loadFailed.value = false
  loadError.value = ''
  try {
    const profile = await getExpressPickupRunnerProfile(auth.accessToken)
    runner.value = profile.runner
    const result = await listMyRunnerOrders(auth.accessToken, status.value || undefined)
    orders.value = result.items
  } catch (error) {
    const message = error instanceof Error ? error.message : '加载失败'
    // 首次加载失败展示错误态，避免被误认为“暂未申请”或“没有记录”。
    if (first) { loadFailed.value = true; loadError.value = message }
    else toast(message)
  } finally {
    loading.value = false
  }
}

const selectFilter = (value: string) => {
  status.value = value
  void load()
}

const act = async (id: string, action: 'pickup' | 'deliver') => {
  if (!auth.accessToken) return
  busyId.value = id
  try {
    if (action === 'pickup') await pickupExpressPickupOrder(auth.accessToken, id)
    else await deliverExpressPickupOrder(auth.accessToken, id)
    toast(action === 'pickup' ? '已确认取件' : '已标记送达')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '操作失败')
  } finally {
    busyId.value = null
  }
}

const goApply = () => uni.navigateTo({ url: '/pages-express/runner-apply' })
const goHall = () => uni.navigateTo({ url: '/pages-express/runner-hall' })

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_rider'))

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void load()
})
</script>

<style scoped>
@import './pickup.css';
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.profile { background: linear-gradient(140deg, #111827, #374151); border-radius: 24rpx; padding: 32rpx; color: #fff; }
.profile-title { font-size: 34rpx; font-weight: 700; display: block; }
.profile-status { font-size: 24rpx; opacity: 0.8; margin-top: 8rpx; display: block; }
.profile-actions { margin-top: 20rpx; }
.profile-hint { display: block; margin-top: 10rpx; font-size: 24rpx; line-height: 1.6; color: #3b5845; }
.mini.primary { background: #20a94c; color: #fff; border-radius: 999rpx; font-size: 24rpx; display: inline-block; padding: 0 32rpx; line-height: 64rpx; height: 64rpx; }
.mini.ghost { background: #fff; color: #145a2c; border: 1rpx solid #20a94c; border-radius: 999rpx; font-size: 24rpx; display: inline-block; padding: 0 32rpx; line-height: 62rpx; height: 64rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: #122219; }
.empty-desc { display: block; margin: 12rpx 0 22rpx; font-size: 24rpx; line-height: 1.6; color: #6b7280; }
.error-card .mini { display: inline-block; margin: 0 auto; }
.filters { display: flex; flex-wrap: wrap; gap: 12rpx; margin: 24rpx 0 16rpx; }
.chip { padding: 10rpx 24rpx; border-radius: 999rpx; background: #fff; font-size: 24rpx; color: #4b5563; }
.chip.active { background: #20a94c; color: #fff; }
.empty { padding: 120rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 24rpx; }
.card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12rpx; }
.card-no { font-size: 26rpx; color: #111827; font-weight: 600; }
.status { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background: #ebf9ee; color: #20a94c; }
.row { display: flex; font-size: 24rpx; margin-top: 6rpx; }
.label { width: 72rpx; color: #9ca3af; }
.value { flex: 1; color: #374151; }
.card-bottom { display: flex; justify-content: space-between; align-items: center; margin-top: 16rpx; }
.reward { font-size: 30rpx; color: #ef4444; font-weight: 600; }
.ops { display: flex; align-items: center; }
.mini { background: #20a94c; color: #fff; border-radius: 999rpx; font-size: 24rpx; line-height: 60rpx; height: 60rpx; padding: 0 28rpx; }
.hint { font-size: 22rpx; color: #9ca3af; }
.hint.done { color: #059669; }

.pickup-surface .profile { position:relative; padding:52rpx 286rpx 50rpx 30rpx; background:linear-gradient(125deg,#ecfbef,#caf6d9); color:#112019; }
.runner-pack { position:absolute; width:266rpx; height:268rpx; top:24rpx; right:14rpx; mix-blend-mode:multiply; }
.profile .profile-title { font-size:39rpx; font-weight:800; color:#142519; }
.profile .profile-status { font-size:26rpx; color:#3b5845; opacity:1; }
.no-orders { width:560rpx; height:356rpx; margin:24rpx auto; }
.pickup-surface .empty { font-size:38rpx; font-weight:700; color:#122219; }


.pickup-surface .parcel-scene { height:160rpx; }
.pickup-surface .profile { min-height:316rpx; box-sizing:border-box; padding:54rpx 294rpx 38rpx 30rpx; overflow-wrap:anywhere; }
.profile .mini { margin:0; width:228rpx; line-height:74rpx; height:74rpx; font-size:28rpx; }
.profile .runner-pack { mask-image:radial-gradient(ellipse,#000 56%,transparent 74%); }
.pickup-surface .empty { padding:42rpx 0; }
.no-orders { margin:0 auto 28rpx; mix-blend-mode:multiply; }


.pickup-surface .filters .chip { font-size:26rpx; padding:16rpx 4rpx; }

</style>
