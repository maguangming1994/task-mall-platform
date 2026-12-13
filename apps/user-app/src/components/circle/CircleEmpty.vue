<template>
  <view class="circle-empty">
    <view class="empty-icon">
      <CircleIcon class="empty-glyph" :name="icon" />
    </view>
    <text class="empty-title">{{ title }}</text>
    <text v-if="note" class="empty-note">{{ note }}</text>
    <view v-if="action" class="empty-action" @click="emit('action')">{{ action }}</view>
  </view>
</template>

<script setup lang="ts">
import CircleIcon from '@/components/circle/CircleIcon.vue'
import type { CircleIconName } from '@/constants/circleIcons'

defineProps<{
  icon: CircleIconName
  title: string
  note?: string
  action?: string
}>()

const emit = defineEmits<{ action: [] }>()
</script>

<style scoped>
.circle-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 76rpx 40rpx 64rpx;
  border: 1rpx solid var(--tm-theme-line);
  border-radius: 36rpx;
  background: var(--tm-theme-surface);
  box-shadow: var(--tm-theme-shadow);
  text-align: center;
}
.empty-icon {
  display: flex;
  width: 104rpx;
  height: 104rpx;
  align-items: center;
  justify-content: center;
  border-radius: 34rpx;
  background: var(--tm-theme-brand-soft);
}
.empty-glyph {
  width: 52rpx;
  height: 52rpx;
}
.empty-title {
  margin-top: 26rpx;
  color: var(--tm-theme-ink);
  font-size: 28rpx;
  font-weight: 800;
}
.empty-note {
  max-width: 480rpx;
  margin-top: 12rpx;
  color: var(--tm-theme-ink-3);
  font-size: 22rpx;
  line-height: 1.65;
}
.empty-action {
  display: flex;
  height: 66rpx;
  margin-top: 30rpx;
  padding: 0 36rpx;
  align-items: center;
  justify-content: center;
  border-radius: 999rpx;
  background: linear-gradient(135deg, var(--tm-pine-500), var(--tm-pine-800));
  box-shadow: 0 12rpx 26rpx rgba(11, 122, 77, .24);
  color: #fff;
  font-size: 24rpx;
  font-weight: 700;
}
</style>
