<template>
  <view class="decoration-page">
    <DecorationRenderer v-if="page.sections.length" :page="page" />
    <view v-else class="empty">
      <text class="empty-title">{{ errorText || '页面加载中…' }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { ref } from 'vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, loadDecorationScheme, type DecorationPageConfig } from '@/api/decoration'

const page = ref<DecorationPageConfig>(emptyDecorationPage())
const errorText = ref('')

onLoad(async (query) => {
  const id = typeof query?.id === 'string' ? query.id : ''
  if (!id) {
    errorText.value = '页面不存在'
    return
  }
  try {
    page.value = await loadDecorationScheme(id)
    if (page.value.sections.length === 0) {
      errorText.value = '页面暂无内容'
    }
  } catch {
    errorText.value = '页面加载失败，请稍后重试'
  }
})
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
