<template>
  <view class="page">
    <view class="section">
      <text class="section-title">门店主页装修</text>
      <text class="section-tip">按顺序展示在门店主页顶部，最多 10 个区块。</text>
      <view class="add-row">
        <button class="add" @tap="addSection('banner')">＋ 图片横幅</button>
        <button class="add" @tap="addSection('notice')">＋ 文字公告</button>
      </view>
    </view>

    <view v-if="loading" class="hint">加载中…</view>
    <view v-else-if="sections.length === 0" class="hint">还没有装修区块，先添加一个横幅或公告吧。</view>
    <view v-for="(section, index) in sections" v-else :key="index" class="block">
      <view class="block-top">
        <text class="block-type">{{ section.type === 'banner' ? '图片横幅' : '文字公告' }}</text>
        <view class="block-ops">
          <text class="op" :class="{ disabled: index === 0 }" @tap="move(index, -1)">上移</text>
          <text class="op" :class="{ disabled: index === sections.length - 1 }" @tap="move(index, 1)">下移</text>
          <text class="op danger" @tap="remove(index)">删除</text>
        </view>
      </view>
      <view class="field"><text class="label">标题</text><input v-model="section.title" class="input" maxlength="60" :placeholder="section.type === 'banner' ? '选填，图片下方标题' : '公告标题'" /></view>
      <view v-if="section.type === 'banner'" class="field">
        <text class="label">图片</text>
        <view class="image-picker" @tap="chooseBanner(index)">
          <image v-if="section.image_url" class="preview" :src="section.image_url" mode="aspectFill" />
          <text v-else class="placeholder">点击上传</text>
        </view>
      </view>
      <view class="field"><text class="label">启用</text><switch :checked="section.enabled" color="#08a152" @change="toggleEnabled(section, $event)" /></view>
    </view>

    <button v-if="sections.length" class="save" :loading="saving" :disabled="saving" @tap="save">保存装修</button>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { getManagerHomeSections, saveManagerHomeSections, uploadStoreImage, type StoreHomeSection } from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const sections = ref<StoreHomeSection[]>([])
const loading = ref(true)
const saving = ref(false)
const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async () => {
  if (!session) return
  loading.value = true
  try {
    sections.value = (await getManagerHomeSections(session.token)).sections
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}

const addSection = (type: 'banner' | 'notice') => {
  if (sections.value.length >= 10) return toast('最多 10 个区块')
  sections.value = [...sections.value, { type, title: '', image_url: null, link_url: null, enabled: true }]
}

const toggleEnabled = (section: StoreHomeSection, event: Event) => {
  section.enabled = Boolean((event as unknown as { detail?: { value?: boolean } }).detail?.value)
}

const remove = (index: number) => {
  sections.value = sections.value.filter((_, current) => current !== index)
}

const move = (index: number, offset: number) => {
  const target = index + offset
  if (target < 0 || target >= sections.value.length) return
  const next = [...sections.value]
  ;[next[index], next[target]] = [next[target], next[index]]
  sections.value = next
}

const chooseBanner = (index: number) => {
  if (!session) return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: async (result) => {
      uni.showLoading({ title: '上传中' })
      try {
        const uploaded = await uploadStoreImage(session.token, result.tempFilePaths[0])
        sections.value = sections.value.map((section, current) => current === index ? { ...section, image_url: uploaded.url } : section)
      } catch (error) {
        toast(error instanceof Error ? error.message : '上传失败')
      } finally {
        uni.hideLoading()
      }
    },
  })
}

const save = async () => {
  if (!session || saving.value) return
  if (sections.value.some((section) => section.type === 'banner' && !section.image_url)) {
    return toast('请为横幅上传图片')
  }
  saving.value = true
  try {
    const result = await saveManagerHomeSections(session.token, sections.value)
    sections.value = result.sections
    toast('已保存')
  } catch (error) {
    toast(error instanceof Error ? error.message : '保存失败')
  } finally {
    saving.value = false
  }
}

onShow(() => { void load() })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.section { padding: 24rpx; margin-bottom: 18rpx; border-radius: 20rpx; background: #fff; }
.section-title { display: block; color: #111827; font-size: 28rpx; font-weight: 700; }
.section-tip { display: block; margin-top: 8rpx; color: #9ca3af; font-size: 21rpx; }
.add-row { display: flex; gap: 16rpx; margin-top: 18rpx; }
.add { flex: 1; margin: 0; border-radius: 14rpx; background: #e7f9ef; color: #08a152; font-size: 24rpx; }
.add::after { border: 0; }
.hint { padding: 60rpx 0; color: #9ca3af; font-size: 24rpx; text-align: center; }
.block { padding: 22rpx; margin-bottom: 16rpx; border-radius: 20rpx; background: #fff; }
.block-top { display: flex; align-items: center; justify-content: space-between; }
.block-type { color: #111827; font-size: 26rpx; font-weight: 600; }
.block-ops { display: flex; gap: 20rpx; }
.op { color: #2563eb; font-size: 22rpx; }
.op.danger { color: #dc2626; }
.op.disabled { color: #cbd5e1; }
.field { display: flex; align-items: center; gap: 16rpx; padding: 14rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.label { width: 120rpx; color: #4b5563; font-size: 23rpx; }
.input { flex: 1; font-size: 24rpx; }
.image-picker { width: 220rpx; height: 120rpx; border-radius: 12rpx; background: #f2f4f3; overflow: hidden; display: flex; align-items: center; justify-content: center; }
.preview { width: 100%; height: 100%; }
.placeholder { color: #9ca3af; font-size: 22rpx; }
.save { margin-top: 8rpx; border-radius: 16rpx; background: #08a152; color: #fff; font-size: 27rpx; }
.save::after { border: 0; }
</style>
