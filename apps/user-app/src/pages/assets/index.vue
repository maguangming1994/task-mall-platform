<template>
  <view class="mine-page assets-page">
    <MineSkyHeader title="我的资产" compact />
    <view class="mine-body">
      <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_wallet" />
      <view v-else-if="!modules.resolved" class="mp-skeleton">
        <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 4rpx;" />
        <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 4rpx;" />
      </view>
      <template v-else>
        <view v-if="loading && !points && !wallet" class="state-tip" role="status" aria-live="polite"><text>正在加载资产信息…</text></view>

        <!-- 钱包余额卡 -->
        <view v-if="!modules.reviewing" class="wallet-card">
          <image class="wallet-art" src="/static/mine/account/balance.jpg" mode="aspectFit" />
          <view class="wallet-main">
            <view class="wallet-top">
              <text class="wallet-label">钱包余额</text>
              <button v-if="modules.isEnabled('module_wallet_recharge')" class="wallet-btn" @click="openRecharge">充值</button>
            </view>
            <text class="wallet-amount">¥{{ wallet ? money(wallet.available_amount) : '—' }}</text>
            <view class="wallet-foot">
              <text class="wf-label">冻结余额</text>
              <text class="wf-value">¥{{ wallet ? money(wallet.frozen_amount) : '—' }}</text>
              <text class="wf-divider">|</text>
              <text class="wf-link" @click="openDetail">余额明细 ›</text>
            </view>
          </view>
        </view>

        <view v-if="pointsError" class="module-error"><text>积分资产加载失败：{{ pointsError }}</text><button @click="load">重试</button></view>
        <view v-if="!modules.reviewing && walletError" class="module-error"><text>钱包流水加载失败：{{ walletError }}</text><button @click="load">重试</button></view>
        <view v-if="couponsError" class="module-error"><text>优惠券加载失败：{{ couponsError }}</text><button @click="load">重试</button></view>
        <view v-if="points?.debt_points" class="warning">存在 {{ points.debt_points }} 积分欠额，新获得积分将优先偿还，清零前不能消费积分。</view>

        <!-- 三宫格概览 -->
        <view class="tri-row">
          <view class="tri-card">
            <image class="tri-ic" src="/static/mine/coin.svg" mode="aspectFit" />
            <text class="tri-label">当前可用积分</text>
            <text class="tri-num">{{ points ? points.available_points : '—' }}</text>
          </view>
          <view class="tri-card">
            <image class="tri-ic" src="/static/mine/calendar-7.svg" mode="aspectFit" />
            <text class="tri-label">即将到期</text>
            <text class="tri-num">{{ points ? points.expiring_points : '—' }}</text>
            <text class="tri-sub">7天内到期 {{ points ? points.expiring_7_days : '—' }}</text>
          </view>
          <view class="tri-card" @click="openDetail">
            <image class="tri-ic" src="/static/mine/coupon.png" mode="aspectFit" />
            <text class="tri-label">可用优惠券</text>
            <text class="tri-num">{{ couponsError ? '—' : unusedCoupons.length }}</text>
          </view>
        </view>

        <!-- 积分到期计划 -->
        <view class="mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">积分到期计划</text>
            <text class="mine-pill">30天内到期 {{ points ? points.expiring_30_days : '—' }} 积分</text>
          </view>
          <view v-for="batch in pointBatches" :key="batch.id" class="a-row">
            <view class="mine-icon-chip"><image class="a-row-ic" :src="pointIcon(batch.source_code)" mode="aspectFit" /></view>
            <text class="a-row-name">{{ sourceText(batch.source_code) }}</text>
            <text class="a-row-strong">{{ batch.remaining_points }}积分</text>
            <text class="a-row-date">{{ batch.expires_at ? formatDate(batch.expires_at) : '长期有效' }}</text>
            <text class="a-row-arrow">›</text>
          </view>
          <view v-if="!pointsError && pointBatches.length === 0" class="a-empty"><text>当前没有待到期的积分批次</text></view>
        </view>

        <!-- 积分记录 -->
        <view class="mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">积分记录</text>
            <text class="a-more" @click="openDetail">全部 ›</text>
          </view>
          <view v-for="item in recentPointTransactions" :key="item.id" class="a-row">
            <view class="mine-icon-chip"><image class="a-row-ic" :src="pointIcon(item.source_code)" mode="aspectFit" /></view>
            <view class="a-row-main">
              <text class="a-row-name">{{ pointRowTitle(item) }}</text>
              <text class="a-row-time">{{ formatTime(item.created_at) }}</text>
            </view>
            <text class="a-row-amt" :class="item.change_points >= 0 ? 'in' : 'out'">{{ signed(item.change_points) }}</text>
          </view>
          <view v-if="!pointsError && pointTransactions.length === 0" class="a-empty"><text>暂无积分流水</text></view>
        </view>

        <!-- 余额收支 -->
        <view v-if="!modules.reviewing" class="mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">余额收支</text>
            <view class="a-head-side"><text class="mine-pill">余额无有效期</text><text class="a-more" @click="openDetail">全部 ›</text></view>
          </view>
          <view v-for="item in recentWalletTransactions" :key="item.id" class="a-row">
            <view class="mine-icon-chip"><image class="a-row-ic" src="/static/mine/svc/coin-line.svg" mode="aspectFit" /></view>
            <view class="a-row-main">
              <text class="a-row-name">{{ walletTypeText(item.type) }}</text>
              <text class="a-row-time">{{ formatTime(item.created_at) }}<text v-if="item.remark"> · {{ item.remark }}</text></text>
            </view>
            <text class="a-row-amt" :class="item.change_amount >= 0 ? 'in' : 'out'">{{ signedMoney(item.change_amount) }}</text>
          </view>
          <view v-if="!walletError && walletTransactions.length === 0" class="a-empty"><text>暂无余额流水或尚未同意钱包规则</text></view>
        </view>

        <!-- 可用优惠券 -->
        <view class="mine-card">
          <view class="mine-sec-head">
            <text class="mine-sec-title">可用优惠券 {{ couponsError ? '—' : unusedCoupons.length }} 张</text>
            <text class="a-more" @click="openDetail">全部 ›</text>
          </view>
          <view v-for="item in recentCoupons" :key="item.id" class="a-row">
            <view class="mine-icon-chip"><image class="a-row-ic" src="/static/mine/coupon.png" mode="aspectFit" /></view>
            <view class="a-row-main">
              <text class="a-row-name">{{ item.name }}</text>
              <text class="a-row-time">有效至 {{ formatTime(item.valid_to) }}</text>
            </view>
            <text class="a-row-amt in">{{ couponValue(item) }}</text>
          </view>
          <view v-if="!couponsError && unusedCoupons.length === 0" class="a-empty"><text>暂无可用优惠券</text></view>
        </view>
      </template>
    </view>
    <AppTabBar current-target="account" />
  </view>
</template>

<script setup lang="ts">
import { formatDate, formatDateTime as formatTime } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { getPointAccount, getWalletAccount, listCoupons, listPointBatches, listPointTransactions, listWalletTransactions, type PointAccount, type PointBatch, type PointTransaction, type UserCoupon, type WalletAccount, type WalletTransaction } from '@/api/assets'
import AppTabBar from '@/components/AppTabBar.vue'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_wallet'))

const auth = useAuthStore()
const points = ref<PointAccount | null>(null)
const wallet = ref<WalletAccount | null>(null)
const coupons = ref<UserCoupon[]>([])
const pointTransactions = ref<PointTransaction[]>([])
const pointBatches = ref<PointBatch[]>([])
const walletTransactions = ref<WalletTransaction[]>([])
const loading = ref(false)
const pointsError = ref('')
const walletError = ref('')
const couponsError = ref('')

const unusedCoupons = computed(() => coupons.value.filter((item) => item.status === 'unused'))
const recentCoupons = computed(() => unusedCoupons.value.slice(0, 3))
const recentPointTransactions = computed(() => pointTransactions.value.slice(0, 3))
const recentWalletTransactions = computed(() => walletTransactions.value.slice(0, 3))

onShow(load)

async function load() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) return navigateToLogin()
  loading.value = true
  pointsError.value = ''
  walletError.value = ''
  couponsError.value = ''
  try {
    const pointResults = await Promise.allSettled([getPointAccount(auth.accessToken), listPointTransactions(auth.accessToken), listPointBatches(auth.accessToken)])
    const [pointAccount, pointLedger, pointExpiry] = pointResults
    if (pointAccount.status === 'fulfilled') points.value = pointAccount.value
    else { points.value = null; pointsError.value = errorMessage(pointAccount.reason, '积分账户加载失败') }
    if (pointLedger.status === 'fulfilled') pointTransactions.value = pointLedger.value.items
    else { pointTransactions.value = []; pointsError.value ||= errorMessage(pointLedger.reason, '积分流水加载失败') }
    if (pointExpiry.status === 'fulfilled') pointBatches.value = pointExpiry.value.items
    else { pointBatches.value = []; pointsError.value ||= errorMessage(pointExpiry.reason, '积分到期计划加载失败') }

    if (modules.reviewing) {
      // 小程序审核期不展示钱包内容，也不请求钱包接口
      wallet.value = null
      walletTransactions.value = []
      walletError.value = ''
    } else {
      const walletResults = await Promise.allSettled([getWalletAccount(auth.accessToken), listWalletTransactions(auth.accessToken)])
      const [walletAccount, walletLedger] = walletResults
      if (walletAccount.status === 'fulfilled') wallet.value = walletAccount.value
      else { wallet.value = null; walletError.value = errorMessage(walletAccount.reason, '钱包账户加载失败') }
      if (walletLedger.status === 'fulfilled') walletTransactions.value = walletLedger.value.items
      else { walletTransactions.value = []; walletError.value ||= errorMessage(walletLedger.reason, '余额流水加载失败') }
    }

    try { coupons.value = await listCoupons(auth.accessToken) } catch (error) { coupons.value = []; couponsError.value = errorMessage(error, '优惠券加载失败') }
  } finally {
    loading.value = false
  }
}

function errorMessage(error: unknown, fallback: string) { return error instanceof Error ? error.message : fallback }
function money(cents: number) { return (cents / 100).toFixed(2) }
function signed(value: number) { return `${value >= 0 ? '+' : ''}${value}` }
function signedMoney(value: number) { return `${value >= 0 ? '+' : '-'}¥${money(Math.abs(value))}` }
function couponValue(item: UserCoupon) {
  if (item.cash_discount_amount) return `¥${money(item.cash_discount_amount)}`
  if (item.points_discount) return `${item.points_discount}积分`
  return '券'
}
function pointTypeText(value: string) { return ({ grant: '获得积分', consume: '使用积分', expire: '积分到期', refund: '退款返还', adjust: '后台调整', reverse: '业务冲正' } as Record<string, string>)[value] || '积分变动' }
/** 行标题：发放类只显示来源（与设计稿一致），其余补充变动类型便于区分收支 */
function pointRowTitle(item: PointTransaction) {
  const source = sourceText(item.source_code)
  return item.type === 'grant' ? source : `${source} · ${pointTypeText(item.type)}`
}
function walletTypeText(value: string) { return ({ grant: '余额奖励', consume: '余额支付', refund: '退款返还', withdrawal: '余额提现', adjust: '后台调整', reverse: '业务冲正', recharge_card: '卡密充值', recharge_online: '线上充值', recharge_offline: '线下充值' } as Record<string, string>)[value] || '余额变动' }
function sourceText(value?: string | null) { return ({ signin: '签到', daily_check_in: '每日签到', post: '发布帖子', comment: '发表评论', profile: '完善资料', referral: '推荐新人', referral_new_user: '推荐新人', task: '完成任务', manual: '平台发放' } as Record<string, string>)[value || ''] || '其他来源' }
/** 积分来源对应的绿色线性图标：签到用日历、发帖用铅笔、任务用发布，其余按平台发放的礼盒 */
function pointIcon(sourceCode?: string | null) {
  const icons: Record<string, string> = {
    signin: '/static/mine/svc/service-calendar.svg',
    daily_check_in: '/static/mine/svc/service-calendar.svg',
    post: '/static/mine/svc/community-post.svg',
    comment: '/static/mine/svc/community-post.svg',
    task: '/static/mine/svc/module-task-publish.svg',
  }
  return icons[sourceCode || ''] || '/static/mine/svc/point-gift.svg'
}
function openRecharge() { uni.navigateTo({ url: '/pages/wallet-recharge/index' }) }
function openDetail() { uni.navigateTo({ url: '/pages/assets-detail/index' }) }
</script>

<style scoped>
/* 我的资产：蓝天头图 + 浅绿钱包卡 + 三宫格 + 白卡明细行，390 设计稿数值 ×2 = rpx。 */
.assets-page {
  padding-bottom: 20rpx;
}

.state-tip {
  margin: 20rpx 0 0;
  padding: 36rpx;
  border-radius: 28rpx;
  background: #fff;
  color: #7c8580;
  font-size: 26rpx;
  text-align: center;
}

/* 钱包余额卡 */
.wallet-card {
  display: flex;
  align-items: center;
  gap: 16rpx;
  margin-bottom: 20rpx;
  padding: 26rpx 26rpx 24rpx 10rpx;
  border-radius: 32rpx;
  background: linear-gradient(135deg, #f0fbf4 0%, #ddf7e7 58%, #cbf2dc 100%);
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 16rpx 40rpx rgba(11, 191, 99, .10);
}

.wallet-art {
  mix-blend-mode: multiply;
  width: 150rpx;
  height: 150rpx;
  flex: none;
}

.wallet-main {
  min-width: 0;
  flex: 1;
}

.wallet-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
}

.wallet-label {
  color: #46564d;
  font-size: 24rpx;
}

.wallet-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 52rpx;
  margin: 0;
  padding: 0 26rpx;
  border-radius: 26rpx;
  background: linear-gradient(135deg, #19cf78, #0aa957);
  box-shadow: 0 8rpx 20rpx rgba(11, 191, 99, .26);
  color: #fff;
  font-size: 23rpx;
  font-weight: 700;
  line-height: 52rpx;
}

.wallet-btn::after {
  border: 0;
}

.wallet-amount {
  display: block;
  margin-top: 6rpx;
  color: #161d18;
  font-size: 62rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -1rpx;
  line-height: 1.15;
}

.wallet-foot {
  display: flex;
  align-items: center;
  gap: 10rpx;
  margin-top: 14rpx;
  padding-top: 14rpx;
  border-top: 1rpx solid rgba(11, 191, 99, .14);
}

.wf-label {
  color: #7c8580;
  font-size: 22rpx;
}

.wf-value {
  color: #161d18;
  font-size: 24rpx;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.wf-divider {
  color: #c8d3cc;
  font-size: 20rpx;
}

.wf-link {
  color: #7c8580;
  font-size: 22rpx;
}

/* 三宫格 */
.tri-row {
  display: flex;
  gap: 14rpx;
  margin-bottom: 20rpx;
}

.tri-card {
  display: flex;
  align-items: center;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  padding: 22rpx 8rpx 20rpx;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 2rpx 4rpx rgba(20, 30, 24, .03), 0 12rpx 32rpx rgba(20, 30, 24, .05);
}

.tri-ic {
  width: 68rpx;
  height: 68rpx;
}

.tri-label {
  overflow: hidden;
  max-width: 100%;
  margin-top: 12rpx;
  color: #7c8580;
  font-size: 21rpx;
  text-align: center;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tri-num {
  margin-top: 8rpx;
  color: #161d18;
  font-size: 36rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
}

.tri-sub {
  margin-top: 4rpx;
  color: #9aa3a0;
  font-size: 19rpx;
  white-space: nowrap;
}

/* 明细行 */
.a-row {
  display: flex;
  align-items: center;
  gap: 18rpx;
  padding: 22rpx 28rpx;
}

.a-row + .a-row {
  border-top: 1rpx solid #f1f4f2;
}

.a-row-ic {
  width: 32rpx;
  height: 32rpx;
}

.a-row-main {
  min-width: 0;
  flex: 1;
}

.a-row-name {
  overflow: hidden;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.a-row-main .a-row-name {
  display: block;
}

.a-row-time {
  display: block;
  margin-top: 6rpx;
  color: #9aa3a0;
  font-size: 21rpx;
}

.a-row-strong {
  flex: none;
  margin-left: auto;
  color: #08a152;
  font-size: 26rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.a-row-date {
  flex: none;
  color: #7c8580;
  font-size: 22rpx;
  font-variant-numeric: tabular-nums;
}

.a-row-arrow {
  flex: none;
  color: #c6ccc9;
  font-size: 30rpx;
  font-weight: 300;
  line-height: 1;
}

.a-row-amt {
  flex: none;
  font-size: 30rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.a-row-amt.in {
  color: #08a152;
}

.a-row-amt.out {
  color: #161d18;
}

.a-head-side {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.a-more {
  color: #9aa3a0;
  font-size: 22rpx;
}

.a-empty {
  padding: 40rpx 28rpx 44rpx;
  color: #9aa3a0;
  font-size: 24rpx;
  text-align: center;
}

/* 状态与错误 */
.module-error {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin-bottom: 20rpx;
  padding: 20rpx 24rpx;
  border-radius: 24rpx;
  background: #ffeeea;
  color: #ff2442;
  font-size: 24rpx;
}

.module-error text {
  min-width: 0;
  line-height: 1.45;
}

.module-error button {
  height: 56rpx;
  flex: none;
  margin: 0;
  padding: 0 24rpx;
  border: 2rpx solid #ff2442;
  border-radius: 28rpx;
  background: #fff;
  color: #ff2442;
  font-size: 24rpx;
  line-height: 52rpx;
}

.module-error button::after {
  border: 0;
}

.warning {
  margin-bottom: 20rpx;
  padding: 22rpx 24rpx;
  border-radius: 24rpx;
  background: #fff2e5;
  color: #f2620a;
  font-size: 23rpx;
  line-height: 1.5;
}
</style>
