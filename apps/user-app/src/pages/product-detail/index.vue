<template>
  <view :style="navAreaStyle" class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_mall" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view v-if="loading" class="loading-shell">
      <view class="loading-hero tm-skeleton" />
      <view class="loading-line tm-skeleton" />
      <view class="loading-line short tm-skeleton" />
    </view>
    <view v-else-if="loadError" class="missing">
      <text class="missing-title">商品详情加载失败</text>
      <small>{{ loadError }}</small>
      <button class="btn-main" @click="load">重新加载</button>
      <button class="btn-ghost" @click="backToMall">返回商城</button>
    </view>
    <template v-else-if="product">
      <view class="mall-head">
        <button class="hero-btn" aria-label="返回" @click="backToMall">‹</button>
        <text>商品详情</text>
        <button class="hero-btn cart-btn" @click="openCart">购物车</button>
      </view>
      <view class="detail-hero">
        <swiper v-if="gallery.length" class="hero-swiper" :current="slide" circular @change="slide = $event.detail.current">
          <swiper-item v-for="src in gallery" :key="src"><image class="hero-img" :src="src" @error="dropImage(src)" mode="aspectFill" /></swiper-item>
        </swiper>
        <view v-else-if="demoArt(product)" class="hero-img" :style="demoArt(product, 'detail')" />
        <view v-else class="hero-img hero-placeholder"><image :src="categoryArt(product.category?.name) || '/static/community-ui/bag.svg'" mode="aspectFit" style="width:86rpx;height:86rpx;vertical-align:middle;flex:none" /></view>
        <text v-if="gallery.length" class="slide">{{ slide+1 }}/{{ gallery.length }}</text>
      </view>
      <view class="title-card">
        <view class="product-heading"><view class="product-copy">
        <text class="p-name">{{ product.name }}</text>
        <text v-if="product.subtitle || product.description_text" class="p-sub">{{ product.subtitle || product.description_text }}</text>
        </view>
        <view class="ab-ic" @click="toggleFavorite"><text class="ab-ic-ico">{{ favorited ? '♥' : '♡' }}</text><text>{{ favorited ? '已收藏' : '收藏' }}</text></view>
        <view class="ab-ic" @click="openPoster"><text class="ab-ic-ico">↗</text><text>分享</text></view>
        </view>
        <view class="price-row">
          <text class="price">{{ priceText(selectedOption) }}</text>
          <text class="spacer" />
          <text v-if="selectedSku" class="people">库存 {{ selectedSku.stock }} · {{ selectedSku.name }}{{ energy ? " · " + energy : "" }}</text>
        </view>
        <view class="tags">

          <text v-if="selectedOption && selectedOption.points > 0" class="tag tag-orange">支持积分</text>
          <text v-if="distributionEnabled" class="tag tag-green">分享可赚 {{ (product.distribution_l1_bps / 100).toFixed(2) }}%</text>
        </view>
      </view>

      <view class="delivery-strip" @click="showDelivery">
        <view class="delivery-art" v-if="selectedSku?.fulfillment_type === 'logistics'" />
        <view class="product-copy"><text>{{ deliveryText(selectedSku?.fulfillment_type || '') }}</text><text>{{ deliveryHint }}</text></view>
        <text>›</text>
      </view>
      <view class="buy-panel">
        <view class="mall-title">选择购买</view>
        <view class="pick-line" @click="openSpecs()"><text>规格</text><text>{{ selectedSku?.name || '选择规格' }} × {{ quantity }}　›</text></view>
        <view class="pick-line" @click="openSpecs()"><text>支付方式</text><text>{{ selectedOption ? modeText(selectedOption.purchase_mode) : '暂无可用方式' }}　›</text></view>
      </view>

      <view v-if="!selectedSku || !selectedOption" class="availability-note">
        <text>当前商品暂无可购买规格</text>
        <small>请返回商城或稍后重试。</small>
      </view>

      <view class="buy-panel" id="intro">
        <view class="mall-title">商品介绍</view>
        <rich-text v-if="product.description" class="rich-content" :nodes="product.description" />
        <text v-else class="explain">{{ product.description_text || product.subtitle || product.name }}</text>
        <image v-if="gallery.length" class="intro-art" mode="aspectFill" :src="gallery[0]" :key="gallery[0]" :data-src="gallery[0]" @error="dropImage(failedImageSource($event))" />
        <view v-else-if="demoArt(product)" class="intro-art" :style="demoArt(product, 'intro')" />
      </view>
      <view v-if="ingredients.length" class="buy-panel">
        <view class="mall-title">食材营养</view>
        <view class="foods">
          <view v-for="food in ingredients" :key="food.name" class="food">
            <view v-if="food.art" class="food-art" :style="{backgroundPositionX:food.art}" />
            <text>{{ food.name }}</text><text v-if="food.note">{{ food.note }}</text>
          </view>
        </view>
      </view>
      <view v-if="otherSpecs.length" class="buy-panel">
        <view class="mall-title">商品参数</view>
        <view v-for="[key,value] in otherSpecs" :key="key" class="pick-line"><text>{{ key }}</text><text>{{ value }}</text></view>
      </view>
      <view v-if="selectedSku?.card_key_enabled && cardKeyFields.length" class="buy-panel">
        <view class="mall-title">卡密包含<text class="title-hint">发放后可见</text></view>
        <view v-for="field in cardKeyFields" :key="field.key" class="pick-line"><text>{{ field.label }}</text><text>{{ field.is_sensitive ? '••••••' : '发放后可见' }}</text></view>
      </view>
      <view class="buy-panel" id="delivery">
        <view class="mall-title">{{ selectedSku?.card_key_enabled ? '交付说明' : '配送说明' }}</view>
        <template v-if="selectedSku?.card_key_enabled">
          <view class="key-delivery">
            <view class="kd-line"><text class="kd-tag">秒发</text><text><text class="kd-strong">付款后系统自动发放</text>，无需等待人工发货，卡密直接进入订单详情</text></view>
            <view class="kd-line"><text class="kd-tag">可复制</text><text><text class="kd-strong">订单页可一键复制</text>，账号、密码等内容支持整条复制或单字段复制</text></view>
            <view class="kd-line"><text class="kd-tag warn">不退换</text><text><text class="kd-strong">虚拟商品不支持退换</text>，卡密一经发放即视为已交付，请确认无误后购买</text></view>
          </view>
          <text v-if="selectedSku.card_key_delivery_note" class="explain">{{ selectedSku.card_key_delivery_note }}</text>
        </template>
        <view v-else-if="selectedSku?.fulfillment_type === 'logistics'" class="delivery-detail">
          <view class="delivery-art" />
          <view class="product-copy"><view v-for="line in shippingLines" :key="line.label" class="ship-line"><text class="ship-key">{{ line.label }}：</text><view>{{ line.value }}</view></view></view>
        </view>
        <text v-else class="explain">{{ deliveryHint }}</text>
      </view>
      <view v-if="specVisible" class="spec-mask" @click.self="cancelSpecs">
        <view class="spec-sheet">
          <view class="grab" />
          <view class="spec-head">选择规格<text role="button" aria-label="关闭" @click="cancelSpecs">×</text></view>
          <view class="spec-label">支付方式</view>
          <view class="methods">
            <view v-for="option in selectedSku?.purchase_options.filter(o => o.enabled)" :key="option.id" class="method" :class="{chosen:option.id === selectedOption?.id}" @click="selectedOptionId = option.id">
              <view class="method-art" :class="option.purchase_mode" />{{ modeText(option.purchase_mode) }}
            </view>
          </view>
          <view class="spec-label">规格</view>
          <view class="variants">
            <button v-for="sku in product.skus" :key="sku.id" :disabled="!sku.stock || !sku.purchase_options.some(o => o.enabled)" :class="{chosen:sku.id === selectedSkuId}" @click="selectSku(sku.id)">{{ sku.name }} {{ sku.id === selectedSkuId ? '✓' : '' }}</button>
          </view>
          <view class="quantity"><text>数量</text><view class="stepper">
            <button :disabled="quantity <= 1" @click="quantity--">−</button>{{ quantity }}
            <button :disabled="quantity >= maxQuantity" @click="quantity++">＋</button>
          </view></view>
          <button class="confirm-spec" :disabled="!canBuy" @click="confirmSpecs">确定 · {{ priceText(selectedOption) }} × {{ quantity }}</button>
        </view>
      </view>

      <view class="action-bar">
        <button class="ab-duo cart" :disabled="!canBuy" :loading="submitting && action === 'cart'" @click="openSpecs('cart')">加入购物车</button>
        <button class="ab-duo buy" :disabled="!canBuy" :loading="submitting && action === 'buy'" @click="openSpecs('buy')">{{ selectedOption?.purchase_mode === 'cash' ? '立即购买' : '立即兑换' }}</button>
      </view>

      <!-- 分享朋友圈：生成带二维码的海报后保存转发 -->
      <SharePosterSheet
        :visible="posterVisible"
        :template-code="posterVisible ? 'product' : ''"
        kicker="PRODUCT POSTER"
        heading="商品分享海报"
        label="校园好物"
        :title="product.name"
        :content="shareDesc()"
        :link="posterLink"
        qr-target-type="product"
        :qr-target-id="product.id"
        :share-token="shareToken"
        :image-url="shareImage()"
        @close="posterVisible = false"
      />
    </template>
    <view v-else class="missing">
      <text class="missing-title">商品暂不可用</text>
      <button class="btn-main" @click="backToMall">返回商城</button>
    </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { demoArt } from '@/utils/mallArtwork'
import { categoryArt, failedImageSource, useProductImages } from '@/utils/productImages'
import { onLoad, onShow, onShareAppMessage, onShareTimeline } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { addCartItem } from '@/api/cart'
import { claimPendingDistributionShare, createDistributionShareToken, distributionSharePath, rememberDistributionShare } from '@/api/distribution'
import { ApiError, resolveApiAssetUrl } from '@/api/http'
import { getProduct, type MallProduct, type PurchaseMode, type PurchaseOption } from '@/api/products'
import { favoriteProduct, recordBrowseView, unfavoriteProduct } from '@/api/activity'
import { enableWechatShare, toWechatShareLink } from '@/platform/wechatJssdk'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_mall'))

const auth = useAuthStore()
const product = ref<MallProduct | null>(null)
const loading = ref(true)
const loadError = ref('')
const productId = ref('')
const submitting = ref(false)
const action = ref<'cart' | 'buy'>('cart')
const posterVisible = ref(false)
const favorited = ref(false)
const selectedSkuId = ref('')
const selectedOptionId = ref('')
const selectedSku = computed(() => product.value?.skus.find((sku) => sku.id === selectedSkuId.value) || product.value?.skus[0] || null)
const selectedOption = computed(() => selectedSku.value?.purchase_options.find((option) => option.id === selectedOptionId.value && option.enabled) || selectedSku.value?.purchase_options.find((option) => option.enabled) || null)
const slide = ref(0)
const { sources, markFailed, resetImages } = useProductImages()
const gallery = computed(() => {
  if (!product.value) return []
  const items = sources(product.value)
  const galleryUrls = new Set(product.value.gallery_images?.map(image => resolveApiAssetUrl(image.url)))
  const actual = items.filter(url => galleryUrls.has(url))
  return actual.length ? actual : items
})
function dropImage(url: string) {
  markFailed(url)
  slide.value = Math.max(0, Math.min(slide.value, gallery.value.length - 1))
}
const quantity = ref(1)
const maxQuantity = computed(() => Math.min(999, selectedSku.value?.stock || 0))
const specVisible = ref(false)
const pending = ref<'cart' | 'buy' | null>(null)
let saved = { sku: '', option: '', quantity: 1 }
const foodArt: Record<string, string> = { 鸡胸肉:'74.1%', 牛油果:'82%', 藜麦:'89.8%', 圣女果:'97.65%' }
const shippingFields = { 配送范围:'以收货地址为准', 配送时效:'以商家发货信息为准', 配送费用:'以确认订单页为准' }
const specs = computed(() => selectedSku.value?.specs || {})
const energy = computed(() => specs.value.能量 || specs.value.热量)
const ingredients = computed(() => String(specs.value.主要食材 || specs.value.食材 || (
  selectedSku.value?.sku_code === 'CAMPUS-SALAD-001' && product.value?.description?.startsWith('鸡胸肉、牛油果、藜麦搭配') ? '鸡胸肉、牛油果、藜麦' : ''
)).split(/[、,，]/).map(s => s.trim()).filter(Boolean).map(name => ({
  name, art: foodArt[name], note: specs.value[name + '营养']
})))
const shippingLines = computed(() => Object.entries(shippingFields).map(([label,fallback]) => ({label,value:specs.value[label] || fallback})))
const otherSpecs = computed(() => Object.entries(specs.value).filter(([key]) =>
  !['主要食材', '食材', '能量', '热量'].includes(key) && !(key === '规格' && specs.value[key] === selectedSku.value?.name) && !ingredients.value.some(food => key === food.name + '营养') &&
  !(selectedSku.value?.fulfillment_type === 'logistics' && key in shippingFields)))
const cardKeyFields = computed(() => selectedSku.value?.card_key_fields ?? [])
const deliveryHint = computed(() => selectedSku.value?.card_key_enabled
  ? '付款后系统自动发放，订单详情可整条或单字段复制卡密'
  : selectedSku.value?.fulfillment_type === 'logistics'
    ? '配送范围和运费以确认订单页为准' : selectedSku.value?.fulfillment_type === 'virtual_delivery'
      ? '购买后请在订单详情中查看交付内容' : '无需填写收货地址，履约信息请查看订单详情')
function showDelivery() { uni.pageScrollTo({ selector: '#delivery', duration: 200 }) }
function openSpecs(next: 'cart' | 'buy' | null = null) {
  saved = { sku: selectedSkuId.value, option: selectedOptionId.value, quantity: quantity.value }
  pending.value = next
  specVisible.value = true
}
function cancelSpecs() {
  selectedSkuId.value = saved.sku
  selectedOptionId.value = saved.option
  quantity.value = saved.quantity
  specVisible.value = false
}
function confirmSpecs() {
  if (!canBuy.value) return
  specVisible.value = false
  if (pending.value) void submit(pending.value)
}
const canBuy = computed(() => !!selectedSku.value && selectedSku.value.stock > 0 && !!selectedOption.value && quantity.value <= maxQuantity.value && !submitting.value)
const distributionEnabled = computed(() => modules.isEnabled('module_distribution') && Number(product.value?.distribution_l1_bps || 0) > 0)
const shareToken = ref('')
const shareTokenExpiresAt = ref(0)
const sharePreparing = ref(false)
let shareTokenTask: Promise<boolean> | null = null

onLoad(async (query) => {
  productId.value = typeof query?.id === 'string' ? query.id : ''
  if (typeof query?.share_token === 'string') rememberDistributionShare('platform', productId.value, query.share_token)
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
  if (query?.select === '1' && product.value) openSpecs('cart')
})

onShow(() => {
  if (!product.value) return
  void (async () => {
    if (auth.isAuthenticated) {
      await claimPendingDistributionShare(auth.accessToken, 'platform', productId.value)
      await refreshDistributionShare()
    }
    void enableWechatShare({ title: shareTitle(), desc: shareDesc(), link: sharePath(), imageUrl: shareImage() })
  })()
})

async function load() {
  const id = productId.value
  loading.value = true
  loadError.value = ''
  if (!id) { loading.value = false; loadError.value = '缺少商品编号。'; return }
  try {
    const detail = await getProduct(id, auth.accessToken || undefined)
    if (!detail.gallery_images.length && detail.cover_file_id) {
      detail.gallery_images = [{ url: detail.cover_file_id, sort_order: 0 }]
    }
    resetImages()
    slide.value = 0
    product.value = detail
    favorited.value = product.value.favorited_by_me === true
    if (auth.isAuthenticated) void recordBrowseView(auth.accessToken, 'product', id).catch(() => undefined)
    const firstSku = product.value.skus.find((sku) => sku.stock > 0 && sku.purchase_options.some(o => o.enabled)) || product.value.skus[0]
    selectedSkuId.value = firstSku?.id || ''
    selectedOptionId.value = firstSku?.purchase_options.find((option) => option.enabled)?.id || ''
    if (auth.isAuthenticated) {
      await Promise.all([
        claimPendingDistributionShare(auth.accessToken, 'platform', id),
        refreshDistributionShare(),
      ])
    }
    void enableWechatShare({ title: shareTitle(), desc: shareDesc(), link: sharePath(), imageUrl: shareImage() })
  } catch (error) {
    loadError.value = error instanceof ApiError && error.statusCode === 404
      ? '商品不存在或已下架，请返回商城查看其他商品。'
      : error instanceof Error ? error.message : '请稍后重试。'
  }
  finally { loading.value = false }
}

function shareTitle() {
  return product.value?.name || '校园好物'
}
function shareDesc() {
  return product.value?.subtitle || product.value?.description_text || '发现校园好物，积分与现金灵活购。'
}
function sharePath() {
  const path = `/pages/product-detail/index?id=${encodeURIComponent(product.value?.id || productId.value)}`
  return distributionSharePath(path, shareToken.value)
}
function shareImage() {
  return gallery.value[0]
}
// 海报二维码使用绝对地址，微信内扫码可直接打开商品详情
const posterLink = computed(() => toWechatShareLink(sharePath()))

function refreshDistributionShare(force = false): Promise<boolean> {
  if (!distributionEnabled.value || !auth.isAuthenticated || !product.value) {
    shareToken.value = ''
    shareTokenExpiresAt.value = 0
    return Promise.resolve(false)
  }
  if (!force && shareToken.value && shareTokenExpiresAt.value > Date.now() + 60000) return Promise.resolve(true)
  if (shareTokenTask) return shareTokenTask
  sharePreparing.value = true
  shareTokenTask = createDistributionShareToken(auth.accessToken, 'platform', product.value.id)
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

async function toggleFavorite() {
  if (!auth.isAuthenticated) {
    return navigateToLogin(`/pages/product-detail/index?id=${encodeURIComponent(productId.value)}`)
  }
  const next = !favorited.value
  favorited.value = next
  try {
    if (next) await favoriteProduct(auth.accessToken, productId.value)
    else await unfavoriteProduct(auth.accessToken, productId.value)
    uni.showToast({ title: next ? '已收藏' : '已取消收藏', icon: 'none' })
  } catch (error) {
    favorited.value = !next
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请稍后重试', icon: 'none' })
  }
}

async function openPoster() {
  if (!distributionEnabled.value) {    posterVisible.value = true
    return
  }
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages/product-detail/index?id=${encodeURIComponent(productId.value)}`)
    return
  }
  if (!await refreshDistributionShare()) {
    uni.showToast({ title: '分享参数生成失败，请稍后重试。', icon: 'none' })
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

function selectSku(id: string) {
  const sku = product.value?.skus.find((item) => item.id === id)
  if (!sku || sku.stock < 1) return
  quantity.value = Math.min(quantity.value, sku.stock)
  selectedSkuId.value = id
  selectedOptionId.value = sku.purchase_options.find((option) => option.enabled)?.id || ''
}
function modeText(mode: PurchaseMode) { return ({ cash: '现金', points: '积分', cash_points: '现金 + 积分' } as const)[mode] }
function priceText(option: PurchaseOption | null) {
  if (!option) return '暂未定价'
  if (option.purchase_mode === 'cash') return `¥${(option.cash_amount / 100).toFixed(2)}`
  if (option.purchase_mode === 'points') return `${option.points.toLocaleString()} 积分`
  return `¥${(option.cash_amount / 100).toFixed(2)} + ${option.points.toLocaleString()}积分`
}
function deliveryText(type: string) { return ({ logistics: '物流配送', no_logistics: '无需物流', virtual_delivery: '虚拟交付' } as Record<string, string>)[type] || '交付方式以订单为准' }
async function submit(nextAction: 'cart' | 'buy') {
  if (!auth.isAuthenticated) return navigateToLogin()
  if (!selectedSku.value || !selectedOption.value) return
  action.value = nextAction
  submitting.value = true
  try {
    if (nextAction === 'buy') {
      const url = `/pages/checkout/index?directBuy=1&productId=${encodeURIComponent(product.value?.id || '')}&skuId=${encodeURIComponent(selectedSku.value.id)}&quantity=${quantity.value}&purchaseMode=${encodeURIComponent(selectedOption.value.purchase_mode)}`
      uni.navigateTo({ url })
    } else {
      await addCartItem(auth.accessToken, selectedSku.value.id, selectedOption.value.purchase_mode, quantity.value)
      uni.showToast({ title: '已加入购物车', icon: 'success' })
    }
  } catch (error) { uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' }) }
  finally { submitting.value = false }
}
function backToMall() { if (getCurrentPages().length > 1) return uni.navigateBack(); uni.reLaunch({ url: '/pages/products/index' }) }
function openCart() { uni.navigateTo({ url: '/pages/cart/index' }) }
</script>

<style scoped>
.page{min-height:100vh;padding-bottom:200rpx;background:#F4F6F4;color:#191B1F}
.detail-hero{position:relative}
.hero-swiper,.hero-img{display:block;width:100%;height:560rpx}
.hero-placeholder{display:flex;align-items:center;justify-content:center;background:linear-gradient(145deg,#E7F9EF,#FFF2E5);color:#08A152;font-size:80rpx;font-weight:900}
.hero-nav{position:absolute;top:0;right:0;left:0;display:flex;align-items:center;justify-content:space-between;padding:24rpx 24rpx 80rpx;background:linear-gradient(to bottom,rgba(0,0,0,.28),transparent)}
.hero-btn{display:flex;align-items:center;justify-content:center;min-width:60rpx;height:60rpx;margin:0;padding:0 16rpx;border-radius:999rpx;background:rgba(255,255,255,.92);color:#191B1F;font-size:34rpx;line-height:56rpx}
.hero-btn.cart-btn{font-size:24rpx;font-weight:700}
.hero-btn::after{border:0}
/* #ifdef MP-WEIXIN */
/* 小程序原生导航栏已有返回键，页内返回键不再显示，避免出现两个返回按钮；购物车入口保留 */
.hero-back{visibility:hidden}
/* #endif */
.title-card{position:relative;margin:-32rpx 24rpx 0;padding:28rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05)}
.price-row{display:flex;align-items:baseline;gap:16rpx}
.price{color:#FF3B30;font-size:44rpx;font-weight:800}
.spacer{flex:1}
.people{color:#AEB3BB;font-size:22rpx}
.p-name{display:block;margin-top:16rpx;font-size:34rpx;font-weight:700;line-height:1.4}
.p-sub{display:block;margin-top:8rpx;color:#767C85;font-size:26rpx;line-height:1.5}
.tags{display:flex;gap:10rpx;margin-top:18rpx}
.tag{display:inline-flex;align-items:center;height:36rpx;padding:0 14rpx;border-radius:10rpx;font-size:20rpx}
.tag-green{background:#E7F9EF;color:#08A152}
.tag-orange{background:#FFF2E5;color:#F2620A}
.form-card{margin:20rpx 24rpx 0;padding:4rpx 28rpx;border-radius:32rpx;background:#fff}
.frow{display:flex;align-items:center;gap:20rpx;min-height:96rpx;padding:24rpx 0;border-bottom:1rpx solid #F5F6F6}
.frow:last-child{border-bottom:0}
.f-label{width:96rpx;flex:none;font-size:28rpx;font-weight:600;color:#191B1F}
.f-val{flex:1;font-size:26rpx;color:#767C85}
.chip-pick{display:flex;flex:1;flex-wrap:wrap;gap:14rpx}
.chip-pick text{padding:14rpx 26rpx;border-radius:14rpx;background:#F2F4F3;color:#767C85;font-size:26rpx}
.chip-pick text.on{background:#E7F9EF;color:#08A152;font-weight:700;box-shadow:inset 0 0 0 2rpx #0BBF63}
.chip-pick text.off{opacity:.4}
.availability-note{margin:20rpx 24rpx 0;padding:28rpx;border-radius:32rpx;background:#FFEEEA;color:#FF3B30;font-size:26rpx}
.availability-note text,.availability-note small{display:block}
.availability-note small{margin-top:6rpx;color:#767C85;font-size:24rpx}
.card{margin:20rpx 24rpx 0;overflow:hidden;border-radius:32rpx;background:#fff}
.sec-title{display:flex;align-items:center;padding:26rpx 28rpx 18rpx}
.sec-title text{display:flex;align-items:center;gap:14rpx;font-size:30rpx;font-weight:700}
.sec-title text::before{width:8rpx;height:28rpx;border-radius:4rpx;background:#0BBF63;content:''}
.rich-content{display:block;padding:0 28rpx 28rpx;color:#3A3D43;font-size:26rpx;line-height:1.7}
.action-bar{position:fixed;z-index:50;right:0;bottom:0;left:0;display:flex;align-items:center;gap:14rpx;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));border-top:1rpx solid #EDEFEF;background:#fff}
.ab-ic{display:flex;flex-direction:column;align-items:center;gap:4rpx;width:84rpx;color:#767C85;font-size:20rpx}
.ab-ic-ico{font-size:38rpx;line-height:1}
.ab-duo{flex:1;height:84rpx;margin:0;border-radius:999rpx;font-size:28rpx;font-weight:700;line-height:84rpx}
.ab-duo::after{border:0}
.ab-duo.cart{background:#FFF2E5;color:#F2620A}
.ab-duo.buy{background:linear-gradient(135deg,#FF9A3D,#F2620A);color:#fff;box-shadow:0 12rpx 28rpx rgba(242,98,10,.28)}
.ab-duo[disabled]{opacity:.5}
.loading-shell{padding:24rpx}
.loading-hero{height:560rpx;border-radius:32rpx}
.loading-line{height:32rpx;margin-top:28rpx;border-radius:12rpx}
.loading-line.short{width:58%}
.missing{padding:200rpx 48rpx 60rpx;text-align:center}
.missing-title{display:block;font-size:32rpx;font-weight:700}
.missing small{display:block;margin-top:12rpx;color:#767C85;font-size:26rpx}
.btn-main,.btn-ghost{width:320rpx;height:80rpx;border-radius:999rpx;font-size:28rpx;line-height:80rpx}
.btn-main{margin:32rpx auto 0;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-weight:700}
.btn-ghost{margin:16rpx auto 0;border:1rpx solid #EDEFEF;background:#fff;color:#767C85}
.btn-main::after,.btn-ghost::after{border:0}
.title-hint{margin-left:12rpx;color:#9AA0A6;font-size:22rpx;font-weight:400}
.key-delivery{display:flex;flex-direction:column;gap:16rpx;padding:4rpx 0 16rpx}
.kd-line{display:flex;align-items:flex-start;gap:14rpx;color:#5B6068;font-size:24rpx;line-height:1.6}
.kd-tag{display:inline-flex;align-items:center;justify-content:center;height:36rpx;padding:0 12rpx;border-radius:8rpx;background:#E7F9EF;color:#08A152;font-size:20rpx;font-weight:700;flex:none}
.kd-tag.warn{background:#FFEEEA;color:#E5484D}
.kd-strong{color:#191B1F;font-weight:700}
</style>
<style scoped>
@import "./mall-detail.css";
</style>
