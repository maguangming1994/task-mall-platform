<template>
  <view class="page">
    <view v-if="campus" class="campus-bar"><text>当前校区</text><text class="campus-name">{{ campus.campus_name }}</text></view>

    <view class="delivery-zone">
      <view class="delivery-heading">
        <view><text class="delivery-title">云喇叭配送</text><text class="delivery-caption">门店配送单支付成功后自动推送给云喇叭骑手</text></view>
        <text v-if="deliveryStatus === 'awaiting_confirmation' && deliveries.length" class="pending-badge">{{ deliveries.length }} 单待确认</text>
      </view>
      <scroll-view scroll-x class="chips delivery-chips">
        <view v-for="item in deliveryFilters" :key="item.value" class="chip" :class="{ active: deliveryStatus === item.value }" @tap="selectDeliveryStatus(item.value)">{{ item.label }}</view>
      </scroll-view>
      <view v-if="deliveryLoading" class="delivery-empty">配送单加载中…</view>
      <view v-else-if="deliveries.length === 0" class="delivery-empty">{{ deliveryStatus === 'awaiting_confirmation' ? '当前没有待确认配送单。' : '暂无对应配送单。' }}</view>
      <view v-else class="delivery-list">
        <view v-for="delivery in deliveries" :key="delivery.id" class="delivery-card">
          <view class="card-top">
            <text class="no">{{ delivery.order_no || delivery.external_order_no }}</text>
            <text class="status" :class="delivery.status">{{ yunlabaDeliveryStatusLabel(delivery.status) }}</text>
          </view>
          <view class="delivery-items">
            <view v-for="(item, index) in delivery.items" :key="item.id || index" class="delivery-item">
              <text>{{ item.name }}<text v-if="item.sku_name"> · {{ item.sku_name }}</text></text><text>×{{ item.quantity }}</text>
            </view>
          </view>
          <text class="delivery-address">{{ delivery.receiver.name || '收货人' }} · {{ delivery.receiver.address || '地址待确认' }}</text>
          <view v-if="delivery.latest_push" class="push-row">
            <text>创建推送：{{ yunlabaPushStatusLabel(delivery.latest_push.status) }}<text v-if="delivery.latest_push.attempts">（{{ delivery.latest_push.attempts }} 次）</text></text>
            <text v-if="delivery.latest_push.next_retry_at">将于 {{ delivery.latest_push.next_retry_at.slice(0, 16).replace('T', ' ') }} 重试</text>
          </view>
          <text v-if="delivery.latest_push?.last_error" class="push-error">{{ delivery.latest_push.last_error }}</text>
          <view v-if="delivery.rider.name" class="rider-row"><text>骑手</text><text>{{ delivery.rider.name }} · {{ delivery.rider.phone || '电话待更新' }}</text></view>
          <button
            v-if="delivery.status === 'awaiting_confirmation'"
            class="confirm"
            :loading="confirmingId === delivery.id"
            :disabled="!session?.canManage || confirmingId !== ''"
            @tap="confirmDelivery(delivery)"
          >{{ session?.canManage ? '补推配送单' : '仅店长可补推' }}</button>
          <button
            v-if="urgeableStatuses.has(delivery.status)"
            class="urge"
            :loading="urgingId === delivery.id"
            :disabled="!session?.canManage || urgingId !== '' || inCooldown(delivery.id)"
            @tap="urge(delivery)"
          >{{ inCooldown(delivery.id) ? '催单冷却中' : '催单' }}</button>
        </view>
      </view>
    </view>

    <view class="order-heading">商城订单</view>
    <scroll-view scroll-x class="chips">
      <view v-for="item in filters" :key="item.value" class="chip" :class="{ active: status === item.value }" @tap="selectStatus(item.value)">{{ item.label }}</view>
      <view class="chip preorder-chip" :class="{ active: preorderOnly }" @tap="togglePreorder">只看预定</view>
    </scroll-view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="orders.length === 0" class="empty">暂无门店订单。</view>
    <view v-else class="list">
      <view v-for="order in orders" :key="order.id" class="card">
        <view class="card-top">
          <text class="no">{{ order.order_no }}</text>
          <text v-if="order.is_preorder" class="preorder-tag">预定 · {{ order.preorder_ready_at?.slice(5, 16).replace('T', ' ') || '营业后处理' }}</text>
          <text class="status" :class="order.fulfillment_stage?.code || order.status">{{ order.status_label || storeOrderStatusLabel(order.status) }}</text>
        </view>
        <text class="time">下单 {{ order.created_at?.slice(0, 16).replace('T', ' ') || '-' }}<text v-if="order.paid_at"> · 支付 {{ order.paid_at.slice(0, 16).replace('T', ' ') }}</text></text>
        <view v-if="order.delivery" class="delivery-row">
          <text>云喇叭 · {{ order.delivery.status_label }}</text>
          <text v-if="order.delivery.rider_name">{{ order.delivery.rider_name }}<text v-if="order.delivery.rider_phone"> · {{ order.delivery.rider_phone }}</text></text>
        </view>
        <view v-if="order.store_fulfillment_mode === 'pickup'" class="pickup-row">
          <text>自提码 <text class="pickup-code">{{ order.pickup_code || '待生成' }}</text></text>
          <text :class="['pickup-state', { done: order.pickup_verified_at }]">{{ order.pickup_verified_at ? '已核销' : '待核销' }}</text>
        </view>
        <button
          v-if="order.store_fulfillment_mode === 'pickup' && !order.pickup_verified_at && order.status === 'pending_fulfillment'"
          class="verify"
          :loading="verifyingId === order.id"
          :disabled="verifyingId !== ''"
          @tap="verifyPickup(order)"
        >自提核销</button>
        <button
          v-if="['pending_fulfillment', 'fulfilled', 'completed', 'partially_refunded'].includes(order.status)"
          class="print"
          :loading="printingId === order.id"
          :disabled="printingId === order.id"
          @tap="printReceipt(order)"
        >打印小票</button>
        <button
          v-if="order.status === 'pending_payment'"
          class="cancel-order"
          :loading="cancellingId === order.id"
          :disabled="cancellingId !== ''"
          @tap="cancelOrder(order)"
        >取消订单</button>
        <view class="items">
          <view v-for="item in order.items" :key="item.id" class="item">
            <view class="item-main">
              <text class="item-name">{{ item.product_name }}</text>
              <text class="item-sku">{{ item.sku_name }}<text v-if="item.sku_description"> · {{ item.sku_description }}</text></text>
            </view>
            <view class="item-right">
              <text class="qty">×{{ item.quantity }}</text>
              <text class="price">{{ money(item.paid_cash_amount || item.unit_cash_amount * item.quantity) }}</text>
              <text v-if="item.refunded_cash_amount" class="refunded">已退 {{ money(item.refunded_cash_amount) }}</text>
            </view>
          </view>
        </view>
        <view v-if="order.package_fee_amount" class="foot">
          <text class="foot-label">餐盒费</text>
          <text>{{ money(order.package_fee_amount) }}</text>
        </view>
        <view v-if="order.packing_fee_amount" class="foot">
          <text class="foot-label">打包费</text>
          <text>{{ money(order.packing_fee_amount) }}</text>
        </view>
        <view class="foot">
          <text class="foot-label">门店商品金额</text>
          <text class="total">{{ money(order.store_gross_amount) }}</text>
        </view>
      </view>
    </view>
    <view v-if="hasMore" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { cancelManagerOrder, listManagerOrders, printManagerOrder, storeOrderStatusLabel, verifyManagerPickup, type StoreCampus, type StoreOrderView } from '@/api/stores'
import {
  confirmManagerYunlabaDelivery,
  listManagerYunlabaDeliveries,
  urgeDelivery,
  yunlabaDeliveryStatusLabel,
  yunlabaPushStatusLabel,
  type YunlabaDeliveryView,
} from '@/api/yunlaba'
import { getSelectedStoreCampus, requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const campus = ref<StoreCampus | null>(null)
const orders = ref<StoreOrderView[]>([])
const loading = ref(false)
const status = ref('')
const preorderOnly = ref(false)
const page = ref(1)
const hasMore = ref(false)
const deliveries = ref<YunlabaDeliveryView[]>([])
const deliveryStatus = ref('awaiting_confirmation')
const deliveryLoading = ref(false)
const confirmingId = ref('')
const urgingId = ref('')
const verifyingId = ref('')
const cancellingId = ref('')
const printingId = ref('')
const urgeCooldownUntil = ref<Record<string, number>>({})
const URGE_COOLDOWN_MS = 300_000
const urgeableStatuses = new Set(['accepted', 'arrived', 'picked_up', 'delivering'])
const inCooldown = (id: string) => (urgeCooldownUntil.value[id] ?? 0) > Date.now()
const deliveryFilters = [
  { value: 'awaiting_confirmation', label: '待确认配送' },
  { value: 'pending', label: '待推送' },
  { value: 'delivering', label: '配送中' },
  { value: '', label: '全部配送' },
]
const filters = [
  { value: '', label: '全部' },
  { value: 'pending_payment', label: '待支付' },
  { value: 'pending_fulfillment', label: '待配送/待取餐' },
  { value: 'completed', label: '已完成' },
  { value: 'cancelled', label: '已取消' },
]

const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`

const load = async (reset = true) => {
  if (!session) return
  if (reset) { page.value = 1 }
  loading.value = orders.value.length === 0
  try {
    const result = await listManagerOrders(session.token, { status: status.value, preorder: preorderOnly.value || undefined, campus_id: campus.value?.campus_id, page: page.value, page_size: 20 })
    orders.value = reset ? result.items : [...orders.value, ...result.items]
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}
const selectStatus = (value: string) => { status.value = value; void load(true) }
const togglePreorder = () => { preorderOnly.value = !preorderOnly.value; void load(true) }
const loadMore = () => { page.value += 1; void load(false) }

const printReceipt = async (order: StoreOrderView) => {
  if (printingId.value || !session) return
  printingId.value = order.id
  try {
    await printManagerOrder(session.token, order.id)
    toast('小票已发送打印')
  } catch (error) {
    toast(error instanceof Error ? error.message : '打印失败')
  } finally {
    printingId.value = ''
  }
}

const cancelOrder = async (order: StoreOrderView) => {
  if (cancellingId.value || !session) return
  const modal = await uni.showModal({
    title: '取消订单',
    content: `确认取消未支付订单 ${order.order_no}？取消后将释放库存占用。`,
    confirmText: '确认取消',
    confirmColor: '#dc2626',
  }).catch(() => null)
  if (!modal?.confirm) return
  cancellingId.value = order.id
  try {
    await cancelManagerOrder(session.token, order.id, '门店取消未支付订单', campus.value?.campus_id)
    toast('订单已取消')
    await load(true)
  } catch (error) {
    toast(error instanceof Error ? error.message : '取消失败')
  } finally {
    cancellingId.value = ''
  }
}

const verifyPickup = async (order: StoreOrderView) => {
  if (verifyingId.value || !session) return
  const modal = await uni.showModal({
    title: '自提核销',
    editable: true,
    placeholderText: '请输入买家出示的 6 位自提码',
    confirmText: '确认核销',
  }).catch(() => null)
  if (!modal?.confirm) return
  const code = String(modal.content || '').trim()
  if (!/^\d{6}$/.test(code)) {
    toast('请输入 6 位数字自提码')
    return
  }
  verifyingId.value = order.id
  try {
    await verifyManagerPickup(session.token, order.id, code, campus.value?.campus_id)
    toast('核销成功')
    await load(true)
  } catch (error) {
    toast(error instanceof Error ? error.message : '核销失败')
  } finally {
    verifyingId.value = ''
  }
}

const loadDeliveries = async () => {
  if (!session) return
  deliveryLoading.value = true
  try {
    const result = await listManagerYunlabaDeliveries(session.token, {
      status: deliveryStatus.value,
      campus_id: campus.value?.campus_id,
      page: 1,
      page_size: 20,
    })
    deliveries.value = result.items
  } catch (error) {
    toast(error instanceof Error ? error.message : '配送单加载失败')
  } finally {
    deliveryLoading.value = false
  }
}
const selectDeliveryStatus = (value: string) => { deliveryStatus.value = value; void loadDeliveries() }
const confirmDelivery = (delivery: YunlabaDeliveryView) => {
  if (!session?.canManage || confirmingId.value) return
  uni.showModal({
    title: '补推云喇叭配送',
    content: `订单 ${delivery.order_no || delivery.external_order_no} 自动推送未成功，确认手动补推给云喇叭骑手？`,
    confirmText: '确认补推',
    success: async result => {
      if (!result.confirm || !session) return
      confirmingId.value = delivery.id
      try {
        await confirmManagerYunlabaDelivery(session.token, delivery.id, `yunlaba-confirm-${delivery.id}-${Date.now()}`)
        toast('已提交补推，等待云喇叭创建订单')
        await loadDeliveries()
      } catch (error) {
        toast(error instanceof Error ? error.message : '补推失败')
      } finally {
        confirmingId.value = ''
      }
    },
  })
}
const urge = async (delivery: YunlabaDeliveryView) => {
  if (!session?.canManage || urgingId.value || inCooldown(delivery.id)) return
  urgingId.value = delivery.id
  try {
    await urgeDelivery(session.token, delivery.id)
    urgeCooldownUntil.value = { ...urgeCooldownUntil.value, [delivery.id]: Date.now() + URGE_COOLDOWN_MS }
    toast('已发起催单，等待骑手处理')
    await loadDeliveries()
  } catch (error) {
    const msg = error instanceof Error ? error.message : '催单失败'
    if (msg.includes('频繁') || msg.includes('稍后再试')) {
      urgeCooldownUntil.value = { ...urgeCooldownUntil.value, [delivery.id]: Date.now() + URGE_COOLDOWN_MS }
    }
    toast(msg)
  } finally {
    urgingId.value = ''
  }
}

onShow(() => {
  if (session) campus.value = getSelectedStoreCampus(session.storeId)
  void load(true)
  void loadDeliveries()
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.campus-bar { display: flex; gap: 12rpx; margin-bottom: 16rpx; padding: 0 4rpx; font-size: 22rpx; color: #6b7280; }
.campus-name { color: #078653; font-weight: 600; }
.delivery-zone { padding: 22rpx; border-radius: 22rpx; background: #eef3fa; }
.delivery-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 16rpx; }
.delivery-title { display: block; color: #173f73; font-size: 29rpx; font-weight: 700; }
.delivery-caption { display: block; margin-top: 5rpx; color: #718096; font-size: 20rpx; }
.pending-badge { flex-shrink: 0; padding: 6rpx 12rpx; border-radius: 999rpx; background: #173f73; color: #fff; font-size: 19rpx; }
.delivery-chips { margin: 18rpx 0 4rpx; }
.delivery-empty { padding: 32rpx 0 22rpx; text-align: center; color: #8a96a8; font-size: 23rpx; }
.delivery-list { margin-top: 12rpx; }
.delivery-card { padding: 20rpx; margin-top: 14rpx; border-radius: 18rpx; background: #fff; }
.delivery-card .status.awaiting_confirmation { background: #fff4df; color: #9b6114; }
.delivery-card .status.delivering, .delivery-card .status.accepted { background: #e7f2ff; color: #245d94; }
.delivery-card .status.delivered { background: #e5f6ed; color: #217a4b; }
.delivery-items { margin-top: 16rpx; padding: 12rpx 0; border-top: 1rpx solid #f0f3f7; border-bottom: 1rpx solid #f0f3f7; }
.delivery-item { display: flex; justify-content: space-between; gap: 16rpx; padding: 5rpx 0; color: #34445c; font-size: 23rpx; }
.delivery-address { display: block; margin-top: 12rpx; color: #718096; font-size: 21rpx; line-height: 1.55; }
.push-row, .rider-row { display: flex; justify-content: space-between; gap: 16rpx; margin-top: 12rpx; color: #7b899b; font-size: 20rpx; }
.push-row text:last-child, .rider-row text:last-child { text-align: right; }
.push-error { display: block; margin-top: 10rpx; color: #b25b33; font-size: 20rpx; line-height: 1.5; }
.confirm { margin-top: 18rpx; border-radius: 14rpx; background: #173f73; color: #fff; font-size: 24rpx; }
.confirm::after { border: 0; }
.confirm[disabled] { background: #c5cfda; color: #f4f6f8; }
.urge { margin-top: 12rpx; border-radius: 14rpx; background: #fff; color: #078653; border: 1rpx solid #078653; font-size: 24rpx; }
.urge::after { border: 0; }
.urge[disabled] { background: #f3f4f6; color: #9ca3af; border-color: #e5e7eb; }
.order-heading { margin: 28rpx 4rpx 16rpx; color: #374151; font-size: 28rpx; font-weight: 650; }
.chips { white-space: nowrap; }
.chip { display: inline-block; padding: 10rpx 26rpx; border-radius: 999rpx; background: #fff; color: #6b7280; font-size: 24rpx; margin-right: 12rpx; }
.chip.active { background: #078653; color: #fff; }
.preorder-chip { margin-left: 8rpx; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { margin-top: 16rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 22rpx; margin-bottom: 16rpx; }
.card-top { display: flex; justify-content: space-between; align-items: center; }
.no { font-size: 24rpx; color: #374151; font-weight: 600; }
.status { font-size: 20rpx; padding: 4rpx 12rpx; border-radius: 999rpx; background: #e5f8ec; color: #078653; }
.preorder-tag { font-size: 20rpx; padding: 4rpx 12rpx; border-radius: 999rpx; background: #fff7e6; color: #ad6800; }
.status.completed { background: #ecfdf5; color: #059669; }
.status.cancelled { background: #f3f4f6; color: #9ca3af; }
.status.ready { background: #fff7e6; color: #ad6800; }
.status.accepted, .status.arrived, .status.picked_up, .status.delivering { background: #e7f2ff; color: #245d94; }
.status.delivered { background: #ecfdf5; color: #059669; }
.status.delivery_cancelled, .status.delivery_refunded { background: #f3f4f6; color: #9ca3af; }
.status.delivery_exception, .status.delivery_timeout { background: #fef2f2; color: #b91c1c; }
.delivery-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; margin-top: 10rpx; padding: 10rpx 16rpx; border-radius: 12rpx; background: #eef3fa; color: #245d94; font-size: 21rpx; }
.time { display: block; margin-top: 8rpx; font-size: 20rpx; color: #9ca3af; }
.pickup-row { display: flex; align-items: center; justify-content: space-between; margin-top: 14rpx; padding: 12rpx 16rpx; border-radius: 14rpx; background: #f3f7ff; font-size: 22rpx; color: #475569; }
.pickup-code { font-size: 28rpx; font-weight: 700; letter-spacing: 4rpx; color: #1d4ed8; }
.pickup-state { color: #b45309; }
.pickup-state.done { color: #059669; }
.verify { margin-top: 14rpx; border-radius: 14rpx; background: #1d4ed8; color: #fff; font-size: 24rpx; }
.verify::after { border: 0; }
.verify[disabled] { background: #c5cfda; color: #f4f6f8; }
.print { margin-top: 12rpx; border-radius: 14rpx; background: #fff; color: #1d4ed8; border: 1rpx solid #93c5fd; font-size: 24rpx; }
.print::after { border: 0; }
.print[disabled] { background: #f3f4f6; color: #9ca3af; border-color: #e5e7eb; }
.cancel-order { margin-top: 12rpx; border-radius: 14rpx; background: #fff; color: #dc2626; border: 1rpx solid #fca5a5; font-size: 24rpx; }
.cancel-order::after { border: 0; }
.cancel-order[disabled] { background: #f3f4f6; color: #9ca3af; border-color: #e5e7eb; }
.items { margin-top: 16rpx; border-top: 1rpx solid #f3f4f6; }
.item { display: flex; justify-content: space-between; gap: 16rpx; padding: 16rpx 0; border-bottom: 1rpx solid #f9fafb; }
.item:last-child { border-bottom: none; }
.item-main { flex: 1; min-width: 0; }
.item-name { display: block; font-size: 26rpx; color: #111827; }
.item-sku { display: block; margin-top: 4rpx; font-size: 20rpx; color: #9ca3af; }
.item-right { text-align: right; }
.qty { display: block; font-size: 22rpx; color: #6b7280; }
.price { display: block; margin-top: 4rpx; font-size: 24rpx; color: #111827; }
.refunded { display: block; font-size: 18rpx; color: #dc2626; }
.foot { display: flex; justify-content: space-between; align-items: center; margin-top: 16rpx; padding-top: 16rpx; border-top: 1rpx solid #f3f4f6; }
.foot-label { font-size: 22rpx; color: #6b7280; }
.total { font-size: 30rpx; font-weight: 700; color: #111827; }
.more { text-align: center; color: #078653; font-size: 24rpx; padding: 20rpx; }
</style>
