<template>
  <view class="pass-row">
    <image src="/static/circle-ui/01/key.png" mode="aspectFit" />
    <text class="pass-label">入圈口令</text>
    <text v-if="!compact" class="help" @click="explain">ⓘ</text>
    <text class="pass-code">{{ code || '未设置' }}</text>
    <button :disabled="!code && !editable" @click="emit(code ? 'copy' : 'edit')">{{ code ? '复制' : '设置' }}</button>
  </view>
</template>
<script setup lang="ts">
defineProps<{code?: string | null; compact?: boolean; editable?: boolean}>()
const emit = defineEmits(['copy','edit'])
function explain() { uni.showModal({title:'入圈口令',content:'将口令分享给好友，好友可在探索圈子页面查询并加入。有效期及使用次数由圈主设置。',showCancel:false}) }
</script>
<style scoped>
.pass-row {display:flex;align-items:center;gap:10rpx;color:#0c1c40}
.pass-row image {width:44rpx;height:44rpx;flex:none}
.pass-label {font-size:32rpx;font-weight:800;white-space:nowrap}
.help {font-size:30rpx;color:#7385ac}
.pass-code {margin-left:auto;min-width:0;overflow-wrap:anywhere;text-align:center;background:#edf2ff;box-shadow:inset 0 0 0 1rpx #c4d6ff;border-radius:36rpx;padding:10rpx 22rpx;font-size:27rpx;font-weight:600}
.pass-row button {flex:none;border-radius:38rpx;margin:0;background:#095aff;color:white;font-size:25rpx;line-height:56rpx;padding:0 24rpx}
.pass-row button[disabled] {opacity:.5}
</style>
