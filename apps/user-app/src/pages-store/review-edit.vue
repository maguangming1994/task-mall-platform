<template>
  <view class="page">
    <view class="card">
      <text class="label">商品评分</text>
      <view class="stars">
        <text v-for="value in 5" :key="value" class="star" :class="{ active: value <= rating }" @tap="rating = value">★</text>
      </view>
      <text class="rating-text">{{ ratingText }}</text>
    </view>

    <view class="card">
      <textarea v-model="content" class="content" maxlength="1000" placeholder="说说商品口味、包装和配送体验吧（选填）" />
      <view class="images">
        <view v-for="(image, index) in images" :key="image + index" class="image-wrap">
          <image class="image" :src="image" mode="aspectFill" />
          <text class="remove" @tap="removeImage(index)">×</text>
        </view>
        <view v-if="images.length < 6" class="upload" @tap="chooseImages">＋<text class="upload-text">上传图片</text></view>
      </view>
    </view>

    <view class="card anonymous">
      <view class="anonymous-main">
        <text class="anonymous-title">匿名评价</text>
        <text class="anonymous-tip">开启后不展示昵称和头像</text>
      </view>
      <switch :checked="isAnonymous" color="#08a152" @change="onAnonymousChange" />
    </view>

    <button class="submit" :disabled="submitting" :loading="submitting" @tap="submit">发布评价</button>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { createStoreReview, uploadStoreReviewImage } from '@/api/stores'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const storeId = ref('')
const orderItemId = ref('')
const rating = ref(5)
const content = ref('')
const images = ref<string[]>([])
const isAnonymous = ref(false)
const submitting = ref(false)
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const ratingText = computed(() => ['请选择评分', '非常差', '较差', '一般', '满意', '非常满意'][rating.value] ?? '')

const chooseImages = () => {
  uni.chooseImage({
    count: 6 - images.value.length,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: async (result) => {
      if (!auth.accessToken) return
      const paths = result.tempFilePaths as string[]
      uni.showLoading({ title: '上传中' })
      try {
        for (const path of paths) {
          const uploaded = await uploadStoreReviewImage(auth.accessToken, path)
          images.value = [...images.value, uploaded.url]
        }
      } catch (error) {
        toast(error instanceof Error ? error.message : '图片上传失败')
      } finally {
        uni.hideLoading()
      }
    },
  })
}
const removeImage = (index: number) => { images.value = images.value.filter((_, current) => current !== index) }
const onAnonymousChange = (event: Event) => {
  isAnonymous.value = (event as unknown as { detail: { value: boolean } }).detail.value
}

const submit = async () => {
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!rating.value) return toast('请选择评分')
  if (!storeId.value || !orderItemId.value) return toast('评价信息缺失')
  submitting.value = true
  try {
    await createStoreReview(auth.accessToken, {
      store_id: storeId.value,
      order_item_id: orderItemId.value,
      rating: rating.value,
      content: content.value.trim() || undefined,
      images: images.value,
      is_anonymous: isAnonymous.value,
    })
    toast('评价已发布')
    setTimeout(() => uni.navigateBack(), 500)
  } catch (error) {
    toast(error instanceof Error ? error.message : '评价发布失败')
  } finally {
    submitting.value = false
  }
}

onLoad((query) => {
  storeId.value = String(query?.store_id || '')
  orderItemId.value = String(query?.order_item_id || '')
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: #f4f6f4; padding: 20rpx 24rpx 80rpx; box-sizing: border-box; }
.card { background: #fff; border-radius: 20rpx; padding: 24rpx; margin-bottom: 16rpx; }
.label { font-size: 26rpx; font-weight: 700; color: #191b1f; }
.stars { display: flex; gap: 14rpx; margin-top: 14rpx; }
.star { font-size: 56rpx; color: #d1d5db; }
.star.active { color: #f2620a; }
.rating-text { display: block; margin-top: 8rpx; font-size: 22rpx; color: #9ca3af; }
.content { width: 100%; height: 180rpx; font-size: 25rpx; color: #374151; }
.images { display: flex; flex-wrap: wrap; gap: 14rpx; margin-top: 12rpx; }
.image-wrap { position: relative; width: 160rpx; height: 160rpx; }
.image { width: 160rpx; height: 160rpx; border-radius: 12rpx; background: #f2f4f3; }
.remove { position: absolute; top: -8rpx; right: -8rpx; width: 36rpx; height: 36rpx; line-height: 32rpx; text-align: center; border-radius: 50%; background: rgba(17, 24, 39, 0.7); color: #fff; font-size: 26rpx; }
.upload { width: 160rpx; height: 160rpx; border-radius: 12rpx; border: 2rpx dashed #d1d5db; color: #9ca3af; font-size: 40rpx; display: flex; flex-direction: column; align-items: center; justify-content: center; box-sizing: border-box; }
.upload-text { margin-top: 4rpx; font-size: 20rpx; }
.anonymous { display: flex; align-items: center; }
.anonymous-main { flex: 1; }
.anonymous-title { font-size: 26rpx; font-weight: 600; color: #191b1f; }
.anonymous-tip { display: block; margin-top: 4rpx; font-size: 21rpx; color: #9ca3af; }
.submit { margin-top: 32rpx; height: 88rpx; border: 0; border-radius: 999rpx; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 30rpx; font-weight: 700; line-height: 88rpx; }
.submit[disabled] { opacity: 0.5; }
</style>
