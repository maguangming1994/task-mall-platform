<template>
  <view class="page">
    <TradeHeader centered :title="coupons.length ? '我的优惠券' : '优惠券'" />
    <view class="sheet">
      <view class="tabs">
        <text
          v-for="t in tabs"
          :key="t.key"
          class="tab"
          :class="{ on: active === t.key }"
          @click="active = t.key"
        >{{ t.label }}<text v-if="counts[t.key]" class="tab-n"> {{ counts[t.key] }}</text></text>
      </view>

      <view v-if="!loading && (coupons.length || active !== 'unused')" class="more"><button @click="openCenter(false)">领券中心 ›</button></view>
      <view v-if="loadError" class="empty" role="alert">
        <text class="empty-title">优惠券加载失败</text>
        <text class="empty-sub">{{ loadError }}</text>
        <button class="empty-btn" @click="load">重新加载</button>
      </view>
      <view v-else-if="loading" class="card">
        <view v-for="i in 3" :key="i" class="cp skel-card">
          <view class="cp-left tm-skeleton" />
          <view class="cp-mid">
            <view class="skel-line tm-skeleton" />
            <view class="skel-line short tm-skeleton" />
          </view>
        </view>
      </view>

      <view v-else-if="visibleCoupons.length" class="list">
        <view
          v-for="(c, index) in visibleCoupons"
          :key="c.id"
          class="cp"
          :class="{ disabled: active !== 'unused' }"
        >
          <view class="cp-left" :class="kindClass(c)">
            <image class="coupon-art" :src="couponImage(c, index)" mode="aspectFill" />
            <text class="amount" :class="{small: amountText(c).length > 4}">{{ amountText(c) }}</text>
            <text class="kind">{{ kindText(c) }}</text>
          </view>

          <view class="cp-mid">
            <text class="cp-name">{{ c.name }}</text>
            <text class="cp-desc">{{ ruleText(c) }}</text>
            <text v-if="c.valid_to" class="cp-time">有效期至 {{ formatDate(c.valid_to) }}</text>
          </view>
          <view class="cp-right">
            <button v-if="active === 'unused'" class="use-btn" @click="goUse">去使用</button>
            <text v-else-if="active === 'used'" class="stale-text">已使用</text>
            <text v-else class="stale-text">已过期</text>
          </view>
        </view>

        <view v-if="active === 'unused'" class="tip">
          <text class="tip-icon">!</text>
          <text class="tip-copy">积分券与现金券不可叠加使用</text>
        </view>
      </view>

      <view v-else class="empty">
        <image class="empty-mark" src="/static/mall-v2/tickets.jpg" mode="aspectFit" />
        <text class="empty-title">{{ active === 'unused' ? '暂无可用优惠券' : active === 'used' ? '还没有使用过优惠券' : '没有已过期的优惠券' }}</text>
        <text v-if="active === 'unused'" class="empty-sub">快去领券中心领取校园专属优惠券吧</text>
        <button v-if="active === 'unused'" class="empty-btn" @click="openCenter(true)">去领券</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import TradeHeader from '@/components/TradeHeader.vue'
import { onShow } from '@dcloudio/uni-app'
import { listCoupons, type UserCoupon } from '@/api/assets'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

type TabKey = 'unused' | 'used' | 'expired'
const tabs: Array<{ key: TabKey; label: string }> = [
  { key: 'unused', label: '可用' },
  { key: 'used', label: '已使用' },
  { key: 'expired', label: '已过期' },
]
const auth = useAuthStore()
const active = ref<TabKey>('unused')
const coupons = ref<UserCoupon[]>([])
const loading = ref(true)
const loadError = ref('')

const visibleCoupons = computed(() => coupons.value.filter((c) => c.status === active.value))
const counts = computed<Record<TabKey, number>>(() => ({
  unused: coupons.value.filter((c) => c.status === 'unused').length,
  used: coupons.value.filter((c) => c.status === 'used').length,
  expired: coupons.value.filter((c) => c.status === 'expired').length,
}))

onShow(() => {
  if (!auth.isAuthenticated) return navigateToLogin()
  load()
})

async function load() {
  if (!auth.accessToken) return
  loadError.value = ''
  loading.value = coupons.value.length === 0
  try {
    coupons.value = await listCoupons(auth.accessToken)
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试'
  } finally {
    loading.value = false
  }
}

function isCashCoupon(c: UserCoupon) {
  return c.cash_discount_amount > 0
}
function kindClass(c: UserCoupon) {
  return isCashCoupon(c) ? 'cash' : 'points'
}
function kindText(c: UserCoupon) {
  return isCashCoupon(c) ? '现金券' : '积分券'
}
function amountText(c: UserCoupon) {
  if (isCashCoupon(c)) return `¥${c.cash_discount_amount / 100}`
  return `${c.points_discount}`
}
function ruleText(c: UserCoupon) {
  return isCashCoupon(c) ? '下单满足使用门槛即可抵扣现金' : '兑换商品时按券面积分抵扣'
}
function formatDate(value: string) {
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value.slice(0, 10).replace(/-/g, '.')
  return `${d.getFullYear()}.${String(d.getMonth() + 1).padStart(2, '0')}.${String(d.getDate()).padStart(2, '0')}`
}
function couponImage(c: UserCoupon, index: number) {
  const art = isCashCoupon(c) ? (index % 2 ? 'coffee' : 'sandwich') : 'phones'
  return `/static/mall-v2/${art}.jpg`
}
function openCenter(empty: boolean) {
  uni.navigateTo({ url: '/pages/coupon-center/index' + (empty ? '?from=empty' : '') })
}
function goUse() {
  uni.reLaunch({ url: '/pages/products/index' })
}
</script>

<style scoped src="@/styles/coupons.css"></style>
