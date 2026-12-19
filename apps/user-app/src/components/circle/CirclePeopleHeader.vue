<template>
  <view class="people">
    <view class="people-nav">
      <view class="campus" @click="campus">‹　校园版　›</view>
      <view class="bell" role="button" aria-label="圈子消息" @click="emit('messages')">
        <CircleIcon name="bell-ink" class="bell-icon" /><view v-if="unread" class="dot" />
      </view>
    </view>
    <view class="name">{{ store.circle?.name || '我的圈子' }}</view>
    <view class="roster" @click="members">
      <view v-for="(person,i) in preview.slice(0,6)" :key="person.user_id || i" class="face" :style="{backgroundPosition: (6.3 + i * 6.13) + '% 22.35%'}">
        <image v-if="person.avatar_url && !failed[i]" :src="person.avatar_url" mode="aspectFill" @error="failed[i] = true" />
      </view>
      <text>{{ store.circle?.member_count ?? preview.length }}位成员 ›</text>
    </view>
    <view class="section"><view v-if="back" class="previous" @click="emit('back')">‹</view>{{ title }}<slot /></view>
  </view>
</template>
<script setup lang="ts">
import { ref } from 'vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import { useCircleStore } from '@/stores/circle'
import type { CircleMemberBrief } from '@/api/circles'
defineProps<{ preview: CircleMemberBrief[]; title: string; unread?: boolean; back?: boolean }>()
const emit = defineEmits<{ messages: []; back: [] }>()
const store = useCircleStore()
const failed = ref<Record<number,boolean>>({})
function members() { uni.navigateTo({ url: '/pages-circle/members/index' }) }
function campus() {
  uni.showModal({ title:'返回校园版', content:'返回后将离开当前圈子入口，可随时再次进入。', success(res) {
    if (res.confirm) { store.clear(); uni.reLaunch({ url:'/pages/index/index' }) }
  } })
}
</script>
<style scoped>
.people {position:relative;padding:max(calc(24rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px)) 0 26rpx;color:#091734}
.people-nav,.roster,.section {display:flex;align-items:center}
.campus {padding:9rpx 18rpx;border-radius:40rpx;background:#ffffffec;font-size:23rpx;font-weight:700}
.bell {position:relative;margin-left:auto;display:flex;align-items:center;justify-content:center;width:54rpx;height:54rpx}
.name,.roster {padding-left:24rpx}
.bell-icon {width:44rpx;height:44rpx;display:block}
.dot {position:absolute;right:4rpx;top:4rpx;width:13rpx;height:13rpx;background:#ff4141;border-radius:50%}
.name {margin:58rpx 0 64rpx;font-size:49rpx;font-weight:850;letter-spacing:1rpx;max-width:82%;overflow-wrap:anywhere;line-height:1.24}
.roster {min-height:55rpx;font-size:23rpx;font-weight:650}
.face {height:52rpx;width:52rpx;background:url('/static/circle-ui/11/art-2.png') no-repeat;background-size:1422.22% 2844.44%;border-radius:50%;overflow:hidden;border:2rpx solid white}
.face + .face {margin-left:-12rpx}
.face image {width:100%;height:100%}
.roster text {margin-left:14rpx}
.section {margin-top:44rpx;font-size:43rpx;font-weight:850;line-height:1.3}
.previous {font-size:57rpx;font-weight:400;line-height:1;padding-right:22rpx}
</style>
