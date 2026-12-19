<template>
  <view class="page">
    <view v-if="campus" class="campus-bar"><text>当前校区</text><text class="campus-name">{{ campus.campus_name }}</text></view>
    <view class="intro">平台精选商品资料，导入后价格与库存由门店自行维护。</view>
    <view class="toolbar">
      <input v-model="keyword" class="search" placeholder="搜索云商品名称" confirm-type="search" @confirm="reload" />
      <text class="search-btn" @tap="reload">搜索</text>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="items.length === 0" class="empty">暂无已发布的云商品，请稍后再来看看。</view>
    <view v-else class="list">
      <view v-for="item in items" :key="item.id" class="card">
        <image v-if="item.cover_url" class="cover" :src="item.cover_url" mode="aspectFill" />
        <view v-else class="cover placeholder">云</view>
        <view class="card-main">
          <view class="title-row">
            <text class="name">{{ item.name }}</text>
            <text v-if="item.imported_product_id" class="badge">已导入</text>
          </view>
          <text v-if="item.subtitle" class="subtitle">{{ item.subtitle }}</text>
          <text class="meta">{{ item.category || '未分类' }} · {{ activeSkus(item).length }} 个规格 · 建议 {{ priceRange(item) }}</text>
          <view class="ops">
            <button v-if="item.imported_product_id" class="mini" @tap="editImported(item)">编辑已导入商品</button>
            <button v-else class="mini primary" @tap="importItem(item)">导入到我的店铺</button>
          </view>
        </view>
      </view>
    </view>

    <view v-if="hasMore" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import {
  importManagerCloudProduct,
  listManagerCloudProducts,
  type CloudProductItem,
  type StoreCampus,
} from '@/api/stores'
import { getSelectedStoreCampus, requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const campus = ref<StoreCampus | null>(null)
const items = ref<CloudProductItem[]>([])
const loading = ref(false)
const importingId = ref('')
const keyword = ref('')
const page = ref(1)
const hasMore = ref(false)

const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const activeSkus = (item: CloudProductItem) => item.skus.filter((sku) => sku.status === 'active')

const priceRange = (item: CloudProductItem) => {
  const prices = activeSkus(item).map((sku) => sku.suggested_cash_amount).filter((price) => price > 0)
  if (prices.length === 0) return '—'
  const min = Math.min(...prices)
  const max = Math.max(...prices)
  return min === max ? money(min) : `${money(min)}~${money(max)}`
}

const load = async (reset = true) => {
  if (!session) return
  if (reset) { page.value = 1 }
  loading.value = items.value.length === 0
  try {
    const result = await listManagerCloudProducts(session.token, { keyword: keyword.value.trim(), page: page.value, page_size: 20 })
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}
const reload = () => { void load(true) }
const loadMore = () => { page.value += 1; void load(false) }
const editImported = (item: CloudProductItem) => {
  if (!item.imported_product_id) return
  uni.navigateTo({ url: `/pages-store/product-edit?id=${item.imported_product_id}` })
}

const importItem = (item: CloudProductItem) => {
  if (!session || importingId.value) return
  uni.showModal({
    title: '导入云商品',
    content: `将“${item.name}”复制到当前门店，导入后价格与库存由你自行维护。`,
    confirmText: '导入',
    success: async (result) => {
      if (!result.confirm) return
      importingId.value = item.id
      uni.showLoading({ title: '导入中' })
      try {
        const product = await importManagerCloudProduct(session.token, item.id, campus.value?.campus_id)
        uni.hideLoading()
        toast('导入成功，请完善价格与库存')
        setTimeout(() => {
          uni.navigateTo({ url: `/pages-store/product-edit?id=${product.id}` })
        }, 600)
      } catch (error) {
        uni.hideLoading()
        toast(error instanceof Error ? error.message : '导入失败')
      } finally {
        importingId.value = ''
      }
    },
  })
}

onShow(() => {
  if (session) campus.value = getSelectedStoreCampus(session.storeId)
  void load(true)
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.campus-bar { display: flex; gap: 12rpx; margin-bottom: 16rpx; padding: 0 4rpx; font-size: 22rpx; color: #6b7280; }
.campus-name { color: #078653; font-weight: 600; }
.intro { font-size: 22rpx; color: #9ca3af; padding: 0 4rpx 16rpx; line-height: 1.5; }
.toolbar { display: flex; align-items: center; gap: 16rpx; }
.search { flex: 1; background: #fff; border-radius: 999rpx; padding: 18rpx 28rpx; font-size: 26rpx; }
.search-btn { font-size: 26rpx; color: #078653; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { margin-top: 16rpx; }
.card { display: flex; gap: 20rpx; background: #fff; border-radius: 20rpx; padding: 20rpx; margin-bottom: 16rpx; }
.cover { width: 150rpx; height: 150rpx; border-radius: 16rpx; background: #e5f8ec; flex-shrink: 0; }
.cover.placeholder { display: flex; align-items: center; justify-content: center; color: #078653; font-size: 40rpx; font-weight: 700; }
.card-main { flex: 1; min-width: 0; }
.title-row { display: flex; align-items: center; justify-content: space-between; gap: 12rpx; }
.name { font-size: 28rpx; font-weight: 600; color: #111827; }
.badge { font-size: 20rpx; padding: 4rpx 12rpx; border-radius: 999rpx; background: #ecfdf5; color: #059669; flex-shrink: 0; }
.subtitle { display: block; margin-top: 8rpx; font-size: 22rpx; color: #6b7280; }
.meta { display: block; margin-top: 10rpx; font-size: 22rpx; color: #9ca3af; }
.ops { display: flex; gap: 12rpx; margin-top: 16rpx; }
.mini { margin: 0; font-size: 22rpx; height: 56rpx; line-height: 56rpx; padding: 0 24rpx; border-radius: 999rpx; background: #f3f4f6; color: #374151; }
.mini.primary { background: #078653; color: #fff; }
.more { text-align: center; color: #078653; font-size: 24rpx; padding: 20rpx; }
</style>
