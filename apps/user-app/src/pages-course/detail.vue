<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { enrollCourse, getCourse, payEnrollment, type CourseDetail, type CourseEnrollment, type CoursePaymentResult } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'
import { clientPlatform } from '@/platform/runtime'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { chooseScenePayment } from '@/platform/scenePayment'

type CoursePaymentMethod = 'wallet' | 'wechat' | 'saobei'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const courseId = ref('')
const course = ref<CourseDetail | null>(null)
const enrollment = ref<CourseEnrollment | null>(null)
const loading = ref(true)
const submitting = ref(false)
const errorText = ref('')

const enrolled = computed(() => ['active', 'learning', 'completed'].includes(enrollment.value?.status ?? ''))
const accessBlocked = computed(() => course.value?.access_type === 'permission'
  && auth.isAuthenticated
  && !course.value?.access_granted)

const bottomNote = computed(() => {
  if (!course.value) return ''
  if (course.value.access_type === 'permission') return course.value.access_hint || '权限课程'
  return course.value.sale_type === 'free' ? '报名即可学习' : '报名后解锁全部内容'
})

function priceText() {
  if (!course.value) return ''
  if (course.value.access_type === 'permission') return '权限准入'
  if (course.value.access_type === 'free' || course.value.sale_type === 'free') return '免费'
  if (course.value.sale_type === 'points') return `${course.value.points_price} 积分`
  return `¥${(course.value.price_cents / 100).toFixed(2)}`
}

function priceClass() {
  if (!course.value) return ''
  if (course.value.access_type === 'free' || course.value.sale_type === 'free') return 'is-free'
  return 'is-paid'
}

async function load() {
  loading.value = true
  errorText.value = ''
  try {
    const result = await getCourse(courseId.value, auth.accessToken ?? undefined)
    course.value = result.course
    enrollment.value = result.enrollment as CourseEnrollment | null
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '课程加载失败'
  } finally {
    loading.value = false
  }
}

async function invokePayment(payload: Record<string, unknown> | null | undefined) {
  if (!payload) return
  const kind = String(payload.kind ?? '')
  if (kind === 'saobei_h5' || kind === 'saobei_mini' || kind === 'saobei_jsapi') {
    await invokeSaobeiPayment(payload as never)
    return
  }
  if (kind === 'mweb') {
    // #ifdef H5
    window.location.assign(String(payload.mweb_url ?? ''))
    // #endif
    return
  }
  // #ifdef H5
  const { invokeWechatJsapiPayment } = await import('@/platform/wechatPay')
  await invokeWechatJsapiPayment(payload as never)
  // #endif
  // #ifdef MP-WEIXIN
  await uni.requestPayment({
    provider: 'wxpay',
    timeStamp: String(payload.timeStamp ?? ''),
    nonceStr: String(payload.nonceStr ?? ''),
    package: String(payload.package ?? ''),
    signType: String(payload.signType || 'RSA'),
    paySign: String(payload.paySign ?? ''),
  })
  // #endif
}

async function handlePaid(result: CoursePaymentResult) {
  enrollment.value = result.enrollment
  if (result.payment?.client_payload) {
    await invokePayment(result.payment.client_payload)
    uni.showToast({ title: '支付结果确认中', icon: 'none' })
    await new Promise((resolve) => setTimeout(resolve, 1500))
    await load()
    return
  }
  uni.showToast({ title: '报名成功', icon: 'success' })
  await load()
}

async function enroll(method: CoursePaymentMethod) {
  if (!auth.isAuthenticated) return navigateToLogin(`/pages-course/detail?id=${courseId.value}`)
  if (submitting.value || !course.value) return
  submitting.value = true
  try {
    const key = `course-${courseId.value}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    const result = await enrollCourse(courseId.value, { method, scene: clientPlatform }, auth.accessToken as string, key)
    await handlePaid(result)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '报名失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

async function startEnroll() {
  if (!auth.isAuthenticated) return navigateToLogin(`/pages-course/detail?id=${courseId.value}`)
  if (accessBlocked.value) {
    return uni.showToast({ title: course.value?.access_hint || '你暂不满足报名条件', icon: 'none' })
  }
  if (course.value?.sale_type !== 'cash') return void enroll('wechat')
  const method = await chooseScenePayment('course_enrollment')
  if (!method) return
  void enroll(method)
}

async function continuePay() {
  if (!enrollment.value) return
  if (!auth.isAuthenticated) return navigateToLogin(`/pages-course/detail?id=${courseId.value}`)
  if (submitting.value) return
  const method = await chooseScenePayment('course_enrollment')
  if (!method) return
  submitting.value = true
  try {
    // 待支付报名必须复用报名自身的支付接口，重新报名会被后端判为已存在报名而无法换渠道续付。
    const key = `course-pay-${enrollment.value.id}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    const result = await payEnrollment(enrollment.value.id, { method, scene: clientPlatform }, auth.accessToken as string, key)
    await handlePaid(result)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '支付失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function goLearn() {
  if (!enrollment.value) return
  uni.navigateTo({ url: `/pages-course/learn?id=${enrollment.value.id}` })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-course/index' })
}

onLoad(async (query) => {
  courseId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value || !courseId.value) { loading.value = false; return }
  await load()
})
</script>

<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_course" />
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--course" src="/static/study-ui/hero-course.png" mode="scaleToFill" />

    <view class="st-top st-top--course">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">课程详情</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--course st-sheet--white">
      <view v-if="loading" class="cd-loading">
        <view class="cd-skel-cover st-skel" />
        <view class="cd-skel-line st-skel" />
        <view class="cd-skel-line short st-skel" />
      </view>

      <view v-else-if="errorText" class="st-empty cd-empty">
        <text class="st-empty-title">{{ errorText }}</text>
        <view class="cd-retry" @click="load">重新加载</view>
      </view>

      <template v-else-if="course">
        <view class="cd-cover">
          <image v-if="course.cover" class="cd-cover-img" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
          <view v-else class="st-board cd-cover-fallback"><text class="st-board-label">在线课程</text><text class="st-board-title">{{ course.title }}</text></view>
        </view>

        <view class="cd-body">
          <view class="cd-badges">
            <text class="st-tag">{{ course.type === 'column' ? '图文专栏' : '录播课' }}</text>
            <text v-if="course.visible_scope === 'all'" class="st-tag">跨校可购</text>
            <text v-if="course.access_type === 'permission'" class="st-tag st-tag--amber">{{ course.access_label }}</text>
          </view>
          <text class="cd-title">{{ course.title }}</text>
          <text v-if="course.subtitle" class="cd-subtitle">{{ course.subtitle }}</text>
          <text :class="['cd-price', priceClass()]">{{ priceText() }}</text>

          <view class="cd-tutor">
            <view class="cd-avatar">
              <image class="cd-avatar-img" src="/static/study-ui/tutor-avatar.png" mode="aspectFill" />
            </view>
            <view class="cd-tutor-main">
              <text class="cd-tutor-name">{{ course.tutor.name || '认证导师' }}</text>
              <view class="cd-tutor-meta">
                <image class="cd-star" src="/static/study-ui/icons/star-gold.png" mode="aspectFit" />
                <text>评分 {{ course.rating }} · {{ course.student_count }} 人学习 · {{ course.lesson_count }} 节课</text>
              </view>
            </view>
          </view>

          <view v-if="course.intro" class="cd-intro">
            <text class="cd-sec-title">课程介绍</text>
            <rich-text class="cd-rich" :nodes="course.intro" />
          </view>

          <view v-if="course.access_type === 'permission'" class="cd-access">
            <text class="cd-sec-title">准入条件</text>
            <view v-for="label in course.access_rule_labels" :key="label" class="cd-access-rule">
              <text class="cd-access-dot">•</text>
              <text class="cd-access-text">{{ label }}</text>
            </view>
            <text :class="['cd-access-hint', course.access_granted ? 'ok' : 'warn']">{{ course.access_hint }}</text>
          </view>

          <view class="cd-outline">
            <text class="cd-sec-title">课程大纲</text>
            <view v-for="chapter in course.chapters" :key="chapter.id" class="cd-chapter">
              <view class="cd-chapter-head">
                <image class="cd-chapter-chev" src="/static/study-ui/icons/chevron-down-green.png" mode="aspectFit" />
                <text class="cd-chapter-title">{{ chapter.title }}</text>
                <text class="cd-chapter-count">共{{ chapter.lessons.length }}节</text>
              </view>
              <view v-for="lesson in chapter.lessons" :key="lesson.id" class="cd-lesson">
                <image class="cd-lesson-ic" src="/static/study-ui/icons/play-gray.png" mode="aspectFit" />
                <text class="cd-lesson-title">{{ lesson.title }}</text>
                <image v-if="lesson.locked" class="cd-lesson-lock" src="/static/study-ui/icons/lock-muted.png" mode="aspectFit" />
                <text v-else-if="lesson.is_trial" class="cd-lesson-trial">试看</text>
                <image v-else-if="lesson.completed" class="cd-lesson-lock" src="/static/study-ui/icons/check-green.png" mode="aspectFit" />
              </view>
            </view>
          </view>
        </view>

        <view class="cd-bottom-space" />
        <view class="cd-bottom-bar">
          <view class="cd-bottom-price">
            <text :class="['cd-price', priceClass()]">{{ priceText() }}</text>
            <text class="cd-bottom-note">{{ bottomNote }}</text>
          </view>
          <view v-if="enrolled" class="cd-btn" @click="goLearn">去学习</view>
          <view v-else-if="enrollment?.status === 'pending_payment'" class="cd-btn" @click="continuePay">继续支付</view>
          <view v-else :class="['cd-btn', { disabled: submitting || accessBlocked }]" @click="startEnroll">
            {{ accessBlocked ? '暂不可报名' : '立即报名' }}
          </view>
        </view>
      </template>
    </view>
  </view>
</template>

<style scoped>
@import "../styles/study-ui.css";

.st-sheet--course { padding-bottom: 0; }

.cd-cover {
  width: calc(100% - 40rpx);
  height: 360rpx;
  margin: 16rpx 20rpx 0;
  overflow: hidden;
  border-radius: 30rpx;
  background: #eaf7ec;
}
.cd-cover-img { display: block; width: 100%; height: 100%; }
.cd-cover-fallback { font-size: 48rpx; }

.cd-body { padding: 0 24rpx; }
.cd-badges { display: flex; margin-top: 22rpx; flex-wrap: wrap; gap: 12rpx; }
.cd-title {
  display: block;
  margin-top: 16rpx;
  color: var(--st-ink);
  font-size: 38rpx;
  font-weight: 800;
  line-height: 1.35;
}
.cd-subtitle { display: block; margin-top: 8rpx; color: var(--st-ink-3); font-size: 24rpx; line-height: 1.5; }
.cd-price { display: block; margin-top: 14rpx; font-size: 36rpx; font-weight: 800; }
.cd-price.is-free { color: var(--st-green); }
.cd-price.is-paid { color: #f04438; }

.cd-tutor {
  display: flex;
  margin-top: 24rpx;
  padding: 24rpx 0;
  align-items: center;
  gap: 18rpx;
  border-top: 1rpx solid var(--st-line);
  border-bottom: 1rpx solid var(--st-line);
}
.cd-avatar {
  width: 92rpx;
  height: 92rpx;
  overflow: hidden;
  border-radius: 50%;
  background: #eaf7ec;
  flex: none;
}
.cd-avatar-img { display: block; width: 100%; height: 100%; }
.cd-tutor-main { flex: 1; min-width: 0; }
.cd-tutor-name { display: block; color: var(--st-ink); font-size: 30rpx; font-weight: 700; }
.cd-tutor-meta {
  display: flex;
  margin-top: 8rpx;
  align-items: center;
  gap: 6rpx;
  color: var(--st-ink-2);
  font-size: 23rpx;
}
.cd-star { width: 26rpx; height: 26rpx; flex: none; }

.cd-sec-title {
  display: block;
  margin-top: 28rpx;
  color: var(--st-ink);
  font-size: 32rpx;
  font-weight: 800;
}
.cd-rich { display: block; margin-top: 12rpx; color: #42526a; font-size: 26rpx; line-height: 1.7; }
.cd-intro { margin-top: 4rpx; }

.cd-access {
  margin-top: 8rpx;
  padding: 22rpx;
  border-radius: 24rpx;
  background: #fff8e8;
}
.cd-access-rule { display: flex; margin-top: 10rpx; align-items: center; }
.cd-access-dot { margin-right: 10rpx; color: #b7791f; }
.cd-access-text { color: #42526a; font-size: 25rpx; }
.cd-access-hint { display: block; margin-top: 12rpx; font-size: 23rpx; }
.cd-access-hint.ok { color: #1f9f4a; }
.cd-access-hint.warn { color: #b26a00; }

.cd-outline { margin-top: 4rpx; }
.cd-chapter {
  margin-top: 16rpx;
  overflow: hidden;
  border: 1rpx solid var(--st-line);
  border-radius: 24rpx;
  background: #fff;
}
.cd-chapter-head {
  display: flex;
  height: 76rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 10rpx;
  background: #eaf8ec;
}
.cd-chapter-chev { width: 28rpx; height: 28rpx; flex: none; }
.cd-chapter-title { flex: 1; min-width: 0; color: var(--st-ink); font-size: 28rpx; font-weight: 800; }
.cd-chapter-count { flex: none; color: var(--st-ink-2); font-size: 23rpx; }
.cd-lesson {
  display: flex;
  height: 78rpx;
  padding: 0 24rpx;
  align-items: center;
  gap: 12rpx;
  border-top: 1rpx solid #f1f4f1;
}
.cd-lesson-ic { width: 34rpx; height: 34rpx; flex: none; }
.cd-lesson-title { flex: 1; min-width: 0; color: var(--st-ink); font-size: 26rpx; }
.cd-lesson-lock { width: 30rpx; height: 30rpx; flex: none; }
.cd-lesson-trial {
  flex: none;
  padding: 4rpx 12rpx;
  border-radius: 8rpx;
  background: #e7f7e9;
  color: var(--st-green);
  font-size: 21rpx;
}

.cd-bottom-space { height: 180rpx; }
.cd-bottom-bar {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 30;
  display: flex;
  padding: 18rpx 24rpx calc(18rpx + env(safe-area-inset-bottom));
  align-items: center;
  border-top: 1rpx solid #f0f3f0;
  background: #fff;
  box-shadow: 0 -6rpx 20rpx rgba(30, 80, 40, .05);
}
.cd-bottom-price { flex: 1; min-width: 0; }
.cd-bottom-price .cd-price { margin-top: 0; font-size: 38rpx; }
.cd-bottom-note { display: block; margin-top: 4rpx; color: var(--st-ink-3); font-size: 22rpx; }
.cd-btn {
  display: flex;
  width: 312rpx;
  height: 88rpx;
  align-items: center;
  justify-content: center;
  border-radius: 44rpx;
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  box-shadow: 0 8rpx 18rpx rgba(47, 174, 84, .24);
  color: #fff;
  font-size: 32rpx;
  font-weight: 800;
  flex: none;
}
.cd-btn.disabled { opacity: .6; }

.cd-loading { padding: 24rpx 20rpx 0; }
.cd-skel-cover { height: 360rpx; border-radius: 30rpx; }
.cd-skel-line { height: 34rpx; margin-top: 24rpx; border-radius: 10rpx; }
.cd-skel-line.short { width: 55%; }
.cd-empty { padding-top: 120rpx; }
.cd-retry {
  display: flex;
  height: 76rpx;
  margin-top: 30rpx;
  padding: 0 48rpx;
  align-items: center;
  border-radius: 38rpx;
  background: #fff;
  border: 2rpx solid var(--st-green);
  color: #1f9f4a;
  font-size: 27rpx;
  font-weight: 700;
}
</style>
