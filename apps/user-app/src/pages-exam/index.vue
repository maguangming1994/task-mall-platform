<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { listExamRequirements, type ExamRequirementCard } from '@/api/exam'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_exam'))
const items = ref<ExamRequirementCard[]>([])
const loading = ref(true)
const errorText = ref('')
const highlightId = ref('')
let autoOpened = false

const statusText: Record<string, string> = {
  passed: '已通过',
  learning: '学习中',
  ready_retry: '可再次考试',
  locked: '次数已用完',
  not_started: '待学习/待考试',
}

function actionText(item: ExamRequirementCard) {
  if (item.status === 'passed') return '查看资格'
  if (item.status === 'ready_retry') return '再次考试'
  if (item.status === 'learning') return '继续学习'
  if (item.status === 'locked') return '查看记录'
  return item.learning.total > 0 ? '开始学习' : '开始考试'
}

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = items.value.length === 0
  errorText.value = ''
  try {
    const result = await listExamRequirements(auth.accessToken as string)
    items.value = result.items
    if (highlightId.value && !autoOpened) {
      const target = items.value.find((item) => item.id === highlightId.value)
      if (target) {
        autoOpened = true
        uni.navigateTo({ url: `/pages-exam/detail?id=${target.id}` })
      }
    }
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '考核列表加载失败'
  } finally {
    loading.value = false
  }
}

function openItem(item: ExamRequirementCard) {
  uni.navigateTo({ url: `/pages-exam/detail?id=${item.id}` })
}

function goTaskHall() {
  uni.navigateTo({ url: '/pages/tasks/index' })
}

onLoad(async (query) => {
  highlightId.value = typeof query?.requirement === 'string' ? query.requirement : ''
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

onShow(() => {
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <template v-else>
      <view class="hero">
        <text class="hero-kicker">TRAINING · EXAM</text>
        <text class="hero-title">培训考核中心</text>
        <text class="hero-copy">完成指定课程与文本学习，通过考试后即可解锁对应分类任务的接单资格。</text>
      </view>

      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="errorText" class="empty">
        <text class="empty-title">{{ errorText }}</text>
        <view class="btn ghost" @click="load">重新加载</view>
      </view>
      <view v-else-if="!items.length" class="empty">
        <text class="empty-title">暂无培训考核</text>
        <text class="empty-copy">当前没有需要参加的考核，可直接去任务大厅接单。</text>
        <view class="btn ghost" @click="goTaskHall">去任务大厅</view>
      </view>
      <view v-else class="list">
        <view v-for="item in items" :key="item.id" class="card" @click="openItem(item)">
          <view class="card-head">
            <view class="chip">{{ item.category_label }}</view>
            <text :class="['status', item.status]">{{ statusText[item.status] || '待完成' }}</text>
          </view>
          <text class="title">{{ item.title }}</text>
          <text v-if="item.description" class="desc">{{ item.description }}</text>
          <view class="meta">
            <text class="meta-item">试卷：{{ item.paper.title }}</text>
            <text class="meta-item">及格 {{ item.paper.pass_score }} 分</text>
            <text class="meta-item">限时 {{ item.paper.duration_minutes }} 分钟</text>
          </view>
          <view v-if="item.learning.required && item.learning.total > 0" class="learn">
            <view class="bar"><view class="bar-inner" :style="{ width: `${Math.round((item.learning.completed / item.learning.total) * 100)}%` }" /></view>
            <text class="learn-text">学习 {{ item.learning.completed }}/{{ item.learning.total }}</text>
          </view>
          <view class="card-foot">
            <text class="attempts">剩余考试次数 {{ item.attempts_left }}</text>
            <view class="go">{{ actionText(item) }} ›</view>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --green-soft: #E7F9EF; --ink: #10213A; --muted: #748099; --line: #E7EAEE; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.hero { padding: 36rpx 32rpx; border-radius: 24rpx; background: linear-gradient(135deg, #0BBF63 0%, #08A152 100%); color: #fff; }
.hero-kicker { display: block; font-size: 20rpx; letter-spacing: 4rpx; opacity: 0.78; }
.hero-title { display: block; margin-top: 12rpx; font-size: 42rpx; font-weight: 800; }
.hero-copy { display: block; margin-top: 12rpx; font-size: 25rpx; line-height: 1.6; opacity: 0.9; }
.hint { padding: 90rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty { margin-top: 24rpx; padding: 90rpx 40rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); }
.empty-copy { display: block; margin: 16rpx 0 32rpx; font-size: 25rpx; line-height: 1.6; color: var(--muted); }
.btn { height: 84rpx; line-height: 84rpx; border-radius: 42rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { margin: 0 60rpx; background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
.list { margin-top: 24rpx; display: flex; flex-direction: column; gap: 20rpx; }
.card { padding: 28rpx; border-radius: 24rpx; background: #fff; box-shadow: 0 8rpx 24rpx rgba(16, 33, 58, 0.05); }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.chip { padding: 6rpx 18rpx; border-radius: 999rpx; background: var(--green-soft); color: var(--green-deep); font-size: 22rpx; font-weight: 700; }
.status { font-size: 23rpx; font-weight: 700; color: var(--muted); }
.status.passed { color: var(--green-deep); }
.status.learning { color: #F2620A; }
.status.locked { color: #98A2B3; }
.title { display: block; margin-top: 18rpx; font-size: 32rpx; font-weight: 800; color: var(--ink); }
.desc { display: block; margin-top: 10rpx; font-size: 25rpx; line-height: 1.6; color: var(--muted); }
.meta { margin-top: 16rpx; display: flex; flex-wrap: wrap; gap: 12rpx; }
.meta-item { padding: 6rpx 14rpx; border-radius: 10rpx; background: #F6F8FA; color: #667085; font-size: 22rpx; }
.learn { margin-top: 20rpx; display: flex; align-items: center; gap: 16rpx; }
.bar { flex: 1; height: 12rpx; border-radius: 999rpx; background: #EEF1F4; overflow: hidden; }
.bar-inner { height: 100%; border-radius: 999rpx; background: var(--green); }
.learn-text { font-size: 22rpx; color: var(--muted); }
.card-foot { margin-top: 22rpx; display: flex; align-items: center; justify-content: space-between; }
.attempts { font-size: 22rpx; color: var(--muted); }
.go { font-size: 26rpx; font-weight: 800; color: var(--green-deep); }
</style>
