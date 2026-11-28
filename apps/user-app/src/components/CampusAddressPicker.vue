<template>
  <view class="campus-address-picker">
    <view class="picker-caption">{{ config.campus?.name || '当前校区' }} · 楼栋与点位</view>
    <picker :range="buildingLabels" :value="buildingIndex" @change="selectBuilding">
      <view class="picker-value" :class="{ placeholder: !selectedBuilding }">{{ selectedBuilding?.name || '请选择楼栋' }}<text class="arrow">›</text></view>
    </picker>
    <picker v-if="selectedBuilding?.children?.length" :range="pointLabels" :value="pointIndex" @change="selectPoint">
      <view class="picker-value" :class="{ placeholder: !selectedPoint }">{{ selectedPoint?.name || '选择具体点位（也可直接使用楼栋）' }}<text class="arrow">›</text></view>
    </picker>
    <view v-if="selectedNode" class="node-summary">
      <text class="path">{{ selectedNode.path.join(' / ') }}</text>
      <view v-if="config.settings.delivery_fee_mode === 'specific'" class="fee-row"><text>配送费</text><text>{{ feeText(selectedNode.delivery_fee_cents) }}</text></view>
      <view v-if="config.settings.runner_fee_mode === 'specific'" class="fee-row"><text>跑腿费</text><text>{{ feeText(selectedNode.runner_fee_cents) }}</text></view>
    </view>
    <view v-if="!config.nodes.length" class="empty">校区暂未配置楼栋，请联系管理员。</view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { CampusAddressConfig, CampusAddressNode } from '@/api/campus-address'

const props = defineProps<{ modelValue?: string | null; config: CampusAddressConfig }>()
const emit = defineEmits<{ 'update:modelValue': [value: string]; change: [node: CampusAddressNode] }>()

const selectedBuilding = computed(() => props.config.nodes.find((node) => node.id === props.modelValue || node.children?.some((child) => child.id === props.modelValue)) ?? null)
const selectedPoint = computed(() => selectedBuilding.value?.children?.find((node) => node.id === props.modelValue) ?? null)
const selectedNode = computed(() => selectedPoint.value ?? selectedBuilding.value)
const buildingIndex = computed(() => Math.max(0, props.config.nodes.findIndex((node) => node.id === selectedBuilding.value?.id)))
const pointIndex = computed(() => Math.max(0, selectedBuilding.value?.children?.findIndex((node) => node.id === selectedPoint.value?.id) ?? -1))
const buildingLabels = computed(() => props.config.nodes.map((node) => node.name))
const pointLabels = computed(() => selectedBuilding.value?.children?.map((node) => node.name) ?? [])

function choose(node: CampusAddressNode) {
  emit('update:modelValue', node.id)
  emit('change', node)
}
function selectBuilding(event: { detail: { value: number | string } }) {
  const node = props.config.nodes[Number(event.detail.value)]
  if (node) choose(node)
}
function selectPoint(event: { detail: { value: number | string } }) {
  const node = selectedBuilding.value?.children?.[Number(event.detail.value)]
  if (node) choose(node)
}
function feeText(cents: number | null) {
  return cents === null ? '待配置' : `¥${(cents / 100).toFixed(2)}`
}
</script>

<style scoped>
.campus-address-picker{margin-top:18rpx;padding:24rpx;border:2rpx solid #DDF3E6;border-radius:24rpx;background:#F4FBF6}
.picker-caption{display:block;margin-bottom:12rpx;color:#4E5969;font-size:24rpx;font-weight:600}
.picker-value{display:flex;align-items:center;justify-content:space-between;min-height:76rpx;margin-top:12rpx;padding:0 22rpx;border-radius:20rpx;background:#fff;color:#191B1F;font-size:26rpx;box-sizing:border-box}
.picker-value.placeholder{color:#86909C}.arrow{margin-left:16rpx;color:#86909C;font-size:36rpx}
.node-summary{margin-top:16rpx;padding-top:12rpx;border-top:1rpx solid #DDF3E6}.path{display:block;color:#4E5969;font-size:24rpx;line-height:1.5}
.fee-row{display:flex;justify-content:space-between;margin-top:8rpx;color:#08A152;font-size:24rpx}.empty{display:block;padding:20rpx 0 4rpx;color:#F2620A;font-size:24rpx}
</style>
