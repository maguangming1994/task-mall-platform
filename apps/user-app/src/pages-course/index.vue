<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { getCourseMeta, listCourses, type CourseCard, type CourseMeta } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const meta = ref<CourseMeta | null>(null)
const items = ref<CourseCard[]>([])
const loading = ref(false)
const keyword = ref('')
const type = ref('')
const accessType = ref('')
const categoryId = ref('')
const sort = ref('latest')

const typeTabs = computed(() => [{ value: '', label: '全部' }, ...(meta.value?.types ?? [])])
const accessTabs = computed(() => [{ value: '', label: '全部' }, ...(meta.value?.access_types ?? [])])

async function load() {
  loading.value = true
  try {
    const result = await listCourses({
      type: type.value || undefined,
      access_type: accessType.value || undefined,
      category_id: categoryId.value || undefined,
      keyword: keyword.value.trim() || undefined,
      sort: sort.value,
      page: 1,
      page_size: 30,
    })
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '课程加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function init() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  try {
    meta.value = await getCourseMeta()
  } catch {
    meta.value = null
  }
  await load()
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages-course/detail?id=${id}` })
}

function openPackages() {
  uni.navigateTo({ url: '/pages-course/packages' })
}

function openCatalog() {
  uni.navigateTo({ url: '/pages-course/catalog' })
}

function onSearch() {
  void load()
}

function pickType(value: string) {
  type.value = value
  void load()
}

function pickAccess(value: string) {
  accessType.value = value
  void load()
}

function pickCategory(value: string) {
  categoryId.value = value
  void load()
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/index/index' })
}

onLoad(() => { void init() })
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
        <text class="st-nav-title">在线课程</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--course">
      <image class="ci-banner" src="/static/study-ui/course-banner.png" mode="widthFix" />

      <view class="st-search">
        <image class="st-search-icon" src="/static/study-ui/icons/search-gray.png" mode="aspectFit" />
        <input
          v-model="keyword"
          class="st-search-input"
          placeholder="搜索课程或导师"
          placeholder-class="st-search-ph"
          confirm-type="search"
          @confirm="onSearch"
        />
        <view class="st-search-btn" @click="onSearch">搜索</view>
      </view>

      <view class="ci-quick">
        <image class="ci-quick-item" src="/static/study-ui/quick-package.png" mode="scaleToFill" @click="openPackages" />
        <image class="ci-quick-item" src="/static/study-ui/quick-catalog.png" mode="scaleToFill" @click="openCatalog" />
      </view>

      <view class="ci-tabs">
        <view
          v-for="tab in typeTabs"
          :key="tab.value"
          :class="['ci-tab', type === tab.value ? 'on' : '']"
          @click="pickType(tab.value)"
        >
          <text>{{ tab.label }}</text>
          <view v-if="type === tab.value" class="ci-tab-line" />
        </view>
      </view>

      <scroll-view scroll-x class="ci-chips" :show-scrollbar="false">
        <view
          v-for="tab in accessTabs"
          :key="tab.value"
          :class="['ci-chip', accessType === tab.value ? 'on' : '']"
          @click="pickAccess(tab.value)"
        >{{ tab.label }}</view>
      </scroll-view>

      <view v-if="loading" class="ci-list">
        <view v-for="i in 3" :key="i" class="ci-skel-card">
          <view class="ci-skel-cover st-skel" />
          <view class="ci-skel-main">
            <view class="ci-skel-line st-skel" />
            <view class="ci-skel-line short st-skel" />
            <view class="ci-skel-line tiny st-skel" />
          </view>
        </view>
      </view>

      <view v-else-if="!items.length" class="st-empty ci-empty">
        <image class="st-empty-art" src="/static/study-ui/empty-box.png" mode="aspectFit" />
        <text class="st-empty-title">暂无课程</text>
        <text class="st-empty-sub">换个分类或关键词试试。</text>
      </view>

      <view v-else class="ci-list">
        <view v-for="course in items" :key="course.id" class="ci-card" @click="openDetail(course.id)">
          <view class="ci-cover">
            <image v-if="course.cover" class="ci-cover-img" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
            <view v-else class="st-board ci-cover-fallback"><text class="st-board-label">在线课程</text><text class="st-board-title">{{ course.title }}</text></view>
          </view>
          <view class="ci-info">
            <text class="ci-title">{{ course.title }}</text>
            <view class="ci-tags">
              <text class="st-tag">{{ course.type === 'column' ? '图文专栏' : '录播课' }}</text>
              <text v-if="course.visible_scope === 'all'" class="st-tag">跨校</text>
              <text v-if="course.access_type === 'permission'" class="st-tag st-tag--amber">{{ course.access_label }}</text>
              <text v-if="course.category" class="st-tag st-tag--gray">{{ course.category.name }}</text>
            </view>
            <text class="ci-meta">{{ course.lesson_count }} 节 · {{ course.student_count }} 人学习</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
@import "../styles/study-ui.css";

.st-sheet--course { padding-bottom: 50rpx; }

.ci-banner {
  display: block;
  width: calc(100% - 40rpx);
  margin: 16rpx 20rpx 0;
  border-radius: 36rpx;
}

.ci-quick {
  display: flex;
  margin: 22rpx 20rpx 0;
  gap: 16rpx;
}
.ci-quick-item {
  width: calc((100% - 16rpx) / 2);
  height: 172rpx;
  border-radius: 26rpx;
}

.ci-tabs {
  display: flex;
  margin: 28rpx 24rpx 0;
  align-items: flex-end;
  gap: 44rpx;
  border-bottom: 1rpx solid var(--st-line);
}
.ci-tab {
  position: relative;
  padding-bottom: 14rpx;
  color: var(--st-ink-2);
  font-size: 29rpx;
  line-height: 1.3;
}
.ci-tab.on { color: var(--st-ink); font-size: 33rpx; font-weight: 800; }
.ci-tab-line {
  position: absolute;
  right: 0;
  bottom: -2rpx;
  left: 0;
  width: 52rpx;
  height: 6rpx;
  margin: 0 auto;
  border-radius: 3rpx;
  background: var(--st-green);
}

.ci-chips {
  margin-top: 22rpx;
  padding: 0 20rpx;
  white-space: nowrap;
}
.ci-chip {
  display: inline-flex;
  height: 60rpx;
  margin-right: 14rpx;
  padding: 0 26rpx;
  align-items: center;
  border: 1rpx solid var(--st-field-line);
  border-radius: 999rpx;
  background: #fff;
  color: var(--st-ink-2);
  font-size: 24rpx;
}
.ci-chip.on {
  border-color: var(--st-green-line);
  background: #e4f7e7;
  color: #1f8f44;
  font-weight: 700;
}

.ci-list { padding: 22rpx 20rpx 0; }
.ci-card {
  display: flex;
  margin-bottom: 20rpx;
  padding: 20rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .04);
}
.ci-cover {
  width: 360rpx;
  height: 220rpx;
  overflow: hidden;
  border-radius: 18rpx;
  background: #eaf7ec;
  flex: none;
}
.ci-cover-img { display: block; width: 100%; height: 100%; }
.ci-cover-fallback { font-size: 30rpx; }
.ci-info {
  display: flex;
  flex: 1;
  min-width: 0;
  margin-left: 18rpx;
  flex-direction: column;
}
.ci-title {
  display: -webkit-box;
  overflow: hidden;
  color: var(--st-ink);
  font-size: 29rpx;
  font-weight: 800;
  line-height: 1.36;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.ci-tags {
  display: flex;
  margin-top: 10rpx;
  flex-wrap: wrap;
  gap: 8rpx;
}
.ci-meta {
  display: block;
  margin-top: 12rpx;
  color: var(--st-ink-3);
  font-size: 23rpx;
}

.ci-skel-card {
  display: flex;
  margin-bottom: 20rpx;
  padding: 20rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
}
.ci-skel-cover { width: 360rpx; height: 220rpx; border-radius: 18rpx; flex: none; }
.ci-skel-main { flex: 1; margin-left: 18rpx; padding-top: 6rpx; }
.ci-skel-line { height: 28rpx; margin-bottom: 16rpx; border-radius: 8rpx; }
.ci-skel-line.short { width: 70%; }
.ci-skel-line.tiny { width: 46%; height: 22rpx; }

.ci-empty { padding-top: 60rpx; }
.ci-empty .st-empty-art { width: 460rpx; }
</style>
