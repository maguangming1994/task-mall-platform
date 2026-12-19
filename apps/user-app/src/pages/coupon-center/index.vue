<template>
  <view class="page">
    <TradeHeader v-if="firstVisit" title="领券中心" subtitle="每人每种限领一张" />
    <TradeHeader v-else centered title="领券中心" />
    <view class="sheet" :class="{first:firstVisit}">
      <view class="bar"><button @click="openMyCoupons">我的券 ›</button></view>
      <view v-if="!firstVisit" class="hero">
        <image src="/static/mall-v2/gift.jpg" class="gift" mode="aspectFill" />
        <text class="hero-title">校园福利券</text>
        <text class="hero-sub">每人每种限领一张</text>
      </view>

      <view v-if="loadError" class="empty" role="alert">
        <text class="empty-title">优惠券加载失败</text>
        <text class="empty-sub">{{ loadError }}</text>
        <button class="empty-btn" @click="load">重新加载</button>
      </view>
      <view v-else-if="loading" class="list">
        <view v-for="i in 3" :key="i" class="cp skel-card">
          <view class="cp-left tm-skeleton" />
          <view class="cp-mid">
            <view class="skel-line tm-skeleton" />
            <view class="skel-line short tm-skeleton" />
          </view>
        </view>
      </view>

      <view v-else-if="items.length" class="list">
        <view v-for="(c, index) in items" :key="c.id" class="cp" :class="{ disabled: c.claimed || c.remaining <= 0 }">
          <image v-if="firstVisit" class="first-art" :src="couponImage(c, index)" mode="aspectFill" />
          <view v-else class="cp-left" :class="isCash(c) ? 'cash' : 'points'">
            <image class="coupon-art" :src="couponImage(c, index)" mode="aspectFill" />
            <text class="amount" :class="{small: amountText(c).length > 4}">{{ amountText(c) }}</text>
            <text class="kind">{{ isCash(c) ? '现金券' : '积分券' }}</text>
          </view>

          <view class="cp-mid">
            <text class="cp-name"><text v-if="firstVisit && !c.name.includes(amountText(c).replace('¥', ''))" class="value">{{ amountText(c) }} </text>{{ c.name }}</text>
            <text class="cp-desc">{{ thresholdText(c) }}</text>
            <view v-if="!firstVisit" class="stock-row">
              <view class="stock-bar"><view class="stock-fill" :style="{ width: stockPercent(c) + '%' }" /></view>
              <text class="stock-text">剩 {{ c.remaining }}/{{ c.total_quantity }} 张</text>
            </view>
          </view>
          <view class="cp-right">
            <button
              v-if="!c.claimed && c.remaining > 0"
              class="claim-btn"
              :loading="claimingId === c.id"
              :disabled="!!claimingId"
              @click="claim(c)"
            >立即领取</button>
            <text v-else-if="c.claimed" class="stale-text">已领取</text>
            <text v-else class="stale-text">已抢光</text>
          </view>
        </view>

        <view v-if="!firstVisit" class="tip">
          <text class="tip-icon">!</text>
          <text class="tip-copy">积分券与现金券不可叠加使用</text>
        </view>
      </view>

      <view v-else class="empty">
        <image class="empty-mark" src="/static/mall-v2/tickets.jpg" mode="aspectFit" />
        <text class="empty-title">暂无可领取的优惠券</text>
        <text class="empty-sub">新的活动券会在这里放出，记得常回来看看</text>
        <button class="empty-btn" @click="goMall">去逛逛</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import TradeHeader from '@/components/TradeHeader.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { listCouponCenter, claimCoupon, type CouponCenterItem } from '@/api/assets'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const items = ref<CouponCenterItem[]>([])
const loading = ref(true)
const loadError = ref('')
const firstVisit = ref(false)
onLoad(query => { firstVisit.value = query?.from === 'empty' })
const claimingId = ref<string | null>(null)

onShow(() => {
  if (!auth.isAuthenticated) return navigateToLogin()
  load()
})

async function load() {
  if (!auth.accessToken) return
  loadError.value = ''
  loading.value = items.value.length === 0
  try {
    const res = await listCouponCenter(auth.accessToken)
    items.value = res.items
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试'
  } finally {
    loading.value = false
  }
}

async function claim(c: CouponCenterItem) {
  if (!auth.accessToken || claimingId.value) return
  claimingId.value = c.id
  try {
    await claimCoupon(auth.accessToken, c.id)
    c.claimed = true
    c.remaining = Math.max(0, c.remaining - 1)
    uni.showToast({ title: '领取成功', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '领取失败', icon: 'none' })
    await load()
  } finally {
    claimingId.value = null
  }
}

function couponImage(c: CouponCenterItem, index: number) {
  const cash = firstVisit.value ? ['box', 'book', 'headset', 'bottle', 'book', 'bottle'] : ['milk', 'coffee', 'meal', 'sandwich']
  const art = isCash(c) ? cash[index % cash.length] : firstVisit.value ? 'coin' : c.points_discount >= 200 ? 'books' : 'phones'
  return `/static/mall-v2/${art}.jpg`
}
function isCash(c: CouponCenterItem) {
  return c.cash_discount_amount > 0
}
function amountText(c: CouponCenterItem) {
  if (isCash(c)) return `¥${c.cash_discount_amount / 100}`
  return `${c.points_discount}`
}
function thresholdText(c: CouponCenterItem) {
  const rules: string[] = []
  if (c.minimum_cash_amount > 0) rules.push(`满 ¥${c.minimum_cash_amount / 100} 可用`)
  if (c.minimum_points > 0) rules.push(`满 ${c.minimum_points} 积分可用`)
  rules.push(rules.length ? `${c.valid_days} 天有效` : `领取后 ${c.valid_days} 天内有效`)
  return rules.join(' · ')
}
function stockPercent(c: CouponCenterItem) {
  if (c.total_quantity <= 0) return 0
  return Math.round((c.remaining / c.total_quantity) * 100)
}
function openMyCoupons() {
  const pages = getCurrentPages()
  if (pages[pages.length - 2]?.route === 'pages/coupons/index') uni.navigateBack()
  else uni.redirectTo({ url: '/pages/coupons/index' })
}
function goMall() {
  uni.reLaunch({ url: '/pages/products/index' })
}
</script>

<style scoped src="@/styles/coupons.css"></style>
