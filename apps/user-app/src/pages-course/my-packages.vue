<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { cancelCoursePackageEnrollment, listMyCoursePackageEnrollments, type CoursePackageEnrollment } from '@/api/courses'
import { resolveApiAssetUrl } from '@/api/http'
import { formatDateTime } from '@/utils/dateTime'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_course'))
const tab = ref<'all' | 'active' | 'pending_payment' | 'cancelled'>('all')
const items = ref<CoursePackageEnrollment[]>([])
const loading = ref(false)

const tabs: Array<{ value: typeof tab.value; label: string }> = [
  { value: 'all', label: '全部' },
  { value: 'active', label: '已报名' },
  { value: 'pending_payment', label: '待支付' },
  { value: 'cancelled', label: '已取消' },
]

function sourceLabel(source: CoursePackageEnrollment['source']) {
  return source === 'cash' ? '付费' : source === 'points' ? '积分' : source === 'permission' ? '权限' : '免费'
}

function statusLabel(status: CoursePackageEnrollment['status']) {
  return status === 'pending_payment' ? '待支付' : status === 'cancelled' ? '已取消' : '已报名'
}

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = items.value.length === 0
  try {
    const result = await listMyCoursePackageEnrollments(
      tab.value === 'all' ? undefined : tab.value,
      auth.accessToken as string,
    )
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function pickTab(value: typeof tab.value) {
  tab.value = value
  void load()
}

function openPackage(item: CoursePackageEnrollment) {
  if (!item.package) return
  uni.navigateTo({ url: `/pages-course/package-detail?id=${item.package.id}` })
}

function cancel(item: CoursePackageEnrollment) {
  uni.showModal({
    title: '取消课程包报名？',
    content: '取消后包内课程将同步关闭，未开始学习时可取消。',
    success: (result) => {
      if (!result.confirm) return
      void (async () => {
        try {
          await cancelCoursePackageEnrollment(item.id, auth.accessToken as string)
          uni.showToast({ title: '已取消', icon: 'success' })
          await load()
        } catch (error) {
          uni.showToast({ title: error instanceof Error ? error.message : '取消失败', icon: 'none' })
        }
      })()
    },
  })
}

function goPackages() {
  uni.navigateTo({ url: '/pages-course/packages' })
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-course/my-packages')
    return
  }
  await load()
})

// 从详情/支付页返回时刷新状态，首次进入由 onLoad 负责。
let firstShow = true
onShow(() => {
  if (firstShow) {
    firstShow = false
    return
  }
  if (modules.resolved && moduleEnabled.value && auth.isAuthenticated) void load()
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
        <view class="tabs">
          <view
            v-for="item in tabs"
            :key="item.value"
            :class="['tab', tab === item.value ? 'on' : '']"
            @click="pickTab(item.value)"
          >{{ item.label }}</view>
        </view>
      </view>

      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="!items.length" class="empty">
        <text class="empty-title">还没有课程包</text>
        <view class="btn ghost" @click="goPackages">去课程包逛逛</view>
      </view>
      <view v-else class="list">
        <view v-for="item in items" :key="item.id" class="card">
          <view class="card-main" @click="openPackage(item)">
            <image v-if="item.package?.cover" class="cover" :src="resolveApiAssetUrl(item.package.cover)" mode="aspectFill" />
            <view v-else class="cover cover-fallback"><image src="/static/icons/cat-study.svg" mode="aspectFit" style="width:56rpx;height:56rpx;vertical-align:middle;flex:none" /></view>
            <view class="info">
              <view class="title-row">
                <text class="title">{{ item.package?.title ?? '课程包' }}</text>
                <text :class="['pill', item.status]">{{ statusLabel(item.status) }}</text>
              </view>
              <text class="meta">{{ item.package?.course_count ?? 0 }} 门课程 · {{ sourceLabel(item.source) }}报名</text>
              <text class="time">{{ formatDateTime(item.created_at, '') }}</text>
            </view>
          </view>
          <view class="card-foot">
            <text
              v-if="item.status === 'active' || item.status === 'pending_payment'"
              class="foot-btn"
              @click="cancel(item)"
            >取消报名</text>
            <text class="foot-btn primary" @click="openPackage(item)">
              {{ item.status === 'pending_payment' ? '去支付' : '查看课程包' }}
            </text>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding-bottom: 40rpx; }
.top { background: #fff; padding: 16rpx 24rpx 0; }
.tabs { display: flex; }
.tab { margin-right: 32rpx; padding-bottom: 16rpx; font-size: 26rpx; color: var(--muted); }
.tab.on { color: var(--ink); font-weight: 800; border-bottom: 4rpx solid var(--green); }
.list { padding: 20rpx 24rpx 0; }
.card { margin-bottom: 20rpx; background: #fff; border-radius: 20rpx; overflow: hidden; }
.card-main { display: flex; padding: 20rpx; }
.cover { width: 180rpx; height: 130rpx; border-radius: 12rpx; background: #E7F9EF; }
.cover-fallback { display: flex; align-items: center; justify-content: center; font-size: 46rpx; font-weight: 800; color: var(--green-deep); }
.info { flex: 1; min-width: 0; margin-left: 18rpx; }
.title-row { display: flex; align-items: center; justify-content: space-between; }
.title { flex: 1; font-size: 28rpx; font-weight: 700; color: var(--ink); }
.pill { margin-left: 12rpx; padding: 2rpx 12rpx; border-radius: 8rpx; font-size: 20rpx; background: #E7F9EF; color: var(--green-deep); }
.pill.pending_payment { background: #FFF3E0; color: #B26A00; }
.pill.cancelled { background: #F1F4F7; color: #748099; }
.meta { display: block; margin-top: 8rpx; font-size: 21rpx; color: var(--muted); }
.time { display: block; margin-top: 6rpx; font-size: 20rpx; color: var(--muted); }
.card-foot { display: flex; justify-content: flex-end; padding: 0 20rpx 18rpx; }
.foot-btn { margin-left: 18rpx; padding: 10rpx 24rpx; border: 1rpx solid #E7ECF0; border-radius: 24rpx; font-size: 22rpx; color: #5B6B80; }
.foot-btn.primary { border-color: transparent; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-weight: 700; }
.hint, .empty { padding: 140rpx 0; text-align: center; color: var(--muted); font-size: 26rpx; }
.empty-title { display: block; font-size: 30rpx; font-weight: 700; color: var(--ink); margin-bottom: 30rpx; }
.btn { height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; font-size: 28rpx; font-weight: 800; }
.btn.ghost { margin: 0 60rpx; background: #fff; color: var(--green-deep); border: 1rpx solid var(--green); }
</style>