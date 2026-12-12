<template>
  <view class="zy-header" :style="{ paddingTop: `${statusBarHeight}px` }">
    <view class="zy-header__bar">
      <text class="zy-header__title">{{ title }}</text>
      <!-- 微信小程序保留原生胶囊区域，不自绘胶囊避免遮挡 -->
      <view v-if="isWechat" class="zy-header__wechat-spacer" :style="{ width: `${capsuleWidth}px` }" />
      <view v-else class="zy-header__capsule" aria-hidden="true">
        <view class="zy-header__capsule-btn"><text class="zy-capsule-glyph">•••</text></view>
        <view class="zy-header__capsule-divider" />
        <view class="zy-header__capsule-btn"><text class="zy-capsule-glyph">⊙</text></view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'

defineProps<{ title: string }>()

const statusBarHeight = ref(20)
const isWechat = ref(false)
const capsuleWidth = ref(96)

try {
  const sys = uni.getSystemInfoSync()
  statusBarHeight.value = sys.statusBarHeight || 20
} catch {
  /* ignore */
}

// #ifdef MP-WEIXIN
isWechat.value = true
try {
  const menu = uni.getMenuButtonBoundingClientRect()
  const sys = uni.getSystemInfoSync()
  if (menu && sys.windowWidth) capsuleWidth.value = sys.windowWidth - menu.left + 16
} catch {
  /* ignore */
}
// #endif
</script>

<style lang="scss" scoped>
.zy-capsule-glyph {
  font-size: 30rpx;
  line-height: 1;
  color: #20241D;
}
</style>
