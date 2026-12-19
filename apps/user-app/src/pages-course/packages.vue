<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { getCourseMeta, listCoursePackages, type CourseMeta, type CoursePackageCard } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const meta = ref<CourseMeta | null>(null)
const items = ref<CoursePackageCard[]>([])
const loading = ref(false)
const keyword = ref('')
const accessType = ref('')
const categoryId = ref('')

const accessTabs = computed(() => [{ value: '', label: '全部' }, ...(meta.value?.access_types ?? [])])

function priceText(item: CoursePackageCard) {
  if (item.access_type === 'permission') return '权限准入'
  if (item.access_type === 'free' || item.sale_type === 'free') return '免费'
  if (item.sale_type === 'points') return `${item.points_price} 积分`
  return `¥${(item.price_cents / 100).toFixed(2)}`
}

async function load() {
  loading.value = true
  try {
    const result = await listCoursePackages({
      access_type: accessType.value || undefined,
      category_id: categoryId.value || undefined,
      keyword: keyword.value.trim() || undefined,
      page: 1,
      page_size: 30,
    })
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '课程包加载失败', icon: 'none' })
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

function pickAccess(value: string) {
  accessType.value = value
  void load()
}

function openPackage(id: string) {
  uni.navigateTo({ url: `/pages-course/package-detail?id=${id}` })
}

function openCatalog() {
  uni.navigateTo({ url: '/pages-course/catalog' })
}

function openSquare() {
  uni.navigateTo({ url: '/pages-course/index' })
}

function openMyPackages() {
  uni.navigateTo({ url: '/pages-course/my-packages' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-course/index' })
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
    <image class="st-hero st-hero--course" src="/static/study-ui/hero-course-tall.png" mode="scaleToFill" />

    <view class="st-top st-top--tall">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">课程包</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--tall">
      <image class="cp-hero" src="/static/study-ui/packages-hero.png" mode="widthFix" />

      <view class="st-search">
        <image class="st-search-icon" src="/static/study-ui/icons/search-gray.png" mode="aspectFit" />
        <input
          v-model="keyword"
          class="st-search-input"
          placeholder="搜索课程包"
          placeholder-class="st-search-ph"
          confirm-type="search"
          @confirm="load"
        />
        <view class="st-search-btn" @click="load">搜索</view>
      </view>

      <view class="cp-quick-wrap">
        <image class="cp-quick" src="/static/study-ui/packages-quick.png" mode="widthFix" />
        <view class="cp-quick-zones">
          <view class="cp-quick-zone" @click="openCatalog" />
          <view class="cp-quick-zone" @click="openSquare" />
          <view class="cp-quick-zone" @click="openMyPackages" />
        </view>
      </view>

      <scroll-view scroll-x class="cp-filter" :show-scrollbar="false">
        <text class="cp-filter-label">筛选</text>
        <view
          v-for="tab in accessTabs"
          :key="tab.value"
          :class="['cp-chip', accessType === tab.value ? 'on' : '']"
          @click="pickAccess(tab.value)"
        >{{ tab.label }}</view>
      </scroll-view>

      <view v-if="loading" class="cp-list">
        <view v-for="i in 3" :key="i" class="cp-skel-card">
          <view class="cp-skel-cover st-skel" />
          <view class="cp-skel-main">
            <view class="cp-skel-line st-skel" />
            <view class="cp-skel-line mid st-skel" />
            <view class="cp-skel-line short st-skel" />
          </view>
        </view>
        <view class="cp-loading">
          <view class="cp-spinner" />
          <text>加载中...</text>
        </view>
      </view>

      <view v-else-if="!items.length" class="st-empty cp-empty">
        <image class="st-empty-art cp-empty-art" src="/static/study-ui/empty-box.png" mode="aspectFit" />
        <text class="st-empty-title">暂无课程包</text>
        <text class="st-empty-sub">换个分类或关键词试试。</text>
      </view>

      <view v-else class="cp-list">
        <view v-for="item in items" :key="item.id" class="cp-card" @click="openPackage(item.id)">
          <view class="cp-cover">
            <image v-if="item.cover" class="cp-cover-img" :src="resolveApiAssetUrl(item.cover)" mode="aspectFill" />
            <view v-else class="st-board cp-cover-fallback"><text class="st-board-label">课程包</text><text class="st-board-title">{{ item.title }}</text></view>
          </view>
          <view class="cp-info">
            <text class="cp-title">{{ item.title }}</text>
            <text v-if="item.subtitle" class="cp-subtitle">{{ item.subtitle }}</text>
            <view class="cp-tags">
              <text class="st-tag">{{ item.course_count }} 门课程</text>
              <text v-if="item.visible_scope === 'all'" class="st-tag">跨校</text>
              <text v-if="item.access_type === 'permission'" class="st-tag st-tag--amber">{{ item.access_label }}</text>
              <text v-if="item.category" class="st-tag st-tag--gray">{{ item.category.name }}</text>
            </view>
            <view class="cp-foot">
              <text class="cp-price">{{ priceText(item) }}</text>
              <text class="cp-meta">{{ item.student_count }} 人报名</text>
            </view>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
@import "../styles/study-ui.css";

.st-sheet--tall { padding-bottom: 50rpx; }

.cp-hero {
  display: block;
  width: calc(100% - 40rpx);
  margin: 16rpx 20rpx 0;
  border-radius: 30rpx;
}

.cp-quick-wrap {
  position: relative;
  margin: 22rpx 20rpx 0;
}
.cp-quick {
  display: block;
  width: 100%;
  border-radius: 20rpx;
}
.cp-quick-zones {
  position: absolute;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  display: flex;
}
.cp-quick-zone { flex: 1; }

.cp-filter {
  margin-top: 26rpx;
  padding: 0 20rpx;
  white-space: nowrap;
}
.cp-filter-label {
  display: inline-block;
  margin-right: 8rpx;
  color: var(--st-ink);
  font-size: 27rpx;
  font-weight: 700;
  vertical-align: middle;
}
.cp-chip {
  display: inline-flex;
  height: 56rpx;
  margin-right: 12rpx;
  padding: 0 22rpx;
  align-items: center;
  border: 1rpx solid var(--st-field-line);
  border-radius: 999rpx;
  background: #fff;
  color: var(--st-ink-2);
  font-size: 23rpx;
  vertical-align: middle;
}
.cp-chip.on {
  border-color: var(--st-green-line);
  background: #e4f7e7;
  color: #1f8f44;
  font-weight: 700;
}

.cp-list { padding: 26rpx 20rpx 0; }
.cp-skel-card {
  display: flex;
  margin-bottom: 20rpx;
  padding: 20rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 24rpx;
  background: #fff;
}
.cp-skel-cover { width: 150rpx; height: 110rpx; border-radius: 14rpx; flex: none; }
.cp-skel-main { flex: 1; margin-left: 18rpx; padding-top: 6rpx; }
.cp-skel-line { height: 26rpx; margin-bottom: 16rpx; border-radius: 8rpx; }
.cp-skel-line.mid { width: 62%; }
.cp-skel-line.short { width: 38%; }
.cp-loading {
  display: flex;
  margin-top: 10rpx;
  align-items: center;
  justify-content: center;
  gap: 14rpx;
  color: var(--st-ink);
  font-size: 26rpx;
}
.cp-spinner {
  width: 38rpx;
  height: 38rpx;
  border: 5rpx solid #e2f2e5;
  border-top-color: var(--st-green);
  border-radius: 50%;
  animation: cp-spin .9s linear infinite;
}
@keyframes cp-spin {
  to { transform: rotate(360deg); }
}
@media (prefers-reduced-motion: reduce) {
  .cp-spinner { animation: none; }
}

.cp-empty { padding-top: 40rpx; }
.cp-empty-art { width: 450rpx; }

.cp-card {
  display: flex;
  margin-bottom: 20rpx;
  padding: 20rpx;
  border: 1rpx solid var(--st-line);
  border-radius: 26rpx;
  background: #fff;
  box-shadow: 0 6rpx 18rpx rgba(30, 80, 40, .04);
}
.cp-cover {
  width: 300rpx;
  height: 210rpx;
  overflow: hidden;
  border-radius: 18rpx;
  background: #eaf7ec;
  flex: none;
}
.cp-cover-img { display: block; width: 100%; height: 100%; }
.cp-cover-fallback { font-size: 30rpx; }
.cp-info { display: flex; flex: 1; min-width: 0; margin-left: 18rpx; flex-direction: column; }
.cp-title {
  display: -webkit-box;
  overflow: hidden;
  color: var(--st-ink);
  font-size: 29rpx;
  font-weight: 800;
  line-height: 1.36;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.cp-subtitle {
  display: -webkit-box;
  margin-top: 6rpx;
  overflow: hidden;
  color: var(--st-ink-3);
  font-size: 22rpx;
  line-height: 1.4;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 1;
}
.cp-tags { display: flex; margin-top: 10rpx; flex-wrap: wrap; gap: 8rpx; }
.cp-foot { display: flex; margin-top: auto; padding-top: 12rpx; align-items: baseline; justify-content: space-between; }
.cp-price { color: var(--st-green); font-size: 28rpx; font-weight: 800; }
.cp-meta { color: var(--st-ink-3); font-size: 21rpx; }
</style>
