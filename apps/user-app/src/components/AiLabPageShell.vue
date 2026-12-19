<template>
  <view class="ai-lab-shell">
    <image class="ai-lab-campus" src="/static/ai-lab/campus-header.jpg" mode="aspectFill" />
    <view class="ai-lab-header" :style="headerStyle">
      <view class="ai-lab-nav">
        <view class="ai-lab-back" aria-label="返回" @tap="goBack">
          <view class="ai-lab-back-arrow" />
        </view>
        <text class="ai-lab-nav-title">{{ title }}</text>
      </view>
    </view>
    <view class="ai-lab-body">
      <slot />
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import { headerBack } from '@/utils/headerBack'

defineProps<{ title: string }>()
const area = createTopSafeAreaStyle()
const headerStyle = { paddingTop: area['--tm-status-bar-height'] }
// #ifdef MP-WEIXIN
headerStyle.paddingTop = area['--tm-custom-header-top']
// #endif

function goBack() {
  headerBack('/pages/index/index')
}
</script>

<style scoped>
.ai-lab-shell {
  position: relative;
  min-height: 100vh;
  overflow: hidden;
  background: #f2f9f3;
  box-sizing: border-box;
}
.ai-lab-campus {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 246rpx;
}
.ai-lab-header {
  position: relative;
  z-index: 2;
  padding: 24rpx 0 90rpx;
}
.ai-lab-nav {
  position: relative;
  display: flex;
  height: 114rpx;
  align-items: center;
  justify-content: center;
}
.ai-lab-nav-title {
  color: #101b16;
  font-size: 38rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
}
.ai-lab-back {
  position: absolute;
  top: 0;
  left: 12rpx;
  display: flex;
  width: 72rpx;
  height: 114rpx;
  align-items: center;
  justify-content: center;
}
.ai-lab-back-arrow {
  width: 20rpx;
  height: 20rpx;
  border-bottom: 3rpx solid #17231c;
  border-left: 3rpx solid #17231c;
  transform: rotate(45deg);
}
.ai-lab-body {
  position: relative;
  z-index: 1;
  min-height: calc(100vh - 204rpx);
  padding: 24rpx 26rpx calc(42rpx + env(safe-area-inset-bottom));
  border-radius: 36rpx 36rpx 0 0;
  background:
    radial-gradient(ellipse at 92% 72%, rgba(135, 190, 139, .10), transparent 34%),
    radial-gradient(ellipse at 12% 92%, rgba(182, 219, 166, .12), transparent 38%),
    linear-gradient(180deg, #fbfefc 0%, #f5faf6 100%);
  box-sizing: border-box;
}
@media screen and (min-width: 768px) {
  .ai-lab-shell { width: 750rpx; margin: 0 auto; }
}
</style>
