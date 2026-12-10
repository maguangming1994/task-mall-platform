<template>
  <view class="page">
    <view class="card">
      <text class="label">模板</text>
      <picker :range="templateNames" :value="templateIndex" @change="(e:any) => templateIndex = Number(e.detail.value)">
        <view class="picker">{{ templateNames[templateIndex] || '默认模板' }}</view>
      </picker>

      <text class="label">菜品/商品名称</text>
      <input v-model="form.topic" class="input" maxlength="100" placeholder="例如：招牌鸡腿煎蛋饭" />

      <text class="label">首帧图 URL</text>
      <input v-model="form.imageUrl" class="input" maxlength="2000" placeholder="https:// 开头的菜品图片地址" />
      <text class="tip">万相按首帧图比例出片；竖版视频请使用 9:16 图片。门店商品图需为公网可访问地址。</text>

      <view class="row">
        <view class="col">
          <text class="label">清晰度</text>
          <picker :range="resolutionOptions" :value="resolutionIndex" @change="(e:any) => resolutionIndex = Number(e.detail.value)">
            <view class="picker">{{ resolutionOptions[resolutionIndex] }}</view>
          </picker>
        </view>
        <view class="col">
          <text class="label">时长</text>
          <picker :range="durationOptions.map(String)" :value="durationIndex" @change="(e:any) => durationIndex = Number(e.detail.value)">
            <view class="picker">{{ durationOptions[durationIndex] }} 秒</view>
          </picker>
        </view>
      </view>

      <view v-if="capability && capability.status !== 'ready'" class="notice">
        {{ capability.reason || '该能力尚未配置，暂不可生成。' }}
      </view>

      <button class="submit" :disabled="submitting || !canSubmit" @tap="submit">
        {{ submitting ? '提交中…' : '生成视频' }}
      </button>
    </view>

    <view v-if="task" class="card">
      <view class="status-line">
        <text class="status">{{ taskStatusLabels[task.status] || task.status }}</text>
        <text class="progress">{{ task.progress }}%</text>
      </view>
      <view v-if="task.error_message" class="notice">{{ task.error_message }}</view>
      <video v-if="task.result?.asset" class="result-video" :src="task.result.asset.url" controls />
      <text v-if="task.status === 'succeeded'" class="disclosure">内容由 AI 生成，请核对后使用；正式使用前需通过内容审核。</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import {
  createAiLabVideo,
  getAiLabCatalog,
  getAiLabTask,
  taskStatusLabels,
  type AiLabCapabilityItem,
  type AiLabScope,
  type AiLabTask,
  type AiLabTemplate,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const capability = ref<AiLabCapabilityItem | null>(null)
const templates = ref<AiLabTemplate[]>([])
const templateIndex = ref(0)
const resolutionOptions = ref(['480P', '720P', '1080P'])
const resolutionIndex = ref(0)
const durationOptions = ref<number[]>([5, 10, 15])
const durationIndex = ref(1)
const submitting = ref(false)
const task = ref<AiLabTask | null>(null)
const form = reactive({ topic: '', imageUrl: '' })
let timer: ReturnType<typeof setInterval> | null = null
let trackedTerminal = false

const templateNames = computed(() => templates.value.map((item) => item.name))
const canSubmit = computed(() => form.topic.trim().length > 0 && form.imageUrl.trim().length > 0 && capability.value?.status === 'ready')

const load = async () => {
  try {
    const catalog = await getAiLabCatalog(scope.value)
    capability.value = catalog.capabilities.find((item) => item.code === 'video') || null
    templates.value = capability.value?.templates || []
    const options = templates.value[0]?.options as { resolutions?: string[]; durations?: number[]; default_resolution?: string; default_duration?: number } | null
    if (options?.resolutions?.length) resolutionOptions.value = options.resolutions
    if (options?.durations?.length) durationOptions.value = options.durations
    if (options?.default_resolution) resolutionIndex.value = Math.max(0, resolutionOptions.value.indexOf(options.default_resolution))
    if (options?.default_duration) durationIndex.value = Math.max(0, durationOptions.value.indexOf(options.default_duration))
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  }
}

const startPolling = (id: string) => {
  stopPolling()
  timer = setInterval(async () => {
    try {
      const latest = await getAiLabTask(scope.value, id)
      task.value = latest
      if (['succeeded', 'failed', 'canceled'].includes(latest.status)) {
        stopPolling()
        if (!trackedTerminal) {
          trackedTerminal = true
          trackAiLab(latest.status === 'succeeded' ? 'generate_success' : 'generate_fail', {
            page: 'ai_lab_video', capability: 'video', scope: scope.value, entry_source: source.value,
            task_id: latest.id, status: latest.status, error_code: latest.error_code || '',
          })
        }
      }
    } catch {
      stopPolling()
    }
  }, 4000)
}
const stopPolling = () => {
  if (timer) clearInterval(timer)
  timer = null
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  trackedTerminal = false
  trackAiLab('generate_submit', {
    page: 'ai_lab_video', capability: 'video', scope: scope.value, entry_source: source.value,
    template: templates.value[templateIndex.value]?.code, resolution: resolutionOptions.value[resolutionIndex.value],
    duration: durationOptions.value[durationIndex.value],
  })
  try {
    const created = await createAiLabVideo(scope.value, {
      template_code: templates.value[templateIndex.value]?.code,
      topic: form.topic.trim(),
      image_url: form.imageUrl.trim(),
      resolution: resolutionOptions.value[resolutionIndex.value],
      duration: durationOptions.value[durationIndex.value],
    })
    task.value = created
    startPolling(created.id)
  } catch (cause) {
    trackAiLab('generate_fail', {
      page: 'ai_lab_video', capability: 'video', scope: scope.value, entry_source: source.value,
      error_code: cause instanceof Error ? cause.message.slice(0, 80) : 'unknown',
    })
    uni.showToast({ title: cause instanceof Error ? cause.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  trackAiLab('page_view', { page: 'ai_lab_video', capability: 'video', scope: scope.value, entry_source: source.value })
  void load()
})
onUnload(stopPolling)
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.card { background: #fff; border-radius: 20rpx; padding: 28rpx; margin-bottom: 20rpx; }
.label { display: block; margin: 22rpx 0 10rpx; font-size: 24rpx; color: #6b7280; }
.label:first-child { margin-top: 0; }
.input, .picker { background: #f5f6f8; border-radius: 14rpx; padding: 20rpx; font-size: 26rpx; color: #111827; }
.tip { display: block; margin-top: 10rpx; font-size: 20rpx; color: #9ca3af; line-height: 1.6; }
.row { display: flex; gap: 20rpx; }
.col { flex: 1; }
.notice { margin-top: 18rpx; padding: 18rpx; border-radius: 12rpx; background: #fff7ed; color: #b45309; font-size: 22rpx; line-height: 1.6; }
.submit { margin-top: 28rpx; background: #2f6bff; color: #fff; border-radius: 999rpx; font-size: 28rpx; line-height: 84rpx; }
.submit[disabled] { background: #e5e7eb; color: #9ca3af; }
.status-line { display: flex; justify-content: space-between; align-items: center; }
.status { font-size: 28rpx; font-weight: 700; color: #111827; }
.progress { font-size: 24rpx; color: #6b7280; }
.result-video { width: 100%; margin-top: 20rpx; border-radius: 16rpx; }
.disclosure { display: block; margin-top: 14rpx; font-size: 20rpx; color: #9ca3af; }
</style>