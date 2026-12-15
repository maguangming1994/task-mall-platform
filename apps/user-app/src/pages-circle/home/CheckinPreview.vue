<template>
  <view class="circle-theme pilot">
    <image class="pilot-sky" src="../static/pilot/sky.jpg" mode="scaleToFill" />
    <view class="pilot-nav">
      <view class="pilot-pill" @click="leave">‹　圈首页</view>
      <text class="note">交互预览 · 不上传、不发积分</text>
    </view>
    <text class="pilot-title">{{ circle.circle?.name || '我的圈子' }}</text>
    <view v-if="!done" class="sheet">
      <view class="intro">
        <image class="calendar" src="../static/pilot/icon5.png" />
        <view>学习打卡<text class="hint">记录今天的学习进度</text></view>
      </view>
      <text>今日学习内容</text>
      <textarea v-model="content" maxlength="300" placeholder="今天学了什么？写下收获和明天的计划…" />
      <view class="count">{{ content.length }}/300</view>
      <text>添加学习照片</text>
      <view class="photos">
        <view v-for="(url,i) in photos" :key="url" class="photo" @click="photos.splice(i,1)">
          <image :src="url" mode="aspectFill" /><text class="remove">×</text>
        </view>
        <view v-if="photos.length < 9" class="photo add" @click="pick">＋ 添加照片</view>
      </view>
      <view class="row">同步到圈动态<switch :checked="sync" color="#1965ff" @change="sync = $event.detail.value" /></view>
      <button :disabled="!content.trim()" @click="done = true">提交打卡（模拟）</button>
    </view>
    <view v-else class="sheet success">
      <image class="success-art" src="../static/pilot/icon5.png" />
      <view>打卡成功！</view>
      <text class="hint">仅预览成功状态，未提交材料或发布动态。</text>
      <button @click="done = false">返回编辑</button>
      <button class="secondary" @click="leave">返回首页</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useCircleStore } from '@/stores/circle'

const circle = useCircleStore()
circle.hydrate()
const content = ref('')
const photos = ref<string[]>([])
const sync = ref(false)
const done = ref(false)
function pick() {
  uni.chooseImage({
    count: 9 - photos.value.length,
    success(result) {
      photos.value = photos.value.concat(result.tempFilePaths).slice(0, 9)
    },
  })
}
function leave() {
  uni.reLaunch({ url: '/pages-circle/home/index' })
}
</script>

<style scoped>
@import "../pilot.css";
.note { font-size:20rpx; color:#163966 }
.sheet { margin-top:86rpx; padding:30rpx; background:#fff; box-shadow:var(--tm-theme-shadow); border-radius:28rpx; font-size:27rpx; font-weight:700 }
.intro,.row,.photos { display:flex; gap:16rpx; align-items:center }
.intro { padding-bottom:22rpx; margin-bottom:26rpx; border-bottom:1px solid #edf1fa; font-size:34rpx }
.calendar { width:120rpx; height:120rpx; border-radius:20rpx }
.hint,.count { display:block; margin-top:8rpx; font-size:23rpx; color:#647695; font-weight:400 }
textarea { margin-top:16rpx; background:#f6f8ff; border-radius:20rpx; height:195rpx; width:100%; box-sizing:border-box; padding:22rpx; font-size:26rpx; font-weight:400 }
.count { text-align:right; margin-bottom:22rpx }
.photos { margin:20rpx 0; flex-wrap:wrap }
.photo,.photo image { width:176rpx; height:176rpx; border-radius:18rpx; position:relative }
.add { text-align:center; line-height:176rpx; color:#426298; border:1px dashed #adc2ed; font-size:23rpx; background:#f5f8ff }
.remove { position:absolute; right:0; top:0; background:#163966; color:white; padding:4rpx 12rpx; border-radius:20rpx }
.row { justify-content:space-between; margin:32rpx 0 }
button { background:linear-gradient(150deg,#207bff,#164fea); color:white; font-size:29rpx; border-radius:24rpx; margin-top:22rpx; line-height:86rpx }
button[disabled],.secondary { background:#e2edff; color:#4165a8 }
.success { text-align:center; font-size:42rpx; padding:80rpx 32rpx }
.success-art { width:230rpx; height:230rpx; border-radius:45rpx; margin-bottom:32rpx }
</style>
