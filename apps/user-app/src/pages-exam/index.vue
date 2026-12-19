<script setup lang="ts">
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleContextHeader from '@/components/circle/CircleContextHeader.vue'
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
    const result = await listExamRequirements(auth.accessToken as string, fromCircle.value)
    items.value = result.items
    if (highlightId.value && !autoOpened) {
      const target = items.value.find((item) => item.id === highlightId.value)
      if (target) {
        autoOpened = true
        uni.navigateTo({ url: `/pages-exam/detail?id=${target.id}${fromCircle.value ? '&from=circle' : ''}` })
      }
    }
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '考核列表加载失败'
  } finally {
    loading.value = false
  }
}

function openItem(item: ExamRequirementCard) {
  uni.navigateTo({ url: `/pages-exam/detail?id=${item.id}${fromCircle.value ? '&from=circle' : ''}` })
}

function goTaskHall() {
  uni.navigateTo({ url: '/pages/tasks/index' })
}

const fromCircle = ref(false)
const historyExpanded = ref(false)
const scores = computed(() => items.value.flatMap(item => (item.history ?? []).map(record => ({
  ...record, requirement: item.id, title: item.title,
}))).sort((a, b) => b.submitted_at.localeCompare(a.submitted_at)))
function openScore(attempt: string, requirement: string) {
  uni.navigateTo({ url: '/pages-exam/result?from=circle&attempt=' + encodeURIComponent(attempt) + '&requirement=' + encodeURIComponent(requirement) })
}
onLoad(async (query) => {
  fromCircle.value = query?.from === 'circle'
  if (fromCircle.value) uni.setNavigationBarTitle({ title: '圈内考试' })
  highlightId.value = typeof query?.requirement === 'string' ? query.requirement : ''
  await modules.ensureReady()
  if (!moduleEnabled.value) {
    loading.value = false
    return
  }
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin(fromCircle.value ? '/pages-exam/index?from=circle' : '/pages-exam/index')
    return
  }
  await load()
})

onShow(() => {
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated) void load()
})
</script>

<template>
  <view class="page" :class="{ 'circle-exam': fromCircle }">
    <image v-if="fromCircle" class="exam-sky" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <CircleContextHeader v-if="fromCircle" label="我的圈子" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <template v-else>
      <view v-if="!fromCircle" class="hero">
        <text class="hero-kicker">{{ fromCircle ? '圈内考试' : 'TRAINING · EXAM' }}</text>
        <text class="hero-title">{{ fromCircle ? '学习与考核' : '培训考核中心' }}</text>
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
        <view v-if="fromCircle" class="exam-section"><image src="/static/circle-ui/02/q_note.png" mode="aspectFit" />考试列表</view>
        <view v-for="item in items" :key="item.id" class="card" @click="openItem(item)">
          <view class="card-head">
            <view class="chip">{{ item.category_label }}</view>
            <text :class="['status', item.status]">{{ statusText[item.status] || '待完成' }}</text>
          </view>
          <image v-if="fromCircle" class="exam-art" src="/static/circle-ui/04/clipboard.png" mode="aspectFit" />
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
      <view v-if="fromCircle && !loading && !errorText" class="score-map">
        <view class="history-head"><view class="exam-section"><image src="/static/circle-ui/02/q_task.png" mode="aspectFit" />历史成绩</view><text v-if="scores.length > 3" @click="historyExpanded = !historyExpanded">{{ historyExpanded ? '收起' : '查看更多 ›' }}</text></view>
        <view v-for="entry in scores.slice(0, historyExpanded ? scores.length : 3)" :key="entry.id" class="history-entry" @click="openScore(entry.id, entry.requirement)">
          <image class="history-icon" src="/static/circle-ui/02/q_note.png" mode="aspectFit" /><view>{{ entry.title }}<text>{{ entry.submitted_at.slice(0, 16).replace('T', ' ') }}</text></view>
          <text>{{ entry.score }} 分 ›</text>
        </view>
        <text v-if="!scores.length" class="history-note">交卷后可在这里查看成绩和解析</text>
      </view>
    </template>
    <CircleTabBar v-if="fromCircle" current="home" allow-reselect />
  </view>
</template>

<style scoped>
@import "./circle-exam.css";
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
.history-head,.history-entry {display:flex;align-items:center;justify-content:space-between;gap:16rpx;font-size:30rpx;font-weight:750}
.history-head text,.history-entry > text {color:#095aff;font-size:24rpx;flex:none}
.history-entry {font-size:26rpx;padding:18rpx 0;border-bottom:1rpx solid #edf1fa}
.history-entry view text,.history-note {display:block;font-size:22rpx;margin-top:8rpx;color:#657590;font-weight:400}
.circle-exam .list {background:#ffffffdc;border-radius:30rpx;padding:20rpx;gap:16rpx}
.exam-section {display:flex;align-items:center;gap:10rpx;font-size:34rpx;font-weight:800;color:#0b193a}
.exam-section image,.history-icon {width:54rpx;height:54rpx;flex:none}
.circle-exam .list .card {background:linear-gradient(120deg,#f4f6ff,#dbe5ff);padding:22rpx;box-shadow:none;border-radius:24rpx}
.circle-exam .card .title {font-size:38rpx;font-weight:850;line-height:1.35;overflow-wrap:anywhere}
.circle-exam .card .exam-art {width:34%;height:202rpx;margin:18rpx 0 4rpx 12rpx}
.circle-exam .card .meta {display:flex;flex-direction:column;gap:9rpx;align-items:flex-start}
.circle-exam .meta-item {color:#2b4165;font-size:24rpx;overflow-wrap:anywhere}
.circle-exam .card-foot {clear:both;flex-direction:column;align-items:stretch;gap:14rpx;border:0;padding-top:10rpx}
.circle-exam .card-foot .go {text-align:center;line-height:48rpx;font-size:29rpx;font-weight:750;box-shadow:0 8rpx 20rpx #145eff26}
.circle-exam .history-entry view {flex:1;min-width:0;overflow-wrap:anywhere}
.circle-exam .history-entry > text {background:#eef3ff;padding:7rpx 18rpx;border-radius:30rpx;font-weight:750}
</style>
