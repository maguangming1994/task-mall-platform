<template>
  <view class="level-page">
    <view v-if="!modules.resolved" class="page-loading">加载中…</view>
    <ModulePlaceholder v-else-if="!modules.isEnabled('module_distribution')" code="module_distribution" />
    <template v-else>
      <view v-if="loading" class="page-loading">正在加载等级信息…</view>

      <template v-else-if="progress">
        <view class="hero-card">
          <text class="hero-kicker">DISTRIBUTION LEVEL</text>
          <text class="hero-level">{{ currentLevel?.name || progress.level_code }}</text>
          <text class="hero-desc">当前等级系数 {{ coefficientText(currentLevel?.coefficient) }}，系数越高，同样商品可获得更高佣金。</text>
          <view class="hero-stats">
            <view><text class="stat-value">¥{{ money(progress.total_commission_amount) }}</text><text class="stat-label">累计佣金</text></view>
            <view><text class="stat-value">{{ progress.total_order_count }}</text><text class="stat-label">成交单数</text></view>
          </view>
        </view>

        <view class="progress-card">
          <text class="card-title">{{ progress.next_level ? `升级到 ${progress.next_level.name}` : '已达到最高等级' }}</text>
          <template v-if="progress.next_level">
            <view class="progress-row">
              <text class="progress-label">累计佣金</text>
              <text class="progress-value">{{ money(progress.total_commission_amount) }} / {{ money(progress.next_level.min_commission_amount) }}</text>
            </view>
            <view class="bar"><view class="bar-inner" :style="{ width: commissionPercent + '%' }" /></view>
            <view class="progress-row">
              <text class="progress-label">成交单数</text>
              <text class="progress-value">{{ progress.total_order_count }} / {{ progress.next_level.min_order_count }}</text>
            </view>
            <view class="bar"><view class="bar-inner" :style="{ width: orderPercent + '%' }" /></view>
            <text class="progress-tip">两项条件同时满足后自动升级（等级只升不降）。</text>
          </template>
          <text v-else class="progress-tip">继续保持，佣金将按最高等级系数计算。</text>
        </view>

        <view class="list-card">
          <text class="card-title">等级体系</text>
          <view v-for="item in progress.levels" :key="item.code" class="level-item" :class="{ current: item.code === progress.level_code }">
            <view class="level-main">
              <view class="level-line">
                <text class="level-name">{{ item.name }}</text>
                <text v-if="item.code === progress.level_code" class="level-badge">当前</text>
              </view>
              <text class="level-rule">佣金满 ¥{{ money(item.min_commission_amount) }} 且成交 {{ item.min_order_count }} 单</text>
            </view>
            <text class="level-coefficient">×{{ coefficientText(item.coefficient) }}</text>
          </view>
        </view>
      </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { getDistributionLevels, type DistributionLevelProgress } from '@/api/distribution'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const modules = useModulesStore()
const progress = ref<DistributionLevelProgress | null>(null)
const loading = ref(true)

const currentLevel = computed(() => progress.value?.levels.find((item) => item.code === progress.value?.level_code) ?? null)
const commissionPercent = computed(() => {
  const next = progress.value?.next_level
  if (!next || next.min_commission_amount <= 0) return 100
  return Math.min(100, Math.round(((progress.value?.total_commission_amount || 0) / next.min_commission_amount) * 100))
})
const orderPercent = computed(() => {
  const next = progress.value?.next_level
  if (!next || next.min_order_count <= 0) return 100
  return Math.min(100, Math.round(((progress.value?.total_order_count || 0) / next.min_order_count) * 100))
})

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages/distribution/level')
    return
  }
  await modules.ensureReady()
  if (!modules.isEnabled('module_distribution')) {
    loading.value = false
    return
  }
  loading.value = !progress.value
  try {
    progress.value = await getDistributionLevels(auth.accessToken)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function money(cents?: number) { return ((cents || 0) / 100).toFixed(2) }
function coefficientText(value?: number) { return value === undefined || value === null ? '—' : Number(value).toFixed(3) }

onShow(() => { void load() })
</script>

<style scoped>
.level-page{min-height:100vh;padding:24rpx 24rpx 48rpx;box-sizing:border-box;background:#f4f6f4;color:#191b1f}
.page-loading{padding:100rpx 24rpx;text-align:center;color:#767c85;font-size:26rpx}
.hero-card{position:relative;overflow:hidden;margin-bottom:20rpx;padding:34rpx 30rpx;border-radius:32rpx;background:linear-gradient(135deg,#12d978,#08a152);color:#fff;box-shadow:0 16rpx 40rpx rgba(8,161,82,.18)}
.hero-kicker{display:block;font-size:20rpx;font-weight:800;letter-spacing:3rpx;opacity:.72}
.hero-level{display:block;margin-top:22rpx;font-size:44rpx;font-weight:800}
.hero-desc{display:block;margin-top:12rpx;font-size:23rpx;line-height:1.65;opacity:.9}
.hero-stats{display:flex;margin-top:28rpx}
.hero-stats>view{display:flex;flex:1;flex-direction:column}
.stat-value{font-size:32rpx;font-weight:750}
.stat-label{margin-top:6rpx;font-size:21rpx;opacity:.8}
.progress-card,.list-card{margin-bottom:20rpx;padding:28rpx;border-radius:28rpx;background:#fff}
.card-title{display:block;font-size:30rpx;font-weight:750}
.progress-row{display:flex;align-items:center;justify-content:space-between;margin-top:22rpx}
.progress-label{color:#767c85;font-size:23rpx}
.progress-value{font-size:23rpx;font-weight:650}
.bar{height:12rpx;margin-top:10rpx;border-radius:999rpx;background:#eef2ef;overflow:hidden}
.bar-inner{height:100%;border-radius:999rpx;background:linear-gradient(90deg,#12d978,#08a152)}
.progress-tip{display:block;margin-top:20rpx;padding-top:16rpx;border-top:1rpx solid #eff2f0;color:#8b9199;font-size:22rpx;line-height:1.6}
.level-item{display:flex;align-items:center;gap:16rpx;margin-top:20rpx;padding:22rpx;border:1rpx solid #eff2f0;border-radius:22rpx}
.level-item.current{border-color:#08a152;background:#f3fcf7}
.level-main{flex:1;min-width:0;display:flex;flex-direction:column}
.level-line{display:flex;align-items:center;gap:10rpx}
.level-name{font-size:27rpx;font-weight:700}
.level-badge{padding:3rpx 12rpx;border-radius:999rpx;background:#08a152;color:#fff;font-size:19rpx}
.level-rule{margin-top:8rpx;color:#8b9199;font-size:22rpx}
.level-coefficient{flex:none;color:#08a152;font-size:30rpx;font-weight:750}
</style>
