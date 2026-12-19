<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { getCourseCatalog, type CourseCatalogGroup, type CoursePackageCard } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

type CatalogChapter = {
  id: number
  title: string
  lesson_count: number
  lessons?: Array<{ id: number; title: string; locked?: boolean }>
}

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const categories = ref<Array<{ id: string; name: string; package_count: number; course_count: number }>>([])
const groups = ref<CourseCatalogGroup[]>([])
const categoryId = ref('')
const loading = ref(false)
const errorText = ref('')

const categoryLabel = computed(() => categories.value.find((c) => c.id === categoryId.value)?.name || '全部分类')

function packagePrice(item: CoursePackageCard) {
  if (item.access_type === 'permission') return '权限准入'
  if (item.access_type === 'free' || item.sale_type === 'free') return '免费'
  if (item.sale_type === 'points') return `${item.points_price} 积分`
  return `¥${(item.price_cents / 100).toFixed(2)}`
}

function chaptersOf(chapters: Array<{ id: number; title: string; lesson_count: number }> | undefined): CatalogChapter[] {
  return chapters ?? []
}

function lessonsOf(chapter: CatalogChapter) {
  return chapter.lessons ?? []
}

async function load() {
  loading.value = true
  errorText.value = ''
  try {
    const result = await getCourseCatalog(categoryId.value || undefined)
    categories.value = result.categories
    groups.value = result.groups
  } catch (error) {
    errorText.value = error instanceof Error ? error.message : '课程目录加载失败'
  } finally {
    loading.value = false
  }
}

function pickCategory() {
  const options = ['全部分类', ...categories.value.map((c) => c.name)]
  uni.showActionSheet({
    itemList: options,
    success: ({ tapIndex }) => {
      categoryId.value = tapIndex === 0 ? '' : categories.value[tapIndex - 1]?.id || ''
      void load()
    },
  })
}

function openPackage(id: string) {
  uni.navigateTo({ url: `/pages-course/package-detail?id=${id}` })
}

function openCourse(id: string) {
  uni.navigateTo({ url: `/pages-course/detail?id=${id}` })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-course/index' })
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) { loading.value = false; return }
  await load()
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
    <image class="st-hero st-hero--course" src="/static/study-ui/hero-course.png" mode="scaleToFill" />

    <view class="st-top st-top--course">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">课程目录</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--course">
      <image class="cc-tip" src="/static/study-ui/catalog-tip.png" mode="widthFix" />

      <view class="cc-select" @click="pickCategory">
        <image class="cc-select-ic" src="/static/study-ui/icons/layers-green.png" mode="aspectFit" />
        <text class="cc-select-text">{{ categoryLabel }}</text>
        <image class="cc-select-arrow" src="/static/study-ui/icons/chevron-down-ink.png" mode="aspectFit" />
      </view>

      <view v-if="loading" class="cc-list">
        <view v-for="i in 2" :key="i" class="cc-skel-card st-skel" />
      </view>
      <view v-else-if="errorText" class="st-empty cc-empty">
        <text class="st-empty-title">{{ errorText }}</text>
      </view>
      <view v-else-if="!groups.length" class="st-empty cc-empty">
        <image class="st-empty-art" src="/static/study-ui/empty-box.png" mode="aspectFit" />
        <text class="st-empty-title">暂无课程内容</text>
        <text class="st-empty-sub">换个分类试试。</text>
      </view>

      <view v-for="group in groups" :key="group.category.id ?? 'uncategorized'" class="cc-group">
        <view class="cc-group-head">
          <image class="cc-folder" src="/static/study-ui/catalog-folder.png" mode="aspectFit" />
          <view class="cc-group-main">
            <text class="cc-group-title">{{ group.category.name }}</text>
            <text class="cc-group-meta">{{ group.packages.length }} 个课程包 · {{ group.courses.length }} 门课程</text>
          </view>
          <image class="cc-group-arrow" src="/static/study-ui/icons/chevron-right-gray.png" mode="aspectFit" />
        </view>

        <view v-for="item in group.packages" :key="item.id" class="cc-item" @click="openPackage(item.id)">
          <view class="cc-item-top">
            <view class="cc-cover">
              <image v-if="item.cover" class="cc-cover-img" :src="resolveApiAssetUrl(item.cover)" mode="aspectFill" />
              <view v-else class="st-board cc-cover-fallback"><text class="st-board-label">课程包</text><text class="st-board-title">{{ item.title }}</text></view>
            </view>
            <view class="cc-item-info">
              <text class="cc-item-title">{{ item.title }}</text>
              <view class="cc-item-tags">
                <text class="st-tag">课程包 · {{ item.course_count }} 门课程</text>
                <text v-if="item.visible_scope === 'all'" class="st-tag">跨校</text>
                <text v-if="item.access_type === 'permission'" class="st-tag st-tag--amber">{{ item.access_label }}</text>
              </view>
              <text class="cc-item-meta">{{ packagePrice(item) }} · {{ item.student_count }} 人报名</text>
            </view>
            <image class="cc-item-arrow" src="/static/study-ui/icons/chevron-right-gray.png" mode="aspectFit" />
          </view>
        </view>

        <view v-for="course in group.courses" :key="course.id" class="cc-item" @click="openCourse(course.id)">
          <view class="cc-item-top">
            <view class="cc-cover">
              <image v-if="course.cover" class="cc-cover-img" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
              <view v-else class="st-board cc-cover-fallback"><text class="st-board-label">在线课程</text><text class="st-board-title">{{ course.title }}</text></view>
            </view>
            <view class="cc-item-info">
              <text class="cc-item-title">{{ course.title }}</text>
              <view class="cc-item-tags">
                <text class="st-tag">{{ course.type === 'column' ? '图文专栏' : '录播课' }} · {{ course.lesson_count }}节</text>
                <text v-if="course.visible_scope === 'all'" class="st-tag">跨校</text>
                <text v-if="course.access_type === 'permission'" class="st-tag st-tag--amber">{{ course.access_label }}</text>
              </view>
            </view>
            <image class="cc-item-arrow" src="/static/study-ui/icons/chevron-right-gray.png" mode="aspectFit" />
          </view>

          <view v-if="chaptersOf(course.chapters).length" class="cc-chapters">
            <view v-for="chapter in chaptersOf(course.chapters)" :key="chapter.id" class="cc-chapter">
              <view class="cc-chapter-head">
                <view class="cc-dot" />
                <image class="cc-chapter-chev" src="/static/study-ui/icons/chevron-down-green.png" mode="aspectFit" />
                <text class="cc-chapter-title">{{ chapter.title }}</text>
                <text class="cc-chapter-count">{{ chapter.lesson_count }}节</text>
              </view>
              <view v-for="lesson in lessonsOf(chapter)" :key="lesson.id" class="cc-lesson">
                <image class="cc-lesson-ic" src="/static/study-ui/icons/play-gray.png" mode="aspectFit" />
                <text class="cc-lesson-title">{{ lesson.title }}</text>
                <image v-if="lesson.locked" class="cc-lesson-lock" src="/static/study-ui/icons/lock-muted.png" mode="aspectFit" />
              </view>
            </view>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
@import "../styles/study-ui.css";

.st-sheet--course { padding-bottom: 50rpx; }

.cc-tip {
  display: block;
  width: calc(100% - 40rpx);
  margin: 16rpx 20rpx 0;
  border-radius: 28rpx;
}

.cc-select {
  display: flex;
  height: 76rpx;
  margin: 26rpx 20rpx 0;
  padding: 0 22rpx;
  align-items: center;
  gap: 12rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 20rpx;
  background: #fff;
  box-shadow: 0 4rpx 14rpx rgba(30, 80, 40, .04);
  box-sizing: border-box;
}
.cc-select-ic { width: 36rpx; height: 36rpx; flex: none; }
.cc-select-text { flex: 1; color: var(--st-ink); font-size: 28rpx; font-weight: 700; }
.cc-select-arrow { width: 30rpx; height: 30rpx; flex: none; }

.cc-list { padding: 22rpx 20rpx 0; }
.cc-skel-card { height: 240rpx; margin-bottom: 18rpx; border-radius: 26rpx; }
.cc-empty { padding-top: 60rpx; }
.cc-empty .st-empty-art { width: 420rpx; }

.cc-group { padding: 22rpx 20rpx 0; }
.cc-group-head {
  display: flex;
  margin-bottom: 18rpx;
  padding: 22rpx;
  align-items: center;
  gap: 16rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .04);
}
.cc-folder { width: 100rpx; height: 92rpx; flex: none; }
.cc-group-main { flex: 1; min-width: 0; }
.cc-group-title { display: block; color: var(--st-ink); font-size: 32rpx; font-weight: 800; line-height: 1.3; }
.cc-group-meta { display: block; margin-top: 6rpx; color: var(--st-ink-3); font-size: 23rpx; }
.cc-group-arrow { width: 30rpx; height: 30rpx; flex: none; }

.cc-item {
  margin-bottom: 18rpx;
  padding: 22rpx 20rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .04);
}
.cc-item-top { display: flex; align-items: flex-start; gap: 16rpx; }
.cc-cover {
  width: 300rpx;
  height: 140rpx;
  overflow: hidden;
  border-radius: 16rpx;
  background: #eaf7ec;
  flex: none;
}
.cc-cover-img { display: block; width: 100%; height: 100%; }
.cc-cover-fallback { font-size: 24rpx; }
.cc-item-info { flex: 1; min-width: 0; padding-top: 2rpx; }
.cc-item-title {
  display: -webkit-box;
  overflow: hidden;
  color: var(--st-ink);
  font-size: 28rpx;
  font-weight: 800;
  line-height: 1.34;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.cc-item-tags { display: flex; margin-top: 10rpx; flex-wrap: wrap; gap: 8rpx; }
.cc-item-meta { display: block; margin-top: 8rpx; color: var(--st-ink-3); font-size: 22rpx; }
.cc-item-arrow { width: 28rpx; height: 28rpx; margin-top: 54rpx; flex: none; }

.cc-chapters {
  position: relative;
  margin-top: 20rpx;
  padding-top: 4rpx;
  padding-left: 34rpx;
}
.cc-chapters::before {
  position: absolute;
  top: 34rpx;
  bottom: 28rpx;
  left: 13rpx;
  border-left: 2rpx dashed #9ed8ab;
  content: '';
}
.cc-chapter { margin-top: 14rpx; }
.cc-chapter-head {
  position: relative;
  display: flex;
  height: 68rpx;
  padding: 0 18rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 18rpx;
  background: #eaf8ec;
}
.cc-dot {
  position: absolute;
  top: 26rpx;
  left: -29rpx;
  width: 16rpx;
  height: 16rpx;
  border-radius: 50%;
  background: var(--st-green);
}
.cc-chapter-chev { width: 26rpx; height: 26rpx; flex: none; }
.cc-chapter-title { flex: 1; min-width: 0; color: var(--st-ink); font-size: 26rpx; font-weight: 800; }
.cc-chapter-count { flex: none; color: var(--st-ink-2); font-size: 22rpx; }
.cc-lesson {
  display: flex;
  height: 66rpx;
  padding: 0 18rpx 0 20rpx;
  align-items: center;
  gap: 10rpx;
}
.cc-lesson-ic { width: 30rpx; height: 30rpx; flex: none; }
.cc-lesson-title { flex: 1; min-width: 0; color: var(--st-ink); font-size: 24rpx; }
.cc-lesson-lock { width: 28rpx; height: 28rpx; flex: none; }
</style>
