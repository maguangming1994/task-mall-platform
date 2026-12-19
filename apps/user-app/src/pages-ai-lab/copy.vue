<template>
  <AiLabPageShell title="AI 文案">
    <view class="ai-page copy-page">
      <view class="ai-quota-banner">
        <image class="ai-quota-art" src="/static/ai-lab/quill.jpg" mode="aspectFill" />
        <view class="ai-quota-copy">本月剩余 <text class="ai-quota-number">{{ capability?.quota.available ?? 0 }}</text> 次</view>
        <view class="ai-quota-sparkle" />
      </view>

      <view class="ai-soft-card ai-form-card">
        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/layers.svg" /><text>模板</text></view>
          <picker :range="templateNames" :value="templateIndex" @change="onTemplateChange">
            <view class="ai-picker">{{ templateNames[templateIndex] || '默认模板' }}</view>
          </picker>
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/edit.svg" /><text>主题</text></view>
          <input v-model="form.topic" class="ai-input" maxlength="100" placeholder="例如：招牌鸡腿煎蛋饭" />
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/note.svg" /><text>补充信息</text></view>
          <textarea v-model="form.keywords" class="ai-textarea" maxlength="300" placeholder="卖点、场景、目标人群（选填）" />
        </view>

        <view class="ai-field">
          <view class="ai-label"><image class="ai-label-icon" src="/static/ai-lab/audio.svg" /><text>语气</text></view>
          <picker :range="toneOptions" :value="toneIndex" @change="onToneChange">
            <view class="ai-picker">{{ toneOptions[toneIndex] || '默认' }}</view>
          </picker>
        </view>

        <view v-if="capability && capability.status !== 'ready'" class="ai-notice">
          <text class="ai-info-icon">i</text>
          <text>{{ capability.reason || '该能力尚未配置，暂不可生成。' }}</text>
        </view>

        <button class="ai-submit" :disabled="submitting || !canSubmit" @tap="submit">
          {{ submitting ? '生成中…' : '生成文案' }}
        </button>
      </view>

      <view v-if="result" class="ai-soft-card ai-result-card">
        <text class="ai-result-title">生成结果</text>
        <text class="ai-result-content">{{ result }}</text>
        <text class="ai-disclosure">内容由 AI 生成，请核对后使用。</text>
        <button class="ai-copy-btn" @tap="copyResult">复制文案</button>
      </view>
    </view>
  </AiLabPageShell>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AiLabPageShell from '@/components/AiLabPageShell.vue'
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
.copy-page .ai-textarea{height:184rpx}.copy-page .ai-submit{margin-top:84rpx}
</style>
