<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { getTalentCenter, type TalentCenter } from '@/api/talent'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))
const center = ref<TalentCenter | null>(null)
type TalentTab = 'profile' | 'level' | 'exclusive' | 'cooperations' | 'earnings'
const tab = ref<TalentTab>('profile')
const loading = ref(false)

const money = (cents: number) => (cents / 100).toFixed(2)
const formatNumber = (value: number) => value.toLocaleString('zh-CN')
const levelLabel = (code: string | null) => (code ? code.replace('L', 'Lv.') : '—')
const settlementText: Record<string, string> = {
  pending: '待复核',
  approved: '待入账',
  credited: '已到账',
  rejected: '已驳回',
  cancelled: '已取消',
}

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = true
  try {
    center.value = await getTalentCenter(auth.accessToken as string)
  } catch {
    center.value = null
  } finally {
    loading.value = false
  }
}

function goApply() {
  uni.navigateTo({ url: '/pages-talent/progress' })
}

function goManage() {
  if (center.value && !center.value.can_manage) return uni.showToast({ title: '达人身份已停用，暂不可修改资料', icon: 'none' })
  uni.navigateTo({ url: '/pages-talent/accounts' })
}

function openTask(taskId: string) {
  uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(taskId)}` })
}

function taskRewardText(task: { rewards: Array<{ type: string; points?: number; balance_amount?: number }> }) {
  const reward = task.rewards[0]
  if (!reward) return '任务奖励'
  if (reward.type === 'points') return `${reward.points ?? 0} 积分`
  if (reward.type === 'wallet_balance') return `¥${((reward.balance_amount ?? 0) / 100).toFixed(2)}`
  return '优惠券'
}

onLoad(async (query?: Record<string, string | undefined>) => {
  const requestedTab = String(query?.tab || '')
  if (['profile', 'level', 'exclusive', 'cooperations', 'earnings'].includes(requestedTab)) {
    tab.value = requestedTab as TalentTab
  }
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/center')
    return
  }
  await load()
})

onShow(() => {
  if (auth.isAuthenticated && moduleEnabled.value) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <view v-if="center && !center.is_talent" class="empty">
        <text class="empty-title">你还不是达人</text>
        <text class="empty-copy">{{ center.application ? '入驻申请审核中，可在申请进度查看。' : '提交达人入驻申请，开启内容合作与收益。' }}</text>
        <view class="btn" @click="goApply">{{ center.application ? '查看申请进度' : '申请成为达人' }}</view>
      </view>

      <template v-else-if="center?.profile">
        <view class="hero">
          <text class="hero-name">{{ center.profile.display_name }}</text>
          <text class="hero-meta">{{ center.profile.primary_platform_name || '—' }} · 粉丝 {{ center.profile.follower_count }}</text>
          <view class="tags">
            <text v-for="item in center.profile.types" :key="item.code" class="tag">{{ item.name }}</text>
          </view>
        </view>

        <view v-if="center.level" class="level-card">
          <view class="row">
            <view class="lv-emblem">
              <text class="lv-code">{{ levelLabel(center.level.code) }}</text>
              <text class="lv-name">{{ center.level.name || '达人' }}</text>
            </view>
            <view class="lv-score">
              <text class="lv-score-num">{{ formatNumber(center.level.score) }}</text>
              <text class="lv-score-label">成长积分</text>
            </view>
          </view>
          <view class="lv-progress"><view class="lv-progress-bar" :style="{ width: `${center.level.progress_percent}%` }" /></view>
          <text v-if="center.level.next" class="lv-hint">距 {{ levelLabel(center.level.next.code) }} {{ center.level.next.name }} 还差 {{ formatNumber(center.level.next.remaining) }} 分</text>
          <text v-else class="lv-hint">已达最高等级，继续保持创作吧。</text>
          <view class="lv-metrics">
            <view class="lv-metric"><text class="lv-metric-num">{{ center.level.accepted_task_count }}</text><text class="lv-metric-label">接单任务</text></view>
            <view class="lv-metric"><text class="lv-metric-num">{{ formatNumber(center.level.total_play_count) }}</text><text class="lv-metric-label">累计播放</text></view>
            <view class="lv-metric"><text class="lv-metric-num">{{ formatNumber(center.level.total_view_count) }}</text><text class="lv-metric-label">累计浏览</text></view>
          </view>
        </view>

        <view v-if="center.talent_status === 'suspended'" class="suspended">
          <text class="suspended-title">达人身份已停用</text>
          <text class="suspended-copy">停用期间不展示达人标识，达人专属任务不可见也不可领取。如需恢复请联系平台客服申诉。</text>
        </view>

        <view v-if="center.pending_profile_change" class="pending">
          <text class="pending-title">资料变更待复核</text>
          <text class="pending-copy">你提交的资料修改正在平台复核，通过后才会生效。</text>
        </view>

        <view class="tabs">
          <text :class="['tab', tab === 'profile' ? 'on' : '']" @click="tab = 'profile'">资料</text>
          <text :class="['tab', tab === 'level' ? 'on' : '']" @click="tab = 'level'">等级</text>
          <text :class="['tab', tab === 'exclusive' ? 'on' : '']" @click="tab = 'exclusive'">专属任务</text>
          <text :class="['tab', tab === 'cooperations' ? 'on' : '']" @click="tab = 'cooperations'">合作</text>
          <text :class="['tab', tab === 'earnings' ? 'on' : '']" @click="tab = 'earnings'">收益</text>
        </view>

        <view v-if="tab === 'profile'" class="card">
          <view class="row">
            <text class="sec-title">平台账号</text>
            <text class="manage" @click="goManage">管理资料与账号</text>
          </view>
          <view v-for="account in center.profile.accounts" :key="account.id" class="account">
            <view class="row">
              <text class="account-name">{{ account.platform_name }}{{ account.is_primary ? ' · 主营' : '' }}</text>
              <text class="account-id">{{ account.account_id }}</text>
            </view>
            <text class="account-meta">{{ account.account_nickname || '—' }}</text>
            <text class="account-meta">粉丝 {{ account.follower_count }} · 点赞 {{ account.like_count }} · 收藏 {{ account.collect_count }}</text>
          </view>
          <text v-if="center.profile.intro" class="intro">{{ center.profile.intro }}</text>
        </view>

        <view v-else-if="tab === 'level'" class="card">
          <template v-if="center.level">
            <text class="sec-title">成长等级</text>
            <view class="level-rule">
              成长积分 = 接单次数 × {{ center.level.rule.task_score }} + 播放量(万) × {{ center.level.rule.play_score_per_10k }} + 浏览量(万) × {{ center.level.rule.view_score_per_10k }}，只升不降。
            </view>
            <view v-for="item in center.level.levels" :key="item.code" :class="['level-row', item.current ? 'current' : '']">
              <text class="level-tag">{{ levelLabel(item.code) }}</text>
              <view class="level-main">
                <text class="level-name">{{ item.name }}</text>
                <text class="level-benefit">{{ item.benefits.join(' · ') || '—' }}</text>
              </view>
              <text :class="['level-need', item.unlocked ? 'unlocked' : '']">{{ item.current ? '当前' : `${formatNumber(item.min_growth_score)} 分` }}</text>
            </view>
            <text class="sec-title" style="margin-top: 24rpx">积分明细</text>
            <text class="account-meta">接单任务 {{ center.level.breakdown.task_score }} 分 · 播放 {{ center.level.breakdown.play_score }} 分 · 浏览 {{ center.level.breakdown.view_score }} 分</text>
            <text class="sec-title" style="margin-top: 24rpx">最近成长记录</text>
            <view v-if="!center.level.recent_logs.length" class="tip">完成任务并通过审核后，成长积分会自动入账。</view>
            <view v-for="log in center.level.recent_logs" :key="log.id" class="growth-log">
              <text class="growth-add">+{{ log.score_delta }}</text>
              <view class="growth-main">
                <text class="growth-remark">{{ log.remark || '成长积分入账' }}</text>
                <text class="account-meta">播放 +{{ formatNumber(log.play_count_delta) }} · 浏览 +{{ formatNumber(log.view_count_delta) }} · 当前 {{ formatNumber(log.growth_score_after) }} 分</text>
              </view>
            </view>
          </template>
          <text v-else class="tip">成为达人后即可开启成长等级。</text>
        </view>

        <view v-else-if="tab === 'exclusive'" class="card">
          <text class="sec-title">达人专属任务</text>
          <view v-if="!center.exclusive_tasks.length" class="tip">暂无达人专属任务，任务大厅开放后会同步到这里。</view>
          <view v-for="item in center.exclusive_tasks" :key="item.id" class="coop" @click="openTask(item.id)">
            <view class="row">
              <text class="coop-title">{{ item.title }}</text>
              <text class="coop-stage">{{ item.can_claim ? '可领取' : '暂不可领' }}</text>
            </view>
            <text class="account-meta">奖励 {{ taskRewardText(item) }} · 剩余 {{ item.remaining_reward_slots }} 个名额</text>
            <text v-if="!item.can_claim && item.claim_block_message" class="account-meta">{{ item.claim_block_message }}</text>
          </view>
        </view>

        <view v-else-if="tab === 'cooperations'" class="card">
          <text class="sec-title">商务合作</text>
          <view v-if="!center.cooperations.length" class="tip">暂无合作记录</view>
          <view v-for="item in center.cooperations" :key="item.id" class="coop">
            <view class="row">
              <text class="coop-title">{{ item.title }}</text>
              <text class="coop-stage">{{ item.stage_label }}</text>
            </view>
            <text class="account-meta">{{ item.cooperation_start_at ? new Date(item.cooperation_start_at).toLocaleDateString() : '—' }} 至 {{ item.cooperation_end_at ? new Date(item.cooperation_end_at).toLocaleDateString() : '—' }}</text>
            <text class="account-meta">结算：{{ item.settlement_status ? (settlementText[item.settlement_status] ?? item.settlement_status) : '未生成' }}<template v-if="item.settled_amount_cents > 0"> · ¥{{ money(item.settled_amount_cents) }}</template></text>
          </view>
        </view>

        <view v-else class="card">
          <text class="sec-title">累计收益</text>
          <text class="earnings">¥{{ money(center.earnings.total_credited_cents) }}</text>
          <view v-if="!center.earnings.items.length" class="tip">暂无可提现收益</view>
          <view v-for="item in center.earnings.items" :key="item.id" class="coop">
            <view class="row">
              <text class="coop-title">{{ item.settlement_no }}</text>
              <text class="coop-stage">+¥{{ money(item.amount_cents) }}</text>
            </view>
            <text class="account-meta">{{ item.credited_at ? new Date(item.credited_at).toLocaleString() : '—' }}</text>
          </view>
          <text class="tip">收益已入账到钱包，可前往钱包发起提现。</text>
        </view>
      </template>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; }
.empty { margin-top: 120rpx; text-align: center; }
.empty-title { display: block; font-size: 32rpx; font-weight: 800; color: var(--ink); }
.empty-copy { display: block; margin: 12rpx 0 0; font-size: 24rpx; color: var(--muted); }
.btn { display: inline-block; margin-top: 30rpx; padding: 0 48rpx; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 27rpx; font-weight: 800; }
.hero { padding: 30rpx; background: linear-gradient(135deg, #12D978, #08A152); border-radius: 20rpx; color: #fff; }
.hero-name { display: block; font-size: 36rpx; font-weight: 800; }
.hero-meta { display: block; margin-top: 8rpx; font-size: 23rpx; opacity: .9; }
.tags { display: flex; flex-wrap: wrap; margin-top: 14rpx; }
.tag { margin: 0 12rpx 8rpx 0; padding: 6rpx 16rpx; border-radius: 999rpx; background: rgba(255, 255, 255, .22); font-size: 21rpx; }
.suspended { margin-top: 20rpx; padding: 22rpx 24rpx; border-radius: 18rpx; background: #FFF1F0; }
.suspended-title { display: block; font-size: 26rpx; font-weight: 800; color: #B42318; }
.suspended-copy { display: block; margin-top: 8rpx; font-size: 22rpx; line-height: 1.6; color: #B42318; }
.pending { margin-top: 20rpx; padding: 22rpx 24rpx; border-radius: 18rpx; background: #FFF8E6; }
.pending-title { display: block; font-size: 26rpx; font-weight: 800; color: #8A5A00; }
.pending-copy { display: block; margin-top: 8rpx; font-size: 22rpx; line-height: 1.6; color: #8A5A00; }
.tabs { display: flex; margin-top: 20rpx; background: #fff; border-radius: 16rpx; padding: 8rpx; }
.tab { flex: 1; text-align: center; padding: 16rpx 0; font-size: 26rpx; color: var(--muted); border-radius: 12rpx; }
.tab.on { background: #E7F9EF; color: var(--green-deep); font-weight: 800; }
.card { margin-top: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.sec-title { display: block; font-size: 28rpx; font-weight: 800; color: var(--ink); margin-bottom: 12rpx; }
.manage { font-size: 23rpx; color: var(--green-deep); font-weight: 700; }
.account, .coop { padding: 16rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.row { display: flex; justify-content: space-between; align-items: center; }
.account-name, .coop-title { font-size: 25rpx; font-weight: 700; color: var(--ink); }
.account-id, .coop-stage { font-size: 22rpx; color: var(--green-deep); font-weight: 700; }
.account-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.intro { display: block; margin-top: 18rpx; font-size: 23rpx; color: #42526A; line-height: 1.6; }
.earnings { display: block; font-size: 44rpx; font-weight: 800; color: var(--green-deep); }
.tip { display: block; margin-top: 12rpx; font-size: 21rpx; color: var(--muted); line-height: 1.6; }
.level-card { margin-top: 20rpx; padding: 26rpx; border-radius: 20rpx; background: #fff; }
.lv-emblem { display: flex; flex-direction: column; padding: 12rpx 20rpx; border-radius: 18rpx; background: linear-gradient(135deg, #7E22CE, #4C1D95); color: #fff; }
.lv-code { font-size: 30rpx; font-weight: 900; }
.lv-name { margin-top: 2rpx; font-size: 20rpx; opacity: .9; }
.lv-score { text-align: right; }
.lv-score-num { display: block; font-size: 42rpx; font-weight: 900; color: #10213A; }
.lv-score-label { font-size: 20rpx; color: var(--muted); }
.lv-progress { height: 12rpx; margin-top: 22rpx; border-radius: 6rpx; background: #EEF1F5; overflow: hidden; }
.lv-progress-bar { height: 100%; border-radius: 6rpx; background: linear-gradient(135deg, #12D978, #08A152); }
.lv-hint { display: block; margin-top: 12rpx; font-size: 21rpx; color: var(--muted); }
.lv-metrics { display: flex; margin-top: 20rpx; padding-top: 18rpx; border-top: 1rpx solid #F2F4F7; }
.lv-metric { flex: 1; text-align: center; }
.lv-metric-num { display: block; font-size: 28rpx; font-weight: 800; color: var(--ink); }
.lv-metric-label { display: block; margin-top: 4rpx; font-size: 20rpx; color: var(--muted); }
.level-rule { padding: 16rpx 18rpx; border-radius: 14rpx; background: #F5F7FA; font-size: 21rpx; line-height: 1.7; color: #42526A; }
.level-row { display: flex; align-items: center; padding: 18rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.level-row.current { background: #F2FBF6; }
.level-tag { width: 82rpx; font-size: 22rpx; font-weight: 800; color: var(--green-deep); }
.level-main { flex: 1; }
.level-name { display: block; font-size: 25rpx; font-weight: 700; color: var(--ink); }
.level-benefit { display: block; margin-top: 4rpx; font-size: 20rpx; color: var(--muted); }
.level-need { font-size: 21rpx; color: var(--muted); }
.level-need.unlocked { color: var(--green-deep); font-weight: 700; }
.growth-log { display: flex; gap: 14rpx; padding: 16rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.growth-add { min-width: 70rpx; font-size: 26rpx; font-weight: 900; color: var(--green-deep); }
.growth-main { flex: 1; }
.growth-remark { display: block; font-size: 23rpx; color: var(--ink); }
</style>