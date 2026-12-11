<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { getExamAttempt, saveExamAnswers, startExam, submitExam, type ExamAttemptPaper, type ExamQuestion } from '@/api/exam'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_exam'))
const requirementId = ref('')
const attemptId = ref('')
const paper = ref<ExamAttemptPaper | null>(null)
const answers = ref<Record<string, string>>({})
const loading = ref(true)
const errorText = ref('')
const submitting = ref(false)
const remainingSeconds = ref(0)
const autoSubmitting = ref(false)
let timer: ReturnType<typeof setInterval> | null = null
let draftTimer: ReturnType<typeof setTimeout> | null = null
let submittedOnce = false

const answeredCount = computed(() => paper.value?.questions.filter((question) => (answers.value[question.id] ?? '').trim() !== '').length ?? 0)
const timerText = computed(() => {
  const seconds = Math.max(0, remainingSeconds.value)
  const minutes = Math.floor(seconds / 60)
  const rest = seconds % 60
  return `${String(minutes).padStart(2, '0')}:${String(rest).padStart(2, '0')}`
})

async function load() {
  if (!auth.accessToken) return
  if (!attemptId.value && !requirementId.value) {
    loading.value = false
    errorText.value = '缺少考试参数，请从考核详情进入。'
    return
  }
  loading.value = true
  errorText.value = ''
  try {
    if (attemptId.value) {
      const data = await getExamAttempt(attemptId.value, auth.accessToken)
      if ('questions' in data) {
        paper.value = data
      } else {
        uni.redirectTo({ url: `/pages-exam/result?attempt=${attemptId.value}` })
        return
      }
    } else if (requirementId.value) {
      paper.value = await startExam(requirementId.value, auth.accessToken)
    }
    if (paper.value?.expires_at) {
      const expireAt = new Date(paper.value.expires_at).getTime()
      remainingSeconds.value = Math.max(0, Math.floor((expireAt - Date.now()) / 1000))
      startTimer(expireAt)
    }
    if (paper.value) {
      // 服务端已存答案优先，本地草稿兜底，避免刷新后作答丢失。
      answers.value = { ...readDraft(), ...(paper.value.answers ?? {}) }
    }
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '考试加载失败'
  } finally {
    loading.value = false
  }
}

function startTimer(expireAt: number) {
  stopTimer()
  timer = setInterval(() => {
    remainingSeconds.value = Math.max(0, Math.floor((expireAt - Date.now()) / 1000))
    if (remainingSeconds.value <= 0) {
      stopTimer()
      if (!submitting.value) void doSubmit(true)
    }
  }, 1000)
}

function stopTimer() {
  if (timer) {
    clearInterval(timer)
    timer = null
  }
}

function draftKey(): string {
  return attemptId.value || paper.value?.attempt_id || ''
}

// 本地暂存草稿：小程序切后台或误触返回时也能恢复已选答案。
function readDraft(): Record<string, string> {
  const key = draftKey()
  if (!key) return {}
  try {
    const raw = uni.getStorageSync(`exam-draft:${key}`)
    return raw && typeof raw === 'object' ? (raw as Record<string, string>) : {}
  } catch {
    return {}
  }
}

function saveDraft() {
  const key = draftKey()
  if (!key || submittedOnce) return
  try {
    uni.setStorageSync(`exam-draft:${key}`, answers.value)
  } catch {
    // 存储失败不影响作答，仅退化为不保留草稿。
  }
}

function clearDraft() {
  const key = draftKey()
  if (!key) return
  try {
    uni.removeStorageSync(`exam-draft:${key}`)
  } catch {
    // 忽略清理失败。
  }
}

function pickAnswer(question: ExamQuestion, key: string) {
  answers.value = { ...answers.value, [question.id]: key }
  saveDraft()
  scheduleDraftSync()
}

// 草稿上报做节流：连续点选只发一次，后台失败也不影响作答。
function scheduleDraftSync() {
  if (draftTimer) clearTimeout(draftTimer)
  draftTimer = setTimeout(() => {
    draftTimer = null
    syncDraft()
  }, 800)
}

function syncDraft() {
  if (submittedOnce || !paper.value || !auth.accessToken) return
  const snapshot = { ...answers.value }
  void saveExamAnswers(paper.value.attempt_id, snapshot, auth.accessToken).catch(() => {
    // 草稿保存失败属可恢复问题，保留本地暂存即可。
  })
}

function flushDraftSync() {
  if (!draftTimer) return
  clearTimeout(draftTimer)
  draftTimer = null
  syncDraft()
}

function confirmSubmit() {
  const unanswered = (paper.value?.questions.length ?? 0) - answeredCount.value
  if (unanswered > 0) {
    uni.showModal({
      title: '还有题目未作答',
      content: `还有 ${unanswered} 道题未作答，确认交卷吗？`,
      confirmText: '确认交卷',
      cancelText: '继续答题',
      success: (result) => {
        if (result.confirm) void doSubmit(false)
      },
    })
    return
  }
  uni.showModal({
    title: '确认交卷',
    content: '交卷后立即判分，达到及格分即可获得该分类的接单资格。',
    confirmText: '确认交卷',
    cancelText: '再检查一下',
    success: (result) => {
      if (result.confirm) void doSubmit(false)
    },
  })
}

async function doSubmit(auto: boolean) {
  if (submitting.value || !paper.value || !auth.accessToken) return
  submitting.value = true
  autoSubmitting.value = auto
  try {
    await submitExam(paper.value.attempt_id, answers.value, auth.accessToken)
    stopTimer()
    submittedOnce = true
    clearDraft()
    uni.redirectTo({
      url: `/pages-exam/result?attempt=${paper.value.attempt_id}&requirement=${requirementId.value}`,
    })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '交卷失败', icon: 'none' })
  } finally {
    submitting.value = false
    autoSubmitting.value = false
  }
}

function goBack() {
  uni.navigateBack()
}

onLoad(async (query) => {
  requirementId.value = typeof query?.requirement === 'string' ? query.requirement : ''
  attemptId.value = typeof query?.attempt === 'string' ? query.attempt : ''
  await modules.ensureReady()
  if (!moduleEnabled.value) {
    loading.value = false
    return
  }
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages-exam/index')
    return
  }
  await load()
})

onUnload(() => {
  flushDraftSync()
  saveDraft()
  stopTimer()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <view v-else-if="loading" class="hint">正在准备试卷…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <view class="btn ghost" @click="goBack">返回考核详情</view>
    </view>
    <template v-else-if="paper">
      <view class="top">
        <view class="top-main">
          <text class="top-title">{{ paper.paper.title }}</text>
          <text class="top-sub">已答 {{ answeredCount }}/{{ paper.questions.length }} · 及格 {{ paper.paper.pass_score }} 分</text>
        </view>
        <view :class="['timer', remainingSeconds <= 60 ? 'danger' : '']">{{ timerText }}</view>
      </view>

      <view class="questions">
        <view v-for="(question, index) in paper.questions" :key="question.id" class="question">
          <view class="q-head">
            <text class="q-index">{{ index + 1 }}</text>
            <text class="q-type">{{ question.type === 'single' ? '单选题' : question.type === 'judge' ? '判断题' : '填空题' }}</text>
            <text class="q-score">{{ question.score }} 分</text>
          </view>
          <text class="q-stem">{{ question.stem }}</text>

          <view v-if="question.type === 'fill'" class="fill">
            <input
              v-model="answers[question.id]"
              class="fill-input"
              placeholder="请输入答案"
              :adjust-position="true"
            />
          </view>
          <view v-else class="options">
            <view
              v-for="option in question.options"
              :key="option.key"
              :class="['option', answers[question.id] === option.key ? 'on' : '']"
              @click="pickAnswer(question, option.key)"
            >
              <text class="option-key">{{ option.key === 'T' ? '对' : option.key === 'F' ? '错' : option.key }}</text>
              <text class="option-text">{{ option.text }}</text>
            </view>
          </view>
        </view>
      </view>

      <view class="footer">
        <view class="footer-inner">
          <view class="footer-meta">
            <text>共 {{ paper.questions.length }} 题</text>
            <text>已答 {{ answeredCount }} 题</text>
          </view>
          <view class="btn primary" :class="{ disabled: submitting }" @click="confirmSubmit">
            {{ submitting ? '交卷中…' : autoSubmitting ? '时间到，自动交卷…' : '交卷' }}
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --green-soft: #E7F9EF; --ink: #10213A; --muted: #748099; --line: #E7EAEE; min-height: 100vh; background: #F4F6F8; padding-bottom: 190rpx; box-sizing: border-box; }
.hint { padding: 90rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty { margin: 24rpx; padding: 90rpx 40rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.empty-title { display: block; font-size: 28rpx; line-height: 1.6; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 80rpx; line-height: 80rpx; text-align: center; border-radius: 40rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
.btn.primary { background: var(--green); color: #fff; padding: 0 56rpx; }
.btn.disabled { opacity: 0.6; }
.top { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; padding: 22rpx 24rpx; background: #fff; box-shadow: 0 4rpx 16rpx rgba(16, 33, 58, 0.04); }
.top-main { flex: 1; min-width: 0; }
.top-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.top-sub { display: block; margin-top: 6rpx; font-size: 22rpx; color: var(--muted); }
.timer { padding: 10rpx 20rpx; border-radius: 12rpx; background: var(--green-soft); color: var(--green-deep); font-size: 28rpx; font-weight: 800; font-variant-numeric: tabular-nums; }
.timer.danger { background: #FEF0F0; color: #E5484D; }
.questions { padding: 24rpx; display: flex; flex-direction: column; gap: 20rpx; }
.question { padding: 26rpx; border-radius: 20rpx; background: #fff; }
.q-head { display: flex; align-items: center; gap: 12rpx; }
.q-index { width: 44rpx; height: 44rpx; line-height: 44rpx; text-align: center; border-radius: 50%; background: var(--green); color: #fff; font-size: 23rpx; font-weight: 800; }
.q-type { padding: 4rpx 12rpx; border-radius: 8rpx; background: #F2F5F8; color: #667085; font-size: 21rpx; }
.q-score { margin-left: auto; font-size: 22rpx; color: var(--muted); }
.q-stem { display: block; margin-top: 16rpx; font-size: 29rpx; line-height: 1.6; color: var(--ink); }
.options { margin-top: 20rpx; display: flex; flex-direction: column; gap: 14rpx; }
.option { display: flex; align-items: flex-start; gap: 16rpx; padding: 20rpx; border: 2rpx solid var(--line); border-radius: 16rpx; background: #FAFBFC; }
.option.on { border-color: var(--green); background: var(--green-soft); }
.option-key { flex-shrink: 0; width: 44rpx; height: 44rpx; line-height: 44rpx; text-align: center; border-radius: 50%; background: #fff; color: #667085; font-size: 23rpx; font-weight: 800; }
.option.on .option-key { background: var(--green); color: #fff; }
.option-text { flex: 1; font-size: 27rpx; line-height: 1.5; color: #344054; }
.fill { margin-top: 20rpx; }
.fill-input { height: 88rpx; padding: 0 24rpx; border: 2rpx solid var(--line); border-radius: 16rpx; background: #FAFBFC; font-size: 28rpx; color: var(--ink); }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 18rpx 24rpx calc(18rpx + env(safe-area-inset-bottom)); background: rgba(255, 255, 255, 0.97); box-shadow: 0 -8rpx 24rpx rgba(16, 33, 58, 0.06); }
.footer-inner { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.footer-meta { display: flex; flex-direction: column; gap: 4rpx; font-size: 22rpx; color: var(--muted); }
</style>
