<template>
  <view class="page">
    <view class="card">
      <text class="label">模板</text>
      <picker :range="templateNames" :value="templateIndex" @change="onTemplateChange">
        <view class="picker">{{ templateNames[templateIndex] || '默认模板' }}</view>
      </picker>

      <text class="label">主题</text>
      <input v-model="form.topic" class="input" maxlength="100" placeholder="例如：招牌鸡腿煎蛋饭" />

      <text class="label">补充信息</text>
      <textarea v-model="form.keywords" class="textarea" maxlength="300" placeholder="卖点、场景、目标人群（选填）" />

      <text class="label">语气</text>
      <picker :range="toneOptions" :value="toneIndex" @change="onToneChange">
        <view class="picker">{{ toneOptions[toneIndex] || '默认' }}</view>
      </picker>

      <view v-if="capability && capability.status !== 'ready'" class="notice">
        {{ capability.reason || '该能力尚未配置，暂不可生成。' }}
      </view>

      <button class="submit" :disabled="submitting || !canSubmit" @tap="submit">
        {{ submitting ? '生成中…' : '生成文案' }}
      </button>
    </view>

    <view v-if="result" class="card result">
      <text class="result-title">生成结果</text>
      <text class="result-content">{{ result }}</text>
      <text class="disclosure">内容由 AI 生成，请核对后使用。</text>
      <button class="copy" @tap="copyResult">复制文案</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import {
  createAiLabCopy,
  getAiLabCatalog,
  type AiLabCapabilityItem,
  type AiLabScope,
  type AiLabTemplate,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const source = ref('direct')
const capability = ref<AiLabCapabilityItem | null>(null)
const templates = ref<AiLabTemplate[]>([])
const templateIndex = ref(0)
const toneOptions = ['默认', '真诚朴实', '年轻活泼', '简洁有力']
const toneIndex = ref(0)
const submitting = ref(false)
const result = ref('')
const form = reactive({ topic: '', keywords: '' })

const templateNames = computed(() => templates.value.map((item) => item.name))
const canSubmit = computed(() => form.topic.trim().length > 0 && capability.value?.status === 'ready')

const onTemplateChange = (event: any) => { templateIndex.value = Number(event.detail.value) }
const onToneChange = (event: any) => { toneIndex.value = Number(event.detail.value) }

const load = async () => {
  try {
    const catalog = await getAiLabCatalog(scope.value)
    capability.value = catalog.capabilities.find((item) => item.code === 'copy') || null
    templates.value = capability.value?.templates || []
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  }
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  trackAiLab('generate_submit', { page: 'ai_lab_copy', capability: 'copy', scope: scope.value, entry_source: source.value, template: templates.value[templateIndex.value]?.code })
  try {
    const task = await createAiLabCopy(scope.value, {
      template_id: templates.value[templateIndex.value] ? Number(templates.value[templateIndex.value].id) : undefined,
      topic: form.topic.trim(),
      keywords: form.keywords.trim(),
      tone: toneOptions[toneIndex.value] === '默认' ? undefined : toneOptions[toneIndex.value],
    })
    result.value = task.result?.content || ''
    if (!result.value) {
      uni.showToast({ title: '任务已提交，请在记录中查看', icon: 'none' })
    }
    trackAiLab(task.status === 'succeeded' ? 'generate_success' : 'generate_fail', {
      page: 'ai_lab_copy',
      capability: 'copy',
      scope: scope.value,
      entry_source: source.value,
      task_id: task.id,
      status: task.status,
      error_code: task.error_code || '',
    })
    await load()
  } catch (cause) {
    trackAiLab('generate_fail', {
      page: 'ai_lab_copy',
      capability: 'copy',
      scope: scope.value,
      entry_source: source.value,
      error_code: cause instanceof Error ? cause.message.slice(0, 80) : 'unknown',
    })
    uni.showToast({ title: cause instanceof Error ? cause.message : '生成失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

const copyResult = () => {
  uni.setClipboardData({ data: result.value, success: () => uni.showToast({ title: '已复制', icon: 'none' }) })
}

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
  source.value = options?.source || 'direct'
  trackAiLab('page_view', { page: 'ai_lab_copy', capability: 'copy', scope: scope.value, entry_source: source.value })
  void load()
})
</script>

<style scoped>
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.card { background: #fff; border-radius: 20rpx; padding: 28rpx; margin-bottom: 20rpx; }
.label { display: block; margin: 22rpx 0 10rpx; font-size: 24rpx; color: #6b7280; }
.label:first-child { margin-top: 0; }
.input, .picker, .textarea { background: #f5f6f8; border-radius: 14rpx; padding: 20rpx; font-size: 26rpx; color: #111827; }
.textarea { width: 100%; height: 150rpx; box-sizing: border-box; }
.notice { margin-top: 20rpx; padding: 18rpx; border-radius: 12rpx; background: #fff7ed; color: #b45309; font-size: 22rpx; line-height: 1.6; }
.submit { margin-top: 28rpx; background: #2f6bff; color: #fff; border-radius: 999rpx; font-size: 28rpx; line-height: 84rpx; }
.submit[disabled] { background: #e5e7eb; color: #9ca3af; }
.result-title { font-size: 28rpx; font-weight: 700; color: #111827; }
.result-content { display: block; margin-top: 16rpx; font-size: 26rpx; line-height: 1.8; color: #374151; white-space: pre-wrap; }
.disclosure { display: block; margin-top: 16rpx; font-size: 20rpx; color: #9ca3af; }
.copy { margin-top: 20rpx; background: #eef2ff; color: #2f6bff; border-radius: 999rpx; font-size: 26rpx; line-height: 76rpx; }
</style>