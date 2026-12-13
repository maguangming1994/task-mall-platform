<template>
  <view class="settings-page circle-theme">
    <view class="hero">
      <view class="hero-deco" />
      <text class="hero-kicker">CIRCLE · 圈子设置</text>
      <text class="hero-title">{{ form.name || '未命名圈子' }}</text>
      <text class="hero-sub">修改后立即对圈成员生效；入圈口令变更后已用次数会重置。</text>
    </view>

    <view v-if="loading" class="card">
      <view class="tm-skeleton skel-line" />
      <view class="tm-skeleton skel-line" />
    </view>

    <template v-else>
      <view class="card">
        <view class="card-head">
          <text class="card-label">基础信息</text>
        </view>
        <view class="field">
          <text class="field-label">圈子名称</text>
          <input v-model="form.name" class="field-input" maxlength="60" placeholder="请输入圈子名称" />
        </view>
        <view class="field">
          <text class="field-label">圈子简介</text>
          <textarea v-model="form.description" class="field-textarea" maxlength="1000" placeholder="介绍一下圈子，方便新成员了解" />
        </view>
        <view class="field">
          <text class="field-label">分类</text>
          <picker :range="categoryLabels" :value="categoryIndex" @change="changeCategory">
            <view class="field-picker">{{ categoryLabels[categoryIndex] }}</view>
          </picker>
        </view>
        <view class="field">
          <text class="field-label">封面图</text>
          <view class="cover-row">
            <image v-if="coverPreview" class="cover-preview" :src="coverPreview" mode="aspectFill" />
            <view v-else class="cover-placeholder">暂无封面</view>
            <view class="cover-actions">
              <button class="cover-btn" :loading="uploadingCover" @click="pickCover">选择图片</button>
              <text v-if="coverPreview" class="cover-remove" @click="clearCover">移除</text>
            </view>
          </view>
          <text class="field-hint">支持 JPG、PNG、WebP，10MB 以内</text>
        </view>
      </view>

      <view v-if="isCodeCircle" class="card">
        <view class="card-head">
          <text class="card-label">入圈口令</text>
          <button class="reset-btn" @click="regenerateCode">生成新口令</button>
        </view>
        <view class="field">
          <text class="field-label">当前口令</text>
          <input v-model="form.join_code" class="field-input code" maxlength="32" placeholder="6-32 位字母或数字" />
        </view>
        <view class="field">
          <text class="field-label">有效期</text>
          <picker mode="date" :value="form.code_expires_at" @change="changeExpiry">
            <view class="field-picker">{{ form.code_expires_at || '长期有效' }}</view>
          </picker>
          <text v-if="form.code_expires_at" class="field-hint" @click="form.code_expires_at = ''">清除有效期</text>
        </view>
        <view class="field">
          <text class="field-label">使用上限</text>
          <input v-model="form.code_max_uses" class="field-input" type="number" placeholder="留空表示不限次数" />
        </view>
        <text class="code-hint">当前口令已使用 {{ codeUsedCount }} 次；修改口令后重新计数。</text>
      </view>

      <button class="save-btn" :loading="saving" @click="save">保存设置</button>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { getCircleManage, updateCircleSettings } from '@/api/circles'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const auth = useAuthStore()
const circleStore = useCircleStore()

const categories = [
  { value: 'general', label: '综合' },
  { value: 'study', label: '学习' },
  { value: 'sports', label: '运动' },
  { value: 'music', label: '音乐' },
  { value: 'tech', label: '科技' },
  { value: 'life', label: '生活' },
]
const categoryLabels = categories.map((item) => item.label)

const loading = ref(true)
const saving = ref(false)
const uploadingCover = ref(false)
const coverPreview = ref('')
const coverFileId = ref('')
const coverCleared = ref(false)
const codeUsedCount = ref(0)
const form = ref({
  name: '',
  description: '',
  category: 'general',
  join_code: '',
  code_expires_at: '',
  code_max_uses: '',
})

const isCodeCircle = computed(() => circleStore.circle?.access_mode === 'code')
const categoryIndex = computed(() => {
  const index = categories.findIndex((item) => item.value === form.value.category)
  return index >= 0 ? index : 0
})

onLoad(() => {
  if (!ensureCircleEntry()) return
  if (!circleStore.isOwner) {
    uni.showToast({ title: '仅圈主可以修改圈子设置', icon: 'none' })
    setTimeout(() => uni.navigateBack(), 600)
    return
  }
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  try {
    const manage = await getCircleManage(circle.id, { member_page: 1, member_page_size: 1 }, auth.accessToken || null)
    form.value = {
      name: manage.circle.name,
      description: manage.circle.description ?? '',
      category: manage.circle.category || 'general',
      join_code: manage.code.join_code ?? '',
      code_expires_at: manage.code.expires_at?.slice(0, 10) ?? '',
      code_max_uses: manage.code.max_uses === null ? '' : String(manage.code.max_uses),
    }
    coverPreview.value = manage.circle.cover_url ?? ''
    coverFileId.value = ''
    coverCleared.value = false
    codeUsedCount.value = manage.code.used_count
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子设置加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function changeCategory(event: { detail: { value: number | string } }) {
  form.value.category = categories[Number(event.detail.value)]?.value ?? 'general'
}

function changeExpiry(event: { detail: { value: string } }) {
  form.value.code_expires_at = event.detail.value
}

function regenerateCode() {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  let code = ''
  for (let index = 0; index < 8; index += 1) code += alphabet[Math.floor(Math.random() * alphabet.length)]
  form.value.join_code = code
  uni.showToast({ title: '已生成新口令，保存后生效', icon: 'none' })
}

async function pickCover() {
  if (!auth.accessToken || uploadingCover.value) return
  uploadingCover.value = true
  try {
    const result = await chooseAndUploadPrivateImage(auth.accessToken, 'circle_cover')
    coverFileId.value = result.fileId
    coverPreview.value = result.previewUrl
    coverCleared.value = false
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '封面上传失败', icon: 'none' })
  } finally {
    uploadingCover.value = false
  }
}

function clearCover() {
  coverFileId.value = ''
  coverPreview.value = ''
  coverCleared.value = true
}

async function save() {
  const circle = circleStore.circle
  if (!circle || saving.value) return
  if (!form.value.name.trim()) {
    uni.showToast({ title: '请填写圈子名称', icon: 'none' })
    return
  }
  const maxUses = form.value.code_max_uses.trim()
  saving.value = true
  try {
    const result = await updateCircleSettings(auth.accessToken || '', circle.id, {
      name: form.value.name.trim(),
      description: form.value.description.trim() || null,
      category: form.value.category,
      ...(coverFileId.value ? { cover_file_id: coverFileId.value } : coverCleared.value ? { cover_url: null } : {}),
      ...(isCodeCircle.value
        ? {
            join_code: form.value.join_code.trim() || null,
            code_expires_at: form.value.code_expires_at ? `${form.value.code_expires_at} 23:59:59` : null,
            code_max_uses: maxUses ? Number(maxUses) : null,
          }
        : {}),
    })
    circleStore.enter({
      ...circle,
      name: result.circle.name,
      cover_url: result.circle.cover_url,
      category: result.circle.category,
    })
    uni.showToast({ title: '设置已保存', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 600)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败，请稍后重试', icon: 'none' })
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.settings-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { position: relative; overflow: hidden; padding: 30rpx 30rpx 32rpx; border-radius: 34rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 58%, #4fca8f); color: #fff; box-shadow: 0 20rpx 44rpx rgba(11, 122, 77, .2); }
.hero-deco { position: absolute; top: -66rpx; right: -44rpx; width: 184rpx; height: 184rpx; border-radius: 50%; background: rgba(255, 255, 255, .13); }
.hero-kicker { position: relative; z-index: 1; display: inline-flex; height: 34rpx; padding: 0 14rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .08em; }
.hero-title { position: relative; z-index: 1; display: block; margin-top: 14rpx; font-size: 38rpx; font-weight: 800; }
.hero-sub { position: relative; z-index: 1; display: block; margin-top: 8rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; line-height: 1.6; }

.card { margin-top: 18rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.card-label { color: var(--tm-theme-ink); font-size: 24rpx; font-weight: 800; }
.field { margin-top: 20rpx; }
.field-label { display: block; margin-bottom: 10rpx; color: var(--tm-theme-ink-2); font-size: 21rpx; font-weight: 600; }
.field-input { height: 80rpx; padding: 0 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink); font-size: 24rpx; }
.field-input.code { letter-spacing: .12em; text-transform: uppercase; }
.cover-row { display: flex; align-items: center; gap: 20rpx; }
.cover-preview, .cover-placeholder { width: 168rpx; height: 112rpx; flex: none; overflow: hidden; border-radius: 18rpx; background: var(--tm-theme-soft); }
.cover-placeholder { display: flex; align-items: center; justify-content: center; color: var(--tm-theme-ink-3); font-size: 19rpx; }
.cover-actions { display: flex; flex-direction: column; gap: 12rpx; }
.cover-btn { height: 58rpx; margin: 0; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 14rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 20rpx; line-height: 56rpx; }
.cover-remove { color: #c23b3b; font-size: 20rpx; }
.field-textarea { width: 100%; min-height: 160rpx; padding: 18rpx 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink); font-size: 23rpx; line-height: 1.6; box-sizing: border-box; }
.field-picker { height: 80rpx; padding: 0 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink-2); font-size: 24rpx; line-height: 80rpx; }
.field-hint { display: inline-block; margin-top: 10rpx; color: var(--tm-theme-brand); font-size: 19rpx; }
.reset-btn { height: 52rpx; margin: 0; padding: 0 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 12rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 19rpx; line-height: 50rpx; }
.code-hint { display: block; margin-top: 16rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; line-height: 1.5; }
.save-btn { height: 88rpx; margin-top: 28rpx; border-radius: 22rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 28rpx; font-weight: 700; line-height: 88rpx; }
.skel-line { height: 40rpx; margin-top: 18rpx; border-radius: 12rpx; }
</style>
