<template>
  <view class="circle-skeleton">
    <view
      v-for="index in rows"
      :key="index"
      class="tm-skeleton skel-card"
      :style="{ height: `${height}rpx` }"
    />
  </view>
</template>

<script setup lang="ts">
withDefaults(defineProps<{ rows?: number; height?: number }>(), {
  rows: 3,
  height: 180,
})
</script>

<style scoped>
.circle-skeleton {
  display: flex;
  flex-direction: column;
  gap: 18rpx;
}
.skel-card {
  border-radius: 32rpx;
  background: var(--tm-theme-soft);
}
</style>
