<template>
  <view class="page">
    <view class="toolbar">
      <input v-model="keyword" class="search" placeholder="搜索校园门店" confirm-type="search" @confirm="reload" />
      <text class="search-btn" @tap="reload">搜索</text>
    </view>

    <view class="filters">
      <view class="chip" :class="{ active: recommended }" @tap="toggleRecommended">推荐门店</view>
      <view class="chip" :class="{ active: sort === 'default' }" @tap="changeSort('default')">综合</view>
      <view class="chip" :class="{ active: sort === 'sales' }" @tap="changeSort('sales')">销量</view>
      <view class="chip" :class="{ active: sort === 'rating' }" @tap="changeSort('rating')">评分</view>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="stores.length === 0" class="empty">暂时还没有营业中的门店。</view>
    <view v-else class="list">
      <view v-for="store in stores" :key="store.id" class="card" :class="{ resting: store.business_status === 'resting' }" @tap="open(store)">
        <image v-if="store.logo_url" class="logo" :src="store.logo_url" mode="aspectFill" />
        <view v-else class="logo placeholder">{{ store.name.slice(0, 1) }}</view>
        <view class="main">
          <view class="title-row">
            <text class="name">{{ store.name }}</text>
            <text v-if="store.is_recommended" class="rec">推荐</text>
            <text class="status" :class="{ closed: store.business_status === 'resting' }">{{ store.business_status === 'resting' ? '打烊中' : '营业中' }}</text>
          </view>
          <view class="meta-row">
            <text class="rating">{{ store.rating_avg.toFixed(1) }}</text>
            <text class="muted">月售 {{ store.monthly_sales }}</text>
            <text class="muted">起送 {{ money(store.min_order_amount) }}</text>
            <text class="muted">配送 {{ store.delivery_fee_amount > 0 ? money(store.delivery_fee_amount) : '免配送费' }}</text>
          </view>
          <text class="notice">{{ store.announcement || store.description || '欢迎进店选购' }}</text>
          <view class="tags">
            <text v-for="tag in store.tags" :key="tag" class="tag">{{ tag }}</text>
            <text class="tag plain">{{ store.product_count }} 件商品</text>
          </view>
        </view>
        <text class="arrow">›</text>
      </view>
    </view>
    <view v-if="hasMore" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { listStores, type StoreSummary } from '@/api/stores'

const stores = ref<StoreSummary[]>([])
const loading = ref(false)
const keyword = ref('')
const recommended = ref(false)
const sort = ref<'default' | 'sales' | 'rating'>('default')
const page = ref(1)
const hasMore = ref(false)
const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async (reset = true) => {
  if (reset) { page.value = 1 }
  loading.value = stores.value.length === 0
  try {
    const result = await listStores({
      keyword: keyword.value.trim(),
      recommended: recommended.value || undefined,
      sort: sort.value,
      page: page.value,
      page_size: 20,
    })
    stores.value = reset ? result.items : [...stores.value, ...result.items]
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}
const reload = () => { void load(true) }
const loadMore = () => { page.value += 1; void load(false) }
const toggleRecommended = () => { recommended.value = !recommended.value; reload() }
const changeSort = (value: 'default' | 'sales' | 'rating') => { sort.value = value; reload() }
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const open = (store: StoreSummary) => {
  if (store.business_status === 'resting') {
    toast('门店打烊中，暂不接单')
    return
  }
  uni.navigateTo({ url: `/pages-store/store-home?id=${store.id}` })
}

onShow(() => { void load(true) })
</script>

<style scoped>
.page { min-height: 100vh; background: #f4f6f4; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.toolbar { display: flex; gap: 16rpx; align-items: center; }
.search { flex: 1; background: #fff; border-radius: 999rpx; padding: 18rpx 28rpx; font-size: 26rpx; }
.search-btn { font-size: 26rpx; color: #08a152; font-weight: 600; }
.filters { display: flex; gap: 14rpx; margin-top: 18rpx; }
.chip { padding: 10rpx 26rpx; border-radius: 999rpx; background: #fff; color: #767c85; font-size: 24rpx; }
.chip.active { background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-weight: 600; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { margin-top: 16rpx; }
.card { display: flex; gap: 20rpx; align-items: flex-start; background: #fff; border-radius: 24rpx; padding: 24rpx; margin-bottom: 16rpx; }
.card.resting { opacity: 0.62; }
.logo { width: 130rpx; height: 130rpx; border-radius: 20rpx; background: #e7f9ef; flex-shrink: 0; }
.logo.placeholder { display: flex; align-items: center; justify-content: center; color: #08a152; font-size: 44rpx; font-weight: 700; }
.main { flex: 1; min-width: 0; }
.title-row { display: flex; align-items: center; gap: 10rpx; }
.name { font-size: 30rpx; font-weight: 700; color: #191b1f; max-width: 320rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rec { font-size: 18rpx; color: #08a152; background: #e7f9ef; padding: 2rpx 10rpx; border-radius: 999rpx; }
.status { margin-left: auto; font-size: 20rpx; color: #08a152; }
.status.closed { color: #9ca3af; }
.meta-row { display: flex; gap: 16rpx; margin-top: 10rpx; font-size: 22rpx; align-items: baseline; }
.rating { color: #f2620a; font-weight: 700; }
.muted { color: #767c85; }
.notice { display: block; margin-top: 10rpx; font-size: 22rpx; color: #767c85; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tags { display: flex; flex-wrap: wrap; gap: 10rpx; margin-top: 10rpx; }
.tag { font-size: 18rpx; color: #08a152; background: #e7f9ef; padding: 3rpx 12rpx; border-radius: 8rpx; }
.tag.plain { color: #767c85; background: #f2f4f3; }
.arrow { color: #d1d5db; font-size: 36rpx; align-self: center; }
.more { text-align: center; color: #08a152; font-size: 24rpx; padding: 20rpx; }
</style>
