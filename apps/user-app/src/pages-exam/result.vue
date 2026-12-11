<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { getExamAttempt, type ExamAttemptPaper, type ExamResult } from '@/api/exam'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_exam'))
const attemptId = ref('')
const requirementId = ref('')
const result = ref<ExamResult | null>(null)
const inProgress = ref<ExamAttemptPaper | null>(null)
const loading = ref(true)
const errorText = ref('')

async function load() {
  if (!auth.accessToken) return
  if (!attemptId.value) {
    loading.value = false
    errorText.value = '缺少考试记录，请返回考核中心重新进入。'
    return
  }
  loading.value = true
  errorText.value = ''
  try {
    const data = await getExamAttempt(attemptId.value, auth.accessToken)
    if ('questions' in data) {
      inProgress.value = data
    } else {
      result.value = data
    }
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '考试结果加载失败'
  } finally {
    loading.value = false
  }
}

function answerText(values: string[] | string | null) {
  if (!values) return '未作答'
  const list = Array.isArray(values) ? values : [values]
  if (!list.length) return '未作答'
  return list.map((value) => ({ T: '正确', F: '错误' }[value] ?? value)).join(' / ')
}

function pickedText(value: string) {
  if (!value) return '未作答'
  return { T: '正确', F: '错误' }[value] ?? value
}

function goCenter() {
  uni.reLaunch({ url: '/pages-exam/index' })
}

function retry() {
  if (!requirementId.value) {
    goCenter()
    return
  }
  uni.redirectTo({ url: `/pages-exam/exam?requirement=${requirementId.value}` })
}

function resumeExam() {
  uni.redirectTo({ url: `/pages-exam/exam?attempt=${attemptId.value}` })
}

onLoad(async (query) => {
  attemptId.value = typeof query?.attempt === 'string' ? query.attempt : ''
  requirementId.value = typeof query?.requirement === 'string' ? query.requirement : ''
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
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <view class="btn ghost" @click="load">重新加载</view>
    </view>
    <view v-else-if="inProgress" class="empty">
      <text class="empty-title">这场考试还未交卷</text>
      <view class="btn primary" @click="resumeExam">继续考试</view>
    </view>
    <template v-else-if="result">
      <view :class="['result', result.passed ? 'passed' : 'failed']">
        <text class="result-label">{{ result.passed ? '恭喜通过' : result.status === 'expired' ? '考试已超时' : '未达到及格线' }}</text>
        <view class="score"><text class="score-num">{{ result.score }}</text><text class="score-unit">分</text></view>
        <text class="result-copy">及格分 {{ result.pass_score }} · 得分 {{ result.earned_points }}/{{ result.total_points }}</text>
        <text v-if="result.qualification_note" class="result-copy">{{ result.qualification_note }}</text>
        <text v-else-if="result.passed" class="result-copy">该分类任务的接单资格已解锁。</text>
        <text v-else-if="typeof result.remaining_attempts === 'number'" class="result-copy">剩余考试次数 {{ result.remaining_attempts }}</text>
      </view>

      <view class="summary">
        <view class="summary-item">
          <text class="summary-num">{{ result.detail.filter((item) => item.correct).length }}</text>
          <text class="summary-label">答对</text>
        </view>
        <view class="summary-item">
          <text class="summary-num">{{ result.detail.length - result.detail.filter((item) => item.correct).length }}</text>
          <text class="summary-label">答错</text>
        </view>
        <view class="summary-item">
          <text class="summary-num">{{ result.detail.length }}</text>
          <text class="summary-label">总题数</text>
        </view>
      </view>

      <view class="details">
        <view v-for="(item, index) in result.detail" :key="item.question_id" class="detail">
          <view class="detail-head">
            <text :class="['detail-mark', item.correct ? 'right' : 'wrong']">{{ item.correct ? '✓' : '✕' }}</text>
            <text class="detail-index">第 {{ index + 1 }} 题</text>
            <text class="detail-earned">{{ item.earned }}/{{ item.score }} 分</text>
          </view>
          <text class="detail-stem">{{ item.stem }}</text>
          <view class="answer-row">
            <text class="answer-label">你的答案</text>
            <text :class="['answer-value', item.correct ? 'right' : 'wrong']">{{ pickedText(item.picked) }}</text>
          </view>
          <view class="answer-row">
            <text class="answer-label">正确答案</text>
            <text class="answer-value right">{{ answerText(item.answer) }}</text>
          </view>
          <view v-if="item.analysis" class="analysis">
            <text class="analysis-label">解析</text>
            <text class="analysis-text">{{ item.analysis }}</text>
          </view>
        </view>
      </view>

      <view class="footer">
        <view class="footer-actions">
          <view class="btn ghost" @click="goCenter">返回考核中心</view>
          <view v-if="!result.passed && (result.remaining_attempts ?? 0) > 0" class="btn primary" @click="retry">再考一次</view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --green-soft: #E7F9EF; --ink: #10213A; --muted: #748099; --line: #E7EAEE; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 190rpx; box-sizing: border-box; }
.hint { padding: 90rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty { margin-top: 24rpx; padding: 90rpx 40rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
.btn.primary { background: var(--green); color: #fff; }
.result { padding: 48rpx 32rpx; border-radius: 28rpx; text-align: center; background: linear-gradient(135deg, #0BBF63 0%, #08A152 100%); color: #fff; }
.result.failed { background: linear-gradient(135deg, #F97066 0%, #D92D20 100%); }
.result-label { display: block; font-size: 28rpx; font-weight: 700; opacity: 0.9; }
.score { margin-top: 12rpx; display: flex; align-items: baseline; justify-content: center; gap: 6rpx; }
.score-num { font-size: 104rpx; font-weight: 900; line-height: 1; }
.score-unit { font-size: 30rpx; font-weight: 700; }
.result-copy { display: block; margin-top: 12rpx; font-size: 24rpx; opacity: 0.9; }
.summary { margin-top: 20rpx; display: flex; border-radius: 22rpx; background: #fff; padding: 24rpx 0; }
.summary-item { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 6rpx; }
.summary-num { font-size: 40rpx; font-weight: 800; color: var(--ink); }
.summary-label { font-size: 22rpx; color: var(--muted); }
.details { margin-top: 20rpx; display: flex; flex-direction: column; gap: 16rpx; }
.detail { padding: 26rpx; border-radius: 20rpx; background: #fff; }
.detail-head { display: flex; align-items: center; gap: 12rpx; }
.detail-mark { width: 40rpx; height: 40rpx; line-height: 40rpx; text-align: center; border-radius: 50%; color: #fff; font-size: 24rpx; font-weight: 800; }
.detail-mark.right { background: var(--green); }
.detail-mark.wrong { background: #E5484D; }
.detail-index { font-size: 25rpx; font-weight: 700; color: var(--ink); }
.detail-earned { margin-left: auto; font-size: 22rpx; color: var(--muted); }
.detail-stem { display: block; margin-top: 14rpx; font-size: 28rpx; line-height: 1.6; color: var(--ink); }
.answer-row { margin-top: 12rpx; display: flex; gap: 16rpx; font-size: 24rpx; }
.answer-label { width: 130rpx; color: var(--muted); }
.answer-value { flex: 1; color: #344054; }
.answer-value.right { color: var(--green-deep); font-weight: 700; }
.answer-value.wrong { color: #E5484D; font-weight: 700; }
.analysis { margin-top: 14rpx; padding: 16rpx 18rpx; border-radius: 12rpx; background: #F7F9FA; }
.analysis-label { display: block; font-size: 22rpx; color: var(--muted); }
.analysis-text { display: block; margin-top: 6rpx; font-size: 24rpx; line-height: 1.6; color: #475467; }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 18rpx 24rpx calc(18rpx + env(safe-area-inset-bottom)); background: rgba(255, 255, 255, 0.97); box-shadow: 0 -8rpx 24rpx rgba(16, 33, 58, 0.06); }
.footer-actions { display: flex; gap: 16rpx; }
.footer-actions .btn { flex: 1; }
</style>
