<template>
  <AiLabPageShell title="购买创作点">
    <view class="ai-page credits-page">
      <RequestFeedback v-if="failed || !overview" :loading="!failed" message="创作点信息加载失败" @retry="load" />
      <template v-else>
      <view class="credits-overview">
        <view class="credits-balance">
          <image class="credits-wallet-icon" src="/static/ai-lab/wallet.jpg" mode="aspectFit" />
          <view>
            <text class="credits-label">我的创作点</text>
            <view class="credits-value">{{ overview?.credits.available ?? 0 }} <text>点</text></view>
          </view>
        </view>
        <view class="credits-wallet">
          <text class="credits-label">钱包余额</text>
          <text class="credits-wallet-value">¥{{ walletYuan }}</text>
        </view>
      </view>

      <view class="ai-section-head">
        <text class="ai-section-title">选择套餐</text>
        <text class="ai-section-note">支付后立即到账</text>
      </view>

      <view v-if="loading" class="ai-empty">加载中...</view>
      <view v-else-if="packages.length === 0" class="ai-empty">暂无可购买套餐</view>
      <view v-else class="credits-packages">
        <view v-for="pkg in packages" :key="pkg.id" class="credits-package">
          <view class="credits-package-main">
            <view class="credits-package-head">
              <text class="credits-package-name">{{ pkg.name }}</text>
              <text v-if="pkg.bonus_credits > 0" class="credits-package-badge">送 {{ pkg.bonus_credits }} 点</text>
            </view>
            <text class="credits-package-desc">{{ pkg.description || '文案、图片、视频通用' }}</text>
            <view class="credits-package-meta">
              <text class="credits-package-price">¥{{ formatYuan(pkg.price_cents) }}</text>
              <text class="credits-package-credits">{{ pkg.total_credits }} 创作点</text>
            </view>
          </view>
          <button
            class="credits-buy-btn"
            :class="{ insufficient: !canAfford(pkg) }"
            :disabled="purchasing !== null"
            @tap="buy(pkg)"
          >
            {{ purchasing === pkg.code ? '购买中...' : canAfford(pkg) ? '立即购买' : '余额不足' }}
          </button>
        </view>
      </view>

      <template v-if="orders.length > 0">
        <view class="ai-section-head credits-orders-head">
          <text class="ai-section-title">最近购买</text>
        </view>
        <view class="credits-orders">
          <view v-for="order in orders.slice(0, 5)" :key="order.id" class="credits-order">
            <view>
              <text class="credits-order-name">{{ order.package_name }}</text>
              <text class="credits-order-meta">{{ formatDate(order.created_at) }} · {{ order.total_credits }} 点</text>
            </view>
            <text class="credits-order-status">{{ creditOrderStatusLabels[order.status] || order.status }}</text>
          </view>
        </view>
      </template>

      <view class="credits-footer">
        <text class="ai-info-icon">i</text>
        <text>创作点不可提现或兑换现金，生成失败自动退回。</text>
      </view>
      </template>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import RequestFeedback from '@/components/RequestFeedback.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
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
const failed = ref(false)
const loading = ref(false)
const purchasing = ref<string | null>(null)

const walletYuan = computed(() => ((overview.value?.wallet.available_cents ?? 0) / 100).toFixed(2))
const formatYuan = (cents: number) => (cents / 100).toFixed(2)
const formatDate = (value: string | null) => formatAiLabDate(value)
const canAfford = (pkg: AiLabCreditPackage) => (overview.value?.wallet.available_cents ?? 0) >= pkg.price_cents

async function load() {
  if (loading.value) return
  failed.value = false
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
  } catch {
    failed.value = true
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
.credits-overview { display: flex; align-items: center; justify-content: space-between; padding: 26rpx 28rpx; border: 1rpx solid rgba(54, 150, 89, .07); border-radius: 24rpx; background: linear-gradient(110deg, #e8f8ec, #f6fcf7); box-shadow: 0 8rpx 24rpx rgba(43, 104, 62, .04); }
.credits-balance { display: flex; align-items: center; }
.credits-wallet-icon { width: 74rpx; height: 64rpx; margin-right: 16rpx; }
.credits-label { display: block; color: #64746a; font-size: 22rpx; }
.credits-value { margin-top: 2rpx; color: #14251a; font-size: 46rpx; font-weight: 800; line-height: 1.1; }
.credits-value text { font-size: 23rpx; font-weight: 500; }
.credits-wallet { padding-left: 34rpx; border-left: 1rpx solid #d6e5da; text-align: right; }
.credits-wallet-value { display: block; margin-top: 8rpx; color: #1b2b21; font-size: 34rpx; font-weight: 700; }
.credits-packages { padding: 0 4rpx; }
.credits-package { display: flex; min-height: 164rpx; align-items: center; padding: 24rpx 0; border-bottom: 1rpx solid #e3ece5; box-sizing: border-box; }
.credits-package-main { flex: 1; min-width: 0; }
.credits-package-head { display: flex; align-items: center; gap: 12rpx; }
.credits-package-name { color: #1b2a20; font-size: 30rpx; font-weight: 700; }
.credits-package-badge { padding: 4rpx 12rpx; border-radius: 8rpx; background: #e3f6e8; color: #168653; font-size: 20rpx; }
.credits-package-desc { display: block; margin-top: 6rpx; color: #8a998f; font-size: 21rpx; }
.credits-package-meta { display: flex; align-items: baseline; gap: 16rpx; margin-top: 12rpx; }
.credits-package-price { color: #15251a; font-size: 36rpx; font-weight: 800; }
.credits-package-credits { color: #7d8d82; font-size: 23rpx; }
.credits-buy-btn { width: 172rpx; height: 66rpx; margin: 0 0 0 18rpx; padding: 0; border-radius: 999rpx; background: #079653; color: #fff; font-size: 24rpx; font-weight: 600; line-height: 66rpx; }
.credits-buy-btn.insufficient { background: #aeb9b1; color: #fff; }
.credits-buy-btn[disabled] { opacity: .65; }
.credits-orders-head { margin-top: 30rpx; }
.credits-orders { padding: 0 4rpx; }
.credits-order { display: flex; align-items: center; justify-content: space-between; padding: 20rpx 0; border-bottom: 1rpx solid #e7eee8; }
.credits-order-name { display: block; color: #27372c; font-size: 25rpx; }
.credits-order-meta { display: block; margin-top: 6rpx; color: #93a097; font-size: 21rpx; }
.credits-order-status { color: #188653; font-size: 22rpx; }
.credits-footer { display: flex; align-items: flex-start; gap: 12rpx; margin: 36rpx 6rpx 0; color: #89988e; font-size: 21rpx; line-height: 1.6; }
.credits-footer .ai-info-icon { margin-top: 2rpx; }

.credits-overview{min-height:162rpx;box-sizing:border-box;background:linear-gradient(105deg,#e2faef,#dff7ec);padding:26rpx 36rpx}
.credits-balance>view{display:flex;align-items:baseline;gap:10rpx;flex-wrap:wrap}
.credits-wallet-icon{mix-blend-mode:multiply}
.credits-label{color:#243b2e;font-size:25rpx}.credits-value{font-size:56rpx}
.credits-wallet{text-align:left;flex-shrink:0;padding-left:34rpx}
.credits-page .ai-section-head{margin:42rpx 6rpx 20rpx}
.credits-packages{padding:0}
.credits-package{padding:20rpx 30rpx;background:white;border-radius:28rpx;border:1rpx solid #edf1ee;box-shadow:0 6rpx 26rpx #103f1b08;margin-bottom:16rpx;min-height:176rpx}
.credits-package-head,.credits-package-meta{flex-wrap:wrap;gap:6rpx 14rpx}
.credits-package-name{font-size:33rpx}.credits-package-badge{font-size:23rpx;border-radius:30rpx;font-weight:600}
.credits-package-desc{font-size:24rpx;color:#718078}
.credits-package-meta{margin-top:6rpx}
.credits-buy-btn{flex:none;width:180rpx;font-size:26rpx}
.credits-footer{margin:40rpx 14rpx;color:#627166;font-size:24rpx}

</style>
