<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { cancelEnrollment, listMyEnrollments, type CourseEnrollment } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const tutorEnabled = computed(() => modules.isEnabled('module_course_tutor'))
const applyEnabled = computed(() => modules.isEnabled('module_course_apply'))
const tab = ref<'all' | 'learning' | 'completed' | 'cancelled'>('all')
const items = ref<CourseEnrollment[]>([])
const loading = ref(false)

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = items.value.length === 0
  try {
    const status = tab.value === 'all' ? undefined : tab.value
    const result = await listMyEnrollments(status, auth.accessToken as string)
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function pickTab(value: typeof tab.value) {
  tab.value = value
  void load()
}

function openItem(item: CourseEnrollment) {
  if (item.status === 'pending_payment') {
    if (item.course) uni.navigateTo({ url: `/pages-course/detail?id=${item.course.id}` })
    return
  }
  uni.navigateTo({ url: `/pages-course/learn?id=${item.id}` })
}

async function cancel(item: CourseEnrollment) {
  try {
    await cancelEnrollment(item.id, auth.accessToken as string)
    uni.showToast({ title: '已取消', icon: 'success' })
    await load()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '取消失败', icon: 'none' })
  }
}

function goSquare() {
  uni.navigateTo({ url: '/pages-course/index' })
}

function goApply() {
  uni.navigateTo({ url: '/pages-course/apply' })
}

function goTutor() {
  uni.navigateTo({ url: '/pages-course/tutor-dashboard' })
}

function goMyPackages() {
  uni.navigateTo({ url: '/pages-course/my-packages' })
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/my')
    return
  }
  await load()
})
onShow(() => {
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated) void load()
})
onPullDownRefresh(async () => {
  await load()
  uni.stopPullDownRefresh()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course" />
    <template v-else>
      <view class="top">
        <view class="tabs">
          <view :class="['tab', tab === 'all' ? 'on' : '']" @click="pickTab('all')">全部</view>
          <view :class="['tab', tab === 'learning' ? 'on' : '']" @click="pickTab('learning')">学习中</view>
          <view :class="['tab', tab === 'completed' ? 'on' : '']" @click="pickTab('completed')">已完成</view>
          <view :class="['tab', tab === 'cancelled' ? 'on' : '']" @click="pickTab('cancelled')">已取消</view>
        </view>
        <view class="actions">
          <view class="action" @click="goMyPackages">我的课程包</view>
          <view v-if="applyEnabled" class="action" @click="goApply">认证申请</view>
          <view v-if="tutorEnabled" class="action" @click="goTutor">导师工作台</view>
        </view>
      </view>

      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="!items.length" class="empty">
        <text class="empty-title">还没有课程</text>
        <view class="btn ghost" @click="goSquare">去课程广场逛逛</view>
      </view>
      <view v-else class="list">
        <view v-for="item in items" :key="item.id" class="card">
          <view class="card-main" @click="openItem(item)">
            <image v-if="item.course?.cover" class="cover" :src="resolveApiAssetUrl(item.course.cover)" mode="aspectFill" />
            <view v-else class="cover cover-fallback">{{ (item.course?.title ?? '课').slice(0, 1) }}</view>
            <view class="info">
              <text class="title">{{ item.course?.title ?? '课程' }}</text>
              <text class="meta">{{ item.source === 'package' ? '课程包' : item.source === 'cash' ? '付费' : item.source === 'points' ? '积分' : '免费' }} · {{ item.status === 'pending_payment' ? '待支付' : item.status === 'completed' ? '已完成' : item.status === 'cancelled' ? '已取消' : '学习中' }}</text>
              <view class="progress">
                <view class="bar"><view class="bar-inner" :style="{ width: `${item.progress}%` }" /></view>
                <text class="pct">{{ item.progress }}%</text>
              </view>
            </view>
          </view>
          <view class="card-foot">
            <text
              v-if="['active', 'learning', 'pending_payment'].includes(item.status) && item.source !== 'package'"
              class="foot-btn"
              @click="cancel(item)"
            >取消报名</text>
            <text class="foot-btn primary" @click="openItem(item)">{{ item.status === 'pending_payment' ? '去支付' : '继续学习' }}</text>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 40rpx; }
.top { background: #fff; padding: 16rpx 24rpx 0; }
.tabs { display: flex; }
.tab { margin-right: 32rpx; padding-bottom: 16rpx; font-size: 26rpx; color: var(--muted); }
.tab.on { color: var(--ink); font-weight: 800; border-bottom: 4rpx solid var(--green); }
.actions { display: flex; padding: 14rpx 0 18rpx; }
.action { margin-right: 18rpx; padding: 10rpx 22rpx; border-radius: 24rpx; background: #E7F9EF; color: var(--green-deep); font-size: 22rpx; font-weight: 700; }
.list { padding: 20rpx 24rpx 0; }
.card { margin-bottom: 20rpx; background: #fff; border-radius: 20rpx; overflow: hidden; }
.card-main { display: flex; padding: 20rpx; }
.cover { width: 180rpx; height: 130rpx; border-radius: 12rpx; background: #E7F9EF; }
.cover-fallback { display: flex; align-items: center; justify-content: center; font-size: 46rpx; font-weight: 800; color: var(--green-deep); }
.info { flex: 1; min-width: 0; margin-left: 18rpx; }
.title { display: block; font-size: 28rpx; font-weight: 700; color: var(--ink); }
.meta { display: block; margin-top: 8rpx; font-size: 21rpx; color: var(--muted); }
.progress { display: flex; align-items: center; margin-top: 14rpx; }
.bar { flex: 1; height: 10rpx; border-radius: 5rpx; background: #EEF2F5; overflow: hidden; }
.bar-inner { height: 100%; background: var(--green); }
.pct { margin-left: 12rpx; font-size: 20rpx; color: var(--green-deep); }
.card-foot { display: flex; justify-content: flex-end; padding: 0 20rpx 18rpx; }
.foot-btn { margin-left: 18rpx; padding: 10rpx 24rpx; border: 1rpx solid #E7ECF0; border-radius: 24rpx; font-size: 22rpx; color: #5B6B80; }
.foot-btn.primary { border-color: transparent; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-weight: 700; }
.hint, .empty { padding: 140rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { margin: 0 60rpx; background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
</style>
