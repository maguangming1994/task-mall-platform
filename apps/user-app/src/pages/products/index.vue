<template>
  <view class="page" :style="topSafeAreaStyle">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_mall" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
      <template v-if="ranking">
        <view class="rank-nav"><text @click="backFromRank">‹</text>积分热卖榜</view>
        <view class="podium" :class="{ vacant: !products.length }">
          <view class="board-title">积分热卖榜</view>
          <text>近 30 天净销量 · 热卖 TOP</text>
          <view class="winners">
            <view v-for="(item,i) in products.slice(0,3)" :key="item.id" class="winner" :class="'place-'+i" @click="openProduct(item.id)">
              <image v-if="cover(item)" :key="cover(item)" :src="cover(item)" @error="markFailed(failedImageSource($event))" :data-src="cover(item)" mode="aspectFill" />
              <view v-else class="podium-art" :style="demoArt(item)"><image v-if="!demoArt(item)" :src="placeholder(item)" mode="aspectFit" style="width:50rpx;height:50rpx;vertical-align:middle;flex:none" /></view>
              <view class="medal">{{ i+1 }}</view><text>{{ item.name }}</text>
            </view>
          </view>
        </view>
        <view v-if="loading" class="empty">正在加载热卖榜…</view>
        <view v-else-if="loadError" class="empty" @click="load">加载失败，点击重试</view>
        <view v-else-if="!products.length" class="empty">近 30 天暂无上榜商品</view>
      <view v-if="products.length" class="rank-list">
        <view v-for="(product, idx) in products" :key="product.id" class="r-row" @click="openProduct(product.id)">
          <view class="r-no" :class="'r-no-' + (idx + 1)">{{ idx + 1 }}</view>
          <image v-if="cover(product)" class="r-img" :key="cover(product)" :src="cover(product)" @error="markFailed(failedImageSource($event))" :data-src="cover(product)" mode="aspectFill" />
          <view v-else-if="demoArt(product)" class="r-img" :style="demoArt(product)" />
          <view v-else class="r-img placeholder"><image :src="placeholder(product)" mode="aspectFit" style="width:54rpx;height:54rpx;vertical-align:middle;flex:none" /></view>
          <view class="r-main">
            <text class="r-name">{{ product.name }}</text>
            <text class="r-meta">{{ `近30天已售 ${rankSold(product)} 件` }}</text>
          </view>
          <view class="r-pts">{{ lowestPrice(product) }}</view>
          <button class="r-cart" @click.stop="addProductToCart(product)" aria-label="加入购物车" />
        </view>
      </view>

      </template>
      <template v-else>
      <view class="hero-banner">
        <view class="hero-bg" /><view v-if="showSky" class="sky" />
        <view class="hero-mask" />
        <view class="hero-inner">
          <view class="hero-head">
            <view class="hero-title-wrap">
              <text class="hero-title">积分商城</text>
              <text class="hero-sub">校园专属 · 积分兑好物</text>
            </view>
          </view>

          <view class="search-full" @click="focusSearch">
            <text class="search-icon">⌕</text>
            <input v-model="keyword" confirm-type="search" placeholder="搜索商品名称、分类" @confirm="showGoods" :focus="searchFocused" @blur="searchFocused = false" />
            <button class="search-btn" @click.stop="showGoods">搜索</button>
          </view>

          <view class="king">
            <view class="king-cell" @click="goOrders">
              <view class="king-icon king-green"></view>
              <text class="king-label">我的订单</text>
            </view>
            <view class="king-cell" @click="openCart">
              <view class="king-icon king-orange"></view>
              <text v-if="cartItemCount" class="cart-badge">{{ cartItemCount }}</text><text class="king-label">购物车</text>
            </view>
            <view class="king-cell" @click="goCoupons">
              <view class="king-icon king-red"></view>
              <text class="king-label">我的优惠券</text>
            </view>
            <view class="king-cell" @click="goCouponCenter">
              <view class="king-icon king-purple"></view>
              <text class="king-label">领券中心</text>
            </view>
          </view>
        </view>
      </view>

      <DecorationRenderer
        v-if="decoration.sections.length"
        :page="decoration"
        @navigate="handleDecorationLink"
      />

      <view class="campus-pick" role="button" aria-label="校园精选" @click="showGoods" />
      <view v-if="flashProducts.length && !keyword.trim()" class="flash">
        <view class="sec-title"><text class="sec-h2 flash-label">今日精选</text><text class="more" @click="showGoods">更多好物 ›</text></view>
        <view class="flash-scroll">
          <view v-for="(product, idx) in flashProducts" :key="product.id" class="f-item" @click="openProduct(product.id)">
            <image v-if="cover(product)" class="f-img" :key="cover(product)" :src="cover(product)" @error="markFailed(failedImageSource($event))" :data-src="cover(product)" mode="aspectFill" />
            <view v-else-if="demoArt(product)" class="f-img" :style="demoArt(product)" />
          <view v-else class="f-img placeholder"><image :src="placeholder(product)" mode="aspectFit" style="width:54rpx;height:54rpx;vertical-align:middle;flex:none" /></view>
            <text class="f-name">{{ product.name }}</text>
            <view class="f-price">
              <text class="now">{{ lowestPrice(product) }}</text>
              <button class="g-cart" aria-label="加入购物车" @click.stop="addProductToCart(product)" />
            </view>
          </view>
        </view>
      </view>

      <view class="card-key-entry" @click="goCardKeyZone">
        <view class="ck-badge">秒发</view>
        <view class="ck-copy">
          <text class="ck-title">卡密专区</text>
          <text class="ck-sub">影音会员 · 网盘工具 · 激活码，付款后自动发放</text>
        </view>
        <text class="ck-arrow">›</text>
      </view>

      <view class="rank-entry" @click="openRanking">
        <view id="hot-entry" />
        <view class="rank-left">
          <text class="rank-trophy"></text>
          <view class="rank-text">
            <text class="rank-title">积分热卖榜</text>
            <text class="rank-sub">大家都在兑换的热门好物</text>
          </view>
        </view>
        <text class="rank-arrow">›</text>
      </view>

      <view class="sec-title sec-title-goods" id="product-list">
        <text class="sec-h2">为你推荐</text>
        <view class="more" @click="rotateGoods">
          <text>⟳ 换一批</text>
        </view>
      </view>

      <view v-if="loading" class="goods">
        <view v-for="index in 4" :key="index" class="g-card">
          <view class="g-cover tm-skeleton" />
          <view class="g-body">
            <view class="tm-skeleton" style="height: 28rpx; margin-bottom: 10rpx; border-radius: 6rpx;" />
            <view class="tm-skeleton" style="height: 28rpx; width: 60%; border-radius: 6rpx;" />
          </view>
        </view>
      </view>
      <view v-else-if="loadError" class="load-error tm-panel">
        <text class="empty-title">商品列表加载失败</text>
        <text>{{ loadError }}</text>
        <button @click="load">重新加载</button>
      </view>
      <view v-else-if="filteredProducts.length" class="goods">
        <view v-for="(product, idx) in filteredProducts" :key="product.id" class="g-card" @click="openProduct(product.id)">
          <image v-if="cover(product)" class="g-cover" :key="cover(product)" :src="cover(product)" @error="markFailed(failedImageSource($event))" :data-src="cover(product)" mode="aspectFill" />
          <view v-else-if="demoArt(product)" class="g-cover" :style="demoArt(product)" />
          <view v-else class="g-cover placeholder"><image :src="placeholder(product)" mode="aspectFit" style="width:54rpx;height:54rpx;vertical-align:middle;flex:none" /></view>
          <view class="g-body">
            <text class="g-name">{{ product.name }}</text>
            <text class="g-sub">{{ product.subtitle || product.description_text || '' }}</text>
            <view class="g-foot">
              <text class="g-price">{{ lowestPrice(product) }}</text>
              <button class="g-cart" @click.stop="addProductToCart(product)" aria-label="加入购物车" />
            </view>
          </view>
        </view>
      </view>
      <view v-else class="empty tm-panel">
        <text class="empty-title">没有找到匹配商品</text>
        <text>换个关键词或分类试试</text>
      </view>
      </template>
    </template>
    <AppTabBar current-target="products" />
  </view>
</template>

<script setup lang="ts">
import { demoArt } from '@/utils/mallArtwork'
import { onPageScroll, onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import AppTabBar from '@/components/AppTabBar.vue'
import { loadAppearanceContent, type MallAppearance } from '@/api/appearance'
import { addCartItem, getCart } from '@/api/cart'
import { categoryArt, failedImageSource, useProductImages } from '@/utils/productImages'
import { listProductCategories, listProducts, type MallProduct, type ProductCategory } from '@/api/products'
import { useAuthStore } from '@/stores/auth'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, loadPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_mall'))

const topSafeAreaStyle = createTopSafeAreaStyle()
const products = ref<MallProduct[]>([])
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())
const categories = ref<ProductCategory[]>([])
const loading = ref(false)
const loadError = ref('')
const keyword = ref('')
const searchFocused = ref(false)

function focusSearch() {
  searchFocused.value = true
}
const cartItemCount = ref(0)
const auth = useAuthStore()
const mallAppearance = ref<MallAppearance>({
  brand: { logo_url: '', logo_text: 'L', name: '任务商城', caption: 'TASK · REWARD · LIFE' },
  assurances: [
    { id: 'same_price', label: '同端同价', description: '各端价格保持一致', mark: '价', icon_url: '', tone: 'yellow' },
    { id: 'payments', label: '三种支付', description: '现金、积分、混合', mark: '付', icon_url: '', tone: 'cyan' },
    { id: 'after_sales', label: '售后可查', description: '退款进度完整留痕', mark: '退', icon_url: '', tone: 'green' },
  ],
})

const ranking = ref(false)
const showSky = ref(false)
onPageScroll(({ scrollTop }) => { showSky.value = scrollTop > uni.upx2px(340) })
const offset = ref(0)
onLoad(query => { ranking.value = query?.view === 'ranking' })
const filteredProducts = computed(() => {
  const term = keyword.value.trim().toLowerCase()
  const items = products.value.filter(p => [p.name, p.subtitle, p.description_text, p.category?.name].some(v => v?.toLowerCase().includes(term)))
  const start = offset.value % (items.length || 1)
  return [...items.slice(start), ...items.slice(0, start)]
})
const flashProducts = computed(() => products.value.slice(0, 3))
function rotateGoods() {
  const count = filteredProducts.value.length
  if (count < 2) return uni.showToast({ title: '暂无更多商品', icon: 'none' })
  offset.value += count > 6 ? 6 : Math.ceil(count / 2)
}
function showGoods() { uni.pageScrollTo({ selector: '#hot-entry', duration: 220 }) }
function backFromRank() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/products/index' })
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})
onPullDownRefresh(async () => { try { await modules.ensureReady(); if (!moduleEnabled.value) return; await load() } finally { uni.stopPullDownRefresh() } })

async function load() {
  loading.value = products.value.length === 0
  loadError.value = ''
  try {
    const [productResult, categoryResult, appearanceResult, cartResult, decorationResult] = await Promise.all([
      listProducts(undefined, undefined, ranking.value ? 'hot' : undefined),
      listProductCategories(),
      loadAppearanceContent().catch(() => null),
      auth.isAuthenticated ? getCart(auth.accessToken).catch(() => null) : Promise.resolve(null),
      loadPageDecoration(),
    ])
    resetImages()
    products.value = productResult.items
    categories.value = categoryResult.items
    if (appearanceResult) mallAppearance.value = appearanceResult.mall
    decoration.value = decorationResult?.pages?.mall || emptyDecorationPage()
    cartItemCount.value = cartResult?.items.reduce((count, item) => count + item.quantity, 0) || 0
  }
  catch (error) { loadError.value = error instanceof Error ? error.message : '请稍后重试。'; uni.showToast({ title: loadError.value, icon: 'none' }) }
  finally { loading.value = false }
}

function allOptions(product: MallProduct) { return product.skus.flatMap((sku) => sku.purchase_options.filter((option) => option.enabled)) }
const { sources, markFailed, resetImages } = useProductImages()
function cover(product: MallProduct) { return sources(product)[0] || '' }
function placeholder(product: MallProduct) { return categoryArt(product.category?.name) || '/static/community-ui/bag.svg' }
function optionPrice(option: PurchaseOptionLike) {
  if (option.purchase_mode === 'cash') return `¥${(option.cash_amount / 100).toFixed(2).replace(/\.00$/, '')}`
  if (option.purchase_mode === 'points') return `${option.points.toLocaleString()} 积分`
  return `¥${(option.cash_amount / 100).toFixed(2).replace(/\.00$/, '')} + ${option.points.toLocaleString()}积分`
}
type PurchaseOptionLike = { purchase_mode: string; cash_amount: number; points: number }
function lowestPrice(product: MallProduct) {
  const options = allOptions(product)
  if (!options.length) return '暂未定价'
  const cash = options.filter((option) => option.purchase_mode === 'cash').sort((a, b) => a.cash_amount - b.cash_amount)[0]
  return optionPrice(cash || options[0])
}
function openProduct(id: string) { uni.navigateTo({ url: `/pages/product-detail/index?id=${encodeURIComponent(id)}` }) }
function handleDecorationLink(link: string) {
  if (link.startsWith('tasks:')) {
    const categoryValue = link.slice('tasks:'.length)
    if (categoryValue) uni.setStorageSync('task_mall_hall_category', categoryValue)
    return uni.navigateTo({ url: '/pages/tasks/index' })
  }
  const routes: Record<string, string> = {
    tasks: '/pages/tasks/index',
    products: '/pages/products/index',
    community: '/pages/community/index',
    notifications: '/pages/notifications/index',
    orders: '/pages/orders/index',
    assets: '/pages/assets/index',
    push: '/pages/push-center/index',
    second_hand: '/pages/second-hand/index',
    secondhand: '/pages/second-hand/index',
    material: '/pages/material/index',
    express_pickup: '/pages-express/index',
    referrals: '/pages/referrals/index',
    identity: '/pages/identity-verification/index',
    address: '/pages/addresses/index',
    invite: '/pages/distribution/invite',
    mall: '/pages/products/index',
  }
  const url = routes[link]
  if (url) uni.navigateTo({ url })
}
function openCart() { uni.navigateTo({ url: '/pages/cart/index' }) }
function goOrders() { uni.navigateTo({ url: '/pages/orders/index' }) }
function goCoupons() { uni.navigateTo({ url: '/pages/coupons/index' }) }
function goCouponCenter() { uni.navigateTo({ url: '/pages/coupon-center/index' }) }
function openRanking() { uni.navigateTo({ url: '/pages/products/index?view=ranking' }) }
function goCardKeyZone() { uni.navigateTo({ url: '/pages/card-key-zone/index' }) }

async function addProductToCart(product: MallProduct) {
  if (!auth.isAuthenticated) {
    uni.showToast({ title: '请先登录', icon: 'none' })
    return
  }
  const available = product.skus.filter(s => s.stock > 0 && s.purchase_options.some(o => o.enabled))
  if (available.length > 1 || available[0]?.purchase_options.filter(o => o.enabled).length > 1) {
    return uni.navigateTo({ url: '/pages/product-detail/index?select=1&id=' + encodeURIComponent(product.id) })
  }
  const option = available[0]?.purchase_options.find(o => o.enabled)
  const sku = product.skus.find((s) => s.purchase_options.some((o) => o.id === option?.id))
  if (!sku || !option) {
    uni.showToast({ title: '该商品暂不可购买', icon: 'none' })
    return
  }
  try {
    await addCartItem(auth.accessToken, sku.id, option.purchase_mode, 1)
    uni.showToast({ title: '已加入购物车', icon: 'success' })
    const cartResult = await getCart(auth.accessToken).catch(() => null)
    cartItemCount.value = cartResult?.items.reduce((count, item) => count + item.quantity, 0) || 0
  }
  catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加入购物车失败', icon: 'none' })
  }
}

function rankSold(product: MallProduct) {
  const count = (product as any).sales_count || (product as any).exchanged_count || (product as any).sold_count || 0
  if (count >= 1000) return `${(count / 1000).toFixed(1)}k`
  return String(count)
}
</script>

<style scoped>
.page { min-height: 100vh; padding-bottom: calc(152rpx + env(safe-area-inset-bottom)); background: #F2F8F2; color: #191B1F; }

/* 顶部校园插画头图 */
.hero-banner { position: relative; padding: 0 32rpx 28rpx; background: linear-gradient(180deg, #D8F0DC 0%, #EAF7EC 60%, #F2F8F2 100%); overflow: hidden; }
.hero-bg { position: absolute; left: 0; right: 0; top: 0; width: 100%; height: 300rpx; }
.hero-mask { position: absolute; left: 0; right: 0; top: 0; width: 100%; height: 300rpx; background: linear-gradient(180deg, rgba(216,240,220,0.05) 0%, rgba(234,247,236,0.5) 60%, rgba(242,248,242,1) 100%); }
.hero-inner { position: relative; z-index: 1; }
.hero-head { display: flex; align-items: center; justify-content: space-between; padding-top: 12rpx; }
.hero-title-wrap { display: flex; flex-direction: column; gap: 6rpx; }
.hero-title { font-size: 48rpx; font-weight: 900; color: #1F2A24; letter-spacing: 2rpx; }
.hero-sub { font-size: 24rpx; color: #4A6B55; }
.cart-btn { position: relative; width: 76rpx; height: 76rpx; border-radius: 50%; background: #fff; border: 1rpx solid #EDEFEF; display: flex; align-items: center; justify-content: center; font-size: 28rpx; box-shadow: 0 4rpx 12rpx rgba(23,26,23,0.08); }
.cart-btn::after { border: 0; }
.cart-icon { font-size: 30rpx; }
.cart-badge { position: absolute; top: -6rpx; right: -6rpx; min-width: 30rpx; height: 30rpx; border-radius: 16rpx; background: #FF3B30; color: #fff; font-size: 18rpx; font-weight: 700; display: flex; align-items: center; justify-content: center; padding: 0 6rpx; }

/* 搜索框 */
.search-full { display: flex; align-items: center; gap: 12rpx; height: 80rpx; margin-top: 28rpx; padding: 0 12rpx 0 28rpx; border-radius: 40rpx; background: #fff; border: 2rpx solid #0BBF63; color: #AEB3BB; font-size: 26rpx; box-shadow: 0 6rpx 18rpx rgba(11,191,99,0.15); }
.search-full input { flex: 1; height: 80rpx; color: #191B1F; font-size: 26rpx; }
.search-icon { color: #0BBF63; font-size: 32rpx; }
.search-btn { flex: none; height: 60rpx; padding: 0 32rpx; border-radius: 30rpx; background: #0BBF63; color: #fff; font-size: 26rpx; font-weight: 700; line-height: 60rpx; }
.search-btn::after { border: 0; }

/* 金刚区 4 个白底图标卡 */
.king { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20rpx; margin-top: 28rpx; }
.king-cell { display: flex; flex-direction: column; align-items: center; gap: 10rpx; }
.king-icon { width: 96rpx; height: 96rpx; border-radius: 24rpx; background: #fff; display: flex; align-items: center; justify-content: center; box-shadow: 0 4rpx 14rpx rgba(23,26,23,0.06); }
.king-emoji { font-size: 44rpx; }
.king-label { font-size: 24rpx; color: #2A3A2F; font-weight: 600; }

/* 校园精选绿色 banner */
.campus-pick { display: flex; align-items: center; justify-content: space-between; margin: 24rpx 24rpx 0; padding: 28rpx 28rpx; border-radius: 28rpx; background: linear-gradient(120deg, #3FCF7A, #0BBF63); color: #fff; box-shadow: 0 10rpx 30rpx rgba(11,191,99,0.3); }
.campus-text { display: flex; flex-direction: column; gap: 6rpx; }
.campus-title { font-size: 36rpx; font-weight: 900; letter-spacing: 1rpx; }
.campus-sub { font-size: 22rpx; opacity: 0.9; }
.campus-arrow { font-size: 44rpx; font-weight: 700; }

/* 限时秒杀 */
.flash { background: #fff; border-radius: 28rpx; margin: 24rpx 24rpx 0; padding-bottom: 24rpx; box-shadow: 0 4rpx 16rpx rgba(23,26,23,0.05); }
.sec-title { display: flex; align-items: center; justify-content: space-between; padding: 28rpx 28rpx 20rpx; }
.sec-title.sec-title-goods { padding-left: 32rpx; padding-right: 24rpx; }
.sec-h2 { font-size: 32rpx; font-weight: 800; color: #191B1F; }
.count { display: flex; align-items: center; gap: 6rpx; font-size: 22rpx; color: #767C85; }
.cd-num { min-width: 40rpx; height: 40rpx; border-radius: 10rpx; background: #FF5C2A; color: #fff; font-size: 22rpx; display: flex; align-items: center; justify-content: center; font-variant-numeric: tabular-nums; padding: 0 4rpx; }
.flash-scroll { white-space: nowrap; padding: 4rpx 28rpx 0; }
.f-item { display: inline-block; width: 220rpx; margin-right: 18rpx; vertical-align: top; }
.f-img { width: 220rpx; height: 220rpx; border-radius: 20rpx; display: block; }
.f-name { font-size: 24rpx; font-weight: 600; margin-top: 14rpx; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
.f-price { display: flex; align-items: baseline; gap: 10rpx; margin-top: 6rpx; }
.f-price .now { font-size: 30rpx; font-weight: 800; color: #FF5C2A; }

/* 卡密专区入口 */
.card-key-entry { display: flex; align-items: center; gap: 20rpx; margin: 24rpx 24rpx 0; padding: 26rpx 28rpx; border-radius: 24rpx; background: linear-gradient(135deg, #E7F9EF, #F2FBF6); border: 1rpx solid #BFEBD5; }
.ck-badge { display: flex; align-items: center; justify-content: center; width: 76rpx; height: 76rpx; border-radius: 22rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 24rpx; font-weight: 800; flex: none; }
.ck-copy { display: flex; flex: 1; min-width: 0; flex-direction: column; gap: 6rpx; }
.ck-title { font-size: 29rpx; font-weight: 800; color: #0B3B2A; }
.ck-sub { font-size: 22rpx; color: #5C7D6E; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ck-arrow { color: #08A152; font-size: 38rpx; font-weight: 700; }

/* 热卖榜入口横幅 */
.rank-entry { display: flex; align-items: center; justify-content: space-between; margin: 24rpx 24rpx 0; padding: 26rpx 28rpx; border-radius: 24rpx; background: #FFF9EC; border: 1rpx solid #F5E3B3; }
.rank-left { display: flex; align-items: center; gap: 18rpx; }
.rank-trophy { font-size: 44rpx; }
.rank-text { display: flex; flex-direction: column; gap: 4rpx; }
.rank-title { font-size: 30rpx; font-weight: 800; color: #7A5B00; }
.rank-sub { font-size: 22rpx; color: #A08B4A; }
.rank-arrow { font-size: 36rpx; color: #A08B4A; font-weight: 700; }

/* 榜单列表 */
.rank-list { background: #fff; border-radius: 28rpx; margin: 20rpx 24rpx 0; padding: 8rpx 0; box-shadow: 0 4rpx 16rpx rgba(23,26,23,0.05); }
.r-row { display: flex; align-items: center; gap: 20rpx; padding: 18rpx 24rpx; }
.r-no { width: 44rpx; height: 44rpx; border-radius: 14rpx; display: flex; align-items: center; justify-content: center; font-size: 24rpx; font-weight: 800; color: #AEB3BB; background: #F2F4F3; flex: none; }
.r-no-1 { background: linear-gradient(135deg, #FFD666, #F5A623); color: #7A4A00; }
.r-no-2 { background: linear-gradient(135deg, #E8ECF1, #B9C2CC); color: #4A5568; }
.r-no-3 { background: linear-gradient(135deg, #F5C09A, #D98E5F); color: #6B3A1A; }
.r-img { width: 100rpx; height: 100rpx; border-radius: 18rpx; flex: none; display: block; }
.r-main { flex: 1; min-width: 0; }
.r-name { font-size: 26rpx; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
.r-meta { font-size: 22rpx; color: #AEB3BB; margin-top: 6rpx; display: block; }
.r-pts { font-size: 30rpx; font-weight: 800; color: #FF5C2A; flex: none; }
.r-cart { flex: none; width: 52rpx; height: 52rpx; border-radius: 50%; background: #0BBF63; color: #fff; font-size: 26rpx; display: flex; align-items: center; justify-content: center; line-height: 52rpx; padding: 0; }
.r-cart::after { border: 0; }

/* 为你推荐双列卡片 */
.goods { display: grid; grid-template-columns: 1fr 1fr; gap: 18rpx; padding: 20rpx 24rpx 0; }
.g-card { background: #fff; border-radius: 24rpx; overflow: hidden; box-shadow: 0 4rpx 16rpx rgba(23,26,23,0.05); }
.g-cover { width: 100%; aspect-ratio: 1; display: block; }
.g-body { padding: 18rpx 20rpx 22rpx; }
.g-name { font-size: 26rpx; font-weight: 700; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
.g-sub { font-size: 20rpx; color: #AEB3BB; margin-top: 8rpx; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.g-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 14rpx; }
.g-price { font-size: 30rpx; font-weight: 800; color: #FF5C2A; }
.g-cart { flex: none; width: 52rpx; height: 52rpx; border-radius: 50%; background: #0BBF63; color: #fff; font-size: 26rpx; display: flex; align-items: center; justify-content: center; line-height: 52rpx; padding: 0; }
.g-cart::after { border: 0; }

.more { font-size: 24rpx; color: #0BBF63; display: flex; align-items: center; gap: 4rpx; font-weight: 600; }
.placeholder { display: flex; align-items: center; justify-content: center; background: linear-gradient(145deg, #E7F9EF, #EAF2FF); color: #0BBF63; font-size: 56rpx; font-weight: 900; }
.load-error { margin: 25rpx 24rpx; padding: 50rpx 30rpx; text-align: center; border: 1rpx solid #ffc9c1; border-radius: 24rpx; background: #fff7f5; color: #b42318; }
.load-error text { display: block; }
.load-error button { height: 68rpx; margin: 22rpx auto 0; padding: 0 28rpx; border: 1rpx solid #e7a79f; border-radius: 16rpx; background: #fff; color: #b42318; line-height: 66rpx; }
.load-error button::after { border: 0; }
.empty { margin: 24rpx; padding: 78rpx 30rpx; text-align: center; border: 1rpx solid #EDEFEF; border-radius: 28rpx; background: rgba(255,255,255,0.9); color: #AEB3BB; }
.empty-title { margin-bottom: 10rpx; color: #191B1F; font-size: 28rpx; font-weight: 900; display: block; }
.empty text { display: block; }
</style>
<style scoped>
@import "./mall-v2.css";
</style>
