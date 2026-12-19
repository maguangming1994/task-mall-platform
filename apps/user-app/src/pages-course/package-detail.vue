<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import {
  enrollCoursePackage,
  getCoursePackage,
  payCoursePackageEnrollment,
  type CoursePackageDetail,
  type CoursePackageEnrollment,
  type CoursePackagePaymentResult,
} from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'
import { clientPlatform } from '@/platform/runtime'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { chooseScenePayment } from '@/platform/scenePayment'

type PackagePaymentMethod = 'wallet' | 'wechat' | 'saobei'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const packageId = ref('')
const detail = ref<CoursePackageDetail | null>(null)
const enrollment = ref<CoursePackageEnrollment | null>(null)
const loading = ref(true)
const submitting = ref(false)
const errorText = ref('')

const enrolled = computed(() => enrollment.value?.status === 'active')
const accessBlocked = computed(() => detail.value?.access_type === 'permission'
  && auth.isAuthenticated
  && !detail.value?.access_granted)

function priceText() {
  if (!detail.value) return ''
  if (detail.value.access_type === 'permission') return '权限准入'
  if (detail.value.access_type === 'free' || detail.value.sale_type === 'free') return '免费'
  if (detail.value.sale_type === 'points') return `${detail.value.points_price} 积分`
  return `¥${(detail.value.price_cents / 100).toFixed(2)}`
}

async function load() {
  loading.value = true
  errorText.value = ''
  try {
    const result = await getCoursePackage(packageId.value, auth.accessToken ?? undefined)
    detail.value = result.package
    enrollment.value = result.enrollment
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '课程包加载失败'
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

async function handleResult(result: CoursePackagePaymentResult) {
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

async function enroll(method: PackagePaymentMethod) {
  if (!auth.isAuthenticated) return navigateToLogin(`/pages-course/package-detail?id=${packageId.value}`)
  if (submitting.value || !detail.value) return
  submitting.value = true
  try {
    const key = `course-package-${packageId.value}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    const result = await enrollCoursePackage(packageId.value, { method, scene: clientPlatform }, auth.accessToken as string, key)
    await handleResult(result)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '报名失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

async function startEnroll() {
  if (!auth.isAuthenticated) return navigateToLogin(`/pages-course/package-detail?id=${packageId.value}`)
  if (accessBlocked.value) {
    return uni.showToast({ title: detail.value?.access_hint || '你暂不满足报名条件', icon: 'none' })
  }
  if (detail.value?.sale_type !== 'cash') return void enroll('wechat')
  const method = await chooseScenePayment('course_package')
  if (!method) return
  void enroll(method)
}

async function continuePay() {
  if (!enrollment.value || !auth.isAuthenticated) return
  const method = await chooseScenePayment('course_package')
  if (!method) return
  submitting.value = true
  try {
    const key = `course-package-pay-${enrollment.value.id}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    const result = await payCoursePackageEnrollment(enrollment.value.id, { method, scene: clientPlatform }, auth.accessToken as string, key)
    await handleResult(result)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '支付失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function openCourse(id: string) {
  uni.navigateTo({ url: `/pages-course/detail?id=${id}` })
}

function goLearn() {
  const first = detail.value?.courses[0]
  if (!first) return
  openCourse(first.id)
}

onLoad(async (query) => {
  packageId.value = typeof query?.id === 'string' ? query.id : ''
  await modules.ensureReady()
  if (!moduleEnabled.value || !packageId.value) { loading.value = false; return }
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
    <template v-else-if="detail">
      <view class="hero">
        <image v-if="detail.cover" class="cover" :src="resolveApiAssetUrl(detail.cover)" mode="aspectFill" />
        <view v-else class="cover cover-fallback"><image src="/static/icons/cat-study.svg" mode="aspectFit" style="width:56rpx;height:56rpx;vertical-align:middle;flex:none" /></view>
        <view class="hero-body">
          <view class="badges">
            <text class="badge pack">{{ detail.course_count }} 门课程</text>
            <text v-if="detail.visible_scope === 'all'" class="badge cross">跨校可报</text>
            <text v-if="detail.access_type === 'permission'" class="badge permission">{{ detail.access_label }}</text>
          </view>
          <text class="title">{{ detail.title }}</text>
          <text v-if="detail.subtitle" class="subtitle">{{ detail.subtitle }}</text>
          <text class="price">{{ priceText() }}</text>
        </view>
      </view>

      <view v-if="detail.intro" class="card">
        <text class="sec-title">课程包介绍</text>
        <rich-text class="rich" :nodes="detail.intro" />
      </view>

      <view v-if="detail.access_type === 'permission'" class="card access">
        <text class="sec-title">准入条件</text>
        <view v-for="label in detail.access_rule_labels" :key="label" class="access-rule">
          <text class="access-dot">•</text>
          <text class="access-text">{{ label }}</text>
        </view>
        <text :class="['access-hint', detail.access_granted ? 'ok' : 'warn']">{{ detail.access_hint }}</text>
      </view>

      <view class="card">
        <text class="sec-title">包内课程（{{ detail.courses.length }}）</text>
        <view v-for="course in detail.courses" :key="course.id" class="course" @click="openCourse(course.id)">
          <image v-if="course.cover" class="course-cover" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
          <view v-else class="course-cover course-fallback"><image src="/static/icons/cat-study.svg" mode="aspectFit" style="width:56rpx;height:56rpx;vertical-align:middle;flex:none" /></view>
          <view class="course-body">
            <text class="course-title">{{ course.title }}</text>
            <text class="course-meta">{{ course.type === 'column' ? '图文专栏' : '录播课' }} · {{ course.lesson_count }} 节</text>
            <view class="chapters">
              <text v-for="chapter in course.chapters" :key="chapter.id" class="chapter-tag">{{ chapter.title }} {{ chapter.lesson_count }} 节</text>
            </view>
          </view>
        </view>
      </view>

      <view class="bottom-space" />
      <view class="bottom-bar">
        <view class="bottom-price">
          <text class="price">{{ priceText() }}</text>
          <text class="bottom-note">
            {{ detail.access_type === 'permission'
              ? (detail.access_hint || '权限课程包')
              : (enrolled ? '已报名，可学习包内全部课程' : '报名后解锁包内全部课程') }}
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
.badge.pack { background: #E7F9EF; color: var(--green-deep); }
.badge.cross { background: #E7F9EF; color: var(--green-deep); }
.badge.permission { background: #FFF3E0; color: #B26A00; }
.title { display: block; font-size: 38rpx; font-weight: 800; color: var(--ink); }
.subtitle { display: block; margin-top: 8rpx; font-size: 24rpx; color: var(--muted); }
.price { font-size: 36rpx; font-weight: 800; color: #F04438; }
.hero-body .price { display: block; margin-top: 18rpx; }
.card { margin: 20rpx 24rpx 0; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.sec-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--ink); margin-bottom: 14rpx; }
.access-rule { display: flex; align-items: center; padding: 6rpx 0; }
.access-dot { margin-right: 10rpx; color: var(--green-deep); }
.access-text { font-size: 25rpx; color: #42526A; }
.access-hint { display: block; margin-top: 12rpx; font-size: 23rpx; }
.access-hint.ok { color: var(--green-deep); }
.access-hint.warn { color: #B26A00; }
.rich { font-size: 26rpx; color: #42526A; line-height: 1.7; }
.course { display: flex; padding: 18rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.course:last-child { border-bottom: none; }
.course-cover { width: 150rpx; height: 110rpx; border-radius: 12rpx; background: #E7F9EF; }
.course-fallback { display: flex; align-items: center; justify-content: center; font-size: 40rpx; font-weight: 800; color: var(--green-deep); }
.course-body { flex: 1; min-width: 0; margin-left: 16rpx; }
.course-title { display: block; font-size: 27rpx; font-weight: 700; color: var(--ink); }
.course-meta { display: block; margin-top: 4rpx; font-size: 21rpx; color: var(--muted); }
.chapters { display: flex; flex-wrap: wrap; margin-top: 8rpx; }
.chapter-tag { padding: 2rpx 12rpx; margin: 0 10rpx 8rpx 0; border-radius: 8rpx; background: #F1F4F7; font-size: 20rpx; color: #5B6B80; }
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