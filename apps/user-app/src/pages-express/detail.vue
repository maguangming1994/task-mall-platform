<template>
  <view class="page">
    <view v-if="loading" class="empty">加载中…</view>
    <template v-else-if="order">
      <view class="hero">
        <text class="hero-status">{{ expressStatusLabel(order.status) }}</text>
        <text class="hero-no">{{ order.order_no }}</text>
        <text class="hero-reward">￥{{ expressMoney(order.total_cents) }}</text>
        <text class="hero-tip">{{ statusTip }}</text>
      </view>

      <view class="section">
        <view class="row"><text class="label">取件点</text><text class="value">{{ order.pickup_site }}</text></view>
        <view class="row"><text class="label">取件码</text><text class="value strong">{{ order.pickup_code }}</text></view>
        <view class="row"><text class="label">包裹</text><text class="value">{{ order.package_info || '—' }} × {{ order.package_count }}</text></view>
        <view class="row"><text class="label">送达</text><text class="value">{{ order.campus_address_path || order.deliver_building }} {{ order.deliver_address }}</text></view>
        <view class="row"><text class="label">联系人</text><text class="value">{{ order.contact_name }} {{ order.contact_phone }}</text></view>
        <view class="row"><text class="label">期望送达</text><text class="value">{{ order.expected_at || '不限' }}</text></view>
        <view class="row"><text class="label">跑腿费</text><text class="value">￥{{ expressMoney(order.reward_cents) }}</text></view>
        <view class="row"><text class="label">配送费</text><text class="value">￥{{ expressMoney(order.delivery_fee_cents || 0) }}</text></view>
        <view class="row" v-if="order.remark"><text class="label">备注</text><text class="value">{{ order.remark }}</text></view>
        <view class="row" v-if="order.runner_name"><text class="label">跑腿</text><text class="value">{{ order.runner_name }}</text></view>
      </view>

      <view v-if="delivery" class="section">
        <text class="section-title">云喇叭配送</text>
        <view v-if="delivery.rider.name || delivery.rider.phone" class="rider-card">
          <view class="rider-avatar">骑</view>
          <view class="rider-main"><text class="rider-name">{{ delivery.rider.name || '骑手' }}</text><text class="rider-meta">{{ delivery.last_event_at ? `最近更新 ${delivery.last_event_at}` : '正在为你配送' }}</text></view>
          <button v-if="delivery.rider.phone" class="rider-call" @click="callRider">联系骑手</button>
        </view>
        <view v-for="node in delivery.timeline" :key="node.status" class="tl-row" :class="{ done: node.done, current: node.current }">
          <view class="tl-dot" />
          <view class="tl-content"><text class="tl-label">{{ node.label }}</text><text v-if="node.at" class="tl-time">{{ node.at }}</text></view>
        </view>
      </view>

      <view class="section" v-if="order.events && order.events.length">
        <text class="section-title">流转记录</text>
        <view v-for="(event, index) in order.events" :key="index" class="event">
          <text class="event-dot">·</text>
          <text class="event-text">{{ expressStatusLabel(event.to_status) }}{{ event.reason ? ` · ${event.reason}` : '' }}</text>
        </view>
      </view>

      <view class="footer">
        <template v-if="order.status === 'pending_payment'">
          <button class="btn ghost" @tap="cancel">取消</button>
          <button
            v-for="item in scenePaymentOptions('express_pickup')"
            :key="item.code"
            :class="['btn', item.code === 'wallet' ? 'primary' : 'plain']"
            :disabled="!item.enabled || paying"
            :loading="paying"
            @tap="selectPayment(item)"
          >{{ item.label }}</button>
        </template>
        <template v-else-if="order.status === 'pending_accept'">
          <button class="btn ghost" @tap="cancel">取消需求</button>
        </template>
        <template v-else-if="order.status === 'delivered'">
          <button class="btn primary" :loading="busy" @tap="confirm">确认完成</button>
        </template>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  cancelExpressPickupOrder,
  confirmExpressPickupOrder,
  expressMoney,
  expressStatusLabel,
  getExpressPickupOrder,
  payExpressPickupOrder,
  type ExpressPickupOrderDetail,
} from '@/api/express-pickup'
import { fetchBuyerDeliveryByOrder, type YunlabaDeliveryView } from '@/api/yunlaba'
import { useAuthStore } from '@/stores/auth'
import { invokeWechatJsapiPayment, type WechatJsapiPayParams } from '@/platform/wechatPay'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { defaultSceneMethod, scenePaymentOptions } from '@/platform/scenePayment'
import type { ScenePaymentChannel } from '@/platform/capabilities'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()

const auth = useAuthStore()
const orderId = ref('')
const order = ref<ExpressPickupOrderDetail | null>(null)
const delivery = ref<YunlabaDeliveryView | null>(null)
const loading = ref(false)
const paying = ref(false)
const autoPay = ref(false)
const busy = ref(false)

const statusTip = computed(() => {
  switch (order.value?.status) {
    case 'pending_payment': return '完成支付后跑腿即可接单。'
    case 'pending_accept': return '正在等待跑腿接单，可随时取消并原路退回。'
    case 'accepted': return '跑腿已接单，正在前往取件。'
    case 'picked_up': return '跑腿已取件，正在送往你的地址。'
    case 'delivered': return '跑腿已送达，请确认后完成订单。'
    case 'completed': return '订单已完成，感谢使用。'
    case 'cancelled': return '订单已取消。'
    default: return ''
  }
})

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async () => {
  if (!auth.accessToken || !orderId.value) return
  // 已有订单详情时返回页面只静默刷新，不再整页闪「加载中」。
  loading.value = !order.value
  if (!order.value) delivery.value = null
  try {
    order.value = await getExpressPickupOrder(auth.accessToken, orderId.value)
    await loadDelivery()
  } catch (error) {
    toast(error instanceof Error ? error.message : '订单加载失败')
  } finally {
    loading.value = false
  }
}

const loadDelivery = async () => {
  if (!auth.accessToken || !order.value) { delivery.value = null; return }
  try {
    delivery.value = await fetchBuyerDeliveryByOrder(auth.accessToken, 'express_pickup', order.value.order_no)
  } catch {
    // 404 表示该快递代取单暂无云喇叭配送；其余错误静默降级
    delivery.value = null
  }
}

const callRider = () => {
  const phone = delivery.value?.rider.phone
  if (phone) uni.makePhoneCall({ phoneNumber: phone })
}

const selectPayment = (item: ScenePaymentChannel) => {
  if (!item.enabled) {
    toast(item.reason || '该支付方式暂不可用')
    return
  }
  if (!paying.value) void pay(item.code)
}

const pay = async (method: 'wallet' | 'wechat' | 'saobei') => {
  if (!auth.accessToken || !order.value) return
  paying.value = true
  try {
    const result = await payExpressPickupOrder(auth.accessToken, order.value.id, method)
    if (method === 'wallet') {
      toast('支付成功，已通知跑腿接单')
      await load()
      return
    }
    const payload = result.payment?.client_payload as unknown as WechatJsapiPayParams & { kind?: string; pay_url?: string; mweb_url?: string } | null
    if (!payload) {
      toast('未获取到支付参数')
      return
    }
    if (method === 'saobei') {
      await invokeSaobeiPayment(payload.kind === 'saobei_h5'
        ? { kind: 'saobei_h5', pay_url: payload.pay_url || '' }
        : {
            kind: payload.kind === 'saobei_jsapi' ? 'saobei_jsapi' : 'saobei_mini',
            appId: String(payload.appId ?? ''),
            timeStamp: String(payload.timeStamp ?? ''),
            nonceStr: String(payload.nonceStr ?? ''),
            package: String(payload.package ?? ''),
            signType: String(payload.signType ?? 'MD5'),
            paySign: String(payload.paySign ?? ''),
          })
      toast('支付结果确认中')
      await load()
      return
    }
    if (payload.kind === 'mweb' && payload.mweb_url) {
      // #ifdef H5
      const returnUrl = new URL(window.location.href)
      const separator = payload.mweb_url.includes('?') ? '&' : '?'
      window.location.assign(`${payload.mweb_url}${separator}redirect_url=${encodeURIComponent(returnUrl.toString())}`)
      // #endif
      return
    }
    // #ifdef MP-WEIXIN
    await uni.requestPayment({
      provider: 'wxpay',
      timeStamp: String(payload.timeStamp ?? ''),
      nonceStr: String(payload.nonceStr ?? ''),
      package: String(payload.package ?? ''),
      signType: String(payload.signType || 'RSA'),
      paySign: String(payload.paySign ?? ''),
    })
    // #endif
    // #ifdef H5
    if (payload.kind === 'jsapi') await invokeWechatJsapiPayment(payload)
    // #endif
    toast('支付结果确认中')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '支付失败')
  } finally {
    paying.value = false
  }
}

const cancel = () => {
  if (!auth.accessToken || !order.value) return
  uni.showModal({
    title: '取消代取需求',
    content: '已支付的金额会退回钱包余额。',
    success: async (result) => {
      if (!result.confirm || !order.value || !auth.accessToken) return
      busy.value = true
      try {
        await cancelExpressPickupOrder(auth.accessToken, order.value.id, '用户主动取消')
        toast('已取消')
        await load()
      } catch (error) {
        toast(error instanceof Error ? error.message : '取消失败')
      } finally {
        busy.value = false
      }
    },
  })
}

const confirm = async () => {
  if (!auth.accessToken || !order.value) return
  busy.value = true
  try {
    await confirmExpressPickupOrder(auth.accessToken, order.value.id)
    toast('已确认完成')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '确认失败')
  } finally {
    busy.value = false
  }
}

onLoad(async (query) => {
  orderId.value = String(query?.id ?? '')
  autoPay.value = query?.autopay === '1'
  await modules.ensureReady()
})
onShow(async () => {
  await load()
  if (!autoPay.value || paying.value) return
  autoPay.value = false
  if (order.value?.status !== 'pending_payment') return
  // 下单页直达支付：按场景默认支付方式自动拉起收银台。
  const method = defaultSceneMethod('express_pickup') || 'wallet'
  void pay(method)
})
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 140rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.hero { background: linear-gradient(140deg, #2f6bff, #5b8dff); border-radius: 24rpx; padding: 32rpx; display: flex; flex-direction: column; color: #fff; }
.hero-status { font-size: 26rpx; opacity: 0.9; }
.hero-no { font-size: 24rpx; opacity: 0.8; margin-top: 8rpx; }
.hero-reward { font-size: 56rpx; font-weight: 700; margin-top: 16rpx; }
.hero-tip { font-size: 24rpx; opacity: 0.9; margin-top: 8rpx; }
.section { background: #fff; border-radius: 20rpx; padding: 16rpx 24rpx; margin-top: 16rpx; }
.row { display: flex; padding: 16rpx 0; font-size: 26rpx; border-bottom: 1rpx solid #f3f4f6; }
.row:last-child { border-bottom: none; }
.label { width: 160rpx; color: #9ca3af; }
.value { flex: 1; color: #111827; }
.value.strong { font-weight: 700; letter-spacing: 2rpx; }
.section-title { font-size: 26rpx; font-weight: 600; color: #111827; display: block; padding-top: 12rpx; }
.event { display: flex; padding: 8rpx 0; }
.event-dot { color: #2f6bff; margin-right: 8rpx; }
.event-text { font-size: 24rpx; color: #6b7280; }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 24rpx 40rpx; background: #fff; display: flex; gap: 16rpx; box-shadow: 0 -4rpx 16rpx rgba(17, 24, 39, 0.05); }
.btn { flex: 1; border-radius: 999rpx; font-size: 28rpx; line-height: 84rpx; height: 84rpx; padding: 0; }
.btn.primary { background: #2f6bff; color: #fff; }
.btn.plain { background: #eef2ff; color: #2f6bff; }
.btn.ghost { background: #f3f4f6; color: #6b7280; }
.rider-card{display:flex;align-items:center;gap:18rpx;padding:20rpx;border-radius:20rpx;background:#eef2ff;margin-top:12rpx}.rider-avatar{display:flex;align-items:center;justify-content:center;width:72rpx;height:72rpx;border-radius:22rpx;background:linear-gradient(135deg,#2f6bff,#5b8dff);color:#fff;font-size:20px;font-weight:700;flex:none}.rider-main{min-width:0;flex:1}.rider-name,.rider-meta{display:block}.rider-name{font-size:28rpx;font-weight:700;color:#111827}.rider-meta{margin-top:6rpx;color:#6b7280;font-size:24rpx}.rider-call{height:64rpx;margin:0;padding:0 24rpx;border:1rpx solid #2f6bff;border-radius:999rpx;background:#fff;color:#2f6bff;font-size:26rpx;line-height:62rpx;flex:none}.tl-row{display:flex;gap:18rpx;padding-top:20rpx}.tl-row:first-of-type{padding-top:16rpx}.tl-dot{width:18rpx;height:18rpx;margin-top:9rpx;border-radius:50%;background:#d1d5db;box-shadow:0 0 0 4rpx #fff;flex:none}.tl-row.done .tl-dot{background:#2f6bff;box-shadow:0 0 0 4rpx #eef2ff}.tl-row.current .tl-dot{background:#2f6bff;box-shadow:0 0 0 6rpx rgba(47,107,255,.2)}.tl-content{min-width:0;flex:1}.tl-label,.tl-time{display:block}.tl-label{font-size:26rpx;color:#9ca3af}.tl-row.done .tl-label{color:#111827;font-weight:600}.tl-row.current .tl-label{color:#2f6bff;font-weight:700}.tl-time{margin-top:4rpx;color:#9ca3af;font-size:22rpx}
</style>
