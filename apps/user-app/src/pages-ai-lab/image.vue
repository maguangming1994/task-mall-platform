<template>
  <AiLabPageShell title="AI 图片">
    <view class="ai-page image-page">
      <view class="ai-quota-banner">
        <image class="ai-quota-art" src="/static/ai-lab/image-art.jpg" mode="aspectFill" />
        <view class="ai-quota-copy">本月剩余 <text class="ai-quota-number">{{ capability?.quota.available ?? 0 }}</text> 张</view>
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
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/edit.svg" /><text>画面描述</text></view>
          <input v-model="form.topic" class="ai-input" maxlength="100" placeholder="例如：刚出锅的鸡腿煎蛋饭" />
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/note.svg" /><text>补充信息</text></view>
          <textarea v-model="form.keywords" class="ai-textarea" maxlength="300" placeholder="光线、背景、构图（选填）" />
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/size.svg" /><text>尺寸</text></view>
          <picker :range="sizeOptions" :value="sizeIndex" @change="(e:any) => sizeIndex = Number(e.detail.value)">
            <view class="ai-picker">{{ sizeOptions[sizeIndex]?.replace('*', '×') }}</view>
          </picker>
        </view>

        <view v-if="capability && capability.status !== 'ready'" class="ai-notice">
          <text class="ai-info-icon">i</text>
          <text>{{ capability.reason || '图片服务暂不可用。' }}</text>
        </view>

        <button class="ai-submit" :disabled="submitting || !canSubmit" @tap="submit">
          {{ submitting ? '提交中…' : '开始生成' }}
        </button>
      </view>

      <view v-if="task" class="ai-soft-card ai-result-card">
        <view class="ai-status-line">
          <text class="ai-result-title">{{ taskStatusLabels[task.status] || task.status }}</text>
          <text class="ai-progress">{{ task.progress }}%</text>
        </view>
        <view v-if="task.error_message" class="ai-notice"><text class="ai-info-icon">i</text><text>{{ task.error_message }}</text></view>
        <image v-if="task.result?.asset" class="ai-result-image" :src="task.result.asset.url" mode="widthFix" @tap="preview" />
        <text v-if="task.status === 'succeeded'" class="ai-disclosure">内容由 AI 生成，请核对后使用。</text>
      </view>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
import {
  createAiLabImage,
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
const sizeOptions = ref<string[]>(['720*1280', '1024*1024'])
const sizeIndex = ref(0)
const submitting = ref(false)
const task = ref<AiLabTask | null>(null)
const form = reactive({ topic: '', keywords: '' })
let timer: ReturnType<typeof setInterval> | null = null
let trackedTerminal = false

const templateNames = computed(() => templates.value.map((item) => item.name))
const canSubmit = computed(() => form.topic.trim().length > 0 && capability.value?.status === 'ready')

const load = async () => {
  try {
    const catalog = await getAiLabCatalog(scope.value)
    capability.value = catalog.capabilities.find((item) => item.code === 'image') || null
    templates.value = capability.value?.templates || []
    const options = templates.value[templateIndex.value]?.options as { sizes?: string[] } | null
    if (options?.sizes?.length) sizeOptions.value = options.sizes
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
            page: 'ai_lab_image', capability: 'image', scope: scope.value, entry_source: source.value,
            task_id: latest.id, status: latest.status, error_code: latest.error_code || '',
          })
        }
      }
    } catch {
      stopPolling()
    }
  }, 3000)
}
const stopPolling = () => {
  if (timer) clearInterval(timer)
  timer = null
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  trackedTerminal = false
  trackAiLab('generate_submit', { page: 'ai_lab_image', capability: 'image', scope: scope.value, entry_source: source.value, template: templates.value[templateIndex.value]?.code })
  try {
    const created = await createAiLabImage(scope.value, {
      template_code: templates.value[templateIndex.value]?.code,
      topic: form.topic.trim(),
      keywords: form.keywords.trim(),
      size: sizeOptions.value[sizeIndex.value],
    })
    task.value = created
    startPolling(created.id)
  } catch (cause) {
    trackAiLab('generate_fail', {
      page: 'ai_lab_image', capability: 'image', scope: scope.value, entry_source: source.value,
      error_code: cause instanceof Error ? cause.message.slice(0, 80) : 'unknown',
    })
    uni.showToast({ title: cause instanceof Error ? cause.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

const preview = () => {
  const url = task.value?.result?.asset?.url
  if (url) uni.previewImage({ urls: [url] })
}

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  trackAiLab('page_view', { page: 'ai_lab_image', capability: 'image', scope: scope.value, entry_source: source.value })
  void load()
})
onUnload(stopPolling)
</script>

<style scoped>
.image-page .ai-textarea{height:154rpx}.image-page .ai-notice{margin-top:28rpx}
</style>
