<template>
  <view class="mine-page cx-page">
    <MineSkyHeader title="注销账号" />

    <view class="mine-body">
      <view class="mine-card cx-hero">
        <image class="cx-hero-img" src="/static/mine/account/cancel.jpg" mode="aspectFit" />
        <text class="cx-hero-title">{{ heroTitle }}</text>
        <button v-if="loadFailed" class="mine-btn-ghost" @click="load">重新加载</button>
        <view v-else-if="loading && !eligibility" class="cx-loading">正在同步账号状态…</view>
        <view v-else-if="eligibility && !eligibility.eligible && eligibility.blockers?.length > 1" class="cx-blockers">
          <text v-for="blocker in eligibility.blockers" :key="blocker" class="cx-blocker">· {{ blockerName(blocker) }}</text>
        </view>
        <button v-if="eligibility?.blockers?.includes('wallet_balance_not_zero')" class="mine-btn-primary cx-balance-btn" @click="openAssets">去查看余额</button>
      </view>

      <view v-if="cancellation?.status === 'cooling_off'" class="mine-card cx-cooling">
        <text class="cx-cooling-title">注销冷静期进行中</text>
        <text class="cx-cooling-copy">预计执行：{{ formatDate(cancellation.cooling_off_ends_at) }}</text>
        <button class="mine-btn-ghost cx-withdraw" :disabled="withdrawing" @click="withdraw">撤销注销申请</button>
      </view>

      <view class="cx-sec">
        <view class="cx-sec-head">
          <text class="mine-sec-title">注销须知</text>
        </view>
        <view class="mine-card cx-notice">
          <view v-for="item in notices" :key="item.text" class="cx-notice-row">
            <image class="cx-notice-ic" :src="item.icon" mode="aspectFit" />
            <text class="cx-notice-text">{{ item.text }}</text>
          </view>
        </view>
      </view>

      <button
        v-if="cancellation?.status !== 'cooling_off'"
        class="mine-btn-primary cx-submit"
        :disabled="cancelling || !eligibility?.eligible"
        @click="submitCancellation"
      >
        {{ cancelling ? '正在提交…' : '申请注销账号' }}
      </button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatDate } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { createPrivacyIdempotencyKey, loadCancellation, loadCancellationEligibility, requestCancellation, withdrawCancellation, type CancellationEligibility, type CancellationRequest } from '@/api/privacy'
import { ApiError } from '@/api/http'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const eligibility = ref<CancellationEligibility | null>(null)
const cancellation = ref<CancellationRequest | null>(null)
const cancelling = ref(false)
const withdrawing = ref(false)
const loadFailed = ref(false)
const loading = ref(false)
const cancellationIdempotencyKey = ref<string | null>(null)
const blockerNames: Record<string, string> = { ongoing_order: '存在进行中订单', ongoing_after_sale: '存在进行中售后', ongoing_refund: '存在进行中退款', ongoing_withdrawal: '存在进行中提现', active_dispute: '存在争议或法律冻结', frozen_assets: '存在冻结资产', wallet_balance_not_zero: '账户余额不为零' }
const notices = [
  { icon: '/static/mine/privacy-notice-clear.svg', text: '注销后将清空账号支付、回收、消息等数据。' },
  { icon: '/static/mine/privacy-notice-check.svg', text: '申请前检查未结订单、售后、退款、提现、争议、冻结资产和账户余额。' },
  { icon: '/static/mine/privacy-notice-clock.svg', text: '默认冷静期 7 天，期间登录或主动撤销都会取消申请。' },
]

/* 顶部状态文案：冷静期 > 可申请 > 列出拦截原因（如账户余额不为零） */
const heroTitle = computed(() => {
  if (loadFailed.value) return '注销状态读取失败'
  if (cancellation.value?.status === 'cooling_off') return `注销冷静期进行中，预计 ${formatDate(cancellation.value.cooling_off_ends_at)} 执行。`
  if (!eligibility.value) return '正在确认注销条件…'
  if (eligibility.value.eligible) return '当前可以申请注销，请确认已备份重要信息。'
  if (eligibility.value.blockers.length > 1) return '当前暂不能申请，请先处理以下事项。'
  const names = eligibility.value.blockers.map(blockerName).join('、')
  return `当前暂不能申请，${names || '存在待处理事项'}。`
})

onShow(() => { void load() })

async function load() {
  if (!auth.isAuthenticated) { redirectToLogin(); return }
  loading.value = true
  loadFailed.value = false
  eligibility.value = null
  cancellation.value = null
  try {
    const [eligibilityData, cancellationData] = await Promise.all([loadCancellationEligibility(auth.accessToken), loadCancellation(auth.accessToken)])
    eligibility.value = eligibilityData
    cancellation.value = cancellationData
  } catch { loadFailed.value = true }
  finally { loading.value = false }
}

function openAssets() { uni.navigateTo({ url: '/pages/assets/index' }) }

/* 注销申请：冷静期结束后会再次检查资格，余额与积分券不做补偿 */
async function submitCancellation() {
  if (loading.value || loadFailed.value || cancelling.value || cancellation.value?.status === 'cooling_off' || !eligibility.value?.eligible) return
  cancelling.value = true
  try {
    const result = await uni.showModal({ title: '确认申请注销？', content: '冷静期结束后将再次检查资格。注销生效后普通资料会匿名化，剩余积分和优惠券不补偿，历史交易与账务按法定期限保留。', confirmText: '确认申请', confirmColor: '#d92d20' })
    if (!result.confirm) { cancellationIdempotencyKey.value = null; return }
    if (!cancellationIdempotencyKey.value) cancellationIdempotencyKey.value = createPrivacyIdempotencyKey('account-cancel')
    const idempotencyKey = cancellationIdempotencyKey.value
    cancellation.value = await requestCancellation(auth.accessToken, idempotencyKey)
    cancellationIdempotencyKey.value = null
    uni.showToast({ title: '已进入冷静期', icon: 'success' })
  } catch (error) {
    if (isTerminalFailure(error)) cancellationIdempotencyKey.value = null
    handleError(error)
  } finally { cancelling.value = false }
}

async function withdraw() {
  if (withdrawing.value) return
  withdrawing.value = true
  try { await withdrawCancellation(auth.accessToken); cancellation.value = null; uni.showToast({ title: '申请已撤销', icon: 'success' }) } catch (error) { handleError(error) }
  finally { withdrawing.value = false }
}

function handleError(error: unknown) { uni.showToast({ title: error instanceof ApiError ? error.message : '请求失败', icon: 'none' }) }
function blockerName(value: string) { return blockerNames[value] || '存在待处理事项' }
function isTerminalFailure(error: unknown) { return error instanceof ApiError && error.statusCode >= 400 && error.statusCode < 500 && ![408, 409, 425, 429].includes(error.statusCode) }
</script>

<style scoped>
/* 注销账号：蓝天头图 + 盾牌警告插画状态卡 + 注销须知 + 底部申请按钮，390 设计稿数值 ×2 = rpx。 */
.cx-page {
  --t1: #161d18;
  --t2: #7c8580;
  --line: #f1f4f2;
  padding-bottom: 56rpx;
}

.cx-hero {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 36rpx 40rpx 40rpx;
}

.cx-hero-img {
  width: 340rpx;
  height: 284rpx;
}

.cx-hero-title {
  margin-top: 16rpx;
  color: var(--t1);
  font-size: 34rpx;
  font-weight: 800;
  line-height: 1.6;
  text-align: center;
}

.cx-loading {
  margin-top: 16rpx;
  color: #9aa3a0;
  font-size: 23rpx;
}

.cx-blockers {
  width: 100%;
  margin-top: 22rpx;
  padding: 18rpx 24rpx;
  border-radius: 20rpx;
  background: #fff7ec;
  box-sizing: border-box;
}

.cx-blocker {
  display: block;
  color: #b45309;
  font-size: 22rpx;
  line-height: 1.7;
}

.cx-balance-btn {
  width: 100%;
  margin-top: 32rpx;
}

.cx-cooling {
  margin-top: 20rpx;
  padding: 28rpx;
}

.cx-cooling-title {
  display: block;
  color: #b45309;
  font-size: 27rpx;
  font-weight: 700;
}

.cx-cooling-copy {
  display: block;
  margin-top: 10rpx;
  color: var(--t2);
  font-size: 23rpx;
}

.cx-withdraw {
  margin-top: 22rpx;
}

.cx-sec {
  margin-top: 30rpx;
}

.cx-sec-head {
  padding: 0 6rpx 16rpx;
}

.cx-notice {
  padding: 8rpx 0;
}

.cx-notice-row {
  display: flex;
  align-items: flex-start;
  gap: 18rpx;
  padding: 22rpx 28rpx;
}

.cx-notice-row + .cx-notice-row {
  border-top: 1rpx solid var(--line);
}

.cx-notice-ic {
  width: 34rpx;
  height: 34rpx;
  flex: none;
  margin-top: 4rpx;
}

.cx-notice-text {
  min-width: 0;
  flex: 1;
  color: var(--t2);
  font-size: 24rpx;
  line-height: 1.65;
}

.cx-submit {
  width: 100%;
  margin-top: 40rpx;
}
</style>
