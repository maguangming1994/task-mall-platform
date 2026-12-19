<script setup lang="ts">
import TalentArt from './TalentArt.vue'
defineProps<{ title: string; status?: string; variant?: string }>()
</script>

<template>
  <view class="talent-banner" :class="variant ? 'banner-' + variant : ''" >
    <view class="talent-campus"><TalentArt name="campus" /></view>
    <view class="talent-sky" />
    <view class="talent-heading">
      <view v-if="variant !== 'task'">校园创作者中心</view>
      <view class="talent-title">{{ title }}<text v-if="status" :class="{ 'talent-active': status === '已入驻' }">{{ status }}</text></view>
    </view>
  </view>
</template>

<style scoped>
.talent-banner { position: relative; height: 294rpx; margin: 0 -18rpx; }
.talent-campus { width: 100%; height: 100%; }
.talent-sky { position: absolute; top: 0; left: 0; width: 395rpx; height: 100%; background: linear-gradient(#a0d3ff,#e0eeff); -webkit-mask-image: linear-gradient(to right, black 89%, transparent); mask-image: linear-gradient(to right, black 89%, transparent); }
.talent-heading { position: absolute; left: 44rpx; top: 94rpx; color: #09132d; white-space: nowrap; line-height: 1.28; font-size: 34rpx; font-weight: 700; }
.talent-title { display: flex; align-items: center; font-size: 65rpx; margin-top: 10rpx; font-weight: 800; }
.talent-title text { font-size: 23rpx; margin-left: 12rpx; padding: 6rpx 14rpx; border-radius: 40rpx; color: white; background: #657897; }
.talent-title .talent-active { background: #1769fa; }

.talent-banner.banner-apply { height: 260rpx; }
.banner-apply .talent-heading { left: 34rpx; font-size: 31rpx; top: 92rpx; }
.banner-apply .talent-title { font-size: 56rpx; margin-top: 20rpx; }
.talent-banner.banner-account { height: 334rpx; }
.banner-account .talent-heading { left: 38rpx; top: 174rpx; font-size: 47rpx; font-weight: 800; }
.banner-account .talent-title { font-size: 33rpx; font-weight: 600; }
.talent-banner.banner-progress { height: 366rpx; }
.banner-progress .talent-heading { top: 206rpx; left: 32rpx; font-size: 50rpx; }
.banner-progress .talent-title { display: none; }
.banner-task .talent-heading { top: 174rpx; left: 36rpx; }
.banner-task .talent-title { font-size: 58rpx; }

</style>
