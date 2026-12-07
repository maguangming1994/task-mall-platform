<template>
  <view class="page">
    <view v-if="loading" class="empty">加载中…</view>
    <template v-else-if="store">
      <view class="hero">
        <view class="hero-top">
          <image v-if="store.logo_url" class="logo" :src="store.logo_url" mode="aspectFill" />
          <view v-else class="logo placeholder">{{ store.name.slice(0, 1) }}</view>
          <view class="hero-main">
            <view class="name-row">
              <text class="name">{{ store.name }}</text>
              <text class="status" :class="{ closed: store.business_status === 'resting' }">{{ store.business_status === 'resting' ? '打烊中' : '营业中' }}</text>
            </view>
            <view class="meta-row">
              <text class="rating">{{ store.rating_avg.toFixed(1) }}</text>
              <text class="muted">月售 {{ store.monthly_sales }}</text>
              <text class="muted">评价 {{ store.rating_count }}</text>
            </view>
            <text class="delivery">起送 {{ money(store.min_order_amount) }} · 配送 {{ store.delivery_fee_amount > 0 ? money(store.delivery_fee_amount) : '免配送费' }} · 约 {{ store.delivery_minutes }} 分钟</text>
            <text class="hours">{{ store.business_hours || '营业时间未设置' }}</text>
          </view>
          <text class="share" @tap="shareStore">分享</text>
        </view>
        <view v-if="store.announcement" class="announcement">
          <text class="announcement-label">公告</text>
          <text class="announcement-text">{{ store.announcement }}</text>
        </view>
        <view v-if="store.activities.length" class="activities">
          <text v-for="activity in store.activities" :key="activity.id" class="activity">{{ activity.title }}</text>
        </view>
      </view>

      <view v-if="homeSections.length" class="home-sections">
        <view v-for="(section, index) in homeSections" :key="index" class="home-section">
          <image v-if="section.type === 'banner' && section.image_url" class="section-banner" :src="section.image_url" mode="widthFix" />
          <view v-else-if="section.type === 'notice'" class="section-notice">
            <text class="section-notice-title">{{ section.title || '门店公告' }}</text>
          </view>
        </view>
      </view>

      <view v-if="store.reviews.length" class="reviews">
        <view class="reviews-head">
          <text class="section-title">店铺评价</text>
          <text class="more-link" @tap="openReviews">全部 {{ store.rating_count }} 条 ›</text>
        </view>
        <view v-for="review in store.reviews.slice(0, 2)" :key="review.id" class="review">
          <view class="review-top">
            <text class="review-user">{{ review.nickname }}</text>
            <text class="stars">{{ stars(review.rating) }}</text>
          </view>
          <text class="review-content">{{ review.content || '默认好评' }}</text>
          <text v-if="review.reply_content" class="review-reply">商家回复：{{ review.reply_content }}</text>
        </view>
      </view>

      <view class="body">
        <scroll-view scroll-y class="nav">
          <view class="nav-item" :class="{ active: activeCategory === '' }" @tap="activeCategory = ''">全部</view>
          <view v-for="category in navCategories" :key="category.id" class="nav-item" :class="{ active: activeCategory === category.id }" @tap="activeCategory = category.id">{{ category.name }}</view>
        </scroll-view>
        <scroll-view scroll-y class="goods">
          <view v-if="filteredProducts.length === 0" class="empty small">该分类下暂无商品。</view>
          <view v-for="product in filteredProducts" :key="product.id" class="product" @tap="openProduct(product)">
            <image v-if="product.cover_url" class="cover" :src="product.cover_url" mode="aspectFill" />
            <view v-else class="cover placeholder">品</view>
            <view class="product-main">
              <text class="product-name">{{ product.name }}</text>
              <text v-if="product.subtitle" class="product-sub">{{ product.subtitle }}</text>
              <text class="product-sold">月售 {{ product.sold_count }}</text>
              <view class="price-row">
                <text class="price">{{ priceText(product) }}</text>
                <text v-if="originalPriceText(product)" class="price-original">{{ originalPriceText(product) }}</text>
                <view v-if="product.available_quantity <= 0" class="soldout">缺货</view>
                <view v-else class="add" @tap.stop="addToCart(product)">＋</view>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>

      <view class="cart-bar">
        <view class="cart-icon" :class="{ active: cartCount > 0 }" @tap="showCart = !showCart">
          <text class="cart-badge" v-if="cartCount > 0">{{ cartCount }}</text>
          <text class="cart-emoji">袋</text>
        </view>
        <view class="cart-total">
          <text class="total-label">合计</text>
          <text class="total-value">{{ money(cartTotal) }}</text>
          <text class="total-tip" v-if="cartCount === 0">空购物车</text>
        </view>
        <button class="checkout-btn" :disabled="cartCount === 0 || store.business_status === 'resting'" @tap="goCheckout">去结算</button>
      </view>

      <view v-if="showCart && cartLines.length" class="cart-panel">
        <view class="cart-panel-head">
          <text>已选商品</text>
          <text class="clear" @tap="clearCart">清空</text>
        </view>
        <view v-for="line in cartLines" :key="line.skuId" class="cart-line">
          <text class="cart-line-name">{{ line.name }}</text>
          <text class="cart-line-price">{{ money(line.price * line.quantity) }}</text>
        </view>
      </view>
    </template>
    <view v-else class="empty">门店不存在或已暂停营业。</view>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { addCartItem, getCart } from '@/api/cart'
import { getStore, type StoreActivity, type StoreProductCard, type StoreReview, type StoreSummary } from '@/api/stores'
import { useAuthStore } from '@/stores/auth'

interface StoreHome extends StoreSummary {
  categories: Array<{ id: string; name: string }>
  products: StoreProductCard[]
  reviews: StoreReview[]
  activities: StoreActivity[]
}

interface CartLine { skuId: string; productId: string; name: string; price: number; quantity: number }

const auth = useAuthStore()
const storeId = ref('')
const store = ref<StoreHome | null>(null)
const loading = ref(true)
const activeCategory = ref('')
const showCart = ref(false)
const cart = ref<Record<string, CartLine>>({})
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const homeSections = computed(() => (store.value?.home_sections || []).filter((section) => section.enabled !== false))

const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const stars = (rating: number) => '★★★★★'.slice(0, rating) + '☆☆☆☆☆'.slice(0, 5 - rating)
const navCategories = computed(() => {
  if (!store.value) return []
  const list = [...store.value.categories]
  if (store.value.products.some((product) => !product.category)) {
    list.push({ id: 'other', name: '其他' })
  }
  return list
})
const filteredProducts = computed(() => {
  if (!store.value) return []
  if (!activeCategory.value) return store.value.products
  return store.value.products.filter((product) => (product.category?.id ?? 'other') === activeCategory.value)
})
const cartLines = computed(() => Object.values(cart.value).filter((line) => line.quantity > 0))
const cartCount = computed(() => cartLines.value.reduce((sum, line) => sum + line.quantity, 0))
const cartTotal = computed(() => cartLines.value.reduce((sum, line) => sum + line.quantity * line.price, 0))

const priceText = (product: StoreProductCard) => {
  if (!product.price_from) return '价格待定'
  const from = `¥${(product.price_from / 100).toFixed(2)}`
  return product.price_to && product.price_to > product.price_from ? `${from} 起` : from
}
const originalPriceText = (product: StoreProductCard) => {
  const original = product.original_price_from || 0
  return product.price_from && original > product.price_from ? `¥${(original / 100).toFixed(2)}` : ''
}

const loadStore = async () => {
  loading.value = true
  try {
    store.value = await getStore(storeId.value)
    if (auth.accessToken) {
      const cartResult = await getCart(auth.accessToken)
      const seeded: Record<string, CartLine> = {}
      for (const item of cartResult.items) {
        if (item.source !== 'store' || item.store?.id !== storeId.value || !item.valid) continue
        seeded[item.sku_id] = {
          skuId: item.sku_id,
          productId: item.product_id,
          name: item.product_name,
          price: item.unit_cash_amount ?? 0,
          quantity: item.quantity,
        }
      }
      cart.value = seeded
    }
  } catch (error) {
    store.value = null
    toast(error instanceof Error ? error.message : '门店加载失败')
  } finally {
    loading.value = false
  }
}

const addToCart = async (product: StoreProductCard) => {
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!store.value || store.value.business_status === 'resting') return toast('门店打烊中，暂不接单')
  if (!product.default_sku_id || product.sku_count > 1 || product.has_options) {
    openProduct(product)
    return
  }
  try {
    await addCartItem(auth.accessToken, product.default_sku_id, 'cash', 1)
    const existing = cart.value[product.default_sku_id]
    cart.value = {
      ...cart.value,
      [product.default_sku_id]: {
        skuId: product.default_sku_id,
        productId: product.id,
        name: product.name,
        price: product.price_from ?? 0,
        quantity: (existing?.quantity ?? 0) + 1,
      },
    }
    toast('已加入购物车')
  } catch (error) {
    toast(error instanceof Error ? error.message : '加入购物车失败')
  }
}

const clearCart = () => { cart.value = {}; showCart.value = false }
const openProduct = (product: StoreProductCard) => uni.navigateTo({ url: `/pages-store/product?id=${product.id}` })
const openReviews = () => uni.navigateTo({ url: `/pages-store/reviews?store_id=${storeId.value}` })
const shareStore = () => {
  uni.setClipboardData({
    data: `${store.value?.name ?? '门店'}：/pages-store/store-home?id=${storeId.value}`,
    success: () => toast('门店链接已复制'),
  })
}
const goCheckout = () => {
  if (!cartCount.value) return toast('请先选择商品')
  uni.navigateTo({ url: `/pages-store/checkout?store_id=${storeId.value}` })
}

onLoad((query) => {
  storeId.value = String(query?.id || '')
  if (!storeId.value) { loading.value = false; return }
  void loadStore()
})
</script>

<style scoped>
.page { min-height: 100vh; background: #f4f6f4; padding-bottom: 220rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.empty.small { padding: 80rpx 0; }
.hero { background: #fff; padding: 28rpx 24rpx; }
.hero-top { display: flex; gap: 20rpx; align-items: flex-start; }
.logo { width: 140rpx; height: 140rpx; border-radius: 22rpx; background: #e7f9ef; flex-shrink: 0; }
.logo.placeholder { display: flex; align-items: center; justify-content: center; color: #08a152; font-size: 48rpx; font-weight: 700; }
.hero-main { flex: 1; min-width: 0; }
.name-row { display: flex; align-items: center; gap: 12rpx; }
.name { font-size: 34rpx; font-weight: 800; color: #191b1f; }
.status { font-size: 20rpx; color: #08a152; background: #e7f9ef; padding: 2rpx 12rpx; border-radius: 999rpx; }
.status.closed { color: #9ca3af; background: #f2f4f3; }
.meta-row { display: flex; gap: 18rpx; margin-top: 10rpx; font-size: 24rpx; }
.rating { color: #f2620a; font-weight: 800; }
.muted { color: #767c85; }
.delivery, .hours { display: block; margin-top: 8rpx; font-size: 22rpx; color: #767c85; }
.share { font-size: 24rpx; color: #08a152; padding: 6rpx 18rpx; border: 1rpx solid #c9efd9; border-radius: 999rpx; }
.announcement { display: flex; gap: 12rpx; margin-top: 18rpx; padding: 16rpx 20rpx; background: #fff7e8; border-radius: 16rpx; }
.announcement-label { flex: none; color: #f2620a; font-size: 22rpx; font-weight: 700; }
.announcement-text { flex: 1; color: #7a4a12; font-size: 22rpx; line-height: 1.5; }
.activities { display: flex; flex-wrap: wrap; gap: 12rpx; margin-top: 14rpx; }
.home-sections { padding: 0 24rpx; margin-top: 20rpx; }
.home-section { margin-bottom: 16rpx; }
.section-banner { width: 100%; border-radius: 18rpx; background: #f2f4f3; }
.section-notice { padding: 20rpx 24rpx; border-radius: 18rpx; background: #eef6ff; }
.section-notice-title { color: #1d4ed8; font-size: 25rpx; font-weight: 600; line-height: 1.6; }
.activity { font-size: 20rpx; color: #e02424; background: #ffecec; padding: 4rpx 14rpx; border-radius: 8rpx; }
.reviews { background: #fff; margin-top: 16rpx; padding: 24rpx; }
.reviews-head { display: flex; justify-content: space-between; align-items: center; }
.section-title { font-size: 28rpx; font-weight: 700; color: #191b1f; }
.more-link { font-size: 22rpx; color: #767c85; }
.review { margin-top: 18rpx; padding-top: 18rpx; border-top: 1rpx solid #f0f2f1; }
.review-top { display: flex; justify-content: space-between; }
.review-user { font-size: 24rpx; color: #191b1f; font-weight: 600; }
.stars { font-size: 22rpx; color: #f2620a; letter-spacing: 2rpx; }
.review-content { display: block; margin-top: 8rpx; font-size: 24rpx; color: #4b5563; line-height: 1.6; }
.review-reply { display: block; margin-top: 8rpx; font-size: 22rpx; color: #08a152; }
.body { display: flex; margin-top: 16rpx; height: calc(100vh - 760rpx); min-height: 520rpx; }
.nav { width: 180rpx; flex: none; background: #f7f8f7; }
.nav-item { padding: 26rpx 16rpx; font-size: 24rpx; color: #767c85; text-align: center; }
.nav-item.active { background: #fff; color: #08a152; font-weight: 700; }
.goods { flex: 1; background: #fff; padding: 0 20rpx; }
.product { display: flex; gap: 18rpx; padding: 22rpx 0; border-bottom: 1rpx solid #f2f4f3; }
.cover { width: 150rpx; height: 150rpx; border-radius: 18rpx; background: #e7f9ef; flex-shrink: 0; }
.cover.placeholder { display: flex; align-items: center; justify-content: center; color: #08a152; font-size: 44rpx; font-weight: 700; }
.product-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.product-name { font-size: 26rpx; font-weight: 700; color: #191b1f; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.product-sub { margin-top: 6rpx; font-size: 20rpx; color: #9ca3af; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.product-sold { margin-top: 6rpx; font-size: 20rpx; color: #9ca3af; }
.price-row { display: flex; align-items: center; margin-top: auto; }
.price { font-size: 30rpx; color: #ff2442; font-weight: 800; }
.price-original { margin-left: 10rpx; font-size: 22rpx; color: #9ca3af; text-decoration: line-through; }
.soldout { margin-left: auto; font-size: 20rpx; color: #9ca3af; }
.add { margin-left: auto; width: 52rpx; height: 52rpx; border-radius: 50%; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 32rpx; line-height: 52rpx; text-align: center; }
.cart-bar { position: fixed; left: 0; right: 0; bottom: 0; display: flex; align-items: center; gap: 18rpx; padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom)); background: #fff; box-shadow: 0 -6rpx 22rpx rgba(17, 24, 39, 0.06); }
.cart-icon { position: relative; width: 84rpx; height: 84rpx; border-radius: 50%; background: #eef0ef; display: flex; align-items: center; justify-content: center; color: #767c85; }
.cart-icon.active { background: linear-gradient(135deg, #12d978, #08a152); color: #fff; }
.cart-emoji { font-size: 34rpx; font-weight: 700; }
.cart-badge { position: absolute; top: -6rpx; right: -6rpx; min-width: 34rpx; height: 34rpx; padding: 0 8rpx; border-radius: 999rpx; background: #ff2442; color: #fff; font-size: 20rpx; line-height: 34rpx; text-align: center; }
.cart-total { flex: 1; }
.total-label { font-size: 22rpx; color: #767c85; }
.total-value { margin-left: 8rpx; font-size: 34rpx; color: #ff2442; font-weight: 800; }
.total-tip { display: block; font-size: 20rpx; color: #9ca3af; }
.checkout-btn { flex: none; width: 210rpx; height: 80rpx; margin: 0; border: 0; border-radius: 999rpx; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 28rpx; font-weight: 700; line-height: 80rpx; }
.checkout-btn[disabled] { opacity: 0.5; }
.cart-panel { position: fixed; left: 24rpx; right: 24rpx; bottom: 200rpx; background: #fff; border-radius: 20rpx; padding: 20rpx 24rpx; box-shadow: 0 10rpx 30rpx rgba(17, 24, 39, 0.12); max-height: 480rpx; overflow-y: auto; }
.cart-panel-head { display: flex; justify-content: space-between; font-size: 24rpx; color: #191b1f; font-weight: 700; }
.clear { color: #9ca3af; font-weight: 400; }
.cart-line { display: flex; justify-content: space-between; margin-top: 16rpx; font-size: 24rpx; color: #4b5563; }
.cart-line-price { color: #ff2442; }
</style>
