<template>
  <view class="trade-head" :style="safeArea" :class="{tall: subtitle, centered, address}">
    <button aria-label="返回" @click="back">‹</button>
    <text>{{ title }}</text><text v-if="subtitle" class="count">{{ subtitle }}</text>
  </view>
</template>
<script setup lang="ts">
import { headerBack } from '@/utils/headerBack'
import { createTopSafeAreaStyle } from '@/utils/safeArea'

const safeArea = createTopSafeAreaStyle()
defineProps<{title:string;subtitle?:string;centered?:boolean;address?:boolean}>()
function back() {
  headerBack('/pages/products/index')
}
</script>
<style scoped>
.trade-head{--trade-inset:max(var(--tm-status-bar-height),calc(var(--tm-custom-header-top) - 84rpx));position:relative;isolation:isolate;padding:calc(112rpx + var(--trade-inset)) 0 0 52rpx;height:calc(245rpx + var(--trade-inset));box-sizing:border-box;color:#101923;font-size:51rpx;line-height:1.35;font-weight:850}
.tall{height:calc(286rpx + var(--trade-inset))}
.trade-head::before,.trade-head::after{content:'';position:absolute;inset:0 0 auto;height:316rpx;z-index:-1;pointer-events:none}
.trade-head::before{background:linear-gradient(#9ee8e8,#e6faf3 62%,#f2fcf5)}
.trade-head::after{background:url('/static/mall-v2/03.png') 100% 0 /302% 477% no-repeat;mask-image:linear-gradient(black 78%,transparent),radial-gradient(ellipse 10% 14% at 14% 13%,transparent 55%,black 85%),radial-gradient(ellipse 17% 14% at 86% 13%,transparent 56%,black 85%),radial-gradient(ellipse 25% 22% at 21% 48%,transparent 66%,black 96%);mask-composite:intersect}
.trade-head button{position:absolute;left:26rpx;top:calc(36rpx + var(--trade-inset));background:#ffffffad;border-radius:50%;line-height:56rpx;width:56rpx;height:56rpx;font-size:48rpx;padding:0}
button::after{border:none}
.count{display:block;font-size:32rpx;font-weight:450;margin-top:6rpx}
.trade-head.centered{padding:calc(84rpx + var(--trade-inset)) 0 0;text-align:center;font-size:46rpx;height:calc(226rpx + var(--trade-inset))}
.trade-head.address{height:calc(312rpx + var(--trade-inset));padding-top:calc(88rpx + var(--trade-inset));font-size:42rpx}
.trade-head.address::before{height:100%;background:linear-gradient(120deg,#d7fcec,#b4f1ef)}
.trade-head.address::after{top:auto;bottom:0;height:146rpx;background:url('/static/mall-v2/address-sky.jpg') center bottom/100% 100% no-repeat;mask-image:linear-gradient(transparent,black 24%)}
.trade-head.address button{top:calc(80rpx + var(--trade-inset));background:transparent}
.trade-head button{color:#101923}
</style>