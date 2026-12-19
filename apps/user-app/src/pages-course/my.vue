<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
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

const emptyTitle = computed(() => ({
  all: '还没有课程',
  learning: '暂无学习中的课程',
  completed: '暂无已完成的课程',
  cancelled: '暂无已取消的课程',
})[tab.value])

const tabs = [
  { value: 'all', label: '全部' },
  { value: 'learning', label: '学习中' },
  { value: 'completed', label: '已完成' },
  { value: 'cancelled', label: '已取消' },
] as const

let requestId = 0
const loadFailed = ref(false)
async function load() {
  if (!auth.isAuthenticated) return
  const current = ++requestId
  loadFailed.value = false
  loading.value = true
  try {
    const status = tab.value === 'all' ? undefined : tab.value
    const result = await listMyEnrollments(status, auth.accessToken as string)
    if (current === requestId) items.value = result.items
  } catch (error) {
    if (current !== requestId) return
    loadFailed.value = true
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    if (current === requestId) loading.value = false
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
  if (!applyEnabled.value) return
  uni.navigateTo({ url: '/pages-course/apply' })
}

function goTutor() {
  if (!tutorEnabled.value) return
  uni.navigateTo({ url: '/pages-course/tutor-dashboard' })
}

function goMyPackages() {
  uni.navigateTo({ url: '/pages-course/my-packages' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-course/index' })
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
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_course" />
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--course" src="/static/study-ui/hero-course-tall.png" mode="scaleToFill" />

    <view class="st-top st-top--tall">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">我的课程</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--tall">
      <view class="cm-tabs">
        <view
          v-for="t in tabs"
          :key="t.value"
          :class="['cm-tab', { on: tab === t.value }]"
          @click="pickTab(t.value)"
        >{{ t.label }}</view>
      </view>

      <view class="cm-quick-wrap">
        <image class="cm-quick" src="/static/study-ui/my-quick.png" mode="widthFix" />
        <view class="cm-quick-zones">
          <view class="cm-quick-zone" @click="goMyPackages" />
          <view class="cm-quick-zone" @click="goApply" />
          <view class="cm-quick-zone" @click="goTutor" />
        </view>
      </view>

      <view v-if="loading" class="cm-list">
        <view v-for="i in 3" :key="i" class="cm-skel-card st-skel" />
      </view>

      <view v-else-if="loadFailed" class="st-empty">
        <text class="st-empty-title">课程加载失败</text>
        <view class="st-empty-btn" @click="load()">重新加载</view>
      </view>
      <view v-else-if="!items.length" class="st-empty cm-empty">
        <image class="st-empty-art cm-empty-art" src="/static/study-ui/empty-shelf.png" mode="aspectFit" />
        <text class="cm-empty-title">{{ emptyTitle }}</text>
        <view class="cm-empty-btn" @click="goSquare">去课程广场逛逛</view>
      </view>

      <view v-else class="cm-list">
        <view v-for="item in items" :key="item.id" class="cm-card">
          <view class="cm-card-main" @click="openItem(item)">
            <view class="cm-cover">
              <image v-if="item.course?.cover" class="cm-cover-img" :src="resolveApiAssetUrl(item.course.cover)" mode="aspectFill" />
              <view v-else class="st-board cm-cover-fallback"><text class="st-board-label">在线课程</text><text class="st-board-title">{{ (item.course?.title ?? '课') }}</text></view>
            </view>
            <view class="cm-info">
              <text class="cm-title">{{ item.course?.title ?? '课程' }}</text>
              <text class="cm-meta">{{ item.source === 'package' ? '课程包' : item.source === 'cash' ? '付费' : item.source === 'points' ? '积分' : '免费' }} · {{ item.status === 'pending_payment' ? '待支付' : item.status === 'completed' ? '已完成' : item.status === 'cancelled' ? '已取消' : '学习中' }}</text>
              <view class="cm-progress">
                <view class="cm-bar"><view class="cm-bar-inner" :style="{ width: `${item.progress}%` }" /></view>
                <text class="cm-pct">{{ item.progress }}%</text>
              </view>
            </view>
          </view>
          <view class="cm-card-foot">
            <text
              v-if="['active', 'learning', 'pending_payment'].includes(item.status) && item.source !== 'package'"
              class="cm-foot-btn"
              @click="cancel(item)"
            >取消报名</text>
            <text class="cm-foot-btn primary" @click="openItem(item)">{{ item.status === 'pending_payment' ? '去支付' : '继续学习' }}</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
@import "../styles/study-ui.css";

.st-sheet--tall { padding-bottom: 50rpx; }

.cm-tabs {
  display: flex;
  margin: 20rpx 20rpx 0;
  gap: 12rpx;
}
.cm-tab {
  display: flex;
  flex: 1;
  height: 64rpx;
  align-items: center;
  justify-content: center;
  border-radius: 999rpx;
  background: #f1f4f1;
  color: var(--st-ink-2);
  font-size: 25rpx;
  font-weight: 600;
}
.cm-tab.on {
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  box-shadow: 0 6rpx 14rpx rgba(47, 174, 84, .25);
  color: #fff;
  font-weight: 800;
}

.cm-quick-wrap {
  position: relative;
  margin: 22rpx 20rpx 0;
}
.cm-quick { display: block; width: 100%; border-radius: 20rpx; }
.cm-quick-zones {
  position: absolute;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  display: flex;
}
.cm-quick-zone { flex: 1; }

.cm-list { padding: 24rpx 20rpx 0; }
.cm-skel-card { height: 200rpx; margin-bottom: 18rpx; border-radius: 26rpx; }

.cm-empty { padding-top: 10rpx; }
.cm-empty-art { width: 620rpx; }
.cm-empty-title { margin-top: 34rpx; font-size: 38rpx; font-weight: 800; }
.cm-empty-btn {
  display: flex;
  width: 448rpx;
  height: 84rpx;
  margin-top: 36rpx;
  align-items: center;
  justify-content: center;
  border: 2rpx solid var(--st-green);
  border-radius: 42rpx;
  background: #fff;
  color: #1f9f4a;
  font-size: 30rpx;
  font-weight: 700;
  box-sizing: border-box;
}

.cm-card {
  margin-bottom: 20rpx;
  padding: 20rpx 20rpx 18rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .04);
}
.cm-card-main { display: flex; }
.cm-cover {
  width: 300rpx;
  height: 190rpx;
  overflow: hidden;
  border-radius: 18rpx;
  background: #eaf7ec;
  flex: none;
}
.cm-cover-img { display: block; width: 100%; height: 100%; }
.cm-cover-fallback { font-size: 26rpx; }
.cm-info { display: flex; flex: 1; min-width: 0; margin-left: 18rpx; flex-direction: column; }
.cm-title {
  display: -webkit-box;
  overflow: hidden;
  color: var(--st-ink);
  font-size: 29rpx;
  font-weight: 800;
  line-height: 1.36;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.cm-meta { display: block; margin-top: 8rpx; color: var(--st-ink-3); font-size: 22rpx; }
.cm-progress { display: flex; margin-top: auto; padding-top: 12rpx; align-items: center; }
.cm-bar { flex: 1; height: 10rpx; overflow: hidden; border-radius: 5rpx; background: #eef2ee; }
.cm-bar-inner { height: 100%; border-radius: 5rpx; background: linear-gradient(90deg, #35b85a, #22a048); }
.cm-pct { margin-left: 12rpx; color: #1f9f4a; font-size: 21rpx; font-weight: 700; }
.cm-card-foot { display: flex; margin-top: 16rpx; justify-content: flex-end; }
.cm-foot-btn {
  display: flex;
  height: 56rpx;
  margin-left: 16rpx;
  padding: 0 26rpx;
  align-items: center;
  border: 1rpx solid var(--st-field-line);
  border-radius: 999rpx;
  color: var(--st-ink-2);
  font-size: 23rpx;
}
.cm-foot-btn.primary {
  border-color: transparent;
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  color: #fff;
  font-weight: 700;
}
</style>
