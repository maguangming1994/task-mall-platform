<template>
  <view class="team-page">
    <view v-if="!modules.resolved" class="page-loading">加载中…</view>
    <ModulePlaceholder v-else-if="!modules.isEnabled('module_distribution')" code="module_distribution" />
    <template v-else>
      <view v-if="loading" class="page-loading">正在加载团队信息…</view>

      <template v-else-if="team">
        <view v-if="!team.distributor" class="empty-card">
          <text class="empty-title">你还不是分销员</text>
          <text class="empty-desc">成为分销员后，邀请好友加入即可形成你的分销团队。</text>
          <button class="primary" @tap="goApply">申请成为分销员</button>
        </view>

        <template v-else>
          <view class="summary-card">
            <view class="summary-head">
              <text class="summary-title">我的分销团队</text>
              <text class="summary-count">{{ team.member_count }} 位直属下级</text>
            </view>
            <view class="summary-grid">
              <view><text class="grid-label">我的等级</text><text class="grid-value">{{ team.distributor.level_code }}</text></view>
              <view><text class="grid-label">上级</text><text class="grid-value">{{ team.parent?.nickname || '暂无' }}</text></view>
              <view><text class="grid-label">累计佣金</text><text class="grid-value">¥{{ money(team.distributor.total_commission_amount) }}</text></view>
              <view><text class="grid-label">成交单数</text><text class="grid-value">{{ team.distributor.total_order_count }}</text></view>
            </view>
            <text class="summary-tip">团队成员下单时，你可以获得二级佣金；最多支持两级上下级关系。</text>
          </view>

          <view class="list-card">
            <view class="list-head">
              <text class="list-title">直属下级</text>
              <text class="list-total">{{ team.members.length }} 人</text>
            </view>
            <view v-if="!team.members.length" class="empty">
              <text class="empty-title">暂无下级成员</text>
              <text class="empty-desc">分享你的邀请码，好友通过邀请码申请成为分销员后会出现在这里。</text>
            </view>
            <view v-else class="member-list">
              <view v-for="member in team.members" :key="member.id" class="member-item">
                <view class="member-main">
                  <text class="member-name">{{ member.user?.nickname || '分销员' }}</text>
                  <text class="member-meta">等级 {{ member.level_code }} · 成交 {{ member.total_order_count }} 单</text>
                </view>
                <view class="member-right">
                  <text class="member-money">¥{{ money(member.total_commission_amount) }}</text>
                  <text class="member-status" :class="member.status">{{ statusText(member.status) }}</text>
                </view>
              </view>
            </view>
          </view>
        </template>
      </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { getDistributionTeam, type DistributionTeam } from '@/api/distribution'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const modules = useModulesStore()
const team = ref<DistributionTeam | null>(null)
const loading = ref(true)

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages/distribution/team')
    return
  }
  await modules.ensureReady()
  if (!modules.isEnabled('module_distribution')) {
    loading.value = false
    return
  }
  loading.value = !team.value
  try {
    team.value = await getDistributionTeam(auth.accessToken)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function money(cents?: number) { return ((cents || 0) / 100).toFixed(2) }
function statusText(status: string) {
  return ({ active: '生效中', disabled: '已停用', expired: '已过期' } as Record<string, string>)[status] ?? status
}
function goApply() { uni.navigateTo({ url: '/pages/distribution/apply' }) }

onShow(() => { void load() })
</script>

<style scoped>
.team-page{min-height:100vh;padding:24rpx 24rpx 48rpx;box-sizing:border-box;background:#f4f6f4;color:#191b1f}
.page-loading,.empty{padding:100rpx 24rpx;text-align:center;color:#767c85;font-size:26rpx}
.summary-card,.list-card,.empty-card{margin-bottom:20rpx;padding:28rpx;border-radius:28rpx;background:#fff}
.summary-head,.list-head{display:flex;align-items:center;justify-content:space-between}
.summary-title,.list-title{font-size:31rpx;font-weight:750}
.summary-count,.list-total{color:#aeb3bb;font-size:22rpx}
.summary-grid{display:grid;grid-template-columns:1fr 1fr;gap:22rpx 16rpx;margin-top:24rpx}
.summary-grid>view{display:flex;flex-direction:column}
.grid-label{color:#8b9199;font-size:22rpx}
.grid-value{margin-top:6rpx;font-size:29rpx;font-weight:700}
.summary-tip{display:block;margin-top:22rpx;padding-top:18rpx;border-top:1rpx solid #eff2f0;color:#767c85;font-size:22rpx;line-height:1.65}
.member-list{margin-top:8rpx}
.member-item{display:flex;gap:16rpx;align-items:center;padding:24rpx 0;border-bottom:1rpx solid #eff2f0}
.member-item:last-child{border-bottom:0}
.member-main{flex:1;min-width:0;display:flex;flex-direction:column}
.member-name{font-size:27rpx;font-weight:650}
.member-meta{margin-top:6rpx;color:#8b9199;font-size:21rpx}
.member-right{flex:none;display:flex;flex-direction:column;align-items:flex-end;gap:6rpx}
.member-money{color:#08a152;font-size:26rpx;font-weight:700}
.member-status{padding:3rpx 12rpx;border-radius:999rpx;background:#f2f4f3;color:#767c85;font-size:19rpx}
.member-status.active{background:#e7f9ef;color:#08a152}
.member-status.disabled,.member-status.expired{background:#fdecec;color:#e5484d}
.empty{display:flex;flex-direction:column;gap:12rpx;padding:60rpx 20rpx}
.empty-title{color:#191b1f;font-size:29rpx;font-weight:700}
.empty-desc{color:#767c85;font-size:23rpx;line-height:1.65}
.empty-card{display:flex;flex-direction:column;padding:56rpx 32rpx;text-align:center;gap:12rpx}
.primary{height:82rpx;margin:20rpx 0 0;border:0;border-radius:999rpx;background:#08a152;color:#fff;font-size:28rpx;font-weight:700;line-height:82rpx}.primary::after{border:0}
</style>
