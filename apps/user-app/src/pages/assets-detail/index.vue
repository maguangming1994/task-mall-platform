<template>
  <view class="mine-page detail-page">
    <MineSkyHeader title="资产明细" compact />
    <view class="mine-body">
      <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_wallet" />
      <view v-else-if="!modules.resolved" class="mp-skeleton">
        <view class="tm-skeleton" style="height: 280rpx; border-radius: 24rpx; margin: 24rpx 4rpx;" />
        <view class="tm-skeleton" style="height: 220rpx; border-radius: 24rpx; margin: 20rpx 4rpx;" />
      </view>
      <template v-else>
        <!-- 积分记录 -->
        <view class="mine-card">
          <view class="det-head">
            <image class="det-head-ic" src="/static/mine/coin.svg" mode="aspectFit" />
            <text class="det-head-title">积分记录</text>
          </view>
          <view v-for="item in pointTransactions" :key="item.id" class="det-row">
            <view class="mine-icon-chip"><image class="det-row-ic" :src="pointIcon(item.source_code)" mode="aspectFit" /></view>
            <view class="det-main">
              <text class="det-name">{{ pointRowTitle(item) }}</text>
              <text class="det-time">{{ formatTime(item.created_at) }}</text>
            </view>
            <text class="det-amt" :class="item.change_points >= 0 ? 'in' : 'out'">{{ signed(item.change_points) }}</text>
          </view>
          <view v-if="pointsError" class="det-error"><text>{{ pointsError }}</text><button @click="loadPoint">重试</button></view>
          <view v-else-if="!pointsLoading && pointTransactions.length === 0" class="det-empty"><text>暂无积分记录</text></view>
        </view>

        <!-- 余额收支 -->
        <view v-if="!modules.reviewing" class="mine-card">
          <view class="det-head">
            <image class="det-head-ic" src="/static/mine/wallet.png" mode="aspectFit" />
            <text class="det-head-title">余额收支</text>
            <text class="mine-pill det-head-pill">余额无有效期</text>
          </view>
          <view v-for="item in walletTransactions" :key="item.id" class="det-row">
            <view class="mine-icon-chip"><image class="det-row-ic" src="/static/mine/svc/coin-line.svg" mode="aspectFit" /></view>
            <view class="det-main">
              <text class="det-name">{{ walletTypeText(item.type) }}</text>
              <text class="det-time">{{ formatTime(item.created_at) }}<text v-if="item.remark"> · {{ item.remark }}</text></text>
            </view>
            <text class="det-amt" :class="item.change_amount >= 0 ? 'in' : 'out'">{{ signedMoney(item.change_amount) }}</text>
          </view>
          <view v-if="walletError" class="det-error"><text>{{ walletError }}</text><button @click="loadWallet">重试</button></view>
          <view v-else-if="!walletLoading && walletTransactions.length === 0" class="det-empty"><text>暂无余额收支记录</text></view>
        </view>

        <!-- 可用优惠券 -->
        <view class="mine-card">
          <view class="det-head">
            <image class="det-head-ic" src="/static/mine/coupon.png" mode="aspectFit" />
            <text class="det-head-title">可用优惠券 {{ couponsError ? '—' : unusedCoupons.length }} 张</text>
          </view>
          <scroll-view v-if="unusedCoupons.length" class="cp-scroll" scroll-x :show-scrollbar="false">
            <view class="cp-track">
              <view v-for="item in unusedCoupons" :key="item.id" class="cp-card">
                <text class="cp-value">{{ couponValue(item) }}</text>
                <text class="cp-name">{{ item.name }}</text>
                <view class="cp-foot">
                  <image class="cp-foot-ic" src="/static/mine/coupon.png" mode="aspectFit" />
                  <text class="cp-valid">有效至 {{ formatTime(item.valid_to) }}</text>
                </view>
              </view>
            </view>
          </scroll-view>
          <view v-if="couponsError" class="det-error"><text>{{ couponsError }}</text><button @click="loadCoupons">重试</button></view>
          <view v-else-if="!couponsLoading && unusedCoupons.length === 0" class="det-empty"><text>暂无可用优惠券</text></view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatTime } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { listCoupons, listPointTransactions, listWalletTransactions, type PointTransaction, type UserCoupon, type WalletTransaction } from '@/api/assets'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_wallet'))
const auth = useAuthStore()

const pointTransactions = ref<PointTransaction[]>([])
const walletTransactions = ref<WalletTransaction[]>([])
const coupons = ref<UserCoupon[]>([])
const pointsLoading = ref(false)
const walletLoading = ref(false)
const couponsLoading = ref(false)
const pointsError = ref('')
const walletError = ref('')
const couponsError = ref('')

const unusedCoupons = computed(() => coupons.value.filter((item) => item.status === 'unused'))

onShow(() => {
  void modules.ensureReady().then(() => {
    if (!moduleEnabled.value) return
    if (!auth.isAuthenticated) return navigateToLogin()
    void Promise.all([loadPoint(), loadCoupons(), modules.reviewing ? Promise.resolve() : loadWallet()])
  })
})

async function loadPoint() {
  if (!auth.accessToken) return
  pointsLoading.value = true
  pointsError.value = ''
  try { pointTransactions.value = (await listPointTransactions(auth.accessToken)).items }
  catch (error) { pointTransactions.value = []; pointsError.value = errorMessage(error, '积分记录加载失败') }
  finally { pointsLoading.value = false }
}

async function loadWallet() {
  if (!auth.accessToken) return
  walletLoading.value = true
  walletError.value = ''
  try { walletTransactions.value = (await listWalletTransactions(auth.accessToken)).items }
  catch (error) { walletTransactions.value = []; walletError.value = errorMessage(error, '余额收支加载失败') }
  finally { walletLoading.value = false }
}

async function loadCoupons() {
  if (!auth.accessToken) return
  couponsLoading.value = true
  couponsError.value = ''
  try { coupons.value = await listCoupons(auth.accessToken) }
  catch (error) { coupons.value = []; couponsError.value = errorMessage(error, '优惠券加载失败') }
  finally { couponsLoading.value = false }
}

function errorMessage(error: unknown, fallback: string) { return error instanceof Error ? error.message : fallback }
function signed(value: number) { return `${value >= 0 ? '+' : ''}${value}` }
function signedMoney(value: number) { return `${value >= 0 ? '+' : '-'}¥${(Math.abs(value) / 100).toFixed(2)}` }
function couponValue(item: UserCoupon) {
  if (item.cash_discount_amount) return `¥${(item.cash_discount_amount / 100).toFixed(2)}`
  if (item.points_discount) return `${item.points_discount}积分`
  return '优惠券'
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
</script>

<style scoped>
/* 资产明细：蓝天头图 + 三张白卡（积分记录 / 余额收支 / 可用优惠券），390 设计稿数值 ×2 = rpx。 */
.detail-page {
  padding-bottom: 60rpx;
}

.mine-body {
  padding-bottom: 20rpx;
}

.det-head {
  display: flex;
  align-items: center;
  gap: 12rpx;
  padding: 26rpx 28rpx 18rpx;
}

.det-head-ic {
  width: 40rpx;
  height: 40rpx;
  flex: none;
}

.det-head-title {
  color: #161d18;
  font-size: 31rpx;
  font-weight: 800;
}

.det-head-pill {
  margin-left: auto;
}

.det-row {
  display: flex;
  align-items: center;
  gap: 18rpx;
  padding: 20rpx 28rpx;
}

.det-row + .det-row {
  border-top: 1rpx solid #f1f4f2;
}

.det-row-ic {
  width: 32rpx;
  height: 32rpx;
}

.det-main {
  min-width: 0;
  flex: 1;
}

.det-name {
  overflow: hidden;
  display: block;
  color: #161d18;
  font-size: 27rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.det-time {
  display: block;
  margin-top: 6rpx;
  color: #9aa3a0;
  font-size: 21rpx;
  font-variant-numeric: tabular-nums;
}

.det-amt {
  flex: none;
  font-size: 30rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.det-amt.in {
  color: #08a152;
}

.det-amt.out {
  color: #161d18;
}

/* 优惠券横滑 */
.cp-scroll {
  box-sizing: border-box;
  width: 100%;
  padding: 4rpx 0 24rpx;
  white-space: nowrap;
}

.cp-track {
  display: inline-flex;
  gap: 16rpx;
  padding: 0 28rpx;
}

.cp-card {
  display: flex;
  width: 260rpx;
  flex: none;
  flex-direction: column;
  padding: 20rpx 20rpx 18rpx;
  border-radius: 22rpx;
  background: linear-gradient(150deg, #f2fdf6 0%, #ddf7e7 100%);
  box-shadow: inset 0 0 0 1rpx rgba(11, 191, 99, .12);
}

.cp-value {
  color: #08a152;
  font-size: 30rpx;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.cp-name {
  overflow: hidden;
  margin-top: 8rpx;
  color: #161d18;
  font-size: 23rpx;
  font-weight: 600;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: normal;
}

.cp-foot {
  display: flex;
  align-items: center;
  gap: 8rpx;
  margin-top: auto;
  padding-top: 14rpx;
}

.cp-foot-ic {
  width: 26rpx;
  height: 26rpx;
  flex: none;
}

.cp-valid {
  color: #7c8580;
  font-size: 19rpx;
  font-variant-numeric: tabular-nums;
  white-space: normal;
}

.det-error {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin: 0 28rpx 24rpx;
  padding: 18rpx 22rpx;
  border-radius: 20rpx;
  background: #ffeeea;
  color: #ff2442;
  font-size: 23rpx;
}

.det-error text {
  min-width: 0;
  line-height: 1.45;
}

.det-error button {
  height: 52rpx;
  flex: none;
  margin: 0;
  padding: 0 22rpx;
  border: 2rpx solid #ff2442;
  border-radius: 26rpx;
  background: #fff;
  color: #ff2442;
  font-size: 22rpx;
  line-height: 48rpx;
}

.det-error button::after {
  border: 0;
}

.det-empty {
  padding: 44rpx 28rpx 48rpx;
  color: #9aa3a0;
  font-size: 24rpx;
  text-align: center;
}
</style>
