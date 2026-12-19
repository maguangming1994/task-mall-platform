<template>
  <view class="page">
    <view v-if="campus" class="campus-bar"><text>当前校区</text><text class="campus-name">{{ campus.campus_name }}</text></view>

    <view class="section">
      <view class="section-head">
        <text class="section-title">选择商品</text>
        <text class="link" @tap="toggleAll">{{ allSelected ? '取消全选' : '全选已加载' }}</text>
      </view>
      <text class="hint">已选 {{ selected.length }} 个商品；加料/属性按分组名称合并，同名分组覆盖，新分组追加。</text>
      <view v-if="loading && products.length === 0" class="empty">加载中…</view>
      <view v-else-if="products.length === 0" class="empty">还没有商品。</view>
      <view v-else class="list">
        <view v-for="product in products" :key="product.id" class="row" :class="{ active: selected.includes(product.id) }" @tap="toggle(product.id)">
          <view class="check" :class="{ checked: selected.includes(product.id) }">{{ selected.includes(product.id) ? '✓' : '' }}</view>
          <view class="row-main">
            <text class="name">{{ product.name }}</text>
            <text class="meta">{{ priceRange(product) }} · {{ product.skus.length }} 个规格 · {{ storeProductStatusLabel(product.status) }}</text>
          </view>
        </view>
      </view>
      <view v-if="hasMore" class="more" @tap="loadMore">加载更多</view>
    </view>

    <view class="section">
      <text class="section-title">批量操作</text>
      <view class="chips">
        <view class="chip" :class="{ active: operation === 'add_toppings' }" @tap="selectOperation('add_toppings')">批量加小料</view>
        <view class="chip" :class="{ active: operation === 'add_attributes' }" @tap="selectOperation('add_attributes')">批量加属性</view>
        <view class="chip" :class="{ active: operation === 'update_price' }" @tap="operation = 'update_price'">批量改价格</view>
      </view>

      <template v-if="operation !== 'update_price'">
        <view class="field"><text class="label">分组名称</text><input v-model="groupName" class="input" maxlength="40" placeholder="例如：加料 / 辣度" /></view>
        <view class="field"><text class="label">选择方式</text>
          <view class="segments">
            <text class="segment" :class="{ active: selection === 'single' }" @tap="selection = 'single'">单选</text>
            <text class="segment" :class="{ active: selection === 'multi' }" @tap="selection = 'multi'">多选</text>
          </view>
        </view>
        <view class="field"><text class="label">最少选择</text><input v-model="minSelect" class="input" type="number" placeholder="0" /></view>
        <view class="field"><text class="label">最多选择</text><input v-model="maxSelect" class="input" type="number" placeholder="0 表示不限" /></view>
        <view class="field column">
          <text class="label">选项（每行一个，名称|加价元）</text>
          <textarea v-model="optionsText" class="textarea" maxlength="2000" placeholder="加珍珠|2&#10;加椰果|2&#10;少冰|0" />
        </view>
        <view class="preview">
          <text v-for="option in parsedOptions" :key="option.name" class="tag">{{ option.name }}{{ option.cash_amount > 0 ? ` +¥${(option.cash_amount / 100).toFixed(2)}` : '' }}</text>
        </view>
      </template>

      <template v-else>
        <view class="field"><text class="label">改价方式</text>
          <view class="segments">
            <text class="segment" :class="{ active: priceMode === 'set' }" @tap="priceMode = 'set'">统一设为</text>
            <text class="segment" :class="{ active: priceMode === 'delta' }" @tap="priceMode = 'delta'">固定加减</text>
            <text class="segment" :class="{ active: priceMode === 'percent' }" @tap="priceMode = 'percent'">百分比</text>
          </view>
        </view>
        <view v-if="priceMode !== 'set'" class="field"><text class="label">方向</text>
          <view class="segments">
            <text class="segment" :class="{ active: priceDirection === 'increase' }" @tap="priceDirection = 'increase'">上调</text>
            <text class="segment" :class="{ active: priceDirection === 'decrease' }" @tap="priceDirection = 'decrease'">下调</text>
          </view>
        </view>
        <view class="field">
          <text class="label">{{ priceMode === 'percent' ? '调整比例（%）' : '金额（元）' }}</text>
          <input v-model="priceValue" class="input" type="digit" :placeholder="priceMode === 'percent' ? '例如：5' : '例如：2.00'" />
        </view>
        <text class="hint">改价会应用到所选商品的每一个规格，最低价格为 0.01 元。</text>
      </template>
    </view>

    <view class="actions">
      <button class="btn primary" :loading="submitting" :disabled="submitting || selected.length === 0" @tap="submit">执行批量操作（{{ selected.length }}）</button>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import {
  batchManagerProducts,
  listManagerProducts,
  storeProductStatusLabel,
  type StoreCampus,
  type StoreProductBatchPayload,
  type StoreProductDetail,
  type StoreProductOption,
} from '@/api/stores'
import { getSelectedStoreCampus, requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const campus = ref<StoreCampus | null>(session ? getSelectedStoreCampus(session.storeId) : null)
const products = ref<StoreProductDetail[]>([])
const selected = ref<string[]>([])
const loading = ref(false)
const page = ref(1)
const hasMore = ref(false)
const submitting = ref(false)

const operation = ref<StoreProductBatchPayload['operation']>('add_toppings')
const groupName = ref('加料')
const selection = ref<'single' | 'multi'>('multi')
const minSelect = ref('0')
const maxSelect = ref('0')
const optionsText = ref('加珍珠|2\n加椰果|2\n加布丁|3')
const priceMode = ref<'set' | 'delta' | 'percent'>('delta')
const priceDirection = ref<'increase' | 'decrease'>('increase')
const priceValue = ref('2')

const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const priceRange = (product: StoreProductDetail) => {
  const prices = product.skus.map((sku) => sku.cash_amount).filter((value) => value > 0)
  if (prices.length === 0) return '未设置价格'
  const min = Math.min(...prices)
  const max = Math.max(...prices)
  return min === max ? money(min) : `${money(min)}~${money(max)}`
}

const allSelected = computed(() => products.value.length > 0 && products.value.every((product) => selected.value.includes(product.id)))
const parsedOptions = computed<StoreProductOption[]>(() => optionsText.value
  .split(/\n/)
  .map((line) => line.trim())
  .filter(Boolean)
  .map((line) => {
    const match = line.match(/^(.+?)\s*[|,，\t]\s*([\d.]+)\s*元?$/) ?? line.match(/^(.+?)\s+([\d.]+)\s*元?$/)
    if (match) return { name: match[1].trim(), cash_amount: Math.round(Number(match[2]) * 100) }
    return { name: line, cash_amount: 0 }
  })
  .filter((option) => option.name !== ''))

const load = async (reset = true) => {
  if (!session || loading.value) return
  if (reset) { page.value = 1; products.value = [] }
  loading.value = true
  try {
    const response = await listManagerProducts(session.token, {
      campus_id: campus.value?.campus_id,
      page: page.value,
      page_size: 50,
    })
    products.value = reset ? response.items : [...products.value, ...response.items]
    hasMore.value = page.value < response.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '商品加载失败')
  } finally {
    loading.value = false
  }
}

const loadMore = () => { page.value += 1; void load(false) }

const toggle = (id: string) => {
  selected.value = selected.value.includes(id) ? selected.value.filter((item) => item !== id) : [...selected.value, id]
}

const toggleAll = () => {
  selected.value = allSelected.value ? [] : products.value.map((product) => product.id)
}

const selectOperation = (value: StoreProductBatchPayload['operation']) => {
  operation.value = value
  if (value === 'add_attributes') {
    groupName.value = '属性'
    selection.value = 'single'
    minSelect.value = '1'
    maxSelect.value = '1'
    optionsText.value = '不辣|0\n微辣|0\n中辣|0\n特辣|0'
  } else if (value === 'add_toppings') {
    groupName.value = '加料'
    selection.value = 'multi'
    minSelect.value = '0'
    maxSelect.value = '0'
    optionsText.value = '加珍珠|2\n加椰果|2\n加布丁|3'
  }
}

const submit = async () => {
  if (!session || submitting.value) return
  if (selected.value.length === 0) return toast('请先选择商品')
  let payload: StoreProductBatchPayload
  if (operation.value === 'update_price') {
    const value = Number(priceValue.value)
    if (!Number.isFinite(value) || value < 0) return toast('请填写有效的改价数值')
    if (priceMode.value === 'percent' && value > 1000) return toast('百分比调整不能超过 1000%')
    payload = {
      operation: operation.value,
      price_mode: priceMode.value,
      price_direction: priceDirection.value,
      price_value: priceMode.value === 'percent' ? Math.round(value) : Math.round(value * 100),
    }
  } else {
    if (!groupName.value.trim()) return toast('请填写分组名称')
    if (parsedOptions.value.length === 0) return toast('请至少填写一个选项')
    payload = {
      operation: operation.value,
      group: {
        name: groupName.value.trim(),
        selection: selection.value,
        min: Math.max(0, Number(minSelect.value) || 0),
        max: Math.max(0, Number(maxSelect.value) || 0),
        options: parsedOptions.value,
      },
    }
  }

  submitting.value = true
  try {
    const result = await batchManagerProducts(session.token, selected.value, payload, campus.value?.campus_id)
    toast(`已更新 ${result.updated_count} 个商品`)
    setTimeout(() => uni.navigateBack(), 600)
  } catch (error) {
    toast(error instanceof Error ? error.message : '批量操作失败')
  } finally {
    submitting.value = false
  }
}

onLoad(() => { void load(true) })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 180rpx; box-sizing: border-box; }
.campus-bar { display: flex; gap: 12rpx; margin-bottom: 16rpx; padding: 0 4rpx; font-size: 22rpx; color: #6b7280; }
.campus-name { color: #078653; font-weight: 600; }
.section { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx 24rpx; margin-bottom: 20rpx; }
.section-head { display: flex; align-items: center; justify-content: space-between; }
.section-title { display: block; font-size: 28rpx; font-weight: 700; color: #111827; padding: 22rpx 0 8rpx; }
.link { font-size: 24rpx; color: #078653; }
.hint { display: block; font-size: 22rpx; line-height: 1.6; color: #9ca3af; padding: 6rpx 0; }
.empty { padding: 60rpx 0; text-align: center; color: #9ca3af; font-size: 24rpx; }
.list { margin-top: 8rpx; }
.row { display: flex; align-items: center; gap: 16rpx; padding: 18rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.row:last-child { border-bottom: none; }
.check { width: 40rpx; height: 40rpx; border-radius: 50%; border: 2rpx solid #d1d5db; color: #fff; font-size: 24rpx; text-align: center; line-height: 40rpx; flex-shrink: 0; }
.check.checked { background: #078653; border-color: #078653; }
.row-main { flex: 1; min-width: 0; }
.name { display: block; font-size: 27rpx; color: #111827; font-weight: 600; }
.meta { display: block; margin-top: 6rpx; font-size: 22rpx; color: #9ca3af; }
.more { text-align: center; color: #078653; font-size: 24rpx; padding: 20rpx; }
.chips { display: flex; flex-wrap: wrap; gap: 12rpx; padding: 12rpx 0; }
.chip { padding: 12rpx 24rpx; border-radius: 999rpx; background: #f3f4f6; color: #6b7280; font-size: 24rpx; }
.chip.active { background: #078653; color: #fff; }
.field { display: flex; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.field.column { display: block; }
.field:last-child { border-bottom: none; }
.label { width: 200rpx; font-size: 24rpx; color: #6b7280; flex-shrink: 0; }
.input { flex: 1; font-size: 27rpx; color: #111827; }
.textarea { width: 100%; height: 180rpx; margin-top: 12rpx; font-size: 26rpx; line-height: 1.6; }
.segments { display: flex; gap: 8rpx; flex: 1; }
.segment { padding: 10rpx 22rpx; border-radius: 10rpx; background: #f3f4f6; color: #6b7280; font-size: 23rpx; }
.segment.active { background: #e5f8ec; color: #078653; font-weight: 600; }
.preview { display: flex; flex-wrap: wrap; gap: 12rpx; padding-top: 12rpx; }
.tag { font-size: 22rpx; padding: 8rpx 18rpx; border-radius: 999rpx; background: #f3f4f6; color: #4b5563; }
.actions { position: fixed; left: 0; right: 0; bottom: 0; padding: 20rpx 24rpx 40rpx; background: #fff; box-shadow: 0 -4rpx 20rpx rgba(17, 24, 39, 0.06); }
.btn { margin: 0; border-radius: 999rpx; font-size: 28rpx; }
.btn.primary { background: #078653; color: #fff; }
</style>
