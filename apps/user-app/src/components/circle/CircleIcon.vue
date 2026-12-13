<template>
  <image class="circle-icon" :src="CIRCLE_ICON_PATHS[name]" mode="aspectFit" />
</template>

<script setup lang="ts">
import { CIRCLE_ICON_PATHS, type CircleIconName } from '@/constants/circleIcons'

defineProps<{ name: CircleIconName }>()
</script>

<style scoped>
/* 尺寸由使用处的 class 控制，组件只负责图标来源与渲染模式 */
.circle-icon { display: block; flex: none; }
</style>
