<template>
  <view class="page">
    <view class="hero">
      <view class="hero-copy">
        <text class="hero-title">我的广告投放</text>
        <text class="hero-sub">查看审核进度、投放状态与费用</text>
      </view>
      <text class="new-link" @click="createNew">新建投放 ›</text>
    </view>

    <view v-if="loading && !items.length" class="state-card">投放记录加载中…</view>
    <view v-else-if="error && !items.length" class="state-card error-card">
      <text>{{ error }}</text>
      <text class="retry" @click="load">重新加载</text>
    </view>
    <view v-else-if="!items.length" class="state-card">
      <view class="empty-icon">广</view>
      <text class="empty-title">还没有广告投放</text>
      <text class="empty-copy">选择学校和投放时长，把业务信息展示在校园社区首页。</text>
      <button class="empty-btn" @click="createNew">去创建投放</button>
    </view>
    <view v-else class="list">
      <view v-for="item in items" :key="item.id" class="campaign-card">
        <view class="campaign-head">
          <text :class="['status-pill', `tone-${statusOf(item).tone}`]">{{ statusOf(item).label }}</text>
          <text class="campaign-time">{{ formatDateTime(item.submitted_at || item.created_at) }}</text>
        </view>
        <text class="campaign-content">{{ item.content }}</text>
        <view class="campaign-meta">
          <view class="meta-item"><text class="meta-label">投放学校</text><text class="meta-value">{{ item.schools.length }} 所</text></view>
          <view class="meta-item"><text class="meta-label">总金额</text><text class="meta-value amount">¥{{ formatYuan(item.amount_cents) }}</text></view>
        </view>
        <text class="school-names">{{ schoolNames(item) }}</text>
        <view v-if="canCancel(item)" class="campaign-actions">
          <button class="cancel-btn" :disabled="cancellingId === item.id" @click="cancel(item)">{{ cancellingId === item.id ? '取消中…' : '取消投放' }}</button>
        </view>
      </view>
      <view v-if="error" class="list-error">{{ error }}</view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import {
  cancelCommunityAdCampaign,
  listMyCommunityAdCampaigns,
  type CommunityAdCampaign,
} from '@/api/community-promotion'
import { campaignStatusMetaOf, formatYuan } from '@/utils/communityPromotion'
import { formatDateTime } from '@/utils/dateTime'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const items = ref<CommunityAdCampaign[]>([])
const loading = ref(false)
const error = ref('')
const cancellingId = ref('')

onLoad(() => {
  if (!auth.isAuthenticated) redirectToLogin()
})

onShow(() => {
  if (!auth.isAuthenticated) return
  void load()
})

onPullDownRefresh(async () => {
  try {
    await load()
  } finally {
    uni.stopPullDownRefresh()
  }
})

async function load() {
  if (!auth.accessToken) return
  loading.value = true
  error.value = ''
  try {
    items.value = (await listMyCommunityAdCampaigns(auth.accessToken)).items
  } catch (err) {
    error.value = errorMessage(err)
  } finally {
    loading.value = false
  }
}

function statusOf(item: CommunityAdCampaign) {
  return campaignStatusMetaOf(item.status)
}

function canCancel(item: CommunityAdCampaign) {
  return item.status === 'queued' || item.status === 'running'
}

function schoolNames(item: CommunityAdCampaign) {
  const names = item.schools.map(school => school.name)
  if (!names.length) return '—'
  return names.length > 3 ? `${names.slice(0, 3).join('、')} 等 ${names.length} 所` : names.join('、')
}

function createNew() {
  uni.navigateTo({ url: '/pages/community-ad/index' })
}

async function cancel(item: CommunityAdCampaign) {
  if (!auth.accessToken || cancellingId.value) return
  const result = await uni.showModal({
    title: '取消投放？',
    content: '取消后该投放将立即停止，已支付费用按平台规则处理，操作不可撤销。',
    confirmText: '取消投放',
    confirmColor: '#e93f4f',
  })
  if (!result.confirm) return
  cancellingId.value = item.id
  try {
    await cancelCommunityAdCampaign(auth.accessToken, item.id)
    uni.showToast({ title: '已取消投放', icon: 'success' })
    await load()
  } catch (err) {
    uni.showToast({ title: errorMessage(err), icon: 'none' })
  } finally {
    cancellingId.value = ''
  }
}

function errorMessage(err: unknown) {
  return err instanceof Error ? err.message : '操作失败，请稍后重试。'
}
</script>

<style scoped>
.page{min-height:100vh;padding:22rpx 24rpx calc(60rpx + env(safe-area-inset-bottom));box-sizing:border-box;background:linear-gradient(180deg,#F2FAF5 0,#F4F6F4 400rpx);color:#191B1F}
.hero{display:flex;align-items:flex-start;justify-content:space-between;gap:20rpx;padding:6rpx 4rpx 4rpx}
.hero-copy text{display:block}
.hero-title{color:#191B1F;font-size:21px;font-weight:900;letter-spacing:1rpx}
.hero-sub{margin-top:7rpx;color:#767C85;font-size:12px}
.new-link{padding:10rpx 18rpx;flex:none;border-radius:999rpx;background:#E7F9EF;color:#08A152;font-size:12px;font-weight:800}
.list{margin-top:6rpx}
.campaign-card{margin-top:14rpx;padding:24rpx;border-radius:24rpx;background:#fff;box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.campaign-head{display:flex;align-items:center;justify-content:space-between;gap:14rpx}
.status-pill{padding:6rpx 14rpx;border-radius:999rpx;font-size:11px;font-weight:800}
.tone-success{background:#E7F9EF;color:#08A152}
.tone-pending{background:#EAF2FF;color:#3B82F6}
.tone-warning{background:#FFF4E5;color:#D97706}
.tone-danger{background:#FFEEEA;color:#FF3B30}
.campaign-time{color:#AEB3BB;font-size:10px}
.campaign-content{display:-webkit-box;overflow:hidden;margin-top:16rpx;color:#191B1F;font-size:14px;line-height:1.65;-webkit-box-orient:vertical;-webkit-line-clamp:3}
.campaign-meta{display:flex;align-items:center;gap:18rpx;margin-top:18rpx;padding:16rpx;border-radius:16rpx;background:#F7F9F7}
.meta-item{min-width:0;flex:1}
.meta-item text{display:block}
.meta-label{color:#AEB3BB;font-size:10px}
.meta-value{margin-top:4rpx;color:#191B1F;font-size:14px;font-weight:800}
.meta-value.amount{color:#F2620A}
.school-names{display:block;margin-top:12rpx;color:#767C85;font-size:11px;line-height:1.5}
.campaign-actions{display:flex;justify-content:flex-end;margin-top:16rpx;padding-top:14rpx;border-top:1rpx solid #F2F4F3}
.cancel-btn{width:auto;height:56rpx;margin:0;padding:0 24rpx;border:1rpx solid #FFC9C4;border-radius:999rpx;background:#fff;color:#FF3B30;font-size:12px;font-weight:700;line-height:52rpx}
.cancel-btn::after{border:0}
.cancel-btn[disabled]{opacity:.5}
.state-card{margin-top:18rpx;padding:56rpx 26rpx;border-radius:24rpx;background:#fff;color:#767C85;font-size:13px;text-align:center;box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.error-card{color:#FF3B30}
.retry{display:block;margin-top:12rpx;color:#08A152;font-weight:800}
.empty-icon{display:flex;align-items:center;justify-content:center;width:92rpx;height:92rpx;margin:0 auto;border-radius:26rpx;background:#E7F9EF;color:#08A152;font-size:20px;font-weight:900}
.empty-title{display:block;margin-top:20rpx;color:#191B1F;font-size:16px;font-weight:900}
.empty-copy{display:block;margin:10rpx auto 0;max-width:460rpx;color:#767C85;font-size:12px;line-height:1.6}
.empty-btn{height:68rpx;margin:24rpx auto 0;padding:0 34rpx;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:13px;font-weight:800;line-height:68rpx}
.empty-btn::after{border:0}
.list-error{margin-top:16rpx;color:#FF3B30;font-size:12px;text-align:center}
</style>
