<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { listTutorCourses, submitTutorCourse, type TutorCourse } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course_tutor'))
const items = ref<TutorCourse[]>([])
const loading = ref(true)

const statusText: Record<string, string> = {
  draft: '草稿',
  pending: '审核中',
  published: '已发布',
  rejected: '已驳回',
  suspended: '已下架',
  archived: '已归档',
}

async function load() {
  loading.value = items.value.length === 0
  try {
    const result = await listTutorCourses(auth.accessToken as string)
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function edit(course: TutorCourse) {
  uni.navigateTo({ url: `/pages-course/tutor-course-edit?id=${course.id}` })
}

function create() {
  uni.navigateTo({ url: '/pages-course/tutor-course-edit' })
}

async function submit(course: TutorCourse) {
  try {
    await submitTutorCourse(course.id, auth.accessToken as string)
    uni.showToast({ title: '已提交审核', icon: 'success' })
    await load()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  }
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/tutor-courses')
    return
  }
  await load()
})
onShow(() => {
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_course_tutor" />
    <template v-else>
      <view class="top">
        <text class="title">我的课程</text>
        <view class="create" @click="create">+ 新建</view>
      </view>
      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="!items.length" class="empty">
        <text class="empty-title">还没有课程</text>
        <view class="btn" @click="create">创建第一门课</view>
      </view>
      <view v-else class="list">
        <view v-for="course in items" :key="course.id" class="card">
          <view class="card-main" @click="edit(course)">
            <image v-if="course.cover" class="cover" :src="resolveApiAssetUrl(course.cover)" mode="aspectFill" />
            <view v-else class="cover cover-fallback"><image src="/static/icons/cat-study.svg" mode="aspectFit" style="width:56rpx;height:56rpx;vertical-align:middle;flex:none" /></view>
            <view class="info">
              <text class="title">{{ course.title }}</text>
              <text class="meta">{{ course.type === 'column' ? '图文专栏' : '录播课' }} · {{ course.lesson_count }} 节 · {{ course.student_count }} 人</text>
              <view class="tags">
                <text :class="['status', course.status]">{{ statusText[course.status] }}</text>
                <text v-if="course.visible_scope === 'all'" class="cross">跨校</text>
              </view>
              <text v-if="course.reject_reason" class="reject">驳回原因：{{ course.reject_reason }}</text>
            </view>
          </view>
          <view class="foot">
            <text class="foot-btn" @click="edit(course)">编辑</text>
            <text
              v-if="course.status === 'draft' || course.status === 'rejected'"
              class="foot-btn primary"
              @click="submit(course)"
            >提交审核</text>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 40rpx; }
.top { display: flex; align-items: center; padding: 24rpx; background: #fff; }
.title { flex: 1; font-size: 32rpx; font-weight: 800; color: var(--ink); }
.create { padding: 12rpx 24rpx; border-radius: 26rpx; background: #E7F9EF; color: var(--green-deep); font-size: 24rpx; font-weight: 700; }
.list { padding: 20rpx 24rpx 0; }
.card { margin-bottom: 20rpx; background: #fff; border-radius: 20rpx; overflow: hidden; }
.card-main { display: flex; padding: 20rpx; }
.cover { width: 180rpx; height: 130rpx; border-radius: 12rpx; background: #E7F9EF; }
.cover-fallback { display: flex; align-items: center; justify-content: center; font-size: 46rpx; font-weight: 800; color: var(--green-deep); }
.info { flex: 1; min-width: 0; margin-left: 18rpx; }
.title { display: block; font-size: 28rpx; font-weight: 700; color: var(--ink); }
.meta { display: block; margin-top: 8rpx; font-size: 21rpx; color: var(--muted); }
.tags { display: flex; margin-top: 12rpx; }
.status { padding: 3rpx 12rpx; border-radius: 8rpx; background: #F1F4F7; font-size: 20rpx; color: #5B6B80; }
.status.published { background: #E7F9EF; color: var(--green-deep); }
.status.pending { background: #FFF5E2; color: #B77B12; }
.status.rejected { background: #FFEFEE; color: #F04438; }
.cross { margin-left: 10rpx; padding: 3rpx 12rpx; border-radius: 8rpx; background: #EAF1FF; color: #2F67DF; font-size: 20rpx; }
.reject { display: block; margin-top: 10rpx; font-size: 20rpx; color: #F04438; }
.foot { display: flex; justify-content: flex-end; padding: 0 20rpx 18rpx; }
.foot-btn { margin-left: 18rpx; padding: 10rpx 24rpx; border: 1rpx solid #E7ECF0; border-radius: 24rpx; font-size: 22rpx; color: #5B6B80; }
.foot-btn.primary { border-color: transparent; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-weight: 700; }
.hint, .empty { padding: 140rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; margin: 0 60rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
</style>
