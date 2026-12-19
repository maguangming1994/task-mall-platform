<template>
  <view class="mine-page">
    <MineSkyHeader :title="pageTitle">
      <template #right>
        <view class="act-mode" role="button" :aria-label="modeSwitchLabel" @click="switchMode">
          <text>{{ modeSwitchLabel }}</text>
          <text class="act-mode-arrow">›</text>
        </view>
      </template>
    </MineSkyHeader>

    <view class="mine-body">
      <view class="mine-card">
        <view class="act-tabs">
          <view
            v-for="tab in tabs"
            :key="tab.value"
            :class="['act-tab', { on: activeTab === tab.value }]"
            role="button"
            :aria-label="tab.label"
            @click="switchTab(tab.value)"
          >{{ tab.label }}</view>
        </view>

        <view v-if="loading && !items.length" class="act-state">
          <text class="act-state-copy">加载中…</text>
        </view>

        <view v-else-if="error" class="act-state">
          <text class="mine-empty-title">加载失败</text>
          <text class="act-state-copy">{{ error }}</text>
          <button class="mine-btn-ghost act-retry" @click="reload">重新加载</button>
        </view>

        <view v-else-if="!items.length" class="mine-empty">
          <image class="mine-empty-illus act-illus" :src="emptyIllustration" mode="aspectFit" />
          <text class="mine-empty-title">{{ emptyTitle }}</text>
          <view class="act-empty-copy">
            <text class="act-empty-line">{{ emptyCopy[0] }}</text>
            <text class="act-empty-line">{{ emptyCopy[1] }}</text>
          </view>
          <button class="mine-btn-primary act-cta" @click="goEmptyAction">
            <text>{{ emptyAction.label }}</text>
            <text class="act-cta-arrow">›</text>
          </button>
        </view>

        <view v-else class="act-list">
          <view
            v-for="item in items"
            :key="itemKey(item)"
            class="act-row"
            hover-class="act-row-hover"
            :hover-stay-time="80"
            @click="openItem(item)"
          >
            <template v-if="activeTab === 'product'">
              <image v-if="productOf(item).cover" class="act-cover" :src="resolveApiAssetUrl(productOf(item).cover)" mode="aspectFill" />
              <view v-else class="act-cover act-cover-fallback"><image src="/static/community-ui/bag.svg" mode="aspectFit" style="width:54rpx;height:54rpx;vertical-align:middle;flex:none" /></view>
              <view class="act-main">
                <text class="act-title">{{ productOf(item).name }}</text>
                <text v-if="productOf(item).subtitle" class="act-sub">{{ productOf(item).subtitle }}</text>
                <view class="act-meta">
                  <text v-if="productOf(item).category" class="mine-pill">{{ productOf(item).category }}</text>
                  <text class="act-meta-text">{{ formatRelativeTime(productOf(item).published_at) }}</text>
                </view>
              </view>
            </template>
            <template v-else-if="activeTab === 'second_hand'">
              <image v-if="secondHandOf(item).cover" class="act-cover" :src="resolveApiAssetUrl(secondHandOf(item).cover)" mode="aspectFill" />
              <view v-else class="act-cover act-cover-fallback"><image src="/static/icons/cat-secondhand.svg" mode="aspectFit" style="width:54rpx;height:54rpx;vertical-align:middle;flex:none" /></view>
              <view class="act-main">
                <text class="act-title">{{ secondHandOf(item).title }}</text>
                <text class="act-price">¥{{ secondHandOf(item).price.toFixed(2) }}</text>
                <view class="act-meta">
                  <text class="mine-pill">闲置</text>
                  <text v-if="secondHandOf(item).status === 'sold'" class="act-meta-text">已售出</text>
                </view>
              </view>
            </template>
            <template v-else>
              <view class="act-main">
                <text class="act-title">{{ postOf(item).title }}</text>
                <text v-if="postOf(item).excerpt" class="act-sub">{{ postOf(item).excerpt }}</text>
                <view class="act-meta">
                  <text class="mine-pill">{{ postOf(item).category }}</text>
                  <text class="act-meta-text">{{ postOf(item).author }} · {{ formatRelativeTime(postOf(item).published_at) }}</text>
                </view>
              </view>
            </template>
            <text class="act-chevron">›</text>
          </view>
          <view class="act-foot">
            <button v-if="items.length < total" class="mine-btn-ghost act-more" :loading="loading" @click="loadPage(false)">加载更多</button>
            <text v-else class="act-foot-text">没有更多了</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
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

const pageTitle = computed(() => (mode.value === 'history' ? '浏览足迹' : '我的收藏'))
const modeSwitchLabel = computed(() => (mode.value === 'history' ? '收藏' : '足迹'))
// 分类 tab 仍按模块开关决定是否展示，与改版前一致
const tabs = computed<Array<{ value: ActivityTab; label: string }>>(() => {
  const list: Array<{ value: ActivityTab; label: string }> = []
  if (modules.isEnabled('module_mall')) list.push({ value: 'product', label: '商品' })
  if (modules.isEnabled('module_second_hand')) list.push({ value: 'second_hand', label: '闲置' })
  if (modules.isEnabled('module_community')) list.push({ value: 'post', label: '帖子' })
  return list
})

const emptyTitle = computed(() => {
  const label = activeTab.value === 'product' ? '商品' : activeTab.value === 'second_hand' ? '闲置' : '帖子'
  return mode.value === 'favorites' ? `还没有收藏${label}` : `还没有浏览${label}`
})
const emptyCopy = computed<[string, string]>(() => (mode.value === 'favorites'
  ? ['看到喜欢的内容点击收藏，', '就会出现在这里。']
  : ['打开商品、闲置或帖子详情后，', '会自动记录最近浏览。']))
const emptyIllustration = computed(() => {
  if (mode.value === 'history') return '/static/mine/empty-history.svg'
  if (activeTab.value === 'second_hand') return '/static/mine/gift.svg'
  if (activeTab.value === 'post') return '/static/mine/chat.svg'
  return '/static/mine/account/favorites.jpg'
})
const emptyAction = computed(() => {
  if (activeTab.value === 'second_hand') return { label: '去闲置集市', url: '/pages/second-hand/index' }
  if (activeTab.value === 'post') return { label: '去社区发现', url: '/pages/community/index' }
  return { label: '去商城逛逛', url: '/pages/products/index' }
})

onLoad(async (query?: Record<string, string | undefined>) => {
  mode.value = query?.mode === 'history' ? 'history' : 'favorites'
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

function switchMode() {
  mode.value = mode.value === 'favorites' ? 'history' : 'favorites'
  void loadPage(true)
}

function reload() { void loadPage(true) }

function goEmptyAction() {
  const { url } = emptyAction.value
  if (url === '/pages/community/index') {
    uni.reLaunch({ url })
    return
  }
  uni.navigateTo({ url })
}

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
/* 我的收藏 / 浏览足迹：蓝天头图 + 白卡分类胶囊 + 空状态插画，390 设计稿数值 ×2 = rpx。 */
.act-mode {
  display: inline-flex;
  align-items: center;
  gap: 4rpx;
  height: 52rpx;
  padding: 0 22rpx;
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(20, 30, 24, .12);
  color: #08a152;
  font-size: 22rpx;
  font-weight: 700;
}

.act-mode-arrow {
  font-size: 26rpx;
  font-weight: 300;
  line-height: 1;
}

.act-tabs {
  display: flex;
  align-items: center;
  gap: 10rpx;
  padding: 26rpx 28rpx 22rpx;
  border-bottom: 1rpx solid #f1f4f2;
}

.act-tab {
  display: flex;
  flex: 1;
  box-sizing: border-box;
  align-items: center;
  justify-content: center;
  min-width: 128rpx;
  height: 60rpx;
  padding: 0 8rpx;
  border-radius: 30rpx;
  color: #161d18;
  font-size: 26rpx;
  font-weight: 600;
  white-space: nowrap;
}

.act-tab.on {
  background: linear-gradient(135deg, #19cf78, #0aa957);
  box-shadow: 0 8rpx 20rpx rgba(11, 191, 99, .24);
  color: #fff;
  font-weight: 700;
}

.act-state {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 120rpx 48rpx;
  text-align: center;
}

.act-state-copy {
  margin-top: 12rpx;
  color: #7c8580;
  font-size: 24rpx;
  line-height: 1.7;
}

.act-retry {
  width: 300rpx;
  margin-top: 32rpx;
}

.act-illus {
  width: 100%;
  max-width: 570rpx;
  height: 420rpx;
  margin-top: 16rpx;
}

.act-empty-copy {
  display: flex;
  align-items: center;
  flex-direction: column;
  margin-top: 14rpx;
}

.act-empty-line {
  color: #606a64;
  font-size: 28rpx;
  line-height: 1.7;
}

.act-cta {
  gap: 10rpx;
  width: 420rpx;
  margin-top: 44rpx;
}

.act-cta-arrow {
  font-size: 28rpx;
  font-weight: 700;
  line-height: 1;
}

.act-list {
  padding: 8rpx 0 16rpx;
}

.act-row {
  display: flex;
  align-items: center;
  gap: 20rpx;
  padding: 24rpx 28rpx;
}

.act-row + .act-row {
  border-top: 1rpx solid #f1f4f2;
}

.act-row-hover {
  background: #f7faf8;
}

.act-cover {
  width: 140rpx;
  height: 140rpx;
  flex: none;
  overflow: hidden;
  border-radius: 20rpx;
  background: #eef3ef;
}

.act-cover-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  background: #e7f9ef;
  color: #08a152;
  font-size: 48rpx;
  font-weight: 800;
}

.act-main {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
}

.act-title {
  color: #161d18;
  font-size: 28rpx;
  font-weight: 700;
  line-height: 1.45;
}

.act-sub {
  display: -webkit-box;
  margin-top: 8rpx;
  overflow: hidden;
  color: #7c8580;
  font-size: 24rpx;
  line-height: 1.5;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.act-price {
  margin-top: 10rpx;
  color: #f2620a;
  font-size: 30rpx;
  font-weight: 800;
}

.act-meta {
  display: flex;
  align-items: center;
  gap: 12rpx;
  margin-top: auto;
  padding-top: 12rpx;
}

.act-meta-text {
  overflow: hidden;
  color: #a3a9b3;
  font-size: 21rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.act-chevron {
  flex: none;
  color: #c6ccc9;
  font-size: 34rpx;
  font-weight: 300;
  line-height: 1;
}

.act-foot {
  padding: 8rpx 28rpx 12rpx;
}

.act-more {
  height: 80rpx;
  line-height: 80rpx;
}

.act-foot-text {
  display: block;
  padding: 20rpx 0 8rpx;
  color: #aeb3bb;
  font-size: 22rpx;
  text-align: center;
}
.mine-empty .mine-empty-title { font-size: 40rpx; }
.mine-empty { padding-block: 86rpx; }
</style>
