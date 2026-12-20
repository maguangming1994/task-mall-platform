<template>
  <view class="circle-page circle-theme">
    <view class="circle-top">
      <view class="circle-back" @click="backToCampus">
        <CircleIcon class="circle-back-icon" name="back-ink" />
        <text class="circle-back-text">校园版</text>
      </view>
      <text v-if="compact && title" class="circle-top-title">{{ title }}</text>
      <view class="circle-icon-btn" @click="openMessages">
        <CircleIcon class="circle-icon" name="bell-ink" />
      </view>
    </view>

    <view v-if="!compact" class="circle-hero">
      <view class="hero-deco hero-deco-a" />
      <view class="hero-deco hero-deco-b" />
      <view class="hero-row">
        <view class="hero-cover">
          <image v-if="circle?.cover_url" class="hero-cover-img" :src="circle.cover_url" mode="aspectFill" />
          <image v-else src="/static/icons/service-circle.svg" mode="aspectFit" style="width:60rpx;height:60rpx;vertical-align:middle;flex:none" />
        </view>
        <view class="hero-copy">
          <text class="hero-name">{{ circle?.name || '圈子' }}</text>
          <text class="hero-meta">{{ roleLabel }} · {{ circle?.member_count ?? 0 }} 位成员</text>
        </view>
        <view class="hero-role">{{ roleLabel }}</view>
      </view>
      <view class="hero-foot">
        <view class="hero-pill">
          <CircleIcon class="hero-pill-icon" name="fire-cream" />
          <text>校园圈子</text>
        </view>
        <text class="hero-category">{{ categoryLabel }} · {{ accessLabel }}</text>
      </view>
    </view>

    <view class="circle-body">
      <slot />
    </view>
    <CircleTabBar :current="current" />
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import type { CircleTabKey } from '@/components/circle/types'
import { useCircleStore } from '@/stores/circle'
import CircleIcon from '@/components/circle/CircleIcon.vue'

defineProps<{ current: CircleTabKey; compact?: boolean; title?: string }>()

const circleStore = useCircleStore()
const circle = computed(() => circleStore.circle)
const roleLabel = computed(() => circleStore.roleLabel || '圈成员')


const categoryLabels: Record<string, string> = {
  general: '综合',
  study: '学习',
  sports: '运动',
  music: '音乐',
  tech: '科技',
  life: '生活',
}
const categoryLabel = computed(() => categoryLabels[circle.value?.category ?? ''] ?? '综合')
const accessLabel = computed(() => (circle.value?.access_mode === 'code' ? '口令入圈' : circle.value?.access_mode === 'review' ? '审核入圈' : '开放加入'))

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function backToCampus() {
  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}
</script>

<style scoped>
.circle-page {
  min-height: 100vh;
  padding-bottom: 24rpx;
  background: var(--tm-theme-canvas);
  box-sizing: border-box;
}
.circle-top { display: flex; align-items: center; justify-content: space-between; padding: 20rpx 28rpx 0; }
.circle-back {
  display: inline-flex; height: 56rpx; padding: 0 22rpx; align-items: center; gap: 6rpx;
  border: 1rpx solid var(--tm-theme-line); border-radius: 999rpx; background: #fff;
}
.circle-top-title { flex: 1; color: var(--tm-theme-ink); font-size: 30rpx; font-weight: 800; text-align: center; }
.circle-back-icon { width: 24rpx; height: 24rpx; }
.circle-back-text { color: var(--tm-theme-ink-2); font-size: 22rpx; font-weight: 600; }
.circle-icon-btn {
  display: flex; width: 58rpx; height: 58rpx; align-items: center; justify-content: center;
  border: 1rpx solid var(--tm-theme-line); border-radius: 50%; background: #fff;
}
.circle-icon { width: 30rpx; height: 30rpx; }

.circle-hero {
  position: relative; overflow: hidden; margin: 18rpx 28rpx 0; padding: 28rpx 28rpx 22rpx;
  border-radius: 44rpx; background: linear-gradient(135deg, #0b7a4d 0%, #12a66a 56%, #57d097 100%);
  box-shadow: 0 26rpx 56rpx rgba(11, 122, 77, .24);
  color: #fff;
}
.hero-deco { position: absolute; border-radius: 50%; }
.hero-deco-a { top: -100rpx; right: -70rpx; width: 260rpx; height: 260rpx; background: rgba(255, 255, 255, .14); }
.hero-deco-b { right: 46rpx; bottom: -96rpx; width: 184rpx; height: 184rpx; background: rgba(255, 219, 77, .2); }
.hero-row { position: relative; z-index: 1; display: flex; align-items: center; gap: 20rpx; }
.hero-cover {
  display: flex; width: 96rpx; height: 96rpx; align-items: center; justify-content: center; flex: none;
  overflow: hidden; border: 1rpx solid rgba(255, 255, 255, .42); border-radius: 32rpx;
  background: rgba(255, 255, 255, .2);
}
.hero-cover-img { width: 100%; height: 100%; }
.hero-cover-text { font-size: 40rpx; font-weight: 800; }
.hero-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 6rpx; }
.hero-name { overflow: hidden; font-size: 34rpx; font-weight: 800; letter-spacing: -.01em; text-overflow: ellipsis; white-space: nowrap; }
.hero-meta { color: rgba(255, 255, 255, .82); font-size: 21rpx; }
.hero-role {
  display: inline-flex; height: 40rpx; padding: 0 18rpx; align-items: center; flex: none;
  border: 1rpx solid rgba(255, 255, 255, .32); border-radius: 999rpx;
  background: rgba(255, 255, 255, .18); font-size: 20rpx; font-weight: 700;
}
.hero-foot {
  position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between;
  margin-top: 22rpx; padding-top: 16rpx; border-top: 1rpx solid rgba(255, 255, 255, .18);
}
.hero-pill {
  display: inline-flex; height: 40rpx; padding: 0 16rpx; align-items: center; gap: 8rpx;
  border-radius: 999rpx; background: rgba(255, 219, 77, .24); color: #fff5c6;
  font-size: 20rpx; font-weight: 600;
}
.hero-pill-icon { width: 22rpx; height: 22rpx; }
.hero-category { color: rgba(255, 255, 255, .8); font-size: 20rpx; }
.circle-body { padding: 20rpx 28rpx 0; }
@media screen and (min-width: 768px) { .circle-page { width: 750rpx; margin: 0 auto; } }
</style>
