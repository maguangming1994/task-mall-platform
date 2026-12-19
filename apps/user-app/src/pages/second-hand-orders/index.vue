<template>
  <view class="sh-page sh-page--tall sh-orders">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 64rpx; border-radius: 32rpx;" />
      <view class="sh-skeleton-bar" style="height: 220rpx;" />
      <view class="sh-skeleton-bar" style="height: 220rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view class="sh-nav" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">闲置订单</text>
      </view>

      <view class="sh-sheet">
        <view class="sh-seg sh-seg--center">
          <view :class="['sh-seg-item', { 'is-active': role === 'buyer' }]" @click="switchRole('buyer')">我买到的</view>
          <view :class="['sh-seg-item', { 'is-active': role === 'seller' }]" @click="switchRole('seller')">我卖出的</view>
        </view>

        <view v-if="loading" class="or-list">
          <view v-for="i in 3" :key="i" class="or-card">
            <view class="or-cover tm-skeleton" />
            <view class="or-main">
              <view class="tm-skeleton" style="height: 32rpx; width: 70%; border-radius: 8rpx;" />
              <view class="tm-skeleton" style="height: 28rpx; width: 55%; border-radius: 8rpx; margin-top: 18rpx;" />
              <view class="tm-skeleton" style="height: 36rpx; width: 35%; border-radius: 8rpx; margin-top: 22rpx;" />
            </view>
          </view>
        </view>

        <view v-else-if="orders.length" class="or-list">
          <view v-for="o in orders" :key="o.id" class="or-card" @click="openDetail(o.id)">
            <view class="or-cover"><MarketPhoto :src="o.cover_url || o.cover" /></view>
            <view class="or-main">
              <view class="or-top">
                <text class="or-title">{{ o.title }}</text>
                <text class="or-tag" :class="statusClass(o.status)">{{ o.trade_type === 'meetup' && o.status === 'paid' ? '待交付' : statusText(o.status) }}</text>
              </view>
              <view class="or-mid">
                <view class="or-metas">
                  <text class="or-meta">{{ role === 'buyer' ? '卖家' : '买家' }}：{{ o.counterparty?.nickname || '同学' }}</text>
                  <text class="or-meta">下单时间：{{ formatTime(o.created_at) }}</text>
                </view>
                <view class="or-side">
                  <text class="or-price">¥{{ o.total_amount ?? o.price }}</text>
                  <view v-if="canPay(o)" class="or-pay" @click.stop="openDetail(o.id)">去付款</view>
                </view>
              </view>
            </view>
          </view>
        </view>

        <view v-else class="sh-empty">
          <text class="sh-empty-title">暂无订单</text>
          <text class="sh-empty-sub">{{ role === 'buyer' ? '去闲置市场逛逛，找一件校内好物' : '发布闲置，等待同学下单' }}</text>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { listSecondHandOrders, type SecondHandOrder } from '@/api/second-hand'
import { useMarketNav } from '@/utils/useMarketNav'
import { resolveApiAssetUrl } from '@/api/http'
import { formatDate } from '@/utils/dateTime'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))

const auth = useAuthStore()
const { navStyle } = useMarketNav()
const role = ref<'buyer' | 'seller'>('buyer')
const orders = ref<SecondHandOrder[]>([])
const loading = ref(false)

function resolveCover(id: string | null) { return resolveApiAssetUrl(id) }
function formatTime(s: string | null) { return formatDate(s, '') }

function statusText(s: string) {
  return ({
    pending_payment: '待付款',
    paid: '待发货',
    shipped: '待收货',
    completed: '已完成',
    cancelled: '已取消',
    refunded: '已退款',
  } as Record<string, string>)[s] || s
}

function statusClass(s: string) {
  if (s === 'completed') return 'or-tag--green'
  if (s === 'pending_payment') return 'or-tag--red'
  if (s === 'paid' || s === 'shipped') return 'or-tag--amber'
  return 'or-tag--gray'
}

function canPay(o: SecondHandOrder) {
  return o.role === 'buyer' && o.status === 'pending_payment'
}

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand/index' }) })
}

function switchRole(next: 'buyer' | 'seller') {
  if (role.value === next) return
  role.value = next
  orders.value = []
  load()
}

let requestId = 0
async function load() {
  const current = ++requestId
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.accessToken) {
    navigateToLogin()
    return
  }
  loading.value = orders.value.length === 0
  try {
    const res = await listSecondHandOrders(auth.accessToken, { role: role.value })
    if (current === requestId) orders.value = res.items
  } catch {
    if (current === requestId) uni.showToast({ title: '加载失败', icon: 'none' })
  } finally {
    if (current === requestId) loading.value = false
  }
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/second-hand-order-detail/index?id=${id}` })
}

onLoad(query => { if (query?.role === 'seller') role.value = 'seller' })
onShow(load)
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
