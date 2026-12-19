<template>
  <view class="community-video" @click.stop>
    <video v-if="!failed" :key="src" class="player" :src="src" object-fit="contain" :show-center-play-btn="true" controls @error="failed = true" />
    <view v-else class="video-error">
      <view class="video-symbol" aria-hidden="true" />
      <text>视频暂时无法播放</text>
      <button @click="failed = false">重新加载</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
const props = defineProps<{ src: string }>()
const failed = ref(false)
watch(() => props.src, () => { failed.value = false })
</script>

<style scoped>
.community-video .player,.video-error{display:flex;width:100%;height:100%;border-radius:inherit}
.community-video{overflow:hidden;background:#101b16}
.video-symbol{display:flex;align-items:center;justify-content:center;width:66rpx;height:66rpx;border-radius:50%;background:#d2eddf}
.video-symbol::after{content:"";margin-left:5rpx;border:14rpx solid transparent;border-left:22rpx solid #31845a;border-right:0}
.video-error{align-items:center;justify-content:center;flex-direction:column;gap:14rpx;background:linear-gradient(135deg,#e6f6eb,#f4f9f8);color:#41604e;font-size:26rpx}
.video-error button{margin:0;padding:0 30rpx;line-height:60rpx;border-radius:32rpx;background:#008549;color:white;font-size:25rpx}
.video-error button::after{border:0}
</style>
