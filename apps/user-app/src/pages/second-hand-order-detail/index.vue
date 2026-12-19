<template>
  <view class="sh-page sh-page--tall sh-order-detail">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 200rpx; border-radius: 28rpx;" />
      <view class="sh-skeleton-bar" style="height: 180rpx;" />
      <view class="sh-skeleton-bar" style="height: 320rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view class="sh-nav" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">闲置订单详情</text>
      </view>

      <view v-if="order" class="sh-sheet">
        <view class="od-status">
          <text class="od-status-title">{{ statusText }}</text>
          <text class="od-status-sub">{{ statusSub }}</text>
          <image class="od-clock" src="/static/market-ui/order-clock.png" />
        </view>

        <view class="od-card od-item" @click="openItem">
          <view class="od-item-cover"><MarketPhoto :src="order.cover_url || order.cover" /></view>
          <view class="od-item-main">
            <text class="od-item-title">{{ order.title }}</text>
            <text class="od-item-cond">成色：{{ order.item_condition_label || '—' }}</text>
            <view class="od-item-foot">
              <text class="od-item-price">¥{{ order.price }}</text>
              <text class="od-item-qty">×1</text>
            </view>
          </view>
        </view>

        <view v-if="order.counterparty" class="od-card od-party">
          <image v-if="order.counterparty.avatar" class="od-avatar" :src="resolveCover(order.counterparty.avatar)" mode="aspectFill" />
          <view v-else class="od-avatar od-avatar--ph"><text>{{ (order.counterparty.nickname || '校园用户').slice(0, 1) }}</text></view>
          <text class="od-party-name">{{ order.counterparty.nickname || '校园用户' }}</text>
          <view class="od-contact" @click.stop="goChat">
            <image class="od-contact-icon" src="/static/icons/market/chat-brand.png" />
            <text>联系{{ order.role === 'buyer' ? '卖家' : '买家' }}</text>
          </view>
        </view>

        <view class="od-card od-info">
          <view class="od-row">
            <text class="od-k">交易方式</text>
            <text class="od-v">{{ tradeTypeText }}</text>
          </view>
          <view class="od-row" @click="openLocation">
            <text class="od-k">交易地点</text>
            <view class="od-v">
              <text>{{ locationText }}</text>
              <image class="od-chevron" src="/static/icons/market/chevron-right.png" />
            </view>
          </view>
          <view class="od-row">
            <text class="od-k">下单时间</text>
            <text class="od-v">{{ formatDay(order.created_at) }}</text>
          </view>
          <view v-if="order.logistics_company" class="od-row">
            <text class="od-k">物流公司</text>
            <text class="od-v">{{ order.logistics_company }}</text>
          </view>
          <view v-if="order.tracking_no" class="od-row">
            <text class="od-k">运单号</text>
            <text class="od-v">{{ order.tracking_no }}</text>
          </view>
          <view v-if="order.buyer_message" class="od-row">
            <text class="od-k">买家留言</text>
            <text class="od-v">{{ order.buyer_message }}</text>
          </view>
        </view>

        <view class="od-card od-amount">
          <view class="od-row">
            <text class="od-k">商品金额</text>
            <text class="od-v">¥{{ order.price }}</text>
          </view>
          <view class="od-row">
            <text class="od-k">运费</text>
            <text class="od-v">{{ order.shipping_fee > 0 ? `¥${order.shipping_fee}` : '¥0' }}</text>
          </view>
          <view class="od-row od-amount-total">
            <text class="od-k">应付合计</text>
            <text class="od-v">¥{{ order.total_amount }}</text>
          </view>
        </view>

        <view class="od-safe">
          <image class="od-safe-icon" src="/static/icons/market/shield-check-safe.png" />
          <text class="od-safe-text"><text class="od-safe-title">安全提醒</text>请通过平台付款，面交时当面验货。</text>
        </view>

        <view class="od-bottom-space" />
      </view>

      <view v-if="order" class="od-actionbar">
        <template v-if="canPay">
          <view v-if="canCancel" class="od-btn od-btn--ghost" @click="cancel">取消订单</view>
          <view class="od-btn od-btn--primary" @click="pay">立即付款 ¥{{ order.total_amount }}</view>
        </template>
        <template v-else>
          <view class="od-btn od-btn--support" @click="contactSupport">客服</view>
          <view v-if="canCancel" class="od-btn od-btn--ghost" @click="cancel">取消订单</view>
          <view v-if="canRefund" class="od-btn od-btn--ghost" @click="goRefund">申请退款</view>
          <view v-else-if="showRefundEntry" class="od-btn od-btn--ghost" @click="goRefund">退款/售后</view>
          <view v-if="canShip" class="od-btn od-btn--primary" @click="goShip">{{ order.trade_type === 'meetup' ? '确认交付' : '发货' }}</view>
          <view v-if="canComplete" class="od-btn od-btn--primary" @click="complete">确认收货</view>
          <view v-if="canRate" class="od-btn od-btn--primary" @click="goRate">评价</view>
        </template>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useMarketNav } from '@/utils/useMarketNav'
import {
  getSecondHandOrder, paySecondHandOrder,
  completeSecondHandOrder, cancelSecondHandOrder, type SecondHandOrder, type SecondHandPaymentMethod,
} from '@/api/second-hand'
import type { Payment } from '@/api/orders'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { chooseScenePayment } from '@/platform/scenePayment'
import { ensureChatConversation } from '@/api/chat'
import { resolveApiAssetUrl } from '@/api/http'
import { formatDate, formatDateTime } from '@/utils/dateTime'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))

const auth = useAuthStore()
const { navStyle } = useMarketNav()
const order = ref<SecondHandOrder | null>(null)
const orderId = ref('')

const statusMap: Record<string, { text: string; sub: string }> = {
  pending_payment: { text: '等待付款', sub: '平台托管支付，保障交易安全' },
  paid: { text: '待发货', sub: '等待卖家发货' },
  shipped: { text: '待收货', sub: '卖家已发货，请确认收货' },
  completed: { text: '已完成', sub: '交易已完成' },
  cancelled: { text: '已取消', sub: '订单已取消' },
  refunded: { text: '已退款', sub: '退款已退回平台钱包' },
}

const meetupPending = computed(() => order.value?.trade_type === 'meetup' && order.value.status === 'paid')
const statusText = computed(() => meetupPending.value ? '待交付' : statusMap[order.value?.status || '']?.text || order.value?.status)
const statusSub = computed(() => meetupPending.value ? '请双方当面验货后确认交付和收货' : statusMap[order.value?.status || '']?.sub || '')
const tradeTypeText = computed(() => ({ meetup: '校内面交', mail: '邮寄', both: '面交/邮寄均可' }[order.value?.trade_type || ''] || order.value?.trade_type))
const locationText = computed(() => {
  const o = order.value
  if (!o) return ''
  if (o.trade_type === 'mail' && !o.location) return '邮寄配送'
  return o.location || o.campus_name || '校内面交'
})

const canPay = computed(() => order.value?.role === 'buyer' && order.value?.status === 'pending_payment')
const canShip = computed(() => order.value?.role === 'seller' && order.value?.status === 'paid')
const canComplete = computed(() => order.value?.role === 'buyer' && (order.value?.trade_type === 'mail'
  ? order.value?.status === 'shipped'
  : ['paid', 'shipped'].includes(order.value?.status || '')))
const canCancel = computed(() => ['pending_payment', 'paid'].includes(order.value?.status || ''))
const canRefund = computed(() => order.value?.role === 'buyer' && ['paid', 'shipped'].includes(order.value?.status || '') && !order.value?.has_refund)
const showRefundEntry = computed(() => order.value?.has_refund === true)
const canRate = computed(() => order.value?.status === 'completed' && !order.value?.has_rated)

function contactSupport() { uni.navigateTo({ url: '/pages/support/index' }) }

function resolveCover(id: string | null) { return resolveApiAssetUrl(id) }
function formatTime(s: string | null) { return formatDateTime(s, '') }
function formatDay(s: string | null) { return formatDate(s, '') }

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand-orders/index' }) })
}

onLoad((q) => { orderId.value = q?.id || '' })
onShow(load)

async function load() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.accessToken || !orderId.value) return
  try { order.value = await getSecondHandOrder(auth.accessToken, orderId.value) } catch { uni.showToast({ title: '加载失败', icon: 'none' }) }
}

function openItem() { if (order.value?.item_id) uni.navigateTo({ url: `/pages/second-hand-detail/index?id=${order.value.item_id}` }) }

function openLocation() {
  if (!order.value) return
  const text = [order.value.location, order.value.campus_name].filter(Boolean).join(' · ') || locationText.value
  uni.showModal({ title: '交易地点', content: text, showCancel: false, confirmText: '知道了' })
}

async function goChat() {
  if (!order.value?.counterparty?.id) return
  try {
    const conv = await ensureChatConversation(auth.accessToken, { user_id: order.value.counterparty.id, item_id: order.value.item_id || undefined, order_id: order.value.id })
    uni.navigateTo({ url: `/pages/chat-detail/index?id=${conv.id}` })
  } catch { uni.showToast({ title: '发起聊天失败', icon: 'none' }) }
}

async function pay() {
  if (!order.value) return
  const method = await chooseScenePayment('second_hand_order')
  if (!method) return
  await doPay(method)
}

async function doPay(method: SecondHandPaymentMethod) {
  if (!order.value) return
  try {
    uni.showLoading({ title: '支付中' })
    const result = await paySecondHandOrder(
      auth.accessToken,
      order.value.id,
      method,
      `sh-pay-${order.value.id}-${Date.now()}`,
    )
    uni.hideLoading()
    if ('payment' in result) {
      order.value = result.order
      await invokePayment(result.payment)
      await refreshUntilPaid()
    } else {
      order.value = result
      uni.showToast({ title: '支付成功', icon: 'success' })
    }
  } catch (e: any) { uni.showToast({ title: e.message || '支付失败', icon: 'none' }) } finally { uni.hideLoading() }
}

async function invokePayment(payment: Payment | null) {
  const payload = payment?.client_payload
  if (!payload || payload.kind === 'wallet') return
  if (payload.sandbox) { uni.showToast({ title: '本地模拟支付单已创建，正在查询结果', icon: 'none' }); return }
  if (payload.kind === 'saobei_h5' || payload.kind === 'saobei_mini' || payload.kind === 'saobei_jsapi') {
    await invokeSaobeiPayment(payload)
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
    return
  }
  if (payload.kind === 'mweb') {
    // #ifdef H5
    window.location.assign(payload.mweb_url)
    // #endif
    return
  }
  // #ifdef H5
  if (payload.kind === 'jsapi') {
    const { invokeWechatJsapiPayment } = await import('@/platform/wechatPay')
    await invokeWechatJsapiPayment(payload)
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
  }
  // #endif
  // #ifdef MP-WEIXIN
  await uni.requestPayment({ provider: 'wxpay', timeStamp: payload.timeStamp, nonceStr: payload.nonceStr, package: payload.package, signType: payload.signType || 'RSA', paySign: payload.paySign })
  uni.showToast({ title: '支付结果确认中', icon: 'none' })
  // #endif
}

async function refreshUntilPaid() {
  const targetId = order.value?.id
  const token = auth.accessToken
  if (!targetId || !token) return
  for (let attempt = 0; attempt < 6; attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 2000))
    try {
      const latest = await getSecondHandOrder(token, targetId)
      order.value = latest
      if (latest.status !== 'pending_payment') return
    } catch {
      // 网络波动时继续刷新，避免把已支付订单误判为未支付。
    }
  }
}

function goShip() { if (order.value) uni.navigateTo({ url: `/pages/second-hand-ship/index?id=${order.value.id}` }) }
function goRate() { if (order.value) uni.navigateTo({ url: `/pages/second-hand-rate/index?id=${order.value.id}` }) }
function goRefund() { if (order.value) uni.navigateTo({ url: `/pages/second-hand-refund/index?id=${order.value.id}` }) }

async function complete() {
  if (!order.value) return
  uni.showModal({ title: '确认收货', content: '确认已收到商品？', success: async (r) => {
    if (!r.confirm) return
    try { order.value = await completeSecondHandOrder(auth.accessToken, order.value!.id); uni.showToast({ title: '交易完成', icon: 'success' }) } catch (e: any) { uni.showToast({ title: e.message || '操作失败', icon: 'none' }) }
  } })
}

async function cancel() {
  if (!order.value) return
  uni.showModal({ title: '取消订单', content: '确定取消该订单？', success: async (r) => {
    if (!r.confirm) return
    try { order.value = await cancelSecondHandOrder(auth.accessToken, order.value!.id); uni.showToast({ title: '已取消', icon: 'success' }) } catch (e: any) { uni.showToast({ title: e.message || '操作失败', icon: 'none' }) }
  } })
}
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
