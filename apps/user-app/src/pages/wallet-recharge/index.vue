<template>
  <view class="mine-page recharge-page">
    <MineSkyHeader title="余额充值" compact />
    <view class="mine-body">
      <ModulePlaceholder v-if="modules.resolved && (!moduleEnabled || modules.reviewing)" code="module_wallet_recharge" />
      <view v-else-if="!modules.resolved" class="mp-skeleton">
        <view class="tm-skeleton" style="height: 220rpx; border-radius: 24rpx; margin: 24rpx 4rpx;" />
        <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 4rpx;" />
      </view>
      <template v-else>
        <!-- 当前余额 -->
        <view class="mine-card bal-card">
          <image class="bal-art" src="/static/mine/account/recharge.jpg" mode="aspectFit" />
          <view class="bal-main">
            <view class="bal-top">
              <text class="bal-label">当前余额</text>
              <text class="mine-pill">余额无有效期</text>
            </view>
            <text class="bal-amount">{{ wallet ? `¥${money(wallet.available_amount)}` : '—' }}</text>
            <text class="bal-tip">{{ wallet ? '可用于商城现金部分的全额支付。' : '余额信息暂不可用，请重试加载' }}</text>
          </view>
          <button v-if="returnToCheckout" class="return-checkout" @click="backToCheckout">返回结算</button>
        </view>

        <view v-if="loading && !wallet" class="state-card" role="status" aria-live="polite"><text class="state-title">正在加载充值信息…</text><text class="state-copy">余额和充值记录马上就会显示。</text></view>
        <view v-if="loadError" class="state-card error-state"><text class="state-title">充值信息加载失败</text><text class="state-copy">{{ loadError }}</text><button class="state-action" @click="load">重新加载</button></view>

        <view v-if="onlineRecharge" class="online-result" :class="`result-${onlineRecharge.status}`">
          <view class="result-head"><view><text class="result-title">线上充值结果</text><text class="result-no">充值单号 {{ onlineRecharge.recharge_no }}</text></view><text class="result-status">{{ statusText(onlineRecharge.status) }}</text></view>
          <text class="result-amount">¥{{ money(onlineRecharge.amount_cents) }}</text>
          <text class="result-copy">{{ onlineResultText }}</text>
          <view class="result-actions"><button v-if="isOnlinePending" class="mine-btn-primary" :loading="onlinePaying" @click="continueOnlinePayment">继续支付</button><button class="mine-btn-ghost" :loading="onlinePolling" @click="pollOnlineRecharge()">{{ onlinePolling ? '查询中…' : '刷新结果' }}</button><button class="mine-btn-ghost" @click="clearOnlineResult">返回充值</button></view>
        </view>

        <!-- 充值方式 -->
        <view class="method-row">
          <view v-for="item in methods" :key="item.code" class="method-card" :class="{ on: method === item.code }" @click="method = item.code">
            <image class="method-ic" :src="item.icon" mode="aspectFit" />
            <text class="method-label">{{ item.label }}</text>
            <image v-if="method === item.code" class="method-check" src="/static/mine/check-white.svg" mode="aspectFit" />
          </view>
        </view>

        <view class="mine-card form-card">
          <view v-if="actionError" class="action-error" role="alert"><text>{{ actionError }}</text><button aria-label="关闭充值错误提示" @click="actionError = ''">知道了</button></view>

          <template v-if="method === 'card_code'">
            <view class="redeem">
              <image class="redeem-art" src="/static/mine/account/voucher.jpg" mode="aspectFit" />
              <view class="redeem-main">
                <text class="redeem-title">卡密兑换</text>
                <text class="redeem-desc">校验成功后立即到账，每张卡密仅限一次。</text>
              </view>
            </view>
            <view class="card-input">
              <image class="card-input-ic" src="/static/mine/card-muted.svg" mode="aspectFit" />
              <input v-model="cardCode" class="card-input-el" maxlength="80" placeholder="请输入充值卡密" placeholder-style="color:#AEB3BB" />
            </view>
            <button class="mine-btn-primary submit" :loading="submitting" @click="submitCard">立即兑换</button>
          </template>

          <template v-else-if="method === 'online'">
            <text class="form-title">线上支付充值</text><text class="form-desc">选择金额后使用在线支付。支付回调成功才会增加余额，请勿重复付款。</text>
            <view class="frow-label">充值金额</view>
            <view class="chip-pick"><view v-for="item in presets" :key="item" class="chip" :class="{ on: amountYuan === String(item) }" @click="amountYuan = String(item)">¥{{ item }}</view></view>
            <view class="frow-label">自定义</view>
            <input v-model="amountYuan" class="input" type="digit" placeholder="输入金额，最低 1 元，最高 50000 元" placeholder-style="color:#AEB3BB" />
            <view
              v-for="item in scenePaymentOptions('wallet_recharge')"
              :key="item.code"
              class="pay-row"
              :class="{ disabled: !item.enabled }"
              @click="pickOnlinePaymentMethod(item)"
            >
              <text class="pay-label">{{ item.label }}</text>
              <text class="pay-value">{{ item.subtitle || item.reason }}</text>
              <image v-if="onlinePaymentMethod === item.code" class="pay-check" src="/static/mine/check-white.svg" mode="aspectFit" />
            </view>
            <view class="tip-card">充值即时到账；余额可用于校园闲置担保交易，确认收货后结算给卖家。</view>
            <button class="mine-btn-primary submit" :loading="submitting || onlinePaying" :disabled="onlinePaying" @click="submitOnline">{{ onlineRecharge && isOnlinePending ? '继续在线支付' : `确认充值 ¥${amountYuan || '0'}` }}</button>
          </template>

          <template v-else>
            <text class="form-title">线下转账充值</text><text class="form-desc">完成线下转账后提交付款信息与凭证，财务核验通过后到账。</text>
            <input v-model="amountYuan" class="input" type="digit" placeholder="充值金额（元）" placeholder-style="color:#AEB3BB" />
            <input v-model="payerName" class="input" placeholder="付款人姓名" placeholder-style="color:#AEB3BB" maxlength="80" />
            <input v-model="offlineReference" class="input" placeholder="转账单号（选填）" placeholder-style="color:#AEB3BB" maxlength="120" />
            <textarea v-model="note" class="textarea" placeholder="付款时间、收款账户或其他说明（选填）" placeholder-style="color:#AEB3BB" maxlength="500" />
            <view class="proofs"><view v-for="proof in proofs" :key="proof.fileId" class="proof"><image :src="proof.previewUrl" mode="aspectFill" /><text @click="removeProof(proof.fileId)">删除</text></view><view v-if="proofs.length < 6" class="add-proof" @click="addProof"><text>＋</text><small>上传付款凭证</small></view></view>
            <view class="review-note">至少上传 1 张清晰付款凭证；审核期间不会提前增加余额。</view>
            <button class="mine-btn-primary submit" :loading="submitting" @click="submitOffline">提交财务审核</button>
          </template>
        </view>

        <!-- 充值记录 -->
        <view class="mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">充值记录</text>
            <text class="rec-more">最近50笔 ›</text>
          </view>
          <view v-for="item in recharges" :key="item.id" class="rec-row">
            <view class="rec-main">
              <text class="rec-title">{{ methodText(item.method) }} · ¥{{ money(item.amount_cents) }}</text>
              <text class="rec-time">{{ formatTime(item.created_at) }} · {{ item.recharge_no }}</text>
              <text v-if="item.review_note" class="rec-note">审核说明：{{ item.review_note }}</text>
            </view>
            <text class="rec-status" :class="item.status">{{ statusText(item.status) }}</text>
          </view>
          <view v-if="!loading && !loadError && !recharges.length" class="rec-empty">
            <image class="rec-empty-art" src="/static/study-ui/empty-box.png" mode="aspectFit" />
            <text class="rec-empty-text">暂无充值记录</text>
          </view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatTime } from '@/utils/dateTime'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { createRechargePayment, createWalletRecharge, getWalletAccount, getWalletRecharge, listWalletRecharges, type RechargeMethod, type WalletAccount, type WalletRecharge } from '@/api/assets'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { clientPlatform } from '@/platform/runtime'
import { invokeWechatJsapiPayment } from '@/platform/wechatPay'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useModulesStore } from '@/stores/modules'
import { defaultSceneMethod, scenePaymentOptions } from '@/platform/scenePayment'
import type { ScenePaymentChannel } from '@/platform/capabilities'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_wallet_recharge'))

const auth = useAuthStore()
const methods = [{ code: 'card_code' as const, label: '卡密兑换', icon: '/static/mine/svc/point-gift.svg' }, { code: 'online' as const, label: '线上支付', icon: '/static/mine/svc/module-wallet.svg' }, { code: 'offline' as const, label: '线下支付', icon: '/static/mine/svc/wallet-store.svg' }]
const method = ref<RechargeMethod>('card_code')
const onlinePaymentMethod = ref<'wechat' | 'saobei' | ''>('')
const wallet = ref<WalletAccount | null>(null)
const recharges = ref<WalletRecharge[]>([])
const cardCode = ref('')
const amountYuan = ref('100')
const payerName = ref('')
const offlineReference = ref('')
const note = ref('')
const proofs = ref<Array<{ fileId: string; previewUrl: string }>>([])
const submitting = ref(false)
const presets = [20, 50, 100, 200, 500, 1000]
const loading = ref(false)
const loadError = ref('')
const actionError = ref('')
const onlineRecharge = ref<WalletRecharge | null>(null)
const onlinePaying = ref(false)
const onlinePolling = ref(false)
const onlineIntentKey = ref('')
const onlineIntentAmount = ref(0)
const onlinePaymentKey = ref('')
const onlinePaymentId = ref('')
const returnToCheckout = ref(false)
const checkoutReturnUrl = '/pages/checkout/index'
const onlineIntentStorageKey = 'task_mall_wallet_recharge_intent'
const isOnlinePending = computed(() => onlineRecharge.value?.status === 'pending_payment')
const onlineResultText = computed(() => {
  if (!onlineRecharge.value) return ''
  return ({ pending_payment: '充值单已创建，支付成功后余额才会到账。你可以继续支付或刷新结果。', succeeded: '充值已到账，余额已更新。', expired: '充值单已过期，未增加余额，请重新发起充值。', cancelled: '支付已取消，充值单已关闭，请重新发起充值。', rejected: onlineRecharge.value.review_note || '充值未完成，请重新发起。' } as Record<string, string>)[onlineRecharge.value.status] || '正在确认充值结果，请稍后刷新。'
})

onLoad((query) => { returnToCheckout.value = query?.returnTo === 'checkout' })
onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value || modules.reviewing) return
  const selectedAvailable = scenePaymentOptions('wallet_recharge').some(item => item.code === onlinePaymentMethod.value && item.enabled)
  if (!selectedAvailable) {
    const defaultMethod = defaultSceneMethod('wallet_recharge')
    onlinePaymentMethod.value = defaultMethod === 'wechat' || defaultMethod === 'saobei' ? defaultMethod : ''
  }
  await load()
  await resumeOnlineIntent()
})
function pickOnlinePaymentMethod(item: ScenePaymentChannel) {
  if (!item.enabled) { uni.showToast({ title: item.reason || '该支付方式暂不可用', icon: 'none' }); return }
  if (item.code === 'wechat' || item.code === 'saobei') onlinePaymentMethod.value = item.code
}
async function load() {
  if (!auth.isAuthenticated) return navigateToLogin()
  loading.value = true
  loadError.value = ''
  try { [wallet.value, recharges.value] = await Promise.all([getWalletAccount(auth.accessToken), listWalletRecharges(auth.accessToken).then((r) => r.items)]) }
  catch (error) { loadError.value = error instanceof Error ? error.message : '请稍后重试。'; toast(error, '充值信息加载失败') }
  finally { loading.value = false }
}
function cents() { const value = Math.round(Number(amountYuan.value) * 100); if (!Number.isFinite(value) || value < 100 || value > 5000000) throw new Error('充值金额需为 1 至 50000 元'); return value }
async function submitCard() { if (!cardCode.value.trim()) return uni.showToast({ title: '请输入充值卡密', icon: 'none' }); await submit(async () => { await createWalletRecharge(auth.accessToken, { method: 'card_code', card_code: cardCode.value.trim() }); cardCode.value = ''; uni.showToast({ title: '兑换成功，余额已到账', icon: 'success' }) }) }
async function submitOnline() {
  if (!onlinePaymentMethod.value) { actionError.value = '请选择可用的支付方式'; return }
  if (onlineRecharge.value?.status === 'succeeded' || ['expired', 'rejected'].includes(onlineRecharge.value?.status || '')) clearOnlineResult()
  await submit(async () => {
    const amount = cents()
    ensureOnlineIntent(amount)
    const existing = onlineRecharge.value && onlineRecharge.value.status === 'pending_payment' && onlineRecharge.value.amount_cents === amount ? onlineRecharge.value : null
    const recharge = existing || await createWalletRecharge(auth.accessToken, { method: 'online', amount_cents: amount }, onlineIntentKey.value)
    onlineRecharge.value = recharge
    persistOnlineIntent(recharge.id)
    if (recharge.status !== 'pending_payment') return
    await continueOnlinePayment()
  })
}

async function continueOnlinePayment() {
  if (!auth.accessToken || !onlineRecharge.value || onlineRecharge.value.status !== 'pending_payment' || onlinePaying.value) return
  const paymentMethod = onlinePaymentMethod.value
  if (!paymentMethod) { actionError.value = '请选择可用的支付方式'; return }
  onlinePaying.value = true
  try {
    if (!onlinePaymentKey.value || onlinePaymentId.value === '') onlinePaymentKey.value = `recharge-pay-${onlineRecharge.value.id}-${Date.now()}-${Math.random().toString(36).slice(2)}`
    const payment = await createRechargePayment(auth.accessToken, onlineRecharge.value.id, clientPlatform, onlinePaymentKey.value, paymentMethod)
    onlinePaymentId.value = payment.id
    persistOnlineIntent(onlineRecharge.value.id, payment.id)
    if (['failed', 'closed', 'cancelled'].includes(payment.status)) {
      onlinePaymentKey.value = ''
      onlinePaymentId.value = ''
      throw new Error('支付单未成功，请点击继续支付重试')
    }
    const payload = payment.client_payload
    if (payment.status === 'succeeded') return await pollOnlineRecharge(1)
    if (!payload) throw new Error('支付参数生成失败')
    if (payload.sandbox) { uni.showToast({ title: '本地模拟支付单已创建，请查询结果', icon: 'none' }); return await pollOnlineRecharge() }
    if (payload.kind === 'saobei_h5' || payload.kind === 'saobei_mini' || payload.kind === 'saobei_jsapi') {
      await invokeSaobeiPayment(payload)
      uni.showToast({ title: '支付结果确认中', icon: 'none' })
      return await pollOnlineRecharge()
    }
    if (payload.kind === 'mweb') {
      /* #ifdef H5 */
      const returnUrl = new URL(window.location.href)
      returnUrl.searchParams.set('resumeRecharge', onlineRecharge.value.id)
      const separator = payload.mweb_url.includes('?') ? '&' : '?'
      window.location.assign(`${payload.mweb_url}${separator}redirect_url=${encodeURIComponent(returnUrl.toString())}`)
      /* #endif */
      return
    }
    /* #ifdef H5 */
    // 公众号内：kind 为 jsapi，先唤起微信收银台，再由下方轮询确认到账。
    if (payload.kind === 'jsapi') await invokeWechatJsapiPayment(payload)
    /* #endif */
    /* #ifdef MP-WEIXIN */
    await uni.requestPayment({ provider: 'wxpay', timeStamp: payload.timeStamp, nonceStr: payload.nonceStr, package: payload.package, signType: payload.signType || 'RSA', paySign: payload.paySign })
    /* #endif */
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
    await pollOnlineRecharge()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : '支付未完成，可稍后继续支付'
    toast(error, '支付未完成，可稍后继续支付')
    if (onlineRecharge.value) await refreshOnlineRecharge(onlineRecharge.value.id)
  } finally { onlinePaying.value = false }
}

async function pollOnlineRecharge(maxAttempts = 10) {
  if (!auth.accessToken || !onlineRecharge.value || onlinePolling.value) return
  onlinePolling.value = true
  try {
    for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
      const current = await refreshOnlineRecharge(onlineRecharge.value.id)
      if (['succeeded', 'expired', 'cancelled', 'rejected'].includes(current.status)) {
        await load()
        if (current.status === 'succeeded') uni.showToast({ title: '充值已到账', icon: 'success' })
        return current
      }
      if (attempt < maxAttempts - 1) await new Promise((resolve) => setTimeout(resolve, 1500))
    }
    uni.showToast({ title: '结果仍在确认中，请稍后刷新', icon: 'none' })
  } catch (error) { toast(error, '查询充值结果失败，请重试') }
  finally { onlinePolling.value = false }
}

async function refreshOnlineRecharge(id: string) {
  if (!auth.accessToken) throw new Error('登录状态已失效，请重新登录')
  const recharge = await getWalletRecharge(auth.accessToken, id)
  onlineRecharge.value = recharge
  return recharge
}

async function resumeOnlineIntent() {
  const stored = uni.getStorageSync(onlineIntentStorageKey) as { rechargeId?: string; paymentId?: string; key?: string; amount?: number } | null
  if (!stored?.rechargeId || !auth.accessToken) return
  onlineIntentKey.value = stored.key || ''
  onlineIntentAmount.value = stored.amount || 0
  onlinePaymentId.value = stored.paymentId || ''
  try {
    const recharge = await refreshOnlineRecharge(stored.rechargeId)
    if (['succeeded', 'expired', 'cancelled', 'rejected'].includes(recharge.status)) uni.removeStorageSync(onlineIntentStorageKey)
  } catch { /* 页面仍可通过充值记录查看，并由用户点击重试 */ }
}

function ensureOnlineIntent(amount: number) {
  if (!onlineIntentKey.value || onlineIntentAmount.value !== amount) {
    onlineIntentKey.value = `recharge-${Date.now()}-${Math.random().toString(36).slice(2)}`
    onlineIntentAmount.value = amount
    onlinePaymentKey.value = ''
    onlinePaymentId.value = ''
  }
  persistOnlineIntent(onlineRecharge.value?.id)
}
function persistOnlineIntent(rechargeId?: string, paymentId?: string) { uni.setStorageSync(onlineIntentStorageKey, { key: onlineIntentKey.value, amount: onlineIntentAmount.value, rechargeId: rechargeId || onlineRecharge.value?.id, paymentId: paymentId || onlinePaymentId.value }) }
function clearOnlineResult() { onlineRecharge.value = null; onlinePaymentId.value = ''; onlinePaymentKey.value = ''; onlineIntentKey.value = ''; onlineIntentAmount.value = 0; uni.removeStorageSync(onlineIntentStorageKey) }
function backToCheckout() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack({ delta: 1 })
    return
  }
  uni.redirectTo({ url: checkoutReturnUrl })
}
async function addProof() { if (!auth.accessToken) return; try { proofs.value.push(await chooseAndUploadPrivateImage(auth.accessToken, 'offline_recharge')) } catch (error) { toast(error, '凭证上传失败') } }
function removeProof(id: string) { proofs.value = proofs.value.filter((item) => item.fileId !== id) }
async function submitOffline() { if (!payerName.value.trim()) return uni.showToast({ title: '请填写付款人姓名', icon: 'none' }); if (!proofs.value.length) return uni.showToast({ title: '请上传付款凭证', icon: 'none' }); await submit(async () => { await createWalletRecharge(auth.accessToken, { method: 'offline', amount_cents: cents(), payer_name: payerName.value.trim(), offline_reference: offlineReference.value.trim() || undefined, note: note.value.trim() || undefined, offline_proof_file_ids: proofs.value.map((item) => item.fileId) }); payerName.value = ''; offlineReference.value = ''; note.value = ''; proofs.value = []; uni.showToast({ title: '已提交财务审核', icon: 'success' }) }) }
async function submit(action: () => Promise<void>) { if (submitting.value) return; submitting.value = true; actionError.value = ''; try { await action(); await load() } catch (error) { actionError.value = error instanceof Error ? error.message : '充值操作失败，请稍后重试'; toast(error, '充值操作失败') } finally { submitting.value = false } }
function money(value: number) { return (value / 100).toFixed(2) }
function methodText(value: string) { return ({ card_code: '卡密兑换', online: '线上支付', offline: '线下支付' } as Record<string,string>)[value] || '余额充值' }
function statusText(value: string) { return ({ pending_payment: '待支付', pending_review: '待审核', succeeded: '已到账', rejected: '已拒绝', expired: '已过期', cancelled: '已取消' } as Record<string,string>)[value] || '处理中' }
function toast(error: unknown, fallback: string) { uni.showToast({ title: error instanceof Error ? error.message : fallback, icon: 'none' }) }
</script>

<style scoped>
/* 余额充值：蓝天头图 + 当前余额白卡 + 三宫格充值方式 + 兑换面板 + 充值记录，390 设计稿数值 ×2 = rpx。 */
.recharge-page {
  padding-bottom: 60rpx;
}

.mine-body {
  padding-bottom: 20rpx;
}

/* 当前余额 */
.bal-card {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12rpx;
  padding: 24rpx 26rpx 24rpx 10rpx;
}

.bal-art {
  mix-blend-mode: multiply;
  width: 148rpx;
  height: 148rpx;
  flex: none;
}

.bal-main {
  min-width: 0;
  flex: 1;
}

.bal-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
}

.bal-label {
  color: #7c8580;
  font-size: 23rpx;
}

.bal-amount {
  display: block;
  margin-top: 4rpx;
  color: #161d18;
  font-size: 60rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -1rpx;
  line-height: 1.16;
}

.bal-tip {
  display: block;
  margin-top: 8rpx;
  color: #9aa3a0;
  font-size: 21rpx;
  line-height: 1.5;
}

.return-checkout {
  height: 56rpx;
  flex: none;
  margin: 0 0 0 8rpx;
  padding: 0 22rpx;
  border: 2rpx solid #0bbf63;
  border-radius: 28rpx;
  background: #fff;
  color: #08a152;
  font-size: 22rpx;
  font-weight: 700;
  line-height: 52rpx;
}

.return-checkout::after {
  border: 0;
}

/* 充值方式 */
.method-row {
  display: flex;
  gap: 14rpx;
  margin: 20rpx 0;
}

.method-card {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
  flex-direction: column;
  gap: 10rpx;
  padding: 26rpx 8rpx 22rpx;
  border: 2rpx solid transparent;
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 12rpx 32rpx rgba(20, 30, 24, .05);
}

.method-card.on {
  border-color: #0bbf63;
  background: #edfcf3;
  box-shadow: 0 10rpx 28rpx rgba(11, 191, 99, .14);
}

.method-ic {
  width: 48rpx;
  height: 48rpx;
}

.method-label {
  color: #161d18;
  font-size: 24rpx;
  font-weight: 600;
  white-space: nowrap;
}

.method-card.on .method-label {
  color: #08a152;
  font-weight: 700;
}

.method-check {
  position: absolute;
  top: -2rpx;
  right: -2rpx;
  width: 34rpx;
  height: 34rpx;
}

/* 表单卡 */
.form-card {
  padding: 26rpx 28rpx 30rpx;
}

.form-title {
  display: block;
  color: #161d18;
  font-size: 30rpx;
  font-weight: 700;
}

.form-desc {
  display: block;
  margin-top: 10rpx;
  color: #7c8580;
  font-size: 23rpx;
  line-height: 1.55;
}

.input,
.textarea {
  box-sizing: border-box;
  width: 100%;
  margin-top: 18rpx;
  padding: 0 24rpx;
  border: 2rpx solid #edefef;
  border-radius: 22rpx;
  background: #f7f9f8;
  color: #161d18;
  font-size: 26rpx;
}

.input::placeholder,
.textarea::placeholder,
.card-input-el::placeholder {
  color: #aeb3bb;
}

.input {
  height: 84rpx;
}

.textarea {
  height: 160rpx;
  padding-top: 20rpx;
}

.submit {
  margin-top: 26rpx;
}

/* 卡密兑换面板 */
.redeem {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.redeem-art {
  border-radius: 14rpx;
  width: 112rpx;
  height: 112rpx;
  flex: none;
}

.redeem-main {
  min-width: 0;
  flex: 1;
}

.redeem-title {
  display: block;
  color: #161d18;
  font-size: 31rpx;
  font-weight: 800;
}

.redeem-desc {
  display: block;
  margin-top: 8rpx;
  color: #7c8580;
  font-size: 22rpx;
  line-height: 1.5;
}

.card-input {
  display: flex;
  align-items: center;
  gap: 14rpx;
  box-sizing: border-box;
  height: 88rpx;
  margin-top: 24rpx;
  padding: 0 24rpx;
  border: 2rpx solid #edefef;
  border-radius: 24rpx;
  background: #f7f9f8;
}

.card-input-ic {
  width: 34rpx;
  height: 34rpx;
  flex: none;
}

.card-input-el {
  min-width: 0;
  flex: 1;
  height: 84rpx;
  color: #161d18;
  font-size: 26rpx;
}

/* 金额 chip */
.frow-label {
  display: block;
  margin-top: 24rpx;
  color: #161d18;
  font-size: 25rpx;
  font-weight: 600;
}

.chip-pick {
  display: flex;
  flex-wrap: wrap;
  gap: 16rpx;
  margin-top: 14rpx;
}

.chip {
  height: 64rpx;
  padding: 0 28rpx;
  border: 2rpx solid #edefef;
  border-radius: 32rpx;
  background: #f7f9f8;
  color: #7c8580;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 60rpx;
}

.chip.on {
  border-color: #0bbf63;
  background: #e7f9ef;
  color: #08a152;
}

/* 支付方式行 */
.pay-row {
  display: flex;
  align-items: center;
  gap: 14rpx;
  margin-top: 24rpx;
  padding: 24rpx 0;
  border-top: 1rpx solid #edefef;
}

.pay-label {
  flex: 1;
  color: #161d18;
  font-size: 26rpx;
  font-weight: 600;
}

.pay-value {
  color: #161d18;
  font-size: 26rpx;
  font-weight: 600;
}

.pay-check {
  width: 36rpx;
  height: 36rpx;
  flex: none;
}

.pay-row.disabled {
  opacity: .45;
}

.tip-card {
  margin-top: 20rpx;
  padding: 22rpx 24rpx;
  border-radius: 22rpx;
  background: #f7f9f8;
  color: #7c8580;
  font-size: 22rpx;
  line-height: 1.6;
}

/* 充值记录 */
.rec-more {
  color: #9aa3a0;
  font-size: 22rpx;
}

.rec-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16rpx;
  padding: 22rpx 28rpx;
}

.rec-row + .rec-row {
  border-top: 1rpx solid #f1f4f2;
}

.rec-main {
  min-width: 0;
  flex: 1;
}

.rec-title {
  display: block;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 600;
}

.rec-time,
.rec-note {
  display: block;
  margin-top: 8rpx;
  color: #9aa3a0;
  font-size: 21rpx;
  line-height: 1.4;
}

.rec-status {
  flex: none;
  padding: 6rpx 16rpx;
  border-radius: 999rpx;
  background: #f7f9f8;
  color: #7c8580;
  font-size: 21rpx;
  white-space: nowrap;
}

.rec-status.succeeded {
  background: #e7f9ef;
  color: #08a152;
}

.rec-status.pending_review,
.rec-status.pending_payment {
  background: #fff2e5;
  color: #f2620a;
}

.rec-status.rejected {
  background: #ffeeea;
  color: #ff2442;
}

.rec-empty {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 30rpx 40rpx 48rpx;
}

.rec-empty-art {
  width: 260rpx;
  height: 220rpx;
}

.rec-empty-text {
  margin-top: 14rpx;
  color: #9aa3a0;
  font-size: 24rpx;
}

/* 线上充值结果 */
.online-result {
  margin: 20rpx 0 0;
  padding: 26rpx;
  border-radius: 28rpx;
  background: #e7f9ef;
}

.result-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16rpx;
}

.result-title {
  display: block;
  color: #161d18;
  font-size: 28rpx;
  font-weight: 700;
}

.result-no {
  display: block;
  margin-top: 6rpx;
  color: #7c8580;
  font-size: 21rpx;
}

.result-status {
  padding: 8rpx 16rpx;
  border-radius: 999rpx;
  background: #0bbf63;
  color: #fff;
  font-size: 22rpx;
  font-weight: 700;
}

.result-amount {
  display: block;
  margin-top: 22rpx;
  color: #08a152;
  font-size: 36rpx;
  font-weight: 800;
}

.result-copy {
  display: block;
  margin-top: 10rpx;
  color: #7c8580;
  font-size: 23rpx;
  line-height: 1.5;
}

.result-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 20rpx;
}

.result-actions button {
  flex: 1;
  min-width: 190rpx;
  height: 76rpx;
  margin: 0;
  font-size: 24rpx;
  line-height: 76rpx;
}

.result-pending_payment {
  background: #fff2e5;
}

.result-succeeded {
  background: #e7f9ef;
}

.result-expired,
.result-rejected {
  background: #ffeeea;
}

/* 附件与备注 */
.proofs {
  display: flex;
  flex-wrap: wrap;
  gap: 16rpx;
  margin-top: 20rpx;
}

.proof,
.add-proof {
  width: 152rpx;
  height: 152rpx;
  border: 2rpx dashed #d7dbd8;
  border-radius: 22rpx;
  overflow: hidden;
}

.proof {
  position: relative;
}

.proof image {
  width: 100%;
  height: 100%;
}

.proof text {
  position: absolute;
  right: 8rpx;
  bottom: 8rpx;
  padding: 6rpx 12rpx;
  border-radius: 999rpx;
  background: rgba(0, 0, 0, .65);
  color: #fff;
  font-size: 20rpx;
}

.add-proof {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  background: #f7f9f8;
}

.add-proof text {
  color: #aeb3bb;
  font-size: 32rpx;
}

.add-proof small {
  color: #aeb3bb;
  font-size: 20rpx;
}

.review-note {
  margin-top: 20rpx;
  padding: 20rpx;
  border-radius: 20rpx;
  background: #fff2e5;
  color: #7c8580;
  font-size: 22rpx;
}

/* 状态卡 */
.state-card {
  margin-top: 20rpx;
  padding: 36rpx;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 12rpx 32rpx rgba(20, 30, 24, .05);
  color: #7c8580;
  text-align: center;
}

.state-title,
.state-copy {
  display: block;
}

.state-title {
  color: #161d18;
  font-size: 29rpx;
  font-weight: 700;
}

.state-copy {
  margin-top: 10rpx;
  color: #7c8580;
  font-size: 23rpx;
  line-height: 1.5;
}

.state-action {
  height: 62rpx;
  margin: 20rpx auto 0;
  padding: 0 30rpx;
  border: 2rpx solid #ff2442;
  border-radius: 31rpx;
  background: #fff;
  color: #ff2442;
  font-size: 23rpx;
  line-height: 58rpx;
}

.state-action::after {
  border: 0;
}

.error-state,
.error-state .state-title {
  color: #ff2442;
}

/* 错误提示 */
.action-error {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin-bottom: 20rpx;
  padding: 20rpx 24rpx;
  border-radius: 22rpx;
  background: #ffeeea;
  color: #ff2442;
  font-size: 23rpx;
  line-height: 1.45;
}

.action-error text {
  min-width: 0;
  flex: 1;
}

.action-error button {
  height: 52rpx;
  flex: none;
  margin: 0;
  padding: 0 20rpx;
  border: 2rpx solid #ff2442;
  border-radius: 16rpx;
  background: #fff;
  color: #ff2442;
  font-size: 22rpx;
  line-height: 48rpx;
}

.action-error button::after {
  border: 0;
}
</style>
