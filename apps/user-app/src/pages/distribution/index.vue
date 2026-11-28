<template>
  <view class="distribution-page">
    <view v-if="!modules.resolved" class="page-loading">加载中…</view>
    <ModulePlaceholder v-else-if="!modules.isEnabled('module_distribution')" code="module_distribution" />
    <template v-else>
      <view class="hero">
        <text class="hero-kicker">DISTRIBUTION</text>
        <text class="hero-label">累计净佣金</text>
        <view class="hero-amount"><text class="currency">¥</text>{{ money(summary?.net_amount) }}</view>
        <view class="hero-stats">
          <view><text class="stat-value">¥{{ money(summary?.level1_amount) }}</text><text class="stat-label">一级佣金</text></view>
          <view><text class="stat-value">¥{{ money(summary?.level2_amount) }}</text><text class="stat-label">二级佣金</text></view>
          <view><text class="stat-value">¥{{ money(summary?.wallet_credited_amount) }}</text><text class="stat-label">已入钱包</text></view>
        </view>
        <button class="asset-button" @tap="openAssets">前往资产提现</button>
      </view>

      <view class="finance-note">
        <view><text class="note-label">累计冲回</text><text class="note-value">¥{{ money(summary?.reversal_amount) }}</text></view>
        <view><text class="note-label">待回收佣金</text><text class="note-value warning">¥{{ money(summary?.unrecovered_amount) }}</text></view>
        <text class="note-copy">订单完成后佣金进入钱包；退款会按比例冲回，余额不足部分从后续佣金中抵扣。</text>
      </view>

      <view class="records">
        <view class="records-head">
          <text class="records-title">佣金明细</text>
          <text class="records-total">{{ pagination.total }} 笔</text>
        </view>
        <view class="level-tabs">
          <button v-for="tab in levelTabs" :key="tab.value" :class="{ active: level === tab.value }" @tap="changeLevel(tab.value)">{{ tab.label }}</button>
        </view>

        <view v-if="loading" class="empty">正在加载佣金明细…</view>
        <view v-else-if="!items.length" class="empty">
          <text class="empty-title">暂无佣金记录</text>
          <text>分享已开启分销的商品，订单完成后即可查看收益。</text>
        </view>
        <view v-else class="commission-list">
          <view v-for="item in items" :key="item.id" class="commission-item" @tap="openOrder(item)">
            <view class="commission-main">
              <view class="product-line">
                <text class="level-badge">{{ item.level === 1 ? '一级' : '二级' }}</text>
                <text class="product-name">{{ item.product_name || '商品订单' }}</text>
              </view>
              <text class="commission-meta">{{ item.sku_name || (item.product_type === 'store' ? '校区商品' : '平台商品') }} · 比例 {{ percent(item.rate_bps) }}</text>
              <text class="commission-meta">{{ formatTime(item.settled_at) }} · {{ statusText(item.status) }}</text>
              <text v-if="item.reversal_amount > 0" class="reversal-copy">已冲回 ¥{{ money(item.reversal_amount) }}<text v-if="item.unrecovered_amount > 0">，待回收 ¥{{ money(item.unrecovered_amount) }}</text></text>
            </view>
            <view class="commission-right">
              <text class="commission-money">+¥{{ money(item.commission_amount) }}</text>
              <text v-if="item.order_no" class="order-link">订单详情 ›</text>
            </view>
          </view>
        </view>
        <button v-if="pagination.page < pagination.last_page" class="load-more" :loading="loadingMore" @tap="loadMore">加载更多</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { getDistributionOverview, listDistributionCommissions, type DistributionCommission, type DistributionCommissionStatus, type DistributionSummary } from '@/api/distribution'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const summary = ref<DistributionSummary | null>(null)
const items = ref<DistributionCommission[]>([])
const level = ref<0 | 1 | 2>(0)
const loading = ref(true)
const loadingMore = ref(false)
const pagination = ref({ page: 1, page_size: 20, total: 0, last_page: 1 })
const levelTabs: Array<{ value: 0 | 1 | 2; label: string }> = [
  { value: 0, label: '全部' },
  { value: 1, label: '一级佣金' },
  { value: 2, label: '二级佣金' },
]

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages/distribution/index')
    return
  }
  await modules.ensureReady()
  if (!modules.isEnabled('module_distribution')) {
    loading.value = false
    return
  }
  loading.value = true
  try {
    const [overview, list] = await Promise.all([
      getDistributionOverview(auth.accessToken),
      listDistributionCommissions(auth.accessToken, { level: level.value || undefined, page: 1, pageSize: 20 }),
    ])
    summary.value = overview.summary
    items.value = list.items
    pagination.value = list.pagination
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '分销收益加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function loadMore() {
  if (loadingMore.value || loading.value || pagination.value.page >= pagination.value.last_page) return
  loadingMore.value = true
  try {
    const list = await listDistributionCommissions(auth.accessToken, {
      level: level.value || undefined,
      page: pagination.value.page + 1,
      pageSize: pagination.value.page_size,
    })
    items.value.push(...list.items)
    pagination.value = list.pagination
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loadingMore.value = false
  }
}

function changeLevel(next: 0 | 1 | 2) {
  if (level.value === next) return
  level.value = next
  void load()
}
function money(cents?: number) { return ((cents || 0) / 100).toFixed(2) }
function percent(bps: number) { return `${(bps / 100).toFixed(2)}%` }
function formatTime(value: string | null) { return formatDateTime(value) }
function statusText(status: DistributionCommissionStatus) {
  return ({ settled: '已到账', partially_reversed: '部分冲回', reversed: '已全部冲回' } as const)[status]
}
function openAssets() { uni.navigateTo({ url: '/pages/assets/index' }) }
function openOrder(item: DistributionCommission) {
  if (item.order_id) uni.navigateTo({ url: `/pages/order-detail/index?id=${encodeURIComponent(item.order_id)}` })
}

onShow(() => { void load() })
onReachBottom(() => { void loadMore() })
</script>

<style scoped>
.distribution-page{min-height:100vh;padding:24rpx 24rpx 48rpx;box-sizing:border-box;background:#f4f6f4;color:#191b1f}
.page-loading,.empty{padding:100rpx 24rpx;text-align:center;color:#767c85;font-size:26rpx}
.hero{position:relative;overflow:hidden;padding:34rpx 30rpx 30rpx;border-radius:32rpx;background:linear-gradient(135deg,#12d978,#08a152);color:#fff;box-shadow:0 16rpx 40rpx rgba(8,161,82,.18)}
.hero::after{position:absolute;top:-100rpx;right:-70rpx;width:280rpx;height:280rpx;border-radius:50%;background:rgba(255,255,255,.1);content:''}
.hero-kicker,.hero-label{display:block}.hero-kicker{font-size:20rpx;font-weight:800;letter-spacing:3rpx;opacity:.72}.hero-label{margin-top:28rpx;font-size:24rpx;opacity:.86}
.hero-amount{margin-top:4rpx;font-size:56rpx;font-weight:800;line-height:1.25}.currency{margin-right:6rpx;font-size:30rpx}
.hero-stats{position:relative;z-index:1;display:flex;margin-top:30rpx}.hero-stats>view{display:flex;flex:1;flex-direction:column}.stat-value{font-size:27rpx;font-weight:700}.stat-label{margin-top:6rpx;font-size:21rpx;opacity:.78}
.asset-button{position:relative;z-index:1;height:68rpx;margin:28rpx 0 0;border:0;border-radius:999rpx;background:#fff;color:#08a152;font-size:25rpx;font-weight:700;line-height:68rpx}.asset-button::after{border:0}
.finance-note{display:grid;grid-template-columns:1fr 1fr;gap:18rpx;margin-top:20rpx;padding:24rpx;border-radius:26rpx;background:#fff}.finance-note>view{display:flex;flex-direction:column}.note-label{color:#767c85;font-size:22rpx}.note-value{margin-top:6rpx;font-size:30rpx;font-weight:700}.note-value.warning{color:#f2620a}.note-copy{grid-column:1/-1;padding-top:18rpx;border-top:1rpx solid #eff2f0;color:#767c85;font-size:22rpx;line-height:1.65}
.records{margin-top:20rpx;padding:26rpx;border-radius:28rpx;background:#fff}.records-head{display:flex;align-items:center;justify-content:space-between}.records-title{font-size:31rpx;font-weight:750}.records-total{color:#aeb3bb;font-size:22rpx}
.level-tabs{display:flex;gap:12rpx;margin-top:22rpx}.level-tabs button{height:56rpx;margin:0;padding:0 22rpx;border:0;border-radius:999rpx;background:#f2f4f3;color:#767c85;font-size:23rpx;line-height:56rpx}.level-tabs button::after{border:0}.level-tabs button.active{background:#e7f9ef;color:#08a152;font-weight:700}
.empty{display:flex;flex-direction:column;gap:12rpx;padding:70rpx 20rpx}.empty-title{color:#191b1f;font-size:29rpx;font-weight:700}
.commission-list{margin-top:8rpx}.commission-item{display:flex;gap:18rpx;padding:26rpx 0;border-bottom:1rpx solid #eff2f0}.commission-item:last-child{border-bottom:0}.commission-main{flex:1;min-width:0}.product-line{display:flex;align-items:center;gap:10rpx}.level-badge{flex:none;padding:4rpx 10rpx;border-radius:8rpx;background:#e7f9ef;color:#08a152;font-size:19rpx}.product-name{overflow:hidden;color:#191b1f;font-size:27rpx;font-weight:650;text-overflow:ellipsis;white-space:nowrap}.commission-meta{display:block;margin-top:8rpx;color:#8b9199;font-size:21rpx}.reversal-copy{display:block;margin-top:8rpx;color:#f2620a;font-size:21rpx}.commission-right{flex:none;text-align:right}.commission-money{display:block;color:#08a152;font-size:29rpx;font-weight:750}.order-link{display:block;margin-top:14rpx;color:#aeb3bb;font-size:20rpx}
.load-more{width:100%;height:68rpx;margin:16rpx 0 0;border:0;border-radius:999rpx;background:#f2f4f3;color:#767c85;font-size:24rpx;line-height:68rpx}.load-more::after{border:0}
</style>
