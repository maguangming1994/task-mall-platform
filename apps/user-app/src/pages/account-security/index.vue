<template>
  <view class="mine-page">
    <MineSkyHeader title="账号与安全" />

    <view class="mine-body">
      <view class="mine-card sec-profile">
        <image v-if="auth.user?.avatar_url && !avatarFailed" @error="avatarFailed = true" class="sec-avatar" :src="resolveApiAssetUrl(auth.user.avatar_url)" mode="aspectFill" />
        <view v-else class="sec-avatar sec-avatar-fallback">{{ avatarText }}</view>
        <view class="sec-info">
          <text class="sec-nickname">{{ auth.user?.nickname || '未设置昵称' }}</text>
          <view class="sec-uid-line">
            <text class="sec-uid">UID {{ shortUid || '加载中…' }}</text>
            <view v-if="uid" class="mine-pill-outline sec-copy" role="button" aria-label="复制 UID" @click="copyUid">复制</view>
          </view>
          <text class="sec-hint">联系客服时可提供UID定位账号。</text>
        </view>
      </view>

      <view class="mine-card sec-list">
        <view class="sec-row" hover-class="sec-row-hover" :hover-stay-time="80" @click="editNickname">
          <view class="mine-icon-chip">
            <image class="sec-row-ic" src="/static/mine/svc/service-verify.svg" mode="aspectFit" />
          </view>
          <text class="sec-row-label">昵称</text>
          <text class="sec-row-value">{{ auth.user?.nickname || '未设置' }}</text>
          <text class="sec-chevron">›</text>
        </view>

        <view class="sec-row" hover-class="sec-row-hover" :hover-stay-time="80" @click="openPhone">
          <view class="mine-icon-chip">
            <image class="sec-row-ic" src="/static/mine/phone.svg" mode="aspectFit" />
          </view>
          <text class="sec-row-label">手机号</text>
          <text class="sec-row-value">{{ auth.user?.phone_masked || '未绑定' }}</text>
          <text class="sec-chevron">›</text>
        </view>

        <view class="sec-row" hover-class="sec-row-hover" :hover-stay-time="80" @click="openIdentity">
          <view class="mine-icon-chip">
            <image class="sec-row-ic" src="/static/mine/shield-check.svg" mode="aspectFit" />
          </view>
          <text class="sec-row-label">实名认证</text>
          <text class="mine-pill sec-status">{{ realNameText }}</text>
          <text class="sec-chevron">›</text>
        </view>

        <view class="sec-row" hover-class="sec-row-hover" :hover-stay-time="80" @click="openPrivacy">
          <view class="mine-icon-chip">
            <image class="sec-row-ic" src="/static/mine/svc/service-security.svg" mode="aspectFit" />
          </view>
          <text class="sec-row-label">隐私与注销</text>
          <text class="sec-row-value">数据副本·注销账号</text>
          <text class="sec-chevron">›</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { resolveApiAssetUrl } from '@/api/http'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const uid = computed(() => auth.user?.id || '')
const avatarFailed = ref(false)
const shortUid = computed(() => uid.value.length > 12 ? uid.value.slice(0, 5) + '…' + uid.value.slice(-4) : uid.value)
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
  avatarFailed.value = false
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
/* 账号与安全：蓝天头图 + 身份白卡 + 绿色图标行列表，390 设计稿数值 ×2 = rpx。 */
.sec-profile {
  background: linear-gradient(110deg,#f9fffb,#e9f9f1);
  display: flex;
  align-items: center;
  gap: 24rpx;
  padding: 28rpx;
}

.sec-avatar {
  width: 158rpx;
  height: 158rpx;
  flex: none;
  overflow: hidden;
  border-radius: 50%;
  background: #e7f9ef;
}

.sec-avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #08a152;
  font-size: 52rpx;
  font-weight: 800;
}

.sec-info {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
}

.sec-nickname {
  overflow: hidden;
  max-width: 100%;
  color: #161d18;
  font-size: 34rpx;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sec-uid-line {
  display: flex;
  align-items: center;
  gap: 14rpx;
  margin-top: 12rpx;
}

.sec-uid {
  overflow: hidden;
  color: #7c8580;
  font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, "Courier New", monospace;
  font-size: 23rpx;
  font-variant-numeric: tabular-nums;
  letter-spacing: .5rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sec-copy {
  height: 44rpx;
  flex: none;
  padding: 0 20rpx;
  font-size: 21rpx;
  line-height: 42rpx;
}

.sec-hint {
  margin-top: 10rpx;
  color: #9aa3a0;
  font-size: 21rpx;
  line-height: 1.5;
}

.sec-list {
  padding: 6rpx 0;
}

.sec-row {
  display: flex;
  align-items: center;
  gap: 20rpx;
  padding: 24rpx 28rpx;
}

.sec-row + .sec-row {
  border-top: 1rpx solid #f1f4f2;
}

.sec-row-hover {
  background: #f7faf8;
}

.sec-row-ic {
  display: block;
  width: 34rpx;
  height: 34rpx;
}

.sec-row-label {
  flex: 1;
  min-width: 0;
  color: #161d18;
  font-size: 28rpx;
  font-weight: 500;
  white-space: nowrap;
}

.sec-row-value {
  overflow: hidden;
  max-width: 46%;
  color: #7c8580;
  font-size: 24rpx;
  text-align: right;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sec-status {
  flex: none;
}

.sec-chevron {
  flex: none;
  color: #c6ccc9;
  font-size: 34rpx;
  font-weight: 300;
  line-height: 1;
}
</style>
