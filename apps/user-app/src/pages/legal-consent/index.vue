<template>
  <view class="mine-page legal-page">
    <MineSkyHeader :title="readOnly ? '协议详情' : '协议确认'" :fallback="backUrl" compact />
    <view class="mine-body legal-body">
    <view v-if="!readOnly" class="mine-card intro">
      <image class="row-icon" :src="mineArtwork.legal" mode="aspectFit" />
      <text class="headline">请确认当前协议</text>
      <text class="caption">继续使用任务、社区、商城和资产服务前，请阅读并接受当前生效版本。</text>
    </view>

    <view v-if="loading" class="mine-card state loading-state" role="status" aria-live="polite"><text class="state-title">正在加载当前协议…</text><text class="state-copy">正在同步当前生效版本。</text></view>
    <view v-else-if="loadError" class="mine-card state error-state" role="alert"><text class="state-title">协议加载失败</text><text class="state-copy">{{ loadError }}</text><button class="retry" @click="loadDocuments">重新加载</button></view>
    <view v-else-if="documents.length === 0" class="mine-card state success"><text>{{ readOnly ? '暂无可查看的有效文件' : '✓ 当前没有待确认的必要协议' }}</text></view>
    <template v-else-if="readOnly">
      <view v-for="document in documents" :key="document.id" class="reading">
        <view class="mine-card document-card">
          <view class="document-heading">
            <view :class="['chip', document.document_type === 'privacy_policy' ? 'mint' : 'blue']">
              <image class="row-icon" :src="documentArtwork(document.document_type)" mode="aspectFit" />
            </view>
            <view class="details">
              <view class="headline">{{ document.title }}</view>
              <view class="meta">版本 {{ document.version }}　{{ formatDate(document.effective_at) }}</view>
            </view>
          </view>
          <view class="reading-body">
            <rich-text v-if="document.content_format === 'rich_text_html'" :nodes="document.content" />
            <view v-else><text v-for="(line, i) in markdownLines(document.content)" :key="i" selectable :class="['md-line', 'md-' + line.kind]">{{ line.text }}</text></view>
          </view>
          <view v-if="isTestVersion(document.version)" class="test-warning">⚠　仅供开发测试，不可用于生产环境。</view>
        </view>
      </view>
      <button class="secondary" @click="goBack">{{ documentType ? '返回登录' : '返回协议与隐私' }}</button>
    </template>
    <template v-else>
      <checkbox-group @change="onSelectionChange">
        <view v-for="(document, index) in documents" :key="document.id" class="mine-card document-card">
          <view class="document-heading" @click="toggle(index)">
            <view :class="['chip', document.document_type === 'privacy_policy' ? 'mint' : 'blue']">
              <image class="row-icon" :src="documentArtwork(document.document_type)" mode="aspectFit" />
            </view>
            <view class="details">
              <text class="headline">{{ document.title }}</text>
              <text class="meta">版本 {{ document.version }} · {{ formatDate(document.effective_at) }}</text>
            </view>
            <text class="link">{{ expandedIndex === index ? '收起' : '查看全文' }}</text>
          </view>
          <view v-if="expandedIndex === index" class="document-content">
            <rich-text v-if="document.content_format === 'rich_text_html'" :nodes="document.content" />
            <view v-else>
              <text v-for="(line, lineIndex) in markdownLines(document.content)" :key="lineIndex" :class="['md-line', `md-${line.kind}`]" selectable>{{ line.text }}</text>
            </view>
          </view>
          <label class="consent-row">
            <checkbox :value="document.id" color="#0BBF63" />
            <text>我已阅读并同意《{{ document.title }}》</text>
          </label>
        </view>
      </checkbox-group>

      <view class="notice">协议记录将保存版本、时间、客户端和必要安全摘要，已发布正文及同意记录不可被后台直接改写。</view>
      <button class="accept-button" :loading="submitting" :disabled="!allSelected || submitting" @click="acceptAll">
        同意并继续
      </button>
    </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { documentArtwork } from '@/constants/legalArtwork'
import { mineArtwork } from '@/constants/mineArtwork'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { formatDate as formatBusinessDate } from '@/utils/dateTime'
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { ApiError } from '@/api/http'
import { acceptLegalDocument, loadCurrentLegalDocuments, loadPendingLegalDocuments, type LegalDocument } from '@/api/legal'
import { useAuthStore } from '@/stores/auth'
import { clearReturnUrl, redirectToLogin, resolveReturnUrl } from '@/utils/authRedirect'
import { markdownLines } from '@/utils/richText'

const auth = useAuthStore()
const documents = ref<LegalDocument[]>([])
const selectedIds = ref<string[]>([])
const expandedIndex = ref(0)
const loading = ref(true)
const submitting = ref(false)
const loadError = ref('')
const next = ref<'home' | 'bind-phone'>('home')
const readOnly = ref(false)
const documentType = ref<string>()
const focusType = ref('')
const backUrl = computed(() => documentType.value ? '/pages/login/index' : '/pages/legal/index')
function isTestVersion(version: string) { return /^dev[-.]/i.test(version) }
const scope = ref('account')
const returnUrl = ref<string | null>(null)
const allSelected = computed(() => documents.value.length > 0 && selectedIds.value.length === documents.value.length)

onLoad((options) => {
  readOnly.value = options?.mode === 'read'
  documentType.value = options?.type
  focusType.value = options?.focus || ''
  next.value = options?.next === 'bind-phone' ? 'bind-phone' : 'home'
  if (typeof options?.scope === 'string' && options.scope) scope.value = options.scope
  returnUrl.value = resolveReturnUrl(options?.returnUrl)
  if (!auth.accessToken && !readOnly.value) {
    redirectToLogin()
    return
  }

  void loadDocuments()
})

async function loadDocuments() {
  if (!readOnly.value && !auth.accessToken) {
    redirectToLogin()
    return
  }
  loading.value = true
  loadError.value = ''
  try {
    documents.value = readOnly.value
      ? await loadCurrentLegalDocuments(documentType.value)
      : await loadPendingLegalDocuments(auth.accessToken, scope.value)
    if (readOnly.value && focusType.value) {
      documents.value = documents.value.filter(doc => doc.document_type === focusType.value)
    }
    if (!readOnly.value && documents.value.length === 0) setTimeout(continueFlow, 300)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : '协议加载失败，请稍后重试。'
    showError(error)
  } finally {
    loading.value = false
  }
}

function onSelectionChange(event: { detail: { value: string[] } }) {
  selectedIds.value = event.detail.value
}

function toggle(index: number) {
  expandedIndex.value = expandedIndex.value === index ? -1 : index
}

async function acceptAll() {
  if (submitting.value || !allSelected.value) return
  submitting.value = true
  try {
    for (const document of documents.value) {
      await acceptLegalDocument(auth.accessToken, document.id)
    }
    uni.showToast({ title: '协议确认成功', icon: 'success' })
    setTimeout(continueFlow, 350)
  } catch (error) {
    showError(error)
  } finally {
    submitting.value = false
  }
}

function continueFlow() {
  const target = returnUrl.value || resolveReturnUrl()
  if (next.value === 'bind-phone') {
    redirectToLogin(target || '/pages/index/index')
  } else {
    clearReturnUrl()
    uni.reLaunch({ url: target || '/pages/index/index' })
  }
}

function goBack() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.redirectTo({ url: backUrl.value })
}

function formatDate(value: string) {
  return formatBusinessDate(value, '待生效')
}

function showError(error: unknown) {
  const message = error instanceof ApiError ? error.message : '协议加载失败，请稍后重试。'
  uni.showToast({ title: message, icon: 'none', duration: 3000 })
}
</script>

<style scoped>
@import '../../styles/legal.css';
.intro { margin-bottom:20rpx; padding:28rpx; background:linear-gradient(115deg,#e7fff1,#fff); }
.intro .row-icon { float:left; margin-right:12rpx; }
.intro .headline { line-height:52rpx; }
.document-card { padding:30rpx 28rpx; }
.document-heading { display:flex; gap:18rpx; align-items:center; }
.document-heading .link { flex:none; }
.reading + .reading { margin-top:20rpx; }
.reading-body,.document-content { border-top:1rpx solid #eaf0ec; padding-top:22rpx; margin-top:24rpx; color:#32473b; font-size:29rpx; line-height:1.85; overflow-wrap:anywhere; word-break:break-word; }
.md-line { display:block; margin-bottom:14rpx; }
.md-h1,.md-h2,.md-h3 { margin:24rpx 0 12rpx; font-weight:700; line-height:1.5; color:#162d21; }
.md-h1 { font-size:36rpx; }
.md-h2 { font-size:32rpx; }
.md-h3 { font-size:30rpx; }
.md-quote { background:#eff9f2; border-left:6rpx solid #65ce91; padding:12rpx 18rpx; }
.md-list { padding-left:10rpx; }
.notice,.test-warning { margin:22rpx 0; font-size:24rpx; line-height:1.65; color:#64776c; }
.test-warning { padding:18rpx; color:#8b550e; background:#fff6df; border-radius:16rpx; }
.document-card .consent-row { margin:22rpx 0 0; border-top:1rpx solid #edf2ef; padding-top:22rpx; }
</style>
