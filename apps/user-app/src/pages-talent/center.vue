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
const tab = ref<'profile' | 'cooperations' | 'earnings'>('profile')
const loading = ref(false)

const money = (cents: number) => (cents / 100).toFixed(2)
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
  uni.navigateTo({ url: '/pages-talent/accounts' })
}

onLoad(async () => {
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

        <view class="tabs">
          <text :class="['tab', tab === 'profile' ? 'on' : '']" @click="tab = 'profile'">资料</text>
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
</style>