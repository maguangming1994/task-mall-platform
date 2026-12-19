<template>
  <view class="market-photo">
    <image v-if="url && !failed" :key="url" :src="url" mode="aspectFill" class="photo" @error="failed = true" />
    <view v-else-if="failed && url" class="hint" role="button" @click.stop="failed = false">
      <text>加载失败</text><text class="retry">点击重试</text>
    </view>
    <text v-else class="hint">暂无照片</text>
  </view>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { resolveApiAssetUrl } from '@/api/http'

const props = defineProps<{ src?: string | null }>()
const url = computed(() => resolveApiAssetUrl(props.src))
const failed = ref(false)
watch(url, () => { failed.value = false })
</script>

<style scoped>
.market-photo,.photo,.hint { width:100%; height:100%; display:block; border-radius:inherit; overflow:hidden; }
.hint { display:flex; flex-direction:column; align-items:center; justify-content:center; color:#58675e; font-size:22rpx; line-height:1.5; background:#eef4ef; }
.retry { color:#067944; font-weight:600; }
</style>
