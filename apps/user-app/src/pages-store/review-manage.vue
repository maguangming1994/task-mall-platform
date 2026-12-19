<template>
  <view class="page">
    <view class="summary">
      <text class="score">{{ summary.rating_avg.toFixed(1) }}</text>
      <view class="summary-main">
        <text class="stars">{{ stars(Math.round(summary.rating_avg)) }}</text>
        <text class="count">{{ summary.rating_count }} 条评价</text>
      </view>
      <view class="filters">
        <text v-for="option in ratingOptions" :key="option.label" class="filter" :class="{ active: rating === option.value }" @tap="changeRating(option.value)">{{ option.label }}</text>
      </view>
    </view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="reviews.length === 0" class="empty">暂无评价。</view>
    <view v-else class="list">
      <view v-for="review in reviews" :key="review.id" class="review">
        <view class="review-top">
          <text class="review-user">{{ review.nickname }}</text>
          <text class="review-time">{{ dateText(review.created_at) }}</text>
        </view>
        <text v-if="review.order_no" class="order-no">订单 {{ review.order_no }}</text>
        <text class="review-stars">{{ stars(review.rating) }}</text>
        <text v-if="review.content" class="review-content">{{ review.content }}</text>
        <view v-if="review.images.length" class="images">
          <image v-for="(image, index) in review.images" :key="image + index" class="image" :src="image" mode="aspectFill" @tap="preview(review.images, index)" />
        </view>
        <view v-if="review.reply_content" class="reply">
          <text class="reply-label">门店回复</text>
          <text class="reply-text">{{ review.reply_content }}</text>
        </view>
        <button v-if="canManage" class="reply-btn" :loading="replyingId === review.id" :disabled="replyingId !== ''" @tap="reply(review)">
          {{ review.reply_content ? '修改回复' : '回复评价' }}
        </button>
      </view>
    </view>
    <view v-if="hasMore && !loading" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { listManagerReviews, replyManagerReview, type StoreReview } from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const canManage = Boolean(session?.canManage)
const reviews = ref<StoreReview[]>([])
const summary = ref({ rating_avg: 0, rating_count: 0 })
const rating = ref<number | undefined>(undefined)
const loading = ref(true)
const page = ref(1)
const hasMore = ref(false)
const replyingId = ref('')
const ratingOptions: Array<{ label: string; value: number | undefined }> = [
  { label: '全部', value: undefined },
  { label: '5 星', value: 5 },
  { label: '4 星', value: 4 },
  { label: '3 星', value: 3 },
  { label: '2 星', value: 2 },
  { label: '1 星', value: 1 },
]
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const stars = (value: number) => '★★★★★'.slice(0, value) + '☆☆☆☆☆'.slice(0, 5 - value)
const dateText = (value: string | null) => (value ? value.slice(0, 10) : '')
const preview = (images: string[], index: number) => uni.previewImage({ urls: images, current: images[index] })

const load = async (reset = true) => {
  if (!session) return
  if (reset) { page.value = 1; reviews.value = [] }
  loading.value = true
  try {
    const result = await listManagerReviews(session.token, { rating: rating.value, page: page.value, page_size: 20 })
    reviews.value = reset ? result.items : [...reviews.value, ...result.items]
    summary.value = result.summary
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '评价加载失败')
  } finally {
    loading.value = false
  }
}
const loadMore = () => { page.value += 1; void load(false) }
const changeRating = (value: number | undefined) => { rating.value = value; void load(true) }

const reply = async (review: StoreReview) => {
  if (!session || replyingId.value) return
  const modal = await uni.showModal({
    title: '回复评价',
    editable: true,
    placeholderText: '请输入回复内容（500 字内）',
    content: review.reply_content || '',
    confirmText: '保存回复',
  }).catch(() => null)
  if (!modal?.confirm) return
  const content = String(modal.content || '').trim()
  if (content === '') return toast('请输入回复内容')
  replyingId.value = review.id
  try {
    await replyManagerReview(session.token, review.id, content)
    toast('回复已保存')
    await load(true)
  } catch (error) {
    toast(error instanceof Error ? error.message : '回复失败')
  } finally {
    replyingId.value = ''
  }
}

onShow(() => { void load(true) })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: #f4f6f4; padding-bottom: 60rpx; }
.summary { display: flex; align-items: center; gap: 20rpx; padding: 28rpx 24rpx; background: #fff; }
.score { font-size: 64rpx; font-weight: 800; color: #f2620a; }
.summary-main { flex: 1; }
.stars { display: block; color: #f2620a; font-size: 26rpx; letter-spacing: 2rpx; }
.count { display: block; margin-top: 6rpx; font-size: 22rpx; color: #9ca3af; }
.filters { display: flex; flex-wrap: wrap; gap: 10rpx; width: 320rpx; justify-content: flex-end; }
.filter { font-size: 20rpx; color: #767c85; background: #f2f4f3; padding: 6rpx 16rpx; border-radius: 999rpx; }
.filter.active { color: #08a152; background: #e7f9ef; }
.empty { padding: 120rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { margin-top: 16rpx; }
.review { background: #fff; padding: 24rpx; margin-bottom: 16rpx; }
.review-top { display: flex; justify-content: space-between; align-items: center; }
.review-user { font-size: 26rpx; font-weight: 600; color: #191b1f; }
.review-time { font-size: 21rpx; color: #9ca3af; }
.order-no { display: block; margin-top: 6rpx; font-size: 20rpx; color: #9ca3af; }
.review-stars { display: block; margin-top: 8rpx; color: #f2620a; font-size: 24rpx; letter-spacing: 2rpx; }
.review-content { display: block; margin-top: 10rpx; font-size: 25rpx; color: #4b5563; line-height: 1.7; }
.images { display: flex; gap: 12rpx; margin-top: 14rpx; flex-wrap: wrap; }
.image { width: 180rpx; height: 180rpx; border-radius: 12rpx; background: #f2f4f3; }
.reply { margin-top: 14rpx; padding: 16rpx; background: #f6fbf8; border-radius: 12rpx; }
.reply-label { font-size: 21rpx; color: #08a152; font-weight: 700; }
.reply-text { display: block; margin-top: 4rpx; font-size: 23rpx; color: #4b5563; line-height: 1.6; }
.reply-btn { margin-top: 16rpx; height: 64rpx; border-radius: 14rpx; background: #fff; border: 1rpx solid #08a152; color: #08a152; font-size: 24rpx; line-height: 62rpx; }
.reply-btn::after { border: 0; }
.reply-btn[disabled] { color: #9ca3af; border-color: #e5e7eb; }
.more { text-align: center; color: #08a152; font-size: 24rpx; padding: 24rpx; }
</style>
