<template>
  <view class="calendar-detail" :style="safeArea">
    <view class="sky"><image mode="aspectFill" src="/static/circle-pilot/sky.jpg" /></view>
    <view class="nav">
      <button class="back" aria-label="返回校历" @click="back"><view /></button>
      <text>活动详情</text>
    </view>
    <view v-if="loading" class="status">正在加载活动…</view>
    <view v-else-if="error" class="status">
      <text>{{ error }}</text>
      <button class="retry" @click="load">重新加载</button>
    </view>
    <template v-else-if="event">
      <view class="poster">
        <image v-if="event.type === 'activity'" class="stage" mode="scaleToFill" src="./static/calendar-art.jpg" />
        <image v-else class="campus" mode="aspectFill" src="/static/campus-v2/home.jpg" />
      </view>
      <text class="title">{{ event.title }}</text>
      <view class="info">
        <view v-for="row in rows" :key="row.icon" class="row">
          <view class="badge">
            <image v-if="row.icon === 'date'" src="./static/date.svg" />
            <image v-else-if="row.icon === 'pin'" src="./static/pin.svg" />
            <image v-else src="./static/ticket.svg" />
          </view>
          <text class="value">{{ row.text }}</text>
        </view>
      </view>
      <button class="primary action" :disabled="!canEdit" @click="openSheet">
        <image src="./static/bell.svg" />{{ buttonText }}
      </button>
      <text v-if="hint" class="hint">{{ hint }}</text>
    </template>
    <view v-if="sheet" class="mask" @click="close" @touchmove.stop.prevent="noop">
      <view class="sheet" role="dialog" aria-label="提醒设置" @click.stop="noop">
        <view class="handle" />
        <text class="reminder-heading">提醒设置</text>
        <view class="options" role="radiogroup">
          <view v-for="opt in options" :key="opt.minutes" class="opt"
            :class="{ chosen: draft === opt.minutes, disabled: expired(opt.minutes) }"
            role="radio" :aria-checked="draft === opt.minutes" :aria-disabled="expired(opt.minutes)"
            @click="choose(opt.minutes)">
            <view class="radio"><view v-if="draft === opt.minutes" class="tick" /></view>
            <text>{{ opt.label }}</text>
            <text v-if="expired(opt.minutes)" class="passed">已过提醒时间</text>
          </view>
        </view>
        <button class="primary confirm" :loading="saving" :disabled="saving || expired(draft)" @click="save">确定</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onBackPress, onHide, onLoad, onShow, onUnload } from '@dcloudio/uni-app'
import { getCalendarEvent, setCalendarReminder, type CalendarDetail } from '@/api/calendar'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { createTopSafeAreaStyle } from '@/utils/safeArea'

const safeArea = createTopSafeAreaStyle()
const auth = useAuthStore()
const detail = ref<CalendarDetail | null>(null)
const event = computed(() => detail.value?.event)
const options = [
  { minutes: 0, label: '不提醒' }, { minutes: 15, label: '提前15分钟' },
  { minutes: 30, label: '提前30分钟' }, { minutes: 60, label: '提前1小时' },
]
const loading = ref(true)
const error = ref('')
const saving = ref(false)
const sheet = ref(false)
const draft = ref(0)
const now = ref(Date.now())
let id = 0
let clock: ReturnType<typeof setInterval> | undefined
let requestId = 0
const saved = computed(() => detail.value?.reminder_minutes ?? 0)
const start = computed(() => detail.value?.starts_at ? Date.parse(detail.value.starts_at) : 0)
const expired = (m: number) => m > 0 && start.value - m * 60000 <= now.value
const canEdit = computed(() => saved.value > 0 || !expired(15))
const buttonText = computed(() => saved.value
  ? (options.find(o => o.minutes === saved.value)?.label || '') + '提醒 · 修改'
  : '设置提醒')
const hint = computed(() => {
  if (!start.value) return '活动暂未公布开始时间，暂不能设置提醒'
  if (start.value <= now.value) return '活动已开始'
  if (expired(15)) return '距离开始不足15分钟，无法新增提醒'
  return '提醒将发送到消息中心 · 时间为北京时间'
})
function dateText(date: string) {
  const [year, month, day] = date.split('-').map(Number)
  return year + '年' + month + '月' + day + '日  周' + '日一二三四五六'[new Date(year, month - 1, day).getDay()]
}
const rows = computed(() => {
  const e = event.value
  if (!e) return []
  let date = dateText(e.start_date) + (e.start_time ? '  ' + e.start_time : '')
  if (e.end_date && e.end_date !== e.start_date) date += ' 至 ' + dateText(e.end_date)
  return [
    { icon: 'date', text: date },
    { icon: 'pin', text: e.location || '地点待公布' },
    { icon: 'ticket', text: e.description || '暂无补充说明' },
  ]
})

let pending: number | undefined
onLoad(query => {
  id = Number(query?.id)
  const value = Number(query?.remind)
  if ([15, 30, 60].includes(value)) pending = value
})
onShow(() => {
  void load()
  clock = setInterval(() => { now.value = Date.now() }, 10000)
})
function stop() { clearInterval(clock); requestId++ }
onHide(stop)
onUnload(stop)
onBackPress(() => {
  if (!sheet.value) return false
  close()
  return true
})
async function load() {
  if (!Number.isSafeInteger(id) || id <= 0) {
    error.value = '未找到该活动'
    loading.value = false
    return
  }
  const version = ++requestId
  error.value = ''
  loading.value = true
  sheet.value = false
  try {
    const result = await getCalendarEvent(id, auth.accessToken)
    if (requestId === version) {
      detail.value = result
      now.value = Date.now()
      if (pending && !expired(pending) && auth.isAuthenticated) {
        draft.value = pending
        sheet.value = true
      }
      pending = undefined
    }
  } catch (err) {
    if (requestId === version) error.value = err instanceof Error ? err.message : '活动加载失败'
  } finally {
    if (requestId === version) loading.value = false
  }
}
function back() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/campus-calendar/index' })
}
function noop() {}
function close() { if (!saving.value) sheet.value = false }
function choose(minutes: number) {
  if (!saving.value && !expired(minutes)) draft.value = minutes
}
function openSheet() {
  now.value = Date.now()
  draft.value = expired(saved.value) ? 0 : saved.value
  sheet.value = true
}
async function save() {
  now.value = Date.now()
  if (saving.value || expired(draft.value) || !detail.value) return
  if (!auth.accessToken) {
    if (!draft.value) return close()
    return navigateToLogin('/pages-calendar/detail?id=' + id + '&remind=' + draft.value)
  }
  saving.value = true
  try {
    const result = await setCalendarReminder(id, draft.value, auth.accessToken)
    detail.value.reminder_minutes = result.reminder_minutes
    sheet.value = false
    uni.showToast({ title: result.reminder_minutes ? '已设置站内提醒' : '已取消提醒', icon: 'none' })
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '保存失败，请重试', icon: 'none' })
  } finally { saving.value = false }
}
</script>

<style scoped>
.calendar-detail{position:relative;isolation:isolate;min-height:100vh;box-sizing:border-box;background:#faf9f6;color:#101821;padding:calc(var(--tm-status-bar-height,0px) + 24rpx) 0 calc(70rpx + env(safe-area-inset-bottom))}
.sky{position:absolute;inset:0 0 auto;height:570rpx;z-index:-1;overflow:hidden}
.sky image{width:100%;height:100%}
.sky::after{content:'';position:absolute;inset:0;background:linear-gradient(180deg,transparent,#faf9f6 95%)}
.nav,.row,.primary,.opt,.badge,.radio,.back{display:flex;align-items:center}
.nav,.primary,.badge,.radio,.back{justify-content:center}
.nav{position:relative;font-size:43rpx;line-height:1.2;font-weight:750;height:104rpx}
button{padding:0;margin:0;line-height:1.3;background:transparent}
button::after{border:0}
.back{position:absolute;left:16rpx;width:84rpx;height:84rpx}
.back view{width:24rpx;height:24rpx;transform:rotate(45deg);border-left:6rpx solid;border-bottom:6rpx solid}
.poster{position:relative;margin:26rpx 24rpx 0;height:400rpx;border-radius:42rpx;overflow:hidden;background:#e6f5f0}
/* The supplied 1200 × 800 board contains the stage artwork at (414,117), 373 × 212. */
.stage{position:absolute;width:321.72%;height:377.36%;left:-110.99%;top:-55.19%}
.campus{width:100%;height:100%}
.title{display:block;margin:32rpx 46rpx 26rpx;font-size:49rpx;font-weight:800;line-height:1.3;overflow-wrap:anywhere}
.info,.options{background:#fff;box-shadow:0 12rpx 40rpx #27412b0c;border-radius:38rpx;padding:12rpx 30rpx}
.info{margin:0 30rpx}
.row{gap:26rpx}
.badge{flex:none;width:78rpx;height:78rpx;border-radius:50%;background:#e5f8ed}
.badge image{height:46rpx;width:46rpx}
.value{flex:1;min-width:0;font-size:32rpx;line-height:1.55;padding:35rpx 0;white-space:pre-wrap;overflow-wrap:anywhere}
.row+.row .value,.opt+.opt{border-top:1px solid #f0f1ef}
.primary{font-size:38rpx;font-weight:700;color:white;border-radius:60rpx;height:106rpx;background:linear-gradient(110deg,#02b86f,#00b779);gap:18rpx}
.primary[disabled]{background:#d9e7e0;color:#5f796e}
.action{margin:80rpx 30rpx 0}
.primary image{width:52rpx;height:52rpx}
.hint,.status{text-align:center;display:block;font-size:25rpx;color:#6a7772;margin:22rpx 24rpx}
.status{padding-top:190rpx}.retry{margin:28rpx auto;color:#00875b;font-size:30rpx}
.mask{position:fixed;inset:0;z-index:50;background:#0a101878;display:flex;align-items:flex-end}
.sheet{width:100%;box-sizing:border-box;border-radius:58rpx 58rpx 0 0;background:#fafafa;padding:22rpx 30rpx calc(74rpx + env(safe-area-inset-bottom));max-height:95vh;overflow:auto}
.handle{height:10rpx;width:92rpx;border-radius:20rpx;margin:auto;background:#ddd}
.reminder-heading{text-align:center;font-size:40rpx;font-weight:750;display:block;margin:36rpx 0 30rpx}
.options{padding:10rpx 16rpx 16rpx}
.opt{height:92rpx;font-size:33rpx;gap:28rpx;padding:0 20rpx}
.opt.chosen{background:#e1f6eb;font-weight:650;border-radius:22rpx;border-color:transparent}
.radio{width:40rpx;height:40rpx;border-radius:50%;border:2rpx solid #cdd1d0}
.chosen .radio{background:#01b775;border-color:#01b775}
.tick{width:20rpx;height:11rpx;border-left:4rpx solid white;border-bottom:4rpx solid white;transform:translateY(-3rpx) rotate(-45deg)}
.disabled{color:#9aaba4}.passed{margin-left:auto;font-size:22rpx}
.confirm{margin-top:44rpx;height:98rpx}

.calendar-detail .title { margin:30rpx 42rpx 24rpx; font-size:47rpx; color:#0d1928; }
.info .value { color:#202933; font-size:28rpx; }
.sheet .reminder-heading { color:#111927; font-size:35rpx; font-weight:750; }
.sheet .opt { font-size:28rpx; border-radius:22rpx; }

</style>
