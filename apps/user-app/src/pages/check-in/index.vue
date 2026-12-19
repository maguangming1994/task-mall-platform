<template>
  <view class="page">
    <TaskHeader warm :title="pointsView ? '积分记录' : '每日签到'" />
    <image class="check-scene" src="/static/task-v2/check.jpg" mode="aspectFill" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_checkin" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else-if="pointsView">
      <view class="balance card">
        <view>可用积分<text>{{ balance ?? '—' }}</text></view>
        <image src="/static/task-v2/coins.jpg" mode="aspectFit" />
      </view>
      <view class="card ledger">
        <view class="directions">
          <button v-for="(label, i) in ['全部','收入','支出']" :key="label" :class="{active: direction === i}" @click="direction = i">{{ label }}</button>
        </view>
        <view v-if="loading" class="state-card">正在加载积分记录…</view>
        <view v-else-if="loadError" class="state-card">{{ loadError }}<button class="retry-button" @click="load">重新加载</button></view>
        <view v-else-if="!rows.length" class="state-card">暂无积分记录</view>
        <view v-for="row in rows" :key="row.id" class="entry">
          <image :src="row.change_points < 0 ? '/static/task-v2/gift.jpg' : row.reason?.includes('签到') ? '/static/task-v2/note.jpg' : '/static/task-v2/medal.jpg'" mode="aspectFit" />
          <view class="reason">{{ row.reason || '积分变动' }}<text>{{ formatDateTime(row.created_at) }}</text></view>
          <text :class="{expense: row.change_points < 0}">{{ row.change_points > 0 ? '+' : '' }}{{ row.change_points }}</text>
        </view>
      </view>
    </template>
    <template v-else>
    <view class="hero-band">
      <view class="sign-hero">
        <image class="hero-coin" src="/static/task-v2/gold.jpg" mode="aspectFit" />
        <view class="hero-row">
          <view>
            <text class="hero-lab">已连续签到</text>
            <text class="hero-num">{{ status?.current_streak ?? 0 }}<text class="hero-unit"> 天</text></text>
          </view>
          <view class="hero-right">
            <text class="hero-lab">{{ status?.checked_in_today ? '今日已领' : '今日可领' }}</text>
            <text class="hero-num small">+{{ status?.today_reward_points ?? 0 }}<text class="hero-unit"> 积分</text></text>
          </view>
        </view>
        <view class="sign-streak">★　{{ milestoneNote }}</view>
        <button class="sign-btn" :disabled="checking || !status?.workflow.can_check_in" :loading="checking" @click="checkIn">{{ status?.checked_in_today ? '今日已签到 ✓' : status?.workflow.can_check_in ? `立即签到 · 领 ${status?.today_reward_points ?? 0} 积分` : status?.workflow.status_label || '暂不可签到' }}</button>
      </view>
    </view>

    <view v-if="loading" class="state-card"><view class="state-spinner" /><text>正在同步今日签到状态…</text></view>
    <view v-else-if="loadError" class="state-card error-state"><text class="state-icon">!</text><text class="state-title">签到状态加载失败</text><text class="state-copy">{{ loadError }}</text><button class="retry-button" @click="load">重试</button></view>
    <view v-else-if="!status" class="state-card empty-state"><text class="state-icon">签</text><text class="state-title">暂无签到状态</text><text class="state-copy">当前没有可用的签到周期，请稍后重试。</text><button class="retry-button" @click="load">重新同步</button></view>

    <template v-if="!loading && status">
    <view class="card">
      <view class="sec-title"><text class="sec-h">本周签到日历</text><text class="sec-more">{{ status?.workflow.status_label ?? '加载中' }}</text></view>
      <view class="cal-week"><text v-for="day in status?.week ?? placeholders" :key="`w-${day.date}`">{{ day.weekday?.replace('周', '') || day.weekday }}</text></view>
      <view class="cal-grid">
        <view v-for="day in status?.week ?? placeholders" :key="day.date" :class="['cal-d', { done: day.checked_in, today: day.is_today }]">
          <text>{{ day.checked_in ? '✓' : day.is_today ? '今' : '·' }}</text>
          <text class="cal-sub">{{ day.checked_in ? `+${day.reward_points}` : day.is_today ? '今日' : '待签' }}</text>
        </view>
      </view>
    </view>

    <view class="card">
      <view class="sec-title"><text class="sec-h">连续签到目标</text><text class="sec-more">按当前每日奖励估算</text></view>
      <view class="reward-grid">
        <view v-for="milestone in rewardMilestones" :key="milestone.days" :class="['r7', { done: (status?.current_streak ?? 0) >= milestone.days, today: nextMilestone?.days === milestone.days && (status?.current_streak ?? 0) < milestone.days }]">
          <image class="medal" :src="milestone.days === 30 ? '/static/task-v2/gift.jpg' : '/static/task-v2/medal.jpg'" mode="aspectFit" />
          <text class="r7-b">{{ milestone.points }}</text>
          <text class="r7-l">{{ milestone.days }} 天</text>
        </view>
      </view>
      <view class="milestone-note">以上为累计积分估算，每日实际奖励以签到结果为准。</view>
    </view>

    <view class="card rule-card">
      <view class="sec-title"><text class="sec-h">签到规则</text><text class="sec-more">有效期 {{ status?.rules.validity_days ?? '-' }} 天</text></view>
      <text class="rule-text">{{ status?.rules.description ?? '奖励规则由平台后台统一配置。' }}</text>
      <view class="links"><button @click="openAssets">查看积分记录</button><button @click="openTasks">去任务大厅</button></view>
    </view>
    </template>
    </template>
    <view v-if="success && status" class="success-mask" @click.self="success = false">
      <view class="sign-result">
        <image class="success-badge" src="/static/task-v2/badge.jpg" mode="aspectFit" aria-label="签到成功" />
        <image class="cheer" src="/static/task-v2/cheer.jpg" mode="aspectFit" />

        <text class="earned">+{{ status.today_reward_points }} 积分</text>
        <text class="streak">已连续签到 {{ status.current_streak }} 天</text>
        <text v-if="status.workflow.next_action" class="next-reward">{{ status.workflow.next_action }}</text>
        <button @click="success = false">开心收下</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import TaskHeader from '@/components/TaskHeader.vue'
import { formatDateTime } from '@/utils/dateTime'
import { getPointAccount, listPointTransactions, type PointTransaction } from '@/api/assets'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { getDailyCheckIn, submitDailyCheckIn, type CheckInDay, type DailyCheckInStatus } from '@/api/growth'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_checkin'))

const auth = useAuthStore()
const status = ref<DailyCheckInStatus | null>(null)
const loading = ref(false)
const loadError = ref('')
const checking = ref(false)
const placeholders: CheckInDay[] = ['周一', '周二', '周三', '周四', '周五', '周六', '周日'].map((weekday, index) => ({ date: `placeholder-${index}`, weekday, is_today: false, checked_in: false, reward_points: 0 }))
const pointsView = ref(false)
const balance = ref<number | null>(null)
const transactions = ref<PointTransaction[]>([])
const direction = ref(0)
const success = ref(false)
const rows = computed(() => transactions.value.filter(row => !direction.value || (direction.value === 1 ? row.change_points > 0 : row.change_points < 0)))
onLoad(query => { pointsView.value = query?.view === 'points' })
const rewardMilestones = computed(() => [1, 3, 7, 15, 30].map(days => ({ days, points: days * (status.value?.rules.daily_reward_points ?? 0) })))
const nextMilestone = computed(() => rewardMilestones.value.find((milestone) => (status.value?.current_streak ?? 0) < milestone.days))
const milestoneNote = computed(() => status.value?.workflow.next_action || '同步完成后可领取今天的签到积分')

onShow(load)

async function load() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) return navigateToLogin()
  // 已有签到状态时返回页面只静默刷新，避免整页闪「正在同步今日签到状态」。
  loading.value = !status.value
  loadError.value = ''
  try {
    if (pointsView.value) {
      const [account, history] = await Promise.all([getPointAccount(auth.accessToken), listPointTransactions(auth.accessToken)])
      balance.value = account.available_points
      transactions.value = history.items
    } else status.value = await getDailyCheckIn(auth.accessToken)
  }
  catch (error) { status.value = null; loadError.value = error instanceof Error ? error.message : '请检查网络后重试'; uni.showToast({ title: error instanceof Error ? error.message : '签到状态加载失败', icon: 'none' }) }
  finally { loading.value = false }
}

async function checkIn() {
  if (checking.value || !auth.accessToken || !status.value?.workflow.can_check_in) return
  checking.value = true
  try {
    status.value = await submitDailyCheckIn(auth.accessToken)
    success.value = status.value.checked_in_today
  } catch (error) { uni.showToast({ title: error instanceof Error ? error.message : '签到失败，请稍后重试', icon: 'none' }) }
  finally { checking.value = false }
}

function openAssets() { uni.navigateTo({ url: '/pages/check-in/index?view=points' }) }
function openTasks() { uni.reLaunch({ url: '/pages/tasks/index' }) }
</script>

<style scoped>
.page{min-height:100vh;padding:0 0 48rpx;background:#F4F6F4;color:#191B1F}
/* 顶部绿色渐变带 + 签到英雄卡 */
.hero-band{background:linear-gradient(135deg,#12D978,#08A152);padding:20rpx 0 28rpx}
.sign-hero{position:relative;overflow:hidden;margin:0 24rpx;padding:40rpx 36rpx 36rpx;border-radius:36rpx;color:#fff}
.sign-hero::before{content:"";position:absolute;top:-180rpx;right:-80rpx;width:360rpx;height:360rpx;border-radius:50%;background:rgba(255,255,255,.10)}
.hero-row{position:relative;display:flex;align-items:flex-end;justify-content:space-between}
.hero-right{text-align:right}
.hero-lab{display:block;font-size:24rpx;opacity:.85;margin-bottom:10rpx}
.hero-num{display:block;font-size:72rpx;font-weight:800;line-height:1}
.hero-num.small{font-size:56rpx}
.hero-unit{font-size:26rpx;font-weight:600}
.sign-streak{position:relative;display:flex;align-items:center;gap:12rpx;margin-top:28rpx;padding:16rpx 22rpx;border-radius:20rpx;background:rgba(255,255,255,.16);font-size:24rpx}
.streak-ic{color:#FFE08A;font-size:26rpx}
.sign-btn{position:relative;width:100%;height:88rpx;margin:28rpx 0 0;border:0;border-radius:44rpx;background:#fff;color:#08A152;font-size:32rpx;font-weight:800;line-height:88rpx;box-shadow:0 12rpx 28rpx rgba(0,0,0,.12)}
.sign-btn[disabled]{background:rgba(255,255,255,.75);color:#5aad86;box-shadow:none;opacity:1}
.sign-btn::after{border:0}
/* 通用卡片 */
.card{margin:20rpx 24rpx 0;padding-bottom:12rpx;border-radius:32rpx;background:#fff;overflow:hidden;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05)}
.sec-title{display:flex;align-items:center;justify-content:space-between;padding:28rpx 28rpx 20rpx}
.sec-h{display:flex;align-items:center;font-size:30rpx;font-weight:700}
.sec-h::before{content:"";width:8rpx;height:28rpx;margin-right:14rpx;border-radius:4rpx;background:#0BBF63}
.sec-more{font-size:24rpx;color:#AEB3BB}
/* 本周签到日历 */
.cal-week{display:grid;grid-template-columns:repeat(7,1fr);padding:12rpx 32rpx 0;text-align:center;font-size:22rpx;color:#AEB3BB}
.cal-grid{display:grid;grid-template-columns:repeat(7,1fr);padding:8rpx 32rpx 20rpx}
.cal-d{display:flex;flex-direction:column;align-items:center;justify-content:center;height:84rpx;border-radius:22rpx;font-size:28rpx;font-weight:600;color:#191B1F}
.cal-d .cal-sub{font-size:16rpx;color:#AEB3BB;margin-top:4rpx}
.cal-d.done{background:#E7F9EF;color:#08A152}
.cal-d.done .cal-sub{color:#0BBF63}
.cal-d.today{background:linear-gradient(135deg,#12D978,#08A152);color:#fff;box-shadow:0 8rpx 20rpx rgba(11,191,99,.35)}
.cal-d.today .cal-sub{color:rgba(255,255,255,.9)}
/* 连续签到目标 */
.reward-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:12rpx;padding:8rpx 28rpx 24rpx}
.r7{display:flex;flex-direction:column;align-items:center;gap:8rpx;padding:18rpx 0;border-radius:20rpx;background:#F7F9F8;font-size:20rpx;color:#767C85}
.r7-ic{font-size:28rpx;color:#AEB3BB}
.r7-ic.star{color:#D99400}
.r7-b{font-size:26rpx;font-weight:800}
.r7-l{font-size:20rpx}
.r7.done{background:#E7F9EF;color:#08A152}
.r7.done .r7-b{color:#08A152}
.r7.today{background:linear-gradient(135deg,#FF9A3D,#F2620A);color:#fff;box-shadow:0 8rpx 20rpx rgba(242,98,10,.3)}
.r7.today .r7-b{color:#fff}
.r7.today .r7-ic{color:#fff}
.milestone-note{margin:0 28rpx 20rpx;padding:18rpx 22rpx;border-radius:18rpx;background:#F7F9F8;font-size:24rpx;color:#767C85;line-height:1.5}
/* 规则卡 */
.rule-card{padding-bottom:28rpx}
.rule-text{display:block;padding:0 28rpx;font-size:26rpx;line-height:1.7;color:#3A3D43}
.links{display:flex;gap:16rpx;padding:24rpx 28rpx 0}
.links button{flex:1;height:72rpx;margin:0;border:2rpx solid #0BBF63;border-radius:36rpx;background:#fff;color:#08A152;font-size:26rpx;font-weight:700;line-height:68rpx}
.links button:last-child{background:linear-gradient(135deg,#12D978,#08A152);color:#fff;border:0;box-shadow:0 8rpx 18rpx rgba(11,191,99,.28)}
.links button::after{border:0}
/* 状态卡 */
.state-card{display:flex;flex-direction:column;align-items:center;justify-content:center;margin:20rpx 24rpx 0;padding:60rpx 40rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05);color:#767C85;font-size:26rpx}
.state-spinner{width:44rpx;height:44rpx;margin-bottom:20rpx;border:6rpx solid #E7F9EF;border-top-color:#0BBF63;border-radius:50%;animation:checkin-spin .8s linear infinite}
.error-state .state-icon{display:flex;align-items:center;justify-content:center;width:64rpx;height:64rpx;border-radius:20rpx;background:#FFEEEA;color:#FF2442;font-size:30rpx;font-weight:900}
.state-title{margin-top:16rpx;color:#191B1F;font-size:30rpx;font-weight:700}
.state-copy{margin-top:10rpx;color:#767C85;font-size:26rpx;line-height:1.5}
.retry-button{height:64rpx;margin-top:24rpx;padding:0 32rpx;border:2rpx solid #0BBF63;border-radius:32rpx;background:#fff;color:#08A152;font-size:26rpx;font-weight:700;line-height:60rpx}
.retry-button::after{border:0}
@keyframes checkin-spin{to{transform:rotate(360deg)}}
.page{background:linear-gradient(#ddf7e9,#f6fcf5 65%);padding-bottom:calc(50rpx + env(safe-area-inset-bottom))}
.check-scene{display:block;width:100%;height:187rpx;margin-top:-3rpx;mask-image:linear-gradient(transparent,black 16%)}
.hero-band{background:none;padding:0;margin-top:-26rpx}
.sign-hero{background:linear-gradient(130deg,#00cd76,#009e50);border:4rpx solid white;padding:24rpx 36rpx;box-shadow:0 12rpx 30rpx #04ad4736}
.hero-row{justify-content:flex-start;gap:46rpx}
.hero-right{border-left:2rpx solid #ffffff99;padding-left:44rpx;text-align:left}
.hero-num,.hero-num.small{font-size:58rpx}
.hero-coin{position:absolute;width:185rpx;height:135rpx;right:15rpx;top:15rpx;mask-image:radial-gradient(ellipse,#000 30%,transparent 72%)}
.sign-streak{padding:10rpx 16rpx;margin-top:18rpx}
.sign-btn{margin-top:16rpx;height:80rpx;line-height:80rpx}
.page .card{border-radius:34rpx;background:#fffefa;box-shadow:0 10rpx 25rpx #4863310b}
.sec-title{padding:22rpx 26rpx 16rpx}
.page .card{margin-top:14rpx}
.page .sec-title{padding-top:18rpx;padding-bottom:10rpx}
.cal-grid,.reward-grid{padding-bottom:12rpx}
.r7{padding:10rpx 0;gap:4rpx}
.milestone-note{margin-bottom:10rpx;padding:12rpx 20rpx;font-size:22rpx}
.links{padding-top:14rpx}
.rule-card{padding-bottom:16rpx}
.cal-d.today .cal-sub{color:white}
.cal-d.today:not(.done) .cal-sub{display:none}

.medal{width:72rpx;height:62rpx;border-radius:20rpx}
.r7.today{background:linear-gradient(140deg,#00d578,#00a24e);box-shadow:0 6rpx 16rpx #00ba4e35}
.sign-result button,.directions .active,.links button:last-child{background:linear-gradient(115deg,#02d878,#00a34b);color:white}
.success-mask{position:fixed;inset:0;z-index:1100;display:flex;align-items:center;justify-content:center;background:#08180f8a}
.sign-result{position:relative;width:630rpx;box-sizing:border-box;padding:60rpx 40rpx 36rpx;border-radius:46rpx;background:linear-gradient(#fffbe8,#effff4);box-shadow:0 20rpx 75rpx #0454273d}
.cheer{position:absolute;right:10rpx;bottom:124rpx;width:240rpx;height:300rpx;mix-blend-mode:multiply;mask-image:linear-gradient(transparent,black 15%,black 87%,transparent)}
.sign-title,.earned,.streak{display:block;position:relative;font-size:33rpx;color:#007a42;font-weight:800}
.earned{font-size:53rpx;color:#00a853;margin:36rpx 0}
.streak{font-size:27rpx;color:#182f25}
.sign-result button{border-radius:80rpx;margin-top:76rpx;font-size:37rpx;font-weight:800}
.balance,.entry,.directions{display:flex;align-items:center;gap:18rpx}
.page .balance{position:relative;justify-content:space-between;margin-top:-20rpx;padding:26rpx 38rpx;background:linear-gradient(115deg,#fff,#fff9df);font-size:28rpx;font-weight:700}
.balance text{display:block;color:#00a74d;font-size:60rpx}
.balance image{width:320rpx;height:146rpx;mix-blend-mode:multiply}
.ledger{padding:26rpx}
.directions button{flex:1;margin:0;padding:0;line-height:65rpx;border-radius:60rpx;font-size:28rpx}
.directions button::after,.sign-result button::after{border:0}
.entry{padding:24rpx 0;border-bottom:1px solid #edf2eb;font-weight:750;color:#00a252;font-size:30rpx}
.entry image{width:70rpx;height:70rpx;border-radius:16rpx}
.reason{flex:1;color:#15211f;font-size:28rpx;overflow-wrap:anywhere}
.reason text{display:block;color:#7a8784;font-weight:400;font-size:23rpx;margin-top:8rpx}
.expense{color:#fa5637}
.success-badge{position:absolute;width:146rpx;height:120rpx;top:-75rpx;left:50%;transform:translateX(-50%);border-radius:50%;box-shadow:0 6rpx 30rpx #f6aa2955}
.cheer{mask-image:radial-gradient(ellipse 52% 54%,black 72%,transparent)}

.sign-result .success-badge { width:362rpx; height:244rpx; top:-178rpx; border-radius:0; box-shadow:none; mask-image:radial-gradient(ellipse,#000 55%,transparent 75%); }
.sign-result .earned { font-size:56rpx; margin:42rpx 0 28rpx; }
.next-reward { position:relative; display:block; margin-top:16rpx; width:62%; color:#386046; font-size:24rpx; line-height:1.5; }
.sign-result .cheer { bottom:124rpx; width:248rpx; }
.sign-result button { margin-top:54rpx; }
.ledger .entry { padding:20rpx 0; }
.ledger .reason { min-width:0; overflow-wrap:anywhere; }

</style>
