<template>
  <view :style="navAreaStyle" class="invite circle-theme">
    <CircleSky />
    <view class="back" @click="back">‹　邀请入圈</view>
    <view class="name">{{ panel?.circle.name || circle.circle?.name }}</view>
    <view class="desc">{{ panel?.circle.description || '欢迎加入，一起学习，共同成长。' }}</view>
    <CircleInvitePoster v-if="panel?.code.join_code" :name="panel.circle.name"
      :description="panel.circle.description || ''" :code="panel.code.join_code" />
    <view v-else class="state" @click="load">{{ status }}</view>
    <CircleTabBar current="mine" />
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CircleSky from '@/components/circle/CircleSky.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleInvitePoster from '@/components/circle/CircleInvitePoster.vue'
import { useCircleStore } from '@/stores/circle'
import { useAuthStore } from '@/stores/auth'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { getCircleManage, type CircleManageResult } from '@/api/circles'

const circle = useCircleStore()
const auth = useAuthStore()
const panel = ref<CircleManageResult>()
const status = ref('正在加载…')
function back() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.redirectTo({ url: '/pages-circle/mine/index' })
}
let busy = false
async function load() {
  if (busy || !ensureCircleEntry() || !circle.circle) return
  busy = true
  status.value = '正在加载…'
  try {
    panel.value = await getCircleManage(circle.circle.id, { member_page_size: 1 }, auth.accessToken || null)
    status.value = '请返回圈子设置配置入圈口令'
  } catch {
    panel.value = undefined
    status.value = '加载失败，点击重试'
  } finally {
    busy = false
  }
}
onShow(load)
</script>

<style scoped>
.invite {position:relative;isolation:isolate;box-sizing:border-box;min-height:100vh;padding:max(calc(30rpx + var(--status-bar-height, 0px)), var(--tm-custom-header-top, 0px)) 38rpx calc(154rpx + env(safe-area-inset-bottom));background:#eff5ff;color:#07183c}
.back {display:inline-flex;background:#ffffffcf;border-radius:50rpx;padding:10rpx 23rpx;font-size:25rpx;font-weight:700}
.name {font-size:44rpx;font-weight:900;margin:24rpx 8rpx 8rpx;overflow-wrap:anywhere}
.desc {font-size:23rpx;line-height:1.5;margin:0 8rpx 43rpx;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.state {text-align:center;padding:100rpx 0}
</style>
