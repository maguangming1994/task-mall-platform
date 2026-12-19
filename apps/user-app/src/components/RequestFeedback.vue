<template>
  <view class="feedback" role="status">
    <view v-if="loading" class="tm-skeleton feedback-skeleton" aria-label="加载中" />
    <template v-else>
      <text>{{ message }}</text>
      <button class="retry" @click="emit('retry')">{{ action }}</button>
    </template>
  </view>
</template>

<script setup lang="ts">
withDefaults(defineProps<{ message: string; loading?: boolean; action?: string }>(), { action: '重新加载' })
const emit = defineEmits<{ retry: [] }>()
</script>

<style scoped>
.feedback { margin: 24rpx 0; padding: 36rpx 24rpx; text-align: center; background: white; border-radius: 24rpx; font-size: 28rpx; color: #44504b; }
.feedback-skeleton { height: 132rpx; border-radius: 18rpx; }
.retry { margin: 24rpx auto 0; width: 240rpx; line-height: 76rpx; font-size: 27rpx; font-weight: 600; color: #087345; background: #e2f8ec; border-radius: 42rpx; }
.retry::after { border: 0; }
</style>
