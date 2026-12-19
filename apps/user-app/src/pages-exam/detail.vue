<script setup lang="ts">
import CircleContextHeader from '@/components/circle/CircleContextHeader.vue'
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { getExamRequirement, type ExamRequirementDetail } from '@/api/exam'
import { formatDateTime } from '@/utils/dateTime'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_exam'))
const requirementId = ref('')
const detail = ref<ExamRequirementDetail | null>(null)
const loading = ref(true)
const errorText = ref('')
const starting = ref(false)

const statusText: Record<string, string> = {
  passed: '已通过',
  learning: '学习中',
  locked: '次数已用完',
  not_started: '待学习/待考试',
  ready_retry: '可再次考试',
}

async function load() {
  if (!auth.isAuthenticated || !requirementId.value) return
  loading.value = detail.value === null
  errorText.value = ''
  try {
    detail.value = await getExamRequirement(requirementId.value, auth.accessToken as string)
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '考核详情加载失败'
  } finally {
    loading.value = false
  }
}

function openMaterial(materialId: string) {
  uni.navigateTo({ url: `/pages-exam/material?id=${materialId}${fromCircle.value ? '&from=circle' : ''}` })
}

function openFirstMaterial() {
  if (!detail.value) return
  const next = detail.value.materials.find((item) => !item.completed) ?? detail.value.materials[0]
  if (next) openMaterial(next.id)
}

async function startExam() {
  if (!detail.value || starting.value) return
  starting.value = true
  try {
    uni.navigateTo({ url: `/pages-exam/exam?requirement=${detail.value.id}${fromCircle.value ? '&from=circle' : ''}` })
  } finally {
    starting.value = false
  }
}

function attemptStatusText(value: string) {
  return { passed: '通过', failed: '未通过', expired: '已超时', in_progress: '进行中' }[value] ?? value
}

function openAttempt(attempt: { id: string; status: string }) {
  if (attempt.status === 'in_progress') {
    uni.navigateTo({ url: `/pages-exam/exam?attempt=${attempt.id}${fromCircle.value ? '&from=circle' : ''}` })
    return
  }
  uni.navigateTo({ url: `/pages-exam/result?attempt=${attempt.id}&requirement=${requirementId.value}${fromCircle.value ? '&from=circle' : ''}` })
}

function goBack() {
  uni.navigateBack()
}

const fromCircle = ref(false)
onLoad(async (query) => {
  fromCircle.value = query?.from === 'circle'
  requirementId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value) {
    loading.value = false
    return
  }
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin(`/pages-exam/detail?id=${requirementId.value}${fromCircle.value ? '&from=circle' : ''}`)
    return
  }
  await load()
})

onShow(() => {
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated && requirementId.value) void load()
})
</script>

<template>
  <view class="page" :class="{ 'circle-exam': fromCircle }">
    <image v-if="fromCircle" class="exam-sky" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <CircleContextHeader v-if="fromCircle" label="我的圈子" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <view class="btn ghost" @click="load">重新加载</view>
    </view>
    <template v-else-if="detail">
      <view class="head">
        <view class="head-top">
          <view class="chip">{{ detail.category_label }}</view>
          <text :class="['status', detail.status]">{{ statusText[detail.status] || detail.status }}</text>
        </view>
        <text class="title">{{ detail.title }}</text>
        <text v-if="detail.description" class="desc">{{ detail.description }}</text>
        <view class="meta">
          <text class="meta-item">试卷：{{ detail.paper.title }}</text>
          <text class="meta-item">及格 {{ detail.paper.pass_score }} 分</text>
          <text class="meta-item">{{ detail.paper.question_count }} 题</text>
          <text class="meta-item">限时 {{ detail.paper.duration_minutes }} 分钟</text>
          <text class="meta-item">剩余 {{ detail.attempts_left }} 次</text>
        </view>
      </view>

      <view v-if="detail.qualification" class="passed-card">
        <text class="passed-title">已通过考核</text>
        <text class="passed-copy">得分 {{ detail.qualification.score }} 分 · {{ detail.qualification.passed_at ? '通过时间 ' + detail.qualification.passed_at.slice(0, 10) : '' }}</text>
        <text class="passed-copy">{{ detail.qualification.expires_at ? '有效期至 ' + detail.qualification.expires_at.slice(0, 10) : '长期有效' }}</text>
      </view>

      <view v-if="detail.learning.total > 0" class="section">
        <view class="section-head">
          <text class="section-title">学习资料</text>
          <text class="section-extra">{{ detail.learning.completed }}/{{ detail.learning.total }} 已完成</text>
        </view>
        <view class="materials">
          <view v-for="(material, index) in detail.materials" :key="material.id" class="material" @click="openMaterial(material.id)">
            <view :class="['material-index', material.completed ? 'done' : '']">{{ material.completed ? '✓' : index + 1 }}</view>
            <view class="material-main">
              <text class="material-title">{{ material.title }}</text>
              <view class="material-bar"><view class="material-bar-inner" :style="{ width: `${material.progress_percent}%` }" /></view>
            </view>
            <text class="material-arrow">›</text>
          </view>
        </view>
      </view>

      <view class="section">
        <view class="section-head">
          <text class="section-title">考试记录</text>
        </view>
        <view v-if="!detail.attempts.length" class="record-empty">还没有考试记录</view>
        <view v-for="attempt in detail.attempts" :key="attempt.id" class="record" @click="openAttempt(attempt)">
          <text class="record-score">{{ attempt.score }} 分</text>
          <text :class="['record-status', attempt.status]">{{ attemptStatusText(attempt.status) }}</text>
          <text class="record-time">{{ formatDateTime(attempt.submitted_at) }}</text>
          <text class="record-link">{{ attempt.status === 'in_progress' ? '继续作答' : '查看解析' }} ›</text>
        </view>
      </view>

      <view class="footer">
        <view v-if="detail.status === 'passed'" class="footer-tip">该分类任务已解锁，可直接去任务大厅接单。</view>
        <view v-else-if="detail.status === 'learning'" class="footer-tip">请先完成全部学习资料，系统会记录视频播放进度和图文浏览进度。</view>
        <view v-else-if="detail.status === 'locked'" class="footer-tip">已达到最大考试次数，暂时无法再次考试。</view>
        <view v-else-if="detail.start_block_reason" class="footer-tip">{{ detail.start_block_reason }}</view>
        <view class="footer-actions">
          <view v-if="detail.status === 'learning'" class="btn primary" @click="openFirstMaterial">继续学习</view>
          <view v-else-if="detail.can_start" class="btn primary" @click="startExam">开始考试</view>
          <view v-else-if="detail.status === 'passed'" class="btn primary" @click="goBack">返回</view>
          <view v-else class="btn ghost" @click="load">刷新状态</view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
@import "./circle-exam.css";
.page { --green: #0BBF63; --green-deep: #08A152; --green-soft: #E7F9EF; --ink: #10213A; --muted: #748099; --line: #E7EAEE; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 180rpx; box-sizing: border-box; }
.hint { padding: 90rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty { margin-top: 24rpx; padding: 90rpx 40rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
.btn.primary { background: var(--green); color: #fff; }
.head { padding: 30rpx; border-radius: 24rpx; background: #fff; }
.head-top { display: flex; align-items: center; justify-content: space-between; }
.chip { padding: 6rpx 18rpx; border-radius: 999rpx; background: var(--green-soft); color: var(--green-deep); font-size: 22rpx; font-weight: 700; }
.status { font-size: 23rpx; font-weight: 700; color: var(--muted); }
.status.passed { color: var(--green-deep); }
.status.learning { color: #F2620A; }
.title { display: block; margin-top: 16rpx; font-size: 38rpx; font-weight: 800; color: var(--ink); }
.desc { display: block; margin-top: 12rpx; font-size: 26rpx; line-height: 1.6; color: var(--muted); }
.meta { margin-top: 18rpx; display: flex; flex-wrap: wrap; gap: 12rpx; }
.meta-item { padding: 6rpx 14rpx; border-radius: 10rpx; background: #F6F8FA; color: #667085; font-size: 22rpx; }
.passed-card { margin-top: 20rpx; padding: 26rpx; border-radius: 20rpx; background: var(--green-soft); }
.passed-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--green-deep); }
.passed-copy { display: block; margin-top: 8rpx; font-size: 24rpx; color: #3F7D5C; }
.section { margin-top: 22rpx; padding: 28rpx; border-radius: 24rpx; background: #fff; }
.section-head { display: flex; align-items: center; justify-content: space-between; }
.section-title { font-size: 30rpx; font-weight: 800; color: var(--ink); }
.section-extra { font-size: 23rpx; color: var(--muted); }
.materials { margin-top: 18rpx; display: flex; flex-direction: column; gap: 14rpx; }
.material { display: flex; align-items: center; gap: 16rpx; padding: 18rpx; border-radius: 16rpx; background: #F8FAFB; }
.material-index { width: 48rpx; height: 48rpx; line-height: 48rpx; text-align: center; border-radius: 50%; background: #E8EEF3; color: #667085; font-size: 24rpx; font-weight: 700; }
.material-index.done { background: var(--green); color: #fff; }
.material-main { flex: 1; min-width: 0; }
.material-title { display: block; font-size: 26rpx; font-weight: 700; color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.material-bar { margin-top: 10rpx; height: 10rpx; border-radius: 999rpx; background: #E8EEF3; overflow: hidden; }
.material-bar-inner { height: 100%; border-radius: 999rpx; background: var(--green); }
.material-arrow { font-size: 32rpx; color: #B7C0CC; }
.record-empty { padding: 30rpx 0 10rpx; font-size: 24rpx; color: var(--muted); }
.record { display: flex; align-items: center; justify-content: space-between; padding: 20rpx 0; border-bottom: 1rpx solid var(--line); }
.record:last-child { border-bottom: 0; }
.record-score { font-size: 28rpx; font-weight: 800; color: var(--ink); }
.record-status { font-size: 23rpx; color: var(--muted); }
.record-status.passed { color: var(--green-deep); }
.record-status.failed { color: #E5484D; }
.record-time { font-size: 22rpx; color: var(--muted); }
.record-link { font-size: 22rpx; color: var(--green-deep); font-weight: 700; }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 24rpx calc(20rpx + env(safe-area-inset-bottom)); background: rgba(255, 255, 255, 0.96); box-shadow: 0 -8rpx 24rpx rgba(16, 33, 58, 0.06); }
.footer-tip { font-size: 23rpx; line-height: 1.5; color: var(--muted); text-align: center; margin-bottom: 14rpx; }
.footer-actions { display: flex; gap: 16rpx; }
.footer-actions .btn { flex: 1; }
</style>
