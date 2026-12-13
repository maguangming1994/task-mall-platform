<template>
  <CirclePageShell current="courses">
    <view v-if="customActive && customPage" class="custom-deco">
      <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
    </view>
    <template v-else>
    <view v-if="loading" class="skeleton">
      <view v-for="i in 3" :key="i" class="tm-skeleton skel-card" />
    </view>

    <view v-else-if="items.length" class="list">
      <view v-for="course in items" :key="course.id" class="course-card" @click="openCourse(course.id)">
        <view class="course-cover">
          <image v-if="course.cover" class="course-cover-img" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
          <text v-else class="course-cover-text">{{ course.title.slice(0, 1) }}</text>
        </view>
        <view class="course-main">
          <text class="course-title">{{ course.title }}</text>
          <text class="course-sub">{{ course.subtitle || '圈内共享课程' }}</text>
          <view class="course-foot">
            <text class="course-meta">{{ course.lesson_count }} 节 · {{ course.student_count }} 人学习</text>
            <text class="course-price">{{ priceText(course) }}</text>
          </view>
        </view>
      </view>
      <view class="load-more" @click="loadMore">
        {{ hasMore ? (loadingMore ? '加载中…' : '加载更多') : '没有更多了' }}
      </view>
    </view>

    <view v-else class="empty">
      <text class="empty-title">圈内暂时没有课程</text>
      <text class="empty-note">平台公开课程与本校课程会展示在这里。</text>
    </view>
    </template>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { listCircleCourses, type CircleCourseItem } from '@/api/circles'
import { resolveApiAssetUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const items = ref<CircleCourseItem[]>([])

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
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const loadingMore = ref(false)

onShow(() => {
  if (!ensureCircleEntry()) return
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  page.value = 1
  items.value = []
  loading.value = true
  const circle = circleStore.circle
  if (circle) void decorationStore.ensure(circle.id, auth.accessToken || null)
  await load(true)
}

async function load(reset: boolean) {
  const circle = circleStore.circle
  if (!circle) return
  try {
    const result = await listCircleCourses(circle.id, { page: page.value, page_size: 20 }, auth.accessToken || null)
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '课程加载失败', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

async function loadMore() {
  loadingMore.value = true
  page.value += 1
  await load(false)
  if (!hasMore.value) page.value = Math.max(1, page.value - 1)
}

function priceText(course: CircleCourseItem) {
  if (course.sale_type === 'free') return '免费'
  if (course.sale_type === 'points') return `${course.points_price} 积分`
  return `¥${(course.price_cents / 100).toFixed(2)}`
}

function openCourse(id: string) {
  uni.navigateTo({ url: `/pages-course/detail?id=${encodeURIComponent(id)}` })
}
</script>

<style scoped>
.custom-deco { padding-bottom: 8rpx; }
.skeleton { display: flex; flex-direction: column; gap: 18rpx; }
.skel-card { height: 200rpx; border-radius: 30rpx; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.course-card { display: flex; gap: 20rpx; padding: 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 32rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.course-cover {
  display: flex; width: 168rpx; height: 132rpx; align-items: center; justify-content: center; flex: none;
  overflow: hidden; border-radius: 24rpx;
  background: linear-gradient(135deg, #12a66a, #0b7a4d);
}
.course-cover-img { width: 100%; height: 100%; }
.course-cover-text { color: #fff; font-size: 46rpx; font-weight: 800; }
.course-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.course-title { overflow: hidden; color: var(--tm-theme-ink); font-size: 26rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.course-sub { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 1; color: var(--tm-theme-ink-3); font-size: 21rpx; }
.course-foot { display: flex; align-items: center; justify-content: space-between; margin-top: auto; }
.course-meta { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.course-price { color: #e56a16; font-size: 24rpx; font-weight: 800; }
.load-more { padding: 24rpx; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.empty { display: flex; flex-direction: column; gap: 10rpx; padding: 70rpx 30rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 32rpx; background: #fff; text-align: center; }
.empty-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; }
.empty-note { color: var(--tm-theme-ink-3); font-size: 21rpx; }
</style>
