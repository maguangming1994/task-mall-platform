<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_campus_calendar" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="hero">
      <view class="hero-top">
        <text class="hero-title">校园校历</text>
        <text v-if="meta?.current_week" class="week-pill">第 {{ meta.current_week }} 周</text>
      </view>
      <text class="hero-sub">{{ meta?.semester || '查看学期安排、假期与考试时间' }}</text>
      <text v-if="meta?.campus" class="hero-campus">{{ meta.campus.name }}</text>
    </view>

    <view class="toolbar">
      <text class="arrow" @click="shiftMonth(-1)">‹</text>
      <text class="month-label">{{ monthLabel }}</text>
      <text class="arrow" @click="shiftMonth(1)">›</text>
    </view>

    <scroll-view class="chips" scroll-x :show-scrollbar="false">
      <view class="chips-inner">
        <text v-for="item in typeOptions" :key="item.value" :class="['chip', { on: type === item.value }]" @click="selectType(item.value)">{{ item.label }}</text>
      </view>
    </scroll-view>

    <view v-if="loading" class="skeleton">
      <view v-for="i in 4" :key="i" class="skel-card tm-skeleton" />
    </view>

    <view v-else-if="items.length" class="list">
      <view v-for="event in items" :key="event.id" class="event-card">
        <view class="date-col">
          <text class="day">{{ dayOf(event.start_date) }}</text>
          <text class="mon">{{ monthOf(event.start_date) }}月</text>
        </view>
        <view class="event-main">
          <view class="event-head">
            <text class="event-title">{{ event.title }}</text>
            <text :class="['type-tag', `type-${event.type}`]">{{ typeLabel(event.type) }}</text>
          </view>
          <text class="event-meta">{{ dateRange(event) }}</text>
          <text v-if="event.location" class="event-meta">地点：{{ event.location }}</text>
          <text v-if="event.description" class="event-desc">{{ event.description }}</text>
          <text v-if="event.week_no" class="event-week">教学第 {{ event.week_no }} 周</text>
        </view>
      </view>
    </view>

    <view v-else class="empty">
      <text class="empty-icon">◷</text>
      <text class="empty-title">本月暂无校历安排</text>
      <text class="empty-sub">切换月份或分类，查看其他校历事件</text>
    </view>
  </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { listCampusCalendar, type CampusCalendarEvent, type CampusCalendarMeta } from '@/api/calendar'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_campus_calendar'))
const loading = ref(true)
const month = ref(currentMonth())
const type = ref('')
const items = ref<CampusCalendarEvent[]>([])
const meta = ref<CampusCalendarMeta | null>(null)

const typeOptions = [
  { value: '', label: '全部' },
  { value: 'semester', label: '学期' },
  { value: 'holiday', label: '假期' },
  { value: 'exam', label: '考试' },
  { value: 'activity', label: '活动' },
  { value: 'other', label: '其他' },
]

const monthLabel = computed(() => {
  const [year, mon] = month.value.split('-')
  return `${year} 年 ${Number(mon)} 月`
})

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})

async function load() {
  loading.value = true
  try {
    const result = await listCampusCalendar({ month: month.value, type: type.value || undefined }, auth.accessToken)
    items.value = result.items
    meta.value = result.meta
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '校历加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function selectType(value: string) {
  if (type.value === value) return
  type.value = value
  void load()
}

function shiftMonth(offset: number) {
  const [year, mon] = month.value.split('-').map(Number)
  const date = new Date(year, mon - 1 + offset, 1)
  month.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`
  void load()
}

function currentMonth() {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
}

function dayOf(date: string) {
  return Number(date.slice(8, 10))
}

function monthOf(date: string) {
  return Number(date.slice(5, 7))
}

function typeLabel(value: string) {
  return typeOptions.find((item) => item.value === value)?.label ?? '其他'
}

function dateRange(event: CampusCalendarEvent) {
  if (!event.end_date || event.end_date === event.start_date) return event.start_date
  return `${event.start_date} ~ ${event.end_date}`
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #0f766e, #14b8a6); border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 10rpx; box-shadow: 0 18rpx 40rpx rgba(15, 118, 110, 0.24); }
.hero-top { display: flex; align-items: center; justify-content: space-between; }
.hero-title { font-size: 38rpx; font-weight: 700; }
.week-pill { background: rgba(255, 255, 255, 0.22); border-radius: 999rpx; padding: 6rpx 20rpx; font-size: 24rpx; }
.hero-sub { font-size: 26rpx; opacity: 0.9; }
.hero-campus { font-size: 24rpx; opacity: 0.78; }
.toolbar { margin: 28rpx 0 18rpx; display: flex; align-items: center; justify-content: center; gap: 40rpx; }
.arrow { width: 60rpx; height: 60rpx; border-radius: 50%; background: #fff; color: #0f766e; font-size: 40rpx; display: flex; align-items: center; justify-content: center; box-shadow: 0 6rpx 18rpx rgba(15, 118, 110, 0.12); }
.month-label { font-size: 30rpx; font-weight: 600; color: #123c36; }
.chips { white-space: nowrap; margin-bottom: 22rpx; }
.chips-inner { display: inline-flex; gap: 16rpx; }
.chip { padding: 10rpx 28rpx; border-radius: 999rpx; background: #fff; color: #64748b; font-size: 25rpx; border: 1rpx solid #e2e8f0; }
.chip.on { background: #0f766e; color: #fff; border-color: #0f766e; }
.list { display: flex; flex-direction: column; gap: 20rpx; }
.event-card { background: #fff; border-radius: 24rpx; padding: 24rpx; display: flex; gap: 24rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.date-col { width: 92rpx; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #ecfdf5; border-radius: 20rpx; padding: 14rpx 0; }
.day { font-size: 40rpx; font-weight: 700; color: #0f766e; line-height: 1.1; }
.mon { font-size: 22rpx; color: #14b8a6; }
.event-main { flex: 1; display: flex; flex-direction: column; gap: 8rpx; }
.event-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.event-title { font-size: 30rpx; font-weight: 600; color: #0f172a; flex: 1; }
.type-tag { font-size: 22rpx; padding: 4rpx 14rpx; border-radius: 999rpx; flex-shrink: 0; }
.type-semester { background: #dbeafe; color: #1d4ed8; }
.type-holiday { background: #ffedd5; color: #c2410c; }
.type-exam { background: #fee2e2; color: #b91c1c; }
.type-activity { background: #dcfce7; color: #15803d; }
.type-other { background: #f1f5f9; color: #475569; }
.event-meta { font-size: 24rpx; color: #64748b; }
.event-desc { font-size: 25rpx; color: #475569; line-height: 1.6; }
.event-week { font-size: 22rpx; color: #0f766e; }
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.skel-card { height: 180rpx; border-radius: 24rpx; }
.empty { background: #fff; border-radius: 24rpx; padding: 70rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.empty-icon { font-size: 56rpx; color: #0f766e; }
.empty-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.empty-sub { font-size: 25rpx; color: #94a3b8; }
</style>