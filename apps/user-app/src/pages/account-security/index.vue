<template>
  <view class="page">
    <view class="profile-card">
      <view class="avatar-wrap">
        <image v-if="auth.user?.avatar_url" class="avatar" :src="auth.user.avatar_url" mode="aspectFill" />
        <view v-else class="avatar avatar-fallback">{{ avatarText }}</view>
      </view>
      <text class="nickname">{{ auth.user?.nickname || '未设置昵称' }}</text>
      <view class="uid" @click="copyUid">
        <text class="uid-label">UID</text>
        <text class="uid-value">{{ uid || '加载中…' }}</text>
        <text v-if="uid" class="uid-copy">复制</text>
      </view>
      <text class="uid-hint">UID 与后台「用户管理」中的用户ID一致，可复制后提供给客服定位账号</text>
    </view>

    <view class="card">
      <view class="row" @click="editNickname">
        <text class="row-label">昵称</text>
        <view class="row-extra">
          <text class="row-value">{{ auth.user?.nickname || '未设置' }}</text>
          <text class="chevron">›</text>
        </view>
      </view>
      <view class="row" @click="openPhone">
        <text class="row-label">手机号</text>
        <view class="row-extra">
          <text class="row-value">{{ auth.user?.phone_masked || '未绑定' }}</text>
          <text class="chevron">›</text>
        </view>
      </view>
      <view class="row" @click="openIdentity">
        <text class="row-label">实名认证</text>
        <view class="row-extra">
          <text class="row-value">{{ realNameText }}</text>
          <text class="chevron">›</text>
        </view>
      </view>
      <view class="row row-last" @click="openPrivacy">
        <text class="row-label">隐私与注销</text>
        <view class="row-extra">
          <text class="row-value">数据副本 · 注销账号</text>
          <text class="chevron">›</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const uid = computed(() => auth.user?.id || '')
const avatarText = computed(() => (auth.user?.nickname || '我').slice(0, 1))
const realNameText = computed(() => ({
  not_submitted: '未认证',
  pending: '审核中',
  verified: '已认证',
  failed: '认证失败',
  provider_error: '服务异常',
} as Record<string, string>)[auth.user?.real_name_status || 'not_submitted'] || '未认证')

onShow(async () => {
  if (!auth.accessToken) {
    redirectToLogin()
    return
  }
  // 每次进入都同步一次资料，保证昵称、UID、实名状态及时更新
  await auth.fetchCurrentUser()
  if (!auth.accessToken) redirectToLogin()
})

function copyUid() {
  if (!uid.value) return
  uni.setClipboardData({
    data: uid.value,
    success: () => uni.showToast({ title: 'UID 已复制', icon: 'success' }),
  })
}

function editNickname() {
  uni.reLaunch({ url: '/pages/account/index' })
}

function openPhone() {
  uni.navigateTo({ url: '/pages/phone-change/index' })
}

function openIdentity() {
  uni.navigateTo({ url: '/pages/identity-verification/index' })
}

function openPrivacy() {
  uni.navigateTo({ url: '/pages/privacy/index' })
}
</script>

<style scoped>
.page { min-height: 100vh; padding: 24rpx; box-sizing: border-box; background: #F4F6F4; }
.profile-card { padding: 44rpx 28rpx 36rpx; border-radius: 28rpx; background: #fff; text-align: center; box-shadow: 0 12rpx 40rpx rgba(23, 26, 23, .05); }
.avatar-wrap { display: flex; justify-content: center; }
.avatar { width: 132rpx; height: 132rpx; border-radius: 50%; background: #EEF1F5; }
.avatar-fallback { display: flex; align-items: center; justify-content: center; color: #08A152; font-size: 52rpx; font-weight: 800; }
.nickname { display: block; margin-top: 20rpx; color: #191B1F; font-size: 36rpx; font-weight: 800; }
.uid { display: inline-flex; align-items: center; gap: 10rpx; margin-top: 16rpx; padding: 10rpx 22rpx; border-radius: 999rpx; background: #F2F4F3; }
.uid-label { color: #767C85; font-size: 22rpx; font-weight: 700; letter-spacing: 1rpx; }
.uid-value { color: #191B1F; font-size: 26rpx; font-weight: 700; word-break: break-all; }
.uid-copy { color: #08A152; font-size: 22rpx; font-weight: 700; }
.uid-hint { display: block; margin-top: 14rpx; color: #AEB3BB; font-size: 22rpx; line-height: 1.6; }
.card { margin-top: 20rpx; border-radius: 24rpx; background: #fff; box-shadow: 0 12rpx 40rpx rgba(23, 26, 23, .05); overflow: hidden; }
.row { display: flex; align-items: center; justify-content: space-between; padding: 32rpx 28rpx; border-bottom: 1rpx solid #F2F4F3; }
.row-last { border-bottom: 0; }
.row-label { color: #191B1F; font-size: 28rpx; font-weight: 600; }
.row-extra { display: flex; align-items: center; gap: 8rpx; max-width: 65%; }
.row-value { color: #AEB3BB; font-size: 24rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.chevron { color: #C6CBC6; font-size: 36rpx; font-weight: 300; line-height: 1; }
</style>
