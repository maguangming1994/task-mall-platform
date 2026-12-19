<template>
  <view v-if="hall" class="stops">
    <view class="stop">本校取件</view>
    <view class="stop destination">接单后查看详细路线</view>
  </view>
  <view v-else class="stops">
    <view class="stop" :aria-label="'取件点 ' + order.pickup_site">{{ order.pickup_site }}</view>
    <view class="stop destination" :aria-label="'送达地址 ' + destination">{{ destination }}</view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { ExpressPickupOrder } from '@/api/express-pickup'

const props = defineProps<{ hall?: boolean; order: Partial<ExpressPickupOrder> }>()
const destination = computed(() => [props.order.campus_address_path || props.order.deliver_building, props.order.deliver_address].filter(Boolean).join(' '))
</script>

<style scoped>
.stops { flex:1; min-width:0; }
.stop { position:relative; padding:4rpx 0 6rpx 42rpx; color:#14211b; font-size:29rpx; line-height:1.5; font-weight:650; overflow-wrap:anywhere; }
.stop::before { content:''; position:absolute; top:16rpx; left:6rpx; width:15rpx; height:15rpx; border:5rpx solid #23b448; border-radius:50%; }
.stop:first-child::after { content:''; position:absolute; top:43rpx; bottom:-12rpx; left:17rpx; border-left:3rpx dashed #b5cec0; }
.destination::before { border-color:#ffa10d; }
</style>
