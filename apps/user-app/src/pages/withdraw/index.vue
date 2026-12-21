<template>
  <view class="mine-page wd-page">
    <MineSkyHeader title="余额提现" compact />
    <view class="mine-body">
      <RequestFeedback v-if="!auth.accessToken" message="登录后可申请提现" action="去登录" @retry="openLogin" />
      <ModulePlaceholder v-else-if="modules.resolved && (!moduleEnabled || modules.reviewing)" code="module_withdraw" />
      <view v-else-if="!modules.resolved" class="mp-skeleton">
        <view class="tm-skeleton" style="height: 220rpx; border-radius: 24rpx; margin: 24rpx 4rpx;" />
        <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 4rpx;" />
      </view>
      <template v-else>
        <view v-if="loading" class="state-card" role="status" aria-live="polite"><text>正在加载可提现余额…</text></view>
        <view v-if="loadError" class="state-card error-state" role="alert"><text>{{ loadError }}</text><button @click="load">重新加载</button></view>

        <template v-if="wallet && rules && !loadError && !loading">
        <!-- 可提现余额 -->
        <view class="bal-card">
          <image class="bal-art" src="/static/mine/account/withdrawal.jpg" mode="aspectFit" />
          <view class="bal-main">
            <view class="bal-top">
              <text class="mine-pill">可提现余额</text>
            </view>
            <text class="bal-amount">{{ wallet ? `¥${money(wallet.withdrawable_amount)}` : '—' }}</text>
            <view class="bal-foot">
              <text class="bf-label">冻结额</text>
              <text class="bf-value">¥{{ wallet ? money(wallet.frozen_amount) : '—' }}</text>
              <image class="bf-info" src="/static/mine/info.svg" mode="aspectFit" @click="showFrozenTip" />
            </view>
          </view>
        </view>

        <!-- 提现金额 + 提现规则 -->
        <view class="mine-card amt-card">
          <view class="amt-row">
            <text class="amt-label">提现金额</text>
            <view class="amt-box">
              <text class="amt-yen">¥</text>
              <input v-model="withdrawYuan" class="amt-el" type="digit" placeholder="0.00" placeholder-style="color:#AEB3BB" @input="onAmountInput" />
            </view>
            <text class="amt-all" @click="fillAll">全部提现</text>
          </view>
          <text class="amt-range">{{ rangeText }}</text>

          <view class="rule-sec">
            <view class="rule-head">
              <text class="rule-title">提现规则</text>
              <text class="rule-link" @click="showRules = true">规则说明 ›</text>
            </view>
            <view class="rule-pills">
              <text class="mine-pill">{{ noMinimum ? '无最低门槛' : `最低 ¥${minimumYuan}` }}</text>
              <text class="mine-pill">单笔上限 ¥{{ maximumYuan }}</text>
              <text class="mine-pill">每日 {{ rules ? rules.daily_count_limit : '—' }} 次</text>
            </view>
            <text class="rule-foot">今日剩余 {{ rules ? rules.daily_count_remaining : '—' }} 次 ｜ 每日上限 ¥{{ rules ? money(rules.daily_amount_limit) : '—' }}</text>
          </view>

          <view v-if="rules && !rules.enabled" class="rule-warning">
            <text class="warning-mark">!</text>
            <view class="warning-main"><text class="warning-title">提现功能当前未开放</text><text class="warning-copy">平台暂时关闭了提现，请稍后再试或联系客服</text></view>
          </view>
          <view v-else-if="insufficient" class="rule-warning">
            <text class="warning-mark">!</text>
            <view class="warning-main"><text class="warning-title">可提现余额不足</text><text class="warning-copy">余额累计满 ¥{{ minimumYuan }} 后即可发起提现，余额永久有效</text></view>
          </view>
        </view>

        <!-- 手续费摘要 -->
        <view class="mine-card fee-card">
          <view class="fee-row">
            <text class="fee-key">手续费率</text>
            <text class="fee-val">{{ feeRateText }}<text class="fee-sub">（向上取整到分，详见规则）</text></text>
          </view>
          <view class="fee-row">
            <text class="fee-key">手续费</text>
            <text class="fee-val">{{ quote ? '¥' + money(quote.fee_amount) : '待试算' }}</text>
          </view>
          <view class="fee-row total">
            <text class="fee-key strong">预计到账</text>
            <text class="fee-amount">{{ quote ? '¥' + money(quote.received_amount) : '待试算' }}</text>
          </view>
        </view>

        <!-- 到账时间 -->
        <view class="mine-card time-card">
          <view class="time-head">
            <view class="time-label">
              <image class="time-ic" src="/static/mine/info.svg" mode="aspectFit" />
              <text>到账时间</text>
            </view>
            <text class="time-side">{{ channel === 'bank_card' ? '银行卡' : '微信零钱' }}</text>
          </view>
          <text class="time-note">{{ rules.arrival_text }}</text>
          <text v-if="channelHint" class="time-note">{{ channelHint }}</text>
        </view>

        <!-- 到账方式 -->
        <view class="ch-card mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">到账方式</text>
            <text class="ch-manage" @click="goBankCards">银行卡管理 ›</text>
          </view>
          <view class="ch-list">
            <view class="ch-item" :class="{ on: channel === 'wechat_transfer' }" @click="channel = 'wechat_transfer'">
              <view class="ch-ic"><image class="ch-ic-img" src="/static/mine/pay-wallet.svg" mode="aspectFit" /></view>
              <view class="ch-main">
                <text class="ch-name">零钱</text>
                <text class="ch-note">本人实名支付账户</text>
              </view>
              <view class="ch-radio" :class="{ on: channel === 'wechat_transfer' }" />
            </view>
            <view class="ch-item" :class="{ on: cards.length > 0 && channel === 'bank_card' }" @click="chooseBankChannel">
              <view class="ch-ic bank"><image class="ch-ic-img" src="/static/mine/pay-bank.svg" mode="aspectFit" /></view>
              <view class="ch-main">
                <text class="ch-name">银行卡</text>
                <text v-if="selectedCard" class="ch-note">{{ selectedCard.bank_name }} {{ selectedCard.card_masked }}</text>
                <text v-else class="ch-note bind">去绑定 ›</text>
              </view>
              <view class="ch-radio" :class="{ on: channel === 'bank_card', off: !cards.length }" />
            </view>
          </view>
        </view>

        <!-- 协议与提交 -->
        <view class="mine-agree wd-agree" @click="toggleConsent">
          <view class="mine-check" :class="{ on: withdrawAgreed }">{{ withdrawAgreed ? '✓' : '' }}</view>
          <text class="agree-text">我同意<text class="agree-link">《用户协议》</text>和<text class="agree-link">《隐私政策》</text></text>
        </view>
        <button class="mine-btn-primary wd-submit" :disabled="!withdrawAgreed || withdrawing || (rules !== null && !rules.enabled)" :loading="withdrawing" @click="handleWithdraw">{{ rules && !rules.enabled ? '提现暂未开放' : (quote ? '确认提现' : '试算手续费') }}</button>
        <text class="safety-note">平台保障资金安全，禁止任何形式的线下交易或提现代办行为</text>

        <view v-if="actionError" class="action-error" role="alert">
          <text>{{ actionError }}</text>
          <button @click="actionError = ''">知道了</button>
        </view>

        <!-- 提现记录 -->
        <view v-if="withdrawals.length" class="mine-card his-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">提现记录</text>
            <text class="his-more">最近记录</text>
          </view>
          <view v-for="item in withdrawals" :key="item.id" class="his-row">
            <view class="his-main">
              <text class="his-no">{{ item.withdrawal_no }}</text>
              <text class="his-time">{{ formatDate(item.created_at) }} · {{ item.channel_label || '零钱' }} · {{ item.workflow?.next_action || '请稍后刷新处理状态' }}</text>
            </view>
            <view class="his-side">
              <text class="his-amt">¥{{ money(item.requested_amount) }}</text>
              <text class="his-status">{{ item.workflow?.status_label || statusText(item.status) }}</text>
            </view>
          </view>
        </view>
        </template>
      </template>
    </view>

    <view v-if="showRules && rules" class="rules-mask" @click="showRules = false">
      <view class="rules-sheet" @click.stop>
        <view class="sheet-head"><text class="sheet-title">提现规则说明</text><text class="sheet-close" @click="showRules = false">×</text></view>
        <scroll-view scroll-y class="sheet-body">
          <view class="rule-block"><text class="block-title">1. 提现金额</text><text class="block-text">{{ noMinimum ? `不设单笔最低提现门槛，0.01 元起即可发起提现，单笔最高 ${maximumYuan} 元。` : `单笔最低提现 ${minimumYuan} 元，最高 ${maximumYuan} 元；输入金额需在此范围内。` }}</text></view>
          <view class="rule-block"><text class="block-title">2. 每日限额</text><text class="block-text">每日最多可提现 {{ rules?.daily_count_limit ?? '—' }} 次，累计金额不超过 {{ rules ? money(rules.daily_amount_limit) : '—' }} 元；次数与额度按自然日 0:00 重置，审核驳回或失败的提现不占用限额。</text></view>
          <view class="rule-block"><text class="block-title">3. 手续费</text><text class="block-text">手续费率 {{ feeRateText }}，手续费 = 提现金额 × 费率并向上取整到 0.01 元，从提现金额中扣除；当应计手续费达到或超过提现金额时（如 0.01 元的极小额提现）免收手续费。实际到账 = 提现金额 − 手续费，以提交时试算结果为准。</text></view>
          <view class="rule-block"><text class="block-title">4. 提现流程</text><text class="block-text">提交申请后，申请金额将立即从余额冻结；平台对提现资格与金额进行人工审核，审核通过后按所选方式出款。处理中的金额可在页面顶部「冻结额」查看。</text></view>
          <view class="rule-block"><text class="block-title">5. 到账时间</text><text class="block-text">{{ rules?.arrival_text || '提交后平台审核，预计 1-3 个工作日到账，周末及节假日顺延。' }}</text></view>
          <view class="rule-block"><text class="block-title">6. 到账方式</text><text class="block-text">零钱：审核通过后转账至本人实名支付账户；银行卡：审核通过后由财务在工作日人工转账至本人储蓄卡，可在「银行卡管理」中维护收款卡。</text></view>
          <view class="rule-block"><text class="block-title">7. 失败与退回</text><text class="block-text">审核未通过或出款失败时，冻结的申请金额将自动退回可提现余额，不收取任何费用，可按规则重新发起提现。</text></view>
          <view class="rule-block"><text class="block-title">8. 余额来源</text><text class="block-text">任务佣金、交易收入等在确认收货并完成结算后计入可提现余额，余额永久有效；平台不收取提现手续费之外的任何费用。</text></view>
          <view class="rule-block"><text class="block-title">9. 安全提示</text><text class="block-text">请使用本人实名账户收款，禁止任何形式的线下交易或提现代办行为；如有疑问请联系平台客服。</text></view>
        </scroll-view>
        <button class="mine-btn-primary sheet-confirm" @click="showRules = false">我已知晓</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatDate } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { createWithdrawal, getPointAccount, getWalletAccount, getWithdrawalQuote, getWithdrawalRules, listWithdrawals, type PointAccount, type WalletAccount, type Withdrawal, type WithdrawalChannel, type WithdrawalQuote, type WithdrawalRules } from '@/api/assets'
import { listBankCards, type BankCard } from '@/api/bank-cards'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import RequestFeedback from '@/components/RequestFeedback.vue'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_withdraw'))

const auth = useAuthStore()
const wallet = ref<WalletAccount | null>(null)
const points = ref<PointAccount | null>(null)
const withdrawals = ref<Withdrawal[]>([])
const withdrawYuan = ref('')
const quote = ref<WithdrawalQuote | null>(null)
const rules = ref<WithdrawalRules | null>(null)
const showRules = ref(false)
const withdrawAgreed = ref(false)
const loading = ref(false)
const withdrawing = ref(false)
const loadError = ref('')
const actionError = ref('')
const channel = ref<WithdrawalChannel>('wechat_transfer')
const cards = ref<BankCard[]>([])
const selectedCardId = ref('')
const selectedCard = computed(() => cards.value.find((c) => c.id === selectedCardId.value) || null)
const channelHint = computed(() => rules.value?.channels?.find(item => item.code === channel.value)?.arrival_text)
const minimumCents = computed(() => rules.value?.minimum_amount ?? quote.value?.minimum_amount ?? 0)
const maximumCents = computed(() => rules.value?.maximum_amount ?? quote.value?.maximum_amount ?? 0)
const noMinimum = computed(() => minimumCents.value <= 0)
const minimumYuan = computed(() => money(minimumCents.value))
const maximumYuan = computed(() => money(maximumCents.value))
const rangeText = computed(() => noMinimum.value ? `无最低提现门槛，单笔最多可提现 ${maximumYuan.value} 元` : `可提现范围：${minimumYuan.value} ~ ${maximumYuan.value} 元`)
const insufficient = computed(() => Boolean(wallet.value && wallet.value.withdrawable_amount < minimumCents.value))
const feeRatePpm = computed(() => quote.value?.fee_rate ?? rules.value?.fee_rate ?? null)
const feeRateText = computed(() => feeRatePpm.value === null ? '—' : `${(feeRatePpm.value / 10000).toFixed(2)}%`)

onShow(load)

function openLogin() {
  navigateToLogin()
}

async function load() {
  // 游客先引导登录，避免模块未开启时只看到「开发中」而无法理解原因。
  if (!auth.isAuthenticated) return navigateToLogin()
  await modules.ensureReady()
  if (!moduleEnabled.value || modules.reviewing) return
  loading.value = true
  onAmountInput()
  loadError.value = ''
  try {
    const [account, pointAccount, list, cardRes, ruleRes] = await Promise.all([
      getWalletAccount(auth.accessToken),
      getPointAccount(auth.accessToken),
      listWithdrawals(auth.accessToken),
      listBankCards(auth.accessToken).catch(() => ({ items: [] as BankCard[] })),
      getWithdrawalRules(auth.accessToken),
    ])
    wallet.value = account
    points.value = pointAccount
    withdrawals.value = list.items
    cards.value = cardRes.items
    rules.value = ruleRes
    if (!selectedCardId.value || !cards.value.some((c) => c.id === selectedCardId.value)) {
      selectedCardId.value = cards.value.find((c) => c.is_default)?.id || cards.value[0]?.id || ''
    }
    if (channel.value === 'bank_card' && !selectedCardId.value) channel.value = 'wechat_transfer'
  } catch (error) {
    loadError.value = errorMessage(error, '提现信息加载失败，请稍后重试')
    uni.showToast({ title: loadError.value, icon: 'none' })
  } finally {
    loading.value = false
  }
}

function goBankCards() { uni.navigateTo({ url: '/pages/bank-cards/index' }) }
function showFrozenTip() {
  uni.showModal({ title: '冻结额说明', content: '提交提现申请后，申请金额会立即从可提现余额中冻结；审核通过出款后扣除，审核驳回或打款失败将自动退回。', showCancel: false, confirmText: '知道了' })
}

async function chooseBankChannel() {
  if (!cards.value.length) {
    const r = await uni.showModal({ title: '绑定银行卡', content: '提现到银行卡需先绑定本人储蓄卡，信息须与实名认证一致。', confirmText: '去绑定', cancelText: '取消' })
    if (r.confirm) goBankCards()
    return
  }
  if (cards.value.length === 1) {
    channel.value = 'bank_card'
    selectedCardId.value = cards.value[0].id
    return
  }
  try {
    const labels = cards.value.map((c) => `${c.bank_name} ${c.card_masked}${c.is_default ? '（默认）' : ''}`)
    labels.push('银行卡管理')
    const r = await uni.showActionSheet({ itemList: labels })
    if (r.tapIndex === cards.value.length) { goBankCards(); return }
    channel.value = 'bank_card'
    selectedCardId.value = cards.value[r.tapIndex].id
  } catch { /* 用户取消 */ }
}
function money(cents: number) { return (cents / 100).toFixed(2) }
function statusText(value: string) { return ({ reviewing: '审核中', submitted: '待审核', approved: '待打款', processing: '处理中', succeeded: '已到账', completed: '已完成', rejected: '已拒绝', failed: '打款失败', cancelled: '已取消' } as Record<string, string>)[value] || '状态同步中' }
function errorMessage(error: unknown, fallback: string) { return error instanceof Error ? error.message : fallback }
let quoteVersion = 0
function onAmountInput() { quoteVersion++; quote.value = null; actionError.value = '' }
function fillAll() { if (wallet.value) { withdrawYuan.value = money(wallet.value.withdrawable_amount); onAmountInput() } }
function toggleConsent() { withdrawAgreed.value = !withdrawAgreed.value }
function amountCents() {
  const raw = String(withdrawYuan.value).trim()
  if (!/^\d+(?:\.\d{1,2})?$/.test(raw)) throw new Error('请输入最多两位小数的提现金额')
  const cents = Math.round(Number(raw) * 100)
  if (!Number.isSafeInteger(cents) || cents < 1) throw new Error('请输入正确的提现金额')
  return cents
}

async function handleWithdraw() {
  if (withdrawing.value || loading.value || loadError.value || !rules.value?.enabled) return
  actionError.value = ''
  if (!withdrawAgreed.value) return uni.showToast({ title: '请先阅读并同意相关协议', icon: 'none' })
  let cents: number
  try { cents = amountCents() } catch (error) { actionError.value = errorMessage(error, '请输入正确的提现金额'); uni.showToast({ title: actionError.value, icon: 'none' }); return }
  if (!quote.value || quote.value.requested_amount !== cents) return calculateQuote(cents)
  if (channel.value === 'bank_card' && !selectedCard.value) {
    actionError.value = '请先选择或绑定提现银行卡'
    return uni.showToast({ title: actionError.value, icon: 'none' })
  }
  const destination = channel.value === 'bank_card' && selectedCard.value
    ? `${selectedCard.value.bank_name} ${selectedCard.value.card_masked}`
    : '零钱'
  const snapshot = quote.value
  withdrawing.value = true
  try {
    const confirmed = await uni.showModal({ title: '确认提现', content: `到账方式：${destination}\n手续费 ¥${money(quote.value.fee_amount)}，预计到账 ¥${money(quote.value.received_amount)}。提交后将冻结申请金额。` })
    if (!confirmed.confirm || snapshot !== quote.value || !withdrawAgreed.value) return
    await createWithdrawal(auth.accessToken, cents, channel.value, selectedCardId.value || undefined)
    quote.value = null
    withdrawYuan.value = ''
    await load()
    uni.showToast({ title: '已提交审核', icon: 'success' })
  } catch (error) {
    actionError.value = errorMessage(error, '提现申请失败，请稍后重试')
    uni.showToast({ title: actionError.value, icon: 'none' })
  } finally { withdrawing.value = false }
}

async function calculateQuote(cents: number) {
  withdrawing.value = true
  const version = ++quoteVersion
  try {
    const result = await getWithdrawalQuote(auth.accessToken, cents)
    if (version !== quoteVersion) return
    if (result.requested_amount !== cents) throw new Error('试算金额不一致，请重新试算')
    quote.value = result
    uni.showToast({ title: '手续费已试算', icon: 'none' })
  } catch (error) {
    if (version !== quoteVersion) return
    actionError.value = errorMessage(error, '手续费试算失败，请稍后重试')
    uni.showToast({ title: actionError.value, icon: 'none' })
  }
  finally { withdrawing.value = false }
}
</script>

<style scoped>
/* 余额提现：蓝天头图 + 浅绿余额卡 + 白卡金额/规则/手续费/到账方式，390 设计稿数值 ×2 = rpx。 */
.wd-page {
  padding-bottom: 60rpx;
}

/* 可提现余额卡 */
.bal-card {
  display: flex;
  align-items: center;
  gap: 8rpx;
  padding: 20rpx 26rpx 22rpx 8rpx;
  border-radius: 32rpx;
  background: linear-gradient(135deg, #f2fdf6 0%, #e2f9ec 58%, #cdf3de 100%);
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 16rpx 40rpx rgba(11, 191, 99, .10);
}

.bal-art {
  mix-blend-mode: multiply;
  width: 186rpx;
  height: 186rpx;
  flex: none;
}

.bal-main {
  min-width: 0;
  flex: 1;
}

.bal-top {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 12rpx;
}

.bal-amount {
  display: block;
  margin-top: 6rpx;
  color: #161d18;
  font-size: 64rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -1rpx;
  line-height: 1.14;
}

.bal-foot {
  display: flex;
  align-items: center;
  gap: 8rpx;
  margin-top: 10rpx;
}

.bf-label {
  color: #7c8580;
  font-size: 22rpx;
}

.bf-value {
  color: #161d18;
  font-size: 24rpx;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.bf-info {
  width: 26rpx;
  height: 26rpx;
  flex: none;
}

/* 提现金额 */
.amt-card {
  margin-top: 20rpx;
  padding: 6rpx 28rpx 24rpx;
}

.amt-row {
  display: flex;
  align-items: center;
  gap: 16rpx;
  padding: 22rpx 0 10rpx;
}

.amt-label {
  flex: none;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 600;
}

.amt-box {
  display: flex;
  min-width: 0;
  flex: 1;
  align-items: center;
  gap: 6rpx;
  box-sizing: border-box;
  height: 80rpx;
  padding: 0 20rpx;
  border: 2rpx solid #ecefed;
  border-radius: 20rpx;
  background: #fff;
}

.amt-yen {
  flex: none;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 700;
}

.amt-el {
  min-width: 0;
  flex: 1;
  height: 76rpx;
  color: #161d18;
  font-size: 30rpx;
  font-weight: 700;
}

.amt-all {
  flex: none;
  padding-left: 4rpx;
  color: #0bbf63;
  font-size: 24rpx;
  font-weight: 600;
}

.amt-range {
  display: block;
  padding-left: 4rpx;
  color: #9aa3a0;
  font-size: 20rpx;
}

/* 提现规则 */
.rule-sec {
  margin-top: 20rpx;
  padding-top: 20rpx;
  border-top: 1rpx solid #f1f4f2;
}

.rule-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.rule-title {
  color: #161d18;
  font-size: 27rpx;
  font-weight: 700;
}

.rule-link {
  color: #9aa3a0;
  font-size: 21rpx;
}

.rule-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 16rpx;
}

.rule-foot {
  display: block;
  margin-top: 14rpx;
  color: #9aa3a0;
  font-size: 21rpx;
}

.rule-warning {
  display: flex;
  align-items: flex-start;
  gap: 12rpx;
  margin-top: 18rpx;
  padding: 18rpx 20rpx;
  border-radius: 20rpx;
  background: #fff4ec;
}

.warning-mark {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 30rpx;
  height: 30rpx;
  flex: none;
  margin-top: 2rpx;
  border: 3rpx solid #f2620a;
  border-radius: 50%;
  color: #f2620a;
  font-size: 18rpx;
  font-weight: 800;
  line-height: 1;
}

.warning-main {
  min-width: 0;
  flex: 1;
}

.warning-title {
  display: block;
  color: #f2620a;
  font-size: 24rpx;
  font-weight: 700;
}

.warning-copy {
  display: block;
  margin-top: 6rpx;
  color: #9a8f88;
  font-size: 21rpx;
  line-height: 1.5;
}

/* 手续费摘要 */
.fee-card {
  margin-top: 20rpx;
  padding: 4rpx 28rpx;
}

.fee-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  padding: 22rpx 0;
  border-bottom: 1rpx solid #f1f4f2;
}

.fee-key {
  flex: none;
  color: #7c8580;
  font-size: 25rpx;
}

.fee-val {
  color: #161d18;
  font-size: 25rpx;
  font-weight: 600;
  text-align: right;
}

.fee-sub {
  color: #9aa3a0;
  font-size: 21rpx;
  font-weight: 400;
}

.fee-row.total {
  margin: 0 -28rpx;
  padding: 24rpx 28rpx;
  border-bottom: 0;
  border-radius: 0 0 28rpx 28rpx;
  background: #effaf3;
}

.fee-key.strong {
  color: #161d18;
  font-weight: 700;
}

.fee-amount {
  color: #0aa957;
  font-size: 34rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

/* 到账时间 */
.time-card {
  margin-top: 20rpx;
  padding: 24rpx 28rpx 26rpx;
}

.time-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
}

.time-label {
  display: flex;
  align-items: center;
  gap: 8rpx;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 700;
}

.time-ic {
  width: 28rpx;
  height: 28rpx;
  flex: none;
}

.time-side {
  flex: none;
  color: #7c8580;
  font-size: 22rpx;
}

.time-note {
  display: block;
  margin-top: 12rpx;
  color: #9aa3a0;
  font-size: 21rpx;
  line-height: 1.65;
}

/* 到账方式 */
.ch-card {
  margin-top: 20rpx;
}

.ch-manage {
  color: #9aa3a0;
  font-size: 21rpx;
}

.ch-list {
  display: flex;
  gap: 14rpx;
  padding: 14rpx 28rpx 24rpx;
}

.ch-item {
  display: flex;
  min-width: 0;
  flex: 1;
  align-items: center;
  gap: 10rpx;
  padding: 20rpx 14rpx;
  border: 2rpx solid #edf0ed;
  border-radius: 22rpx;
  background: #fff;
}

.ch-item.on {
  border-color: #0bbf63;
  background: #f3fcf7;
}

.ch-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 56rpx;
  height: 56rpx;
  flex: none;
  border-radius: 16rpx;
  background: #effaf3;
}

.ch-ic.bank {
  background: #eef4ff;
}

.ch-ic-img {
  width: 34rpx;
  height: 34rpx;
}

.ch-main {
  min-width: 0;
  flex: 1;
}

.ch-name {
  display: block;
  color: #161d18;
  font-size: 25rpx;
  font-weight: 700;
}

.ch-note {
  display: block;
  overflow: hidden;
  margin-top: 4rpx;
  color: #9aa3a0;
  font-size: 19rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ch-note.bind {
  color: #0bbf63;
  font-weight: 600;
}

.ch-radio {
  width: 30rpx;
  height: 30rpx;
  flex: none;
  box-sizing: border-box;
  border: 3rpx solid #cfd6d2;
  border-radius: 50%;
}

.ch-radio.on {
  border: 9rpx solid #0bbf63;
}

.ch-radio.off {
  opacity: .55;
}

/* 协议与提交 */
.wd-agree {
  margin-top: 16rpx;
  padding: 20rpx 8rpx;
}

.agree-text {
  color: #7c8580;
  font-size: 21rpx;
  line-height: 1.6;
}

.agree-link {
  color: #0aa957;
}

.wd-submit {
  margin-top: 6rpx;
}

.safety-note {
  display: block;
  margin-top: 16rpx;
  color: #aeb3bb;
  font-size: 20rpx;
  text-align: center;
}

/* 状态卡 */
.state-card {
  margin-bottom: 20rpx;
  padding: 32rpx;
  border-radius: 26rpx;
  background: #fff;
  color: #7c8580;
  font-size: 25rpx;
  text-align: center;
}

.state-card.error-state {
  background: #ffeeea;
  color: #ff2442;
}

.state-card button {
  height: 60rpx;
  margin: 18rpx auto 0;
  padding: 0 28rpx;
  border: 2rpx solid currentColor;
  border-radius: 30rpx;
  background: #fff;
  color: inherit;
  font-size: 22rpx;
  line-height: 56rpx;
}

.state-card button::after {
  border: 0;
}

/* 错误提示 */
.action-error {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14rpx;
  margin-top: 20rpx;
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

/* 提现记录 */
.his-card {
  margin-top: 20rpx;
}

.his-more {
  color: #9aa3a0;
  font-size: 21rpx;
}

.his-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  padding: 22rpx 28rpx;
}

.his-row + .his-row {
  border-top: 1rpx solid #f1f4f2;
}

.his-main {
  min-width: 0;
  flex: 1;
}

.his-no {
  display: block;
  color: #161d18;
  font-size: 25rpx;
  font-weight: 600;
}

.his-time {
  display: block;
  overflow: hidden;
  margin-top: 6rpx;
  color: #9aa3a0;
  font-size: 20rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.his-side {
  flex: none;
  text-align: right;
}

.his-amt {
  display: block;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.his-status {
  display: block;
  margin-top: 6rpx;
  color: #9aa3a0;
  font-size: 20rpx;
}

/* 规则说明弹层 */
.rules-mask {
  position: fixed;
  z-index: 999;
  inset: 0;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(20, 24, 20, .5);
}

.rules-sheet {
  box-sizing: border-box;
  display: flex;
  max-height: 84vh;
  width: 100%;
  flex-direction: column;
  padding: 32rpx 28rpx calc(40rpx + env(safe-area-inset-bottom));
  border-radius: 32rpx 32rpx 0 0;
  background: #fff;
}

.sheet-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 20rpx;
  border-bottom: 1rpx solid #f0f2f0;
}

.sheet-title {
  color: #161d18;
  font-size: 31rpx;
  font-weight: 800;
}

.sheet-close {
  width: 56rpx;
  height: 56rpx;
  border-radius: 50%;
  background: #f2f4f3;
  color: #7c8580;
  font-size: 38rpx;
  line-height: 52rpx;
  text-align: center;
}

.sheet-body {
  max-height: 60vh;
  padding: 8rpx 4rpx;
}

.sheet-body .rule-block {
  padding: 18rpx 4rpx;
  border-bottom: 1rpx solid #f5f6f6;
}

.sheet-body .rule-block:last-child {
  border-bottom: 0;
}

.block-title {
  display: block;
  color: #161d18;
  font-size: 26rpx;
  font-weight: 700;
}

.block-text {
  display: block;
  margin-top: 10rpx;
  color: #5c625c;
  font-size: 24rpx;
  line-height: 1.65;
}

.sheet-confirm {
  margin-top: 22rpx;
}
</style>
