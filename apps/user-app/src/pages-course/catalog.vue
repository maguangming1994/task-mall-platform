<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { getCourseCatalog, type CourseCatalogGroup, type CoursePackageCard } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const categories = ref<Array<{ id: string; name: string; package_count: number; course_count: number }>>([])
const groups = ref<CourseCatalogGroup[]>([])
const categoryId = ref('')
const loading = ref(false)
const errorText = ref('')

function packagePrice(item: CoursePackageCard) {
  if (item.access_type === 'permission') return '权限准入'
  if (item.access_type === 'free' || item.sale_type === 'free') return '免费'
  if (item.sale_type === 'points') return `${item.points_price} 积分`
  return `¥${(item.price_cents / 100).toFixed(2)}`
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

function pickCategory(id: string) {
  categoryId.value = id
  void load()
}

function openPackage(id: string) {
  uni.navigateTo({ url: `/pages-course/package-detail?id=${id}` })
}

function openCourse(id: string) {
  uni.navigateTo({ url: `/pages-course/detail?id=${id}` })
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
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course" />
    <template v-else>
      <view class="top">
        <text class="page-title">课程目录</text>
        <text class="page-desc">按分类浏览课程包与课程，点开查看章节课时</text>
      </view>

      <scroll-view scroll-x class="chips">
        <view :class="['chip', categoryId === '' ? 'on' : '']" @click="pickCategory('')">全部分类</view>
        <view
          v-for="cat in categories"
          :key="cat.id"
          :class="['chip', categoryId === cat.id ? 'on' : '']"
          @click="pickCategory(cat.id)"
        >{{ cat.name }}</view>
      </scroll-view>

      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="errorText" class="hint">{{ errorText }}</view>
      <view v-else-if="!groups.length" class="empty">暂无课程内容</view>

      <view v-for="group in groups" :key="group.category.id ?? 'uncategorized'" class="group">
        <view class="group-head">
          <text class="group-title">{{ group.category.name }}</text>
          <text class="group-meta">{{ group.packages.length }} 个课程包 · {{ group.courses.length }} 门课程</text>
        </view>

        <view v-for="item in group.packages" :key="item.id" class="pack" @click="openPackage(item.id)">
          <image v-if="item.cover" class="pack-cover" :src="resolveApiAssetUrl(item.cover)" mode="aspectFill" />
          <view v-else class="pack-cover pack-fallback">{{ item.title.slice(0, 1) }}</view>
          <view class="pack-body">
            <view class="pack-top">
              <text class="pack-title">{{ item.title }}</text>
              <text class="pack-price">{{ packagePrice(item) }}</text>
            </view>
            <text class="pack-meta">{{ item.course_count }} 门课程 · {{ item.student_count }} 人报名</text>
            <text v-if="item.subtitle" class="pack-sub">{{ item.subtitle }}</text>
          </view>
        </view>

        <view v-for="course in group.courses" :key="course.id" class="course" @click="openCourse(course.id)">
          <image v-if="course.cover" class="course-cover" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
          <view v-else class="course-cover course-fallback">{{ course.title.slice(0, 1) }}</view>
          <view class="course-body">
            <text class="course-title">{{ course.title }}</text>
            <text class="course-meta">{{ course.type === 'column' ? '图文专栏' : '录播课' }} · {{ course.lesson_count }} 节</text>
            <view class="chapters">
              <text v-for="chapter in course.chapters" :key="chapter.id" class="chapter-tag">{{ chapter.title }} {{ chapter.lesson_count }} 节</text>
            </view>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 40rpx; }
.top { padding: 32rpx 28rpx 20rpx; background: #fff; }
.page-title { display: block; font-size: 38rpx; font-weight: 800; color: var(--ink); }
.page-desc { display: block; margin-top: 8rpx; font-size: 23rpx; color: var(--muted); }
.chips { white-space: nowrap; padding: 16rpx 24rpx 0; }
.chip { display: inline-block; padding: 10rpx 24rpx; margin-right: 16rpx; border-radius: 28rpx; background: #fff; color: #42526A; font-size: 24rpx; }
.chip.on { background: var(--ink); color: #fff; font-weight: 700; }
.group { margin-top: 24rpx; padding: 0 24rpx; }
.group-head { display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 14rpx; }
.group-title { font-size: 30rpx; font-weight: 800; color: var(--ink); }
.group-meta { font-size: 21rpx; color: var(--muted); }
.pack { display: flex; padding: 20rpx; margin-bottom: 16rpx; background: linear-gradient(135deg, #F2FCF7, #FFFFFF); border-radius: 20rpx; }
.pack-cover { width: 160rpx; height: 120rpx; border-radius: 12rpx; background: #E7F9EF; }
.pack-fallback { display: flex; align-items: center; justify-content: center; font-size: 44rpx; font-weight: 800; color: var(--green-deep); }
.pack-body { flex: 1; min-width: 0; margin-left: 18rpx; }
.pack-top { display: flex; align-items: center; justify-content: space-between; }
.pack-title { flex: 1; font-size: 28rpx; font-weight: 700; color: var(--ink); }
.pack-price { margin-left: 12rpx; font-size: 26rpx; font-weight: 800; color: #F04438; }
.pack-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.pack-sub { display: block; margin-top: 6rpx; font-size: 21rpx; color: #5B6B80; }
.course { display: flex; padding: 20rpx; margin-bottom: 16rpx; background: #fff; border-radius: 20rpx; }
.course-cover { width: 150rpx; height: 110rpx; border-radius: 12rpx; background: #E7F9EF; }
.course-fallback { display: flex; align-items: center; justify-content: center; font-size: 40rpx; font-weight: 800; color: var(--green-deep); }
.course-body { flex: 1; min-width: 0; margin-left: 16rpx; }
.course-title { display: block; font-size: 27rpx; font-weight: 700; color: var(--ink); }
.course-meta { display: block; margin-top: 4rpx; font-size: 21rpx; color: var(--muted); }
.chapters { display: flex; flex-wrap: wrap; margin-top: 8rpx; }
.chapter-tag { padding: 2rpx 12rpx; margin: 0 10rpx 8rpx 0; border-radius: 8rpx; background: #F1F4F7; font-size: 20rpx; color: #5B6B80; }
.hint, .empty { padding: 120rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
</style>