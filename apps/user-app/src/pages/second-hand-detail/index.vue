<template>
  <view class="sh-page sh-detail">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 494rpx; border-radius: 24rpx;" />
      <view class="sh-skeleton-bar" style="height: 260rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view class="sh-nav" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">闲置详情</text>
      </view>

      <view v-if="loadError" class="sh-sheet">
        <text>{{ loadError }}</text>
        <button @click="load">重新加载</button>
      </view>
      <view v-else-if="item" class="sh-sheet">
        <view class="dt-gallery-wrap">
          <swiper v-if="allImages.length" class="dt-gallery" :circular="allImages.length > 1" @change="onSwiperChange">
            <swiper-item v-for="(img, idx) in allImages" :key="idx">
              <MarketPhoto :src="img" />
            </swiper-item>
          </swiper>
          <view v-else class="dt-gallery"><MarketPhoto /></view>
          <view v-if="allImages.length > 1" class="dt-dots">
            <view v-for="(img, idx) in allImages" :key="idx" :class="['dt-dot', { 'is-active': currentImage === idx }]" />
          </view>
        </view>

        <view class="dt-price-row">
          <text class="dt-price">¥{{ item.price }}</text>
          <view class="dt-stats">
            <view class="dt-stat">
              <image class="dt-stat-icon" src="/static/icons/market/eye.png" />
              <text>{{ viewText }}</text>
            </view>
            <view v-if="!item.is_owner" :class="['dt-stat', 'dt-fav', { 'is-on': favorited }]" @click="toggleFavorite">
              <image class="dt-stat-icon" :src="favorited ? '/static/icons/market/heart-filled.png' : '/static/icons/market/heart.png'" />
              <text :class="{ 'is-on': favorited }">收藏{{ favoriteCount }}</text>
            </view>
            <view v-else class="dt-stat">
              <image class="dt-stat-icon" src="/static/icons/market/heart.png" />
              <text>收藏{{ favoriteCount }}</text>
            </view>
          </view>
        </view>

        <text class="dt-title">{{ item.title }}</text>
        <view class="dt-tags">
          <text class="dt-tag">{{ item.condition_label }}</text>
          <text class="dt-tag">{{ tradeTypeText }}</text>
        </view>

        <view class="dt-info">
          <view class="dt-row">
            <image class="dt-row-icon" src="/static/icons/market/pin.png" />
            <text class="dt-row-text">交易地点：{{ item.location || item.campus_name || '校内面交' }}</text>
          </view>
          <view class="dt-divider" />
          <view class="dt-row">
            <image class="dt-row-icon" src="/static/icons/market/calendar.png" />
            <text class="dt-row-text">发布时间：{{ formatTime(item.created_at) }}</text>
          </view>
        </view>

        <view v-if="item.description" class="dt-desc">
          <view class="dt-sec-title">
            <view class="dt-sec-bar" />
            <text>描述</text>
          </view>
          <text class="dt-desc-text">{{ item.description }}</text>
        </view>

        <view v-if="item.seller" class="dt-seller" @click="goSeller">
          <image v-if="item.seller.avatar" class="dt-avatar" :src="resolveCover(item.seller.avatar)" mode="aspectFill" />
          <view v-else class="dt-avatar dt-avatar--ph"><text>{{ item.seller.nickname.slice(0, 1) }}</text></view>
          <text class="dt-seller-name">{{ item.seller.nickname }}</text>
          <image class="dt-chevron" src="/static/icons/market/chevron-right.png" />
        </view>

        <view class="dt-bottom-space" />
      </view>

      <view v-if="item" class="dt-actionbar">
        <template v-if="item.is_owner">
          <view class="dt-owner-tip">这是你发布的商品，可到「我发布的」管理</view>
          <view class="dt-outline-btn" @click="posterVisible = true">
            <image class="dt-btn-icon" src="/static/icons/market/share.png" />
            <text>分享</text>
          </view>
        </template>
        <template v-else>
          <view class="dt-outline-btn" @click="goChat">
            <image class="dt-btn-icon" src="/static/icons/market/chat.png" />
            <text>聊一聊</text>
          </view>
          <view class="dt-outline-btn" @click="posterVisible = true">
            <image class="dt-btn-icon" src="/static/icons/market/share.png" />
            <text>分享</text>
          </view>
          <view v-if="item.status !== 'on_sale'" class="dt-buy-btn">
            <text>{{ item.status === 'sold' ? '已售出' : item.status === 'reserved' ? '已被预订' : '已下架' }}</text>
          </view>
          <view v-else class="dt-buy-btn" @click="buy">
            <text>立即购买</text>
            <text class="dt-buy-price">¥{{ item.price }}</text>
          </view>
        </template>
      </view>

      <!-- 分享朋友圈：生成带二维码的海报后保存转发 -->
      <SharePosterSheet
        v-if="item"
        :visible="posterVisible"
        template-code="second_hand"
        kicker="SECOND-HAND POSTER"
        heading="闲置分享海报"
        label="校内闲置"
        :title="item.title"
        :content="posterContent"
        :campus-name="item.campus_name || ''"
        :link="posterLink"
        qr-target-type="second_hand"
        :qr-target-id="item.id"
        :image-url="shareImage()"
        @close="posterVisible = false"
      />
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onLoad, onShareAppMessage, onShareTimeline } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { getSecondHandItem, type SecondHandItem } from '@/api/second-hand'
import { useMarketNav } from '@/utils/useMarketNav'
import { favoriteSecondHandItem, recordBrowseView, unfavoriteSecondHandItem } from '@/api/activity'
import { ensureChatConversation } from '@/api/chat'
import { ApiError, resolveApiAssetUrl } from '@/api/http'
import { enableWechatShare, toWechatShareLink } from '@/platform/wechatJssdk'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import { formatDate } from '@/utils/dateTime'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))

const auth = useAuthStore()
const { navStyle } = useMarketNav()
const item = ref<SecondHandItem | null>(null)
const loadError = ref('')
const itemId = ref('')
const posterVisible = ref(false)
const favorited = ref(false)
const favoriteCount = ref(0)
const currentImage = ref(0)

const allImages = computed(() => {
  const record = item.value
  if (!record) return []
  const ids = [...(record.cover ? [record.cover] : []), ...(record.images || [])]
  return [...new Set(ids)].map(id =>
    (id === record.cover && record.cover_url) || record.photo_urls?.[id] || id
  )
})

const viewText = computed(() => `${item.value?.view_count || 0}次浏览`)

const tradeTypeText = computed(() => ({ meetup: '校内面交', mail: '邮寄', both: '面交/邮寄均可' } as Record<string, string>)[item.value?.trade_type || ''] || '校内交易')

function resolveCover(id: string | null) {
  return resolveApiAssetUrl(id)
}

function formatTime(s: string | null) {
  return formatDate(s, '')
}

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand/index' }) })
}

function onSwiperChange(e: any) {
  currentImage.value = Number(e?.detail?.current || 0)
}

onLoad((q) => {
  itemId.value = q?.id || ''
  load()
})

async function load() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!itemId.value) return
  try {
    item.value = await getSecondHandItem(auth.accessToken || undefined, itemId.value)
    favorited.value = item.value.favorited_by_me === true
    favoriteCount.value = item.value.favorite_count || 0
    currentImage.value = 0
    if (auth.isAuthenticated) void recordBrowseView(auth.accessToken, 'second_hand', item.value.id).catch(() => undefined)
    void enableWechatShare({ title: shareTitle(), desc: item.value?.description || '校内闲置，低价转给同学。', link: sharePath(), imageUrl: shareImage() })
    loadError.value = ''
  } catch (error) {
    item.value = null
    loadError.value = error instanceof ApiError && error.statusCode === 404 ? '商品已下架或不可查看' : '商品加载失败，请重试'
  }
}

async function toggleFavorite() {
  if (!item.value) return
  if (!auth.isAuthenticated) {
    return navigateToLogin(`/pages/second-hand-detail/index?id=${item.value.id}`)
  }
  const next = !favorited.value
  favorited.value = next
  favoriteCount.value = Math.max(0, favoriteCount.value + (next ? 1 : -1))
  try {
    const result = next
      ? await favoriteSecondHandItem(auth.accessToken, item.value.id)
      : await unfavoriteSecondHandItem(auth.accessToken, item.value.id)
    favorited.value = result.favorited
    favoriteCount.value = result.favorite_count
    uni.showToast({ title: next ? '已收藏' : '已取消收藏', icon: 'none' })
  } catch (error) {
    favorited.value = !next
    favoriteCount.value = Math.max(0, favoriteCount.value + (next ? -1 : 1))
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请稍后重试', icon: 'none' })
  }
}

function shareTitle() {
  return item.value?.title || '校内闲置好物'
}
function sharePath() {
  return `/pages/second-hand-detail/index?id=${encodeURIComponent(item.value?.id || itemId.value)}`
}
function shareImage() {
  const url = allImages.value[0]
  return url ? resolveApiAssetUrl(url) : undefined
}
// 海报二维码使用绝对地址，微信内扫码可直接打开闲置详情
const posterLink = computed(() => toWechatShareLink(sharePath()))
const posterContent = computed(() => item.value?.description || `${item.value?.condition_label || ''} · ${tradeTypeText.value}`)

onShareAppMessage(() => ({ title: shareTitle(), path: sharePath(), imageUrl: shareImage() }))
onShareTimeline(() => ({ title: shareTitle(), query: `id=${encodeURIComponent(item.value?.id || itemId.value)}`, imageUrl: shareImage() }))

async function goChat() {
  if (!auth.isAuthenticated) { uni.navigateTo({ url: '/pages/login/index' }); return }
  if (!item.value?.seller?.id) return
  try {
    const conv = await ensureChatConversation(auth.accessToken, { user_id: item.value.seller.id, item_id: item.value.id })
    uni.navigateTo({ url: `/pages/chat-detail/index?id=${conv.id}` })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '发起聊天失败', icon: 'none' })
  }
}

function goSeller() {
  if (!item.value?.seller?.id) return
  uni.navigateTo({ url: `/pages/sh-user/index?id=${item.value.seller.id}` })
}

async function buy() {
  if (!auth.isAuthenticated) { uni.navigateTo({ url: '/pages/login/index' }); return }
  if (!item.value) return
  uni.navigateTo({ url: `/pages/second-hand-buy/index?id=${encodeURIComponent(item.value.id)}` })
}
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
