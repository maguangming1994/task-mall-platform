<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { getTutorDashboard } from '@/api/courses'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course_tutor'))
const stats = ref({ course_count: 0, published_count: 0, pending_count: 0, rejected_count: 0, student_count: 0, is_tutor: false })
const loading = ref(true)

async function load() {
  loading.value = true
  try {
    stats.value = await getTutorDashboard(auth.accessToken as string)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function goCourses() { uni.navigateTo({ url: '/pages-course/tutor-courses' }) }
function goCreate() { uni.navigateTo({ url: '/pages-course/tutor-course-edit' }) }
function goApply() { uni.navigateTo({ url: '/pages-course/apply' }) }

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/tutor-dashboard')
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
    <view v-else-if="loading" class="hint">加载中…</view>
    <template v-else>
      <view v-if="!stats.is_tutor" class="card cta">
        <text class="cta-title">你还没有导师身份</text>
        <text class="cta-desc">通过认证后即可创建课程、上传章节并接收学员。</text>
        <view class="btn" @click="goApply">去认证申请</view>
      </view>
      <template v-else>
        <view class="grid">
          <view class="stat"><text class="stat-label">课程总数</text><text class="stat-value">{{ stats.course_count }}</text></view>
          <view class="stat"><text class="stat-label">已发布</text><text class="stat-value">{{ stats.published_count }}</text></view>
          <view class="stat"><text class="stat-label">待审核</text><text class="stat-value">{{ stats.pending_count }}</text></view>
          <view class="stat"><text class="stat-label">学员数</text><text class="stat-value">{{ stats.student_count }}</text></view>
        </view>

        <view v-if="stats.rejected_count" class="notice">有 {{ stats.rejected_count }} 门课程被驳回，请修改后重新提交。</view>

        <view class="card">
          <view class="row" @click="goCourses">
            <text class="row-title">我的课程</text>
            <text class="row-arrow">编辑大纲 · 提交审核 ›</text>
          </view>
          <view class="row" @click="goCreate">
            <text class="row-title">创建新课程</text>
            <text class="row-arrow">录播 / 图文专栏 ›</text>
          </view>
          <view class="row" @click="goApply">
            <text class="row-title">认证信息</text>
            <text class="row-arrow">查看导师认证 ›</text>
          </view>
        </view>
      </template>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx; }
.grid { display: flex; flex-wrap: wrap; margin: 0 -8rpx; }
.stat { width: calc(50% - 16rpx); margin: 8rpx; padding: 24rpx; background: #fff; border-radius: 18rpx; }
.stat-label { display: block; font-size: 22rpx; color: var(--muted); }
.stat-value { display: block; margin-top: 10rpx; font-size: 44rpx; font-weight: 800; color: var(--ink); }
.notice { margin-top: 18rpx; padding: 18rpx 22rpx; border-radius: 14rpx; background: #FFF5E2; color: #B77B12; font-size: 23rpx; }
.card { margin-top: 18rpx; padding: 8rpx 24rpx; background: #fff; border-radius: 20rpx; }
.row { display: flex; align-items: center; padding: 26rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.row:last-child { border-bottom: 0; }
.row-title { flex: 1; font-size: 27rpx; font-weight: 700; color: var(--ink); }
.row-arrow { font-size: 22rpx; color: var(--muted); }
.cta { padding: 40rpx 28rpx; text-align: center; }
.cta-title { display: block; font-size: 32rpx; font-weight: 800; color: var(--ink); }
.cta-desc { display: block; margin: 12rpx 0 28rpx; font-size: 24rpx; color: var(--muted); line-height: 1.6; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 28rpx; font-weight: 800; }
.hint { padding: 120rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
</style>
