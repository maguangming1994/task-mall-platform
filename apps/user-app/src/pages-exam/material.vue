<script setup lang="ts">
import { computed, ref } from 'vue'
import { onHide, onLoad, onShow, onUnload } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { resolveApiAssetUrl } from '@/api/http'
import { richTextContent } from '@/utils/richText'
import { getExamMaterial, saveExamProgress, type ExamMaterialDetail } from '@/api/exam'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_exam'))
const materialId = ref('')
const material = ref<ExamMaterialDetail | null>(null)
const loading = ref(true)
const errorText = ref('')
const completed = ref(false)
const scrollPercent = ref(0)
const duration = ref(0)
const position = ref(0)
const saving = ref(false)
const dwellStart = ref(Date.now())
let lastReportAt = 0
let reportTimer: ReturnType<typeof setInterval> | null = null
let completionNotified = false

const isVideo = computed(() => Boolean(material.value?.media_url))
const contentHtml = computed(() => richTextContent(material.value?.content ?? ''))

async function load() {
  if (!auth.isAuthenticated || !materialId.value) return
  loading.value = true
  errorText.value = ''
  try {
    material.value = await getExamMaterial(materialId.value, auth.accessToken as string)
    completed.value = material.value.progress.completed
    scrollPercent.value = material.value.progress.scroll_percent
    position.value = material.value.progress.position_seconds
    duration.value = material.value.duration_seconds
    dwellStart.value = Date.now()
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '学习资料加载失败'
  } finally {
    loading.value = false
  }
}

async function report(force = false) {
  if (!material.value || !auth.accessToken || saving.value) return
  const now = Date.now()
  if (!force && now - lastReportAt < 5000) return
  lastReportAt = now
  saving.value = true
  try {
    const result = await saveExamProgress(
      material.value.id,
      {
        position_seconds: Math.floor(position.value),
        duration_seconds: Math.floor(duration.value || material.value.duration_seconds),
        scroll_percent: Math.floor(scrollPercent.value),
        dwell_seconds: Math.floor((now - dwellStart.value) / 1000),
      },
      auth.accessToken as string,
    )
    if (result.completed) {
      completed.value = true
      if (!completionNotified) {
        completionNotified = true
        uni.showToast({ title: '本节学习已完成', icon: 'success' })
      }
    }
  } catch {
    // 进度上报失败不打断学习，下次心跳重试
  } finally {
    saving.value = false
  }
}

function onTimeUpdate(event: Event) {
  const detail = (event as unknown as { detail: { currentTime: number; duration: number } }).detail
  position.value = detail.currentTime
  if (detail.duration > 0) duration.value = detail.duration
  void report()
}

function onEnded(event: Event) {
  const detail = (event as unknown as { detail: { duration: number } }).detail
  duration.value = detail.duration
  position.value = detail.duration
  void report(true)
}

function onScrollToLower() {
  scrollPercent.value = 100
  void report(true)
}

function startHeartbeat() {
  stopHeartbeat()
  reportTimer = setInterval(() => {
    if (isVideo.value) return
    const now = Date.now()
    if (!completed.value && scrollPercent.value > 0) void report(true)
    else if (now - lastReportAt >= 5000 && !completed.value) void report(true)
  }, 5000)
}

function stopHeartbeat() {
  if (reportTimer) {
    clearInterval(reportTimer)
    reportTimer = null
  }
}

function goBack() {
  uni.navigateBack()
}

const fromCircle = ref(false)
onLoad(async (query) => {
  fromCircle.value = query?.from === 'circle'
  materialId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value) {
    loading.value = false
    return
  }
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin(`/pages-exam/material?id=${materialId.value}${fromCircle.value ? '&from=circle' : ''}`)
    return
  }
  await load()
  startHeartbeat()
})

onShow(() => {
  dwellStart.value = Date.now()
  startHeartbeat()
})

onHide(() => {
  void report(true)
  stopHeartbeat()
})

onUnload(() => {
  void report(true)
  stopHeartbeat()
})
</script>

<template>
  <view class="page" :class="{ 'circle-exam': fromCircle }">
    <image v-if="fromCircle" class="exam-sky" src="/static/circle-pilot/sky.jpg" mode="scaleToFill" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_exam" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <view class="btn ghost" @click="load">重新加载</view>
    </view>
    <template v-else-if="material">
      <view class="head">
        <text class="kicker">{{ material.requirement.title }}</text>
        <text class="title">{{ material.title }}</text>
        <view class="progress">
          <view class="bar">
            <view class="bar-inner" :style="{ width: `${completed ? 100 : isVideo ? (duration ? Math.min(100, Math.round((position / duration) * 100)) : 0) : scrollPercent}%` }" />
          </view>
          <text class="progress-text">{{ completed ? '已完成' : isVideo ? '播放中' : '阅读中' }}</text>
        </view>
      </view>

      <view v-if="isVideo" class="video-wrap">
        <video
          class="video"
          :src="resolveApiAssetUrl(material.media_url)"
          :poster="material.cover_url ? resolveApiAssetUrl(material.cover_url) : undefined"
          controls
          @timeupdate="onTimeUpdate"
          @ended="onEnded"
        />
        <text class="tip">视频看到 90% 即视为完成本节学习。</text>
      </view>

      <scroll-view v-else scroll-y class="article-scroll" @scrolltolower="onScrollToLower">
        <view class="article">
          <rich-text v-if="contentHtml" :nodes="contentHtml" />
          <text v-else class="article-empty">{{ material.content || '暂无正文内容' }}</text>
        </view>
        <view class="article-end">— 已阅读到底部 —</view>
      </scroll-view>

      <view class="footer">
        <view v-if="completed" class="done">
          <text class="done-text">✓ 本节学习已完成</text>
          <view class="btn primary" @click="goBack">返回考核详情</view>
        </view>
        <view v-else class="tip-footer">
          <text>{{ isVideo ? '请完整观看视频，系统会自动记录进度。' : '请阅读全文，并在本页停留至少 15 秒。' }}</text>
          <view v-if="!isVideo" class="read-done" @click="onScrollToLower">我已阅读完</view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
@import "./circle-exam.css";
.page { --green: #0BBF63; --green-deep: #08A152; --green-soft: #E7F9EF; --ink: #10213A; --muted: #748099; --line: #E7EAEE; min-height: 100vh; background: #F4F6F8; padding-bottom: 180rpx; box-sizing: border-box; }
.hint { padding: 90rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty { margin: 24rpx; padding: 90rpx 40rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 80rpx; line-height: 80rpx; text-align: center; border-radius: 40rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
.btn.primary { background: var(--green); color: #fff; padding: 0 40rpx; }
.head { padding: 28rpx 24rpx 22rpx; background: #fff; }
.kicker { display: block; font-size: 22rpx; color: var(--green-deep); font-weight: 700; }
.title { display: block; margin-top: 10rpx; font-size: 34rpx; font-weight: 800; color: var(--ink); }
.progress { margin-top: 18rpx; display: flex; align-items: center; gap: 14rpx; }
.bar { flex: 1; height: 12rpx; border-radius: 999rpx; background: #EEF1F4; overflow: hidden; }
.bar-inner { height: 100%; border-radius: 999rpx; background: var(--green); transition: width 0.3s; }
.progress-text { font-size: 22rpx; color: var(--muted); }
.video-wrap { margin: 24rpx; border-radius: 20rpx; overflow: hidden; background: #000; }
.video { width: 100%; height: 420rpx; }
.tip { display: block; padding: 16rpx 20rpx; font-size: 22rpx; color: #98A2B3; background: #fff; }
.article-scroll { margin: 24rpx; height: calc(100vh - 360rpx); border-radius: 20rpx; background: #fff; }
.article { padding: 32rpx 30rpx; font-size: 28rpx; line-height: 1.8; color: #344054; word-break: break-word; }
.article-empty { color: var(--muted); }
.article-end { padding: 20rpx 0 40rpx; text-align: center; font-size: 22rpx; color: #B7C0CC; }
.footer { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 24rpx calc(20rpx + env(safe-area-inset-bottom)); background: rgba(255, 255, 255, 0.97); box-shadow: 0 -8rpx 24rpx rgba(16, 33, 58, 0.06); }
.done { display: flex; align-items: center; gap: 18rpx; }
.done-text { flex: 1; font-size: 26rpx; font-weight: 800; color: var(--green-deep); }
.tip-footer { font-size: 23rpx; line-height: 1.5; color: var(--muted); text-align: center; }
.read-done { margin-top: 12rpx; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: var(--green-soft); color: var(--green-deep); font-size: 26rpx; font-weight: 800; }
</style>
