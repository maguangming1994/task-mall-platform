<template>
  <view class="invite-page">
    <view v-if="!modules.resolved" class="page-loading">加载中…</view>
    <ModulePlaceholder v-else-if="!modules.isEnabled('module_distribution')" code="module_distribution" />
    <template v-else>
      <view v-if="loading" class="page-loading">正在加载邀请信息…</view>

      <view v-else-if="!invite?.invite_code" class="empty-card">
        <text class="empty-title">暂无邀请码</text>
        <text class="empty-desc">成为分销员后即可生成专属邀请码，邀请好友加入你的分销团队。</text>
        <button class="primary" @tap="goApply">申请成为分销员</button>
      </view>

      <template v-else>
        <view class="invite-card">
          <text class="invite-kicker">MY INVITE CODE</text>
          <text class="invite-code">{{ invite.invite_code }}</text>
          <text class="invite-desc">好友申请分销员时填写该邀请码，即可绑定为你的下级。</text>
          <view class="invite-actions">
            <button class="ghost" @tap="copyCode">复制邀请码</button>
            <button class="primary" open-type="share">分享给好友</button>
          </view>
        </view>

        <view class="rules-card">
          <text class="rules-title">团队与佣金规则</text>
          <view class="rule-item"><text class="rule-index">1</text><text class="rule-text">好友通过你的邀请码申请成为分销员，即成为你的直属下级。</text></view>
          <view class="rule-item"><text class="rule-index">2</text><text class="rule-text">下级分享商品成交后，你可获得二级佣金；最多支持两级上下级关系。</text></view>
          <view class="rule-item"><text class="rule-index">3</text><text class="rule-text">佣金比例与等级系数相关，等级越高，同等条件下的佣金越高。</text></view>
        </view>

        <view class="links-card">
          <view class="link-item" @tap="copyPath">
            <text class="link-label">复制邀请申请链接</text>
            <text class="link-arrow">›</text>
          </view>
          <view class="link-item" @tap="goTeam">
            <text class="link-label">查看我的团队</text>
            <text class="link-arrow">›</text>
          </view>
        </view>
      </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onShareAppMessage, onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { getDistributionInvite, type DistributionInvite } from '@/api/distribution'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const modules = useModulesStore()
const invite = ref<DistributionInvite | null>(null)
const loading = ref(true)

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages/distribution/invite')
    return
  }
  await modules.ensureReady()
  if (!modules.isEnabled('module_distribution')) {
    loading.value = false
    return
  }
  loading.value = !invite.value
  try {
    invite.value = await getDistributionInvite(auth.accessToken)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function copyCode() {
  if (!invite.value?.invite_code) return
  uni.setClipboardData({ data: invite.value.invite_code, success: () => uni.showToast({ title: '邀请码已复制', icon: 'none' }) })
}
function copyPath() {
  if (!invite.value?.apply_path) return
  uni.setClipboardData({ data: invite.value.apply_path, success: () => uni.showToast({ title: '链接已复制', icon: 'none' }) })
}
function goApply() { uni.navigateTo({ url: '/pages/distribution/apply' }) }
function goTeam() { uni.navigateTo({ url: '/pages/distribution/team' }) }

onShareAppMessage(() => {
  const path = invite.value?.apply_path || '/pages/distribution/index'
  return { title: '邀请你加入我的分销团队', path }
})
onShow(() => { void load() })
</script>

<style scoped>
.invite-page{min-height:100vh;padding:24rpx 24rpx 48rpx;box-sizing:border-box;background:#f4f6f4;color:#191b1f}
.page-loading{padding:100rpx 24rpx;text-align:center;color:#767c85;font-size:26rpx}
.invite-card{position:relative;overflow:hidden;margin-bottom:20rpx;padding:44rpx 32rpx;border-radius:32rpx;background:linear-gradient(135deg,#12d978,#08a152);color:#fff;text-align:center;box-shadow:0 16rpx 40rpx rgba(8,161,82,.18)}
.invite-kicker{display:block;font-size:20rpx;font-weight:800;letter-spacing:3rpx;opacity:.72}
.invite-code{display:block;margin-top:18rpx;font-size:64rpx;font-weight:800;letter-spacing:6rpx}
.invite-desc{display:block;margin-top:14rpx;font-size:23rpx;line-height:1.65;opacity:.9}
.invite-actions{display:flex;gap:16rpx;margin-top:32rpx}
.invite-actions .ghost,.invite-actions .primary{flex:1;height:78rpx;margin:0;border-radius:999rpx;font-size:26rpx;font-weight:700;line-height:78rpx}
.invite-actions .ghost{border:1rpx solid rgba(255,255,255,.7);background:transparent;color:#fff}
.invite-actions .primary{border:0;background:#fff;color:#08a152}
.invite-actions .ghost::after,.invite-actions .primary::after{border:0}
.rules-card,.links-card{margin-bottom:20rpx;padding:28rpx;border-radius:28rpx;background:#fff}
.rules-title{display:block;font-size:30rpx;font-weight:750}
.rule-item{display:flex;gap:14rpx;margin-top:20rpx}
.rule-index{flex:none;width:36rpx;height:36rpx;border-radius:50%;background:#e7f9ef;color:#08a152;font-size:21rpx;font-weight:700;text-align:center;line-height:36rpx}
.rule-text{flex:1;color:#5b6169;font-size:23rpx;line-height:1.65}
.link-item{display:flex;align-items:center;justify-content:space-between;padding:24rpx 0;border-bottom:1rpx solid #eff2f0}
.link-item:last-child{border-bottom:0}
.link-label{font-size:26rpx;font-weight:650}
.link-arrow{color:#aeb3bb;font-size:30rpx}
.empty-card{display:flex;flex-direction:column;padding:56rpx 32rpx;border-radius:28rpx;background:#fff;text-align:center;gap:12rpx}
.empty-title{color:#191b1f;font-size:29rpx;font-weight:700}
.empty-desc{color:#767c85;font-size:23rpx;line-height:1.65}
.primary{height:82rpx;margin:20rpx 0 0;border:0;border-radius:999rpx;background:#08a152;color:#fff;font-size:28rpx;font-weight:700;line-height:82rpx}.primary::after{border:0}
</style>
