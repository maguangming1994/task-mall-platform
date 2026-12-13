<template>
  <view class="circle-tabbar">
    <view class="circle-tabbar-spacer" />
    <view class="circle-tabbar-bar">
      <view
        v-for="item in tabs"
        :key="item.key"
        :class="['circle-tab', { active: item.key === current }]"
        @click="open(item)"
      >
        <CircleIcon class="circle-tab-icon" :name="iconName(item.key)" />
        <text class="circle-tab-label">{{ item.label }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import CircleIcon from '@/components/circle/CircleIcon.vue'

import type { CircleIconName } from '@/constants/circleIcons'
import type { CircleTabKey } from '@/components/circle/types'

const props = defineProps<{ current: CircleTabKey }>()

const tabs: Array<{ key: CircleTabKey; label: string; route: string; icon: string }> = [
  { key: 'home', label: '圈首页', route: '/pages-circle/home/index', icon: 'home' },
  { key: 'posts', label: '动态', route: '/pages-circle/posts/index', icon: 'chat' },
  { key: 'tasks', label: '任务', route: '/pages-circle/tasks/index', icon: 'task' },
  { key: 'courses', label: '课程', route: '/pages-circle/courses/index', icon: 'book' },
  { key: 'mine', label: '我的', route: '/pages-circle/mine/index', icon: 'user' },
]

function iconName(key: CircleTabKey): CircleIconName {
  const tab = tabs.find((item) => item.key === key)
  return `${tab?.icon ?? 'home'}-${key === props.current ? 'active' : 'inactive'}` as CircleIconName
}

function open(item: { key: CircleTabKey; route: string }) {
  if (item.key === props.current) return
  uni.reLaunch({ url: item.route })
}
</script>

<style scoped>
.circle-tabbar-spacer { height: calc(140rpx + env(safe-area-inset-bottom)); }
.circle-tabbar-bar {
  position: fixed; z-index: var(--tm-z-bottom-nav, 950); right: 0; bottom: 0; left: 0;
  display: flex; height: calc(112rpx + env(safe-area-inset-bottom)); padding: 12rpx 16rpx calc(10rpx + env(safe-area-inset-bottom));
  border-top: 1rpx solid var(--tm-theme-line, #e7eee8); background: rgba(255, 255, 255, .97);
  box-sizing: border-box; backdrop-filter: blur(14px);
}
.circle-tab {
  display: flex; min-width: 0; flex: 1; align-items: center; flex-direction: column; gap: 4rpx;
  color: var(--tm-theme-ink-3, #8ca095); font-size: 20rpx; transition: color 160ms ease;
}
.circle-tab.active { color: var(--tm-theme-brand, #12a66a); font-weight: 700; }
.circle-tab-icon { width: 44rpx; height: 44rpx; }
.circle-tab-label { overflow: hidden; max-width: 100%; text-overflow: ellipsis; white-space: nowrap; }
@media screen and (min-width: 768px) {
  .circle-tabbar-bar { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); }
}
</style>
