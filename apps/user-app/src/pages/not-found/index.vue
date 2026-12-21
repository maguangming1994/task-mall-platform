<template>
  <view class="page">
    <view class="nf-art">?</view>
    <text class="nf-title">页面不存在</text>
    <text class="nf-copy">你打开的页面可能已下线或链接有误，可以去首页继续逛逛。</text>
    <button class="nf-primary" @click="goHome">返回首页</button>
    <button class="nf-ghost" @click="goBack">返回上一页</button>
  </view>
</template>

<script setup lang="ts">
function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else goHome()
}

function goHome() {
  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<style scoped>
.page {
  display: flex;
  min-height: 100vh;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 16rpx;
  padding: 0 72rpx;
  box-sizing: border-box;
  background: var(--tm-canvas, #faf7ef);
  text-align: center;
}

.nf-art {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 168rpx;
  height: 168rpx;
  border-radius: 50%;
  background: #fff;
  box-shadow: var(--tm-shadow-card, 0 14rpx 38rpx rgba(120, 90, 30, .08));
  color: #b9c2cf;
  font-size: 72rpx;
  font-weight: 800;
}

.nf-title {
  margin-top: 12rpx;
  color: var(--tm-ink-900, #10213a);
  font-size: 34rpx;
  font-weight: 800;
}

.nf-copy {
  color: var(--tm-ink-500, #748099);
  font-size: 26rpx;
  line-height: 1.6;
}

.nf-primary,
.nf-ghost {
  width: 100%;
  height: 88rpx;
  margin-top: 16rpx;
  border-radius: 18rpx;
  font-size: 30rpx;
  font-weight: 800;
  line-height: 88rpx;
}

.nf-primary {
  background: var(--tm-brand-600, #2f67df);
  color: #fff;
}

.nf-ghost {
  margin-top: 0;
  background: #fff;
  color: var(--tm-ink-700, #42526a);
}
</style>
