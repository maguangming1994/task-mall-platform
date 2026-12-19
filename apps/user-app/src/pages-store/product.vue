<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_store" />
    <view v-else-if="loading" class="empty">加载中…</view>
    <view v-else-if="!product" class="empty">商品已下架或门店暂停营业。</view>
    <template v-else>
      <swiper v-if="images.length > 0" class="gallery" indicator-dots circular>
        <swiper-item v-for="(image, index) in images" :key="image + index">
          <image :src="image" class="gallery-image" mode="aspectFill" />
        </swiper-item>
      </swiper>
      <view v-else class="gallery placeholder">暂无商品图片</view>

      <view class="info">
        <view class="price-row">
          <view class="price-wrap">
            <text class="price">{{ money(selectedSku ? unitPrice : minPrice) }}</text>
            <text v-if="showOriginalPrice" class="price-original">{{ money(originalUnitPrice) }}</text>
            <text v-if="showMemberPrice" class="price-member">会员价</text>
          </view>
          <text class="stock">库存 {{ selectedSku?.available_quantity ?? 0 }}</text>
        </view>
        <text v-if="selectedOptionsAmount > 0" class="option-summary">含属性/加料 {{ money(selectedOptionsAmount) }}</text>
        <text class="name">{{ product.name }}</text>
        <text v-if="product.subtitle" class="subtitle">{{ product.subtitle }}</text>
        <view v-if="distributionEnabled" class="distribution-hint">
          <text>分享商品成交后可赚 {{ (product.distribution_l1_bps / 100).toFixed(2) }}% 佣金</text>
        </view>
        <view class="sold-row">
          <text class="sold">已售 {{ product.sold_count }}</text>
          <text v-if="product.store" class="store-rating" @tap="openReviews">{{ product.store.rating_avg.toFixed(1) }} 分 · {{ product.store.rating_count }} 条评价 ›</text>
        </view>
      </view>

      <view v-if="product.store" class="store" @tap="openStore">
        <image v-if="product.store.logo_url" class="store-logo" :src="product.store.logo_url" mode="aspectFill" />
        <view v-else class="store-logo placeholder"><image src="/static/mall-v2/house.jpg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
        <view class="store-main">
          <text class="store-name">{{ product.store.name }}</text>
          <text class="store-meta">{{ product.store.business_hours || '营业时间未设置' }}<text v-if="product.store.address"> · {{ product.store.address }}</text></text>
          <text v-if="product.store.is_open_now === false" class="store-status">{{ product.store.preorder_available ? '当前非营业时间 · 可预定点单' : '门店休息中' }}</text>
        </view>
        <text class="arrow">›</text>
      </view>

      <view class="section">
        <text class="section-title">选择规格</text>
        <view class="skus">
          <view v-for="sku in product.skus.filter((item) => item.status === 'active')" :key="sku.id" class="sku" :class="{ active: selectedSkuId === sku.id, disabled: sku.available_quantity <= 0 }" @tap="selectSku(sku)">
            <text class="sku-name">{{ sku.name }}</text>
            <text class="sku-spec">{{ specText(sku) }}</text>
            <text class="sku-price">{{ money(sku.sale_cash_amount) }}</text>
            <text v-if="skuOriginalPrice(sku) > sku.sale_cash_amount" class="sku-original">{{ money(skuOriginalPrice(sku)) }}</text>
          </view>
        </view>
        <view class="quantity">
          <text class="quantity-label">购买数量</text>
          <view class="stepper">
            <text class="step" @tap="changeQuantity(-1)">−</text>
            <text class="step-value">{{ quantity }}</text>
            <text class="step" @tap="changeQuantity(1)">＋</text>
          </view>
        </view>
      </view>

      <view v-if="attributeGroups.length || toppingGroups.length" class="section option-entry" @tap="sheetVisible = true">
        <view class="option-entry-main">
          <text class="section-title">属性与加料</text>
          <text class="option-entry-summary">{{ selectionText || '请选择属性或加料' }}</text>
        </view>
        <text class="arrow">›</text>
      </view>

      <view v-if="product.description" class="section">
        <text class="section-title">商品详情</text>
        <text class="description">{{ product.description }}</text>
      </view>

      <view class="bar">
        <button class="bar-btn share" @tap="openPoster">分享</button>
        <button class="bar-btn" :disabled="!canBuy" @tap="addToCart(false)">加入购物车</button>
        <button class="bar-btn primary" :disabled="!canBuy" @tap="addToCart(true)">立即购买</button>
      </view>

      <SharePosterSheet
        :visible="posterVisible"
        template-code="store_product"
        kicker="STORE PRODUCT"
        heading="校区商品分享海报"
        :label="product.store?.name || '校区好物'"
        :store-name="product.store?.name || ''"
        :title="product.name"
        :content="shareDesc()"
        :link="posterLink"
        qr-target-type="store_product"
        :qr-target-id="product.id"
        :share-token="shareToken"
        :image-url="shareImage()"
        @close="posterVisible = false"
      />
      <StoreOptionSheet
        :visible="sheetVisible"
        :attributes="attributeGroups"
        :toppings="toppingGroups"
        :initial="selection"
        :base-price="selectedSku?.sale_cash_amount || 0"
        confirm-text="确定"
        @close="sheetVisible = false"
        @confirm="onOptionsConfirmed"
      />
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow, onShareAppMessage, onShareTimeline } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { addCartItem } from '@/api/cart'
import { claimPendingDistributionShare, createDistributionShareToken, distributionSharePath, rememberDistributionShare } from '@/api/distribution'
import { getStoreProduct, type StoreProductDetail, type StoreProductOptionGroup, type StoreSku } from '@/api/stores'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import StoreOptionSheet from '@/components/StoreOptionSheet.vue'
import {
  defaultOptionPayload,
  optionSelectionAmount,
  optionSelectionText,
  validateOptionSelection,
  type StoreOptionPayload,
} from '@/utils/storeOptions'
import { enableWechatShare, toWechatShareLink } from '@/platform/wechatJssdk'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_store'))
const product = ref<StoreProductDetail | null>(null)
const productId = ref('')
const loading = ref(true)
const selectedSkuId = ref('')
const quantity = ref(1)
const adding = ref(false)
const posterVisible = ref(false)
const shareToken = ref('')
const shareTokenExpiresAt = ref(0)
const sharePreparing = ref(false)
let shareTokenTask: Promise<boolean> | null = null
const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const images = computed(() => {
  if (!product.value) return []
  return [product.value.cover_url, ...product.value.gallery_images].filter((url, index, list) => Boolean(url) && list.indexOf(url) === index) as string[]
})
const activeSkus = computed(() => product.value?.skus.filter((sku) => sku.status === 'active') ?? [])
const selectedSku = computed<StoreSku | undefined>(() => activeSkus.value.find((sku) => sku.id === selectedSkuId.value))
const minPrice = computed(() => {
  const prices = activeSkus.value.map((sku) => sku.sale_cash_amount)
  return prices.length ? Math.min(...prices) : 0
})
const selection = ref<StoreOptionPayload>({ attributes: [], toppings: [] })
const sheetVisible = ref(false)
const attributeGroups = computed<StoreProductOptionGroup[]>(() => (product.value?.attributes || []).filter((group) => group.options.length > 0))
const toppingGroups = computed<StoreProductOptionGroup[]>(() => (product.value?.toppings || []).filter((group) => group.options.length > 0))
const selectionText = computed(() => optionSelectionText(selection.value))
const selectedOptionsAmount = computed(() => optionSelectionAmount(attributeGroups.value, toppingGroups.value, selection.value))
const unitPrice = computed(() => (selectedSku.value?.sale_cash_amount || 0) + selectedOptionsAmount.value)
const originalUnitPrice = computed(() => selectedSku.value ? skuOriginalPrice(selectedSku.value) : 0)
const showOriginalPrice = computed(() => Boolean(selectedSku.value) && originalUnitPrice.value > unitPrice.value)
const showMemberPrice = computed(() => {
  const sku = selectedSku.value
  return Boolean(sku && sku.sale_cash_amount < sku.cash_amount && (product.value?.member_price_amount || 0) > 0)
})
const canBuy = computed(() => Boolean(selectedSku.value && selectedSku.value.available_quantity >= quantity.value))
const distributionEnabled = computed(() => modules.isEnabled('module_distribution') && Number(product.value?.distribution_l1_bps || 0) > 0)
const posterLink = computed(() => toWechatShareLink(sharePath()))
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const specText = (sku: StoreSku) => Object.entries(sku.specs || {}).map(([key, value]) => `${key}:${value}`).join(' · ')
const skuOriginalPrice = (sku: StoreSku) => product.value?.original_price_amount || sku.cash_amount

function shareTitle() { return product.value?.name || '校区好物' }
function shareDesc() { return product.value?.subtitle || `${product.value?.store?.name || '校园门店'}的精选商品。` }
function shareImage() { return product.value?.cover_url || images.value[0] || undefined }
function sharePath() {
  const path = `/pages-store/product?id=${encodeURIComponent(product.value?.id || productId.value)}`
  return distributionSharePath(path, shareToken.value)
}

function refreshDistributionShare(force = false): Promise<boolean> {
  if (!distributionEnabled.value || !auth.isAuthenticated || !product.value) {
    shareToken.value = ''
    shareTokenExpiresAt.value = 0
    return Promise.resolve(false)
  }
  if (!force && shareToken.value && shareTokenExpiresAt.value > Date.now() + 60000) return Promise.resolve(true)
  if (shareTokenTask) return shareTokenTask
  sharePreparing.value = true
  shareTokenTask = createDistributionShareToken(auth.accessToken, 'store', product.value.id)
    .then((issued) => {
      shareToken.value = issued.share_token
      const expiresAt = Date.parse(issued.expires_at)
      shareTokenExpiresAt.value = Number.isFinite(expiresAt) ? expiresAt : Date.now() + 7 * 86400000
      return true
    })
    .catch(() => false)
    .finally(() => {
      sharePreparing.value = false
      shareTokenTask = null
    })
  return shareTokenTask
}

async function openPoster() {
  if (!distributionEnabled.value) {
    posterVisible.value = true
    return
  }
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages-store/product?id=${encodeURIComponent(productId.value)}`)
    return
  }
  if (!await refreshDistributionShare()) {
    toast('分享参数生成失败，请稍后重试。')
    return
  }
  posterVisible.value = true
  void enableWechatShare({ title: shareTitle(), desc: shareDesc(), link: sharePath(), imageUrl: shareImage() })
}

onShareAppMessage(() => {
  void refreshDistributionShare()
  return { title: shareTitle(), path: sharePath(), imageUrl: shareImage() }
})
onShareTimeline(() => {
  void refreshDistributionShare()
  return { title: shareTitle(), query: sharePath().split('?')[1] || '', imageUrl: shareImage() }
})

const selectSku = (sku: StoreSku) => {
  if (sku.available_quantity <= 0) return toast('该规格暂时缺货')
  selectedSkuId.value = sku.id
  quantity.value = 1
}
const initSelections = () => {
  selection.value = defaultOptionPayload(attributeGroups.value, toppingGroups.value)
}
const onOptionsConfirmed = (payload: StoreOptionPayload) => {
  selection.value = payload
  sheetVisible.value = false
}
const changeQuantity = (delta: number) => {
  const max = selectedSku.value?.available_quantity ?? 1
  const next = quantity.value + delta
  quantity.value = Math.min(Math.max(1, next), Math.max(1, max))
}

const addToCart = async (buyNow: boolean) => {
  if (adding.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages-store/product?id=${encodeURIComponent(productId.value)}`)
    return
  }
  if (!selectedSku.value) return toast('请选择规格')
  if (!canBuy.value) return toast('库存不足')
  const invalidOption = validateOptionSelection(attributeGroups.value, toppingGroups.value, selection.value)
  if (invalidOption) {
    sheetVisible.value = true
    return toast(invalidOption)
  }
  adding.value = true
  try {
    await addCartItem(auth.accessToken, selectedSku.value.id, 'cash', quantity.value, selection.value.attributes, selection.value.toppings)
    if (buyNow) {
      uni.navigateTo({ url: '/pages/cart/index' })
    } else {
      toast('已加入购物车')
    }
  } catch (error) {
    toast(error instanceof Error ? error.message : '加入购物车失败')
  } finally {
    adding.value = false
  }
}

const openStore = () => {
  if (!product.value?.store) return
  uni.navigateTo({ url: `/pages-store/store-home?id=${product.value.store.id}` })
}
const openReviews = () => {
  if (!product.value?.store) return
  uni.navigateTo({ url: `/pages-store/reviews?store_id=${product.value.store.id}` })
}

onLoad(async (query) => {
  productId.value = String(query?.id || '')
  if (typeof query?.share_token === 'string') rememberDistributionShare('store', productId.value, query.share_token)
  await modules.ensureReady()
  try {
    product.value = await getStoreProduct(productId.value)
    const first = product.value.skus.find((sku) => sku.status === 'active' && sku.available_quantity > 0)
    if (first) selectedSkuId.value = first.id
    initSelections()
    if (auth.isAuthenticated) {
      await Promise.all([
        claimPendingDistributionShare(auth.accessToken, 'store', productId.value),
        refreshDistributionShare(),
      ])
    }
    void enableWechatShare({ title: shareTitle(), desc: shareDesc(), link: sharePath(), imageUrl: shareImage() })
  } catch (error) {
    product.value = null
  } finally {
    loading.value = false
  }
})

onShow(() => {
  if (!product.value) return
  void (async () => {
    if (auth.isAuthenticated) {
      await claimPendingDistributionShare(auth.accessToken, 'store', productId.value)
      await refreshDistributionShare()
    }
    void enableWechatShare({ title: shareTitle(), desc: shareDesc(), link: sharePath(), imageUrl: shareImage() })
  })()
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding-bottom: 160rpx; }
.empty { padding: 200rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.gallery { width: 100%; height: 640rpx; background: #e5f8ec; }
.gallery-image { width: 100%; height: 640rpx; }
.gallery.placeholder { display: flex; align-items: center; justify-content: center; color: #9ca3af; font-size: 26rpx; }
.info, .store, .section { background: #fff; margin-top: 16rpx; padding: 24rpx; }
.info { margin-top: 0; }
.price-row { display: flex; align-items: baseline; justify-content: space-between; }
.price-wrap { display: flex; align-items: baseline; gap: 12rpx; }
.price { font-size: 44rpx; font-weight: 700; color: #ef4444; }
.price-original { font-size: 24rpx; color: #9ca3af; text-decoration: line-through; }
.price-member { padding: 2rpx 10rpx; border-radius: 8rpx; background: #fff1e6; color: #f2620a; font-size: 20rpx; font-weight: 700; }
.stock { font-size: 22rpx; color: #9ca3af; }
.option-summary { display: block; margin-top: 6rpx; font-size: 22rpx; color: #f2620a; }
.name { display: block; margin-top: 8rpx; font-size: 32rpx; font-weight: 700; color: #111827; }
.subtitle { display: block; margin-top: 8rpx; font-size: 24rpx; color: #6b7280; }
.distribution-hint { margin-top: 16rpx; padding: 14rpx 18rpx; border-radius: 14rpx; background: #e7f9ef; color: #08a152; font-size: 23rpx; font-weight: 600; }
.sold-row { display: flex; justify-content: space-between; align-items: center; margin-top: 12rpx; }
.sold { font-size: 22rpx; color: #9ca3af; }
.store-rating { font-size: 22rpx; color: #f2620a; }
.store { display: flex; align-items: center; gap: 16rpx; }
.store-logo { width: 88rpx; height: 88rpx; border-radius: 16rpx; background: #e5f8ec; flex-shrink: 0; }
.store-logo.placeholder { display: flex; align-items: center; justify-content: center; color: #078653; font-weight: 700; font-size: 32rpx; }
.store-main { flex: 1; min-width: 0; }
.store-name { display: block; font-size: 27rpx; font-weight: 600; color: #111827; }
.store-meta { display: block; margin-top: 4rpx; font-size: 20rpx; color: #9ca3af; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.store-status { display: block; margin-top: 4rpx; font-size: 20rpx; color: #ad6800; }
.arrow { color: #d1d5db; font-size: 36rpx; }
.section-title { display: block; font-size: 27rpx; font-weight: 700; color: #111827; margin-bottom: 18rpx; }
.skus { display: flex; flex-wrap: wrap; gap: 16rpx; }
.sku { border: 2rpx solid #e5e7eb; border-radius: 16rpx; padding: 16rpx 20rpx; min-width: 200rpx; }
.sku.active { border-color: #078653; background: #e5f8ec; }
.sku.disabled { opacity: 0.45; }
.sku-name { display: block; font-size: 25rpx; color: #111827; font-weight: 600; }
.sku-spec { display: block; margin-top: 4rpx; font-size: 19rpx; color: #9ca3af; }
.sku-price { display: block; margin-top: 6rpx; font-size: 23rpx; color: #ef4444; }
.sku-original { display: block; font-size: 19rpx; color: #9ca3af; text-decoration: line-through; }
.option-entry { display: flex; align-items: center; gap: 16rpx; }
.option-entry-main { flex: 1; min-width: 0; }
.option-entry .section-title { margin-bottom: 6rpx; }
.option-entry-summary { display: block; font-size: 23rpx; color: #6b7280; line-height: 1.5; }
.quantity { display: flex; align-items: center; justify-content: space-between; margin-top: 24rpx; }
.quantity-label { font-size: 25rpx; color: #374151; }
.stepper { display: flex; align-items: center; gap: 24rpx; }
.step { width: 56rpx; height: 56rpx; line-height: 56rpx; text-align: center; border-radius: 12rpx; background: #f3f4f6; color: #374151; font-size: 28rpx; }
.step-value { min-width: 48rpx; text-align: center; font-size: 27rpx; }
.description { font-size: 25rpx; color: #4b5563; line-height: 1.8; white-space: pre-wrap; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; display: flex; gap: 16rpx; padding: 20rpx 24rpx 40rpx; background: #fff; box-shadow: 0 -4rpx 20rpx rgba(17, 24, 39, 0.06); }
.bar-btn { flex: 1; margin: 0; padding: 0 12rpx; border-radius: 999rpx; font-size: 28rpx; background: #e5f8ec; color: #078653; }
.bar-btn.share { flex: 0 0 132rpx; background: #fff2e5; color: #f2620a; }
.bar-btn.primary { background: #078653; color: #fff; }
.bar-btn[disabled] { opacity: 0.5; }
</style>
