<template>
  <view class="page">
    <CampusReviewHeader title="选择分享商品" fallback="/pages/index/index" />
    <view class="search-bar">
      <view class="search-input-wrap">
        <image src="/static/icons/market/search.png" mode="aspectFit" style="width:30rpx;height:30rpx;vertical-align:middle;flex:none" />
        <input
          v-model="keywordInput"
          class="search-input"
          placeholder="搜索商品"
          confirm-type="search"
          @input="onKeywordInput"
          @confirm="onSearch"
        />
        <text v-if="keywordInput" class="search-clear" @click="clearKeyword">×</text>
      </view>
      <text class="search-go" @click="onSearch">搜索</text>
    </view>

    <view v-if="loading && items.length === 0" class="state"><text class="state-text">加载中…</text></view>

    <view v-else-if="items.length === 0" class="picker-empty">
      <view class="ic"><image src="/static/community-ui/bag.svg" mode="aspectFit" style="width:88rpx;height:88rpx;vertical-align:middle;flex:none" /></view>
      <text>{{ keyword ? '没有找到相关商品' : '暂无在售商品' }}</text>
    </view>

    <view v-else class="list">
      <text class="results-heading">本校可分享商品</text>
      <view
        v-for="item in items"
        :key="item.id"
        :class="['picker-item', { selected: selectedId === item.id }]"
        @click="toggleSelect(item)"
      >
        <image v-if="item.cover_url" class="picker-cover" :src="coverUrl(item.cover_url)" mode="aspectFill" />
        <view v-else class="picker-cover picker-cover-placeholder"><image src="/static/community-ui/bag.svg" mode="aspectFit" style="width:48rpx;height:48rpx;vertical-align:middle;flex:none" /></view>
        <view class="picker-info">
          <text class="picker-name">{{ item.name }}</text>
          <text class="picker-store">{{ item.store_name || '门店商品' }}</text>
          <text class="picker-price">¥{{ formatYuan(item.price_amount) }}</text>
        </view>
        <view class="picker-check"><text v-if="selectedId === item.id">✓</text></view>
      </view>
      <view v-if="loading" class="list-tip"><text>加载中…</text></view>
      <view v-else-if="noMore" class="list-tip"><text>没有更多了</text></view>
    </view>

    <view class="picker-confirm">
      <view v-if="selected" class="confirm-selected">
        <text class="confirm-label">已选</text>
        <text class="confirm-name">{{ selected.name }}</text>
        <text class="confirm-price">¥{{ formatYuan(selected.price_amount) }}</text>
      </view>
      <view v-else class="confirm-selected confirm-selected-empty">
        <text>请选择要分享的商品</text>
      </view>
      <button class="confirm-btn" :disabled="!selected" @click="confirmSelection">{{ selected ? '确认分享 1 件商品' : '确认选择' }}</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import CampusReviewHeader from '@/components/CampusReviewHeader.vue'
import { computed, ref } from 'vue'
import { onLoad, onReachBottom } from '@dcloudio/uni-app'
import { listShareableProducts, type CommunityShareableProduct } from '@/api/community'
import { apiUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'
import { formatYuan } from '@/utils/communityPromotion'

const auth = useAuthStore()
const items = ref<CommunityShareableProduct[]>([])
const keyword = ref('')
const keywordInput = ref('')
const page = ref(1)
const pageSize = 20
const total = ref(0)
const loading = ref(false)
const selectedId = ref<string | null>(null)
let searchTimer: ReturnType<typeof setTimeout> | null = null

const selected = computed(() => items.value.find((i) => i.id === selectedId.value) ?? null)
const noMore = computed(() => items.value.length > 0 && items.value.length >= total.value)

function coverUrl(url: string | null) {
  if (!url) return ''
  if (/^(https?:|data:|blob:)/i.test(url) || url.startsWith('/api/') || url.startsWith('/static/')) return url
  return apiUrl(url.startsWith('/') ? url : `/${url}`)
}

let generation = 0
async function load(reset = false) {
  if (loading.value && !reset) return
  const id = ++generation
  if (reset) {
    page.value = 1
    items.value = []
  }
  loading.value = true
  try {
    const result = await listShareableProducts(auth.accessToken!, {
      keyword: keyword.value || undefined,
      page: page.value,
      page_size: pageSize,
    })
    if (id !== generation) return
    total.value = result.pagination.total
    items.value = reset ? result.items : [...items.value, ...result.items]
  } catch {
    if (id !== generation) return
    if (!reset) page.value -= 1
    uni.showToast({ title: '加载失败，请稍后重试', icon: 'none' })
  } finally {
    if (id === generation) loading.value = false
  }
}

function onKeywordInput() {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    keyword.value = keywordInput.value.trim()
    void load(true)
  }, 350)
}
function onSearch() {
  if (searchTimer) clearTimeout(searchTimer)
  keyword.value = keywordInput.value.trim()
  void load(true)
}
function clearKeyword() {
  if (searchTimer) clearTimeout(searchTimer)
  keywordInput.value = ''
  keyword.value = ''
  void load(true)
}
function toggleSelect(item: CommunityShareableProduct) {
  selectedId.value = selectedId.value === item.id ? null : item.id
}
function confirmSelection() {
  const picked = selected.value
  if (!picked) return
  const pages = getCurrentPages() as unknown as Array<{
    getOpenerEventChannel?: () => { emit: (name: string, data: unknown) => void }
  }>
  const current = pages[pages.length - 1]
  current?.getOpenerEventChannel?.().emit('select', picked)
  uni.navigateBack()
}

onLoad(() => {
  if (!auth.isAuthenticated) {
    redirectToLogin()
    return
  }
  void load(true)
})
onReachBottom(() => {
  if (loading.value || noMore.value) return
  page.value += 1
  void load()
})
</script>

<style scoped>
.page {
  min-height: 100vh;
  padding-bottom: 180rpx;
  background: #f4f6f4;
  color: #191b1f;
}
.search-bar {
  position: sticky;
  top: 0;
  z-index: 10;
  background: #fff;
  padding: 20rpx 28rpx;
  border-bottom: 1rpx solid #edefef;
}
.search-input-wrap {
  display: flex;
  align-items: center;
  gap: 12rpx;
  height: 72rpx;
  padding: 0 24rpx;
  background: #f4f6f4;
  border-radius: 36rpx;
}
.search-ic {
  font-size: 28rpx;
  color: #aeb3bb;
}
.search-input {
  flex: 1;
  font-size: 28rpx;
  color: #191b1f;
}
.search-clear {
  width: 40rpx;
  height: 40rpx;
  line-height: 36rpx;
  text-align: center;
  color: #aeb3bb;
  font-size: 32rpx;
}
.list {
  padding: 0 0 24rpx;
}
.picker-item {
  display: flex;
  gap: 24rpx;
  align-items: center;
  margin: 20rpx 28rpx;
  padding: 24rpx;
  border-radius: 40rpx;
  background: #fff;
  position: relative;
}
.picker-item.selected {
  box-shadow: inset 0 0 0 4rpx #0bbf63;
  background: #f2fbf6;
}
.picker-cover {
  width: 128rpx;
  height: 128rpx;
  border-radius: 20rpx;
  background: #eef0ee;
  flex: none;
}
.picker-cover-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 52rpx;
  background: linear-gradient(135deg, #ffe4cc, #ffd0a8);
}
.picker-info {
  flex: 1;
  min-width: 0;
}
.picker-name {
  display: block;
  font-size: 28rpx;
  font-weight: 700;
  line-height: 1.35;
  color: #191b1f;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}
.picker-store {
  display: block;
  font-size: 22rpx;
  color: #767c85;
  margin-top: 8rpx;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.picker-price {
  display: block;
  font-size: 32rpx;
  font-weight: 800;
  color: #f2620a;
  margin-top: 10rpx;
}
.picker-check {
  width: 48rpx;
  height: 48rpx;
  border-radius: 50%;
  border: 3rpx solid #d7dbd8;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 28rpx;
  flex: none;
}
.picker-item.selected .picker-check {
  background: #0bbf63;
  border-color: #0bbf63;
}
.state {
  padding: 120rpx 0;
  text-align: center;
}
.state-text {
  font-size: 26rpx;
  color: #aeb3bb;
}
.picker-empty {
  text-align: center;
  padding: 160rpx 40rpx;
  color: #aeb3bb;
  font-size: 26rpx;
}
.picker-empty .ic {
  font-size: 80rpx;
  margin-bottom: 24rpx;
  opacity: 0.5;
}
.list-tip {
  text-align: center;
  padding: 24rpx;
  font-size: 24rpx;
  color: #aeb3bb;
}
.picker-confirm {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  padding: 20rpx 28rpx 28rpx;
  background: #fff;
  border-top: 1rpx solid #edefef;
}
.confirm-selected {
  display: flex;
  align-items: baseline;
  gap: 12rpx;
  margin-bottom: 16rpx;
  min-width: 0;
}
.confirm-selected-empty {
  font-size: 24rpx;
  color: #aeb3bb;
}
.confirm-label {
  font-size: 22rpx;
  color: #767c85;
}
.confirm-name {
  flex: 1;
  font-size: 26rpx;
  color: #191b1f;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.confirm-price {
  font-size: 28rpx;
  font-weight: 700;
  color: #f2620a;
}
.confirm-btn {
  width: 100%;
  height: 88rpx;
  line-height: 88rpx;
  margin: 0;
  padding: 0;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #12d978, #08a152);
  color: #fff;
  font-size: 30rpx;
  font-weight: 700;
  border: 0;
}
.confirm-btn::after {
  border: 0;
}
.confirm-btn[disabled] {
  opacity: 0.5;
}
</style>
<style scoped>
.page{background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 240rpx no-repeat;box-sizing:border-box;padding-bottom:calc(240rpx + env(safe-area-inset-bottom))}
.page .search-bar{display:flex;align-items:center;gap:16rpx;background:#ffffffed;margin:0 20rpx;border-radius:44rpx;padding:10rpx 16rpx}
.search-input-wrap{flex:1;min-width:0}
.search-go{padding:14rpx 28rpx;font-size:26rpx;background:linear-gradient(105deg,#00bc69,#009c55);border-radius:50rpx;color:#fff}

.page .list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:22rpx;padding:28rpx 22rpx}
.page .picker-item{position:relative;display:block;overflow:hidden;margin:0;padding:0;border-radius:26rpx;background:white;border:3rpx solid transparent;box-sizing:border-box;box-shadow:0 5rpx 16rpx #154a2c09}
.page .picker-item.selected{border-color:#00b765;background:#f5fffa}
.page .picker-cover{width:100%;height:262rpx;border-radius:0;margin:0}
.page .picker-info{padding:18rpx;margin:0}
.page .picker-check{position:absolute;bottom:18rpx;right:16rpx;margin:0}
.page .picker-price{color:#ed641f;font-size:30rpx}
.page .list-tip{grid-column:1/-1}
.page .confirm-btn:not([disabled]){background:linear-gradient(105deg,#00bc69,#009c55);border-radius:50rpx;color:#fff}

.results-heading{grid-column:1/-1;border-left:6rpx solid #00b86a;padding-left:14rpx;font-size:30rpx;font-weight:700;margin:22rpx 4rpx 4rpx}
.page .search-bar{margin:0 28rpx}
</style>