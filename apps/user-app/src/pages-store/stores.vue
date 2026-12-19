<template>
  <view class="page">
    <view v-if="!modules.resolved" class="empty">正在加载门店…</view>
    <ModulePlaceholder v-else-if="!moduleEnabled" code="module_store" />
    <template v-else>
    <view class="shop-intro">
      <view class="shop-lead"><text class="shop-eyebrow">校园好店</text><text class="shop-headline">逛逛校内好店</text><text class="shop-caption">找门店、看特价，选购校园好物</text></view>
      <view class="shop-front"><view class="shop-awning" /><view class="shop-door" /><view class="shop-window" /></view>
    </view>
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

    <view v-if="specials.length" class="specials">
      <view class="specials-head">
        <text class="specials-title">今日特价</text>
        <text class="specials-sub">本校商家限时特惠</text>
      </view>
      <scroll-view scroll-x class="specials-scroll" :show-scrollbar="false">
        <view class="specials-row">
          <view v-for="item in specials" :key="item.id" class="special" @tap="openSpecial(item)">
            <view class="special-media">
              <image v-if="item.cover_url" class="special-img" :src="resolveApiAssetUrl(item.cover_url)" mode="aspectFill" />
              <view v-else class="special-img placeholder">特</view>
              <text class="special-tag">特价</text>
            </view>
            <text class="special-name">{{ item.name }}</text>
            <text v-if="item.store" class="special-store">{{ item.store.name }}</text>
            <view class="special-price-row">
              <text class="special-price">¥{{ priceText(item.special_price_amount) }}</text>
              <text v-if="item.original_price_amount" class="special-origin">¥{{ priceText(item.original_price_amount) }}</text>
            </view>
          </view>
        </view>
      </scroll-view>
    </view>

    <view class="promo">
      <view class="promo-main">
        <text class="promo-title">校园代理推广</text>
        <text class="promo-sub">把本校好店好价分享给同学，赚推广奖励</text>
      </view>
      <text class="promo-btn" @tap="openPromotion">去推广</text>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="stores.length === 0" class="empty">暂时还没有营业中的门店。</view>
    <view v-else class="list">
      <view v-for="store in stores" :key="store.id" class="card" :class="{ resting: store.business_status === 'resting' }" @tap="open(store)">
        <image v-if="store.logo_url" class="logo" :src="store.logo_url" mode="aspectFill" />
        <view v-else class="logo placeholder"><image src="/static/mall-v2/house.jpg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
        <view class="main">
          <view class="title-row">
            <text class="name">{{ store.name }}</text>
            <text v-if="store.is_pinned" class="rec pinned">置顶</text>
            <text v-if="store.is_good_store" class="rec good">好店</text>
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
    </template>
  </view>
</template>

<script setup lang="ts">
import { resolveApiAssetUrl } from '@/api/http'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { listSpecialProducts, listStores, type StoreSpecialProduct, type StoreSummary } from '@/api/stores'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_store'))
const stores = ref<StoreSummary[]>([])
const specials = ref<StoreSpecialProduct[]>([])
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
const priceText = (cents: number) => (cents / 100).toFixed(2).replace(/\.00$/, '')
const loadSpecials = async () => {
  try {
    const result = await listSpecialProducts({ limit: 10 })
    specials.value = result.items
  } catch {
    /* 特价读取失败时隐藏专区，不影响门店列表 */
  }
}
const openSpecial = (item: StoreSpecialProduct) => {
  uni.navigateTo({ url: `/pages-store/product?id=${encodeURIComponent(item.id)}` })
}
const openPromotion = () => {
  uni.navigateTo({ url: '/pages/referrals/index' })
}
const open = (store: StoreSummary) => {
  if (store.business_status === 'resting') {
    toast('门店打烊中，暂不接单')
    return
  }
  uni.navigateTo({ url: `/pages-store/store-home?id=${store.id}` })
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void load(true)
  void loadSpecials()
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: #f4f6f4; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.toolbar { display: flex; gap: 16rpx; align-items: center; }
.search { flex: 1; background: #fff; border-radius: 999rpx; padding: 18rpx 28rpx; font-size: 26rpx; }
.search-btn { font-size: 26rpx; color: #08a152; font-weight: 600; }
.filters { display: flex; gap: 14rpx; margin-top: 18rpx; }
.chip { padding: 10rpx 26rpx; border-radius: 999rpx; background: #fff; color: #767c85; font-size: 24rpx; }
.chip.active { background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-weight: 600; }
.specials { margin-top: 22rpx; background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx; }
.specials-head { display: flex; align-items: baseline; gap: 14rpx; padding: 0 4rpx; }
.specials-title { font-size: 30rpx; font-weight: 700; color: #191b1f; }
.specials-sub { font-size: 22rpx; color: #9ca3af; }
.specials-scroll { margin-top: 18rpx; white-space: nowrap; }
.specials-row { display: inline-flex; gap: 18rpx; }
.special { width: 190rpx; flex-shrink: 0; }
.special-media { position: relative; width: 190rpx; height: 190rpx; border-radius: 18rpx; overflow: hidden; background: #e7f9ef; }
.special-img { width: 100%; height: 100%; }
.special-img.placeholder { display: flex; align-items: center; justify-content: center; color: #08a152; font-size: 52rpx; font-weight: 700; }
.special-tag { position: absolute; left: 0; top: 0; padding: 4rpx 14rpx; font-size: 18rpx; color: #fff; background: #f2620a; border-radius: 0 0 14rpx 0; }
.special-name { display: block; margin-top: 10rpx; font-size: 24rpx; color: #191b1f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.special-store { display: block; margin-top: 2rpx; font-size: 20rpx; color: #9ca3af; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.special-price-row { display: flex; align-items: baseline; gap: 8rpx; margin-top: 6rpx; }
.special-price { font-size: 28rpx; font-weight: 700; color: #f2620a; }
.special-origin { font-size: 20rpx; color: #b6bcc4; text-decoration: line-through; }
.promo { display: flex; align-items: center; gap: 20rpx; margin-top: 18rpx; padding: 26rpx 28rpx; border-radius: 24rpx; background: linear-gradient(135deg, #eafcf2, #d9f7e7); }
.promo-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6rpx; }
.promo-title { font-size: 28rpx; font-weight: 700; color: #0b6b3a; }
.promo-sub { font-size: 22rpx; color: #3f7a5b; }
.promo-btn { flex-shrink: 0; padding: 12rpx 28rpx; border-radius: 999rpx; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 24rpx; font-weight: 600; }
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
.rec.pinned { color: #c2410c; background: #fff1e6; }
.rec.good { color: #7c3aed; background: #f3ecff; }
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

.shop-intro{display:flex;align-items:center;justify-content:space-between;gap:20rpx;padding:36rpx 34rpx;margin-bottom:24rpx;border-radius:34rpx;background:linear-gradient(118deg,#084839,#087855);color:white}
.shop-lead{flex:1;min-width:0}.shop-eyebrow,.shop-headline,.shop-caption{display:block}
.shop-eyebrow{font-size:21rpx;color:#cffba9;font-weight:700;letter-spacing:3rpx}
.shop-headline{font-size:42rpx;font-weight:800;margin:10rpx 0}.shop-caption{font-size:23rpx;color:#e3f9ed;line-height:1.55}
.shop-front{width:134rpx;height:99rpx;background:#fff5ce;border-radius:9rpx;position:relative;flex:none;transform:rotate(5deg);margin:24rpx 14rpx 0 0;box-shadow:8rpx 12rpx #034f42}
.shop-awning{position:absolute;top:-24rpx;left:-10rpx;width:154rpx;height:44rpx;background:repeating-linear-gradient(90deg,#ff9c55 0,#ff9c55 22rpx,#fff 22rpx,#fff 44rpx);border-radius:16rpx 16rpx 10rpx 10rpx;box-shadow:0 7rpx #edcc93}
.shop-door,.shop-window{position:absolute;background:#17665c;border-radius:6rpx 6rpx 0 0;bottom:0;right:14rpx;width:37rpx;height:60rpx}
.shop-window{left:14rpx;bottom:20rpx;width:52rpx;height:39rpx;background:linear-gradient(135deg,#7adac3 50%,#43b69c 50%);border-bottom:6rpx solid #d79043}
.page .toolbar{border-radius:50rpx;padding:8rpx;background:white;box-shadow:0 7rpx 18rpx #093d2610}
.page .search-btn{padding:15rpx 34rpx;color:white;background:#068955;border-radius:42rpx}
.page .filters{gap:10rpx}.page .chip{padding:12rpx 22rpx}.page .title-row{flex-wrap:wrap}
.page .promo{background:#fff4de}.page .promo-title{color:#7f470d}.page .promo-sub{color:#956025}.page .promo-btn{background:#9b5618}
.page .name{font-weight:800;font-size:31rpx}.page .logo{border-radius:25rpx}
</style>
