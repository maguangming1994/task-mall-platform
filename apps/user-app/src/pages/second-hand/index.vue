<template>
  <view class="sh-page sh-market">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 68rpx; border-radius: 34rpx;" />
      <view class="sh-skeleton-bar" style="height: 260rpx;" />
      <view class="sh-skeleton-bar" style="height: 260rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view class="sh-nav" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">闲置市场</text>
      </view>

      <view class="sh-sheet">
        <view class="mk-search" @click.stop="focusSearch">
          <image class="mk-search-icon" src="/static/icons/market/search.png" />
          <input v-model="keyword" confirm-type="search" placeholder="搜索闲置物品" placeholder-class="mk-search-ph" :focus="searchFocused" @blur="searchFocused = false" @confirm="load" />
        </view>

        <scroll-view class="mk-cat-scroll" scroll-x :show-scrollbar="false">
          <view class="mk-cats">
            <view :class="['mk-chip', { 'is-active': !categoryId }]" @click="selectCategory('')">全部</view>
            <view v-for="c in categories" :key="c.id" :class="['mk-chip', { 'is-active': categoryId === c.id }]" @click="selectCategory(c.id)">{{ c.name }}</view>
          </view>
        </scroll-view>

        <view class="mk-sort">
          <text class="mk-sort-label">排序:</text>
          <view :class="['mk-sort-chip', { 'is-active': sort === 'latest' }]" @click="setSort('latest')">最新</view>
          <view :class="['mk-sort-chip', { 'is-active': sort === 'price_asc' }]" @click="setSort('price_asc')">价格↑</view>
          <view :class="['mk-sort-chip', { 'is-active': sort === 'price_desc' }]" @click="setSort('price_desc')">价格↓</view>
        </view>

        <view class="sh-tip mk-tip">
          <image class="sh-tip-icon" src="/static/icons/market/shield-check.png" />
          <text class="sh-tip-text">平台私信沟通，面交请选择校内人多场所。</text>
        </view>

        <view v-if="loading" class="mk-list">
          <view v-for="i in 3" :key="i" class="mk-card">
            <view class="mk-cover tm-skeleton" />
            <view class="mk-main">
              <view class="tm-skeleton" style="height: 32rpx; width: 70%; border-radius: 8rpx;" />
              <view class="tm-skeleton" style="height: 36rpx; width: 40%; border-radius: 8rpx; margin-top: 18rpx;" />
              <view class="tm-skeleton" style="height: 28rpx; width: 55%; border-radius: 8rpx; margin-top: 18rpx;" />
            </view>
          </view>
        </view>
        <view v-else-if="items.length" class="mk-list">
          <view v-for="item in items" :key="item.id" class="mk-card" @click="openDetail(item.id)">
            <view class="mk-cover"><MarketPhoto :src="item.cover_url || item.cover" /></view>
            <view class="mk-main">
              <view class="mk-head">
                <text class="mk-title">{{ item.title }}</text>
                <view class="mk-fav" @click.stop="toggleFavorite(item)">
                  <image class="mk-fav-icon" :src="item.favorited_by_me ? '/static/icons/market/heart-filled.png' : '/static/icons/market/heart.png'" />
                </view>
              </view>
              <text class="mk-price">¥{{ item.price }}</text>
              <text class="mk-cond">{{ item.condition_label }}</text>
              <view class="mk-loc">
                <image class="mk-loc-icon" src="/static/icons/market/pin.png" />
                <text class="mk-loc-text">{{ item.location || item.campus_name || '校内' }}</text>
              </view>
            </view>
          </view>
        </view>
        <view v-else class="sh-empty">
          <text class="sh-empty-title">{{ strictCampus ? '本校暂无闲置' : '暂无闲置物品' }}</text>
          <text v-if="strictCampus" class="sh-empty-sub">发布你的闲置，让本校同学看到</text>
          <text v-if="strictCampus" class="sh-empty-note">严格校区模式：仅展示本校同学的闲置</text>
          <button v-if="strictCampus" class="sh-empty-btn" @click="goPublish">发布闲置</button>
        </view>

        <view class="mk-fab" @click="goPublish">
          <view class="mk-fab-plus" />
          <text>发布</text>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { listSecondHandCategories, listSecondHandItems, type SecondHandCategory, type SecondHandItem } from '@/api/second-hand'
import { useMarketNav } from '@/utils/useMarketNav'
import { favoriteSecondHandItem, unfavoriteSecondHandItem } from '@/api/activity'
import { resolveApiAssetUrl } from '@/api/http'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useCampusProfileStore } from '@/stores/campusProfile'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))
const campusProfile = useCampusProfileStore()
const strictCampus = computed(() => campusProfile.isStrict)

const auth = useAuthStore()
const { navStyle } = useMarketNav()
const items = ref<SecondHandItem[]>([])
const categories = ref<SecondHandCategory[]>([])
const loading = ref(false)
const keyword = ref('')
const searchFocused = ref(false)

function focusSearch() {
  searchFocused.value = true
}
const categoryId = ref('')
const sort = ref<'latest' | 'price_asc' | 'price_desc'>('latest')

function resolveCover(id: string) {
  return resolveApiAssetUrl(id)
}

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/index/index' }) })
}

async function load() {
  loading.value = items.value.length === 0
  try {
    const res = await listSecondHandItems(auth.accessToken || undefined, { keyword: keyword.value, category_id: categoryId.value || undefined, sort: sort.value })
    items.value = res.items
  } catch (e) {
    uni.showToast({ title: '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function loadCategories() {
  try {
    const res = await listSecondHandCategories(auth.accessToken || undefined)
    categories.value = res.items
  } catch { /* ignore */ }
}

function selectCategory(id: string) {
  categoryId.value = id
  load()
}

function setSort(s: 'latest' | 'price_asc' | 'price_desc') {
  sort.value = s
  load()
}

async function toggleFavorite(item: SecondHandItem) {
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages/second-hand/index')
    return
  }
  const next = !item.favorited_by_me
  item.favorited_by_me = next
  item.favorite_count = Math.max(0, (item.favorite_count || 0) + (next ? 1 : -1))
  try {
    const result = next
      ? await favoriteSecondHandItem(auth.accessToken, item.id)
      : await unfavoriteSecondHandItem(auth.accessToken, item.id)
    item.favorited_by_me = result.favorited
    item.favorite_count = result.favorite_count
  } catch (error) {
    item.favorited_by_me = !next
    item.favorite_count = Math.max(0, (item.favorite_count || 0) + (next ? -1 : 1))
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请稍后重试', icon: 'none' })
  }
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/second-hand-detail/index?id=${id}` })
}

function goPublish() {
  if (!auth.isAuthenticated) {
    uni.showModal({
      title: '登录后发布闲置',
      content: '登录后可以发布闲置、管理订单和进行售后。',
      confirmText: '去登录',
      cancelText: '取消',
      success: (result) => { if (result.confirm) uni.navigateTo({ url: '/pages/login/index' }) },
    })
    return
  }
  uni.navigateTo({ url: '/pages/second-hand-publish/index' })
}

onShow(handleShow)

async function handleShow() {
  void campusProfile.ensure()
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  loadCategories()
  load()
}
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
