<script setup lang="ts">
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

function pickCategory(value: string) {
  categoryId.value = value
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
        <text class="hero-title">课程包 · 一次报名学多门</text>
        <text class="hero-sub">组合课程更划算，报名后自动解锁包内全部课程</text>
        <view class="search">
          <input v-model="keyword" class="search-input" placeholder="搜索课程包" confirm-type="search" @confirm="load" />
          <text class="search-btn" @click="load">搜索</text>
        </view>
      </view>

      <view class="quick">
        <view class="quick-item" @click="openCatalog">
          <text class="quick-title">课程目录</text>
          <text class="quick-desc">按分类浏览课程包与课程</text>
        </view>
        <view class="quick-item" @click="openSquare">
          <text class="quick-title">课程广场</text>
          <text class="quick-desc">查看全部单门课程</text>
        </view>
        <view class="quick-item" @click="openMyPackages">
          <text class="quick-title">我的课程包</text>
          <text class="quick-desc">查看已报名课程包</text>
        </view>
      </view>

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
        <text class="empty-title">暂无课程包</text>
        <text class="empty-desc">换个分类或关键词试试</text>
      </view>
      <view v-else class="list">
        <view v-for="item in items" :key="item.id" class="card" @click="openPackage(item.id)">
          <image v-if="item.cover" class="cover" :src="resolveApiAssetUrl(item.cover)" mode="aspectFill" />
          <view v-else class="cover cover-fallback">{{ item.title.slice(0, 1) }}</view>
          <view class="info">
            <text class="title">{{ item.title }}</text>
            <text v-if="item.subtitle" class="subtitle">{{ item.subtitle }}</text>
            <view class="tags">
              <text class="tag pack">{{ item.course_count }} 门课程</text>
              <text v-if="item.visible_scope === 'all'" class="tag cross">跨校</text>
              <text v-if="item.access_type === 'permission'" class="tag permission">{{ item.access_label }}</text>
              <text v-if="item.category" class="tag">{{ item.category.name }}</text>
            </view>
            <view class="foot">
              <text class="price">{{ priceText(item) }}</text>
              <text class="meta">{{ item.student_count }} 人报名</text>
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
.chips { display: flex; flex-wrap: wrap; padding: 16rpx 24rpx 0; }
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
.tag.pack { background: #E7F9EF; color: var(--green-deep); }
.tag.cross { background: #E7F9EF; color: var(--green-deep); }
.tag.permission { background: #FFF3E0; color: #B26A00; }
.foot { display: flex; align-items: center; justify-content: space-between; margin-top: 16rpx; }
.price { font-size: 30rpx; font-weight: 800; color: #F04438; }
.meta { font-size: 20rpx; color: var(--muted); }
.hint, .empty { padding: 120rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); }
.empty-desc { display: block; margin-top: 10rpx; font-size: 24rpx; }
</style>