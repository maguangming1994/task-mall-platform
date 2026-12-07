<template>
  <view class="decoration-page">
    <DecorationRenderer v-if="hasContent" :page="page" @navigate="handleDecorationLink" />
    <view v-else class="empty">
      <text class="empty-title">{{ errorText || '页面加载中…' }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, loadDecorationScheme, type DecorationPageConfig } from '@/api/decoration'
import { openPrimaryNavigation } from '@/api/navigation'
import { visibleDecorationSections } from '@/utils/decorationVisibility'

const page = ref<DecorationPageConfig>(emptyDecorationPage())
const errorText = ref('')
const hasContent = computed(() => visibleDecorationSections(page.value.sections).length > 0)

onLoad(async (query) => {
  const id = typeof query?.id === 'string' ? query.id : ''
  if (!id) {
    errorText.value = '页面不存在'
    return
  }
  try {
    page.value = await loadDecorationScheme(id)
    if (!hasContent.value) {
      errorText.value = '页面暂无内容'
    }
  } catch {
    errorText.value = '页面加载失败，请稍后重试'
  }
})

// 与首页一致：装修渲染器只负责小程序/自定义页/网页三类跳转，其余站内链接由页面处理。
function handleDecorationLink(link: string) {
  if (link.startsWith('tasks:')) {
    const categoryValue = link.slice('tasks:'.length)
    if (categoryValue) uni.setStorageSync('task_mall_hall_category', categoryValue)
    return openPrimaryNavigation('tasks')
  }
  if (link === 'tasks') return openPrimaryNavigation('tasks')
  if (link === 'products') return openPrimaryNavigation('products')
  if (link === 'community') return openPrimaryNavigation('community')
  if (link === 'orders') return uni.navigateTo({ url: '/pages/orders/index' })
  if (link === 'assets') return uni.navigateTo({ url: '/pages/assets/index' })
  if (link === 'notifications') return uni.navigateTo({ url: '/pages/notifications/index' })
  if (link === 'second_hand' || link === 'secondhand') return uni.navigateTo({ url: '/pages/second-hand/index' })
  if (link === 'material') return uni.navigateTo({ url: '/pages/material/index' })
  if (link === 'express_pickup') return uni.navigateTo({ url: '/pages-express/index' })
  if (link === 'referrals') return uni.navigateTo({ url: '/pages/referrals/index' })
  if (link === 'identity') return uni.navigateTo({ url: '/pages/identity-verification/index' })
  if (link === 'address') return uni.navigateTo({ url: '/pages/addresses/index' })
  if (link === 'invite') return uni.navigateTo({ url: '/pages/distribution/invite' })
  if (link === 'mall') return openPrimaryNavigation('products')
  if (link === 'push') return uni.navigateTo({ url: '/pages/push-center/index' })
}
</script>

<style scoped>
.decoration-page {
  min-height: 100vh;
  background: #f5f6f8;
}

.empty {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 60vh;
}

.empty-title {
  color: #8a94a6;
  font-size: 28rpx;
}
</style>
