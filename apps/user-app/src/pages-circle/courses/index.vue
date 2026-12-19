<template>
  <view :style="circleSafeArea" class="cu cu-wide">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToCampus">
          <text>‹</text>
          <text>校园版</text>
          <text>›</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="unread" class="cu-bell-dot" />
          </view>
          <view v-if="circleStore.isManager" class="cu-pill" @click="go('/pages-circle/mine/index')">
            <CircleIcon class="cu-pill-icon" name="settings-ink" />
            <text>圈子管理</text>
          </view>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
        <text class="cu-role">圈内课程</text>
      </view>

      <view class="co-search">
        <CircleIcon class="co-search-icon" name="search-muted" />
        <input
          v-model="keyword"
          class="co-search-input"
          type="text"
          placeholder="搜索圈内课程"
          placeholder-class="co-search-ph"
          confirm-type="search"
        />
        <text v-if="keyword" class="co-search-clear" @click="keyword = ''">×</text>
      </view>

      <view class="co-tabs">
        <view
          v-for="tab in tabs"
          :key="tab.value"
          class="co-tab"
          :class="{ on: status === tab.value }"
          @click="switchStatus(tab.value)"
        >{{ tab.label }}</view>
      </view>

      <view v-if="customActive && customPage" class="custom-deco">
        <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
      </view>

      <template v-else>
        <view v-if="loading" class="co-list">
          <view v-for="i in 2" :key="i" class="tm-skeleton co-skel" />
        </view>

        <view v-else-if="visibleItems.length" class="co-list">
          <view v-for="(course, index) in visibleItems" :key="course.id" class="co-card" @click="openCourse(course.id)">
            <image class="co-art" :src="artOf(course, index)" mode="aspectFit" />
            <text class="co-title">{{ course.title }}</text>
            <text class="co-summary">{{ course.summary || '圈内共享课程，和同学一起坚持上岸。' }}</text>
            <view class="co-tutor">
              <image class="co-avatar" :src="avatarOf(index)" mode="aspectFill" />
              <text class="co-tutor-name">{{ course.tutor?.name || '课程讲师' }}</text>
              <text class="co-tutor-role">课程讲师</text>
            </view>
            <view v-if="badgeOf(course)" class="co-badge">{{ badgeOf(course) }}</view>
          </view>

          <view v-if="hasMore" class="co-more" @click="loadMore">
            {{ loadingMore ? '加载中…' : '加载更多课程' }}
          </view>
        </view>

        <view v-else class="co-empty">
          <text class="co-empty-title">{{ keyword ? '没有匹配的课程' : emptyTitle }}</text>
          <text class="co-empty-note">{{ keyword ? '换个关键词试试，或清空搜索查看全部课程。' : '圈主上架课程后，会在这里和同学一起学习。' }}</text>
        </view>
      </template>
    </view>
    <CircleTabBar current="courses" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { getCircleHome, listCircleCourses, type CircleCourseItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'

type CourseStatus = 'all' | 'learning' | 'completed'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()

const tabs: Array<{ value: CourseStatus; label: string }> = [
  { value: 'all', label: '全部' },
  { value: 'learning', label: '在学' },
  { value: 'completed', label: '已完成' },
]
const artList = [
  '/static/circle-ui/05/card-1.png',
  '/static/circle-ui/05/card-2.png',
  '/static/circle-ui/05/card-3.png',
]
const avatarList = [
  '/static/circle-ui/05/avatar-lin.png',
  '/static/circle-ui/05/avatar-zhang.png',
  '/static/circle-ui/05/avatar-li.png',
]

const items = ref<CircleCourseItem[]>([])
const status = ref<CourseStatus>('all')
const keyword = ref('')
const unread = ref(false)
const loading = ref(true)
const loadingMore = ref(false)
const page = ref(1)
const hasMore = ref(false)

const customPage = computed(() => {
  const circle = circleStore.circle
  if (!circle || decorationStore.circleId !== circle.id) return null
  return decorationStore.page('courses')
})
const customActive = computed(() => Boolean(customPage.value?.sections.some((section) => isDecorationSectionVisible(section))))

const circleLinkOverrides: Record<string, string> = {
  tasks: '/pages-circle/tasks/index',
  community: '/pages-circle/posts/index',
  mall: '/pages-circle/courses/index',
  material: '/pages-circle/materials/index',
}

const visibleItems = computed(() => {
  const value = keyword.value.trim()
  if (!value) return items.value
  return items.value.filter((course) => {
    const haystack = `${course.title} ${course.summary || ''} ${course.tutor?.name || ''}`
    return haystack.includes(value)
  })
})

const emptyTitle = computed(() => {
  if (status.value === 'learning') return '还没有正在学习的课程'
  if (status.value === 'completed') return '还没有完成的课程'
  return '圈内暂时没有课程'
})

onShow(() => {
  if (!ensureCircleEntry()) return
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  page.value = 1
  items.value = []
  void decorationStore.ensure(circle.id, auth.accessToken || null)
  const [result, home] = await Promise.allSettled([
    listCircleCourses(circle.id, { status: status.value, page: 1, page_size: 20 }, auth.accessToken || null),
    getCircleHome(circle.id, auth.accessToken || null),
  ])
  if (result.status === 'fulfilled') {
    items.value = result.value.items
    hasMore.value = result.value.pagination.has_more
  } else {
    uni.showToast({ title: result.reason instanceof Error ? result.reason.message : '课程加载失败', icon: 'none' })
  }
  if (home.status === 'fulfilled') unread.value = Boolean(home.value.announcement_unread)
  loading.value = false
}

async function switchStatus(value: CourseStatus) {
  if (status.value === value) return
  status.value = value
  await reload()
}

async function loadMore() {
  const circle = circleStore.circle
  if (!circle || loadingMore.value) return
  loadingMore.value = true
  page.value += 1
  try {
    const result = await listCircleCourses(circle.id, { status: status.value, page: page.value, page_size: 20 }, auth.accessToken || null)
    items.value = [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch {
    page.value = Math.max(1, page.value - 1)
  } finally {
    loadingMore.value = false
  }
}

function badgeOf(course: CircleCourseItem) {
  const enrollment = course.enrollment
  if (!enrollment) return ''
  if (enrollment.status === 'completed') return '已完成'
  return enrollment.progress > 0 ? `已学 ${enrollment.progress}%` : ''
}

function artOf(course: CircleCourseItem, index: number) {
  const title = course.title
  if (/英语|阅读|作文|词汇|长难句/.test(title)) return artList[0]
  if (/政治|时政|史纲|马原/.test(title)) return artList[1]
  if (/数学|高数|线代|概率/.test(title)) return artList[2]
  return artList[index % artList.length]
}

function avatarOf(index: number) {
  return avatarList[index % avatarList.length]
}

function openCourse(id: string) {
  uni.navigateTo({ url: `/pages-circle/course-detail/index?id=${encodeURIComponent(id)}` })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function go(url: string) {
  uni.reLaunch({ url })
}

function backToCampus() {
  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}
</script>

<style scoped>
@import "../circle-ui.css";

.custom-deco { margin-top: 30rpx; }
.cu-title { margin-top: 32rpx; }

.co-search {
  display: flex;
  height: 68rpx;
  margin-top: 30rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 14rpx;
  border-radius: 999rpx;
  background: rgba(255, 255, 255, .94);
  box-shadow: 0 8rpx 22rpx rgba(43, 87, 168, .07);
}
.co-search-icon { width: 30rpx; height: 30rpx; flex: none; }
.co-search-input { height: 68rpx; flex: 1; color: #16233b; font-size: 26rpx; }
.co-search-ph { color: #8b99b0; font-size: 26rpx; }
.co-search-clear { width: 40rpx; color: #9aa9c0; font-size: 34rpx; text-align: center; }

.co-tabs { display: flex; margin-top: 44rpx; }
.co-tab {
  display: flex;
  height: 76rpx;
  margin: 0 5rpx;
  align-items: center;
  flex: 1;
  justify-content: center;
  border-radius: 999rpx;
  color: #22314f;
  font-size: 30rpx;
  font-weight: 700;
}
.co-tab.on {
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 10rpx 22rpx rgba(11, 91, 255, .24);
  color: #fff;
}

.co-list { display: flex; margin-top: 34rpx; flex-direction: column; gap: 34rpx; }
.co-skel { height: 283rpx; border-radius: 34rpx; }
.co-card {
  position: relative;
  overflow: hidden;
  padding: 34rpx 0 30rpx 34rpx;
  border-radius: 34rpx;
  background: linear-gradient(103deg, #ffffff 0%, #f2f8ff 44%, #dfeafd 100%);
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.co-art {
  position: absolute;
  top: 0;
  right: 0;
  width: 325rpx;
  height: 100%;
  pointer-events: none;
}
.co-title { display: block; color: #0d1b3e; font-size: 44rpx; font-weight: 800; letter-spacing: -.5rpx; }
.co-summary {
  display: -webkit-box;
  overflow: hidden;
  width: 60%;
  margin-top: 14rpx;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  color: #354866;
  font-size: 26rpx;
  line-height: 1.5;
}
.co-tutor { display: flex; margin-top: 20rpx; align-items: center; gap: 10rpx; }
.co-avatar { width: 64rpx; height: 64rpx; flex: none; border-radius: 50%; }
.co-tutor-name { color: #16233b; font-size: 29rpx; font-weight: 700; }
.co-tutor-role { color: #7a89a3; font-size: 24rpx; }
.co-badge {
  position: absolute;
  top: 26rpx;
  right: 20rpx;
  padding: 6rpx 14rpx;
  border-radius: 999rpx;
  background: rgba(255, 255, 255, .86);
  color: #0b5bff;
  font-size: 20rpx;
  font-weight: 700;
}

.co-more { padding: 20rpx 0 10rpx; color: #7a89a3; font-size: 24rpx; text-align: center; }

.co-empty {
  display: flex;
  margin-top: 44rpx;
  padding: 70rpx 40rpx;
  align-items: center;
  flex-direction: column;
  gap: 14rpx;
  border-radius: 34rpx;
  background: #fff;
  box-shadow: var(--cu-shadow);
}
.co-empty-title { color: #0d1b3e; font-size: 32rpx; font-weight: 700; }
.co-empty-note { color: #7a89a3; font-size: 25rpx; line-height: 1.5; text-align: center; }
.co-card .co-title {max-width:61%;font-size:38rpx;line-height:1.32;overflow-wrap:anywhere}
.co-card .co-summary {max-width:56%}
.co-card .co-tutor-name {max-width:180rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
</style>
