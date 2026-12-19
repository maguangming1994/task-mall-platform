<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_store_apply" />
    <view v-else-if="!session" class="empty">请先从「我的店铺」进入门店。</view>
    <template v-else>
      <view class="hero">
        <view class="hero-top">
          <view>
            <text class="hero-name">{{ overview?.store.name || session.storeName }}</text>
            <text class="hero-role">{{ profile?.member.role_label }} · {{ overview?.store.status === 'active' ? '营业中' : '已停用' }}</text>
          </view>
          <view class="hero-side">
            <text class="hero-rate">平台抽成 {{ ((overview?.store.commission_rate_bps || 0) / 100).toFixed(2) }}%</text>
            <text class="hero-edit" @tap="goSettings">编辑资料</text>
          </view>
        </view>
        <view v-if="campus" class="campus-line">
          <text class="campus-label">经营校区</text>
          <picker v-if="campuses.length > 1" class="campus-picker" :range="campusNames" :value="campusIndex" @change="onCampusChange">
            <view class="campus-value">{{ campus.campus_name }}<text class="campus-switch">切换</text></view>
          </picker>
          <text v-else class="campus-value">{{ campus.campus_name }}</text>
        </view>
        <view class="hero-stats">
          <view class="stat"><b>{{ money(overview?.today.revenue_amount || 0) }}</b><span>今日营业额</span></view>
          <view class="stat"><b>{{ overview?.today.paid_order_count || 0 }}</b><span>今日成交订单</span></view>
          <view class="stat"><b>{{ overview?.pending_fulfillment_count || 0 }}</b><span>待处理订单</span></view>
        </view>
      </view>

      <view class="panel">
        <view class="panel-head">
          <text class="panel-title">待结算</text>
          <text class="panel-link" @tap="goSettlements">查看账单 ›</text>
        </view>
        <view class="panel-row">
          <text class="amount">{{ money(overview?.unbilled.net_amount || 0) }}</text>
          <text class="panel-sub">{{ overview?.unbilled.item_count || 0 }} 笔订单 · 抽成 {{ money(overview?.unbilled.commission_amount || 0) }} · 分销 {{ money(overview?.unbilled.distribution_amount || 0) }}</text>
        </view>
      </view>

      <view class="grid">
        <view v-for="item in entries" :key="item.label" class="entry" @tap="item.action">
          <image v-if="entryArt[item.mark]" class="work-icon" :src="entryArt[item.mark]" mode="aspectFit" /><text v-else class="entry-mark">{{ item.mark }}</text>
          <text class="entry-label">{{ item.label }}</text>
          <text class="entry-note">{{ item.note }}</text>
        </view>
      </view>

      <view class="mini-row">
        <view class="mini"><text class="mini-value">{{ overview?.product_counts.on_sale || 0 }}</text><text class="mini-label">在售商品</text></view>
        <view class="mini"><text class="mini-value">{{ overview?.product_counts.draft || 0 }}</text><text class="mini-label">草稿</text></view>
        <view class="mini warn"><text class="mini-value">{{ overview?.low_stock_sku_count || 0 }}</text><text class="mini-label">库存预警</text></view>
      </view>

      <view class="panel">
        <view class="panel-head">
          <text class="panel-title">近 7 日成交</text>
          <text class="panel-sub">待核销自提 {{ overview?.awaiting_pickup_count || 0 }} · 待处理售后 {{ overview?.pending_refund_count || 0 }}</text>
        </view>
        <view v-if="(overview?.trend_7d || []).length" class="trend">
          <view v-for="day in overview?.trend_7d || []" :key="day.date" class="trend-day">
            <view class="trend-track"><view class="trend-bar" :style="{ height: barHeight(day.revenue_amount) }" /></view>
            <text class="trend-date">{{ day.date.slice(5) }}</text>
            <text class="trend-value">{{ money(day.revenue_amount) }}</text>
          </view>
        </view>
      </view>

      <view v-if="(overview?.top_products || []).length" class="panel">
        <view class="panel-head"><text class="panel-title">近 30 天热销</text></view>
        <view v-for="product in overview?.top_products || []" :key="product.product_name" class="rank-row">
          <text class="rank-name">{{ product.product_name }}</text>
          <text class="rank-meta">×{{ product.quantity }} · {{ money(product.cash_amount) }}</text>
        </view>
      </view>

      <button class="leave" @tap="leave">退出门店工作台</button>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  closeStoreManagerSession,
  getStoreManagerProfile,
  getStoreOverview,
  type StoreCampus,
  type StoreManagerProfile,
  type StoreOverview,
} from '@/api/stores'
import { listManagerYunlabaDeliveries } from '@/api/yunlaba'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import {
  clearStoreSession,
  getSelectedStoreCampus,
  getStoreSession,
  saveSelectedStoreCampus,
  syncStoreCampuses,
} from '@/utils/storeSession'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_store_apply'))
const session = ref(getStoreSession())
const overview = ref<StoreOverview | null>(null)
const profile = ref<StoreManagerProfile | null>(null)
const pendingDeliveries = ref(0)
const campus = ref<StoreCampus | null>(session.value ? getSelectedStoreCampus(session.value.storeId) : null)
const campuses = computed(() => profile.value?.store.campuses || session.value?.campuses || [])
const campusNames = computed(() => campuses.value.map((item) => item.campus_name))
const campusIndex = computed(() => Math.max(0, campuses.value.findIndex((item) => item.campus_id === campus.value?.campus_id)))

const money = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const maxTrendRevenue = computed(() => Math.max(1, ...(overview.value?.trend_7d || []).map((day) => day.revenue_amount)))
const barHeight = (amount: number) => `${Math.max(6, Math.round((amount / maxTrendRevenue.value) * 80))}rpx`
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const loadDeliveryCount = async () => {
  if (!session.value) return
  try {
    const result = await listManagerYunlabaDeliveries(session.value.token, {
      status: 'awaiting_confirmation',
      campus_id: campus.value?.campus_id,
      page: 1,
      page_size: 1,
    })
    pendingDeliveries.value = result.pagination.total
  } catch {
    pendingDeliveries.value = 0
  }
}

const entryArt: Record<string,string> = {'配': '/static/mall-v2/pin.jpg', '品': '/static/mall-v2/box.jpg', '导': '/static/mall-v2/document.jpg', '批': '/static/mall-v2/books.jpg', '云': '/static/mall-v2/folder.jpg', '库': '/static/mall-v2/building.jpg', '单': '/static/mall-v2/book.jpg', '账': '/static/mall-v2/coin.jpg', '退': '/static/mall-v2/shield.jpg', '评': '/static/mall-v2/support.jpg', '营': '/static/mall-v2/gift.jpg', '印': '/static/mall-v2/mobile.jpg', '饰': '/static/mall-v2/house.jpg', '店': '/static/mall-v2/safe.jpg'}
const entries = computed(() => [
  ...(modules.isLaunched('module_ai_lab')
    ? [{ mark: 'AI', label: 'AI 实验室', note: '文案·图片·视频', action: () => uni.navigateTo({ url: '/pages-ai-lab/index?scope=store' }) }]
    : []),
  { mark: '配', label: '配送接单', note: pendingDeliveries.value ? `${pendingDeliveries.value} 单待确认` : '云喇叭配送', action: () => uni.navigateTo({ url: '/pages-store/orders' }) },
  { mark: '品', label: '商品管理', note: '上下架·编辑·删除', action: () => uni.navigateTo({ url: '/pages-store/products' }) },
  { mark: '导', label: '表格导入', note: 'Excel 批量建品', action: () => uni.navigateTo({ url: '/pages-store/product-import' }) },
  { mark: '批', label: '批量改商品', note: '加料/属性/改价', action: () => uni.navigateTo({ url: '/pages-store/product-batch' }) },
  { mark: '云', label: '云商品库', note: '选品一键导入', action: () => uni.navigateTo({ url: '/pages-store/cloud-products' }) },
  { mark: '库', label: '库存管理', note: '补货与预警', action: () => uni.navigateTo({ url: '/pages-store/inventory' }) },
  { mark: '单', label: '门店订单', note: '查看成交明细', action: () => uni.navigateTo({ url: '/pages-store/orders' }) },
  { mark: '账', label: '结算账单', note: '周期结算记录', action: () => uni.navigateTo({ url: '/pages-store/settlements' }) },
  { mark: '退', label: '售后与退款', note: '查看退款进度', action: () => uni.navigateTo({ url: '/pages-store/refunds' }) },
  { mark: '评', label: '评价管理', note: '回复用户评价', action: () => uni.navigateTo({ url: '/pages-store/review-manage' }) },
  { mark: '营', label: '门店营销', note: '满减与优惠活动', action: () => uni.navigateTo({ url: '/pages-store/activities' }) },
  { mark: '印', label: '小票机', note: '自助配置与测试', action: () => uni.navigateTo({ url: '/pages-store/printers' }) },
  { mark: '饰', label: '主页装修', note: '横幅与公告', action: () => uni.navigateTo({ url: '/pages-store/store-decorate' }) },
  { mark: '店', label: '门店设置', note: '资料·Logo·营业时间', action: () => uni.navigateTo({ url: '/pages-store/settings' }) },
  { mark: '客', label: '门店主页', note: '查看对外展示', action: () => uni.navigateTo({ url: `/pages-store/store-home?id=${session.value?.storeId}` }) },
])

const load = async () => {
  if (!session.value) return
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  try {
    campus.value = getSelectedStoreCampus(session.value.storeId)
    const profileData = await getStoreManagerProfile(session.value.token)
    profile.value = profileData
    campus.value = syncStoreCampuses(session.value.storeId, profileData.store.campuses || [])
    overview.value = await getStoreOverview(session.value.token, campus.value?.campus_id)
    await loadDeliveryCount()
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
    if (error instanceof Error && /登录已过期|重新进入/.test(error.message)) {
      clearStoreSession()
      uni.redirectTo({ url: '/pages-store/index' })
    }
  } finally {
    uni.stopPullDownRefresh()
  }
}

const onCampusChange = async (event: any) => {
  if (!session.value) return
  const selected = campuses.value[Number(event.detail.value)]
  if (!selected || selected.campus_id === campus.value?.campus_id) return
  saveSelectedStoreCampus(session.value.storeId, selected)
  campus.value = selected
  try {
    overview.value = await getStoreOverview(session.value.token, selected.campus_id)
    await loadDeliveryCount()
  } catch (error) {
    toast(error instanceof Error ? error.message : '校区切换失败')
  }
}

const goSettlements = () => uni.navigateTo({ url: '/pages-store/settlements' })
const goSettings = () => uni.navigateTo({ url: '/pages-store/settings' })

const leave = () => {
  uni.showModal({
    title: '退出门店工作台',
    content: '退出后需要重新从「我的店铺」进入。',
    success: async (result) => {
      if (!result.confirm) return
      if (session.value) {
        try { await closeStoreManagerSession(session.value.token) } catch { /* 忽略退出接口异常 */ }
      }
      clearStoreSession()
      uni.redirectTo({ url: '/pages-store/index' })
    },
  })
}

onShow(() => { session.value = getStoreSession(); void modules.ensureReady(); void load() })
onPullDownRefresh(() => { void load() })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.hero { background: linear-gradient(135deg, #078653, #0c624f); border-radius: 24rpx; padding: 28rpx; color: #fff; }
.hero-top { display: flex; justify-content: space-between; align-items: flex-start; }
.hero-name { font-size: 34rpx; font-weight: 700; display: block; }
.hero-role { font-size: 22rpx; opacity: 0.8; margin-top: 6rpx; display: block; }
.hero-rate { font-size: 20rpx; background: rgba(255, 255, 255, 0.18); padding: 6rpx 14rpx; border-radius: 999rpx; }
.hero-side { display: flex; flex-direction: column; align-items: flex-end; gap: 14rpx; }
.hero-edit { font-size: 22rpx; color: #fff; border-bottom: 1rpx solid rgba(255, 255, 255, 0.6); }
.campus-line { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; margin-top: 20rpx; padding-top: 20rpx; border-top: 1rpx solid rgba(255, 255, 255, 0.2); font-size: 22rpx; }
.campus-picker { flex: 1; }
.campus-value { display: block; text-align: right; }
.campus-switch { margin-left: 12rpx; font-size: 20rpx; opacity: 0.75; }
.hero-stats { display: flex; margin-top: 28rpx; }
.stat { flex: 1; }
.stat b { display: block; font-size: 32rpx; }
.stat span { display: block; font-size: 20rpx; opacity: 0.78; margin-top: 6rpx; }
.panel { background: #fff; border-radius: 20rpx; padding: 24rpx; margin-top: 20rpx; }
.panel-head { display: flex; justify-content: space-between; align-items: center; }
.panel-title { font-size: 26rpx; color: #374151; font-weight: 600; }
.panel-link { font-size: 22rpx; color: #078653; }
.panel-row { margin-top: 16rpx; display: flex; align-items: baseline; gap: 16rpx; }
.amount { font-size: 40rpx; font-weight: 700; color: #111827; }
.panel-sub { font-size: 22rpx; color: #9ca3af; }
.grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16rpx; margin-top: 20rpx; }
.entry { background: #fff; border-radius: 20rpx; padding: 24rpx 16rpx; text-align: center; }
.entry-mark { display: inline-flex; width: 64rpx; height: 64rpx; border-radius: 18rpx; background: #e5f8ec; color: #078653; font-size: 28rpx; align-items: center; justify-content: center; font-weight: 700; }
.entry-label { display: block; margin-top: 12rpx; font-size: 24rpx; color: #111827; font-weight: 600; }
.entry-note { display: block; margin-top: 4rpx; font-size: 20rpx; color: #9ca3af; }
.mini-row { display: flex; gap: 16rpx; margin-top: 20rpx; }
.mini { flex: 1; background: #fff; border-radius: 20rpx; padding: 22rpx; text-align: center; }
.mini-value { display: block; font-size: 34rpx; font-weight: 700; color: #111827; }
.mini-label { display: block; font-size: 20rpx; color: #9ca3af; margin-top: 4rpx; }
.mini.warn .mini-value { color: #d97706; }
.trend { display: flex; align-items: flex-end; gap: 8rpx; margin-top: 20rpx; }
.trend-day { flex: 1; text-align: center; }
.trend-track { display: flex; align-items: flex-end; justify-content: center; height: 90rpx; }
.trend-bar { width: 26rpx; border-radius: 8rpx 8rpx 0 0; background: linear-gradient(180deg, #34d399, #08a152); }
.trend-date { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 18rpx; }
.trend-value { display: block; color: #4b5563; font-size: 17rpx; }
.rank-row { display: flex; justify-content: space-between; align-items: center; gap: 16rpx; padding: 12rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.rank-row:last-child { border-bottom: 0; }
.rank-name { color: #374151; font-size: 24rpx; }
.rank-meta { color: #9ca3af; font-size: 21rpx; }
.leave { margin-top: 32rpx; background: #fff; color: #6b7280; border-radius: 999rpx; font-size: 26rpx; }
.page .hero{border-radius:34rpx;background:linear-gradient(128deg,#093d35,#08875d);padding:32rpx}
.page .hero-stats{border-top:1rpx solid rgba(255,255,255,.24);padding-top:24rpx}.page .grid{gap:14rpx}
.page .entry{display:flex;flex-direction:column;align-items:center;text-align:center;padding:24rpx 8rpx}
.work-icon{height:76rpx;width:76rpx;border-radius:18rpx}.page .entry-note{font-size:20rpx;color:#637970}
</style>
