<template>
  <view class="portrait" :style="{ backgroundPosition: (6.3 + variant * 6.13) + '% 22.35%' }">
    <image v-if="src && failed !== src" :src="src" mode="aspectFill" @error="failed = src" />
  </view>
</template>
<script setup lang="ts">
import { computed, ref } from 'vue'
const props = defineProps<{ src?: string | null; seed?: string | null; index?: number }>()
const failed = ref('')
const variant = computed(() => props.index != null ? props.index % 6 :
  Array.from(props.seed || '').reduce((sum, char) => sum + char.charCodeAt(0), 0) % 6)
</script>
<style scoped>
.portrait {display:block;width:100%;height:100%;border-radius:50%;overflow:hidden;flex:none;background:url('/static/circle-ui/11/art-2.png') no-repeat;background-size:1422.22% 2844.44%}
.portrait image {display:block;width:100%;height:100%}
</style>
