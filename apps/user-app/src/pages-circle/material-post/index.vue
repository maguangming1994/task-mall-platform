<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="mp-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="back">
          <text>‹</text>
          <text>投喂资料</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="unread" class="cu-bell-dot" />
          </view>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
        <text class="cu-role">{{ circleStore.roleLabel }}</text>
        <view class="cu-members" @click="openMembers">
          <view class="cu-faces">
            <view v-for="(person,i) in preview" :key="person.user_id || i" class="cu-face">
              <CircleFace :src="person.avatar_url" :index="i" />
            </view>
          </view>
          <text class="cu-members-text">{{ circleStore.circle?.member_count ?? preview.length }} 位成员 ›</text>
        </view>
      </view>
      <view class="mp-card">
        <image class="mp-card-art" src="/static/circle-ui/06/books-stack-post.png" mode="aspectFit" />
        <text class="mp-card-title">投喂资料</text>
        <text class="mp-card-note">分享优质资料，助力大家上岸！</text>
      </view>

      <view class="mp-form">
        <view class="mp-field">
          <view class="mp-label">
            <text class="mp-req">*</text>
            <text>资料名称</text>
          </view>
          <input
            v-model="title"
            class="mp-input"
            type="text"
            :maxlength="60"
            placeholder="请输入资料名称（如：政治思维导图全科汇总）"
            placeholder-class="mp-ph"
          />
        </view>

        <view class="mp-field">
          <view class="mp-label">
            <text class="mp-req">*</text>
            <text>简介</text>
          </view>
          <view class="mp-textarea-wrap">
            <textarea
              v-model="description"
              class="mp-textarea"
              :maxlength="300"
              placeholder="请简要介绍资料内容、适用范围或亮点（10-300字）"
              placeholder-class="mp-ph"
            />
            <text class="mp-count">{{ description.length }} / 300</text>
          </view>
        </view>

        <view class="mp-field">
          <view class="mp-label">
            <text class="mp-req">*</text>
            <text>网盘链接</text>
          </view>
          <view class="mp-input-wrap">
            <CircleIcon class="mp-input-icon" name="link-muted" />
            <input
              v-model="shareUrl"
              class="mp-input mp-input-inner"
              type="text"
              placeholder="请输入网盘链接（如：https://pan.baidu.com/s/...）"
              placeholder-class="mp-ph"
            />
          </view>
        </view>

        <view class="mp-field">
          <view class="mp-label">
            <text>提取码</text>
          </view>
          <view class="mp-input-wrap">
            <CircleIcon class="mp-input-icon" name="lock-muted" />
            <input
              v-model="extractCode"
              class="mp-input mp-input-inner"
              type="text"
              :maxlength="12"
              placeholder="请输入提取码（如：abcd）"
              placeholder-class="mp-ph"
            />
          </view>
        </view>

        <view class="mp-tip">
          <text class="mp-tip-text">支持百度网盘、夸克网盘、阿里云盘等主流链接，提交后需审核通过才会在圈内展示。</text>
        </view>

        <view class="mp-agree" @click="agreed = !agreed">
          <view class="mp-check" :class="{ on: agreed }">
            <CircleIcon v-if="agreed" class="mp-check-icon" name="check-circle-brand" />
          </view>
          <text class="mp-agree-text">我已阅读并同意《资料共享规范》，保证分享内容可公开访问。</text>
        </view>

        <view class="mp-submit" :class="{ ready: canSubmit }" @click="submit">
          <CircleIcon class="mp-submit-icon" name="upload-cloud-white" />
          <text>{{ submitting ? '发布中…' : '发布资料' }}</text>
        </view>
      </view>
    </view>
    <CircleTabBar current="tasks" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { getCircleHome } from '@/api/circles'
import { submitMaterial } from '@/api/material'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const auth = useAuthStore()
const circleStore = useCircleStore()

const title = ref('')
const description = ref('')
const shareUrl = ref('')
const extractCode = ref('')
const agreed = ref(false)
const submitting = ref(false)
const unread = ref(false)
const preview = ref<import('@/api/circles').CircleMemberBrief[]>([])
function openMembers() { uni.navigateTo({ url: '/pages-circle/members/index' }) }

const canSubmit = computed(() => title.value.trim().length >= 2 && isNetdiskUrl(shareUrl.value.trim()) && agreed.value)

onShow(() => {
  if (!ensureCircleEntry()) return
  void loadUnread()
})

async function loadUnread() {
  const circle = circleStore.circle
  if (!circle) return
  try {
    const home = await getCircleHome(circle.id, auth.accessToken || null)
    preview.value = home.member_preview ?? []
    unread.value = Boolean(home.announcement_unread)
  } catch {
    unread.value = false
  }
}

function isNetdiskUrl(value: string) {
  return /^https?:\/\/(?:[a-z0-9-]+\.)*(?:pan\.baidu\.com|eyun\.baidu\.com|pan\.quark\.cn|aliyundrive\.com|alipan\.com|115\.com|cloud\.189\.cn|caiyun\.139\.com|pan\.xunlei\.com|123pan\.com)\//i.test(value)
}

async function submit() {
  if (submitting.value) return
  if (title.value.trim().length < 2) {
    uni.showToast({ title: '请填写资料名称（至少 2 个字）', icon: 'none' })
    return
  }
  if (!isNetdiskUrl(shareUrl.value.trim())) {
    uni.showToast({ title: '请填写受支持的网盘链接', icon: 'none' })
    return
  }
  if (!agreed.value) {
    uni.showToast({ title: '请先阅读并同意资料共享规范', icon: 'none' })
    return
  }
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }

  const code = extractCode.value.trim()
  const shareText = code
    ? `${shareUrl.value.trim()} 提取码：${code}`
    : shareUrl.value.trim()

  submitting.value = true
  try {
    const result = await submitMaterial(auth.accessToken, {
      share_text: shareText,
      title: title.value.trim(),
      description: description.value.trim() || undefined,
      agreement_accepted: true,
    })
    const note = (result.review_note || '').trim()
    if (note) {
      uni.showModal({
        title: '已提交',
        content: note,
        confirmText: '查看进度',
        cancelText: '返回列表',
        success(res) {
          if (res.confirm) {
            uni.redirectTo({ url: '/pages/material-post/index?tab=mine' })
            return
          }
          back()
        },
      })
    } else {
      uni.showToast({ title: '已提交，审核通过后展示', icon: 'none' })
      setTimeout(() => back(), 900)
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '发布失败，请重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function back() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages-circle/materials/index' })
}
</script>

<style scoped>
@import "../circle-ui.css";

.mp-body {
  position: relative;
  z-index: 1;
  padding: 0 24rpx 16rpx;
  box-sizing: border-box;
}
.mp-body .cu-nav { padding: 0; }

.mp-card {
  display: flex;
  margin-top: 20rpx;
  padding: 26rpx 24rpx;
  align-items: center;
  gap: 14rpx;
  border-radius: 30rpx;
  background: #fff;
  box-shadow: 0 12rpx 30rpx rgba(38, 78, 150, .09);
}
.mp-card-art { width: 116rpx; height: 90rpx; flex: none; }
.mp-card-title { color: #0d1b3e; font-size: 44rpx; font-weight: 800; letter-spacing: -1rpx; }
.mp-card-note { margin-left: auto; color: #7a89a3; font-size: 22rpx; text-align: right; }

.mp-form { display: flex; margin-top: 20rpx; flex-direction: column; gap: 18rpx; }
.mp-field { display: flex; flex-direction: column; gap: 12rpx; }
.mp-label { display: flex; align-items: center; gap: 4rpx; color: #16233b; font-size: 27rpx; font-weight: 700; }
.mp-req { color: #ff4d4f; font-size: 26rpx; }
.mp-input {
  height: 72rpx;
  padding: 0 22rpx;
  border-radius: 18rpx;
  background: #fff;
  color: #16233b;
  font-size: 25rpx;
  box-shadow: 0 6rpx 16rpx rgba(38, 78, 150, .05);
  box-sizing: border-box;
}
.mp-ph { color: #9aa9c0; font-size: 24rpx; }
.mp-input-wrap {
  display: flex;
  height: 72rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 10rpx;
  border-radius: 18rpx;
  background: #fff;
  box-shadow: 0 6rpx 16rpx rgba(38, 78, 150, .05);
}
.mp-input-icon { width: 30rpx; height: 30rpx; flex: none; }
.mp-input-inner { height: 72rpx; padding: 0; flex: 1; background: transparent; box-shadow: none; }

.mp-textarea-wrap {
  position: relative;
  padding: 18rpx 20rpx 34rpx;
  border-radius: 18rpx;
  background: #fff;
  box-shadow: 0 6rpx 16rpx rgba(38, 78, 150, .05);
}
.mp-textarea { width: 100%; height: 140rpx; color: #16233b; font-size: 25rpx; line-height: 1.6; }
.mp-count { position: absolute; right: 20rpx; bottom: 12rpx; color: #9aa9c0; font-size: 21rpx; }

.mp-tip { padding: 0 4rpx; }
.mp-tip-text { color: #8b99b0; font-size: 21rpx; line-height: 1.6; }

.mp-agree { display: flex; padding: 0 4rpx; align-items: flex-start; gap: 10rpx; }
.mp-check {
  display: flex;
  width: 32rpx;
  height: 32rpx;
  margin-top: 2rpx;
  align-items: center;
  justify-content: center;
  flex: none;
  border: 2rpx solid #c3d0e4;
  border-radius: 50%;
  box-sizing: border-box;
}
.mp-check.on { border-color: transparent; }
.mp-check-icon { width: 32rpx; height: 32rpx; }
.mp-agree-text { flex: 1; color: #6c7a95; font-size: 21rpx; line-height: 1.5; }

.mp-submit {
  display: flex;
  height: 88rpx;
  margin-top: 10rpx;
  align-items: center;
  justify-content: center;
  gap: 10rpx;
  border-radius: 999rpx;
  background: linear-gradient(135deg, #a7c8ff 0%, #86b0ff 100%);
  color: #fff;
  font-size: 30rpx;
  font-weight: 700;
}
.mp-submit.ready {
  background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 14rpx 30rpx rgba(11, 91, 255, .28);
}
.mp-submit-icon { width: 32rpx; height: 32rpx; }
</style>
