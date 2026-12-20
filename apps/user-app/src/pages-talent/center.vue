<script setup lang="ts">
import { computed, ref } from 'vue'
import { taskRewardSummary } from '@/utils/taskReward'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { talentArtwork } from '@/utils/talentArtwork'
import { resolveApiAssetUrl } from '@/api/http'
import TalentArt from '@/components/TalentArt.vue'
import TalentBanner from '@/components/TalentBanner.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { requestReauthorization, getTalentCenter, type TalentCenter } from '@/api/talent'
import { formatDate, formatDateTime } from '@/utils/dateTime'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))
const center = ref<TalentCenter | null>(null)
type TalentTab = 'profile' | 'level' | 'exclusive' | 'cooperations' | 'earnings'
const tab = ref<TalentTab>('profile')
const loading = ref(false)
const ready = ref(false)
const pending = computed(() => center.value?.application?.status === 'pending' || center.value?.talent_status === 'pending')
const rejected = computed(() => center.value?.application?.status === 'rejected')
const benefits = [
  { icon: 'talent_publisher', title: '创作任务', detail: '接单创作 积累作品' },
  { icon: 'cooperations', title: '商务合作', detail: '品牌联动 校内推广' },
  { icon: 'talent_earnings', title: '收益结算', detail: '查看收益 核对明细' },
]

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
  if (!auth.isAuthenticated || loading.value) return
  loading.value = true
  try {
    center.value = await getTalentCenter(auth.accessToken as string)
  } catch {
    center.value = null
  } finally {
    loading.value = false
  }
}

const submitting = ref(false)
function confirmAuthorization() {
  if (submitting.value) return
  uni.showModal({
    title: '提交重新授权核验',
    content: '请确认已在原平台完成重新授权。管理员核验后才可恢复接单，无需提交密码或验证码。',
    confirmText: '已授权',
    async success(result) {
      if (!result.confirm || !auth.accessToken || submitting.value) return
      submitting.value = true
      try {
        center.value = await requestReauthorization(auth.accessToken)
      } catch {
        uni.showToast({ title: '提交失败，请刷新后重试', icon: 'none' })
      } finally {
        submitting.value = false
      }
    },
  })
}

function goApply() {
  uni.navigateTo({ url: pending.value || rejected.value ? '/pages-talent/progress' : '/pages-talent/apply' })
}

function goManage() {
  if (center.value && !center.value.can_manage) return uni.showToast({ title: '达人身份已停用，暂不可修改资料', icon: 'none' })
  uni.navigateTo({ url: '/pages-talent/accounts' })
}

function openTask(taskId: string) {
  uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(taskId)}` })
}


onLoad(async (query?: Record<string, string | undefined>) => {
  const requestedTab = String(query?.tab || '')
  if (['profile', 'level', 'exclusive', 'cooperations', 'earnings'].includes(requestedTab)) {
    tab.value = requestedTab as TalentTab
  }
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/center?tab=' + tab.value)
    return
  }
  await load()
  ready.value = true
})

onShow(() => {
  if (ready.value && auth.isAuthenticated && moduleEnabled.value) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <TalentBanner title="达人中心" :status="!center ? '' : center.talent_status === 'suspended' ? '已停用' : center.is_talent ? '已入驻' : pending ? '审核中' : '未入驻'" />
      <view v-if="!center" class="empty">
        <text v-if="loading || !ready">正在加载达人资料…</text>
        <view v-else @click="load">资料加载失败，点击重试</view>
      </view>
      <view v-else-if="center.talent_status === 'suspended'" class="suspended">
        <text class="suspended-title">达人身份已停用</text>
        <text class="suspended-copy">停用期间不展示达人标识，达人专属任务不可见也不可领取。如需恢复请联系平台客服申诉。</text>
      </view>
      <view v-else-if="!center.is_talent" class="empty">
        <view class="creator"><TalentArt name="creator" /></view>
        <text class="empty-title">{{ pending ? '入驻申请审核中' : rejected ? '入驻申请未通过' : '你还不是达人' }}</text>
        <text class="empty-copy">{{ pending ? '审核结果将在入驻进度中更新。' : rejected ? '查看驳回原因，修改资料后可重新提交。' : '加入校园创作者，发布优质内容，完成创作任务，获取收益与更多合作机会！' }}</text>
        <view class="benefits">
          <view v-for="item in benefits" :key="item.icon" class="benefit">
            <view class="benefit-icon"><TalentArt :name="item.icon" /></view>
            <view>{{ item.title }}</view>
            <view class="detail">{{ item.detail }}</view>
          </view>
        </view>
        <view class="btn" @click="goApply">{{ pending ? '查看申请进度' : rejected ? '查看原因并修改' : '申请成为达人' }}</view>
      </view>

      <template v-else-if="center.profile">
        <view v-if="center.claim_notice" class="suspended">
          <text class="suspended-copy">{{ center.claim_notice }}</text>
          <view v-if="center.profile.claim_status === 'authorization_invalid' && !center.profile.reauthorization_pending"
            class="btn" @click="confirmAuthorization">{{ submitting ? '提交中…' : '提交重新授权核验' }}</view>
        </view>
        <view class="hero">
          <view class="identity" @click="tab = 'profile'">
            <image v-if="auth.user?.avatar_url" class="avatar" :src="auth.user.avatar_url" mode="aspectFill" />
            <view v-else class="avatar initials">{{ center.profile.display_name.slice(0, 1) }}</view>
            <view class="person">
              <view class="hero-name">{{ center.profile.display_name }} <text v-if="center.level" class="tag">{{ levelLabel(center.level.code) }} {{ center.level.name }}</text></view>
              <view class="hero-meta">{{ center.profile.primary_platform_name || '校园创作者' }} · 粉丝 {{ formatNumber(center.profile.follower_count) }}</view>
              <text v-for="item in center.profile.types" :key="item.code" class="tag">{{ item.name }}</text>
            </view>
          </view>
          <view v-if="center.level" @click="tab = 'level'">
            <view class="row growth"><text>成长进度</text><text>{{ formatNumber(center.level.score) }} 分 · {{ center.level.next ? '距下级还差 ' + formatNumber(center.level.next.remaining) + ' 分' : '已达最高等级' }}</text></view>
            <view class="lv-progress"><view class="lv-progress-bar" :style="{ width: center.level.progress_percent + '%' }" /></view>
          </view>
        </view>
        <view v-if="center.level" class="summary" @click="tab = 'level'">
          <view class="small"><TalentArt name="my_tasks" /></view>任务统计
          <view class="value">接单 {{ center.level.accepted_task_count }} 次<view class="caption">播放 {{ formatNumber(center.level.total_play_count) }} · 浏览 {{ formatNumber(center.level.total_view_count) }}</view></view>›
        </view>
        <view class="summary" @click="tab = 'earnings'">
          <view class="small"><TalentArt name="talent_earnings" /></view>收益概览
          <view class="value">¥{{ money(center.earnings.total_credited_cents) }}<view class="caption">累计到账</view></view>›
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
          <view v-for="item in center.exclusive_tasks" :key="item.id" class="task" @click="openTask(item.id)">
            <image v-if="item.cover_image_url" class="cover" :src="resolveApiAssetUrl(item.cover_image_url)" mode="aspectFill" />
            <view v-else class="task-icon"><TalentArt :name="talentArtwork(item.title)" /></view>
            <view class="person">
              <view class="coop-title">{{ item.title }}</view>
              <view class="account-meta"><text class="reward">{{ taskRewardSummary(item.rewards) }}</text> · 剩余 {{ item.remaining_reward_slots }} 个名额</view>
            </view>
            <text :class="['claim', { unavailable: !item.can_claim }]">{{ item.can_claim ? '去接单' : '暂不可领' }}</text>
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
            <text class="account-meta">{{ formatDate(item.cooperation_start_at) }} 至 {{ formatDate(item.cooperation_end_at) }}</text>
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
            <text class="account-meta">{{ formatDateTime(item.credited_at) }}</text>
          </view>
          <text class="tip">收益已入账到钱包，可前往钱包发起提现。</text>
        </view>
      </template>
    </template>
  </view>
</template>

<style scoped>
.page { --blue: #1767ed; --ink: #101b35; --muted: #49556a; box-sizing: border-box; color: var(--ink); min-height: 100vh; background: #eaf2ff; padding: 0 18rpx 60rpx; }
.empty { text-align: center; background: #fafbff; margin: 0 -18rpx; padding-bottom: 90rpx; min-height: calc(100vh - 384rpx); }
.creator { width: 100%; height: 456rpx; }
.empty-title { display: block; font-size: 62rpx; font-weight: 800; }
.empty-copy { display: block; margin: 16rpx 72rpx; font-size: 30rpx; line-height: 1.65; color: var(--muted); }
.benefits { display: flex; margin: 48rpx 20rpx 76rpx; }
.benefit { flex: 1; font-size: 32rpx; font-weight: 700; }
.benefit + .benefit { border-left: 1px solid #e2e7f1; }
.benefit-icon { width: 144rpx; height: 132rpx; margin: 0 auto 12rpx; }
.detail { width: 136rpx; margin: 16rpx auto; font-size: 28rpx; font-weight: 400; color: var(--muted); }
.btn { margin: 0 36rpx; line-height: 92rpx; border-radius: 36rpx; background: var(--blue); color: white; font-size: 38rpx; font-weight: 700; }
.hero, .summary { padding: 24rpx; background: #fcfdff; border-radius: 24rpx; box-shadow: 0 6rpx 14rpx #254f9510; }
.identity, .summary, .task { display: flex; align-items: center; gap: 18rpx; }
.avatar { width: 144rpx; height: 144rpx; border-radius: 50%; flex-shrink: 0; }
.person, .value { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.hero-name { font-size: 40rpx; font-weight: 800; }
.hero-meta { font-size: 24rpx; margin-top: 6rpx; color: var(--muted); }
.tag { display: inline-block; vertical-align: middle; margin-right: 8rpx; padding: 4rpx 14rpx; border-radius: 26rpx; background: #e3efff; color: #165acb; font-size: 22rpx; }
.growth { margin-top: 18rpx; font-size: 24rpx; }
.lv-progress { height: 24rpx; margin-top: 12rpx; border-radius: 16rpx; background: #dae6fc; overflow: hidden; }
.lv-progress-bar { height: 100%; border-radius: inherit; background: linear-gradient(90deg,#66a5ff,#3679fa); }
.summary { margin-top: 14rpx; font-size: 28rpx; font-weight: 700; }
.small { width: 70rpx; height: 66rpx; }
.value { margin-left: 22rpx; font-size: 34rpx; }
.caption { color: var(--muted); font-size: 21rpx; font-weight: 400; }
.task { padding: 20rpx 0; border-top: 1px solid #edf1fa; }
.cover { width: 140rpx; height: 110rpx; border-radius: 16rpx; }
.reward { color: #bc5018; }
.claim { padding: 10rpx 16rpx; border-radius: 32rpx; color: white; background: var(--blue); font-size: 23rpx; }
.unavailable { color: #566580; background: #edf2fa; }
.suspended { margin-top: 20rpx; padding: 22rpx 24rpx; border-radius: 18rpx; background: #FFF1F0; }
.suspended-title { display: block; font-size: 26rpx; font-weight: 800; color: #B42318; }
.suspended-copy { display: block; margin-top: 8rpx; font-size: 22rpx; line-height: 1.6; color: #B42318; }
.pending { margin-top: 20rpx; padding: 22rpx 24rpx; border-radius: 18rpx; background: #FFF8E6; }
.pending-title { display: block; font-size: 26rpx; font-weight: 800; color: #8A5A00; }
.pending-copy { display: block; margin-top: 8rpx; font-size: 22rpx; line-height: 1.6; color: #8A5A00; }
.tabs { display: flex; margin-top: 20rpx; background: #fff; border-radius: 16rpx; padding: 8rpx; }
.tab { flex: 1; text-align: center; padding: 16rpx 0; font-size: 26rpx; color: var(--muted); border-radius: 12rpx; }
.tab.on { background: #eaf2ff; color: var(--blue); font-weight: 800; }
.card { margin-top: 20rpx; padding: 24rpx; background: #fff; border-radius: 20rpx; }
.sec-title { display: block; font-size: 35rpx; font-weight: 800; color: var(--ink); margin-bottom: 16rpx; }
.manage { font-size: 23rpx; color: var(--blue); font-weight: 700; }
.account, .coop { padding: 16rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.row { display: flex; justify-content: space-between; align-items: center; }
.account-name, .coop-title { font-size: 25rpx; font-weight: 700; color: var(--ink); }
.account-id, .coop-stage { font-size: 22rpx; color: var(--blue); font-weight: 700; }
.account-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.intro { display: block; margin-top: 18rpx; font-size: 23rpx; color: #42526A; line-height: 1.6; }
.earnings { display: block; font-size: 44rpx; font-weight: 800; color: var(--blue); }
.tip { display: block; margin-top: 12rpx; font-size: 21rpx; color: var(--muted); line-height: 1.6; }
.level-rule { padding: 16rpx 18rpx; border-radius: 14rpx; background: #F5F7FA; font-size: 21rpx; line-height: 1.7; color: #42526A; }
.level-row { display: flex; align-items: center; padding: 18rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.level-row.current { background: #edf4ff; }
.level-tag { width: 82rpx; font-size: 22rpx; font-weight: 800; color: var(--blue); }
.level-main { flex: 1; }
.level-name { display: block; font-size: 25rpx; font-weight: 700; color: var(--ink); }
.level-benefit { display: block; margin-top: 4rpx; font-size: 20rpx; color: var(--muted); }
.level-need { font-size: 21rpx; color: var(--muted); }
.level-need.unlocked { color: var(--blue); font-weight: 700; }
.growth-log { display: flex; gap: 14rpx; padding: 16rpx 0; border-bottom: 1rpx solid #F2F4F7; }
.growth-add { min-width: 70rpx; font-size: 26rpx; font-weight: 900; color: var(--blue); }
.growth-main { flex: 1; }
.growth-remark { display: block; font-size: 23rpx; color: var(--ink); }

.growth { font-size: 26rpx; font-weight: 600; }
.growth text + text { font-size: 23rpx; color: #455068; font-weight: 400; }
.lv-progress { height: 30rpx; }
.caption { margin-top: 4rpx; }
.summary { font-size: 30rpx; padding: 20rpx 24rpx; }
.benefit-icon, .small { mix-blend-mode: multiply; }


.initials { background: #dfedff; color: #1457b9; font-size: 60rpx; line-height: 144rpx; text-align: center; font-weight: 700; }
.task .coop-title { font-size: 28rpx; }
.task-icon { width: 114rpx; height: 110rpx; }
.task .claim { flex-shrink: 0; }

</style>
