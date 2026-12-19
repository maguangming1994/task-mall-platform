<template>
  <view class="join-redirect">
    <view class="tm-skeleton redirect-skel" />
  </view>
</template>

<script setup lang="ts">
/**
 * 兼容页：旧版「口令入圈」独立页已并入「探索圈子」(/pages/circles/index)。
 * 这里只做参数转发，保证历史深链（口令 / 圈子通知）不失效。
 */
import { onLoad } from '@dcloudio/uni-app'
import { getCircle } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'

const auth = useAuthStore()
const circleStore = useCircleStore()

onLoad(async (query) => {
  const code = typeof query?.code === 'string' ? query.code.trim() : ''
  if (code) {
    uni.reLaunch({ url: `/pages/circles/index?code=${encodeURIComponent(code)}` })
    return
  }
  const circleId = typeof query?.circle === 'string' ? query.circle.trim() : ''
  if (circleId) {
    await enterCircle(circleId)
    return
  }
  uni.reLaunch({ url: '/pages/circles/index' })
})

async function enterCircle(circleId: string) {
  try {
    const circle = await getCircle(circleId, auth.accessToken || null)
    if (!circle.joined_by_me) {
      uni.reLaunch({ url: `/pages/circles-detail/index?id=${encodeURIComponent(circleId)}` })
      return
    }
    circleStore.enter({
      id: circle.id,
      name: circle.name,
      cover_url: circle.cover_url,
      category: circle.category,
      access_mode: circle.access_mode,
      role: circle.my_role ?? 'member',
      member_count: circle.member_count,
    })
    uni.reLaunch({ url: '/pages-circle/home/index' })
  } catch {
    uni.reLaunch({ url: `/pages/circles-detail/index?id=${encodeURIComponent(circleId)}` })
  }
}
</script>

<style scoped>
.join-redirect { min-height: 100vh; padding: 120rpx 40rpx; background: #eff4fd; box-sizing: border-box; }
.redirect-skel { height: 320rpx; border-radius: 32rpx; }
</style>
