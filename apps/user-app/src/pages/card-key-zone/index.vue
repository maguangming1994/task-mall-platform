<template>
  <view :style="navAreaStyle" class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_mall" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
      <view class="hero">
        <image class="hero-sky" src="/static/mall-v2/address-sky.jpg" mode="aspectFill" />
        <view class="hero-mask" />
        <view class="hero-head">
          <button class="hero-back" aria-label="返回" @click="goBack">‹</button>
          <view class="hero-copy">
            <text class="hero-title">卡密专区</text>
            <text class="hero-sub">即买即发 · 自动发放 · 官方授权</text>
          </view>
        </view>
        <view class="search">
          <text class="search-icon">⌕</text>
          <input v-model="keyword" confirm-type="search" placeholder="搜索会员、点卡、激活码" @confirm="search" />
          <button class="search-btn" @click="search">搜索</button>
        </view>
      </view>

      <scroll-view class="chips" scroll-x :show-scrollbar="false">
        <view class="chip" :class="{ on: !category }" @click="category = ''">全部</view>
        <view v-for="name in categories" :key="name" class="chip" :class="{ on: category === name }" @click="category = name">{{ name }}</view>
      </scroll-view>

      <view class="notice">
        <text class="notice-dot">秒</text>
        <text>付款成功后 <text class="strong">1 秒自动发放</text>，订单详情页即可复制卡密</text>
      </view>

      <view class="sec-head"><text>热门卡密</text><text class="sec-sub">{{ total }} 件可售</text></view>

      <view v-if="loading" class="grid">
        <view v-for="index in 4" :key="index" class="card">
          <view class="thumb tm-skeleton" />
          <view class="body"><view class="tm-skeleton" style="height: 30rpx; margin: 12rpx 0;" /><view class="tm-skeleton" style="height: 24rpx; width: 60%;" /></view>
        </view>
      </view>
      <view v-else-if="loadError" class="empty tm-panel">
        <text class="empty-title">卡密专区加载失败</text>
        <text>{{ loadError }}</text>
        <button class="empty-btn" @click="load">重新加载</button>
      </view>
      <view v-else-if="filtered.length" class="grid">
        <view v-for="item in filtered" :key="item.sku_id" class="card" :class="{ 'sold-out': item.sold_out }" @click="openProduct(item)">
          <view class="thumb">
            <image v-if="cover(item)" class="thumb-img" :key="cover(item)" :src="cover(item)" @error="markCoverFailed(failedImageSource($event))" :data-src="cover(item)" mode="aspectFill" />
            <view v-else class="thumb-ph"><image src="/static/mine/pay-bank.svg" mode="aspectFit" style="width:56rpx;height:56rpx;vertical-align:middle;flex:none" /></view>
            <text v-if="!item.sold_out" class="badge">自动发货</text>
            <text v-else class="badge restock">补货中</text>
          </view>
          <view class="body">
            <text class="name">{{ item.product_name }}</text>
            <text class="sub">{{ item.sku_name }}{{ specsText(item) }}</text>
            <view class="foot">
              <text class="price">{{ priceText(item) }}</text>
              <text class="stock" :class="{ low: item.sold_out }">{{ item.sold_out ? '补货中' : `剩 ${item.available_count} 件` }}</text>
            </view>
          </view>
        </view>
      </view>
      <view v-else-if="hasMore" class="more" @click="loadMore">{{ loadingMore ? '加载中…' : '加载更多' }}</view>
      <view v-else class="empty tm-panel">
        <text class="empty-title">暂无匹配卡密</text>
        <text>换个关键词或分类试试</text>
        <button class="empty-btn" @click="reset">查看全部</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { onLoad, onReachBottom } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { resolveApiAssetUrl } from '@/api/http'
import { getCardKeyZone, type CardKeyZoneItem } from '@/api/cardKey'
import { failedImageSource } from '@/utils/productImages'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_mall'))

const items = ref<CardKeyZoneItem[]>([])
const loading = ref(true)
const loadError = ref('')
const keyword = ref('')
const category = ref('')
const page = ref(1)
const pageSize = 20
const total = ref(0)
const hasMore = ref(false)
const loadingMore = ref(false)

const categories = computed(() => Array.from(new Set(items.value.map((item) => item.category_name).filter((name): name is string => Boolean(name)))).slice(0, 6))

const filtered = computed(() => items.value.filter((item) => {
  if (category.value && item.category_name !== category.value) return false
  const key = keyword.value.trim()
  if (!key) return true
  return item.product_name.includes(key) || item.sku_name.includes(key)
}))

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})

async function load() {
  loading.value = true
  loadError.value = ''
  page.value = 1
  try {
    const result = await getCardKeyZone({ keyword: keyword.value.trim() || undefined, page: 1, page_size: pageSize })
    items.value = result.items
    total.value = result.pagination.total
    hasMore.value = result.pagination.has_more
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请稍后重试。'
  } finally {
    loading.value = false
  }
}

async function loadMore() {
  if (!hasMore.value || loading.value || loadingMore.value) return
  loadingMore.value = true
  try {
    const next = page.value + 1
    const result = await getCardKeyZone({ keyword: keyword.value.trim() || undefined, page: next, page_size: pageSize })
    // 分页期间库存变化可能让同一 SKU 落在相邻两页，追加前按 sku_id 去重。
    const seen = new Set(items.value.map((item) => item.sku_id))
    items.value = [...items.value, ...result.items.filter((item) => !seen.has(item.sku_id))]
    page.value = next
    total.value = result.pagination.total
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载更多失败', icon: 'none' })
  } finally {
    loadingMore.value = false
  }
}

function search() {
  if (!loading.value) void load()
}

function reset() {
  keyword.value = ''
  category.value = ''
  void load()
}

onReachBottom(() => { void loadMore() })

// 记录加载失败的封面，回退到占位图，避免缩略图破图。
const failedCovers = ref(new Set<string>())

function cover(item: CardKeyZoneItem) {
  const url = resolveApiAssetUrl(item.cover_url) || ''
  return url && !failedCovers.value.has(url) ? url : ''
}

function markCoverFailed(url: string) {
  if (url) failedCovers.value.add(url)
}

function specsText(item: CardKeyZoneItem) {
  const values = Object.values(item.specs || {}).filter(Boolean)
  return values.length ? ` · ${values.join(' / ')}` : ''
}

function priceText(item: CardKeyZoneItem) {
  const option = item.purchase_options.find((entry) => entry.purchase_mode === 'cash')
    || item.purchase_options[0]
  if (!option) return '暂未定价'
  if (option.purchase_mode === 'cash') return `¥${(option.cash_amount / 100).toFixed(2)}`
  if (option.purchase_mode === 'points') return `${option.points.toLocaleString()} 积分`
  return `¥${(option.cash_amount / 100).toFixed(2)} + ${option.points}积分`
}

function openProduct(item: CardKeyZoneItem) {
  if (!item.product_id) return
  uni.navigateTo({ url: `/pages/product-detail/index?id=${encodeURIComponent(item.product_id)}` })
}

function goBack() {
  if (getCurrentPages().length > 1) return uni.navigateBack()
  uni.reLaunch({ url: '/pages/products/index' })
}
</script>

<style scoped>
.page{min-height:100vh;padding-bottom:60rpx;background:#F4F6F4;color:#191B1F}
.hero{position:relative;overflow:hidden;padding:max(calc(16rpx + var(--status-bar-height, 0px)), var(--tm-custom-header-top, 0px)) 28rpx 28rpx;background:#dcf8ec}
.hero-sky,.hero-mask{position:absolute;inset:0;width:100%;height:100%}
.hero-mask{background:linear-gradient(105deg,rgba(230,255,242,.97),rgba(230,255,242,.72) 45%,transparent)}
.hero-head{position:relative;display:flex;flex-direction:column;align-items:flex-start;gap:16rpx}
.hero-back{display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;margin:0;padding:0;border-radius:50%;background:#ffffffda;color:#18352c;font-size:38rpx;line-height:56rpx}
.hero-back::after{border:0}
.hero-copy{display:flex;flex-direction:column}
.hero-title{color:#142c23;font-size:42rpx;font-weight:800;letter-spacing:2rpx}
.hero-sub{margin-top:6rpx;color:#405d51;font-size:23rpx}
.search{position:relative;display:flex;align-items:center;gap:14rpx;margin-top:28rpx;padding:10rpx 10rpx 10rpx 24rpx;border-radius:999rpx;background:#fff;box-shadow:0 10rpx 28rpx rgba(4,85,52,.18)}
.search-icon{color:#9AA0A6;font-size:30rpx}
.search input{flex:1;font-size:26rpx;color:#191B1F}
.search-btn{height:62rpx;margin:0;padding:0 28rpx;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:25rpx;font-weight:700;line-height:62rpx}
.search-btn::after{border:0}
.chips{display:flex;gap:14rpx;padding:24rpx 28rpx 4rpx;white-space:nowrap}
.chip{display:inline-flex;align-items:center;height:56rpx;padding:0 26rpx;border-radius:999rpx;background:#fff;color:#5B6068;font-size:24rpx;flex:none}
.chip.on{background:#E7F9EF;color:#08A152;font-weight:700;box-shadow:inset 0 0 0 2rpx #0BBF63}
.notice{display:flex;align-items:center;gap:12rpx;margin:20rpx 28rpx 0;padding:18rpx 22rpx;border-radius:20rpx;background:#FFF7E6;color:#8A6100;font-size:23rpx;line-height:1.5}
.notice-dot{display:flex;align-items:center;justify-content:center;width:38rpx;height:38rpx;border-radius:50%;background:#F2620A;color:#fff;font-size:20rpx;font-weight:700;flex:none}
.notice .strong{font-weight:800;color:#F2620A}
.sec-head{display:flex;align-items:center;justify-content:space-between;padding:30rpx 28rpx 16rpx}
.sec-head text:first-child{font-size:32rpx;font-weight:800}
.sec-sub{color:#9AA0A6;font-size:23rpx}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:20rpx;padding:0 24rpx}
.card{overflow:hidden;border-radius:26rpx;background:#fff;box-shadow:0 8rpx 24rpx rgba(23,26,23,.05)}
.card.sold-out{opacity:.72}
.thumb{position:relative;height:230rpx;background:linear-gradient(145deg,#E7F9EF,#FFF2E5)}
.thumb-img{width:100%;height:100%}
.thumb-ph{display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:#08A152;font-size:64rpx;font-weight:900}
.badge{position:absolute;top:14rpx;left:14rpx;padding:6rpx 14rpx;border-radius:10rpx;background:rgba(8,161,82,.92);color:#fff;font-size:19rpx;font-weight:700}
.badge.restock{background:rgba(107,114,128,.9)}
.body{display:flex;flex-direction:column;padding:18rpx 20rpx 22rpx}
.name{display:block;font-size:26rpx;font-weight:700;line-height:1.4;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sub{display:block;margin-top:8rpx;color:#9AA0A6;font-size:21rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.foot{display:flex;align-items:flex-end;justify-content:space-between;margin-top:14rpx}
.price{color:#E56A16;font-size:30rpx;font-weight:800}
.stock{color:#9AA0A6;font-size:20rpx}
.stock.low{color:#E7A23A}
.empty{margin:30rpx 28rpx;padding:70rpx 30rpx;text-align:center;border-radius:26rpx;background:#fff}
.empty-title{display:block;margin-bottom:10rpx;font-size:30rpx;font-weight:800}
.empty text{display:block;color:#9AA0A6;font-size:24rpx}
.empty-btn{width:260rpx;height:72rpx;margin:26rpx auto 0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:26rpx;font-weight:700;line-height:72rpx}
.empty-btn::after{border:0}
.more{margin:24rpx 28rpx 0;padding:24rpx;border-radius:999rpx;background:#fff;color:#08A152;font-size:25rpx;font-weight:700;text-align:center;box-shadow:0 8rpx 24rpx rgba(23,26,23,.05)}
.mp-skeleton{display:block}
</style>
