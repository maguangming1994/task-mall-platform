<template>
  <view :style="navAreaStyle" class="page order-view detail">
    <view v-if="copiedCard" class="key-toast" role="status">✓ 已复制到剪贴板</view>
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_mall_trade" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view class="campus-head"><button aria-label="返回" @click="backToList">‹</button>订单详情</view>
    <view v-if="loading" class="loading-card tm-panel tm-skeleton" />
    <template v-else-if="order">
      <view class="status-hero tm-panel" :class="order.status">
        <view class="status-icon" :class="order.status">{{ statusIcon(order.status) }}</view>
        <view class="status-copy"><text>{{ statusText(order.status) }}</text><text>{{ statusDescription(order) }}</text></view>
      </view>

      <view class="section tm-panel order-products">
        <view v-for="item in order.items" :key="item.id" class="product-row">
          <TradeThumb class="order-image" area="orderDetail" :item="item" :catalog="catalog" />
          <view class="product-main"><text class="product-name">{{ item.product_name }}</text><text v-if="item.quantity > 1 || item.options_text" class="product-meta">{{ item.sku_name }} · {{ modeText(item.purchase_mode) }} · ×{{ item.quantity }}<text v-if="item.options_text"> · {{ item.options_text }}</text></text><text class="product-price">{{ amountText(item.paid_cash_amount || item.unit_cash_amount * item.quantity, item.paid_points || item.unit_points * item.quantity, order.status === 'pending_payment' ? '待支付' : '无需支付') }}</text><text class="method-label">{{ fulfillmentText(order.fulfillment_type) }}</text><text v-if="!item.after_sale_workflow.allowed" class="after-sale-note">{{ item.after_sale_workflow.summary }}</text></view>
          <button v-if="order.items.length > 1 && item.after_sale_workflow.allowed" class="mini-action" @click="applyAfterSale(item)">申请售后</button>
          <button v-else-if="item.store && order.status === 'completed'" class="mini-action" @click="writeReview(item)">评价</button>
        </view>
      </view>

      <view v-if="cardKeyStockout" class="stockout tm-panel">
        <view class="stockout-head">
          <view class="stockout-ico">补</view>
          <view class="stockout-copy">
            <text class="stockout-title">卡密补货中，超时将自动原路退款</text>
            <text class="stockout-sub">退款无需手动申请，将退回原支付方式</text>
          </view>
        </view>
        <text class="stockout-note">商家补货完成后会自动发放卡密，可稍后刷新本页查看；如长时间未处理，可联系客服协助跟进。</text>
        <button class="stockout-btn" @click="contactSupport">联系客服</button>
      </view>

      <template v-if="order.fulfillment_type === 'virtual_delivery'">
        <view v-if="cardDeliveryMissing" class="keycard pending tm-panel">
          <text class="keycard-title">卡密尚未交付</text>
          <text class="keycard-sub">请刷新订单查看发放结果。如仍未收到卡密，请联系客服，无需重复付款。</text>
          <button class="key-refresh" :loading="loading" :disabled="loading" @click="load">刷新订单</button>
          <button class="stockout-btn" @click="contactSupport">联系客服</button>
        </view>
        <template v-for="entry in order.fulfillments" :key="entry.id">
          <view v-if="cardKey(entry) && !cardKeyStockout" class="keycard tm-panel">
            <view class="keycard-head">
              <view class="keycard-ico">密</view>
              <view class="keycard-copy">
                <text class="keycard-title">卡密已发放</text>
                <text class="keycard-sub">共 {{ cardCards(entry).length }} 份 · 自动发货<text v-if="entry.fulfilled_at"> · {{ formatTime(entry.fulfilled_at) }}</text></text>
              </view>
              <text class="keycard-state">已发货</text>
            </view>
            <view v-for="card in cardCards(entry)" :key="card.index" class="key-block">
              <text v-if="cardCards(entry).length > 1" class="key-block-title">卡密 {{ card.index }} / {{ cardCards(entry).length }}</text>
              <view v-for="field in card.fields" :key="field.key" class="key-row">
                <text class="key-label">{{ field.label }}</text>
                <text class="key-value">{{ field.sensitive && !isRevealed(entry.id, card.index, field.key) ? '••••••' : field.value }}</text>
                <button v-if="field.sensitive" class="key-act" @click="toggleReveal(entry.id, card.index, field.key)">{{ isRevealed(entry.id, card.index, field.key) ? '隐藏' : '显示' }}</button>
                <button class="key-act primary" @click="copyValue(field.value)">复制</button>
              </view>
              <button class="key-copy" @click="copyCard(entry.id, card)">{{ copiedCard === entry.id + ':' + card.index ? '✓ 已复制到剪贴板' : '一键复制卡密' }}</button>
            </view>
            <text v-if="cardNote(entry)" class="key-note">{{ cardNote(entry) }}</text>
            <text class="key-hint">卡密一经发放即视为已交付，不支持七天无理由退换；如卡密无法使用，请联系客服协助处理。</text>
          </view>
          <view v-else-if="isCardKeyEntry(entry) && !cardKeyStockout && order.status === 'pending_fulfillment'" class="keycard pending tm-panel">
            <view class="keycard-head">
              <view class="keycard-ico">密</view>
              <view class="keycard-copy">
                <text class="keycard-title">卡密准备中，请稍后刷新</text>
                <text class="keycard-sub">自动发放完成后即可在本页查看并复制</text>
              </view>
              <text class="keycard-state pending">待发放</text>
            </view>
            <button class="key-refresh" :loading="loading" :disabled="loading" @click="load">刷新订单</button>
          </view>
          <view v-else-if="!isCardKeyEntry(entry)" class="ticket-wrap">
            <view class="ticket">
              <view class="ticket-top">
                <text class="ticket-state"><text v-if="entry.status === 'delivered' || entry.status === 'completed'" class="tick">✓</text>{{ fulfillmentStatusText(entry.status) }}</text>
                <button v-if="voucherCode(entry) && ['fulfilled','completed'].includes(order.status)" class="redeem" @click="showVoucher(voucherCode(entry))"><view class="scan-icon" />{{ entry.virtual_delivery?.verification_method === 'in_store' ? '到店核销' : '出示兑换码' }}</button>
              </view>
              <view v-for="(value,key) in voucherFields(entry)" :key="key" class="voucher-line" @click="copyValue(value)">
                <text>✦ {{ deliveryLabel(String(key)) }}</text><view>{{ displayValue(value) }}<text class="copy-icon" aria-label="复制" /></view>
              </view>
              <text v-if="!Object.keys(voucherFields(entry)).length">暂无可展示的交付内容</text>
            </view>
          </view>
        </template>
      </template>
      <view v-else-if="order.fulfillments.length" class="section tm-panel">
        <view class="section-head"><text>{{ order.fulfillment_type === 'logistics' ? '物流动态' : '交付详情' }}</text></view>
        <view v-for="entry in order.fulfillments" :key="entry.id" class="fulfillment-row">
          <view class="timeline-dot" />
          <view><text class="product-name">{{ fulfillmentStatusText(entry.status) }}</text>
            <text v-if="entry.method === 'logistics'" class="section-copy">{{ entry.carrier_name || entry.carrier_code || '承运商' }} · {{ entry.tracking_no || '待录入单号' }}</text>
            <text v-else class="section-copy">{{ entry.no_logistics_reason || '该订单无需物流' }}</text>
            <text v-if="entry.fulfilled_at" class="section-copy">{{ formatTime(entry.fulfilled_at) }}</text>
          </view>
        </view>
      </view>

      <view v-if="delivery" class="section tm-panel">
        <view class="section-head"><text>云喇叭配送</text><text>{{ yunlabaDeliveryStatusLabel(delivery.status) }}</text></view>
        <view v-if="delivery.rider.name || delivery.rider.phone" class="rider-card">
          <view class="rider-avatar">骑</view>
          <view class="rider-main"><text class="rider-name">{{ delivery.rider.name || '骑手' }}</text><text class="rider-meta">{{ delivery.last_event_at ? `最近更新 ${formatTime(delivery.last_event_at)}` : '正在为你配送' }}</text></view>
          <button v-if="delivery.rider.phone" class="rider-call" @click="callRider">联系骑手</button>
        </view>
        <view v-for="node in delivery.timeline" :key="node.status" class="tl-row" :class="{ done: node.done, current: node.current }">
          <view class="tl-dot" />
          <view class="tl-content"><text class="tl-label">{{ node.label }}</text><text v-if="node.at" class="tl-time">{{ formatTime(node.at) }}</text></view>
        </view>
      </view>

      <view class="section tm-panel">
        <view class="section-head"><text>费用明细</text><text v-if="order.shipping_amount">运费仅收现金</text></view>
        <view v-if="order.items_cash_amount" class="kv"><text>商品现金</text><text>¥{{ money(order.items_cash_amount || 0) }}</text></view>
        <view v-if="order.items_points" class="kv"><text>{{ order.items_cash_amount ? '商品积分' : '商品兑换' }}</text><text>{{ order.items_points || 0 }} 积分</text></view>
        <view v-if="order.packing_fee_amount" class="kv"><text>打包费</text><text>¥{{ money(order.packing_fee_amount) }}</text></view>
        <view v-if="order.package_fee_amount" class="kv"><text>餐盒费</text><text>¥{{ money(order.package_fee_amount) }}</text></view>
        <view v-if="order.cash_discount_amount" class="kv discount"><text>优惠券抵扣现金</text><text>-¥{{ money(order.cash_discount_amount) }}</text></view>
        <view v-if="order.fee_discount_amount" class="kv discount"><text>优惠券抵扣费用</text><text>-¥{{ money(order.fee_discount_amount) }}</text></view>
        <view v-if="order.points_discount" class="kv discount"><text>优惠券抵扣积分</text><text>-{{ order.points_discount }} 积分</text></view>
        <view v-if="order.fulfillment_type === 'logistics' || order.shipping_amount" class="kv"><text>现金运费</text><text>¥{{ money(order.shipping_amount) }}</text></view>
        <view class="kv total"><text>合计</text><text>{{ amountText(order.paid_wallet_amount + order.paid_external_amount || order.payable_cash_amount, order.paid_points || order.payable_points) }}</text></view>
      </view>

      <view v-if="order.is_preorder" class="address-card tm-panel">
        <view class="section-icon preorder-icon">定</view>
        <view>
          <text class="section-title">预定单</text>
          <text class="section-copy">{{ order.preorder_ready_at ? `商家预计 ${formatTime(order.preorder_ready_at)} 开始处理` : '商家将在营业后开始处理' }}</text>
        </view>
      </view>

      <view v-if="order.fulfillment_type === 'logistics' && addressText" class="address-card tm-panel">
        <view class="section-icon">址</view><view><text class="section-title">收货信息</text><text class="section-copy">{{ addressText }}</text></view>
      </view>

      <view v-if="order.store_fulfillment_mode === 'pickup' && order.pickup_code" class="address-card tm-panel">
        <view class="section-icon">码</view>
        <view>
          <text class="section-title">到店自提码</text>
          <text class="pickup-code">{{ order.pickup_code }}</text>
          <text class="section-copy">{{ order.pickup_verified_at ? '已核销，感谢光临' : '到店出示此码，店员核对后完成核销' }}</text>
        </view>
      </view>

      <view class="section tm-panel order-info">
        <view class="section-head"><text>订单信息</text><text v-if="order.payable_cash_amount">{{ paymentText(order.cash_payment_method) }}</text></view>
        <view class="kv"><text>订单编号</text><text selectable @click="copyValue(order.order_no)">{{ order.order_no }} <text class="copy-icon" /></text></view>
        <view class="kv"><text>下单时间</text><text>{{ formatTime(order.created_at) }}</text></view>
        <view v-if="order.completed_at" class="kv"><text>完成时间</text><text>{{ formatTime(order.completed_at) }}</text></view>
        <view v-else-if="order.auto_complete_at" class="kv"><text>自动完成</text><text>{{ formatTime(order.auto_complete_at) }}</text></view>
      </view>

      <view class="bottom-actions"><button v-if="order.items.length === 1 && order.items[0].after_sale_workflow.allowed" class="secondary" @click="applyAfterSale(order.items[0])">申请售后</button><button v-else class="secondary" @click="goOrders">全部订单</button><button v-if="order.status === 'pending_payment'" class="secondary" :loading="working" :disabled="working" @click="cancelUnpaidOrder">取消订单</button><button v-if="order.status === 'pending_payment'" class="primary" :loading="working" :disabled="working" @click="payOrder">去支付</button><button v-else-if="order.status === 'fulfilled'" class="primary" :loading="working" @click="confirmOrder">{{ order.fulfillment_type === 'logistics' ? '确认收货' : '确认完成' }}</button><button v-else-if="order.items.length !== 1 || !order.items[0].after_sale_workflow.allowed" class="primary" @click="goProducts">继续逛逛</button></view>
    </template>
    <view v-else-if="loadError" class="empty-card error-card tm-panel"><text>订单详情加载失败</text><small>{{ loadError }}</small><button class="primary" :loading="loading" :disabled="loading" @click="load">重新加载</button><button class="secondary" @click="goOrders">返回订单列表</button></view>
    <view v-else class="empty-card tm-panel"><text>没有找到该订单</text><button class="primary" @click="goOrders">返回订单列表</button></view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import TradeThumb from '@/components/TradeThumb.vue'
import { listProducts, type MallProduct } from '@/api/products'
import { formatDateTime as formatTime } from '@/utils/dateTime'
import { onHide, onLoad, onShow } from '@dcloudio/uni-app'
import { computed, onUnmounted, ref } from 'vue'
import { cancelOrder as cancelOrderRequest, completeOrder, createPayment, getOrder, getPayment, type Order, type OrderItem, type Payment } from '@/api/orders'
import { fetchBuyerDeliveryByOrder, yunlabaDeliveryStatusLabel, type YunlabaDeliveryView } from '@/api/yunlaba'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { invokeWechatJsapiPayment } from '@/platform/wechatPay'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_mall_trade'))

const catalog = ref<MallProduct[]>([])
function backToList() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({url:'/pages/orders/index'})
}
onShow(() => {
  if (!catalog.value.length) void listProducts().then(data => { catalog.value = data.items }).catch(() => undefined)
})
const auth = useAuthStore()
function voucherFields(entry: Order['fulfillments'][number]) {
  const fields = { ...entry.virtual_delivery }
  if (fields.verification_method === 'in_store' && voucherCode(entry)) delete fields.verification_method
  return fields
}
function voucherCode(entry: Order['fulfillments'][number]) {
  const data = entry.virtual_delivery
  const code = data?.redeem_code ?? data?.code ?? data?.兑换码
  return typeof code === 'string' || typeof code === 'number' ? String(code).trim() : ''
}
function showVoucher(code: string) {
  uni.showModal({title:'出示兑换码',content:code,confirmText:'复制',cancelText:'关闭',success:res => { if (res.confirm) copyValue(code) }})
}
function displayValue(value: unknown) { return typeof value === 'object' ? JSON.stringify(value) : String(value ?? '') }
function copyValue(value: unknown) {
  const text = displayValue(value).trim()
  if (!text) { uni.showToast({ title: '暂无可复制内容', icon: 'none' }); return }
  uni.setClipboardData({ data: text, success: () => scheduleClipboardClear(text), fail: showCopyFailure })
}
function showCopyFailure() {
  clearTimeout(copyTimer)
  copiedCard.value = ''
  uni.showToast({ title: '复制失败，请重试', icon: 'none' })
}
interface CardKeyFieldValue { key: string; label: string; value: string; sensitive?: boolean }
interface CardKeyCard { index: number; content: string; fields: CardKeyFieldValue[] }
interface CardKeySnapshot { delivery_type: string; title?: string; note?: string | null; cards: CardKeyCard[]; content: string }
type FulfillmentEntry = Order['fulfillments'][number]
/** 仅判断是否为卡密交付快照；cards 为空时仍算卡密商品，用于展示“准备中”状态。 */
function isCardKeyEntry(entry: FulfillmentEntry) {
  const data = entry.virtual_delivery as Record<string, unknown> | null
  return Boolean(data) && data?.delivery_type === 'card_key'
}
function cardKey(entry: FulfillmentEntry): CardKeySnapshot | null {
  const data = entry.virtual_delivery as Record<string, unknown> | null
  // 空卡密数组不能当作已发放，必须至少有一份卡密才展示复制区。
  if (!data || data.delivery_type !== 'card_key' || !Array.isArray(data.cards) || data.cards.length === 0) return null
  return data as unknown as CardKeySnapshot
}
function cardCards(entry: FulfillmentEntry) { return cardKey(entry)?.cards ?? [] }
function cardNote(entry: FulfillmentEntry) { return cardKey(entry)?.note ?? '' }
const revealedKeys = ref<Record<string, boolean>>({})
const copiedCard = ref('')
let copyTimer: ReturnType<typeof setTimeout> | undefined
let clipboardClearTimer: ReturnType<typeof setTimeout> | undefined
/** 复制卡密 60 秒后自动清理剪贴板，避免明文长期留在系统剪贴板里。 */
function scheduleClipboardClear(text: string) {
  clearTimeout(clipboardClearTimer)
  clipboardClearTimer = setTimeout(() => {
    // 只在剪贴板仍是这条卡密时清理，不覆盖用户之后复制的内容。
    uni.getClipboardData({
      success(res) {
        if (String(res.data ?? '').trim() !== text) return
        uni.setClipboardData({ data: ' ', showToast: false, fail: () => {} })
      },
      fail: () => {},
    })
  }, 60_000)
}
function clearCardState() {
  revealedKeys.value = {}
  copiedCard.value = ''
  clearTimeout(copyTimer)
  clearTimeout(clipboardClearTimer)
}
onHide(clearCardState)
onUnmounted(clearCardState)
function copyCard(entryId: string, card: CardKeyCard) {
  const text = String(card.content ?? '').trim()
  if (!text) { uni.showToast({ title: '暂无可复制内容', icon: 'none' }); return }
  uni.setClipboardData({
    data: text,
    showToast: false,
    success() {
      clearTimeout(copyTimer)
      copiedCard.value = entryId + ':' + card.index
      copyTimer = setTimeout(() => { copiedCard.value = '' }, 1800)
      scheduleClipboardClear(text)
    },
    fail: showCopyFailure,
  })
}
function isRevealed(entryId: string, index: number, key: string) { return Boolean(revealedKeys.value[`${entryId}:${index}:${key}`]) }
function toggleReveal(entryId: string, index: number, key: string) {
  const token = `${entryId}:${index}:${key}`
  revealedKeys.value = { ...revealedKeys.value, [token]: !revealedKeys.value[token] }
}
function deliveryLabel(key: string) { return ({verification_method:'核销方式',code:'兑换码',redeem_code:'兑换码',content:'交付内容',url:'使用链接',note:'使用说明'} as Record<string,string>)[key] || key }
const order = ref<Order | null>(null)
const delivery = ref<YunlabaDeliveryView | null>(null)
const loading = ref(true)
const loadError = ref('')
const orderId = ref('')
const working = ref(false)
const resumePaymentId = ref('')
const resumeOrderId = ref('')
const pendingPaymentStorageKey = 'task_mall_pending_payment'
const addressText = computed(() => {
  const value = order.value?.address
  if (!value) return ''
  // 直辖市等省市同名时去重，避免出现「北京市 北京市 东城区」。
  const region = [value.province, value.city, value.district]
    .map((part) => String(part ?? '').trim())
    .filter((part, index, list) => part && list.indexOf(part) === index)
  return [value.recipient_name, value.phone, ...region, value.detail].filter(Boolean).map(String).join(' ')
})
/** 卡密缺货：后端写入 card_key_stockout_at 表示已开始补货计时，超时自动原路退款。 */
const cardKeyStockout = computed(() => {
  const value = order.value
  if (!value || value.fulfillment_type !== 'virtual_delivery' || value.status !== 'pending_fulfillment') return false
  if (!value.card_key_stockout_at) return false
  // 商品带卡密标记，或履约快照为卡密交付，都算含卡密商品。
  return value.items.some(item => item.is_card_key) || value.fulfillments.some(isCardKeyEntry)
})
const cardDeliveryMissing = computed(() => {
  const value = order.value
  return value?.status === 'pending_fulfillment' && !cardKeyStockout.value
    && value.items.some(item => item.is_card_key) && !value.fulfillments.some(isCardKeyEntry)
})
function contactSupport() { uni.navigateTo({ url: '/pages/support/index?panel=contact' }) }

onLoad(async (query) => {
  if (!auth.isAuthenticated) return redirectToLogin()
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  orderId.value = typeof query?.id === 'string' ? query.id : ''
  resumePaymentId.value = typeof query?.resumePayment === 'string' ? query.resumePayment : typeof query?.paymentId === 'string' ? query.paymentId : ''
  resumeOrderId.value = typeof query?.resumeOrder === 'string' ? query.resumeOrder : resumePaymentId.value ? orderId.value : ''
  if (resumePaymentId.value && resumeOrderId.value) uni.setStorageSync(pendingPaymentStorageKey, { paymentId: resumePaymentId.value, orderId: resumeOrderId.value })
  await load()
  if (resumePaymentId.value && resumeOrderId.value) await pollPayment(resumePaymentId.value, resumeOrderId.value)
})

let didShowOnce = false
onShow(() => {
  // 从售后申请、评价等子页面返回时刷新订单状态，避免展示过期进度。
  if (!didShowOnce) { didShowOnce = true; return }
  if (!moduleEnabled.value) return
  void load()
})

async function load() {
  if (!auth.accessToken) return
  loading.value = true
  loadError.value = ''
  order.value = null
  delivery.value = null
  if (!orderId.value) { loading.value = false; loadError.value = '缺少订单编号。'; return }
  try {
    order.value = await getOrder(auth.accessToken, orderId.value)
    await loadDelivery()
  }
  catch (error) { loadError.value = error instanceof Error ? error.message : '订单加载失败，请稍后重试'; uni.showToast({ title: loadError.value, icon: 'none' }) }
  finally { loading.value = false }
}

async function loadDelivery() {
  if (!auth.accessToken || !order.value || order.value.fulfillment_type !== 'logistics') { delivery.value = null; return }
  try {
    const result = await fetchBuyerDeliveryByOrder(auth.accessToken, 'store_order', order.value.order_no)
    delivery.value = result?.rider && Array.isArray(result.timeline) ? result : null
  } catch {
    // 404 表示该订单暂无云喇叭配送；其余错误静默降级，不影响订单详情主流程
    delivery.value = null
  }
}

function callRider() {
  const phone = delivery.value?.rider.phone
  if (phone) uni.makePhoneCall({ phoneNumber: phone })
}

async function payOrder() {
  if (!auth.accessToken || !order.value || order.value.status !== 'pending_payment' || working.value) return
  working.value = true
  try {
    const payment = await createPayment(auth.accessToken, order.value.id, `payment-${order.value.id}-${Date.now()}`)
    if (payment.status === 'succeeded') {
      order.value = await getOrder(auth.accessToken, order.value.id)
      return openPaymentResult(payment)
    }
    rememberPendingPayment(payment)
    const redirected = await invokeWechat(payment)
    if (!redirected) await pollPayment(payment.id, payment.order_id)
  } catch (error) {
    // 取消或失败时清除待支付标记，避免页面停在“支付确认中”无法重试。
    if (order.value) clearPendingPayment(order.value.id)
    const message = error instanceof Error ? error.message : '支付发起失败'
    if (order.value.cash_payment_method === 'wallet' && message.includes('余额不足')) {
      const result = await uni.showModal({ title: '余额不足', content: '当前余额无法支付该订单，是否先去充值？', confirmText: '去充值' })
      if (result.confirm) uni.navigateTo({ url: '/pages/wallet-recharge/index' })
    } else uni.showToast({ title: message, icon: 'none' })
  } finally { working.value = false }
}

async function invokeWechat(payment: Payment): Promise<boolean> {
  const payload = payment.client_payload
  if (!payload || payload.kind === 'wallet') return false
  if (payload.sandbox) { uni.showToast({ title: '本地模拟支付单已创建，正在查询结果', icon: 'none' }); return false }
  if (payload.kind === 'saobei_h5') {
    await invokeSaobeiPayment(payload)
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
    return true
  }
  if (payload.kind === 'saobei_mini' || payload.kind === 'saobei_jsapi') {
    await invokeSaobeiPayment(payload)
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
    return false
  }
  if (payload.kind === 'mweb') {
    // #ifdef H5
    const returnUrl = new URL(window.location.href)
    returnUrl.searchParams.set('resumePayment', payment.id)
    returnUrl.searchParams.set('resumeOrder', payment.order_id)
    returnUrl.searchParams.set('paymentId', payment.id)
    const separator = payload.mweb_url.includes('?') ? '&' : '?'
    window.location.assign(`${payload.mweb_url}${separator}redirect_url=${encodeURIComponent(returnUrl.toString())}`)
    // #endif
    return true
  }
  // #ifdef H5
  // 公众号内：kind 为 jsapi，先唤起微信收银台，再由下方轮询确认到账。
  if (payload.kind === 'jsapi') await invokeWechatJsapiPayment(payload)
  // #endif
  // #ifdef MP-WEIXIN
  await uni.requestPayment({ provider: 'wxpay', timeStamp: payload.timeStamp, nonceStr: payload.nonceStr, package: payload.package, signType: payload.signType || 'RSA', paySign: payload.paySign })
  // #endif
  uni.showToast({ title: '支付结果确认中', icon: 'none' })
  return false
}

function rememberPendingPayment(payment: Payment) { uni.setStorageSync(pendingPaymentStorageKey, { paymentId: payment.id, orderId: payment.order_id }) }
function clearPendingPayment(orderId: string) {
  const stored = uni.getStorageSync(pendingPaymentStorageKey) as { orderId?: string } | null
  if (stored?.orderId === orderId) uni.removeStorageSync(pendingPaymentStorageKey)
}
async function pollPayment(paymentId: string, targetOrderId: string) {
  if (!auth.accessToken) return
  for (let attempt = 0; attempt < 12; attempt += 1) {
    try {
      const payment = await getPayment(auth.accessToken, paymentId)
      order.value = await getOrder(auth.accessToken, targetOrderId)
      await loadDelivery()
      if (payment.status === 'succeeded') {
        clearPendingPayment(targetOrderId)
        return openPaymentResult(payment)
      }
      if (['failed', 'closed', 'cancelled'].includes(payment.status)) {
        clearPendingPayment(targetOrderId)
        uni.showToast({ title: payment.status === 'failed' ? '支付未成功，请重新发起' : '支付单已关闭', icon: 'none' })
        return
      }
    } catch {
      // 临时网络失败继续查询，避免用户重复创建支付单。
    }
    if (attempt < 11) await new Promise((resolve) => setTimeout(resolve, 1500))
  }
  uni.showToast({ title: '支付结果仍在确认中，请稍后刷新', icon: 'none' })
}

function money(value: number) { return (value / 100).toFixed(2) }
function amountText(cash: number, points: number, fallback = '无需支付') { return [cash ? `¥${money(cash)}` : '', points ? `${points} 积分` : ''].filter(Boolean).join(' + ') || fallback }
function statusText(value: string) { return ({ pending_payment:'等待支付',pending_fulfillment:'商家准备中',fulfilled:'待确认',completed:'已完成',partially_refunded:'部分退款完成',refund_processing:'退款处理中',refunded:'退款完成',cancelled:'订单已取消',closed:'订单已关闭' } as Record<string,string>)[value] || '订单处理中' }
function statusIcon(value: string) { return ({ pending_payment:'付',pending_fulfillment:'备',fulfilled:'收',completed:'✓',partially_refunded:'退',refund_processing:'退',refunded:'退',cancelled:'停',closed:'关' } as Record<string,string>)[value] || '单' }
function statusDescription(value: Order) { if (value.status === 'pending_payment') return `请在有效期内完成${paymentText(value.cash_payment_method)}`; if (value.status === 'pending_fulfillment') return value.fulfillment_type === 'virtual_delivery' ? '虚拟内容正在准备交付' : '订单已支付，正在准备履约'; if (value.status === 'fulfilled') return '履约已完成，请核对后确认'; if (value.status === 'completed') return value.fulfillment_type === 'virtual_delivery' ? '订单已完成，感谢你的兑换' : '订单已完成，感谢你的购买'; return '订单状态和资产变化均可追踪' }
function fulfillmentText(value: string) { return ({logistics:'物流配送',no_logistics:'无需物流',virtual_delivery:'虚拟交付'} as Record<string,string>)[value] || '履约方式待确认' }
function fulfillmentStatusText(value: string) { return ({pending:'待履约',fulfilled:'已履约',shipped:'运输中',delivered:'已送达',completed:'已完成'} as Record<string,string>)[value] || '履约处理中' }
function paymentText(value: string) { return ({wallet:'余额全额支付',wechat:'在线现金支付',none:'无需现金支付'} as Record<string,string>)[value] || '支付方式待确认' }
function modeText(value: string) { return ({cash:'现金购买',points:'积分兑换',cash_points:'现金 + 积分'} as Record<string,string>)[value] || '购买方式待确认' }
function applyAfterSale(item: OrderItem) { if (order.value && item.after_sale_workflow.recommended_service_type) uni.navigateTo({ url: `/pages/after-sale-apply/index?orderId=${encodeURIComponent(order.value.id)}&itemId=${encodeURIComponent(item.id)}&type=${encodeURIComponent(item.after_sale_workflow.recommended_service_type)}` }) }
function writeReview(item: OrderItem) { if (!item.store) return; uni.navigateTo({ url: `/pages-store/review-edit?store_id=${encodeURIComponent(item.store.id)}&order_item_id=${encodeURIComponent(item.id)}` }) }
async function confirmOrder() { if (!auth.accessToken || !order.value) return; working.value = true; try { await completeOrder(auth.accessToken, order.value.id); order.value = await getOrder(auth.accessToken, order.value.id); uni.showToast({ title:'订单已完成', icon:'success' }) } catch (error) { uni.showToast({ title:error instanceof Error ? error.message : '确认失败', icon:'none' }) } finally { working.value = false } }
async function cancelUnpaidOrder() {
  if (!auth.accessToken || !order.value || working.value) return
  const confirmed = await uni.showModal({ title: '取消订单', content: '取消后将释放库存、积分与优惠券占用，确定取消该订单吗？', confirmText: '取消订单', confirmColor: '#FF3B30' })
  if (!confirmed.confirm) return
  working.value = true
  try {
    await cancelOrderRequest(auth.accessToken, order.value.id)
    order.value = await getOrder(auth.accessToken, order.value.id)
    uni.showToast({ title: '订单已取消', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '取消失败，请重试', icon: 'none' })
  } finally { working.value = false }
}
function goOrders() { uni.redirectTo({ url:'/pages/orders/index' }) }
function goProducts() { uni.reLaunch({ url:'/pages/products/index' }) }
function openPaymentResult(payment: Payment) { uni.navigateTo({ url: `/pages/payment-result/index?orderId=${encodeURIComponent(payment.order_id)}&paymentId=${encodeURIComponent(payment.id)}&status=success` }) }
</script>

<style scoped>
.page{padding-bottom:150rpx;background:#F4F6F4}.loading-card{height:360rpx}.status-hero{display:flex;align-items:center;gap:22rpx;padding:30rpx;background:linear-gradient(135deg,#fff,var(--tm-campus-yellow-soft))}.status-icon,.section-icon,.product-mark{display:flex;align-items:center;justify-content:center;flex:none}.status-icon{width:88rpx;height:88rpx;border-radius:27rpx;background:rgba(255,255,255,.22);box-shadow:none;color:#fff;font-size:21px;font-weight:900}.status-copy text{display:block}.status-copy text:first-child{color:#fff;font-size:19px;font-weight:900}.status-copy text:last-child{margin-top:7rpx;color:rgba(255,255,255,.88);font-size:14px}.address-card{display:flex;gap:18rpx;margin-top:18rpx;padding:24rpx}.section-icon{width:60rpx;height:60rpx;border-radius:19rpx;background:#E7F9EF;color:#08A152;font-weight:900}.section-title,.section-copy{display:block}.section-title{font-size:15px;font-weight:900}.section-copy{margin-top:6rpx;color:var(--tm-ink-500);font-size:13px;line-height:1.55}.section{margin-top:18rpx;padding:26rpx}.section-head,.kv{display:flex;align-items:center;justify-content:space-between;gap:20rpx}.section-head{padding-bottom:18rpx;border-bottom:1rpx solid var(--tm-line);font-size:15px;font-weight:900}.section-head text:last-child{color:var(--tm-ink-500);font-size:13px;font-weight:650}.product-row{display:flex;align-items:center;gap:17rpx;padding:22rpx 0;border-bottom:1rpx solid var(--tm-line)}.product-row:last-child{border-bottom:0}.product-mark{width:88rpx;height:88rpx;border-radius:23rpx;background:var(--tm-campus-yellow-soft);color:#8c6410;font-size:19px;font-weight:900}.product-main{min-width:0;flex:1}.product-name,.product-meta,.product-price{display:block}.product-name{font-size:14px;font-weight:900}.product-meta{margin-top:6rpx;color:var(--tm-ink-500);font-size:13px}.product-price{margin-top:8rpx;color:#08A152;font-size:14px;font-weight:900}.mini-action{height:54rpx;margin:0;padding:0 17rpx;border:1rpx solid var(--tm-brand-600);border-radius:999rpx;background:#fff;color:var(--tm-brand-700);font-size:13px;line-height:52rpx}.fulfillment-row{display:flex;gap:17rpx;padding-top:22rpx}.timeline-dot{width:18rpx;height:18rpx;margin-top:9rpx;border:5rpx solid #fff;border-radius:50%;background:#0BBF63;box-shadow:0 0 0 2rpx #0BBF63}.kv{padding:13rpx 0;color:var(--tm-ink-700);font-size:14px}.kv text:last-child{text-align:right}.kv.discount{color:#08A152}.kv.total{margin-top:8rpx;padding-top:20rpx;border-top:1rpx solid var(--tm-line);color:var(--tm-ink-900);font-size:15px;font-weight:900}.order-info{margin-bottom:12rpx}.bottom-actions{position:fixed;z-index:20;right:0;bottom:0;left:0;display:grid;grid-template-columns:1fr 1.6fr;gap:14rpx;padding:18rpx 28rpx calc(18rpx + env(safe-area-inset-bottom));border-top:1rpx solid var(--tm-line);background:rgba(255,255,255,.96);backdrop-filter:blur(16px)}.bottom-actions button,.empty-card button{height:78rpx;margin:0;border-radius:20rpx;font-size:14px;font-weight:900;line-height:76rpx}.secondary{border:1rpx solid transparent;background:#F2F4F3;color:#767C85}.primary{background:linear-gradient(135deg,#12D978,#08A152);box-shadow:0 12rpx 28rpx rgba(11,191,99,.22);color:#fff}.empty-card{padding:80rpx 30rpx;text-align:center}.empty-card text{display:block;margin-bottom:24rpx;font-size:15px;font-weight:900}.empty-card .primary{width:280rpx;margin:0 auto}.tm-panel{border-color:rgba(23,26,23,.07);border-radius:28rpx;box-shadow:0 12rpx 34rpx rgba(23,26,23,.06)}
.after-sale-note{display:block;margin-top:8rpx;color:var(--tm-ink-500);font-size:12px;line-height:1.45}
.pickup-code{display:block;margin-top:6rpx;color:#08A152;font-size:20px;font-weight:900;letter-spacing:4rpx}
.preorder-icon{background:#FFF7E6;color:#AD6800}
.keycard{margin-top:18rpx;padding:26rpx;border:1rpx solid #BFEBD5;border-radius:26rpx;background:linear-gradient(160deg,#F4FCF8,#FFFFFF)}
.keycard-head{display:flex;align-items:center;gap:16rpx}
.keycard-ico{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;border-radius:20rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:26rpx;font-weight:900;flex:none}
.keycard-copy{display:flex;flex:1;min-width:0;flex-direction:column;gap:6rpx}
.keycard-title{font-size:30rpx;font-weight:800;color:#0B3B2A}
.keycard-sub{color:#5C7D6E;font-size:22rpx}
.keycard-state{padding:6rpx 16rpx;border-radius:999rpx;background:#E7F9EF;color:#08A152;font-size:21rpx;font-weight:700;flex:none}
.key-block{margin-top:20rpx;padding:18rpx 20rpx 20rpx;border-radius:20rpx;background:#fff;border:1rpx solid #E6F3EC}
.key-toast{position:fixed;z-index:100;top:calc(var(--status-bar-height, 0px) + 54px);left:50%;transform:translateX(-50%);padding:16rpx 28rpx;border-radius:40rpx;background:#163f35;color:#fff;font-size:25rpx;white-space:nowrap;pointer-events:none}
.key-block-title{display:block;margin-bottom:8rpx;color:#08A152;font-size:23rpx;font-weight:800}
.key-row{display:flex;align-items:center;gap:14rpx;padding:14rpx 0;border-bottom:1rpx solid #F1F6F3}
.key-row:last-of-type{border-bottom:0}
.key-label{width:130rpx;color:#767C85;font-size:23rpx;flex:none}
.key-value{flex:1;min-width:0;color:#191B1F;font-size:26rpx;font-weight:700;word-break:break-all}
.key-act{height:52rpx;margin:0;padding:0 18rpx;border:1rpx solid #D7ECE1;border-radius:999rpx;background:#fff;color:#08A152;font-size:22rpx;line-height:50rpx;flex:none}
.key-act::after{border:0}
.key-act.primary{background:linear-gradient(135deg,#12D978,#08A152);border-color:transparent;color:#fff;font-weight:700}
.key-copy{height:68rpx;margin:16rpx 0 0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:26rpx;font-weight:800;line-height:68rpx}
.key-copy::after{border:0}
.key-note{display:block;margin-top:16rpx;color:#5B6068;font-size:23rpx;line-height:1.6}
.key-hint{display:block;margin-top:12rpx;color:#9AA0A6;font-size:21rpx;line-height:1.55}
.keycard.pending .keycard-ico{background:linear-gradient(135deg,#9AA0A6,#6B7280)}
.keycard.pending .keycard-title{color:#3B4048}
.keycard-state.pending{background:#F2F4F3;color:#767C85}
.key-refresh{height:68rpx;margin:16rpx 0 0;border-radius:999rpx;background:#F2F4F3;color:#3B4048;font-size:26rpx;font-weight:700;line-height:68rpx}
.key-refresh::after{border:0}
.stockout{margin-top:18rpx;padding:26rpx;border:1rpx solid #FDE2C4;border-radius:26rpx;background:linear-gradient(160deg,#FFF9F2,#FFFFFF)}
.stockout-head{display:flex;align-items:center;gap:16rpx}
.stockout-ico{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;border-radius:20rpx;background:linear-gradient(135deg,#FFB44D,#F2620A);color:#fff;font-size:26rpx;font-weight:900;flex:none}
.stockout-copy{display:flex;flex:1;min-width:0;flex-direction:column;gap:6rpx}
.stockout-title{font-size:30rpx;font-weight:800;color:#5C3A0B}
.stockout-sub{color:#8A6100;font-size:22rpx}
.stockout-note{display:block;margin-top:16rpx;color:#767C85;font-size:23rpx;line-height:1.6}
.stockout-btn{height:68rpx;margin:20rpx 0 0;border:1rpx solid #F2620A;border-radius:999rpx;background:#fff;color:#C2530A;font-size:26rpx;font-weight:700;line-height:66rpx}
.stockout-btn::after{border:0}
.page{background:#F4F6F4;color:#191B1F}
.tm-panel,.empty-card{border:1rpx solid var(--tm-line);border-radius:var(--tm-radius-lg);box-shadow:var(--tm-shadow-sm);background:var(--tm-surface)}
.status-hero{border-color:rgba(11,191,99,.18);background:linear-gradient(145deg,#12D978,#08A152);box-shadow:0 14rpx 34rpx rgba(11,191,99,.26)}
.address-card{background:var(--tm-surface)}.section{background:var(--tm-surface)}.product-mark{background:#E7F9EF;color:#08A152}
.mini-action{border:1rpx solid #0BBF63;background:#fff;color:#08A152}
.timeline-dot{border-color:var(--tm-surface);background:#0BBF63;box-shadow:0 0 0 2rpx #0BBF63}
.bottom-actions{z-index:var(--tm-z-bottom-action);border-top:1rpx solid var(--tm-line);background:rgba(255,255,255,.96);box-shadow:0 -8rpx 24rpx rgba(7,26,51,.06);padding-bottom:calc(18rpx + env(safe-area-inset-bottom))}
.bottom-actions button{border:1rpx solid transparent;box-shadow:none}.secondary{border-color:transparent;background:#F2F4F3;color:#767C85}.primary{background:linear-gradient(135deg,#12D978,#08A152);color:#fff}.primary[disabled],.mini-action[disabled]{opacity:.46;filter:saturate(.55)}
.error-card{border-color:rgba(255,59,48,.2);background:#FFEEEA}.error-card small{display:block;margin:10rpx 0 20rpx;color:#767C85;font-size:13px}
.rider-card{display:flex;align-items:center;gap:18rpx;margin-top:8rpx;padding:20rpx;border-radius:20rpx;background:#F2FBF6}.rider-avatar{display:flex;align-items:center;justify-content:center;width:72rpx;height:72rpx;border-radius:22rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:20px;font-weight:900;flex:none}.rider-main{min-width:0;flex:1}.rider-name,.rider-meta{display:block}.rider-name{font-size:15px;font-weight:900}.rider-meta{margin-top:6rpx;color:var(--tm-ink-500);font-size:12px}.rider-call{height:60rpx;margin:0;padding:0 22rpx;border:1rpx solid #0BBF63;border-radius:999rpx;background:#fff;color:#08A152;font-size:13px;line-height:58rpx;flex:none}.tl-row{display:flex;gap:18rpx;padding-top:22rpx}.tl-row:first-of-type{padding-top:24rpx}.tl-dot{width:18rpx;height:18rpx;margin-top:9rpx;border:5rpx solid var(--tm-surface);border-radius:50%;background:#C9CDD3;box-shadow:0 0 0 2rpx #C9CDD3;flex:none}.tl-row.done .tl-dot{background:#0BBF63;box-shadow:0 0 0 2rpx #0BBF63}.tl-row.current .tl-dot{background:#08A152;box-shadow:0 0 0 2rpx #08A152,0 0 0 6rpx rgba(8,161,82,.18)}.tl-content{min-width:0;flex:1}.tl-label,.tl-time{display:block}.tl-label{font-size:14px;font-weight:800;color:var(--tm-ink-500)}.tl-row.done .tl-label{color:var(--tm-ink-900)}.tl-row.current .tl-label{color:#08A152}.tl-time{margin-top:5rpx;color:var(--tm-ink-500);font-size:12px}
</style>

<style scoped>
@import "../../styles/orders-v2.css";
</style>
