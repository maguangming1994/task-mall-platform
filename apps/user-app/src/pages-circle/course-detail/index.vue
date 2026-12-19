<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="back">
          <text>‹</text>
          <text>课程详情</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions" />
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
      </view>

      <view v-if="loading" class="cd-skeleton">
        <view class="tm-skeleton cd-skel-cover" />
        <view class="tm-skeleton cd-skel-panel" />
      </view>

      <template v-else-if="course">
        <view class="cd-cover">
          <image class="cd-cover-art" src="/static/circle-ui/05/cover-books.png" mode="aspectFit" />
          <view class="cd-cover-copy">
            <text class="cd-cover-title">{{ course.title }}</text>
            <view class="cd-cover-chip">
              <text>{{ coverChip }}</text>
            </view>
          </view>
        </view>

        <view class="cd-panel">
          <text class="cd-title">{{ course.title }}</text>
          <view class="cd-chips">
            <text class="cd-chip cd-chip-brand">{{ priceLabel }}</text>
            <text class="cd-chip">{{ course.lesson_count }} 节</text>
          </view>

          <view class="cd-tutor">
            <image class="cd-avatar" src="/static/circle-ui/05/avatar-detail.png" mode="aspectFill" />
            <text class="cd-tutor-name">{{ course.tutor?.name || '课程讲师' }}</text>
            <text class="cd-tutor-role">课程讲师</text>
            <view class="cd-contact" @click="contactTutor">
              <CircleIcon class="cd-contact-icon" name="headphone-brand" />
              <text>联系讲师</text>
            </view>
          </view>

          <view class="cd-divider" />

          <text class="cd-h3">课程简介</text>
          <text class="cd-intro">{{ course.intro || '讲师还没有填写课程简介。' }}</text>

          <text class="cd-h3 cd-h3-dir">课程目录 <text class="cd-dir-count">（共 {{ course.chapters.length }} 节）</text></text>
          <view v-if="course.chapters.length" class="cd-chapters">
            <view
              v-for="(chapter, index) in course.chapters"
              :key="chapter.id"
              class="cd-chapter"
              :class="{ on: index === 0 }"
              @click="startChapter(chapter)"
            >
              <CircleIcon class="cd-chapter-icon" :name="index === 0 ? 'play-circle-brand' : 'play-circle-muted'" />
              <view class="cd-chapter-main">
                <text class="cd-chapter-title">{{ chapter.title || `第 ${index + 1} 节` }}</text>
                <text class="cd-chapter-note">时长 {{ chapterDuration(chapter) }}</text>
              </view>
              <text class="cd-chapter-chev">›</text>
            </view>
          </view>
          <text v-else class="cd-intro">讲师正在补充课程目录。</text>
        </view>

        <view class="cd-spacer" />

        <view class="cd-cta">
          <view class="cd-cta-btn" @click="startLearning()">
            <CircleIcon class="cd-cta-icon" name="play-white" />
            <text>{{ ctaLabel }}</text>
          </view>
        </view>
      </template>

      <view v-else class="cd-empty">
        <text class="cd-empty-title">课程不存在或已下架</text>
        <text class="cd-empty-note">可以返回课程列表看看其他课程。</text>
        <view class="cd-empty-btn" @click="back">返回课程列表</view>
      </view>
    </view>
    <CircleTabBar current="courses" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { getCircleCourse, type CircleCourseChapter, type CircleCourseDetail } from '@/api/circles'
import { enrollCourse } from '@/api/courses'
import { ensureChatConversation } from '@/api/chat'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const auth = useAuthStore()
const circleStore = useCircleStore()

const courseId = ref('')
const course = ref<CircleCourseDetail | null>(null)
const enrollmentId = ref<string | null>(null)
const loading = ref(true)
const submitting = ref(false)
const pendingLessonId = ref<number | null>(null)

const priceLabel = computed(() => {
  const value = course.value
  if (!value) return '免费'
  if (value.sale_type === 'points') return `${value.points_price} 积分`
  if (value.sale_type === 'cash') return `¥${(value.price_cents / 100).toFixed(2)}`
  return '免费'
})

const coverChip = computed(() => {
  const value = course.value
  if (!value) return '圈内课程'
  const text = (value.subtitle || value.summary || '').trim()
  if (!text) return '圈内课程'
  return text.length > 12 ? `${text.slice(0, 12)}…` : text
})

const ctaLabel = computed(() => {
  if (!course.value?.enrollment) return '开始学习'
  if (course.value.enrollment.status === 'completed') return '再学一遍'
  return course.value.enrollment.progress > 0 ? '继续学习' : '开始学习'
})

onLoad((options) => {
  courseId.value = String((options as Record<string, string> | undefined)?.id || '')
  if (!ensureCircleEntry()) return
  void load()
})

// 从平台支付页 / 学习页返回时刷新报名与进度，避免 CTA 停留在旧状态
let shownOnce = false
onShow(() => {
  if (!courseId.value) return
  if (!shownOnce) {
    shownOnce = true
    return
  }
  void load(true)
})

async function load(silent = false) {
  const circle = circleStore.circle
  if (!circle || !courseId.value) {
    loading.value = false
    return
  }
  if (!silent) loading.value = true
  try {
    const result = await getCircleCourse(circle.id, courseId.value, auth.accessToken || null)
    course.value = result.course
    enrollmentId.value = result.enrollment?.id ?? null
  } catch (error) {
    if (!silent) course.value = null
    uni.showToast({ title: error instanceof Error ? error.message : '课程加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function chapterDuration(chapter: CircleCourseChapter) {
  const total = (chapter.lessons || []).reduce((sum, lesson) => sum + (lesson.duration_seconds || 0), 0)
  return formatDuration(total)
}

function formatDuration(seconds: number) {
  const value = Math.max(0, Math.round(seconds))
  const mm = Math.floor(value / 60)
  const ss = value % 60
  return `${String(mm).padStart(2, '0')}:${String(ss).padStart(2, '0')}`
}

async function startLearning(lessonId?: number) {
  const circle = circleStore.circle
  const value = course.value
  if (!circle || !value || submitting.value) return
  // 只有从目录点击时才定位到指定小节，底部 CTA 始终从第一节开始
  pendingLessonId.value = lessonId ?? null

  if (enrollmentId.value) {
    openLearn(enrollmentId.value)
    return
  }
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (value.sale_type !== 'free') {
    // 积分 / 付费课程沿用平台课程的报名与支付流程
    uni.navigateTo({ url: `/pages-course/detail?id=${encodeURIComponent(value.id)}` })
    return
  }

  submitting.value = true
  try {
    const key = `circle-course-enroll-${value.id}-${Date.now()}`
    const result = await enrollCourse(value.id, { method: 'wallet', scene: 'circle_course' }, auth.accessToken as string, key)
    enrollmentId.value = result.enrollment.id
    if (course.value) {
      course.value.enrollment = {
        id: result.enrollment.id,
        status: result.enrollment.status,
        progress: result.enrollment.progress,
      }
    }
    openLearn(result.enrollment.id)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '报名失败，请稍后重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function startChapter(chapter: CircleCourseChapter) {
  const first = (chapter.lessons || [])[0]
  void startLearning(first?.id)
}

function openLearn(id: string) {
  const circle = circleStore.circle
  const value = course.value
  if (!circle || !value) return
  const lessonId = pendingLessonId.value
  const lessonQuery = lessonId ? `&lesson=${lessonId}` : ''
  uni.navigateTo({
    url: `/pages-circle/course-learn/index?enrollment=${encodeURIComponent(id)}&circle=${encodeURIComponent(circle.id)}&course=${encodeURIComponent(value.id)}${lessonQuery}`,
  })
}

async function contactTutor() {
  const tutorId = course.value?.tutor?.id
  if (!tutorId) {
    uni.showToast({ title: '讲师暂未开通私信', icon: 'none' })
    return
  }
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  try {
    const conversation = await ensureChatConversation(auth.accessToken as string, { user_id: tutorId })
    uni.navigateTo({ url: `/pages/chat-detail/index?id=${conversation.id}` })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '暂时无法发起私信', icon: 'none' })
  }
}

function goCircle() {
  uni.reLaunch({ url: '/pages-circle/courses/index' })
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

.cd-skeleton { margin-top: 30rpx; }
.cd-skel-cover { height: 300rpx; border-radius: 34rpx; }
.cd-skel-panel { height: 420rpx; margin-top: 20rpx; border-radius: 34rpx; }

.cd-cover {
  position: relative;
  overflow: hidden;
  min-height: 300rpx;
  margin-top: 30rpx;
  border-radius: 34rpx;
  background: linear-gradient(120deg, #a6ccfc 0%, #bedcfd 52%, #d9eafd 100%);
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.cd-cover-art {
  position: absolute;
  top: 0;
  right: 0;
  width: 328rpx;
  height: 100%;
}
.cd-cover-copy {
  position: relative;
  z-index: 1;
  display: flex;
  width: 72%;
  padding: 46rpx 0 34rpx 30rpx;
  flex-direction: column;
}
.cd-cover-title {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  color: #0d1b3e;
  font-size: 60rpx;
  font-weight: 800;
  letter-spacing: -1rpx;
  line-height: 1.24;
}
.cd-cover-chip {
  display: inline-flex;
  margin-top: 18rpx;
  padding: 8rpx 20rpx;
  align-self: flex-start;
  border-radius: 12rpx;
  background: #6f9dfa;
  color: #fff;
  font-size: 24rpx;
  font-weight: 700;
}

.cd-panel {
  margin-top: 0;
  padding: 30rpx 30rpx 36rpx;
  border-radius: 34rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.cd-title { display: block; color: #0d1b3e; font-size: 44rpx; font-weight: 800; }
.cd-chips { display: flex; margin-top: 18rpx; align-items: center; gap: 14rpx; }
.cd-chip {
  display: inline-flex;
  height: 38rpx;
  padding: 0 16rpx;
  align-items: center;
  border-radius: 10rpx;
  background: #f2f5fa;
  color: #5b6a83;
  font-size: 22rpx;
  font-weight: 700;
}
.cd-chip-brand { background: #e8f0ff; color: #0b5bff; }

.cd-tutor { display: flex; margin-top: 24rpx; align-items: center; gap: 12rpx; }
.cd-avatar { width: 68rpx; height: 68rpx; flex: none; border-radius: 50%; }
.cd-tutor-name { color: #16233b; font-size: 30rpx; font-weight: 700; }
.cd-tutor-role { flex: 1; color: #7a89a3; font-size: 24rpx; }
.cd-contact {
  display: flex;
  height: 64rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: #eaf1ff;
  color: #0b5bff;
  font-size: 25rpx;
  font-weight: 700;
}
.cd-contact:active { opacity: .75; }
.cd-contact-icon { width: 30rpx; height: 30rpx; }

.cd-divider { height: 2rpx; margin: 24rpx 0; background: #eff3fb; }

.cd-h3 { display: block; color: #0d1b3e; font-size: 36rpx; font-weight: 800; }
.cd-h3-dir { margin-top: 30rpx; }
.cd-dir-count { color: #7a89a3; font-size: 26rpx; font-weight: 600; }
.cd-intro { display: block; margin-top: 14rpx; color: #354866; font-size: 25rpx; line-height: 1.72; }

.cd-chapters { display: flex; margin-top: 18rpx; flex-direction: column; gap: 10rpx; }
.cd-chapter {
  display: flex;
  padding: 10rpx 20rpx;
  align-items: center;
  gap: 14rpx;
  border-radius: 20rpx;
  background: #f5f7fb;
}
.cd-chapter.on { background: #eaf2ff; }
.cd-chapter:active { opacity: .8; }
.cd-chapter-icon { width: 46rpx; height: 46rpx; }
.cd-chapter-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.cd-chapter-title { color: #16233b; font-size: 27rpx; font-weight: 700; }
.cd-chapter-note { color: #7a89a3; font-size: 21rpx; }
.cd-chapter-chev { color: #9aa9c0; font-size: 28rpx; }

.cd-spacer { height: 130rpx; }

.cd-cta {
  position: fixed;
  z-index: 900;
  right: 0;
  bottom: calc(112rpx + env(safe-area-inset-bottom));
  left: 0;
  padding: 16rpx 28rpx;
  background: linear-gradient(180deg, rgba(239, 244, 253, 0) 0%, #eff4fd 46%, #eff4fd 100%);
}
.cd-cta-btn {
  display: flex;
  height: 86rpx;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 14rpx 30rpx rgba(11, 91, 255, .28);
  color: #fff;
  font-size: 31rpx;
  font-weight: 700;
}
.cd-cta-btn:active { opacity: .9; }
.cd-cta-icon { width: 30rpx; height: 30rpx; }

.cd-empty {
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
.cd-empty-title { color: #0d1b3e; font-size: 32rpx; font-weight: 700; }
.cd-empty-note { color: #7a89a3; font-size: 25rpx; }
.cd-empty-btn {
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
  .cd-cta { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); }
}
.cd-cover .cd-cover-copy {max-width:58%}
.cd-cover .cd-cover-title {font-size:46rpx;overflow-wrap:anywhere}
</style>
