<template>
  <view v-if="modules.resolved && !moduleEnabled" class="page">
    <ModulePlaceholder code="module_express_pickup" />
  </view>
  <view v-else class="page pickup-surface">
    <CampusArt class="parcel-scene" name="parcelSky" />
    <view v-if="loading" class="empty">加载中…</view>
    <template v-else-if="order">
      <view class="hero">
        <CampusArt class="clock-art" name="clock" />
        <view v-if="order.status === 'pending_accept'" class="hero-status"><text class="paid-check">✓</text>支付成功，等待接单</view>
        <template v-else>
          <text class="hero-status">{{ expressStatusLabel(order.status) }}</text>
          <text class="hero-tip">{{ statusTip }}</text>
        </template>
        <text v-if="deliveryIssue" class="hero-tip">{{ deliveryIssue }}</text>
        <text v-if="printTip" class="hero-tip">{{ printTip }}</text>
        <view v-if="progressIndex >= 0" class="order-steps">
          <view v-for="(label, i) in stages" :key="label" :class="['parcel-stage', { reached: i <= progressIndex }]">
            <view class="stage-dot">{{ i <= progressIndex ? '✓' : '' }}</view>{{ label }}
          </view>
        </view>
      </view>

      <view class="section order-summary">
        <view class="row"><view class="label"><CampusArt name="address" class="row-icon" />取件点</view><text class="value">{{ order.pickup_site }}</text></view>
        <view class="row"><view class="label"><CampusArt name="pickupCode" class="row-icon" />取件码</view><text class="value strong" @tap="revealCode = !revealCode">{{ revealCode ? order.pickup_code : '••••••' }}　{{ revealCode ? '隐藏' : '显示' }}</text></view>
        <view class="row"><view class="label"><CampusArt name="parcelBox" class="row-icon" />包裹</view><text class="value">{{ order.package_info || '—' }} × {{ order.package_count }}</text></view>
        <view class="row"><view class="label"><CampusArt name="building" class="row-icon" />送达</view><text class="value">{{ order.campus_address_path || order.deliver_building }} {{ order.deliver_address }}</text></view>
        <view class="row"><view class="label"><CampusArt name="recipient" class="row-icon" />联系人</view><text class="value">{{ order.contact_name }} {{ order.contact_phone }}</text></view>
        <view class="row"><view class="label"><CampusArt name="deadline" class="row-icon" />期望送达</view><text class="value">{{ order.expected_at || '不限' }}</text></view>
        <view class="row" v-if="order.remark"><view class="label"><CampusArt name="parcelNote" class="row-icon" />备注</view><text class="value">{{ order.remark }}</text></view>
        <view class="row" v-if="order.runner_name"><view class="label"><CampusArt name="recipient" class="row-icon" />跑腿</view><text class="value">{{ order.runner_name }}</text></view>
        <view v-if="order.delivery_fee_cents" class="row"><view class="label"><CampusArt name="parcelFee" class="row-icon" />跑腿费</view><text class="value">￥{{ expressMoney(order.reward_cents) }}</text></view>
        <view v-if="order.delivery_fee_cents" class="row"><view class="label"><CampusArt name="parcelFee" class="row-icon" />配送费</view><text class="value">￥{{ expressMoney(order.delivery_fee_cents || 0) }}</text></view>
        <view class="row"><view class="label"><CampusArt name="parcelNote" class="row-icon" />订单编号</view><text class="value">{{ order.order_no }}</text></view>
        <view class="row"><view class="label"><CampusArt name="parcelFee" class="row-icon" />订单金额</view><text class="value amount">¥{{ expressMoney(order.total_cents) }}</text></view>
      </view>

      <view v-if="delivery" class="section">
        <text class="section-title">云喇叭配送</text>
        <view v-if="delivery.rider.name || delivery.rider.phone" class="rider-card">
          <view class="rider-avatar">骑</view>
          <view class="rider-main"><text class="rider-name">{{ delivery.rider.name || '骑手' }}</text><text class="rider-meta">{{ delivery.last_event_at ? `最近更新 ${delivery.last_event_at}` : order.status === 'cancelled' ? '配送已结束' : '正在为你配送' }}</text></view>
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
          <button class="btn ghost" :disabled="busy || paying" @tap="cancel">取消</button>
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
          <button class="btn ghost" :disabled="busy || paying" @tap="cancel">取消需求</button>
        </template>
        <template v-else-if="order.status === 'delivered'">
          <button class="btn ghost" :disabled="busy" @tap="dispute">{{ order.dispute_opened_at ? '撤回争议' : '发起争议' }}</button>
          <button v-if="!order.dispute_opened_at" class="btn primary" :loading="busy" @tap="confirm" >确认完成</button>
        </template>
        <button v-if="order.status !== 'pending_payment' && order.status !== 'delivered'" class="btn primary" @tap="backToOrders">返回订单列表</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { ApiError } from '@/api/http'
import CampusArt from '@/components/CampusArt.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  cancelExpressPickupOrder,
  confirmExpressPickupOrder,
  disputeExpressPickupOrder,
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
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_express_pickup'))

const auth = useAuthStore()
const revealCode = ref(false)
const orderId = ref('')
const order = ref<ExpressPickupOrderDetail | null>(null)
const delivery = ref<YunlabaDeliveryView | null>(null)
const loading = ref(false)
const paying = ref(false)
const autoPay = ref(false)
const busy = ref(false)

function backToOrders() {
  const pages = getCurrentPages()
  if (pages[pages.length - 2]?.route === 'pages-express/index') uni.navigateBack()
  else uni.redirectTo({ url: '/pages-express/index' })
}

const stages = ['待接单', '取件中', '配送中', '已送达', '已完成']
const progressIndex = computed(() => ['pending_accept','accepted','picked_up','delivered','completed'].indexOf(order.value?.status || ''))
const deliveryIssue = computed(() => {
  if (order.value?.status !== 'cancelled') return ''
  switch (delivery.value?.status) {
    case 'exception': return '外部配送异常，订单已取消。'
    case 'timeout': return '外部配送超时，订单已取消。'
    case 'cancelled': return '外部配送已取消。'
  }
  return !delivery.value && order.value.cancel_reason?.includes('超时无人接单') ? '超时无人接单，系统已自动取消。' : ''
})
const printTip = computed(() => {
  if (!order.value?.paid_at || order.value.status === 'cancelled') return ''
  switch (order.value.print_status) {
    case 'not_configured': return '本校区未启用小票打印，请查看电子订单。'
    case 'pending': return '小票待打印'
    case 'printed': return '小票已打印'
    case 'failed': return '小票打印失败，不影响已支付订单，无需重复付款。'
    default: return '暂无小票打印记录'
  }
})
const statusTip = computed(() => {
  switch (order.value?.status) {
    case 'pending_payment': return '完成支付后跑腿即可接单。'
    case 'accepted': return '跑腿已接单，正在前往取件。'
    case 'picked_up': return '跑腿已取件，正在送往你的地址。'
    case 'delivered': {
      const item = order.value
      if (item.dispute_opened_at) return '争议处理中，已暂停确认和结算。'
      if (item.confirmation_due_at) return '预计自动确认时间：' + new Date(item.confirmation_due_at).toLocaleString()
      return '跑腿已送达，请确认后完成订单。'
    }
    case 'completed': return '订单已完成，感谢使用。'
    case 'cancelled': {
      const item = order.value
      if (!item.paid_at) return '订单已取消，未支付。'
      if (item.refunded_at || item.refund_status === 'refunded') {
        if (item.payment_method === 'wallet') return '已退回钱包余额。'
        return item.refund_status === 'refunded' ? '已原路退款，请查看支付渠道账单。' : '退款已完成，请核对钱包和支付渠道账单。'
      }
      if (item.refund_status === 'failed') return '退款失败，请联系客服核对。'
      if (item.refund_status === 'processing') return '原路退款处理中，请稍后查看。'
      return item.refund_status === 'pending' ? '原路退款待提交。' : '退款状态待确认，请稍后查看。'
    }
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
    const errors = error instanceof ApiError ? error.details?.errors as { wallet?: string[] } | undefined : undefined
    toast(errors?.wallet?.[0] || (error instanceof Error ? error.message : '支付失败'))
  } finally {
    paying.value = false
  }
}

const cancel = () => {
  if (!auth.accessToken || !order.value || busy.value || paying.value) return
  const content = !order.value.paid_at ? '订单尚未支付，确认取消这笔代取需求？'
    : order.value.payment_method === 'wallet' ? '取消后，已支付的金额会退回钱包余额。'
    : '取消后将申请原路退款，到账进度请查看订单详情。'
  uni.showModal({
    title: '取消代取需求',
    content,
    success: async (result) => {
      if (!result.confirm || !order.value || !auth.accessToken) return
      busy.value = true
      try {
        order.value = await cancelExpressPickupOrder(auth.accessToken, order.value.id, '用户主动取消')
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

const dispute = () => {
  if (!order.value || busy.value) return
  const id = order.value.id
  const action = order.value.dispute_opened_at ? 'withdraw' : 'open'
  uni.showModal({
    title: action === 'open' ? '发起争议并暂停确认和结算' : '撤回争议并恢复计时',
    editable: true,
    placeholderText: '请填写原因（最多200字）',
    success: async result => {
      if (!result.confirm || busy.value || !auth.accessToken || order.value?.id !== id) return
      const reason = result.content?.trim()
      if (!reason || reason.length > 200) return toast('请填写1至200字原因')
      busy.value = true
      try {
        await disputeExpressPickupOrder(auth.accessToken, id, action, reason)
        toast(action === 'open' ? '已发起争议' : '已撤回争议')
      } catch (error) {
        toast(error instanceof Error ? error.message : '操作未确认，请核实订单状态')
      } finally {
        busy.value = false
        await load()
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
  await modules.ensureReady()
  if (!moduleEnabled.value) return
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
@import './pickup.css';
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 140rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.hero { background: linear-gradient(140deg, #20a94c, #37be64); border-radius: 24rpx; padding: 32rpx; display: flex; flex-direction: column; color: #fff; }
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
.event-dot { color: #20a94c; margin-right: 8rpx; }
.event-text { font-size: 24rpx; color: #6b7280; }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 24rpx 40rpx; background: #fff; display: flex; gap: 16rpx; box-shadow: 0 -4rpx 16rpx rgba(17, 24, 39, 0.05); }
.btn { flex: 1; border-radius: 999rpx; font-size: 28rpx; line-height: 84rpx; height: 84rpx; padding: 0; }
.btn.primary { background: #20a94c; color: #fff; }
.btn.plain { background: #ebf9ee; color: #20a94c; }
.btn.ghost { background: #f3f4f6; color: #6b7280; }
.rider-card{display:flex;align-items:center;gap:18rpx;padding:20rpx;border-radius:20rpx;background:#ebf9ee;margin-top:12rpx}.rider-avatar{display:flex;align-items:center;justify-content:center;width:72rpx;height:72rpx;border-radius:22rpx;background:linear-gradient(135deg,#20a94c,#37be64);color:#fff;font-size:20px;font-weight:700;flex:none}.rider-main{min-width:0;flex:1}.rider-name,.rider-meta{display:block}.rider-name{font-size:28rpx;font-weight:700;color:#111827}.rider-meta{margin-top:6rpx;color:#6b7280;font-size:24rpx}.rider-call{height:64rpx;margin:0;padding:0 24rpx;border:1rpx solid #20a94c;border-radius:999rpx;background:#fff;color:#20a94c;font-size:26rpx;line-height:62rpx;flex:none}.tl-row{display:flex;gap:18rpx;padding-top:20rpx}.tl-row:first-of-type{padding-top:16rpx}.tl-dot{width:18rpx;height:18rpx;margin-top:9rpx;border-radius:50%;background:#d1d5db;box-shadow:0 0 0 4rpx #fff;flex:none}.tl-row.done .tl-dot{background:#20a94c;box-shadow:0 0 0 4rpx #ebf9ee}.tl-row.current .tl-dot{background:#20a94c;box-shadow:0 0 0 6rpx rgba(47,107,255,.2)}.tl-content{min-width:0;flex:1}.tl-label,.tl-time{display:block}.tl-label{font-size:26rpx;color:#9ca3af}.tl-row.done .tl-label{color:#111827;font-weight:600}.tl-row.current .tl-label{color:#20a94c;font-weight:700}.tl-time{margin-top:4rpx;color:#9ca3af;font-size:22rpx}

.pickup-surface .hero { background:#fff; border-radius:30rpx; text-align:center; color:#142519; padding:22rpx; }
.clock-art { width:394rpx; height:236rpx; margin:auto; }
.pickup-surface .hero-status { color:#102317; font-size:38rpx; font-weight:800; }
.pickup-surface .hero-reward { font-size:43rpx; color:#088339; }
.pickup-surface .hero-no,.pickup-surface .hero-tip { color:#506259; opacity:1; font-size:24rpx; }
.order-steps { display:flex; margin-top:30rpx; }
.parcel-stage { flex:1; position:relative; font-size:24rpx; color:#58675f; }
.stage-dot { width:26rpx; height:26rpx; border:3rpx solid #c7d1c9; border-radius:50%; margin:0 auto 12rpx; }
.parcel-stage + .parcel-stage::before { content:''; position:absolute; height:4rpx; top:14rpx; left:-34%; width:68%; background:#d5e1d7; }
.reached { color:#09803a; font-weight:700; }
.reached .stage-dot,.parcel-stage.reached::before { border-color:#19b74d; background:#19b74d; }
.pickup-surface .section .row { padding:15rpx 0; }


.page.pickup-surface { padding-bottom:calc(172rpx + env(safe-area-inset-bottom)); }
.order-summary .label { display:flex; gap:12rpx; align-items:center; width:176rpx; color:#263027; }
.row-icon { width:42rpx; height:42rpx; }
.order-summary .value { text-align:right; min-width:0; }
.order-summary .row { padding:13rpx 0; }
.order-summary .amount { font-size:35rpx; color:#098737; }
.paid-check { display:inline-block; margin-right:14rpx; width:54rpx; line-height:54rpx; color:white; background:#1cc453; border-radius:50%; }
.parcel-stage .stage-dot { width:30rpx; height:30rpx; font-size:22rpx; line-height:30rpx; color:white; }
.parcel-stage + .parcel-stage::before { top:17rpx; left:calc(-50% + 18rpx); width:calc(100% - 36rpx); }
.footer { padding-bottom:calc(24rpx + env(safe-area-inset-bottom)); }

</style>
