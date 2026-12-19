<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_store" />
    <view v-else-if="loading" class="empty">加载中…</view>
    <template v-else-if="store">
      <view class="hero">
        <view class="hero-top">
          <image v-if="store.logo_url" class="logo" :src="store.logo_url" mode="aspectFill" />
          <view v-else class="logo placeholder"><image src="/static/mall-v2/house.jpg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
          <view class="hero-main">
            <view class="name-row">
              <text class="name">{{ store.name }}</text>
              <text class="status" :class="{ closed: store.business_status === 'resting', preorder: store.business_status !== 'resting' && store.is_open_now === false }">{{ storeStatusText }}</text>
            </view>
            <view class="meta-row">
              <text class="rating">{{ store.rating_avg.toFixed(1) }}</text>
              <text class="muted">月售 {{ store.monthly_sales }}</text>
              <text class="muted">评价 {{ store.rating_count }}</text>
            </view>
            <text class="delivery">起送 {{ money(store.min_order_amount) }} · 配送 {{ store.delivery_fee_amount > 0 ? money(store.delivery_fee_amount) : '免配送费' }} · 约 {{ store.delivery_minutes }} 分钟</text>
            <text class="hours">{{ store.business_hours || '营业时间未设置' }}</text>
            <text v-if="preorderHint" class="preorder-hint">{{ preorderHint }}</text>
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

      <view v-if="hasCredentials" class="credentials">
        <view class="credentials-head">
          <text class="section-title">门店资质</text>
          <text class="more-link" @tap="previewCredentialImages">查看大图 ›</text>
        </view>
        <view class="cred-summary" :class="{ warn: credentials?.expiring_soon }">
          <text class="cred-summary-text">{{ credentialSummary }}</text>
        </view>
        <view class="cred-docs">
          <view v-if="credentials?.business_license" class="cred-doc" @tap="previewCredential(credentials?.business_license?.url)">
            <view class="cred-doc-top">
              <text class="cred-ic">执</text>
              <text class="cred-badge" :class="credentialBadgeClass(credentials.business_license)">{{ credentialBadgeText(credentials.business_license) }}</text>
            </view>
            <text class="cred-name">营业执照</text>
            <text class="cred-line">{{ credentials.business_license.number || '证照编号待完善' }}</text>
            <text class="cred-valid" :class="{ warn: credentials.business_license.expiring_soon }">有效期至 {{ credentials.business_license.expire_at || '长期' }}</text>
          </view>
          <view v-if="credentials?.food_license" class="cred-doc" @tap="previewCredential(credentials?.food_license?.url)">
            <view class="cred-doc-top">
              <text class="cred-ic food">许</text>
              <text class="cred-badge" :class="credentialBadgeClass(credentials.food_license)">{{ credentialBadgeText(credentials.food_license) }}</text>
            </view>
            <text class="cred-name">食品经营许可证</text>
            <text class="cred-line">{{ credentials.food_license.number || '许可证编号待完善' }}</text>
            <text class="cred-valid" :class="{ warn: credentials.food_license.expiring_soon }">有效期至 {{ credentials.food_license.expire_at || '长期' }}</text>
          </view>
        </view>
        <view v-if="environmentImages.length" class="env-head">
          <text class="env-title">店内环境</text>
          <text class="env-count">{{ environmentImages.length }} 张实拍</text>
        </view>
        <scroll-view v-if="environmentImages.length" scroll-x class="env-rail">
          <image
            v-for="(url, index) in environmentImages"
            :key="url"
            class="env-image"
            :src="url"
            mode="aspectFill"
            @tap="previewEnvironment(index)"
          />
        </scroll-view>
        <text class="cred-tip">证照由门店上传并经平台复核；如发现过期或信息不符，可向平台举报。</text>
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
        <scroll-view scroll-y class="nav" :scroll-into-view="navTarget" scroll-with-animation>
          <view id="nav-all" class="nav-item" :class="{ active: activeCategory === '' }" @tap="switchCategory('')">全部</view>
          <view v-for="section in productSections" :id="`nav-${section.id}`" :key="section.id" class="nav-item" :class="{ active: activeCategory === section.id }" @tap="switchCategory(section.id)">{{ section.name }}</view>
        </scroll-view>
        <scroll-view id="goods-scroll" scroll-y class="goods" :scroll-into-view="scrollTarget" scroll-with-animation @scroll="onGoodsScroll">
          <view id="goods-top" class="goods-top-anchor"></view>
          <view v-if="productSections.length === 0" class="empty small">该门店暂未上架商品。</view>
          <view v-for="section in productSections" :id="`cat-${section.id}`" :key="section.id" class="category-section">
            <view class="category-head">{{ section.name }}</view>
            <view v-for="product in section.products" :key="product.id" class="product" @tap="openProduct(product)">
              <image v-if="product.cover_url" class="cover" :src="resolveApiAssetUrl(product.cover_url)" mode="aspectFill" @load="scheduleMeasure" />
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
          </view>
          <view v-if="productSections.length" class="goods-footer">— 已展示全部商品 —</view>
        </scroll-view>
      </view>

      <view class="cart-bar">
        <view class="cart-icon" :class="{ active: cartCount > 0 }" @tap="showCart = !showCart">
          <text class="cart-badge" v-if="cartCount > 0">{{ cartCount }}</text>
          <image class="cart-icon-img" :src="cartCount > 0 ? '/static/icons/cart-active.svg' : '/static/icons/cart.svg'" mode="aspectFit" />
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
        <view v-for="line in cartLines" :key="line.id" class="cart-line">
          <view class="cart-line-info">
            <text class="cart-line-name">{{ line.name }}</text>
            <text class="cart-line-price">{{ money(line.price * line.quantity) }}</text>
          </view>
          <view class="line-stepper">
            <text class="line-step" @tap="changeLineQuantity(line, -1)">−</text>
            <text class="line-step-value">{{ line.quantity }}</text>
            <text class="line-step" @tap="changeLineQuantity(line, 1)">＋</text>
          </view>
        </view>
      </view>

      <SharePosterSheet
        :visible="posterVisible"
        template-code="store"
        kicker="STORE SHARE"
        heading="门店分享海报"
        label="校园门店"
        :title="store.name"
        :content="posterContent"
        :store-name="store.name"
        :link="posterLink"
        qr-target-type="store"
        :qr-target-id="storeId"
        :image-url="store.logo_url || undefined"
        @close="posterVisible = false"
      />
    </template>
    <view v-else class="empty">门店不存在或已暂停营业。</view>
  </view>
</template>

<script setup lang="ts">
import { resolveApiAssetUrl } from '@/api/http'
import { onLoad } from '@dcloudio/uni-app'
import { computed, getCurrentInstance, nextTick, onBeforeUnmount, ref } from 'vue'
import { addCartItem, deleteCartItem, getCart, updateCartItem, type Cart } from '@/api/cart'
import { getStore, type StoreActivity, type StoreCredentialDocument, type StoreCredentials, type StoreProductCard, type StoreReview, type StoreSummary } from '@/api/stores'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import { toWechatShareLink } from '@/platform/wechatJssdk'
import { formatDateTime } from '@/utils/dateTime'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

interface StoreHome extends StoreSummary {
  categories: Array<{ id: string; name: string }>
  products: StoreProductCard[]
  reviews: StoreReview[]
  activities: StoreActivity[]
  credentials: StoreCredentials
}

interface CartLine { id: string; skuId: string; productId: string; name: string; price: number; quantity: number }

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_store'))
const storeId = ref('')
const store = ref<StoreHome | null>(null)
const loading = ref(true)
const activeCategory = ref('')
const navTarget = ref('')
const scrollTarget = ref('')
const goodsScrollTop = ref(0)
const sectionOffsets = ref<number[]>([])
const instance = getCurrentInstance()
let measureTimer: ReturnType<typeof setTimeout> | null = null
let spyLockUntil = 0
const showCart = ref(false)
const posterVisible = ref(false)
const cart = ref<Record<string, CartLine>>({})
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const posterLink = computed(() => toWechatShareLink(`/pages-store/store-home?id=${encodeURIComponent(storeId.value)}`))
// 营业状态按营业时间实时计算，避免手动营业状态与结算页判断不一致。
const storeStatusText = computed(() => {
  const current = store.value
  if (!current) return ''
  if (current.business_status === 'resting') return '打烊中'
  return current.is_open_now === false ? '可预定' : '营业中'
})
const preorderHint = computed(() => {
  const current = store.value
  if (!current || current.business_status === 'resting' || current.is_open_now !== false || !current.preorder_available) return ''
  return current.next_open_at
    ? `当前非营业时间，可预定点单，预计 ${formatDateTime(current.next_open_at)} 开始处理`
    : '当前非营业时间，可预定点单，商家营业后处理'
})
const posterContent = computed(() => {
  if (!store.value) return ''
  return store.value.announcement
    || [store.value.address, store.value.business_hours].filter(Boolean).join(' · ')
    || '校园好物，就在身边。'
})
const homeSections = computed(() => (store.value?.home_sections || []).filter((section) => section.enabled !== false))
const credentials = computed<StoreCredentials | null>(() => store.value?.credentials ?? null)
const environmentImages = computed<string[]>(() => credentials.value?.environment_images ?? [])
const hasCredentials = computed(() => Boolean(credentials.value && (credentials.value.has_business_license || credentials.value.has_food_license || credentials.value.has_environment)))
const credentialSummary = computed(() => {
  if (!credentials.value) return ''
  const count = Number(credentials.value.has_business_license) + Number(credentials.value.has_food_license)
  return credentials.value.expiring_soon
    ? `平台已核验 ${count} 项证照 · 有证照即将到期`
    : `平台已核验 ${count} 项证照 · 有效期正常`
})
const credentialBadgeText = (document: StoreCredentialDocument) => {
  if (!document.url) return '待完善'
  return document.expiring_soon ? '即将到期' : '已核验'
}
const credentialBadgeClass = (document: StoreCredentialDocument) => ({
  ok: Boolean(document.url) && !document.expiring_soon,
  warn: Boolean(document.url) && document.expiring_soon,
  miss: !document.url,
})
const previewCredential = (url: string | null | undefined) => {
  if (!url) return
  uni.previewImage({ urls: [url] })
}
const previewCredentialImages = () => {
  const urls = [credentials.value?.business_license.url, credentials.value?.food_license.url, ...environmentImages.value]
    .filter((url): url is string => Boolean(url))
  if (urls.length) uni.previewImage({ urls })
}
const previewEnvironment = (index: number) => {
  if (environmentImages.value.length) uni.previewImage({ urls: environmentImages.value, current: environmentImages.value[index] })
}

const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const stars = (rating: number) => '★★★★★'.slice(0, rating) + '☆☆☆☆☆'.slice(0, 5 - rating)
// 商品按分类顺序分段渲染，右侧列表连续滚动，左侧分类只做锚点定位与高亮。
const productSections = computed(() => {
  const current = store.value
  if (!current) return []
  const sections = current.categories.map((category) => ({ id: category.id, name: category.name, products: [] as StoreProductCard[] }))
  const sectionMap = new Map(sections.map((section) => [section.id, section]))
  const uncategorized: StoreProductCard[] = []
  for (const product of current.products) {
    const category = product.category
    if (!category) {
      uncategorized.push(product)
      continue
    }
    let section = sectionMap.get(category.id)
    if (!section) {
      section = { id: category.id, name: category.name, products: [] }
      sectionMap.set(category.id, section)
      sections.push(section)
    }
    section.products.push(product)
  }
  if (uncategorized.length) sections.push({ id: 'other', name: '其他', products: uncategorized })
  return sections.filter((section) => section.products.length > 0)
})

const switchCategory = (id: string) => {
  activeCategory.value = id
  navTarget.value = id ? `nav-${id}` : 'nav-all'
  // 锚点滚动期间暂停滚动监听，避免高亮在中间分类间闪动。
  spyLockUntil = Date.now() + 500
  // 先清空再设置，保证重复点击同一分类也能重新定位。
  scrollTarget.value = ''
  nextTick(() => {
    scrollTarget.value = id ? `cat-${id}` : 'goods-top'
  })
}

// 预计算每个分类在滚动内容中的偏移，滚动时直接同步比对，避免逐帧查询节点造成高亮延迟。
const measureSections = () => {
  if (productSections.value.length === 0) {
    sectionOffsets.value = []
    return
  }
  uni.createSelectorQuery().in(instance?.proxy as never).select('#goods-scroll').boundingClientRect().selectAll('.category-section').boundingClientRect().exec((result) => {
    const container = result?.[0] as { top?: number } | null
    const rects = (result?.[1] || []) as Array<{ top?: number }>
    if (!container || rects.length === 0) return
    const base = Number(container.top || 0)
    const scrollTop = goodsScrollTop.value
    sectionOffsets.value = rects.map((rect) => Math.max(0, Number(rect.top || 0) - base + scrollTop))
  })
}

const scheduleMeasure = () => {
  if (measureTimer) clearTimeout(measureTimer)
  measureTimer = setTimeout(measureSections, 120)
}

const updateActiveCategory = () => {
  if (Date.now() < spyLockUntil || sectionOffsets.value.length === 0) return
  if (goodsScrollTop.value <= 4) {
    if (activeCategory.value !== '') activeCategory.value = ''
    return
  }
  const line = goodsScrollTop.value + 8
  let nextIndex = 0
  for (let index = 0; index < sectionOffsets.value.length; index += 1) {
    if (sectionOffsets.value[index] > line) break
    nextIndex = index
  }
  const nextId = productSections.value[nextIndex]?.id
  if (nextId && nextId !== activeCategory.value) {
    activeCategory.value = nextId
    navTarget.value = `nav-${nextId}`
  }
}

const onGoodsScroll = (event: any) => {
  goodsScrollTop.value = Number(event?.detail?.scrollTop) || 0
  updateActiveCategory()
}

onBeforeUnmount(() => {
  if (measureTimer) clearTimeout(measureTimer)
  for (const id of Object.keys(quantityTimers)) {
    const timer = quantityTimers[id]
    if (timer) clearTimeout(timer)
  }
})
const cartLines = computed(() => Object.values(cart.value).filter((line) => line.quantity > 0))
const cartCount = computed(() => cartLines.value.reduce((sum, line) => sum + line.quantity, 0))
const cartTotal = computed(() => cartLines.value.reduce((sum, line) => sum + line.quantity * line.price, 0))
const quantityTimers: Record<string, ReturnType<typeof setTimeout> | undefined> = {}

/** 以服务端购物车为准同步当前门店的行项目，保证价格与数量一致。 */
const applyCart = (result: Cart) => {
  const lines: Record<string, CartLine> = {}
  for (const item of result.items) {
    if (item.source !== 'store' || item.store?.id !== storeId.value || !item.valid) continue
    lines[item.id] = {
      id: item.id,
      skuId: item.sku_id,
      productId: item.product_id,
      name: item.product_name,
      price: item.unit_cash_amount ?? 0,
      quantity: item.quantity,
    }
  }
  cart.value = lines
}

const refreshCart = async () => {
  if (!auth.accessToken) return
  try {
    applyCart(await getCart(auth.accessToken))
  } catch {
    // 刷新失败时保留本地展示，避免购物车直接清空。
  }
}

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
    activeCategory.value = ''
    // 等列表渲染完成后测量分类位置，滚动监听才能立即高亮。
    nextTick(scheduleMeasure)
    if (auth.accessToken) {
      applyCart(await getCart(auth.accessToken))
    }
  } catch (error) {
    store.value = null
    toast(error instanceof Error ? error.message : '门店加载失败')
  } finally {
    loading.value = false
  }
}

// 同一 SKU 的创建请求在途时忽略重复点击，避免并发 POST 把数量累加成多件。
const addingSkus = new Set<string>()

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
  const skuId = product.default_sku_id
  // 已有该商品行时按绝对数量递增并防抖同步，重复请求不会叠加。
  const existing = Object.values(cart.value).find((line) => line.skuId === skuId)
  if (existing) {
    changeLineQuantity(existing, 1)
    return
  }
  if (addingSkus.has(skuId)) return
  addingSkus.add(skuId)
  try {
    applyCart(await addCartItem(auth.accessToken, skuId, 'cash', 1))
    toast('已加入购物车')
  } catch (error) {
    toast(error instanceof Error ? error.message : '加入购物车失败')
  } finally {
    addingSkus.delete(skuId)
  }
}

const changeLineQuantity = (line: CartLine, delta: number) => {
  const current = cart.value[line.id]
  if (!current) return
  const next = current.quantity + delta
  if (next < 1) {
    void removeLine(current)
    return
  }
  // 先本地更新数量与合计，再防抖同步服务端，保证点按无等待感。
  cart.value = { ...cart.value, [line.id]: { ...current, quantity: next } }
  if (quantityTimers[line.id]) clearTimeout(quantityTimers[line.id])
  quantityTimers[line.id] = setTimeout(() => void syncLineQuantity(line.id), 250)
}

const syncLineQuantity = async (id: string) => {
  delete quantityTimers[id]
  const token = auth.accessToken
  const line = cart.value[id]
  if (!token || !line) return
  const quantity = line.quantity
  try {
    const result = await updateCartItem(token, id, { quantity })
    // 同步期间若用户继续加减，以最新本地数量为准，等待下一轮同步结果。
    if (cart.value[id]?.quantity === quantity) applyCart(result)
  } catch (error) {
    await refreshCart()
    toast(error instanceof Error ? error.message : '数量更新失败')
  }
}

const removeLine = async (line: CartLine) => {
  const token = auth.accessToken
  if (!token) return
  if (quantityTimers[line.id]) {
    clearTimeout(quantityTimers[line.id])
    delete quantityTimers[line.id]
  }
  const next = { ...cart.value }
  delete next[line.id]
  cart.value = next
  try {
    await deleteCartItem(token, line.id)
  } catch (error) {
    await refreshCart()
    toast(error instanceof Error ? error.message : '移除商品失败')
  }
}

const clearCart = async () => {
  const token = auth.accessToken
  const ids = Object.keys(cart.value)
  cart.value = {}
  showCart.value = false
  if (!token || ids.length === 0) return
  try {
    await Promise.all(ids.map((id) => deleteCartItem(token, id)))
  } catch (error) {
    await refreshCart()
    toast(error instanceof Error ? error.message : '清空购物车失败')
  }
}
const openProduct = (product: StoreProductCard) => uni.navigateTo({ url: `/pages-store/product?id=${product.id}` })
const openReviews = () => uni.navigateTo({ url: `/pages-store/reviews?store_id=${storeId.value}` })
const shareStore = () => { posterVisible.value = true }
/** 结算前把防抖中的数量改动立即同步，避免结算页读到旧数量。 */
const flushCartQuantity = async () => {
  for (const id of Object.keys(quantityTimers)) {
    const timer = quantityTimers[id]
    if (!timer) continue
    clearTimeout(timer)
    delete quantityTimers[id]
    await syncLineQuantity(id)
  }
}

const goCheckout = async () => {
  if (!cartCount.value) return toast('请先选择商品')
  await flushCartQuantity()
  uni.navigateTo({ url: `/pages-store/checkout?store_id=${storeId.value}` })
}

onLoad((query) => {
  storeId.value = String(query?.id || '')
  if (!storeId.value) { loading.value = false; return }
  void loadStore()
})
</script>

<style scoped>
@import './store-theme.css';
.page { height: 100vh; display: flex; flex-direction: column; background: #f4f6f4; padding-bottom: calc(132rpx + env(safe-area-inset-bottom)); box-sizing: border-box; overflow: hidden; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.empty.small { padding: 80rpx 0; }
.hero { background: #fff; padding: 28rpx 24rpx; flex-shrink: 0; }
.hero-top { display: flex; gap: 20rpx; align-items: flex-start; }
.logo { width: 140rpx; height: 140rpx; border-radius: 22rpx; background: #e7f9ef; flex-shrink: 0; }
.logo.placeholder { display: flex; align-items: center; justify-content: center; color: #08a152; font-size: 48rpx; font-weight: 700; }
.hero-main { flex: 1; min-width: 0; }
.name-row { display: flex; align-items: center; gap: 12rpx; }
.name { font-size: 34rpx; font-weight: 800; color: #191b1f; }
.status { font-size: 20rpx; color: #08a152; background: #e7f9ef; padding: 2rpx 12rpx; border-radius: 999rpx; }
.status.closed { color: #9ca3af; background: #f2f4f3; }
.status.preorder { color: #ad6800; background: #fff7e6; }
.preorder-hint { display: block; margin-top: 8rpx; font-size: 22rpx; line-height: 1.5; color: #ad6800; }
.meta-row { display: flex; gap: 18rpx; margin-top: 10rpx; font-size: 24rpx; }
.rating { color: #f2620a; font-weight: 800; }
.muted { color: #767c85; }
.delivery, .hours { display: block; margin-top: 8rpx; font-size: 22rpx; color: #767c85; }
.share { font-size: 24rpx; color: #08a152; padding: 6rpx 18rpx; border: 1rpx solid #c9efd9; border-radius: 999rpx; }
.announcement { display: flex; gap: 12rpx; margin-top: 18rpx; padding: 16rpx 20rpx; background: #fff7e8; border-radius: 16rpx; }
.announcement-label { flex: none; color: #f2620a; font-size: 22rpx; font-weight: 700; }
.announcement-text { flex: 1; color: #7a4a12; font-size: 22rpx; line-height: 1.5; }
.activities { display: flex; flex-wrap: wrap; gap: 12rpx; margin-top: 14rpx; }
.home-sections { padding: 0 24rpx; margin-top: 20rpx; flex-shrink: 0; }
.home-section { margin-bottom: 16rpx; }
.section-banner { width: 100%; border-radius: 18rpx; background: #f2f4f3; }
.section-notice { padding: 20rpx 24rpx; border-radius: 18rpx; background: #eef6ff; }
.section-notice-title { color: #1d4ed8; font-size: 25rpx; font-weight: 600; line-height: 1.6; }
.activity { font-size: 20rpx; color: #e02424; background: #ffecec; padding: 4rpx 14rpx; border-radius: 8rpx; }
.credentials { background: #fff; margin-top: 16rpx; padding: 24rpx; flex-shrink: 0; }
.credentials-head { display: flex; justify-content: space-between; align-items: center; }
.cred-summary { margin-top: 14rpx; padding: 12rpx 16rpx; border-radius: 12rpx; background: #e7f9ef; }
.cred-summary.warn { background: #fff7e6; }
.cred-summary-text { font-size: 22rpx; color: #08a152; font-weight: 600; }
.cred-summary.warn .cred-summary-text { color: #ad6800; }
.cred-docs { display: flex; gap: 14rpx; margin-top: 16rpx; }
.cred-doc { flex: 1; min-width: 0; padding: 16rpx; border-radius: 14rpx; border: 1rpx solid #eef0ef; background: #fbfcfb; }
.cred-doc-top { display: flex; align-items: center; justify-content: space-between; gap: 8rpx; }
.cred-ic { width: 52rpx; height: 52rpx; border-radius: 12rpx; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 22rpx; font-weight: 700; background: linear-gradient(135deg, #12d978, #08a152); }
.cred-ic.food { background: linear-gradient(135deg, #ffc15e, #f5a700); }
.cred-badge { font-size: 18rpx; font-weight: 600; padding: 2rpx 10rpx; border-radius: 8rpx; white-space: nowrap; }
.cred-badge.ok { color: #08a152; background: #e7f9ef; }
.cred-badge.warn { color: #ad6800; background: #fff7e6; }
.cred-badge.miss { color: #e02424; background: #ffecec; }
.cred-name { display: block; margin-top: 12rpx; font-size: 24rpx; font-weight: 700; color: #191b1f; }
.cred-line { display: block; margin-top: 6rpx; font-size: 20rpx; color: #767c85; line-height: 1.5; word-break: break-all; }
.cred-valid { display: inline-block; margin-top: 10rpx; padding: 2rpx 10rpx; border-radius: 8rpx; font-size: 18rpx; font-weight: 600; color: #08a152; background: #e7f9ef; }
.cred-valid.warn { color: #ad6800; background: #fff7e6; }
.env-head { display: flex; justify-content: space-between; align-items: center; margin-top: 22rpx; }
.env-title { font-size: 24rpx; font-weight: 700; color: #191b1f; }
.env-count { font-size: 20rpx; color: #9ca3af; }
.env-rail { display: flex; gap: 12rpx; margin-top: 12rpx; white-space: nowrap; }
.env-image { width: 188rpx; height: 128rpx; border-radius: 12rpx; background: #eef0ef; flex: none; }
.cred-tip { display: block; margin-top: 16rpx; padding-top: 14rpx; border-top: 1rpx solid #f3f4f6; font-size: 20rpx; line-height: 1.6; color: #9ca3af; }
.reviews { background: #fff; margin-top: 16rpx; padding: 24rpx; flex-shrink: 0; }
.reviews-head { display: flex; justify-content: space-between; align-items: center; }
.section-title { font-size: 28rpx; font-weight: 700; color: #191b1f; }
.more-link { font-size: 22rpx; color: #767c85; }
.review { margin-top: 18rpx; padding-top: 18rpx; border-top: 1rpx solid #f0f2f1; }
.review-top { display: flex; justify-content: space-between; }
.review-user { font-size: 24rpx; color: #191b1f; font-weight: 600; }
.stars { font-size: 22rpx; color: #f2620a; letter-spacing: 2rpx; }
.review-content { display: block; margin-top: 8rpx; font-size: 24rpx; color: #4b5563; line-height: 1.6; }
.review-reply { display: block; margin-top: 8rpx; font-size: 22rpx; color: #08a152; }
.body { display: flex; flex: 1; min-height: 0; margin-top: 16rpx; }
.nav { width: 180rpx; height: 100%; flex: none; background: #f7f8f7; }
.nav-item { padding: 26rpx 16rpx; font-size: 24rpx; color: #767c85; text-align: center; }
.nav-item.active { background: #fff; color: #08a152; font-weight: 700; }
.goods { flex: 1; height: 100%; background: #fff; padding: 0 20rpx; box-sizing: border-box; }
.goods-top-anchor { height: 1rpx; }
.category-head { position: sticky; top: 0; z-index: 2; padding: 20rpx 0 12rpx; background: #fff; font-size: 26rpx; font-weight: 700; color: #191b1f; }
.goods-footer { padding: 30rpx 0 40rpx; text-align: center; font-size: 20rpx; color: #c2c8c4; }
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
.cart-icon-img { width: 44rpx; height: 44rpx; }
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
.cart-line { display: flex; align-items: center; gap: 16rpx; margin-top: 16rpx; font-size: 24rpx; color: #4b5563; }
.cart-line-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.cart-line-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cart-line-price { color: #ff2442; font-weight: 700; }
.line-stepper { flex: none; display: flex; align-items: center; gap: 12rpx; }
.line-step { width: 44rpx; height: 44rpx; line-height: 40rpx; text-align: center; border-radius: 10rpx; background: #eef7f1; color: #08a152; font-size: 28rpx; font-weight: 700; }
.line-step-value { min-width: 40rpx; text-align: center; font-size: 24rpx; color: #191b1f; font-weight: 600; }
.page .hero{background:linear-gradient(150deg,#d9f9e8,#fff 85%);padding:30rpx 26rpx;border-bottom:1rpx solid #e6f3eb}
.page .name-row{flex-wrap:wrap}.page .name{font-size:36rpx;color:#103e32;font-weight:800}.page .logo{border-radius:26rpx}
</style>
