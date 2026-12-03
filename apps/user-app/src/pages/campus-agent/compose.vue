<template>
  <view class="page">
    <view class="field">
      <text class="label">分类</text>
      <picker :value="catIndex" :range="cats" @change="onCatChange">
        <view class="picker">{{ cats[catIndex] }}</view>
      </picker>
    </view>
    <view class="field">
      <text class="label">标题</text>
      <input v-model="title" placeholder="不超过 140 字" maxlength="140" />
    </view>
    <view class="field">
      <text class="label">内容</text>
      <textarea v-model="content" placeholder="分享你的经验或提出问题，所有校区代理都能看到" maxlength="5000" />
    </view>
    <view class="field">
      <text class="label">配图（最多 9 张）</text>
      <view class="images">
        <view v-for="(img, index) in images" :key="img.fileId" class="image-item">
          <image :src="img.previewUrl" mode="aspectFill" class="thumb" />
          <text class="remove" @tap="removeImage(index)">×</text>
        </view>
        <view v-if="images.length < 9" class="image-add" @tap="addImage">＋</view>
      </view>
      <text v-if="uploading" class="hint">图片上传中…</text>
    </view>
    <button :loading="submitting" :disabled="!canSubmit" @tap="submit">发布</button>
    <view v-if="error" class="err">{{ error }}</view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { createCampusAgentPost } from '@/api/campusAgent'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const CATS = [
  { code: 'notice', label: '公告' },
  { code: 'experience', label: '经验分享' },
  { code: 'question', label: '求助' },
]

const cats = CATS.map(c => c.label)
const catIndex = ref(0)
const title = ref('')
const content = ref('')
const images = ref<{ fileId: string; previewUrl: string }[]>([])
const uploading = ref(false)
const submitting = ref(false)
const error = ref('')

const canSubmit = computed(() => title.value.trim() && content.value.trim() && !uploading.value)

function onCatChange(e: { detail: { value: string | number } }) {
  catIndex.value = Number(e.detail.value)
}

async function addImage() {
  if (!auth.accessToken) {
    error.value = '请先登录'
    return
  }
  uploading.value = true
  error.value = ''
  try {
    const result = await chooseAndUploadPrivateImage(auth.accessToken, 'campus_agent_post')
    images.value.push(result)
  } catch (e) {
    const message = e instanceof Error ? e.message : (e as { errMsg?: string })?.errMsg ?? ''
    if (message && !/cancel/i.test(message)) {
      error.value = message
    }
  } finally {
    uploading.value = false
  }
}

function removeImage(index: number) {
  images.value.splice(index, 1)
}

async function submit() {
  if (!canSubmit.value || submitting.value) return
  if (!auth.accessToken) {
    error.value = '请先登录'
    return
  }
  submitting.value = true
  error.value = ''
  try {
    await createCampusAgentPost(auth.accessToken, {
      title: title.value.trim(),
      content: content.value.trim(),
      category_code: CATS[catIndex.value].code,
      images: images.value.map((item) => item.fileId),
    })
    uni.showToast({ title: '已发布', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 600)
  } catch (e) {
    error.value = e instanceof Error ? e.message : '发布失败'
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.page { padding: 24rpx; }
.field { background: #fff; border-radius: 16rpx; padding: 20rpx 24rpx; margin-bottom: 16rpx; }
.label { display: block; font-size: 24rpx; color: #8a92a6; margin-bottom: 8rpx; }
.picker { font-size: 30rpx; color: #1a1e28; }
input, textarea { width: 100%; font-size: 30rpx; color: #1a1e28; }
textarea { min-height: 240rpx; }
.images { display: flex; flex-wrap: wrap; gap: 12rpx; }
.image-item { position: relative; width: 160rpx; height: 160rpx; border-radius: 12rpx; overflow: hidden; }
.thumb { width: 160rpx; height: 160rpx; }
.remove { position: absolute; top: 4rpx; right: 4rpx; width: 36rpx; height: 36rpx; line-height: 32rpx; text-align: center; border-radius: 50%; background: rgba(0,0,0,.55); color: #fff; font-size: 28rpx; }
.image-add { width: 160rpx; height: 160rpx; border: 1rpx dashed #c8cede; border-radius: 12rpx; display: flex; align-items: center; justify-content: center; color: #8a92a6; font-size: 44rpx; }
.hint { font-size: 24rpx; color: #8a92a6; margin-top: 8rpx; }
.err { color: #c0392b; font-size: 26rpx; margin-top: 16rpx; }
</style>
