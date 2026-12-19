<template>
  <view v-if="visible" class="option-mask" @tap="close">
    <view class="option-sheet" @tap.stop>
      <view class="option-sheet-head">
        <text class="option-sheet-title">{{ title }}</text>
        <text class="option-sheet-close" @tap="close">×</text>
      </view>
      <scroll-view scroll-y class="option-sheet-body" :style="{ pointerEvents: submitting ? 'none' : 'auto' }">
        <view v-for="group in attributes" :key="'attribute-' + group.name" class="option-group">
          <view class="option-head">
            <text class="option-title">{{ group.name }}</text>
            <text class="option-rule">{{ optionRuleText(group) }}</text>
          </view>
          <view class="option-list">
            <view v-for="option in group.options" :key="option.name" class="option" :class="{ active: isSelected('attribute', group.name, option.name) }" @tap="toggle('attribute', group, option.name)">
              <text>{{ option.name }}</text>
              <text v-if="option.cash_amount > 0" class="option-price">+{{ money(option.cash_amount) }}</text>
            </view>
          </view>
        </view>
        <view v-for="group in toppings" :key="'topping-' + group.name" class="option-group">
          <view class="option-head">
            <text class="option-title">{{ group.name }}</text>
            <text class="option-rule">{{ optionRuleText(group) }}</text>
          </view>
          <view class="option-list">
            <view v-for="option in group.options" :key="option.name" class="option" :class="{ active: isSelected('topping', group.name, option.name) }" @tap="toggle('topping', group, option.name)">
              <text>{{ option.name }}</text>
              <text v-if="option.cash_amount > 0" class="option-price">+{{ money(option.cash_amount) }}</text>
            </view>
          </view>
        </view>
        <view v-if="!attributes.length && !toppings.length" class="option-empty">该商品暂无可选属性或加料</view>
      </scroll-view>
      <view class="option-sheet-foot">
        <view class="option-total">
          <text class="option-total-label">合计</text>
          <text class="option-total-amount">{{ money(basePrice + amount) }}</text>
          <text v-if="amount > 0" class="option-total-extra">含加价 {{ money(amount) }}</text>
        </view>
        <button class="option-confirm" :disabled="submitting" :loading="submitting" @tap="confirm">{{ submitting ? '保存中' : confirmText }}</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { StoreProductOptionGroup } from '@/api/stores'
import {
  defaultOptionPayload,
  optionSelectionAmount,
  selectionRecord,
  validateOptionSelection,
  type StoreOptionPayload,
  type StoreOptionType,
} from '@/utils/storeOptions'

const props = withDefaults(defineProps<{
  visible: boolean
  attributes: StoreProductOptionGroup[]
  toppings: StoreProductOptionGroup[]
  initial?: StoreOptionPayload
  basePrice?: number
  title?: string
  submitting?: boolean
  confirmText?: string
}>(), {
  basePrice: 0,
  title: '选择属性与加料',
  confirmText: '确定',
})

const emit = defineEmits<{
  close: []
  confirm: [payload: StoreOptionPayload, amount: number]
}>()

const selection = ref<Record<string, string[]>>({})
const optionKey = (type: StoreOptionType, name: string) => `${type}:${name}`
const isSelected = (type: StoreOptionType, groupName: string, optionName: string) => (selection.value[optionKey(type, groupName)] || []).includes(optionName)
const payload = computed<StoreOptionPayload>(() => {
  const attributes: Array<{ name: string; options: string[] }> = []
  const toppings: Array<{ name: string; options: string[] }> = []
  for (const [key, options] of Object.entries(selection.value)) {
    if (options.length === 0) continue
    const separator = key.indexOf(':')
    if (separator < 0) continue
    const type = key.slice(0, separator)
    const name = key.slice(separator + 1)
    if (!name) continue
    ;(type === 'topping' ? toppings : attributes).push({ name, options: [...options] })
  }

  return { attributes, toppings }
})
const amount = computed(() => optionSelectionAmount(props.attributes, props.toppings, payload.value))

function reset() {
  const initial = props.initial ? selectionRecord(props.initial) : {}
  selection.value = Object.values(initial).some((options) => options.length > 0)
    ? initial
    : selectionRecord(defaultOptionPayload(props.attributes, props.toppings))
}

watch(() => props.visible, (visible) => { if (visible) reset() })
watch([() => props.initial, () => props.attributes, () => props.toppings], () => { if (props.visible) reset() }, { deep: true })

const optionRuleText = (group: StoreProductOptionGroup) => {
  if (group.selection === 'single') return group.min > 0 ? '单选 · 必选' : '单选 · 可选'
  const parts: string[] = []
  if (group.min > 0) parts.push(`至少 ${group.min} 项`)
  if (group.max > 0) parts.push(`最多 ${group.max} 项`)
  return parts.length ? `多选 · ${parts.join('，')}` : '多选 · 不限'
}

function toggle(type: StoreOptionType, group: StoreProductOptionGroup, optionName: string) {
  const key = optionKey(type, group.name)
  const current = selection.value[key] || []
  if (group.selection === 'single') {
    selection.value = { ...selection.value, [key]: current.includes(optionName) ? [] : [optionName] }
    return
  }
  if (!current.includes(optionName) && group.max > 0 && current.length >= group.max) {
    uni.showToast({ title: `${group.name}最多选择 ${group.max} 项`, icon: 'none' })
    return
  }
  selection.value = {
    ...selection.value,
    [key]: current.includes(optionName) ? current.filter((item) => item !== optionName) : [...current, optionName],
  }
}

function confirm() {
  if (props.submitting) return
  const invalid = validateOptionSelection(props.attributes, props.toppings, payload.value)
  if (invalid) {
    uni.showToast({ title: invalid, icon: 'none' })
    return
  }
  emit('confirm', payload.value, amount.value)
}

function close() { if (!props.submitting) emit('close') }
function money(cents: number) { return `¥${(cents / 100).toFixed(2)}` }
</script>

<style scoped>
.option-mask{position:fixed;inset:0;z-index:90;display:flex;align-items:flex-end;background:rgba(17,24,39,.45)}
.option-sheet{width:100%;max-height:82vh;display:flex;flex-direction:column;border-radius:32rpx 32rpx 0 0;background:#fff;padding-bottom:env(safe-area-inset-bottom)}
.option-sheet-head{display:flex;align-items:center;justify-content:space-between;padding:28rpx 32rpx 18rpx;border-bottom:1rpx solid #F2F4F3}
.option-sheet-title{font-size:32rpx;font-weight:800;color:#191B1F}
.option-sheet-close{width:48rpx;text-align:center;color:#AEB3BB;font-size:44rpx;line-height:1}
.option-confirm[disabled]{opacity:.55}
.option-sheet-body{min-height:0;flex:1;max-height:56vh;padding:8rpx 32rpx 0;box-sizing:border-box}
.option-group{margin-top:26rpx}
.option-head{display:flex;align-items:baseline;gap:12rpx;margin-bottom:14rpx}
.option-title{font-size:27rpx;font-weight:700;color:#191B1F}
.option-rule{font-size:20rpx;color:#AEB3BB}
.option-list{display:flex;flex-wrap:wrap;gap:14rpx}
.option{display:flex;align-items:center;gap:6rpx;padding:14rpx 24rpx;border:2rpx solid #EDEFEF;border-radius:14rpx;font-size:25rpx;color:#4B5563;background:#F8FAF9}
.option.active{border-color:#0BBF63;background:#E7F9EF;color:#08A152;font-weight:700}
.option-price{font-size:20rpx;color:#F2620A}
.option-empty{padding:60rpx 0;text-align:center;color:#AEB3BB;font-size:26rpx}
.option-sheet-foot{display:flex;align-items:center;gap:20rpx;padding:20rpx 32rpx 24rpx;border-top:1rpx solid #F2F4F3}
.option-total{flex:1;display:flex;flex-wrap:wrap;align-items:baseline;gap:10rpx}
.option-total-label{font-size:24rpx;color:#767C85}
.option-total-amount{font-size:38rpx;font-weight:800;color:#FF2442}
.option-total-extra{width:100%;font-size:20rpx;color:#F2620A}
.option-confirm{width:280rpx;height:84rpx;margin:0;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:28rpx;font-weight:700;line-height:84rpx;box-shadow:0 12rpx 28rpx rgba(11,191,99,.3)}
.option-confirm::after{border:0}
</style>
