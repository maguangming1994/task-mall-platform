<template>
  <view class="zy-tabbar">
    <view class="zy-tabbar__inner">
      <view
        v-for="item in tabs"
        :key="item.key"
        class="zy-tab"
        :class="{ 'zy-tab--active': active === item.key }"
        @tap="go(item)"
      >
        <image class="zy-tab__icon" :src="item.icon" mode="aspectFit" />
        <text class="zy-tab__label">{{ item.label }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { trackAiLab } from '@/utils/aiLabTrack'

const props = defineProps<{ active: 'create' | 'works' | 'account' }>()

const tabs = [
  { key: 'create' as const, label: '创作', icon: '/pages-zaoying/assets/home.svg', url: '/pages-zaoying/create' },
  { key: 'works' as const, label: '作品', icon: '/pages-zaoying/assets/film.svg', url: '/pages-zaoying/works' },
  { key: 'account' as const, label: '我的', icon: '/pages-zaoying/assets/user.svg', url: '/pages-zaoying/account' },
]

const go = (item: typeof tabs[number]) => {
  if (item.key === props.active) return
  trackAiLab('entry_click', { entry: 'zaoying_tabbar', to: item.key })
  uni.redirectTo({ url: item.url })
}
</script>
