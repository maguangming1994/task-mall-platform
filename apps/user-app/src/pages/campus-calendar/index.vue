<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_campus_calendar" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="life-heading">
      <view class="life-name">{{ meta?.campus?.name || '校园校历' }}</view>
      <view class="life-sub">{{ meta?.semester || '学期安排 · 校园活动' }}</view>
      <CampusArt name="landscape" class="life-sky" />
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

    <view class="week-board">
      <view class="week-top">
        <text>周视图</text>
        <view class="week-control">
          <text :class="{ dim: firstDay === 1 }" @click="moveWeek(-7)">上一周</text>
          <text :class="{ dim: firstDay + 6 === monthDays }" @click="moveWeek(7)">下一周</text>
        </view>
      </view>
      <view class="week-days">
        <view v-for="d in week" :key="d.key" :class="['weekday', { chosen: selected === d.key, today: d.key === today }]" @click="selected = selected === d.key ? '' : d.key">
          <view>{{ d.label }}</view><view class="num">{{ d.num }}</view>
        </view>
      </view>
    </view>
    <view v-if="loading" class="skeleton">
      <view v-for="i in 4" :key="i" class="skel-card tm-skeleton" />
    </view>

    <view v-else-if="shown.length" class="list">
      <view v-for="event in shown" :key="event.id" class="event-card" role="button" :aria-label="event.title + '，查看详情'" @click="openDetail(event.id)">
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
        <text class="chevron">›</text>
        <CampusArt v-if="event.type === 'activity'" class="event-cover" name="concert" />
      </view>
    </view>

    <view v-else class="empty">
      <text class="empty-icon">◷</text>
      <text class="empty-title">{{ selected ? '当天暂无安排' : '本月暂无校历安排' }}</text>
      <text class="empty-sub">切换月份或分类，再次点击日期可查看整月</text>
    </view>
  </template>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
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

const dateKey = (d: Date) => [d.getFullYear(), String(d.getMonth()+1).padStart(2,'0'), String(d.getDate()).padStart(2,'0')].join('-')
const today = dateKey(new Date())
const selected = ref('')
const shown = computed(() => selected.value ? items.value.filter(e => e.start_date <= selected.value && (e.end_date || e.start_date) >= selected.value) : items.value)
const weekStart = ref(0)
const monthDays = computed(() => {
  const [year, number] = month.value.split('-').map(Number)
  return new Date(year, number, 0).getDate()
})
const firstDay = computed(() => {
  if (weekStart.value) return weekStart.value
  const anchor = items.value.find(e => e.start_date.startsWith(month.value))?.start_date ||
    (today.startsWith(month.value) ? today : month.value + '-01')
  const [y, m, d] = anchor.split('-').map(Number)
  return Math.min(monthDays.value - 6, Math.max(1, d - (new Date(y, m-1, d).getDay()+6)%7))
})
function moveWeek(delta: number) {
  weekStart.value = Math.max(1, Math.min(monthDays.value - 6, firstDay.value + delta))
  selected.value = ''
}
const week = computed(() => {
  const [y, m] = month.value.split('-').map(Number)
  return Array.from({ length: 7 }, (_, i) => {
    const num = firstDay.value + i
    const date = new Date(y, m-1, num)
    return { key: dateKey(date), num, label: '周' + '日一二三四五六'[date.getDay()] }
  })
})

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

let loadId = 0
async function load() {
  const request = ++loadId
  loading.value = true
  try {
    const result = await listCampusCalendar({ month: month.value, type: type.value || undefined }, auth.accessToken)
    if (request !== loadId) return
    items.value = result.items
    meta.value = result.meta
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '校历加载失败', icon: 'none' })
  } finally {
    if (request === loadId) loading.value = false
  }
}

function selectType(value: string) {
  if (type.value === value) return
  selected.value = ''
  weekStart.value = 0
  type.value = value
  void load()
}

function shiftMonth(offset: number) {
  const [year, mon] = month.value.split('-').map(Number)
  const date = new Date(year, mon - 1 + offset, 1)
  selected.value = ''
  weekStart.value = 0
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

function openDetail(id: number) {
  uni.navigateTo({ url: '/pages-calendar/detail?id=' + id })
}

function dateRange(event: CampusCalendarEvent) {
  const start = event.start_date + (event.start_time ? ' ' + event.start_time : '')
  if (!event.end_date || event.end_date === event.start_date) return start
  return start + ' ~ ' + event.end_date
}
</script>

<style scoped>
.chevron { align-self: center; color: #818c87; font-size: 44rpx; }
.event-card:active { opacity: .78; }
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #00b875, #14b8a6); border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 10rpx; box-shadow: 0 18rpx 40rpx rgba(15, 118, 110, 0.24); }
.hero-top { display: flex; align-items: center; justify-content: space-between; }
.hero-title { font-size: 38rpx; font-weight: 700; }
.week-pill { background: rgba(255, 255, 255, 0.22); border-radius: 999rpx; padding: 6rpx 20rpx; font-size: 24rpx; }
.hero-sub { font-size: 26rpx; opacity: 0.9; }
.hero-campus { font-size: 24rpx; opacity: 0.78; }
.toolbar { margin: 28rpx 0 18rpx; display: flex; align-items: center; justify-content: center; gap: 40rpx; }
.arrow { width: 60rpx; height: 60rpx; border-radius: 50%; background: #fff; color: #00b875; font-size: 40rpx; display: flex; align-items: center; justify-content: center; box-shadow: 0 6rpx 18rpx rgba(15, 118, 110, 0.12); }
.month-label { font-size: 30rpx; font-weight: 600; color: #123c36; }
.chips { white-space: nowrap; margin-bottom: 22rpx; }
.chips-inner { display: inline-flex; gap: 16rpx; }
.chip { padding: 10rpx 28rpx; border-radius: 999rpx; background: #fff; color: #64748b; font-size: 25rpx; border: 1rpx solid #e2e8f0; }
.chip.on { background: #00b875; color: #fff; border-color: #00b875; }
.list { display: flex; flex-direction: column; gap: 20rpx; }
.event-card { background: #fff; border-radius: 24rpx; padding: 24rpx; display: flex; gap: 24rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.date-col { width: 92rpx; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #ecfdf5; border-radius: 20rpx; padding: 14rpx 0; }
.day { font-size: 40rpx; font-weight: 700; color: #00b875; line-height: 1.1; }
.mon { font-size: 22rpx; color: #14b8a6; }
.event-main { flex: 1; display: flex; flex-direction: column; gap: 8rpx; }
.event-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.event-title { font-size: 30rpx; font-weight: 600; color: #0f172a; flex: 1; }
.type-tag { font-size: 22rpx; padding: 4rpx 14rpx; border-radius: 999rpx; flex-shrink: 0; }
.type-semester { background: #dbeafe; color: #00b875; }
.type-holiday { background: #ffedd5; color: #c2410c; }
.type-exam { background: #fee2e2; color: #b91c1c; }
.type-activity { background: #dcfce7; color: #15803d; }
.type-other { background: #f1f5f9; color: #475569; }
.event-meta { font-size: 24rpx; color: #64748b; }
.event-desc { font-size: 25rpx; color: #475569; line-height: 1.6; }
.event-week { font-size: 22rpx; color: #00b875; }
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.skel-card { height: 180rpx; border-radius: 24rpx; }
.empty { background: #fff; border-radius: 24rpx; padding: 70rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.empty-icon { font-size: 56rpx; color: #00b875; }
.empty-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.empty-sub { font-size: 25rpx; color: #94a3b8; }

.page { padding: 0 20rpx calc(100rpx + env(safe-area-inset-bottom)); background: linear-gradient(#d5f8f8,#f8faf4 390rpx,#faf8f5); color: #111c29; }
.scenery { height: 152rpx; margin: 0 -20rpx; }
.card,.event-card,.trip-card,.form-panel,.state-panel { border: 1px solid #fff; border-radius: 28rpx; background: #fffefd; box-shadow: 0 8rpx 20rpx #644a2410; }
.section-title,.event-title,.route-text,.field-label { color: #0c1521; font-weight: 700; }
.field-art { width: 48rpx; height: 48rpx; margin-right: 12rpx; display: inline-block; vertical-align: middle; mix-blend-mode: multiply; }
.submit,.fab,.action.primary { background: linear-gradient(110deg,#00c783,#00ad69); font-weight: 700; font-size: 32rpx; border-radius: 54rpx; }
.input,.picker,.textarea { background: #f6f7f6; border-radius: 18rpx; color: #151e2c; }

.life-heading { position: relative; height: 312rpx; margin: 0 -20rpx; padding: 48rpx 32rpx 0; box-sizing: border-box; background: linear-gradient(120deg,#dffafb,#eefeff); }
.life-name { font-size: 52rpx; font-weight: 800; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.life-sub { font-size: 24rpx; color: #394b52; margin-top: 6rpx; }
.life-sky { position: absolute; bottom: 0; left: 0; width: 100%; height: 162rpx; mask-image: linear-gradient(transparent,#000 22%); }

.chips-inner { display: flex; gap: 10rpx; }
.chip { flex: 1; text-align: center; padding: 12rpx 0; font-size: 25rpx; color: #373c43; background: #f0f0ed; border: 0; }
.chip.on,.weekday.chosen { background: #00b76d; color: white; }
.week-board { padding: 22rpx 16rpx; background: #fff; border-radius: 28rpx; margin-bottom: 20rpx; }
.week-top { display:flex; align-items:center; justify-content:space-between; font-size:32rpx; font-weight:700; }
.week-top text+text { color:#08784d; font-size:24rpx; }
.week-days { display:flex; gap:6rpx; margin-top:18rpx; }
.weekday { flex:1; text-align:center; background:#f6f6f4; padding:12rpx 0; font-size:22rpx; border-radius:20rpx; }
.weekday.today { box-shadow:inset 0 0 0 3rpx #00b875; }
.num { font-size:32rpx; font-weight:700; }
.event-title { font-size:32rpx; }
.event-meta,.event-desc { font-size:25rpx; color:#43515b; }


.week-control { display:flex; gap:28rpx; color:#007d4a; font-size:24rpx; }
.week-control text { padding:8rpx; }
.week-control .dim { color:#83908a; }


.event-card { flex-wrap:wrap; gap:18rpx; padding:18rpx; }
.event-main { min-width:0; overflow-wrap:anywhere; }
.event-cover { width:100%; height:310rpx; border-radius:24rpx; }

</style>
