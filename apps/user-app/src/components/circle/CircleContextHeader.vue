<template>
  <view class="context-head">
    <text class="context-label">{{ label }}</text>
    <text class="context-name">{{ store.circle?.name || '我的圈子' }}</text>
    <view v-if="store.circle" class="context-meta">
      <image v-if="store.circle.cover_url" :src="store.circle.cover_url" mode="aspectFill" />
      <text>{{ store.roleLabel }}</text>
      <text v-if="store.circle.member_count != null"> · {{ store.circle.member_count }} 位成员</text>
    </view>
  </view>
</template>
<script setup lang="ts">
import { useCircleStore } from '@/stores/circle'
defineProps<{ label: string }>()
const store = useCircleStore()
store.hydrate()
</script>
<style scoped>
.context-head {padding:24rpx 22rpx 28rpx;min-height:218rpx;color:#0c1c3c}
.context-label {display:inline-block;border-radius:40rpx;background:#ffffffdc;padding:8rpx 20rpx;font-size:23rpx;font-weight:700}
.context-name {display:block;width:68%;margin:30rpx 0 16rpx;font-size:44rpx;line-height:1.25;font-weight:850;overflow-wrap:anywhere}
.context-meta {display:flex;align-items:center;font-size:23rpx}
.context-meta image {width:54rpx;height:54rpx;border-radius:16rpx;margin-right:12rpx}
</style>
