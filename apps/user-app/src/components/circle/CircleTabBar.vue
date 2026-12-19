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
        <image
          class="circle-tab-icon"
          mode="aspectFit"
          :src="failed[item.key] ? CIRCLE_ICON_PATHS[iconName(item.key)] : item.source"
          @error="failed[item.key] = true"
        />
        <text class="circle-tab-label">{{ item.label }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { reactive } from 'vue'

import { CIRCLE_ICON_PATHS, type CircleIconName } from '@/constants/circleIcons'
import type { CircleTabKey } from '@/components/circle/types'

const props = defineProps<{ current?: CircleTabKey; allowReselect?: boolean }>()

const failed = reactive<Partial<Record<CircleTabKey, boolean>>>({})

const tabs: Array<{ key: CircleTabKey; label: string; route: string; icon: string; source: string }> = [
  { key: 'home', label: '圈首页', route: '/pages-circle/home/index', icon: 'home', source: '/static/icons/circle-home.svg' },
  { key: 'posts', label: '动态', route: '/pages-circle/posts/index', icon: 'chat', source: '/static/circle-ui/02/q_chat.png' },
  { key: 'tasks', label: '任务', route: '/pages-circle/tasks/index', icon: 'task', source: '/static/circle-ui/02/q_task.png' },
  { key: 'courses', label: '课程', route: '/pages-circle/courses/index', icon: 'book', source: '/static/circle-ui/02/q_book.png' },
  { key: 'mine', label: '我的', route: '/pages-circle/mine/index', icon: 'user', source: '/static/icons/circle-me.svg' },
]

function iconName(key: CircleTabKey): CircleIconName {
  const tab = tabs.find((item) => item.key === key)
  return `${tab?.icon ?? 'home'}-${key === props.current ? 'active' : 'inactive'}` as CircleIconName
}

function open(item: { key: CircleTabKey; route: string }) {
  if (item.key === props.current && !props.allowReselect) return
  uni.reLaunch({ url: item.route })
}
</script>

<style scoped>
.circle-tabbar-spacer { height: calc(116rpx + env(safe-area-inset-bottom)); }
.circle-tabbar-bar {
  position: fixed; z-index: var(--tm-z-bottom-nav, 950); right: 0; bottom: 0; left: 0;
  display: flex; height: calc(108rpx + env(safe-area-inset-bottom)); padding: 8rpx 8rpx calc(6rpx + env(safe-area-inset-bottom));
  border-top: 1rpx solid #eef3fb; background: #fff;
  box-sizing: border-box; backdrop-filter: blur(14px);
}
.circle-tab {
  position: relative; display: flex; min-width: 0; flex: 1; align-items: center; flex-direction: column; justify-content: center; gap: 4rpx;
  color: #536078; font-size: 20rpx; transition: color 160ms ease;
}
.circle-tab.active { color: #0b5bff; font-weight: 700; }
.circle-tab-icon { display: block; width: 56rpx; height: 52rpx; flex: none; }
.circle-tab.active::after {
  content: ''; position: absolute; bottom: -4rpx; width: 28rpx; height: 5rpx;
  border-radius: 5rpx; background: #357aff;
}
.circle-tab-label { line-height: 1.2; overflow: hidden; max-width: 100%; text-overflow: ellipsis; white-space: nowrap; }
@media screen and (min-width: 768px) {
  .circle-tabbar-bar { right: auto; left: 50%; width: 750rpx; transform: translateX(-50%); }
}
</style>
