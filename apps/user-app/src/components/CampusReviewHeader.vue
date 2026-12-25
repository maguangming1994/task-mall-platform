<template>
  <view class="campus-header" :style="{ paddingTop: inset + 'px' }">
    <view class="bar">
      <view class="back" role="button" aria-label="返回" @click="back"><view class="arrow" /></view>
      {{ title }}
    </view>
  </view>
</template>
<script setup lang="ts">
const props = defineProps<{ title: string; fallback: string }>()
const inset = uni.getSystemInfoSync().statusBarHeight || 0
function back() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: props.fallback })
}
</script>
<style scoped>
.campus-header{padding-bottom:32rpx}
.bar{position:relative;display:flex;align-items:center;justify-content:center;height:104rpx;font-size:36rpx;font-weight:700;color:#111}
.back{position:absolute;left:24rpx;display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;background:#ffffffdb;border-radius:50%}
.arrow{width:14rpx;height:14rpx;transform:rotate(45deg);border:solid #15231b;border-width:0 0 3rpx 3rpx;margin-left:6rpx}
</style>
