<template>
  <view class="zy-root">
    <ZyMiniHeader title="AI 实验室" />

    <view class="zy-content">
      <!-- Hero -->
      <view class="zy-create-hero">
        <text class="zy-create-hero__title">让文案，长成视频</text>
        <text class="zy-create-hero__sub">选模板、填文案，一键生成你的短视频</text>
      </view>

      <!-- 模板选择 -->
      <view class="zy-section-title"><text>选择模板</text><text class="zy-section-title__sub">{{ templates.length }} 套</text></view>
      <scroll-view scroll-x class="zy-template-scroll" show-scrollbar="false">
        <view
          v-for="(tpl, idx) in templates"
          :key="tpl.id"
          class="zy-template-card"
          :class="{ 'zy-template-card--on': selectedIndex === idx }"
          @tap="selectTemplate(idx)"
        >
          <image v-if="tpl.cover_url" class="zy-template-card__img" :src="resolveUrl(tpl.cover_url)" mode="aspectFill" />
          <view v-else class="zy-template-card__img zy-template-card__ph">AI</view>
          <view class="zy-template-card__name">{{ tpl.name }}</view>
          <view v-if="selectedIndex === idx" class="zy-template-card__check">✓</view>
        </view>
      </scroll-view>

      <view class="zy-card">
        <!-- 文案 -->
        <text class="zy-label">视频文案</text>
        <textarea
          v-model="form.topic"
          class="zy-textarea"
          :maxlength="maxPromptChars"
          placeholder="描述你想生成的视频内容，例如：校园秋天的午后，阳光穿过梧桐叶"
          auto-height
        />
        <text class="zy-tip">{{ form.topic.length }} / {{ maxPromptChars }} · 越具体，成片越贴合你的想法</text>

        <!-- 首帧图 -->
        <text class="zy-label">首帧图</text>
        <view class="zy-frame-row">
          <input v-model="form.imageUrl" class="zy-input zy-frame-input" maxlength="2000" placeholder="粘贴图片 URL，或点右侧从相册选择" />
          <view class="zy-frame-btn" :class="{ 'is-loading': uploadingImage }" @tap="chooseFrame">
            <text>{{ uploadingImage ? '上传中' : '相册' }}</text>
          </view>
        </view>
        <text class="zy-tip">万相按首帧图比例出片；竖版视频请用 9:16 图片。</text>

        <!-- 清晰度 / 时长 -->
        <view class="zy-grid-2">
          <view>
            <text class="zy-label">清晰度</text>
            <picker :range="resolutionOptions" :value="resolutionIndex" @change="(e: any) => resolutionIndex = Number(e.detail.value)">
              <view class="zy-picker">{{ resolutionOptions[resolutionIndex] }}</view>
            </picker>
          </view>
          <view>
            <text class="zy-label">时长</text>
            <picker :range="durationLabels" :value="durationIndex" @change="(e: any) => durationIndex = Number(e.detail.value)">
              <view class="zy-picker">{{ durationOptions[durationIndex] }} 秒</view>
            </picker>
          </view>
        </view>

        <!-- 高级设置（暂仅展示后端支持项，其余标注即将上线） -->
        <view class="zy-advanced">
          <text class="zy-advanced__title">高级设置</text>
          <view class="zy-advanced__chips">
            <text class="zy-chip zy-chip--on">自动标题</text>
            <text class="zy-chip zy-chip--off">智能配音</text>
            <text class="zy-chip zy-chip--off">字幕</text>
          </view>
          <text class="zy-advanced__note">配音 / 字幕等参数即将上线，当前按模板默认风格生成。</text>
        </view>
      </view>

      <!-- 能力未就绪提示 -->
      <view v-if="capability && capability.status !== 'ready'" class="zy-notice">
        {{ capability.reason || '视频生成能力尚未配置，暂不可用。' }}
      </view>

      <!-- 结算 + 生成 -->
      <view class="zy-card zy-create-footer">
        <view class="zy-create-footer__row">
          <text class="zy-create-footer__label">预计消耗</text>
          <text class="zy-create-footer__cost">{{ estimatedCost }} 创作点</text>
        </view>
        <view class="zy-create-footer__row">
          <text class="zy-create-footer__label">预计耗时</text>
          <text class="zy-create-footer__meta">约 1 ~ 3 分钟</text>
        </view>
        <button class="zy-btn zy-btn--primary" :disabled="submitting || !canSubmit" @tap="submit">
          {{ submitting ? '提交中…' : '生成视频' }}
        </button>
        <text class="zy-disclosure">内容由 AI 生成，请核对后使用；正式使用前需通过内容审核。</text>
      </view>
    </view>

    <ZyTabBar active="create" />
  </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ZyMiniHeader from './components/ZyMiniHeader.vue'
import ZyTabBar from './components/ZyTabBar.vue'
import {
  createAiLabVideo,
  getAiLabCatalog,
  type AiLabCapabilityItem,
  type AiLabScope,
  type AiLabTemplate,
} from '@/api/aiLab'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { resolveApiAssetUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const capability = ref<AiLabCapabilityItem | null>(null)
const templates = ref<AiLabTemplate[]>([])
const selectedIndex = ref(0)
const resolutionOptions = ref(['480P', '720P', '1080P'])
const resolutionIndex = ref(0)
const durationOptions = ref<number[]>([5, 10, 15])
const durationIndex = ref(1)
const creditPrices = ref<{ video_base_5s: number; resolution_multiplier: Record<string, number> }>({
  video_base_5s: 0,
  resolution_multiplier: {},
})
const maxPromptChars = ref(500)
const submitting = ref(false)
const uploadingImage = ref(false)
const form = reactive({ topic: '', imageUrl: '' })

const durationLabels = computed(() => durationOptions.value.map((d) => `${d} 秒`))
const canSubmit = computed(() =>
  form.topic.trim().length > 0 && form.imageUrl.trim().length > 0 && capability.value?.status === 'ready',
)
const estimatedCost = computed(() => {
  const base = creditPrices.value.video_base_5s || 0
  if (!base) return 0
  const mult = creditPrices.value.resolution_multiplier?.[resolutionOptions.value[resolutionIndex.value]] || 1
  const dur = durationOptions.value[durationIndex.value] || 5
  return Math.round(base * (dur / 5) * mult)
})

const resolveUrl = (url: string) => resolveApiAssetUrl(url) || url

const load = async () => {
  try {
    const catalog = await getAiLabCatalog(scope.value)
    capability.value = catalog.capabilities.find((item) => item.code === 'video') || null
    templates.value = capability.value?.templates || []
    maxPromptChars.value = capability.value?.limits?.max_prompt_chars || 500
    if (catalog.credit_prices) {
      creditPrices.value = {
        video_base_5s: catalog.credit_prices.video_base_5s,
        resolution_multiplier: catalog.credit_prices.resolution_multiplier || {},
      }
    }
    const options = templates.value[0]?.options as {
      resolutions?: string[]
      durations?: number[]
      default_resolution?: string
      default_duration?: number
    } | null
    if (options?.resolutions?.length) resolutionOptions.value = options.resolutions
    if (options?.durations?.length) durationOptions.value = options.durations
    if (options?.default_resolution) resolutionIndex.value = Math.max(0, resolutionOptions.value.indexOf(options.default_resolution))
    if (options?.default_duration) durationIndex.value = Math.max(0, durationOptions.value.indexOf(options.default_duration))
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  }
}

const selectTemplate = (idx: number) => { selectedIndex.value = idx }

const chooseFrame = async () => {
  const auth = useAuthStore()
  if (!auth.accessToken) {
    uni.showToast({ title: '请先登录', icon: 'none' })
    return
  }
  uploadingImage.value = true
  try {
    const { fileId } = await chooseAndUploadPrivateImage(auth.accessToken, 'community')
    form.imageUrl = resolveApiAssetUrl(fileId) || fileId
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '图片上传失败', icon: 'none' })
  } finally {
    uploadingImage.value = false
  }
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  trackAiLab('generate_submit', {
    page: 'zaoying_create', capability: 'video', scope: scope.value, entry_source: source.value,
    template: templates.value[selectedIndex.value]?.code, resolution: resolutionOptions.value[resolutionIndex.value],
    duration: durationOptions.value[durationIndex.value],
  })
  try {
    const created = await createAiLabVideo(scope.value, {
      template_code: templates.value[selectedIndex.value]?.code,
      topic: form.topic.trim(),
      image_url: form.imageUrl.trim(),
      resolution: resolutionOptions.value[resolutionIndex.value],
      duration: durationOptions.value[durationIndex.value],
    })
    // 标记已使用，账户页入口保持可见
    uni.setStorageSync('ai_lab_used', '1')
    const usedCount = Number(uni.getStorageSync('ai_lab_used_count') || 0) + 1
    uni.setStorageSync('ai_lab_used_count', String(usedCount))
    trackAiLab('generate_success', {
      page: 'zaoying_create', capability: 'video', scope: scope.value, entry_source: source.value, task_id: created.id,
    })
    uni.redirectTo({ url: `/pages-zaoying/works?scope=${scope.value}&fresh=${created.id}` })
  } catch (cause) {
    trackAiLab('generate_fail', {
      page: 'zaoying_create', capability: 'video', scope: scope.value, entry_source: source.value,
      error_code: cause instanceof Error ? cause.message.slice(0, 80) : 'unknown',
    })
    uni.showToast({ title: cause instanceof Error ? cause.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'profile'
  trackAiLab('page_view', { page: 'zaoying_create', capability: 'video', scope: scope.value, entry_source: source.value })
  void load()
})
</script>

<style lang="scss">
page {
  background: #F5F6F0;
  color: #20241D;
}

.zy-create-hero {
  padding: 20rpx 4rpx 28rpx;
}
.zy-create-hero__title {
  display: block;
  font-size: 48rpx;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: #20241D;
  line-height: 1.2;
}
.zy-create-hero__sub {
  display: block;
  margin-top: 12rpx;
  font-size: 26rpx;
  color: #6B6F60;
}

.zy-template-scroll {
  white-space: nowrap;
  margin: 0 -32rpx 28rpx;
  padding: 0 32rpx 8rpx;
}
.zy-template-card {
  position: relative;
  display: inline-block;
  width: 240rpx;
  margin-right: 20rpx;
  vertical-align: top;
}
.zy-template-card__img {
  width: 240rpx;
  height: 320rpx;
  border-radius: 20rpx;
  background: #E3E7DA;
}
.zy-template-card__ph {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 40rpx;
  font-weight: 800;
  color: #6B6F60;
}
.zy-template-card__name {
  margin-top: 12rpx;
  font-size: 24rpx;
  font-weight: 600;
  color: #20241D;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.zy-template-card--on .zy-template-card__img {
  outline: 4rpx solid #B9EF62;
  outline-offset: 2rpx;
}
.zy-template-card__check {
  position: absolute;
  top: 12rpx;
  right: 12rpx;
  width: 40rpx;
  height: 40rpx;
  border-radius: 50%;
  background: #B9EF62;
  color: #263314;
  font-size: 24rpx;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
}

.zy-textarea {
  width: 100%;
  box-sizing: border-box;
  min-height: 160rpx;
  background: #F5F6F0;
  border: 1rpx solid #E3E7DA;
  border-radius: 18rpx;
  padding: 22rpx 24rpx;
  font-size: 28rpx;
  color: #20241D;
  line-height: 1.6;
}

.zy-frame-row {
  display: flex;
  align-items: center;
  gap: 16rpx;
}
.zy-frame-input { flex: 1; }
.zy-frame-btn {
  flex: none;
  height: 80rpx;
  padding: 0 28rpx;
  border-radius: 16rpx;
  background: #EFF8DD;
  color: #4E7A14;
  font-size: 26rpx;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}
.zy-frame-btn.is-loading { opacity: 0.6; }

.zy-grid-2 {
  display: flex;
  gap: 24rpx;
  margin-top: 8rpx;
}
.zy-grid-2 > view { flex: 1; min-width: 0; }

.zy-advanced {
  margin-top: 28rpx;
  padding-top: 24rpx;
  border-top: 1rpx solid #EEF0E6;
}
.zy-advanced__title {
  font-size: 26rpx;
  font-weight: 700;
  color: #20241D;
}
.zy-advanced__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 14rpx;
  margin-top: 16rpx;
}
.zy-chip {
  padding: 10rpx 22rpx;
  border-radius: 999rpx;
  font-size: 22rpx;
  font-weight: 600;
}
.zy-chip--on { background: #EFF8DD; color: #4E7A14; }
.zy-chip--off { background: #F2F3EA; color: #8A8F80; }
.zy-advanced__note {
  display: block;
  margin-top: 14rpx;
  font-size: 22rpx;
  color: #8A8F80;
}

.zy-notice {
  margin-bottom: 24rpx;
  padding: 22rpx 26rpx;
  border-radius: 18rpx;
  background: #FFF4E0;
  color: #B45309;
  font-size: 24rpx;
  line-height: 1.6;
}

.zy-create-footer__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14rpx;
}
.zy-create-footer__label { font-size: 26rpx; color: #6B6F60; }
.zy-create-footer__cost { font-size: 32rpx; font-weight: 800; color: #20241D; }
.zy-create-footer__meta { font-size: 26rpx; color: #20241D; }
.zy-create-footer .zy-btn { margin-top: 18rpx; }
.zy-disclosure {
  display: block;
  margin-top: 16rpx;
  text-align: center;
  font-size: 20rpx;
  color: #8A8F80;
  line-height: 1.5;
}
</style>

<style src="@/styles/zaoying-shell.css"></style>
