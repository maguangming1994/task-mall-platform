<template>
  <view v-if="modules.resolved && !moduleEnabled" class="page">
    <ModulePlaceholder code="module_express_pickup" />
  </view>
  <view v-else class="page pickup-surface">
    <CampusArt class="parcel-scene" name="parcelSky" />
    <view class="actions">
      <view class="action" @tap="goCreate">
        <CampusArt class="parcel-entry" name="dispatch" />
        <text class="action-title">发布代取</text>
      </view>
      <view class="action" @tap="goHall">
        <CampusArt class="parcel-entry" name="running" />
        <text class="action-title">跑腿大厅</text>
      </view>
      <view class="action" @tap="goRunner">
        <CampusArt class="parcel-entry" name="runner" />
        <text class="action-title">我的跑腿</text>
      </view>
    </view>

    <view class="filters">
      <view v-for="item in filters" :key="item.value" class="chip" :class="{ active: status === item.value }" @tap="selectFilter(item.value)">
        {{ item.label }}
      </view>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="orders.length === 0" class="empty">还没有代取需求，点上方「发布代取」试试。</view>
    <view v-else class="list">
      <view v-for="order in orders" :key="order.id" class="card" @tap="openDetail(order.id)">
        <view class="card-top">
          <text class="card-no">订单编号：{{ order.order_no }}</text>
          <text class="status" :class="order.status">{{ expressStatusLabel(order.status) }}</text>
        </view>
        <view class="order-route">
          <ParcelRoute :order="order" />
          <CampusArt class="order-picture" :name="order.status === 'pending_accept' ? 'station' : 'package'" />
        </view>
        <view class="card-bottom">
          <text class="reward">￥{{ expressMoney(order.total_cents) }}</text>
          <text class="time" v-if="order.completed_at || order.delivered_at || order.created_at">{{ order.completed_at ? '完成时间' : order.delivered_at ? '送达时间' : '发布时间' }}：{{ (order.completed_at || order.delivered_at || order.created_at || '').slice(0,16).replace('T',' ') }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import ParcelRoute from './ParcelRoute.vue'
import CampusArt from '@/components/CampusArt.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  expressMoney,
  expressStatusLabel,
  listMyExpressPickupOrders,
  type ExpressPickupOrder,
} from '@/api/express-pickup'
import { useAuthStore } from '@/stores/auth'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_express_pickup'))
const orders = ref<ExpressPickupOrder[]>([])
const loading = ref(false)
const status = ref('')
const filters = [
  { value: '', label: '全部' },
  { value: 'pending_payment', label: '待支付' },
  { value: 'pending_accept', label: '待接单' },
  { value: 'in_progress', label: '进行中' },
  { value: 'delivered', label: '待确认' },
  { value: 'completed', label: '已完成' },
]

const load = async () => {
  if (!auth.accessToken) return
  loading.value = orders.value.length === 0
  try {
    const result = await listMyExpressPickupOrders(auth.accessToken, status.value || undefined)
    orders.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

const selectFilter = (value: string) => {
  status.value = value
  void load()
}

const requireLogin = () => {
  if (auth.accessToken) return true
  uni.navigateTo({ url: '/pages/login/index' })
  return false
}

const goCreate = () => { if (requireLogin()) uni.navigateTo({ url: '/pages-express/create' }) }
const goHall = () => { if (requireLogin()) uni.navigateTo({ url: '/pages-express/runner-hall' }) }
const goRunner = () => { if (requireLogin()) uni.navigateTo({ url: '/pages-express/runner-center' }) }
const openDetail = (id: string) => uni.navigateTo({ url: `/pages-express/detail?id=${id}` })

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (auth.accessToken) void load()
})
</script>

<style scoped>
@import './pickup.css';
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.actions { display: flex; gap: 16rpx; }
.action { flex: 1; background: #fff; border-radius: 20rpx; padding: 24rpx 16rpx; display: flex; flex-direction: column; align-items: center; box-shadow: 0 4rpx 16rpx rgba(17, 24, 39, 0.04); }
.action.primary { background: linear-gradient(140deg, #20a94c, #37be64); }
.action-icon { font-size: 40rpx; color: #20a94c; }
.action.primary .action-icon, .action.primary .action-title, .action.primary .action-desc { color: #fff; }
.action-title { margin-top: 8rpx; font-size: 28rpx; font-weight: 600; color: #111827; }
.action-desc { margin-top: 4rpx; font-size: 22rpx; color: #6b7280; }
.filters { display: flex; flex-wrap: wrap; gap: 12rpx; margin: 24rpx 0 16rpx; }
.chip { padding: 10rpx 24rpx; border-radius: 999rpx; background: #fff; font-size: 24rpx; color: #4b5563; }
.chip.active { background: #20a94c; color: #fff; }
.empty { padding: 120rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 24rpx; }
.card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12rpx; }
.card-no { font-size: 26rpx; color: #111827; font-weight: 600; }
.status { font-size: 22rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background: #ebf9ee; color: #20a94c; }
.status.cancelled { background: #f3f4f6; color: #9ca3af; }
.status.completed { background: #ecfdf5; color: #059669; }
.row { display: flex; font-size: 24rpx; margin-top: 6rpx; }
.label { width: 72rpx; color: #9ca3af; }
.value { flex: 1; color: #374151; }
.card-bottom { display: flex; justify-content: space-between; align-items: center; margin-top: 16rpx; }
.reward { font-size: 30rpx; color: #ef4444; font-weight: 600; }
.time { font-size: 22rpx; color: #9ca3af; }

.pickup-surface .actions { display:flex; gap:14rpx; background:#fff; border-radius:32rpx; padding:16rpx; }
.pickup-surface .action { min-width:0; padding:18rpx 4rpx; border-radius:24rpx; background:linear-gradient(#fff,#e9faef); box-shadow:0 6rpx 16rpx #21533215; }
.parcel-entry { width:164rpx; height:136rpx; mix-blend-mode:multiply; }
.pickup-surface .action-title { font-size:30rpx; font-weight:750; }
.order-picture { width:144rpx; height:110rpx; mix-blend-mode:multiply; }
.pickup-surface .card .row { padding-right:148rpx; }
.pickup-surface .card-bottom { flex-direction:row-reverse; padding-top:18rpx; border-top:1px solid #eff2ed; }
.pickup-surface .reward { color:#098236; font-weight:800; font-size:34rpx; }

.pickup-surface .card { min-height:220rpx; }
.pickup-surface .card .value { min-width:0; }

.order-route { display:flex; align-items:center; gap:14rpx; }
.pickup-surface .action { padding:26rpx 0; }
.pickup-surface .card-top { gap:10rpx; }
.status { flex:none; font-weight:700; }
.pickup-surface .time { font-size:23rpx; color:#5a665e; }
.pickup-surface .card-bottom { margin-top:10rpx; padding-top:10rpx; }


.parcel-entry { border-radius:24rpx; mask-image:radial-gradient(ellipse,#000 55%,transparent 74%); }
.pickup-surface .card-no { min-width:0; }

</style>
