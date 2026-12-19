<template>
  <view class="page">
    <view v-if="campus" class="campus-bar"><text>当前校区</text><text class="campus-name">{{ campus.campus_name }}</text></view>

    <scroll-view scroll-x class="chips">
      <view v-for="item in filters" :key="item.value" class="chip" :class="{ active: status === item.value }" @tap="selectStatus(item.value)">{{ item.label }}</view>
    </scroll-view>

    <view v-if="loading" class="empty">加载中…</view>
    <view v-else-if="refunds.length === 0" class="empty">暂无售后或退款记录。</view>
    <view v-else class="list">
      <view v-for="refund in refunds" :key="refund.id" class="card">
        <view class="card-top">
          <text class="no">{{ refund.order_no || '订单' }}</text>
          <text class="status" :class="refund.status">{{ statusLabel(refund.status) }}</text>
        </view>
        <text class="time">申请 {{ formatTime(refund.created_at) }}<text v-if="refund.completed_at"> · 完成 {{ formatTime(refund.completed_at) }}</text></text>
        <view class="items">
          <view v-for="(item, index) in refund.store_items" :key="index" class="item">
            <text>{{ item.product_name }}<text v-if="item.sku_name"> · {{ item.sku_name }}</text></text>
            <text>×{{ item.quantity }}</text>
          </view>
        </view>
        <text v-if="refund.description" class="desc">申请原因：{{ refund.description }}</text>
        <text v-if="refund.review_note" class="desc">平台说明：{{ refund.review_note }}</text>
        <view class="foot"><text class="foot-label">本店退款金额</text><text class="total">{{ money(refund.store_refund_cash_amount) }}</text></view>
      </view>
    </view>
    <view v-if="hasMore" class="more" @tap="loadMore">加载更多</view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { listManagerRefunds, type StoreCampus, type StoreRefundView } from '@/api/stores'
import { getSelectedStoreCampus, requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const campus = ref<StoreCampus | null>(null)
const refunds = ref<StoreRefundView[]>([])
const loading = ref(false)
const status = ref('')
const page = ref(1)
const hasMore = ref(false)
const filters = [
  { value: '', label: '全部' },
  { value: 'submitted', label: '待审核' },
  { value: 'processing', label: '处理中' },
  { value: 'succeeded', label: '已退款' },
  { value: 'rejected', label: '已拒绝' },
]

const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const formatTime = (value: string | null) => value ? value.slice(0, 16).replace('T', ' ') : '-'
const statusLabel = (value: string) => ({
  submitted: '待审核',
  awaiting_return: '待退货',
  return_in_transit: '退货中',
  processing: '处理中',
  succeeded: '已退款',
  rejected: '已拒绝',
  cancelled: '已取消',
} as Record<string, string>)[value] || value

const load = async (reset = true) => {
  if (!session) return
  if (reset) page.value = 1
  loading.value = refunds.value.length === 0
  try {
    const result = await listManagerRefunds(session.token, {
      status: status.value,
      campus_id: campus.value?.campus_id,
      page: page.value,
      page_size: 20,
    })
    refunds.value = reset ? result.items : [...refunds.value, ...result.items]
    hasMore.value = page.value < result.pagination.last_page
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}
const selectStatus = (value: string) => { status.value = value; void load(true) }
const loadMore = () => { page.value += 1; void load(false) }

onShow(() => {
  if (session) campus.value = getSelectedStoreCampus(session.storeId)
  void load(true)
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.campus-bar { display: flex; gap: 12rpx; margin-bottom: 16rpx; padding: 0 4rpx; font-size: 22rpx; color: #6b7280; }
.campus-name { color: #078653; font-weight: 600; }
.chips { white-space: nowrap; }
.chip { display: inline-block; padding: 10rpx 26rpx; border-radius: 999rpx; background: #fff; color: #6b7280; font-size: 24rpx; margin-right: 12rpx; }
.chip.active { background: #078653; color: #fff; }
.empty { padding: 140rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.list { margin-top: 16rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 22rpx; margin-bottom: 16rpx; }
.card-top { display: flex; justify-content: space-between; align-items: center; }
.no { font-size: 24rpx; color: #374151; font-weight: 600; }
.status { font-size: 20rpx; padding: 4rpx 12rpx; border-radius: 999rpx; background: #fff4df; color: #9b6114; }
.status.succeeded { background: #ecfdf5; color: #059669; }
.status.rejected, .status.cancelled { background: #f3f4f6; color: #9ca3af; }
.time { display: block; margin-top: 8rpx; font-size: 20rpx; color: #9ca3af; }
.items { margin-top: 16rpx; border-top: 1rpx solid #f3f4f6; }
.item { display: flex; justify-content: space-between; gap: 16rpx; padding: 12rpx 0; font-size: 24rpx; color: #374151; border-bottom: 1rpx solid #f9fafb; }
.item:last-child { border-bottom: none; }
.desc { display: block; margin-top: 10rpx; font-size: 21rpx; color: #6b7280; line-height: 1.5; }
.foot { display: flex; justify-content: space-between; align-items: center; margin-top: 14rpx; padding-top: 14rpx; border-top: 1rpx solid #f3f4f6; }
.foot-label { font-size: 22rpx; color: #6b7280; }
.total { font-size: 28rpx; font-weight: 700; color: #111827; }
.more { text-align: center; color: #078653; font-size: 24rpx; padding: 20rpx; }
</style>
