<template>
  <view class="task-header" :style="safeArea" :class="{ compact, warm }">
    <button aria-label="返回" @click="back">‹</button>
    <text>{{ title }}</text>
  </view>
</template>
<script setup lang="ts">
import { headerBack } from '@/utils/headerBack'
import { createTopSafeAreaStyle } from '@/utils/safeArea'

const safeArea = createTopSafeAreaStyle()
const props = defineProps<{ title: string; compact?: boolean; warm?: boolean; fallback?: string }>()
function back() {
  headerBack(props.fallback || '/pages/tasks/index')
}
</script>
<style scoped>
.task-header{position:relative;--header-top:max(calc(68rpx + var(--tm-status-bar-height)),var(--tm-custom-header-top));text-align:center;padding-top:var(--header-top);height:calc(172rpx + var(--header-top));box-sizing:border-box;font-size:38rpx;line-height:70rpx;font-weight:850;color:#101c1d;background:linear-gradient(#bcecff,#eefaf7 62%,transparent),url('/static/task-v2/sky.jpg') center bottom/100% 106rpx no-repeat}
.task-header.compact{height:calc(92rpx + var(--header-top));background:linear-gradient(#b9eaff,#e6f8ff 38%,#ffffff90),url('/static/task-v2/hall.jpg') center bottom/100% 72rpx no-repeat}
.task-header.warm{background:linear-gradient(#a7e6ff,#e0f6ff);height:calc(73rpx + var(--header-top))}
button{position:absolute;left:30rpx;top:var(--header-top);width:68rpx;height:68rpx;line-height:60rpx;border-radius:50%;padding:0;font-size:54rpx;color:#0c2020;background:#ffffffce}
.task-header > text{display:block;margin:0 110rpx;white-space:nowrap;text-overflow:ellipsis;overflow:hidden}
button::after{border:0}
</style>
