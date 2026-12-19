<template>
  <view class="circle-icon-host">
    <image class="circle-icon-image" :src="CIRCLE_ICON_PATHS[name]" mode="aspectFit" />
  </view>
</template>

<script setup lang="ts">
import { CIRCLE_ICON_PATHS, type CircleIconName } from '@/constants/circleIcons'

defineProps<{ name: CircleIconName }>()
</script>

<style scoped>
.circle-icon-host { display: block; flex: none; }
/* #ifdef MP-WEIXIN */
.circle-icon-host { width: 100%; height: 100%; }
/* #endif */
.circle-icon-image { display: block; width: 100%; height: 100%; }
</style>
