<template>
  <image v-if="url" :key="url" :src="url" @error="markFailed(url)" mode="aspectFill" class="thumb" />
  <view v-else class="thumb" :style="art"><image v-if="!art" :src="categoryArt(product && product.category?.name || '') || '/static/community-ui/bag.svg'" mode="aspectFit" style="width:58rpx;height:58rpx;vertical-align:middle;flex:none" /></view>
</template>
<script setup lang="ts">
import { computed } from 'vue'
import type { CartItem } from '@/api/cart'
import type { MallProduct } from '@/api/products'
import { demoArt } from '@/utils/mallArtwork'
import { categoryArt, useProductImages } from '@/utils/productImages'
const { sources, markFailed } = useProductImages()
const props = defineProps<{item: Pick<CartItem, 'product_name' | 'source'> & { store?: { id: string } | null; product_id?: string; image_url?: string | null }; catalog: MallProduct[]; area?: 'orders' | 'orderDetail'}>()
const product = computed(() => props.item.source !== 'store' && !props.item.store && props.catalog.find(p => p.id === props.item.product_id) || undefined)
const art = computed(() => product.value && demoArt(product.value, props.area))
// 订单项优先使用下单时冻结的封面，商品下架或删除后仍能展示交易时的图片。
const url = computed(() => sources(product.value || undefined, props.item.image_url)[0])
</script>
<style scoped>
.thumb{display:flex;align-items:center;justify-content:center;width:136rpx;height:134rpx;border-radius:22rpx;color:#009e52;background:#e1f8eb;flex:none;font-size:42rpx;font-weight:800}
</style>
