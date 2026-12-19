<template>
  <AiLabPageShell title="AI 视频">
    <view class="ai-page video-page">
      <view class="ai-quota-banner">
        <image class="ai-quota-art" src="/static/ai-lab/video-art.jpg" mode="aspectFill" />
        <view class="ai-quota-copy">本月剩余 <text class="ai-quota-number">{{ capability?.quota.available ?? 0 }}</text> 条</view>
        <view class="ai-quota-sparkle" />
      </view>

      <view class="ai-soft-card ai-form-card">
        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/layers.svg" /><text>模板</text></view>
          <picker :range="templateNames" :value="templateIndex" @change="(e:any) => templateIndex = Number(e.detail.value)">
            <view class="ai-picker">{{ templateNames[templateIndex] || '默认模板' }}</view>
          </picker>
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/note.svg" /><text>菜品/商品名称</text></view>
          <input v-model="form.topic" class="ai-input" maxlength="100" placeholder="例如：招牌鸡腿煎蛋饭" />
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/link.svg" /><text>首帧图 URL</text></view>
          <input v-model="form.imageUrl" class="ai-input" maxlength="2000" placeholder="https:// 开头的菜品图片地址" />
          <text class="ai-tip">万相按首帧图比例出片；竖版视频请使用 9:16 图片。门店商品图需为公网可访问地址。</text>
        </view>

        <view class="video-options">
          <view class="ai-field video-option">
            <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/size.svg" /><text>清晰度</text></view>
            <picker :range="resolutionOptions" :value="resolutionIndex" @change="(e:any) => resolutionIndex = Number(e.detail.value)">
              <view class="ai-picker">{{ resolutionOptions[resolutionIndex] }}</view>
            </picker>
          </view>
          <view class="ai-field video-option">
            <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/clock.svg" /><text>时长</text></view>
            <picker :range="durationOptions.map(String)" :value="durationIndex" @change="(e:any) => durationIndex = Number(e.detail.value)">
              <view class="ai-picker">{{ durationOptions[durationIndex] }} 秒</view>
            </picker>
          </view>
        </view>

        <view v-if="capability && capability.status !== 'ready'" class="ai-notice">
          <text class="ai-info-icon">i</text>
          <text>{{ capability.reason || '视频服务暂不可用。' }}</text>
        </view>

        <button class="ai-submit" :disabled="submitting || !canSubmit" @tap="submit">
          {{ submitting ? '提交中…' : '生成视频' }}
        </button>
      </view>

      <view v-if="task" class="ai-soft-card ai-result-card">
        <view class="ai-status-line">
          <text class="ai-result-title">{{ taskStatusLabels[task.status] || task.status }}</text>
          <text class="ai-progress">{{ task.progress }}%</text>
        </view>
        <view v-if="task.error_message" class="ai-notice"><text class="ai-info-icon">i</text><text>{{ task.error_message }}</text></view>
        <video v-if="task.result?.asset" class="ai-result-video" :src="task.result.asset.url" controls />
        <text v-if="task.status === 'succeeded'" class="ai-disclosure">内容由 AI 生成，请核对后使用；正式使用前需通过内容审核。</text>
      </view>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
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
.video-options { display: flex; gap: 20rpx; margin-top: 24rpx; }
.video-option { flex: 1; min-width: 0; margin-top: 0; }
.video-page .video-options{gap:34rpx}.video-page .ai-input{height:74rpx}.video-page .ai-field{margin-top:21rpx}.video-page .video-option,.video-page .ai-field:first-child{margin-top:0}
</style>
