<template>
  <view v-if="status" class="reward-mask" @touchmove.stop.prevent @click.self="$emit('close')">
    <view class="reward-box" role="dialog" aria-label="每日签到成功">
      <image src="/static/campus-v2/coins.jpg" mode="aspectFit" class="reward-art" />
      <view role="button" aria-label="关闭" class="reward-close" @click="$emit('close')">×</view>
      <view class="reward-ribbon">每日签到成功！</view>
      <view class="reward-value"><view class="sprig" />+{{ status.today_reward_points }} 积分<view class="sprig right" /></view>
      <view class="streak">已连续签到 <text class="days">{{ status.current_streak }}</text> 天</view>
      <button class="reward-ok" @click="$emit('close')">开心收下</button>
    </view>
  </view>
</template>
<script setup lang="ts">
import type { DailyCheckInStatus } from '@/api/growth'
defineProps<{ status: DailyCheckInStatus | null }>()
defineEmits(['close'])
</script>
<style scoped>
.reward-mask{position:fixed;inset:0;z-index:9999;background:#10222180;display:flex;align-items:center;justify-content:center}
.reward-box{position:relative;width:570rpx;text-align:center;color:#526a59;background:linear-gradient(#cffbe4,#fff 53%,#fffcf1);border:3rpx solid white;border-radius:60rpx;overflow:hidden;font-size:30rpx}
.reward-art{display:block;width:100%;height:208rpx}
.reward-close{position:absolute;top:18rpx;right:22rpx;width:46rpx;height:46rpx;line-height:42rpx;border-radius:50%;color:white;background:#38675891;border:3rpx solid white;font-size:38rpx}
.reward-ribbon,.reward-ok{background:linear-gradient(#0bce7c,#00a952);color:white;font-weight:800;box-shadow:0 8rpx 20rpx #00ad5133}
.reward-ribbon{position:relative;width:70%;margin:-22rpx auto 26rpx;border-radius:22rpx;padding:10rpx 0;font-size:38rpx;transform:rotate(-2deg)}
.reward-value{color:#00ad50;font-size:64rpx;font-weight:900;margin-bottom:20rpx}
.reward-ok{margin:38rpx auto 46rpx;width:78%;border-radius:60rpx;font-size:36rpx}
.reward-box{max-width:88vw;max-height:92vh;overflow-y:auto;box-shadow:0 24rpx 80rpx #092e2240}
.streak{font-size:29rpx;line-height:1.5}
.days{font-weight:800;color:#008748}
.reward-close::after{content:"";position:absolute;inset:-18rpx}
.reward-value{line-height:1.2;overflow-wrap:anywhere}
.reward-ok::after{border:0}
.reward-value{display:flex;align-items:center;justify-content:center;gap:32rpx}
.sprig{width:12rpx;height:23rpx;flex:none;border-radius:100% 0;background:#75ca32;transform:rotate(-58deg);box-shadow:24rpx -20rpx #a2dc48,-24rpx 19rpx #96d945}
.sprig.right{transform:scaleX(-1) rotate(-58deg)}
.reward-ribbon:before,.reward-ribbon:after{content:"";position:absolute;top:12rpx;width:44rpx;height:80%;background:#00b45d;clip-path:polygon(0 0,100% 0,100% 100%,0 100%,35% 50%)}
.reward-ribbon:before{left:-36rpx}.reward-ribbon:after{right:-36rpx;transform:scaleX(-1)}
</style>
