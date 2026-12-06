<template>
  <view class="page">
    <view v-if="loading" class="empty">加载中…</view>
    <template v-else-if="store">
      <view v-if="deliveryMode === 'delivery'" class="card address" @tap="addressPicker = true">
        <template v-if="selectedAddress">
          <view class="address-main">
            <text class="address-name">{{ selectedAddress.recipient_name }} {{ selectedAddress.phone }}</text>
            <text class="address-detail">{{ selectedAddress.province }}{{ selectedAddress.city }}{{ selectedAddress.district }}{{ selectedAddress.detail }}</text>
          </view>
          <text class="arrow">›</text>
        </template>
        <template v-else>
          <text class="address-empty">请选择收货地址 ›</text>
        </template>
      </view>
      <view v-else class="card pickup">
        <text class="pickup-title">到店自提</text>
        <text class="pickup-address">{{ store.address || '门店地址未设置' }}</text>
        <text class="pickup-phone">联系电话：{{ store.contact_phone || store.service_phone || '—' }}</text>
      </view>

      <view class="card modes">
        <view v-if="store.support_delivery" class="mode" :class="{ active: deliveryMode === 'delivery' }" @tap="switchMode('delivery')">
          <text class="mode-title">配送到校</text>
          <text class="mode-sub">约 {{ store.delivery_minutes }} 分钟送达</text>
        </view>
        <view v-if="store.support_pickup" class="mode" :class="{ active: deliveryMode === 'pickup' }" @tap="switchMode('pickup')">
          <text class="mode-title">到店自提</text>
          <text class="mode-sub">免配送费</text>
        </view>
      </view>

      <view class="card">
        <view class="card-title">商品清单</view>
        <view v-for="item in storeItems" :key="item.id" class="line">
          <view class="line-main">
            <text class="line-name">{{ item.product_name }}</text>
            <text class="line-sku">{{ item.sku_name }}<text v-if="item.options_text"> · {{ item.options_text }}</text></text>
          </view>
          <text class="line-quantity">×{{ item.quantity }}</text>
          <text class="line-price">{{ money((item.unit_cash_amount ?? 0) * item.quantity) }}</text>
        </view>
        <view v-if="storeItems.length === 0" class="empty small">该门店购物车为空。</view>
      </view>

      <view class="card">
        <view class="amount-row"><text>商品小计</text><text>{{ money(subtotal) }}</text></view>
        <view class="amount-row"><text>打包费</text><text>{{ money(packingFee) }}</text></view>
        <view class="amount-row"><text>餐盒费</text><text>{{ money(packageFee) }}</text></view>
        <view v-if="deliveryMode === 'delivery'" class="amount-row">
          <text>配送费</text>
          <text>{{ freeShipping ? '已免配送费' : money(deliveryFee) }}</text>
        </view>
        <view class="amount-row total"><text>合计</text><text class="total-value">{{ money(total) }}</text></view>
      </view>

      <view class="card">
        <view class="card-title">{{ cashierCopy.brand_name }}</view>
        <text class="mode-sub">{{ cashierCopy.payment_description }}</text>
        <view class="pay-options">
          <view v-for="option in paymentOptions" :key="option.code" class="pay-option" :class="{ active: paymentMethod === option.code }" @tap="paymentMethod = option.code">{{ option.label }}</view>
        </view>
        <text class="mode-sub">{{ cashierCopy.footer_tip }}</text>
      </view>

      <view class="card">
        <view class="card-title">订单备注</view>
        <textarea v-model="remark" class="remark" maxlength="255" placeholder="口味、餐具或配送要求（选填）" />
      </view>

      <view class="bar">
        <view class="bar-total">
          <text class="bar-label">实付</text>
          <text class="bar-value">{{ money(total) }}</text>
        </view>
        <button class="submit" :disabled="!canSubmit || submitting" :loading="submitting" @tap="submit">提交订单</button>
      </view>

      <view v-if="addressPicker" class="overlay" @tap="addressPicker = false">
        <view class="sheet" @tap.stop>
          <view class="sheet-title">选择收货地址</view>
          <view v-for="address in addresses" :key="address.id" class="address-option" @tap="pickAddress(address)">
            <text class="address-name">{{ address.recipient_name }} {{ address.phone }}</text>
            <text class="address-detail">{{ address.province }}{{ address.city }}{{ address.district }}{{ address.detail }}</text>
          </view>
          <view v-if="addresses.length === 0" class="empty small">暂无收货地址，请先在个人中心添加。</view>
        </view>
      </view>
    </template>
    <view v-else class="empty">门店不存在或已暂停营业。</view>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { listAddresses, type UserAddress } from '@/api/account'
import { getCart, optionSelections, type CartItem } from '@/api/cart'
import { createOrders, previewCheckout, type CashPaymentMethod, type CheckoutInput } from '@/api/orders'
import { getStore, type StoreSummary } from '@/api/stores'
import { paymentErrorMessage, startOrderPayment } from '@/utils/orderPayment'
import { defaultSceneMethod, sceneCashierCopy, scenePaymentOptions } from '@/platform/scenePayment'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const storeId = ref('')
const store = ref<StoreSummary | null>(null)
const storeItems = ref<CartItem[]>([])
const addresses = ref<UserAddress[]>([])
const selectedAddress = ref<UserAddress | null>(null)
const deliveryMode = ref<'delivery' | 'pickup'>('delivery')
const paymentMethod = ref<CashPaymentMethod>('wechat')
const remark = ref('')
const loading = ref(true)
const submitting = ref(false)
const addressPicker = ref(false)
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const paymentOptions = computed(() => scenePaymentOptions('mall_order'))
const cashierCopy = computed(() => sceneCashierCopy())

const subtotal = computed(() => storeItems.value.reduce((sum, item) => sum + (item.unit_cash_amount ?? 0) * item.quantity, 0))
const packingFee = computed(() => storeItems.value.reduce((sum, item) => sum + (item.packing_fee_amount || 0), 0))
const packageFee = computed(() => store.value?.package_fee_amount ?? 0)
const freeShipping = computed(() => {
  if (!store.value) return true
  return store.value.free_shipping_threshold !== null && subtotal.value + packingFee.value + packageFee.value >= store.value.free_shipping_threshold
})
const deliveryFee = computed(() => {
  if (!store.value || deliveryMode.value === 'pickup') return 0
  return freeShipping.value ? 0 : store.value.delivery_fee_amount
})
const total = computed(() => subtotal.value + packingFee.value + packageFee.value + deliveryFee.value)
const canSubmit = computed(() => {
  if (!store.value || storeItems.value.length === 0) return false
  if (store.value.business_status === 'resting') return false
  if (deliveryMode.value === 'delivery') {
    if (!selectedAddress.value) return false
    if (subtotal.value < store.value.min_order_amount) return false
  }
  return true
})

const load = async () => {
  if (!auth.accessToken) { loading.value = false; return }
  // 已有门店信息时返回页面只静默刷新，避免整页闪「加载中」。
  loading.value = !store.value
  await modules.ensureReady()
  paymentMethod.value = defaultSceneMethod('mall_order') || 'wechat'
  try {
    const [storeResult, cart, addressList] = await Promise.all([
      getStore(storeId.value),
      getCart(auth.accessToken),
      listAddresses(auth.accessToken),
    ])
    store.value = storeResult
    deliveryMode.value = storeResult.support_delivery ? 'delivery' : 'pickup'
    storeItems.value = cart.items.filter((item) => item.source === 'store' && item.store?.id === storeId.value && item.valid)
    addresses.value = addressList
    selectedAddress.value = addressList.find((address) => address.is_default) ?? addressList[0] ?? null
  } catch (error) {
    toast(error instanceof Error ? error.message : '结算信息加载失败')
  } finally {
    loading.value = false
  }
}

const switchMode = (mode: 'delivery' | 'pickup') => { deliveryMode.value = mode }
const pickAddress = (address: UserAddress) => { selectedAddress.value = address; addressPicker.value = false }

const submit = async () => {
  if (!auth.accessToken) return
  if (!canSubmit.value || submitting.value) {
    if (deliveryMode.value === 'delivery' && store.value && subtotal.value < store.value.min_order_amount) {
      toast(`未达到起送金额 ${money(store.value.min_order_amount)}`)
    } else if (deliveryMode.value === 'delivery' && !selectedAddress.value) {
      toast('请选择收货地址')
    }
    return
  }
  submitting.value = true
  try {
    const input: CheckoutInput = {
      capability_version: 1,
      items: storeItems.value.map((item) => ({ sku_id: item.sku_id, quantity: item.quantity, purchase_mode: 'cash', attributes: optionSelections(item, 'attribute'), toppings: optionSelections(item, 'topping') })),
      group_options: [{
        fulfillment_type: 'logistics',
        store_mode: deliveryMode.value,
        cash_payment_method: paymentMethod.value,
        ...(deliveryMode.value === 'delivery' && selectedAddress.value ? { address_id: selectedAddress.value.id } : {}),
      }],
      remark: remark.value.trim() || undefined,
    }
    const preview = await previewCheckout(auth.accessToken, input)
    const batch = await createOrders(auth.accessToken, { ...input, preview_token: preview.preview_token }, `${Date.now()}-${Math.random().toString(36).slice(2)}`)
    const orderIds = batch.orders.map((order) => order.id).filter(Boolean)
    const pendingOrder = batch.orders.find((order) => order.status === 'pending_payment')
    if (!pendingOrder) {
      uni.redirectTo({ url: `/pages/payment-result/index?orderIds=${encodeURIComponent(orderIds.join(','))}&status=success&payment=none` })
      return
    }
    try {
      const { payment, redirected } = await startOrderPayment(auth.accessToken, pendingOrder.id)
      if (redirected) return
      const status = payment.status === 'succeeded' ? 'success' : 'pending'
      uni.redirectTo({ url: `/pages/payment-result/index?orderId=${encodeURIComponent(pendingOrder.id)}&paymentId=${encodeURIComponent(payment.id)}&status=${status}` })
    } catch (error) {
      toast(paymentErrorMessage(error))
      uni.redirectTo({ url: `/pages/orders/index?ids=${encodeURIComponent(orderIds.join(','))}` })
    }
  } catch (error) {
    toast(error instanceof Error ? error.message : '提交订单失败')
  } finally {
    submitting.value = false
  }
}

onLoad((query) => {
  storeId.value = String(query?.store_id || '')
  if (!storeId.value) { loading.value = false; return }
  void load()
})
onShow(() => { if (storeId.value && !loading.value) void load() })
</script>

<style scoped>
.page { min-height: 100vh; background: #f4f6f4; padding: 20rpx 24rpx 200rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.empty.small { padding: 50rpx 0; }
.card { background: #fff; border-radius: 20rpx; padding: 24rpx; margin-bottom: 16rpx; }
.address { display: flex; align-items: center; gap: 16rpx; }
.address-main { flex: 1; min-width: 0; }
.address-name { font-size: 28rpx; font-weight: 700; color: #191b1f; }
.address-detail { display: block; margin-top: 6rpx; font-size: 23rpx; color: #6b7280; line-height: 1.5; }
.address-empty { color: #08a152; font-size: 26rpx; }
.arrow { color: #d1d5db; font-size: 34rpx; }
.pickup-title { font-size: 28rpx; font-weight: 700; color: #191b1f; }
.pickup-address { display: block; margin-top: 8rpx; font-size: 23rpx; color: #6b7280; }
.pickup-phone { display: block; margin-top: 4rpx; font-size: 22rpx; color: #9ca3af; }
.modes { display: flex; gap: 16rpx; }
.mode { flex: 1; border: 2rpx solid #e5e7eb; border-radius: 16rpx; padding: 18rpx; }
.mode.active { border-color: #08a152; background: #e7f9ef; }
.mode-title { display: block; font-size: 26rpx; font-weight: 700; color: #191b1f; }
.mode-sub { display: block; margin-top: 4rpx; font-size: 21rpx; color: #9ca3af; }
.card-title { font-size: 27rpx; font-weight: 700; color: #191b1f; margin-bottom: 16rpx; }
.line { display: flex; align-items: center; gap: 16rpx; padding: 14rpx 0; border-bottom: 1rpx solid #f2f4f3; }
.line-main { flex: 1; min-width: 0; }
.line-name { display: block; font-size: 25rpx; color: #191b1f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.line-sku { display: block; margin-top: 4rpx; font-size: 21rpx; color: #9ca3af; }
.line-quantity { font-size: 23rpx; color: #9ca3af; }
.line-price { font-size: 25rpx; color: #191b1f; font-weight: 600; }
.amount-row { display: flex; justify-content: space-between; font-size: 24rpx; color: #4b5563; padding: 8rpx 0; }
.amount-row.total { margin-top: 8rpx; padding-top: 16rpx; border-top: 1rpx solid #f2f4f3; font-size: 27rpx; font-weight: 700; color: #191b1f; }
.total-value { color: #ff2442; font-size: 32rpx; }
.remark { width: 100%; height: 120rpx; font-size: 24rpx; color: #4b5563; }
.pay-options { display: flex; gap: 16rpx; }
.pay-option { flex: 1; text-align: center; padding: 18rpx; border: 2rpx solid #e5e7eb; border-radius: 14rpx; font-size: 25rpx; color: #4b5563; }
.pay-option.active { border-color: #08a152; background: #e7f9ef; color: #08a152; font-weight: 700; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; display: flex; align-items: center; gap: 20rpx; padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom)); background: #fff; box-shadow: 0 -6rpx 22rpx rgba(17, 24, 39, 0.06); }
.bar-total { flex: 1; }
.bar-label { font-size: 22rpx; color: #767c85; }
.bar-value { margin-left: 8rpx; font-size: 34rpx; color: #ff2442; font-weight: 800; }
.submit { flex: none; width: 240rpx; height: 80rpx; margin: 0; border: 0; border-radius: 999rpx; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 28rpx; font-weight: 700; line-height: 80rpx; }
.submit[disabled] { opacity: 0.5; }
.overlay { position: fixed; inset: 0; background: rgba(17, 24, 39, 0.4); display: flex; align-items: flex-end; z-index: 20; }
.sheet { width: 100%; max-height: 70vh; overflow-y: auto; background: #fff; border-radius: 28rpx 28rpx 0 0; padding: 28rpx 24rpx calc(28rpx + env(safe-area-inset-bottom)); }
.sheet-title { font-size: 28rpx; font-weight: 700; color: #191b1f; margin-bottom: 12rpx; }
.address-option { padding: 20rpx 0; border-bottom: 1rpx solid #f2f4f3; }
</style>
