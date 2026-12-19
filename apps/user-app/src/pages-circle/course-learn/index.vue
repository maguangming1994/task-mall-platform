<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="back">
          <text>‹</text>
          <text>课程学习</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions" />
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
      </view>

      <view v-if="loading" class="cl-skeleton">
        <view class="tm-skeleton cl-skel-player" />
        <view class="tm-skeleton cl-skel-list" />
      </view>

      <template v-else-if="lesson">
        <view class="cl-player">
          <view class="cl-stage">
            <video
              v-if="isVideo"
              :key="lesson.id"
              id="cl-video"
              class="cl-video"
              :src="lesson.media_url || ''"
              :initial-time="resumePosition"
              :controls="false"
              :show-center-play-btn="false"
              :enable-progress-gesture="false"
              object-fit="contain"
              @timeupdate="onTimeUpdate"
              @loadedmetadata="onMetaLoaded"
              @pause="onPause"
              @play="playing = true"
              @ended="onEnded"
            />
            <template v-else>
              <image class="cl-stage-books" src="/static/circle-ui/05/learn-books.png" mode="aspectFit" />
              <image class="cl-stage-teacher" src="/static/circle-ui/05/teacher.png" mode="aspectFit" />
              <view class="cl-stage-copy">
                <view class="cl-stage-chip">
                  <text>{{ courseTitle || '圈内课程' }}</text>
                </view>
                <text class="cl-stage-title">{{ chapterTitle }}</text>
                <view class="cl-stage-points">
                  <view v-for="(point, index) in points" :key="index" class="cl-point">
                    <CircleIcon class="cl-point-icon" name="check-circle-brand" />
                    <text class="cl-point-text">{{ point }}</text>
                  </view>
                </view>
              </view>
            </template>
          </view>

          <view class="cl-bar">
            <view v-if="isVideo" class="cl-bar-btn" @click="togglePlay">
              <CircleIcon class="cl-bar-btn-icon" :name="playIcon" />
            </view>
            <text class="cl-bar-time">{{ timeLabel }}</text>
            <view class="cl-bar-track" @click="onSeekTap">
              <view class="cl-bar-fill" :style="{ width: `${progressPercent}%` }" />
              <view class="cl-bar-knob" :style="{ left: `${progressPercent}%` }" />
            </view>
            <template v-if="isVideo">
              <text class="cl-bar-rate" @click="cycleRate">{{ rateLabel }}</text>
              <view class="cl-bar-icon-btn" @click="togglePip">
                <CircleIcon class="cl-bar-icon" name="pip-white" />
              </view>
              <view class="cl-bar-icon-btn" @click="toggleFullscreen">
                <CircleIcon class="cl-bar-icon" name="expand-white" />
              </view>
            </template>
            <text v-else class="cl-bar-type">{{ lesson.type === 'article' ? '图文讲义' : lesson.type === 'quiz' ? '章节测验' : '视频暂不可用' }}</text>
          </view>
        </view>

        <text class="cl-heading">{{ chapterTitle }}</text>

        <view v-if="lesson.type === 'article'" class="cl-article">
          <text class="cl-article-title">{{ lesson.title }}</text>
          <rich-text v-if="lesson.content" :nodes="lesson.content" />
          <text v-else>本节暂无讲义</text>
          <text class="cl-read" @click="markArticleRead">{{ lesson.completed ? '✓ 本节已学' : '标记本节已学' }}</text>
        </view>

        <view class="cl-tabs">
          <view class="cl-tab" :class="{ on: tab === 'chapters' }" @click="tab = 'chapters'">
            <text>章节</text>
            <view v-if="tab === 'chapters'" class="cl-tab-line" />
          </view>
          <view class="cl-tab" :class="{ on: tab === 'notes' }" @click="tab = 'notes'">
            <text>笔记</text>
            <view v-if="tab === 'notes'" class="cl-tab-line" />
          </view>
        </view>

        <view v-if="tab === 'chapters'" class="cl-lessons">
          <view
            v-for="(item, index) in chapterLessons"
            :key="item.id"
            class="cl-lesson"
            :class="{ on: item.id === lesson.id }"
            @click="selectLesson(item.id)"
          >
            <CircleIcon
              class="cl-lesson-icon"
              :name="item.id === lesson.id ? 'play-circle-brand' : 'play-circle-muted'"
            />
            <text class="cl-lesson-title">{{ lessonLabel(index) }} {{ item.title }}</text>
            <text class="cl-lesson-time">{{ formatDuration(item.duration_seconds) }}</text>
          </view>
        </view>

        <view class="cl-note-card">
          <view class="cl-note-head">
            <CircleIcon class="cl-note-icon" name="note-ink" />
            <text class="cl-note-title">课堂笔记（{{ notes.length }}）</text>
            <view class="cl-note-add" @click="openNoteEditor">
              <CircleIcon class="cl-note-pen" name="pen-line-brand" />
              <text>记笔记</text>
            </view>
          </view>
          <view v-if="notesLoading" class="cl-note-empty">正在加载笔记…</view>
          <view v-else-if="!notes.length" class="cl-note-empty">暂无笔记，点击右上角「记笔记」随堂记录要点。</view>
          <view v-else class="cl-note-list">
            <view v-for="note in notes" :key="note.id" class="cl-note-item">
              <text class="cl-note-content">{{ note.content }}</text>
              <text class="cl-note-time">{{ noteTime(note.created_at) }}</text>
            </view>
          </view>
        </view>

        <view class="cl-spacer" />

        <view class="cl-cta">
          <view class="cl-cta-btn" @click="goNext">
            <text>{{ nextLabel }}</text>
            <text class="cl-cta-chev">›</text>
          </view>
        </view>
      </template>

      <view v-else class="cl-empty">
        <text class="cl-empty-title">{{ auth.accessToken ? '没有可学习的内容' : '登录后继续学习' }}</text>
        <text class="cl-empty-note">{{ auth.accessToken ? '请返回课程详情确认课程目录。' : '需要登录并报名课程后才能进入学习页。' }}</text>
        <view class="cl-empty-btn" @click="auth.accessToken ? openDetail() : toLogin()">
          {{ auth.accessToken ? '返回课程详情' : '去登录' }}
        </view>
      </view>
    </view>
    <CircleTabBar current="courses" />

    <view v-if="noteEditorVisible" class="cl-mask" @click="noteEditorVisible = false">
      <view class="cl-sheet" @click.stop>
        <text class="cl-sheet-title">记笔记</text>
        <textarea
          v-model="noteDraft"
          class="cl-sheet-input"
          :maxlength="500"
          placeholder="记录本节课的要点、疑问或自己的理解…"
          placeholder-class="cl-sheet-ph"
        />
        <view class="cl-sheet-actions">
          <view class="cl-sheet-cancel" @click="noteEditorVisible = false">取消</view>
          <view class="cl-sheet-save" :class="{ disabled: !noteDraft.trim() || savingNote }" @click="saveNote">
            {{ savingNote ? '保存中…' : '保存笔记' }}
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import { computed, getCurrentInstance, ref } from 'vue'
import { onHide, onLoad, onReady, onUnload } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { getCircleCourse, type CircleCourseDetail } from '@/api/circles'
import {
  createLessonNote,
  getEnrollmentOutline,
  listLessonNotes,
  saveLessonProgress,
  type CourseChapter,
  type CourseLesson,
  type LessonNote,
} from '@/api/courses'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const auth = useAuthStore()
const circleStore = useCircleStore()

const enrollmentId = ref('')
const courseId = ref('')
const entryLessonId = ref<number | null>(null)
const chapters = ref<CourseChapter[]>([])
const courseTitle = ref('')
const activeLessonId = ref<number | null>(null)
const tab = ref<'chapters' | 'notes'>('chapters')
const loading = ref(true)

const playing = ref(false)
const position = ref(0)
const duration = ref(0)
const rates = [1, 1.25, 1.5, 2]
const rateIndex = ref(0)

const notes = ref<LessonNote[]>([])
const notesLoading = ref(false)
const noteEditorVisible = ref(false)
const noteDraft = ref('')
const savingNote = ref(false)
const trackRect = ref<{ left: number; width: number } | null>(null)

const lessons = computed<CourseLesson[]>(() => chapters.value.flatMap((chapter) => chapter.lessons || []))
const lesson = computed<CourseLesson | null>(() => {
  if (!activeLessonId.value) return lessons.value[0] ?? null
  return lessons.value.find((item) => item.id === activeLessonId.value) ?? lessons.value[0] ?? null
})
const chapter = computed<CourseChapter | null>(() => {
  const current = lesson.value
  if (!current) return null
  return chapters.value.find((item) => (item.lessons || []).some((entry) => entry.id === current.id)) ?? null
})
const chapterTitle = computed(() => chapter.value?.title || lesson.value?.title || '课程学习')
const chapterLessons = computed<CourseLesson[]>(() => chapter.value?.lessons || [])
const isVideo = computed(() => lesson.value?.type === 'video' && Boolean(lesson.value?.media_url))
const playIcon = computed(() => (isVideo.value && playing.value ? 'pause-white' : 'play-white'))
const rateLabel = computed(() => `${rates[rateIndex.value]}x`)

const points = computed(() => {
  const content = (lesson.value?.content || '').replace(/<[^>]+>/g, '\n')
  const lines = content
    .split(/\n+/)
    .map((line) => line.trim())
    .filter(Boolean)
  if (!lines.length) {
    return ['跟读本节重点内容', '完成随堂练习巩固', '整理笔记留待复习']
  }
  return lines.slice(0, 3).map(line => line.length > 16 ? line.slice(0, 16) + '…' : line)
})

const progressPercent = computed(() => {
  if (!isVideo.value) return lesson.value?.completed ? 100 : 0
  if (!duration.value) return 0
  return Math.min(100, Math.round((position.value / duration.value) * 100))
})

const timeLabel = computed(() => {
  if (!isVideo.value) {
    const minutes = Math.max(1, Math.round((lesson.value?.duration_seconds || 0) / 60))
    return `图文 · 约 ${minutes} 分钟`
  }
  return `${formatDuration(position.value)} / ${formatDuration(duration.value || lesson.value?.duration_seconds || 0)}`
})

const nextLesson = computed(() => {
  const list = lessons.value
  const index = list.findIndex((item) => item.id === lesson.value?.id)
  return index >= 0 ? list[index + 1] ?? null : null
})
const nextLabel = computed(() => {
  const mark = lesson.value?.type === 'article' && !lesson.value.completed
  if (!nextLesson.value) return mark ? '标记已学并返回课程详情' : '返回课程详情'
  return mark ? '标记已学并进入下一节' : `下一节：${nextLesson.value.title}`
})

onLoad((options) => {
  const params = (options || {}) as Record<string, string>
  enrollmentId.value = params.enrollment || ''
  courseId.value = params.course || ''
  entryLessonId.value = params.lesson ? Number(params.lesson) || null : null
  if (!ensureCircleEntry()) return
  void load()
})

onReady(() => {
  measureTrack()
})

async function load() {
  if (!enrollmentId.value || !auth.accessToken) {
    loading.value = false
    return
  }
  try {
    const result = await getEnrollmentOutline(enrollmentId.value, auth.accessToken)
    courseTitle.value = result.course.title
    chapters.value = result.course.chapters
    const entry = entryLessonId.value
      ? lessons.value.find((item) => item.id === entryLessonId.value)
      : undefined
    const resume = lessons.value.find(item => item.id === result.enrollment?.resume_lesson_id && !item.completed)
    const first = entry ?? resume ?? lessons.value.find(item => !item.completed) ?? lessons.value[0]
    activeLessonId.value = first?.id ?? null
    resumePosition.value = first?.completed ? 0 : first?.position_seconds ?? 0
    position.value = resumePosition.value
    lastReported = position.value
    duration.value = first?.duration_seconds ?? 0
    await loadNotes()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '学习数据加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

let notesRequest = 0
async function loadNotes() {
  const request = ++notesRequest
  notes.value = []
  const current = lesson.value
  if (!current || !auth.accessToken) {
    notes.value = []
    return
  }
  notesLoading.value = true
  try {
    const result = await listLessonNotes(enrollmentId.value, current.id, auth.accessToken)
    if (request === notesRequest) notes.value = result.items
  } catch {
    if (request === notesRequest) uni.showToast({ title: '笔记加载失败', icon: 'none' })
  } finally {
    if (request === notesRequest) notesLoading.value = false
  }
}

function lessonLabel(index: number) {
  const chapterIndex = chapters.value.findIndex((item) => (item.lessons || []).some((entry) => entry.id === lesson.value?.id))
  const prefix = chapterIndex >= 0 ? chapterIndex + 1 : 1
  return `${prefix}.${index + 1}`
}
function formatDuration(seconds: number) {
  if (!Number.isFinite(seconds)) return "--:--"
  const value = Math.max(0, Math.round(seconds))
  const mm = Math.floor(value / 60)
  const ss = value % 60
  return `${String(mm).padStart(2, '0')}:${String(ss).padStart(2, '0')}`
}

const playerInstance = getCurrentInstance()
function videoContext() {
  return uni.createVideoContext('cl-video', playerInstance?.proxy as never)
}

function togglePlay() {
  if (!isVideo.value) return
  if (playing.value) {
    videoContext().pause()
    playing.value = false
    return
  }
  videoContext().play()
  playing.value = true
}

const marking = ref(false)
async function markArticleRead() {
  const current = lesson.value
  if (marking.value || !current || current.type !== 'article' || current.completed || !auth.accessToken) return
  marking.value = true
  try {
    await saveLessonProgress(enrollmentId.value, current.id, 0, 0, auth.accessToken)
    current.completed = true
    uni.showToast({ title: '已标记本节为已学', icon: 'none' })
  } catch {
    uni.showToast({ title: '学习进度保存失败，请重试', icon: 'none' })
  } finally {
    marking.value = false
  }
}

const resumePosition = ref(0)
let lastReported = 0
function onTimeUpdate(event: Event) {
  const detail = (event as unknown as { detail?: { currentTime?: number; duration?: number } }).detail || {}
  if (typeof detail.currentTime === 'number') position.value = detail.currentTime
  if (typeof detail.duration === 'number' && detail.duration > 0) duration.value = detail.duration
  if (playing.value && position.value - lastReported >= 5) {
    lastReported = position.value
    void reportProgress()
  }
}

let resumed = false
function onMetaLoaded(event: Event) {
  const detail = (event as unknown as { detail?: { duration?: number } }).detail || {}
  if (typeof detail.duration === 'number' && detail.duration > 0) duration.value = detail.duration
  // 续播：按上次上报的进度定位，避免进度条显示 60% 而视频从头播放
  if (!resumed && resumePosition.value > 0 && resumePosition.value < (duration.value || 0) - 1) {
    resumed = true
    videoContext().seek(resumePosition.value)
  }
}

function onPause() {
  playing.value = false
  void reportProgress()
}
onHide(onPause)
onUnload(onPause)

function onEnded() {
  if (duration.value > 0) position.value = duration.value
  playing.value = false
  void reportProgress(true)
}

async function reportProgress(force = false) {
  const current = lesson.value
  if (!current || !isVideo.value || !auth.accessToken) return
  const total = duration.value || current.duration_seconds || 0
  const seconds = Math.round(position.value)
  // 无法定位的媒体可能从头播放，不能用开头几秒覆盖原有续播点。
  if (!force && seconds < resumePosition.value) return
  if (total <= 0 || seconds <= 0 || (!force && current.position_seconds === seconds)) return
  const previous = current.position_seconds
  current.position_seconds = seconds
  try {
    const result = await saveLessonProgress(enrollmentId.value, current.id, Math.round(position.value), Math.round(total), auth.accessToken)
    current.completed = current.completed || result.completed
  } catch {
    if (current.position_seconds === seconds) current.position_seconds = previous
  }
}

function onSeekTap(event: Event) {
  if (!isVideo.value || !duration.value) return
  const payload = event as unknown as {
    clientX?: number
    detail?: { x?: number; clientX?: number }
    touches?: Array<{ clientX?: number }>
  }
  const x = payload.clientX ?? payload.detail?.clientX ?? payload.detail?.x ?? payload.touches?.[0]?.clientX
  if (typeof x !== 'number' || !trackRect.value) return
  const ratio = Math.min(1, Math.max(0, (x - trackRect.value.left) / trackRect.value.width))
  position.value = Math.round(duration.value * ratio)
  videoContext().seek(position.value)
}

function measureTrack() {
  const instance = getCurrentInstance()
  uni.createSelectorQuery()
    .in(instance?.proxy as never)
    .select('.cl-bar-track')
    .boundingClientRect((rect) => {
      const box = rect as { left?: number; width?: number } | null
      if (box && typeof box.left === 'number' && typeof box.width === 'number' && box.width > 0) {
        trackRect.value = { left: box.left, width: box.width }
      }
    })
    .exec()
}

function cycleRate() {
  rateIndex.value = (rateIndex.value + 1) % rates.length
  const doc = (globalThis as unknown as { document?: Document }).document
  const node = doc?.querySelector('#cl-video video') as HTMLVideoElement | null
  if (node) {
    node.playbackRate = rates[rateIndex.value]
  } else {
    uni.showToast({ title: '当前环境不支持倍速播放', icon: 'none' })
  }
}

function togglePip() {
  const doc = (globalThis as unknown as { document?: Document }).document
  const node = doc?.querySelector('#cl-video video') as HTMLVideoElement | null
  const target = node as (HTMLVideoElement & { requestPictureInPicture?: () => Promise<unknown> }) | null
  if (target?.requestPictureInPicture) {
    void target.requestPictureInPicture().catch(() => {
      uni.showToast({ title: '画中画启动失败', icon: 'none' })
    })
    return
  }
  uni.showToast({ title: '当前环境不支持画中画', icon: 'none' })
}

function toggleFullscreen() {
  if (!isVideo.value) return
  videoContext().requestFullScreen()
}

async function selectLesson(id: number) {
  if (lesson.value?.id === id || savingNote.value || advancing.value) return
  if (playing.value) {
    videoContext().pause()
    playing.value = false
  }
  void reportProgress()
  activeLessonId.value = id
  resumed = false
  const target = lessons.value.find((item) => item.id === id)
  resumePosition.value = target?.completed ? 0 : target?.position_seconds ?? 0
  position.value = resumePosition.value
  lastReported = position.value
  duration.value = target?.duration_seconds ?? 0
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  await loadNotes()
}

function openNoteEditor() {
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!lesson.value) return
  noteDraft.value = ''
  noteEditorVisible.value = true
}

async function saveNote() {
  const current = lesson.value
  const content = noteDraft.value.trim()
  if (!current || !content || savingNote.value || !auth.accessToken) return
  savingNote.value = true
  try {
    const result = await createLessonNote(enrollmentId.value, current.id, content, auth.accessToken)
    if (lesson.value?.id !== current.id) return
    if (notesLoading.value) await loadNotes()
    else notes.value = [result.note, ...notes.value]
    noteEditorVisible.value = false
    noteDraft.value = ''
    uni.showToast({ title: '笔记已保存', icon: 'none' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败，请重试', icon: 'none' })
  } finally {
    savingNote.value = false
  }
}

function noteTime(value: string | null) {
  if (!value) return ''
  const time = new Date(value.replace(' ', 'T'))
  if (Number.isNaN(time.getTime())) return value.slice(5, 16)
  const mm = String(time.getMonth() + 1).padStart(2, '0')
  const dd = String(time.getDate()).padStart(2, '0')
  const hh = String(time.getHours()).padStart(2, '0')
  const mi = String(time.getMinutes()).padStart(2, '0')
  return `${mm}-${dd} ${hh}:${mi}`
}

const advancing = ref(false)
async function goNext() {
  if (advancing.value) return
  const current = lesson.value
  if (current?.type === 'article' && !current.completed) {
    advancing.value = true
    try { await markArticleRead() } finally { advancing.value = false }
    if (!current.completed || current.id !== lesson.value?.id) return
  }
  if (nextLesson.value) {
    void selectLesson(nextLesson.value.id)
    return
  }
  openDetail()
}

function openDetail() {
  const circle = circleStore.circle
  if (!circle || !courseId.value) {
    uni.reLaunch({ url: '/pages-circle/courses/index' })
    return
  }
  uni.redirectTo({ url: `/pages-circle/course-detail/index?id=${encodeURIComponent(courseId.value)}` })
}

function toLogin() {
  uni.navigateTo({ url: '/pages/login/index' })
}

function back() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages-circle/courses/index' })
}
</script>

<style scoped>
@import "../circle-ui.css";

.cl-skeleton { margin-top: 30rpx; }
.cl-skel-player { height: 378rpx; border-radius: 32rpx; }
.cl-skel-list { height: 300rpx; margin-top: 22rpx; border-radius: 32rpx; }

.cl-player {
  margin-top: 30rpx;
  padding: 12rpx;
  border-radius: 34rpx;
  background: linear-gradient(150deg, #5d6d92 0%, #38445f 46%, #262f45 100%);
  box-shadow: 0 18rpx 38rpx rgba(24, 38, 74, .28);
}
.cl-stage {
  position: relative;
  overflow: hidden;
  height: 336rpx;
  border-radius: 26rpx;
  background: linear-gradient(146deg, #dfe7fb 0%, #e9edfd 52%, #f2f4fe 100%);
}
.cl-video { width: 100%; height: 100%; }
.cl-stage-books {
  position: absolute;
  bottom: 0;
  left: 12rpx;
  width: 164rpx;
  height: 161rpx;
}
.cl-stage-teacher {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 246rpx;
  height: 249rpx;
}
.cl-stage-copy { position: relative; z-index: 1; padding: 26rpx 0 0 26rpx; }
.cl-stage-chip {
  display: inline-flex;
  height: 42rpx;
  padding: 0 18rpx;
  align-items: center;
  border-radius: 10rpx;
  background: #2f7bff;
  color: #fff;
  font-size: 21rpx;
  font-weight: 700;
}
.cl-stage-title {
  display: block;
  width: 62%;
  margin-top: 16rpx;
  color: #101c3a;
  font-size: 42rpx;
  font-weight: 800;
  line-height: 1.25;
}
.cl-stage-points { display: flex; margin-top: 14rpx; padding-left: 88rpx; flex-direction: column; gap: 8rpx; }
.cl-point { display: flex; align-items: center; gap: 10rpx; }
.cl-point-icon { width: 26rpx; height: 26rpx; }
.cl-point-text { color: #22314f; font-size: 22rpx; }

.cl-bar { display: flex; height: 76rpx; padding: 0 10rpx; align-items: center; gap: 12rpx; }
.cl-bar-btn { display: flex; width: 36rpx; height: 36rpx; align-items: center; justify-content: center; flex: none; }
.cl-bar-btn-icon { width: 30rpx; height: 30rpx; }
.cl-bar-time { flex: none; color: rgba(255, 255, 255, .82); font-size: 21rpx; }
.cl-bar-track { position: relative; height: 6rpx; flex: 1; border-radius: 999rpx; background: rgba(255, 255, 255, .26); }
.cl-bar-fill { position: absolute; top: 0; bottom: 0; left: 0; border-radius: 999rpx; background: #4a8bff; }
.cl-bar-knob {
  position: absolute;
  top: -6rpx;
  width: 18rpx;
  height: 18rpx;
  margin-left: -9rpx;
  border-radius: 50%;
  background: #fff;
}
.cl-bar-rate { flex: none; color: rgba(255, 255, 255, .9); font-size: 20rpx; font-weight: 600; }
.cl-bar-icon-btn { display: flex; width: 34rpx; height: 34rpx; align-items: center; justify-content: center; flex: none; }
.cl-bar-icon { width: 26rpx; height: 26rpx; }
.cl-bar-type { flex: none; color: rgba(255, 255, 255, .82); font-size: 20rpx; }

.cl-heading { display: block; margin-top: 30rpx; color: #0d1b3e; font-size: 38rpx; font-weight: 800; }

.cl-tabs { display: flex; margin-top: 18rpx; }
.cl-tab {
  position: relative;
  display: flex;
  height: 68rpx;
  align-items: center;
  flex: 1;
  justify-content: center;
  color: #5b6a83;
  font-size: 28rpx;
  font-weight: 600;
}
.cl-tab.on { color: #0b5bff; font-weight: 800; }
.cl-tab-line {
  position: absolute;
  bottom: 4rpx;
  width: 48rpx;
  height: 6rpx;
  border-radius: 999rpx;
  background: #0b5bff;
}

.cl-lessons {
  margin-top: 8rpx;
  padding: 8rpx 12rpx;
  border-radius: 26rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.cl-lesson { display: flex; padding: 16rpx 12rpx; align-items: center; gap: 14rpx; border-radius: 18rpx; }
.cl-lesson.on { background: #eaf2ff; }
.cl-lesson-icon { width: 40rpx; height: 40rpx; }
.cl-lesson-title {
  overflow: hidden;
  min-width: 0;
  flex: 1;
  color: #16233b;
  font-size: 26rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.cl-lesson.on .cl-lesson-title { font-weight: 800; }
.cl-lesson-time { flex: none; color: #7a89a3; font-size: 22rpx; }

.cl-note-card {
  margin-top: 22rpx;
  padding: 26rpx 26rpx 22rpx;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.cl-note-head { display: flex; align-items: center; gap: 10rpx; }
.cl-note-icon { width: 32rpx; height: 32rpx; }
.cl-note-title { flex: 1; color: #16233b; font-size: 30rpx; font-weight: 800; }
.cl-note-add { display: flex; align-items: center; gap: 6rpx; color: #0b5bff; font-size: 24rpx; font-weight: 700; }
.cl-note-pen { width: 28rpx; height: 28rpx; }
.cl-note-empty { padding: 26rpx 0 12rpx; color: #8b99b0; font-size: 23rpx; text-align: center; }
.cl-note-list { display: flex; margin-top: 18rpx; flex-direction: column; gap: 14rpx; }
.cl-note-item { padding: 18rpx 20rpx; border-radius: 20rpx; background: #f7f9fd; }
.cl-note-content { display: block; color: #22314f; font-size: 25rpx; line-height: 1.6; }
.cl-note-time { display: block; margin-top: 8rpx; color: #9aa9c0; font-size: 20rpx; }

.cl-spacer { height: 130rpx; }

.cl-cta {
  position: fixed;
  z-index: 900;
  right: 0;
  bottom: calc(112rpx + env(safe-area-inset-bottom));
  left: 0;
  padding: 16rpx 28rpx;
  background: linear-gradient(180deg, rgba(239, 244, 253, 0) 0%, #eff4fd 46%, #eff4fd 100%);
}
.cl-cta-btn {
  display: flex;
  height: 90rpx;
  align-items: center;
  justify-content: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 14rpx 30rpx rgba(11, 91, 255, .28);
  color: #fff;
  font-size: 29rpx;
  font-weight: 700;
}
.cl-cta-chev { font-size: 34rpx; }

.cl-mask {
  position: fixed;
  z-index: 1200;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  display: flex;
  align-items: flex-end;
  background: rgba(12, 22, 44, .42);
}
.cl-sheet {
  width: 100%;
  padding: 30rpx 30rpx calc(30rpx + env(safe-area-inset-bottom));
  border-radius: 34rpx 34rpx 0 0;
  background: #fff;
  box-sizing: border-box;
}
.cl-sheet-title { display: block; color: #0d1b3e; font-size: 34rpx; font-weight: 800; }
.cl-sheet-input {
  width: 100%;
  height: 220rpx;
  margin-top: 20rpx;
  padding: 20rpx;
  border-radius: 22rpx;
  background: #f5f8fe;
  color: #16233b;
  font-size: 26rpx;
  line-height: 1.6;
  box-sizing: border-box;
}
.cl-sheet-ph { color: #9aa9c0; font-size: 25rpx; }
.cl-sheet-actions { display: flex; margin-top: 24rpx; gap: 18rpx; }
.cl-sheet-cancel {
  display: flex;
  height: 84rpx;
  align-items: center;
  justify-content: center;
  flex: 1;
  border-radius: 999rpx;
  background: #f2f5fa;
  color: #5b6a83;
  font-size: 28rpx;
  font-weight: 700;
}
.cl-sheet-save {
  display: flex;
  height: 84rpx;
  align-items: center;
  justify-content: center;
  flex: 2;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  color: #fff;
  font-size: 28rpx;
  font-weight: 700;
}
.cl-sheet-save.disabled { opacity: .55; }

.cl-empty {
  display: flex;
  margin-top: 40rpx;
  padding: 70rpx 40rpx;
  align-items: center;
  flex-direction: column;
  gap: 14rpx;
  border-radius: 34rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.cl-empty-title { color: #0d1b3e; font-size: 32rpx; font-weight: 700; }
.cl-empty-note { color: #7a89a3; font-size: 25rpx; }
.cl-empty-btn {
  display: flex;
  height: 76rpx;
  margin-top: 10rpx;
  padding: 0 40rpx;
  align-items: center;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  color: #fff;
  font-size: 27rpx;
  font-weight: 700;
}

@media screen and (min-width: 768px) {
  .cl-cta { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); }
}
.cl-article {margin:24rpx 0;padding:28rpx;background:white;border-radius:24rpx;font-size:28rpx;line-height:1.8;overflow-wrap:anywhere;white-space:pre-wrap;color:#263957}
.cl-article-title,.cl-read {display:block;font-weight:700}
.cl-article-title {font-size:32rpx;margin-bottom:14rpx}
.cl-read {text-align:center;margin-top:24rpx;padding:14rpx;background:#edf4ff;border-radius:40rpx;color:#165af0}
</style>
