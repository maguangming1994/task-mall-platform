<template>
  <view class="waiting" role="status" aria-live="polite">
    <view class="spinner" />
    <text class="loading-title">加载中…</text>
    <text class="caption">正在获取售后信息，请稍候</text>
    <view v-for="i in 3" :key="i" class="placeholder">
      <view class="square tm-skeleton" />
      <view class="lines">
        <view class="tm-skeleton" />
        <view class="tm-skeleton medium" />
        <view class="tm-skeleton short" />
      </view>
    </view>
  </view>
</template>
<style scoped>
.waiting{position:relative;text-align:center;border-radius:44rpx 44rpx 0 0;background:linear-gradient(#fffcf9,#f7fcfa);margin:0 -20rpx -200rpx;padding:88rpx 28rpx calc(88rpx + env(safe-area-inset-bottom))}
.spinner{width:75rpx;height:75rpx;margin:0 auto 18rpx;border-radius:50%;border:10rpx dotted #b7f4df;border-top-color:#00c775;border-right-color:#32d699;animation:rotate 1.1s linear infinite}
@keyframes rotate{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.spinner{animation:none}}
.loading-title,.caption{display:block}
.loading-title{font-size:41rpx;font-weight:850}
.caption{margin:18rpx 0 60rpx;color:#565e64;font-size:28rpx}
.placeholder{display:flex;align-items:center;gap:30rpx;padding:30rpx;margin:0 0 28rpx;border-radius:36rpx;background:#fff;box-shadow:0 10rpx 30rpx #4540250e}
.square{width:166rpx;height:166rpx;border-radius:26rpx}
.lines{flex:1}
.lines view{height:28rpx;margin:20rpx 0;border-radius:20rpx}
.medium{width:72%}
.short{width:47%}
</style>
