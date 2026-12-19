<template>
  <view class="mine-head" :class="{ compact }">
    <image class="mine-head-sky" src="/static/circle-pilot/sky.jpg" mode="aspectFill" />
    <view class="mine-head-bar">
      <view v-if="back" class="mine-head-back" role="button" aria-label="返回" @click="goBack">‹</view>
      <text class="mine-head-title">{{ title }}</text>
      <view class="mine-head-right" :style="rightStyle">
        <slot name="right" />
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'

const { title, back, compact, fallback } = withDefaults(defineProps<{ title: string; back?: boolean; compact?: boolean; fallback?: string }>(), {
  back: true,
  compact: false,
})
const rightStyle = ref<Record<string, string>>({})

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: fallback || '/pages/account/index' })
}

onMounted(() => {
  // #ifdef MP-WEIXIN
  try {
    const menu = uni.getMenuButtonBoundingClientRect()
    const info = uni.getWindowInfo?.() || uni.getSystemInfoSync()
    rightStyle.value = {
      right: `${info.windowWidth - menu.left + 8}px`,
      top: `${menu.top}px`,
      height: `${menu.height}px`,
    }
  } catch (error) {
    console.warn('[mine-head] 胶囊信息获取失败', error)
  }
  // #endif
})
</script>

<style scoped>
.mine-head {
  position: relative;
  height: 300rpx;
  padding-top: calc(var(--status-bar-height) + 12rpx);
  overflow: hidden;
}

.mine-head.compact {
  height: 260rpx;
}

.mine-head-sky {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
}

.mine-head-bar {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 80rpx;
  padding: 0 24rpx;
}

.mine-head-back {
  position: absolute;
  top: 0;
  left: 4rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 72rpx;
  height: 80rpx;
  color: #13251a;
  font-size: 46rpx;
  font-weight: 300;
  line-height: 1;
}

.mine-head-title {
  color: #13251a;
  font-size: 34rpx;
  font-weight: 800;
  letter-spacing: 1rpx;
}

.mine-head-right {
  position: absolute;
  right: 24rpx;
  display: flex;
  align-items: center;
  gap: 12rpx;
}

/* #ifndef MP-WEIXIN */
.mine-head-right {
  top: 50%;
  transform: translateY(-50%);
}
/* #endif */
</style>
