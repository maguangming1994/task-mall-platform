<template>
  <view class="page">
    <view class="tabs">
      <view v-if="modules.isEnabled('module_mall')" :class="['tab', { on: activeTab === 'product' }]" @click="switchTab('product')">商品</view>
      <view v-if="modules.isEnabled('module_second_hand')" :class="['tab', { on: activeTab === 'second_hand' }]" @click="switchTab('second_hand')">闲置</view>
      <view v-if="modules.isEnabled('module_community')" :class="['tab', { on: activeTab === 'post' }]" @click="switchTab('post')">帖子</view>
    </view>

    <view v-if="loading && !items.length" class="state"><text>加载中…</text></view>
    <view v-else-if="error" class="state error">
      <text class="state-title">{{ error }}</text>
      <button class="btn" @click="reload">重新加载</button>
    </view>
    <view v-else-if="!items.length" class="state">
      <text class="state-mark">{{ activeTab === 'product' ? '品' : '帖' }}</text>
      <text class="state-title">{{ emptyTitle }}</text>
      <text class="state-copy">{{ emptyCopy }}</text>
    </view>

    <view v-else class="list">
      <view v-for="item in items" :key="itemKey(item)" class="card" @click="openItem(item)">
        <template v-if="activeTab === 'product'">
          <image v-if="productOf(item).cover" class="cover" :src="resolveApiAssetUrl(productOf(item).cover)" mode="aspectFill" />
          <view v-else class="cover placeholder">{{ productOf(item).name.slice(0, 1) }}</view>
          <view class="main">
            <text class="title">{{ productOf(item).name }}</text>
            <text v-if="productOf(item).subtitle" class="sub">{{ productOf(item).subtitle }}</text>
            <view class="meta">
              <text v-if="productOf(item).category" class="chip">{{ productOf(item).category }}</text>
              <text class="meta-text">{{ formatRelativeTime(productOf(item).published_at) }}</text>
            </view>
          </view>
        </template>
        <template v-else-if="activeTab === 'second_hand'">
          <image v-if="secondHandOf(item).cover" class="cover" :src="resolveApiAssetUrl(secondHandOf(item).cover)" mode="aspectFill" />
          <view v-else class="cover placeholder">{{ secondHandOf(item).title.slice(0, 1) }}</view>
          <view class="main">
            <text class="title">{{ secondHandOf(item).title }}</text>
            <text class="price">¥{{ secondHandOf(item).price.toFixed(2) }}</text>
            <view class="meta">
              <text class="chip">闲置</text>
              <text v-if="secondHandOf(item).status === 'sold'" class="meta-text">已售出</text>
            </view>
          </view>
        </template>
        <template v-else>
          <view class="main">
            <text class="title">{{ postOf(item).title }}</text>
            <text v-if="postOf(item).excerpt" class="sub">{{ postOf(item).excerpt }}</text>
            <view class="meta">
              <text class="chip">{{ postOf(item).category }}</text>
              <text class="meta-text">{{ postOf(item).author }} · {{ formatRelativeTime(postOf(item).published_at) }}</text>
            </view>
          </view>
        </template>
      </view>
      <button v-if="items.length < total" class="more" :loading="loading" @click="loadPage(false)">加载更多</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  listBrowsePosts,
  listBrowseProducts,
  listBrowseSecondHand,
  listFavoritePosts,
  listFavoriteProducts,
  listFavoriteSecondHand,
  type PostActivityCard,
  type ProductActivityCard,
  type SecondHandActivityCard,
} from '@/api/activity'
import { resolveApiAssetUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatRelativeTime } from '@/utils/dateTime'

type ActivityMode = 'favorites' | 'history'
type ActivityTab = 'product' | 'second_hand' | 'post'
type ActivityCard = ProductActivityCard | SecondHandActivityCard | PostActivityCard

const auth = useAuthStore()
const modules = useModulesStore()
const mode = ref<ActivityMode>('favorites')
const activeTab = ref<ActivityTab>('product')
const items = ref<ActivityCard[]>([])
const page = ref(1)
const total = ref(0)
const loading = ref(false)
const error = ref('')
let loadedOnce = false

const emptyTitle = computed(() => {
  const label = activeTab.value === 'product' ? '商品' : activeTab.value === 'second_hand' ? '闲置' : '帖子'
  return mode.value === 'favorites' ? `还没有收藏${label}` : `还没有浏览${label}`
})
const emptyCopy = computed(() => (mode.value === 'favorites'
  ? '看到喜欢的内容点击收藏，就会出现在这里。'
  : '打开商品、闲置或帖子详情后，会自动记录最近浏览。'))

onLoad(async (query?: Record<string, string | undefined>) => {
  mode.value = query?.mode === 'history' ? 'history' : 'favorites'
  uni.setNavigationBarTitle({ title: mode.value === 'history' ? '浏览足迹' : '我的收藏' })
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages/user-activity/index?mode=' + mode.value)
    return
  }
  await modules.ensureReady()
  const enabled: ActivityTab[] = []
  if (modules.isEnabled('module_mall')) enabled.push('product')
  if (modules.isEnabled('module_second_hand')) enabled.push('second_hand')
  if (modules.isEnabled('module_community')) enabled.push('post')
  if (!enabled.includes(activeTab.value)) activeTab.value = enabled[0] ?? 'product'
  void loadPage(true)
})

onShow(() => {
  // 从详情页返回时刷新当前 tab，保证取消收藏/新增足迹后列表及时更新。
  if (!loadedOnce || !auth.isAuthenticated) return
  void loadPage(true)
})

function switchTab(tab: ActivityTab) {
  if (activeTab.value === tab) return
  activeTab.value = tab
  void loadPage(true)
}

function reload() { void loadPage(true) }

async function loadPage(reset: boolean) {
  if (!auth.accessToken || loading.value) return
  if (!reset && items.value.length >= total.value) return
  if (reset) {
    page.value = 1
    items.value = []
    total.value = 0
  }
  loading.value = true
  error.value = ''
  try {
    const pageSize = 20
    const result = activeTab.value === 'product'
      ? (mode.value === 'favorites'
        ? await listFavoriteProducts(auth.accessToken, page.value, pageSize)
        : await listBrowseProducts(auth.accessToken, page.value, pageSize))
      : activeTab.value === 'second_hand'
        ? (mode.value === 'favorites'
          ? await listFavoriteSecondHand(auth.accessToken, page.value, pageSize)
          : await listBrowseSecondHand(auth.accessToken, page.value, pageSize))
        : (mode.value === 'favorites'
          ? await listFavoritePosts(auth.accessToken, page.value, pageSize)
          : await listBrowsePosts(auth.accessToken, page.value, pageSize))
    items.value = reset ? (result.items as ActivityCard[]) : items.value.concat(result.items as ActivityCard[])
    total.value = result.pagination.total
    page.value += 1
    loadedOnce = true
  } catch (e) {
    error.value = e instanceof Error ? e.message : '加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

function itemKey(item: ActivityCard) { return `${activeTab.value}-${item.id}` }
function productOf(item: ActivityCard) { return item as ProductActivityCard }
function secondHandOf(item: ActivityCard) { return item as SecondHandActivityCard }
function postOf(item: ActivityCard) { return item as PostActivityCard }

function openItem(item: ActivityCard) {
  if (activeTab.value === 'product') {
    uni.navigateTo({ url: `/pages/product-detail/index?id=${encodeURIComponent(item.id)}` })
    return
  }
  if (activeTab.value === 'second_hand') {
    uni.navigateTo({ url: `/pages/second-hand-detail/index?id=${encodeURIComponent(item.id)}` })
    return
  }
  uni.navigateTo({ url: `/pages/community-detail/index?id=${encodeURIComponent(item.id)}` })
}
</script>

<style scoped>
.page { min-height: 100vh; padding: 20rpx 24rpx 60rpx; background: #F4F6F4; box-sizing: border-box; }
.tabs { display: flex; padding: 8rpx; margin-bottom: 20rpx; border-radius: 22rpx; background: #fff; }
.tab { flex: 1; padding: 18rpx 0; border-radius: 16rpx; color: #767C85; font-size: 27rpx; font-weight: 600; text-align: center; }
.tab.on { background: #E7F9EF; color: #08A152; font-weight: 800; }
.list { display: flex; flex-direction: column; gap: 18rpx; }
.card { display: flex; gap: 20rpx; padding: 20rpx; border-radius: 24rpx; background: #fff; box-shadow: 0 6rpx 20rpx rgba(17, 24, 39, .04); }
.cover { width: 152rpx; height: 152rpx; flex: none; border-radius: 18rpx; background: #EEF3EF; }
.cover.placeholder { display: flex; align-items: center; justify-content: center; color: #08A152; font-size: 56rpx; font-weight: 800; }
.main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.title { color: #191B1F; font-size: 29rpx; font-weight: 700; line-height: 1.45; }
.sub { margin-top: 8rpx; color: #767C85; font-size: 24rpx; line-height: 1.5; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.price { margin-top: 10rpx; color: #F2620A; font-size: 30rpx; font-weight: 800; }
.meta { display: flex; align-items: center; gap: 12rpx; margin-top: auto; padding-top: 12rpx; }
.chip { padding: 4rpx 12rpx; border-radius: 10rpx; background: #E7F9EF; color: #08A152; font-size: 20rpx; font-weight: 700; }
.meta-text { color: #A3A9B3; font-size: 21rpx; }
.state { display: flex; flex-direction: column; align-items: center; padding: 140rpx 40rpx; color: #767C85; }
.state-mark { display: flex; align-items: center; justify-content: center; width: 112rpx; height: 112rpx; margin-bottom: 24rpx; border-radius: 32rpx; background: #E7F9EF; color: #08A152; font-size: 44rpx; font-weight: 800; }
.state-title { color: #191B1F; font-size: 30rpx; font-weight: 700; }
.state-copy { margin-top: 10rpx; color: #A3A9B3; font-size: 24rpx; text-align: center; }
.state.error .state-title { color: #D92D20; }
.btn { margin-top: 26rpx; padding: 16rpx 44rpx; border-radius: 999rpx; background: #08A152; color: #fff; font-size: 26rpx; }
.more { margin: 18rpx 0 0; padding: 18rpx 0; border-radius: 999rpx; background: #fff; color: #08A152; font-size: 26rpx; font-weight: 700; }
</style>
