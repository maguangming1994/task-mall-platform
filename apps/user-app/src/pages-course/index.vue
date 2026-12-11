<script setup lang="ts">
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

function priceText(course: CourseCard) {
  if (course.access_type === 'permission') return '权限准入'
  if (course.access_type === 'free' || course.sale_type === 'free') return '免费'
  if (course.sale_type === 'points') return `${course.points_price} 积分`
  return `¥${(course.price_cents / 100).toFixed(2)}`
}

function coverText(course: CourseCard) {
  return course.title.slice(0, 1)
}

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

onLoad(() => { void init() })
onPullDownRefresh(async () => {
  await load()
  uni.stopPullDownRefresh()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course" />
    <template v-else>
      <view class="hero">
        <text class="hero-title">新学期，跟对人学</text>
        <text class="hero-sub">录播课 · 图文专栏 · 随堂测验</text>
        <view class="search">
          <input v-model="keyword" class="search-input" placeholder="搜索课程 / 导师" confirm-type="search" @confirm="onSearch" />
          <text class="search-btn" @click="onSearch">搜索</text>
        </view>
      </view>

      <view class="quick">
        <view class="quick-item" @click="openPackages">
          <text class="quick-title">课程包</text>
          <text class="quick-desc">多门课程一次报名</text>
        </view>
        <view class="quick-item" @click="openCatalog">
          <text class="quick-title">课程目录</text>
          <text class="quick-desc">分类浏览章节课时</text>
        </view>
      </view>

      <scroll-view scroll-x class="tabs">
        <view
          v-for="tab in typeTabs"
          :key="tab.value"
          :class="['tab', type === tab.value ? 'on' : '']"
          @click="pickType(tab.value)"
        >{{ tab.label }}</view>
      </scroll-view>

      <view class="chips">
        <view
          v-for="tab in accessTabs"
          :key="tab.value"
          :class="['chip', accessType === tab.value ? 'on' : '']"
          @click="pickAccess(tab.value)"
        >{{ tab.label }}</view>
      </view>

      <scroll-view v-if="meta?.categories?.length" scroll-x class="chips cat">
        <view :class="['chip', categoryId === '' ? 'on' : '']" @click="pickCategory('')">全部分类</view>
        <view
          v-for="cat in meta.categories"
          :key="cat.id"
          :class="['chip', categoryId === cat.id ? 'on' : '']"
          @click="pickCategory(cat.id)"
        >{{ cat.name }}</view>
      </scroll-view>

      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="!items.length" class="empty">
        <text class="empty-title">暂无课程</text>
        <text class="empty-desc">换个分类或关键词试试</text>
      </view>
      <view v-else class="list">
        <view v-for="course in items" :key="course.id" class="card" @click="openDetail(course.id)">
          <image v-if="course.cover" class="cover" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
          <view v-else class="cover cover-fallback">{{ coverText(course) }}</view>
          <view class="info">
            <text class="title">{{ course.title }}</text>
            <text v-if="course.subtitle" class="subtitle">{{ course.subtitle }}</text>
            <view class="tags">
              <text class="tag">{{ course.type === 'column' ? '图文专栏' : '录播课' }}</text>
              <text v-if="course.visible_scope === 'all'" class="tag cross">跨校</text>
              <text v-if="course.access_type === 'permission'" class="tag permission">{{ course.access_label }}</text>
              <text v-if="course.category" class="tag">{{ course.category.name }}</text>
            </view>
            <view class="foot">
              <text class="price">{{ priceText(course) }}</text>
              <text class="meta">{{ course.lesson_count }} 节 · {{ course.student_count }} 人学习</text>
            </view>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 40rpx; }
.hero { padding: 32rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; }
.hero-title { display: block; font-size: 40rpx; font-weight: 800; }
.hero-sub { display: block; margin-top: 8rpx; font-size: 24rpx; opacity: .9; }
.search { display: flex; align-items: center; margin-top: 24rpx; padding: 0 20rpx; height: 76rpx; border-radius: 38rpx; background: rgba(255,255,255,.96); }
.search-input { flex: 1; font-size: 26rpx; color: var(--ink); }
.search-btn { font-size: 26rpx; font-weight: 700; color: var(--green-deep); padding-left: 16rpx; }
.quick { display: flex; padding: 20rpx 24rpx 0; }
.quick-item { flex: 1; margin-right: 16rpx; padding: 20rpx; background: #fff; border-radius: 20rpx; }
.quick-item:last-child { margin-right: 0; }
.quick-title { display: block; font-size: 27rpx; font-weight: 800; color: var(--ink); }
.quick-desc { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.tabs { white-space: nowrap; padding: 20rpx 24rpx 0; }
.tab { display: inline-block; margin-right: 24rpx; font-size: 28rpx; color: var(--muted); padding-bottom: 10rpx; }
.tab.on { color: var(--ink); font-weight: 800; border-bottom: 4rpx solid var(--green); }
.chips { display: flex; flex-wrap: wrap; padding: 12rpx 24rpx 0; }
.chips.cat { flex-wrap: nowrap; white-space: nowrap; padding-top: 8rpx; }
.chip { padding: 10rpx 24rpx; margin: 0 16rpx 12rpx 0; border-radius: 28rpx; background: #fff; color: #42526A; font-size: 24rpx; }
.chip.on { background: var(--ink); color: #fff; font-weight: 700; }
.list { padding: 16rpx 24rpx 0; }
.card { display: flex; padding: 20rpx; margin-bottom: 20rpx; background: #fff; border-radius: 20rpx; }
.cover { width: 200rpx; height: 150rpx; border-radius: 14rpx; background: #E7F9EF; }
.cover-fallback { display: flex; align-items: center; justify-content: center; font-size: 52rpx; font-weight: 800; color: var(--green-deep); }
.info { flex: 1; min-width: 0; margin-left: 20rpx; }
.title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); }
.subtitle { display: block; margin-top: 6rpx; font-size: 22rpx; color: var(--muted); }
.tags { display: flex; flex-wrap: wrap; margin-top: 10rpx; }
.tag { padding: 2rpx 12rpx; margin-right: 10rpx; border-radius: 8rpx; background: #F1F4F7; font-size: 20rpx; color: #5B6B80; }
.tag.cross { background: #E7F9EF; color: var(--green-deep); }
.tag.permission { background: #FFF3E0; color: #B26A00; }
.foot { display: flex; align-items: center; justify-content: space-between; margin-top: 16rpx; }
.price { font-size: 30rpx; font-weight: 800; color: #F04438; }
.meta { font-size: 20rpx; color: var(--muted); }
.hint, .empty { padding: 120rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); }
.empty-desc { display: block; margin-top: 10rpx; font-size: 24rpx; }
</style>
