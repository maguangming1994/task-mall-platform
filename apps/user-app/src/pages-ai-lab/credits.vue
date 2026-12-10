<template>
  <view class="page">
    <view class="hero">
      <view class="hero-main">
        <text class="hero-label">我的创作点</text>
        <text class="hero-value">{{ overview?.credits.available ?? 0 }}</text>
        <text class="hero-unit">点</text>
      </view>
      <view class="wallet-line">
        <text class="wallet-label">钱包余额</text>
        <text class="wallet-value">¥{{ walletYuan }}</text>
      </view>
      <text class="hero-note">创作点用于 AI 文案、图片、视频生成，不可提现。</text>
    </view>

    <view class="section-head">
      <text class="section-title">选择套餐</text>
      <text class="section-sub">支付后立即到账</text>
    </view>

    <view v-if="loading" class="empty">加载中...</view>
    <view v-else-if="packages.length === 0" class="empty">暂无可购买套餐</view>
    <view v-for="pkg in packages" :key="pkg.id" class="package-card">
      <view class="package-main">
        <view class="package-head">
          <text class="package-name">{{ pkg.name }}</text>
          <text v-if="pkg.bonus_credits > 0" class="package-badge">送 {{ pkg.bonus_credits }} 点</text>
        </view>
        <text class="package-desc">{{ pkg.description || '文案、图片、视频通用' }}</text>
        <view class="package-meta">
          <text class="package-price">¥{{ formatYuan(pkg.price_cents) }}</text>
          <text class="package-credits">{{ pkg.total_credits }} 创作点</text>
        </view>
      </view>
      <button class="buy-btn" :disabled="purchasing !== null" @tap="buy(pkg)">
        {{ purchasing === pkg.code ? '购买中...' : canAfford(pkg) ? '立即购买' : '余额不足' }}
      </button>
    </view>

    <view v-if="orders.length > 0" class="section-head orders-head">
      <text class="section-title">最近购买</text>
    </view>
    <view v-for="order in orders.slice(0, 5)" :key="order.id" class="order-row">
      <view>
        <text class="order-name">{{ order.package_name }}</text>
        <text class="order-meta">{{ formatDate(order.created_at) }} · {{ order.total_credits }} 点</text>
      </view>
      <text class="order-status">{{ creditOrderStatusLabels[order.status] || order.status }}</text>
    </view>

    <text class="footer-note">创作点仅用于 AI 实验室生成，不可提现、不可兑换现金。生成失败会自动退回。</text>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import {
  creditOrderStatusLabels,
  formatAiLabDate,
  getAiLabCreditOverview,
  getAiLabCreditPackages,
  listAiLabCreditOrders,
  purchaseAiLabCredits,
  type AiLabCreditOrder,
  type AiLabCreditOverview,
  type AiLabCreditPackage,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const packages = ref<AiLabCreditPackage[]>([])
const overview = ref<AiLabCreditOverview | null>(null)
const orders = ref<AiLabCreditOrder[]>([])
const loading = ref(false)
const purchasing = ref<string | null>(null)

const walletYuan = computed(() => ((overview.value?.wallet.available_cents ?? 0) / 100).toFixed(2))
const formatYuan = (cents: number) => (cents / 100).toFixed(2)
const formatDate = (value: string | null) => formatAiLabDate(value)
const canAfford = (pkg: AiLabCreditPackage) => (overview.value?.wallet.available_cents ?? 0) >= pkg.price_cents

async function load() {
  loading.value = true
  try {
    const [packageResult, overviewResult, orderResult] = await Promise.all([
      getAiLabCreditPackages(),
      getAiLabCreditOverview(),
      listAiLabCreditOrders(),
    ])
    packages.value = packageResult.items
    overview.value = overviewResult
    orders.value = orderResult.items
  } catch (error) {
    uni.showToast({ title: (error as Error).message || '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function buy(pkg: AiLabCreditPackage) {
  if (!canAfford(pkg)) {
    uni.showModal({
      title: '钱包余额不足',
      content: '当前钱包余额不足，请先充值后再购买创作点。',
      confirmText: '去充值',
      success: (result) => {
        if (result.confirm) uni.navigateTo({ url: '/pages/wallet-recharge/index' })
      },
    })
    return
  }

  uni.showModal({
    title: '确认购买',
    content: `支付 ¥${formatYuan(pkg.price_cents)}，到账 ${pkg.total_credits} 创作点。`,
    confirmText: '确认支付',
    success: (result) => {
      if (result.confirm) void doPurchase(pkg)
    },
  })
}

async function doPurchase(pkg: AiLabCreditPackage) {
  purchasing.value = pkg.code
  trackAiLab('credit_purchase_submit', { package_code: pkg.code, price_cents: pkg.price_cents, credits: pkg.total_credits })
  try {
    await purchaseAiLabCredits(pkg.code)
    trackAiLab('credit_purchase_success', { package_code: pkg.code, credits: pkg.total_credits })
    uni.showToast({ title: '创作点已到账', icon: 'success' })
    await load()
  } catch (error) {
    trackAiLab('credit_purchase_fail', { package_code: pkg.code, error: (error as Error).message })
    uni.showToast({ title: (error as Error).message || '购买失败', icon: 'none' })
  } finally {
    purchasing.value = null
  }
}

onShow(() => {
  trackAiLab('credit_page_view', {})
  void load()
})
</script>

<style scoped>
.page { min-height: 100vh; padding: 24rpx; background: #f6f7fb; box-sizing: border-box; }
.hero { padding: 28rpx; border-radius: 24rpx; background: #ffffff; box-shadow: 0 8rpx 24rpx rgba(31, 41, 55, 0.06); }
.hero-main { display: flex; align-items: baseline; gap: 10rpx; }
.hero-label { font-size: 26rpx; color: #6b7280; }
.hero-value { font-size: 56rpx; font-weight: 700; color: #111827; }
.hero-unit { font-size: 26rpx; color: #6b7280; }
.wallet-line { display: flex; justify-content: space-between; margin-top: 18rpx; padding-top: 18rpx; border-top: 1rpx solid #eef1f6; }
.wallet-label { font-size: 24rpx; color: #6b7280; }
.wallet-value { font-size: 28rpx; font-weight: 600; color: #111827; }
.hero-note { display: block; margin-top: 16rpx; font-size: 22rpx; color: #9ca3af; line-height: 1.5; }
.section-head { display: flex; justify-content: space-between; align-items: baseline; margin: 28rpx 4rpx 16rpx; }
.section-title { font-size: 30rpx; font-weight: 600; color: #111827; }
.section-sub { font-size: 22rpx; color: #9ca3af; }
.orders-head { margin-top: 32rpx; }
.package-card { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 24rpx; margin-bottom: 16rpx; border-radius: 20rpx; background: #ffffff; }
.package-main { flex: 1; min-width: 0; }
.package-head { display: flex; align-items: center; gap: 12rpx; }
.package-name { font-size: 30rpx; font-weight: 600; color: #111827; }
.package-badge { padding: 4rpx 12rpx; border-radius: 999rpx; background: #ecfdf5; color: #047857; font-size: 20rpx; }
.package-desc { display: block; margin-top: 8rpx; font-size: 22rpx; color: #9ca3af; }
.package-meta { display: flex; align-items: baseline; gap: 16rpx; margin-top: 16rpx; }
.package-price { font-size: 34rpx; font-weight: 700; color: #111827; }
.package-credits { font-size: 24rpx; color: #6b7280; }
.buy-btn { flex: 0 0 168rpx; height: 68rpx; line-height: 68rpx; border-radius: 999rpx; background: #111827; color: #ffffff; font-size: 24rpx; font-weight: 600; padding: 0; }
.buy-btn[disabled] { background: #d1d5db; color: #6b7280; }
.order-row { display: flex; justify-content: space-between; align-items: center; padding: 22rpx 4rpx; border-bottom: 1rpx solid #eef1f6; }
.order-name { display: block; font-size: 26rpx; color: #111827; }
.order-meta { display: block; margin-top: 6rpx; font-size: 22rpx; color: #9ca3af; }
.order-status { font-size: 24rpx; color: #047857; }
.empty { padding: 60rpx 0; text-align: center; color: #9ca3af; font-size: 24rpx; }
.footer-note { display: block; margin: 32rpx 8rpx 12rpx; font-size: 22rpx; color: #9ca3af; line-height: 1.6; }
</style>