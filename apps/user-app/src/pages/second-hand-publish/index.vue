<template>
  <view class="sh-page sh-publish">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 260rpx;" />
      <view class="sh-skeleton-bar" style="height: 320rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view class="sh-nav" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">{{ editingId ? '编辑闲置' : '发布闲置' }}</text>
      </view>

      <view class="sh-sheet">
        <view class="pb-block">
          <view class="pb-label">宝贝照片<text class="pb-hint">（选填，首张为封面，最多9张）</text></view>
          <view class="pb-upload-grid">
            <view v-for="(img, idx) in images" :key="img.fileId" class="pb-img">
              <MarketPhoto :src="img.url" />
              <view class="pb-img-del" @click="removeImage(idx)">×</view>
            </view>
            <view v-if="images.length < 9" class="pb-add" @click="addImage">
              <image class="pb-camera" src="/static/icons/market/camera.png" />
              <text class="pb-add-text">{{ uploading ? '上传中…' : '添加照片' }}</text>
              <text class="pb-add-count">{{ images.length }}/9</text>
            </view>
          </view>
        </view>

        <view class="pb-row">
          <view class="pb-label">宝贝标题<text class="pb-star">*</text></view>
          <view class="pb-input-box">
            <input v-model="form.title" class="pb-input" placeholder="品牌型号、成色和亮点" placeholder-class="pb-ph" maxlength="80" />
            <text class="pb-count">{{ form.title.length }}/80</text>
          </view>
        </view>

        <view class="pb-block">
          <view class="pb-label">描述<text class="pb-star">*</text></view>
          <view class="pb-textarea-box">
            <textarea v-model="form.description" class="pb-textarea" placeholder="购买渠道、使用时长、配件及转手原因" placeholder-class="pb-ph" maxlength="2000" />
          </view>
        </view>

        <view class="pb-row">
          <view class="pb-label">分类<text class="pb-star">*</text></view>
          <picker class="pb-picker" :range="categoryNames" :value="form.category_index" @change="onCategoryChange">
            <view class="pb-select">
              <text :class="form.category_id ? 'pb-select-value' : 'pb-ph'">{{ form.category_id ? categoryNames[form.category_index] : '请选择分类' }}</text>
              <image class="pb-select-arrow" src="/static/icons/market/chevron-right.png" />
            </view>
          </picker>
        </view>

        <view class="pb-row pb-row--top">
          <view class="pb-label">成色<text class="pb-star">*</text></view>
          <view class="pb-chips">
            <view v-for="(label, key) in conditions" :key="key" :class="['pb-chip', { 'is-active': form.condition === key }]" @click="setCondition(key)">{{ label }}</view>
          </view>
        </view>

        <view class="pb-row">
          <view class="pb-label">价格<text class="pb-star">*</text></view>
          <view class="pb-input-box">
            <text class="pb-yen">¥</text>
            <input v-model="form.price" class="pb-input pb-price-input" type="digit" placeholder="0.00" placeholder-class="pb-price-ph" />
          </view>
        </view>

        <view class="pb-row pb-row--top">
          <view class="pb-label">交易方式<text class="pb-star">*</text></view>
          <view class="pb-chips">
            <view :class="['pb-chip', { 'is-active': form.trade_type === 'meetup' }]" @click="form.trade_type = 'meetup'">校内面交</view>
            <view :class="['pb-chip', { 'is-active': form.trade_type === 'mail' }]" @click="form.trade_type = 'mail'">邮寄</view>
            <view :class="['pb-chip', { 'is-active': form.trade_type === 'both' }]" @click="form.trade_type = 'both'">均可</view>
          </view>
        </view>

        <view v-if="form.trade_type !== 'meetup'" class="pb-row">
          <view class="pb-label">邮寄运费</view>
          <view class="pb-input-box">
            <text class="pb-yen">¥</text>
            <input v-model="form.shipping_fee" class="pb-input pb-price-input" type="digit" placeholder="0.00，0 为包邮" placeholder-class="pb-price-ph" />
          </view>
        </view>

        <view class="pb-row">
          <view class="pb-label">交易地点<text class="pb-star">*</text></view>
          <view class="pb-input-box">
            <input v-model="form.location" class="pb-input" placeholder="如3号宿舍楼下" placeholder-class="pb-ph" maxlength="120" />
          </view>
        </view>

        <view class="sh-tip pb-tip">
          <image class="sh-tip-icon" src="/static/icons/market/shield-check.png" />
          <text class="sh-tip-text">审核通过后上架，平台托管支付，确认收货后结算。</text>
        </view>

        <view v-if="loadError" class="pb-load-error">
          <text>{{ loadError }}</text>
          <view class="pb-retry" @click="loadEditingItem">重试</view>
        </view>

        <button class="pb-submit" :class="{ 'is-ready': canSubmit }" :loading="submitting" :disabled="!canSubmit" @click="submit">{{ editingId ? '保存修改' : '确认发布' }}</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onLoad } from '@dcloudio/uni-app'
import { computed, reactive, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useMarketNav } from '@/utils/useMarketNav'
import {
  createSecondHandItem, updateSecondHandItem, getSecondHandItem,
  listSecondHandCategories, type SecondHandCategory, type SecondHandCondition,
} from '@/api/second-hand'
import { resolveApiAssetUrl } from '@/api/http'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))

const auth = useAuthStore()
const { navStyle } = useMarketNav()
const submitting = ref(false)
const uploading = ref(false)
const editingId = ref('')
const loadError = ref('')
const images = ref<{ fileId: string; url: string }[]>([])
const categories = ref<SecondHandCategory[]>([])
const conditions: Record<string, string> = { new: '全新', like_new: '几乎全新', very_good: '轻微使用', good: '正常使用', fair: '明显使用' }

const form = reactive<{
  title: string
  description: string
  price: string
  shipping_fee: string
  condition: SecondHandCondition
  category_id: string
  category_index: number
  trade_type: 'meetup' | 'mail' | 'both'
  location: string
}>({
  title: '',
  description: '',
  price: '',
  shipping_fee: '',
  condition: 'like_new',
  category_id: '',
  category_index: 0,
  trade_type: 'meetup',
  location: '',
})

const categoryNames = computed(() => categories.value.map(c => c.name))
const canSubmit = computed(() => {
  const priceText = form.price.trim()
  return !uploading.value && !submitting.value && form.title.trim().length >= 2
    && form.description.trim().length > 0
    && (categories.value.length === 0 || Boolean(form.category_id))
    && Boolean(form.condition)
    && priceText.length > 0 && Number(priceText) >= 0 && !Number.isNaN(Number(priceText))
    && Boolean(form.trade_type)
    && form.location.trim().length > 0
})

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand/index' }) })
}

onLoad((q) => {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  editingId.value = typeof q?.id === 'string' ? q.id : ''
  void init()
})

async function init() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await loadCategories()
  if (editingId.value) loadEditingItem()
}

async function loadEditingItem() {
  if (!auth.accessToken || !editingId.value) return
  loadError.value = ''
  try {
    const item = await getSecondHandItem(auth.accessToken, editingId.value)
    form.title = item.title
    form.description = item.description || ''
    form.price = String(item.price)
    form.shipping_fee = item.shipping_fee ? String(item.shipping_fee) : ''
    form.condition = item.condition
    form.trade_type = item.trade_type
    form.location = item.location || ''
    form.category_id = item.category?.id || ''
    form.category_index = Math.max(0, categories.value.findIndex(c => c.id === item.category?.id))
    const ids = [...(item.cover ? [item.cover] : []), ...(item.images || [])].filter((v, i, arr) => v && arr.indexOf(v) === i)
    images.value = ids.map(id => ({ fileId: id, url: resolveApiAssetUrl((id === item.cover && item.cover_url) || item.photo_urls?.[id] || id) }))
  } catch {
    loadError.value = '宝贝信息加载失败'
  }
}

async function loadCategories() {
  if (!auth.accessToken) return
  try {
    const res = await listSecondHandCategories(auth.accessToken)
    categories.value = res.items
    if (!editingId.value && !form.category_id && categories.value.length) {
      const preferred = categories.value.find(c => c.name === '数码电子') || categories.value[0]
      form.category_id = preferred.id
      form.category_index = Math.max(0, categories.value.findIndex(c => c.id === preferred.id))
    }
  } catch { /* ignore */ }
}

function onCategoryChange(e: any) {
  form.category_index = Number(e.detail.value)
  form.category_id = categories.value[form.category_index]?.id || ''
}

async function addImage() {
  if (!auth.accessToken || uploading.value || submitting.value || images.value.length >= 9) return
  uploading.value = true
  try {
    uni.showLoading({ title: '上传中' })
    const res = await chooseAndUploadPrivateImage(auth.accessToken, 'second_hand')
    images.value.push({ fileId: res.fileId, url: res.previewUrl })
  } catch (e: any) {
    uni.showToast({ title: e.message || '上传失败', icon: 'none' })
  } finally {
    uploading.value = false
    uni.hideLoading()
  }
}

function removeImage(idx: number) {
  if (!submitting.value) images.value.splice(idx, 1)
}

function setCondition(key: string) {
  form.condition = key as SecondHandCondition
}

async function submit() {
  if (!auth.accessToken || !canSubmit.value) return
  submitting.value = true
  try {
    const cover = images.value[0]?.fileId || ''
    const payload = {
      title: form.title,
      description: form.description || undefined,
      price: Number(form.price),
      shipping_fee: Number(form.shipping_fee || 0),
      condition: form.condition,
      category_id: form.category_id || undefined,
      cover: cover || null,
      images: images.value.map(i => i.fileId),
      trade_type: form.trade_type,
      location: form.location || undefined,
    }
    if (editingId.value) {
      await updateSecondHandItem(auth.accessToken, editingId.value, payload)
      uni.showToast({ title: '保存成功', icon: 'success' })
    } else {
      await createSecondHandItem(auth.accessToken, payload, `sh-pub-${Date.now()}`)
      uni.showToast({ title: '发布成功', icon: 'success' })
    }
    setTimeout(() => uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand/index' }) }), 800)
  } catch (e: any) {
    uni.showToast({ title: e.message || (editingId.value ? '保存失败' : '发布失败'), icon: 'none' })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
