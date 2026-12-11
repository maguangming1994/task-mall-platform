<script setup lang="ts">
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

function priceText() {
  if (!course.value) return ''
  if (course.value.access_type === 'permission') return '权限准入'
  if (course.value.access_type === 'free' || course.value.sale_type === 'free') return '免费'
  if (course.value.sale_type === 'points') return `${course.value.points_price} 积分`
  return `¥${(course.value.price_cents / 100).toFixed(2)}`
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

onLoad(async (query) => {
  courseId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value || !courseId.value) { loading.value = false; return }
  await load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course" />
    <view v-else-if="loading" class="hint">加载中…</view>
    <view v-else-if="errorText" class="empty">
      <text class="empty-title">{{ errorText }}</text>
      <button class="btn ghost" @click="load">重新加载</button>
    </view>
    <template v-else-if="course">
      <view class="hero">
        <image v-if="course.cover" class="cover" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
        <view v-else class="cover cover-fallback">{{ course.title.slice(0, 1) }}</view>
        <view class="hero-body">
          <view class="badges">
            <text class="badge">{{ course.type === 'column' ? '图文专栏' : '录播课' }}</text>
            <text v-if="course.visible_scope === 'all'" class="badge cross">跨校可购</text>
            <text v-if="course.access_type === 'permission'" class="badge permission">{{ course.access_label }}</text>
          </view>
          <text class="title">{{ course.title }}</text>
          <text v-if="course.subtitle" class="subtitle">{{ course.subtitle }}</text>
          <text class="price">{{ priceText() }}</text>
        </view>
      </view>

      <view class="card tutor">
        <view class="avatar">{{ (course.tutor.name || '师').slice(0, 1) }}</view>
        <view class="tutor-body">
          <text class="tutor-name">{{ course.tutor.name || '认证导师' }}</text>
          <text class="tutor-meta">评分 {{ course.rating }} · {{ course.student_count }} 人学习 · {{ course.lesson_count }} 节课</text>
        </view>
      </view>

      <view v-if="course.intro" class="card">
        <text class="sec-title">课程介绍</text>
        <rich-text class="rich" :nodes="course.intro" />
      </view>

      <view v-if="course.access_type === 'permission'" class="card access">
        <text class="sec-title">准入条件</text>
        <view v-for="label in course.access_rule_labels" :key="label" class="access-rule">
          <text class="access-dot">•</text>
          <text class="access-text">{{ label }}</text>
        </view>
        <text :class="['access-hint', course.access_granted ? 'ok' : 'warn']">{{ course.access_hint }}</text>
      </view>

      <view class="card">
        <text class="sec-title">课程大纲</text>
        <view v-for="chapter in course.chapters" :key="chapter.id" class="chapter">
          <text class="chapter-title">{{ chapter.title }}</text>
          <view v-for="lesson in chapter.lessons" :key="lesson.id" class="lesson">
            <text class="lesson-icon">{{ lesson.type === 'video' ? '▶' : lesson.type === 'quiz' ? '?' : '文' }}</text>
            <text class="lesson-title">{{ lesson.title }}</text>
            <text class="lesson-state">{{ lesson.locked ? '🔒' : lesson.is_trial ? '试看' : '' }}</text>
          </view>
        </view>
      </view>

      <view class="bottom-space" />
      <view class="bottom-bar">
        <view class="bottom-price">
          <text class="price">{{ priceText() }}</text>
          <text class="bottom-note">
            {{ course.access_type === 'permission'
              ? (course.access_hint || '权限课程')
              : (course.sale_type === 'free' ? '报名即可学习' : '报名后解锁全部内容') }}
          </text>
        </view>
        <view v-if="enrolled" class="btn" @click="goLearn">去学习</view>
        <view v-else-if="enrollment?.status === 'pending_payment'" class="btn" @click="continuePay">继续支付</view>
        <view v-else class="btn" :class="{ disabled: submitting || accessBlocked }" @click="startEnroll">
          {{ accessBlocked ? '暂不可报名' : '立即报名' }}
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; }
.hero { background: #fff; }
.cover { width: 100%; height: 380rpx; }
.cover-fallback { display: flex; align-items: center; justify-content: center; font-size: 96rpx; font-weight: 800; color: var(--green-deep); background: #E7F9EF; }
.hero-body { padding: 24rpx 28rpx 30rpx; }
.badges { display: flex; margin-bottom: 10rpx; }
.badge { padding: 4rpx 14rpx; margin-right: 12rpx; border-radius: 8rpx; background: #F1F4F7; font-size: 20rpx; color: #5B6B80; }
.badge.cross { background: #E7F9EF; color: var(--green-deep); }
.badge.permission { background: #FFF3E0; color: #B26A00; }
.title { display: block; font-size: 38rpx; font-weight: 800; color: var(--ink); }
.subtitle { display: block; margin-top: 8rpx; font-size: 24rpx; color: var(--muted); }
.price { font-size: 36rpx; font-weight: 800; color: #F04438; }
.hero-body .price { display: block; margin-top: 18rpx; }
.card { margin: 20rpx 24rpx 0; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.tutor { display: flex; align-items: center; }
.avatar { width: 84rpx; height: 84rpx; border-radius: 50%; background: linear-gradient(135deg, #CFE9DC, #8FD3B4); color: #0A6A43; display: flex; align-items: center; justify-content: center; font-size: 34rpx; font-weight: 800; }
.tutor-body { margin-left: 20rpx; }
.tutor-name { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); }
.tutor-meta { display: block; margin-top: 6rpx; font-size: 22rpx; color: var(--muted); }
.sec-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); margin-bottom: 14rpx; }
.access-rule { display: flex; align-items: center; padding: 6rpx 0; }
.access-dot { margin-right: 10rpx; color: var(--green-deep); }
.access-text { font-size: 25rpx; color: #42526A; }
.access-hint { display: block; margin-top: 12rpx; font-size: 23rpx; }
.access-hint.ok { color: var(--green-deep); }
.access-hint.warn { color: #B26A00; }
.rich { font-size: 26rpx; color: #42526A; line-height: 1.7; }
.chapter { margin-bottom: 18rpx; }
.chapter-title { display: block; font-size: 27rpx; font-weight: 700; color: var(--ink); margin-bottom: 8rpx; }
.lesson { display: flex; align-items: center; padding: 12rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.lesson-icon { width: 44rpx; font-size: 22rpx; color: var(--green-deep); }
.lesson-title { flex: 1; font-size: 25rpx; color: #42526A; }
.lesson-state { font-size: 20rpx; color: var(--muted); }
.bottom-space { height: 160rpx; }
.bottom-bar { position: fixed; left: 0; right: 0; bottom: 0; display: flex; align-items: center; padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom)); background: rgba(255,255,255,.98); border-top: 1rpx solid #E7ECF0; }
.bottom-price { flex: 1; }
.bottom-note { display: block; font-size: 20rpx; color: var(--muted); margin-top: 2rpx; }
.btn { min-width: 240rpx; height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
.btn.ghost { background: #fff; color: var(--ink); border: 1rpx solid #E7ECF0; }
.btn.disabled { opacity: .6; }
.hint, .empty { padding: 120rpx 40rpx; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 28rpx; color: var(--ink); margin-bottom: 24rpx; }
</style>
