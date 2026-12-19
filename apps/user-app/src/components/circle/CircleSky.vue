<template>
  <view class="sky-window" aria-hidden="true">
    <image class="sky-art" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
  </view>
</template>
<style scoped>
/* The source contains a sample status bar and asymmetric gutters. Clip only the artwork. */
.sky-window {
  position:absolute;top:0;right:0;left:0;height:calc(416rpx + env(safe-area-inset-top));
  overflow:hidden;pointer-events:none;z-index:-1;background:#b3daff;
  -webkit-mask-image:linear-gradient(#000 72%,transparent);
  mask-image:linear-gradient(#000 72%,transparent);
}
.sky-art {position:absolute;left:-6%;top:-20%;width:110%;height:121%}
</style>
