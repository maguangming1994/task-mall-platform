<template>
  <view class="zy-root">
    <ZyMiniHeader title="我的" />

    <view class="zy-content">
      <!-- 未登录 -->
      <view v-if="!auth.isAuthenticated" class="zy-card zy-guest">
        <text class="zy-guest__title">登录后查看创作点与作品</text>
        <button class="zy-btn zy-btn--primary zy-guest__btn" @tap="goLogin">登录 / 注册</button>
      </view>

      <template v-else>
        <!-- 资料 -->
        <view class="zy-card zy-profile">
          <image class="zy-profile__avatar" :src="avatarUrl" mode="aspectFill" />
          <view class="zy-profile__main">
            <text class="zy-profile__name">{{ auth.user?.nickname || '同学' }}</text>
            <text class="zy-profile__sub">ID：{{ auth.user?.id || '—' }}{{ auth.user?.phone_bound ? ` · ${auth.user.phone_masked || ''}` : '' }}</text>
          </view>
          <view class="zy-profile__edit" @tap="goProfile">编辑</view>
        </view>

        <!-- 会员状态 -->
        <view class="zy-card zy-member" @tap="goCredits">
          <view class="zy-member__left">
            <text class="zy-member__title">AI 会员 · 未开通</text>
            <text class="zy-member__desc">作品保留 7 天 · 更多创作权益</text>
          </view>
          <text class="zy-member__cta">查看权益 ›</text>
        </view>

        <!-- 创作点主面板 -->
        <view class="zy-card zy-points">
          <view class="zy-points__label">可用创作点</view>
          <text class="zy-points__num">{{ overview?.credits.available ?? 0 }}</text>
          <view class="zy-points__stats">
            <view class="zy-points__stat">
              <text class="zy-points__stat-num">{{ overview?.credits.balance ?? 0 }}</text>
              <text class="zy-points__stat-label">总额</text>
            </view>
            <view class="zy-points__stat">
              <text class="zy-points__stat-num">{{ overview?.credits.reserved ?? 0 }}</text>
              <text class="zy-points__stat-label">冻结中</text>
            </view>
            <view class="zy-points__stat">
              <text class="zy-points__stat-num">¥{{ walletYuan }}</text>
              <text class="zy-points__stat-label">钱包余额</text>
            </view>
          </view>
          <view class="zy-points__actions">
            <button class="zy-btn zy-btn--primary zy-points__btn" @tap="goCredits">充值创作点</button>
            <view class="zy-points__refresh" @tap="load"><text>↻ 刷新</text></view>
          </view>
          <text class="zy-points__note" @tap="goCredits">计费说明 ›</text>
        </view>

        <!-- 邀请 -->
        <view class="zy-card zy-card--soft zy-invite" @tap="goReferrals">
          <view class="zy-invite__left">
            <text class="zy-invite__title">邀请好友，各得奖励</text>
            <text class="zy-invite__desc">好友首次创作成功，你也能获得创作点</text>
          </view>
          <text class="zy-invite__cta">立即邀请 ›</text>
        </view>

        <!-- 服务列表 -->
        <view class="zy-card zy-services">
          <view
            v-for="item in services"
            :key="item.id"
            class="zy-service"
            :class="{ 'is-disabled': item.disabled }"
            @tap="item.disabled ? toastSoon() : item.action()"
          >
            <view class="zy-service__ic" :style="{ background: item.bg }">{{ item.mark }}</view>
            <view class="zy-service__main">
              <text class="zy-service__label">{{ item.label }}</text>
              <text v-if="item.note" class="zy-service__note">{{ item.note }}</text>
            </view>
            <text class="zy-service__arrow">›</text>
          </view>
        </view>

        <view class="zy-version">AI 实验室 v1.0.0</view>
        <button class="zy-btn zy-btn--ghost zy-logout" @tap="logout">退出登录</button>
      </template>
    </view>

    <ZyTabBar active="account" />
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import ZyMiniHeader from './components/ZyMiniHeader.vue'
import ZyTabBar from './components/ZyTabBar.vue'
import { getAiLabCreditOverview, type AiLabCreditOverview } from '@/api/aiLab'
import { resolveApiAssetUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { trackAiLab } from '@/utils/aiLabTrack'

const auth = useAuthStore()
const overview = ref<AiLabCreditOverview | null>(null)

const avatarUrl = computed(() => resolveApiAssetUrl(auth.user?.avatar_url || '') || '/pages-zaoying/assets/user.svg')
const walletYuan = computed(() => ((overview.value?.wallet.available_cents || 0) / 100).toFixed(2))

const load = async () => {
  if (!auth.accessToken) return
  try {
    overview.value = await getAiLabCreditOverview()
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '加载失败', icon: 'none' })
  }
}

const goLogin = () => navigateToLogin('/pages-zaoying/account')
const goProfile = () => uni.navigateTo({ url: '/pages/account/index' })
const goCredits = () => uni.navigateTo({ url: '/pages-ai-lab/credits' })
const goReferrals = () => uni.navigateTo({ url: '/pages/referrals/index' })
const goWorks = () => uni.redirectTo({ url: '/pages-zaoying/works' })
const goSupport = () => uni.navigateTo({ url: '/pages/support/index' })
const toastSoon = () => uni.showToast({ title: '功能即将上线', icon: 'none' })

const services = [
  { id: 'works', mark: '作', label: '我的作品', note: '查看生成进度与成片', bg: '#EFF8DD', action: goWorks, disabled: false },
  { id: 'credits', mark: '充', label: '充值创作点', note: '套餐购买与到账记录', bg: '#FFF4E0', action: goCredits, disabled: false },
  { id: 'invite', mark: '邀', label: '邀请好友', note: '邀请奖励与记录', bg: '#EAF2FF', action: goReferrals, disabled: false },
  { id: 'support', mark: '服', label: '联系客服', note: '问题反馈与帮助', bg: '#F2F3EA', action: goSupport, disabled: false },
  { id: 'bind_pc', mark: 'PC', label: '绑定 PC 端', note: '即将上线', bg: '#EEF0E6', action: () => {}, disabled: true },
  { id: 'card', mark: '卡', label: '卡密兑换', note: '即将上线', bg: '#EEF0E6', action: () => {}, disabled: true },
]

const logout = async () => {
  const result = await uni.showModal({ title: '退出账号', content: '确认退出当前登录账号？' })
  if (!result.confirm) return
  try {
    await auth.logout()
    uni.reLaunch({ url: '/pages/account/index' })
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '退出失败', icon: 'none' })
  }
}

onShow(() => {
  trackAiLab('page_view', { page: 'zaoying_account' })
  void load()
})
</script>

<style lang="scss">
page {
  background: #F5F6F0;
  color: #20241D;
}

.zy-guest { padding: 60rpx 40rpx; text-align: center; }
.zy-guest__title { display: block; font-size: 30rpx; color: #20241D; font-weight: 600; }
.zy-guest__btn { margin-top: 28rpx; }

.zy-profile { display: flex; align-items: center; gap: 20rpx; }
.zy-profile__avatar {
  width: 104rpx;
  height: 104rpx;
  border-radius: 50%;
  background: #EFF8DD;
  flex: none;
}
.zy-profile__main { flex: 1; min-width: 0; }
.zy-profile__name { display: block; font-size: 34rpx; font-weight: 700; color: #20241D; }
.zy-profile__sub { display: block; margin-top: 8rpx; font-size: 24rpx; color: #8A8F80; }
.zy-profile__edit {
  flex: none;
  padding: 12rpx 26rpx;
  border-radius: 999rpx;
  background: #F5F6F0;
  border: 1rpx solid #E3E7DA;
  font-size: 24rpx;
  color: #20241D;
  font-weight: 600;
}

.zy-member { display: flex; align-items: center; justify-content: space-between; }
.zy-member__left { flex: 1; min-width: 0; }
.zy-member__title { display: block; font-size: 30rpx; font-weight: 700; color: #20241D; }
.zy-member__desc { display: block; margin-top: 6rpx; font-size: 24rpx; color: #6B6F60; }
.zy-member__cta { flex: none; font-size: 26rpx; color: #6FA51F; font-weight: 700; }

.zy-points__label { font-size: 24rpx; color: #6B6F60; }
.zy-points__num {
  display: block;
  margin: 8rpx 0 24rpx;
  font-size: 72rpx;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: #20241D;
  line-height: 1;
}
.zy-points__stats { display: flex; border-top: 1rpx solid #EEF0E6; padding-top: 22rpx; }
.zy-points__stat { flex: 1; text-align: center; }
.zy-points__stat + .zy-points__stat { border-left: 1rpx solid #EEF0E6; }
.zy-points__stat-num { display: block; font-size: 32rpx; font-weight: 700; color: #20241D; }
.zy-points__stat-label { display: block; margin-top: 6rpx; font-size: 22rpx; color: #8A8F80; }
.zy-points__actions { display: flex; align-items: center; gap: 20rpx; margin-top: 26rpx; }
.zy-points__btn { flex: 1; }
.zy-points__refresh {
  flex: none;
  height: 88rpx;
  padding: 0 30rpx;
  border-radius: 999rpx;
  background: #F5F6F0;
  border: 1rpx solid #E3E7DA;
  display: flex;
  align-items: center;
  font-size: 26rpx;
  color: #20241D;
  font-weight: 600;
}
.zy-points__note { display: block; margin-top: 18rpx; text-align: center; font-size: 22rpx; color: #6FA51F; }

.zy-invite { display: flex; align-items: center; justify-content: space-between; }
.zy-invite__left { flex: 1; min-width: 0; }
.zy-invite__title { display: block; font-size: 30rpx; font-weight: 700; color: #263314; }
.zy-invite__desc { display: block; margin-top: 6rpx; font-size: 24rpx; color: #4E7A14; }
.zy-invite__cta { flex: none; font-size: 26rpx; color: #6FA51F; font-weight: 700; }

.zy-services { padding: 12rpx 28rpx; }
.zy-service {
  display: flex;
  align-items: center;
  gap: 20rpx;
  min-height: 104rpx;
  border-bottom: 1rpx solid #F2F3EA;
}
.zy-service:last-child { border-bottom: none; }
.zy-service__ic {
  flex: none;
  width: 64rpx;
  height: 64rpx;
  border-radius: 18rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 26rpx;
  font-weight: 800;
  color: #6B6F60;
}
.zy-service__main { flex: 1; min-width: 0; }
.zy-service__label { display: block; font-size: 28rpx; font-weight: 600; color: #20241D; }
.zy-service__note { display: block; margin-top: 4rpx; font-size: 22rpx; color: #8A8F80; }
.zy-service__arrow { flex: none; font-size: 32rpx; color: #C3C8B8; }
.zy-service.is-disabled .zy-service__label,
.zy-service.is-disabled .zy-service__note { color: #B0B4A3; }

.zy-version { text-align: center; font-size: 22rpx; color: #B0B4A3; margin: 30rpx 0 16rpx; }
.zy-logout { margin: 0 32rpx 24rpx; }
</style>

<style src="@/styles/zaoying-shell.css"></style>
