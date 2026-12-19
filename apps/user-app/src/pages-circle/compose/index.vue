<template>
  <view :style="circleSafeArea" class="cu compose">
    <view class="hero-clip">
      <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
      <view class="cu-hero-fade hero-fade" />
    </view>
    <view class="cu-body compose-body">
      <view class="cu-nav">
        <view class="cu-pill" @click="goBack">
          <text>‹</text>
          <text>发动态</text>
        </view>
      </view>
      <view class="cu-head">
        <text class="cu-title">{{ circleName || '圈子' }}</text>
      </view>

      <view class="form-card">
        <view class="field-label">标题 <text class="req">*</text></view>
        <view class="field-box">
          <textarea
            v-model="title"
            class="field-textarea"
            :maxlength="50"
            placeholder="请输入动态标题（如：我的学习心得分享）"
            placeholder-class="field-ph"
            auto-height
          />
          <text class="counter">{{ count(title) }}/50</text>
        </view>

        <view class="field-label">学习心得 <text class="req">*</text></view>
        <view class="field-box tall">
          <textarea
            v-model="content"
            class="field-textarea tall"
            :maxlength="1000"
            placeholder="分享你的学习方法、复习进度、备考经验、感悟或困惑吧！（不少于 10 个字）"
            placeholder-class="field-ph"
          />
          <text class="counter">{{ count(content) }}/1000</text>
        </view>

        <view class="field-label">添加照片 <text class="optional">（可选，最多 9 张）</text></view>
        <view class="photo-grid">
          <view v-for="image in images" :key="image.fileId" class="photo-item">
            <image class="photo-img" :src="image.previewUrl" mode="aspectFill" />
            <text class="photo-remove" @click="removeImage(image.fileId)">×</text>
          </view>
          <view v-if="images.length < 9" class="photo-add" @click="addImage">
            <text class="photo-plus">＋</text>
            <text class="photo-add-text">{{ uploading ? '上传中…' : '添加照片' }}</text>
          </view>
        </view>

        <view class="field-label">选择话题 <text class="req">*</text></view>
        <view class="topic-row">
          <text
            v-for="item in topics"
            :key="item.code"
            class="topic-chip"
            :class="{ on: categoryCode === item.code }"
            @click="categoryCode = item.code"
          >#{{ item.label }}</text>
        </view>
      </view>
    </view>

    <view class="submit-bar">
      <view class="cu-btn submit-btn" :class="{ disabled: submitting }" @click="submit">
        {{ submitting ? '发布中…' : '发布动态' }}
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { createCommunityPost, type CommunityCategory } from '@/api/community'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { navigateToLogin } from '@/utils/authRedirect'
import { unicodeLength } from '@/utils/textInput'

const auth = useAuthStore()
const circleStore = useCircleStore()

const title = ref('')
const content = ref('')
const categoryCode = ref<CommunityCategory['code']>('experience')
const images = ref<Array<{ fileId: string; previewUrl: string }>>([])
const uploading = ref(false)
const submitting = ref(false)
const circleName = ref('')

const topics: Array<{ code: CommunityCategory['code']; label: string }> = [
  { code: 'experience', label: '经验分享' },
  { code: 'guide', label: '资料攻略' },
  { code: 'question', label: '互助问答' },
  { code: 'showcase', label: '成果展示' },
]

onLoad((query) => {
  circleStore.hydrate()
  circleName.value = typeof query?.circle_name === 'string' ? decodeURIComponent(query.circle_name) : (circleStore.circle?.name ?? '')
})

function count(value: string) {
  return unicodeLength(value)
}

async function addImage() {
  if (uploading.value) return
  if (!auth.accessToken) {
    navigateToLogin('/pages-circle/compose/index')
    return
  }
  uploading.value = true
  try {
    const uploaded = await chooseAndUploadPrivateImage(auth.accessToken, 'community')
    images.value.push(uploaded)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '图片上传失败', icon: 'none' })
  } finally {
    uploading.value = false
  }
}

function removeImage(fileId: string) {
  images.value = images.value.filter((item) => item.fileId !== fileId)
}

function goBack() {
  uni.navigateBack()
}

async function submit() {
  if (submitting.value) return
  const trimmedTitle = title.value.trim()
  const trimmedContent = content.value.trim()
  if (!trimmedTitle) return uni.showToast({ title: '请填写动态标题', icon: 'none' })
  if (unicodeLength(trimmedContent) < 10) return uni.showToast({ title: '学习心得不少于 10 个字', icon: 'none' })
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-circle/compose/index')
    return
  }
  const circle = circleStore.circle
  submitting.value = true
  try {
    const post = await createCommunityPost(auth.accessToken, {
      title: trimmedTitle,
      content: trimmedContent,
      category_code: categoryCode.value,
      topic_id: null,
      circle_id: circle?.id ?? null,
      circle_ids: circle ? [circle.id] : undefined,
      location_name: null,
      visibility: 'public',
      location_latitude: null,
      location_longitude: null,
      image_file_ids: images.value.map((item) => item.fileId),
      video_file_id: null,
      external_video_url: null,
      product_public_id: null,
    })
    uni.showToast({ title: post.status === 'published' ? '发布成功' : '已提交审核', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 600)
  } catch (error) {
    uni.showModal({
      title: '发布未成功',
      content: error instanceof Error ? error.message : '请稍后重试',
      showCancel: false,
      confirmText: '我知道了',
    })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
@import "../circle-ui.css";

.compose { padding-bottom: calc(180rpx + env(safe-area-inset-bottom)); }
.hero-clip { position: absolute; top: 0; right: 0; left: 0; z-index: 0; height: 276rpx; overflow: hidden; }
.hero-clip .cu-hero { position: absolute; }
.hero-fade { bottom: 0; height: 60rpx; }
.compose-body { position: relative; z-index: 1; }

.form-card {
  margin-top: 26rpx;
  padding: 32rpx 30rpx 36rpx;
  border-radius: 36rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.field-label { display: flex; align-items: center; color: #0d1b3e; font-size: 32rpx; font-weight: 800; }
.field-label:not(:first-child) { margin-top: 30rpx; }
.req { margin-left: 6rpx; color: #f0453f; font-size: 28rpx; }
.optional { color: #8b99b0; font-size: 23rpx; font-weight: 400; }
.field-box {
  position: relative;
  margin-top: 16rpx;
  padding: 22rpx 24rpx 40rpx;
  border: 2rpx solid #e8eefb;
  border-radius: 22rpx;
  background: #fafcff;
}
.field-textarea { width: 100%; min-height: 66rpx; color: #16233b; font-size: 27rpx; line-height: 1.55; }
.field-textarea.tall { height: 240rpx; }
.field-ph { color: #9aa8c0; }
.counter { position: absolute; right: 22rpx; bottom: 14rpx; color: #9aa8c0; font-size: 22rpx; }

.photo-grid { display: flex; flex-wrap: wrap; gap: 16rpx; margin-top: 16rpx; }
.photo-item { position: relative; width: 132rpx; height: 132rpx; }
.photo-img { width: 100%; height: 100%; border-radius: 18rpx; }
.photo-remove {
  position: absolute; top: -8rpx; right: -8rpx; width: 34rpx; height: 34rpx;
  border-radius: 50%; background: rgba(13, 27, 62, .6); color: #fff; font-size: 22rpx; line-height: 34rpx; text-align: center;
}
.photo-add {
  display: flex; width: 132rpx; height: 132rpx; align-items: center; justify-content: center; flex-direction: column;
  gap: 4rpx; border: 2rpx dashed #c9d6ee; border-radius: 18rpx; background: #fafcff;
}
.photo-plus { color: #7f92b3; font-size: 40rpx; line-height: 1; }
.photo-add-text { color: #8b99b0; font-size: 21rpx; }

.topic-row { display: flex; flex-wrap: wrap; gap: 14rpx; margin-top: 16rpx; }
.topic-chip {
  display: inline-flex; height: 60rpx; padding: 0 22rpx; align-items: center;
  border-radius: 999rpx; background: #f2f6fd; color: #5b6a83; font-size: 24rpx;
}
.topic-chip.on { background: #e6eeff; color: #0b5bff; font-weight: 700; }

.submit-bar {
  position: fixed; z-index: 940; right: 0; bottom: 0; left: 0;
  padding: 16rpx 30rpx calc(16rpx + env(safe-area-inset-bottom));
  background: rgba(255, 255, 255, .96);
  box-shadow: 0 -8rpx 24rpx rgba(38, 78, 150, .06);
}
.submit-btn { height: 88rpx; font-size: 31rpx; }
.submit-btn.disabled { opacity: .7; }
@media screen and (min-width: 768px) { .submit-bar { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); } }
</style>
