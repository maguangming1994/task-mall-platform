<template>
  <view class="page" :style="topSafeAreaStyle">
    <DecorationRenderer
      v-if="decoration.sections.length"
      :page="decoration"
      @navigate="onNavigate"
      @search="onSearch"
    />
    <view v-else class="deco-empty">
      <text class="deco-empty-title">发现</text>
      <text class="deco-empty-copy">页面内容正在装修中，请稍后再来。</text>
    </view>
    <AppTabBar current-target="discover" />
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import AppTabBar from '@/components/AppTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, fetchPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import { openDecorationLink } from '@/utils/decorationLink'

const topSafeAreaStyle = createTopSafeAreaStyle()
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())

async function loadDecoration() {
  try {
    decoration.value = (await fetchPageDecoration()).pages.discover
  } catch {
    decoration.value = emptyDecorationPage()
  }
}

onShow(() => { void loadDecoration() })
onPullDownRefresh(async () => {
  try { await loadDecoration() } finally { uni.stopPullDownRefresh() }
})

function onNavigate(link: string) { openDecorationLink(link) }
function onSearch() { uni.navigateTo({ url: '/pages/search/index' }) }
</script>

<style scoped>
.page { min-height: 100vh; padding-bottom: 140rpx; background: #eaf7ff; }
.deco-empty { display: flex; flex-direction: column; align-items: center; gap: 16rpx; padding: 200rpx 40rpx; }
.deco-empty-title { font-size: 40rpx; font-weight: 800; color: #1b3a6b; }
.deco-empty-copy { font-size: 26rpx; color: #8ca3bc; }
</style>
