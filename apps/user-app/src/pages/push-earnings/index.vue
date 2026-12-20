<template>
  <view class="push-page promo">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_referrals" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 0;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 0;" />
    </view>
    <template v-else>
    <CampusArt name="promoSky" class="promo-sky" />
    <view class="hero">
      <CampusArt name="wallet" class="wallet-art" />
      <text class="hero-label">累计地推佣金</text>
      <view class="hero-amount"><text class="cny">¥</text>{{ earnings?.wallet.total_commission || '0.00' }}</view>
      <view class="commission-summary">
        <text>本月佣金 ¥{{ earnings?.wallet.month_commission || '0.00' }}</text>
        <text>钱包可提现 ¥{{ earnings?.wallet.available_amount || '0.00' }}</text>
      </view>
      <view class="hero-stats">
        <view class="stat"><text class="num">¥{{ earnings?.wallet.pending_amount || '0.00' }}</text><text class="lab">待结算</text></view>
        <view class="stat"><text class="num">¥{{ earnings?.wallet.settled_amount || '0.00' }}</text><text class="lab">已结算</text></view>
        <view class="stat"><text class="num">{{ earnings?.level.code || 'A1' }}</text><text class="lab">当前等级</text></view>
        <button class="withdraw-btn" @tap="goWithdraw">去提现</button>
      </view>
    </view>

    <view v-if="earnings" class="card rule-card">
      <text class="card-title">当前等级规则</text>
      <view class="level-panel">
        <view class="level-badge">{{ earnings.level.code }}</view>
        <view>
          <view>{{ earnings.level.name }} · 佣金系数 ×{{ earnings.level.coefficient.toFixed(3) }}</view>
          <view>团队加成 {{ (earnings.level.team_bonus_rate * 100).toFixed(1) }}%（平台承担）</view>
        </view>
      </view>
      <text class="tiny">佣金与任务积分分开计算。结算未成功时仍显示待结算，到账前不冻结钱包余额。提交提现申请后，申请金额会冻结至审核处理。</text>
    </view>

    <view class="card">
      <text class="card-title">佣金明细</text>
      <view v-if="!earnings?.items.length" class="muted pad"><CampusArt name="ledger" class="ledger-art" />暂无佣金记录，完成交单并通过审核后会显示在这里。</view>
      <view v-for="item in earnings?.items" :key="item.id" class="item-row">
        <view class="item-main">
          <text class="item-title">{{ item.task_title || '地推推广' }}</text>
          <text class="muted">{{ formatTime(item.created_at) }} · {{ statusText(item.status) }}</text>
        </view>
        <view class="item-right">
          <text class="money">¥{{ item.commission }}</text>
          <text class="settle">{{ item.settled ? '已结算' : item.status === 'approved' ? '待结算' : '审核中' }}</text>
        </view>
      </view>
    </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { getPushEarnings, type PushEarnings } from '@/api/push'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_referrals'))
const earnings = ref<PushEarnings | null>(null)

async function load() {
  if (!modules.resolved || !moduleEnabled.value) return
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  try {
    earnings.value = await getPushEarnings(auth.accessToken)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '收益加载失败', icon: 'none' })
  }
}

function goWithdraw() { uni.navigateTo({ url: '/pages/withdraw/index' }) }
function formatTime(value: string | null) { return formatDateTime(value) }
function statusText(status: string) { return ({ pending: '审核中', approved: '已通过', rejected: '已驳回' } as Record<string, string>)[status] || status }

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})
</script>

<style scoped>
@import '../push-center/promotion.css';
.push-page { min-height: 100vh; background: #f4f6f4; padding: 12px 12px 32px; box-sizing: border-box; }
.hero { border-radius: 18px; padding: 18px; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; box-shadow: 0 8px 20px rgba(11, 191, 99, .24); }
.hero-label { font-size: 12px; opacity: .85; }
.hero-amount { font-size: 32px; font-weight: 800; margin-top: 4px; }
.cny { font-size: 18px; margin-right: 2px; }
.hero-stats { display: flex; margin-top: 16px; }
.stat { flex: 1; display: flex; flex-direction: column; }
.num { font-size: 15px; font-weight: 700; }
.lab { font-size: 11px; opacity: .8; margin-top: 2px; }
.withdraw-btn { margin-top: 16px; height: 38px; line-height: 38px; border-radius: 19px; background: #fff; color: #08a152; font-size: 13px; font-weight: 700; }
.card { background: #fff; border-radius: 16px; padding: 14px; margin-top: 12px; }
.card-title { font-size: 15px; font-weight: 700; display: block; margin-bottom: 6px; }
.muted { display: block; color: #767c85; font-size: 12px; margin-top: 4px; }
.tiny { display: block; color: #aeb3bb; font-size: 10px; margin-top: 8px; }
.rule-card { background: #f7fdf9; }
.pad { padding: 12px 0; }
.item-row { display: flex; align-items: center; padding: 10px 0; border-bottom: 1px solid #f2f4f3; }
.item-row:last-child { border-bottom: 0; }
.item-main { flex: 1; }
.item-title { font-size: 13px; font-weight: 600; }
.item-right { text-align: right; }
.money { display: block; font-size: 14px; font-weight: 800; color: #08a152; }
.settle { font-size: 10px; color: #aeb3bb; }

.wallet-art { position:absolute; right:12rpx; top:14rpx; width:256rpx; height:176rpx; mask-image:radial-gradient(ellipse,#000 52%,transparent 74%); }
.promo .hero-stats { margin-top:48rpx; }
.ledger-art { width:380rpx; height:270rpx; margin:20rpx auto; }
.promo .pad { text-align:center; }
.promo .rule-card { background:linear-gradient(120deg,#fff,#f3fcef); }
.promo .rule-card .muted { display:block; margin:16rpx 0; font-size:27rpx; }
.promo .hero .withdraw-btn { background:#fff; color:#0b7932; font-size:30rpx; font-weight:700; }


.promo .hero-stats { align-items:center; gap:8rpx; margin-top:28rpx; }
.promo .stat { min-width:0; flex-direction:column-reverse; gap:8rpx; overflow-wrap:anywhere; }
.promo .stat .num { font-size:26rpx; }
.promo .hero .withdraw-btn { margin:0; padding:0 22rpx; font-size:26rpx; height:64rpx; line-height:64rpx; }
.level-panel { display:flex; align-items:center; gap:32rpx; margin:24rpx 0; font-size:27rpx; line-height:1.9; color:#243b29; }
.level-badge { width:132rpx; line-height:122rpx; text-align:center; background:linear-gradient(150deg,#8be05b,#0d9443); border:6rpx solid #e5f59a; border-radius:30rpx 30rpx 60rpx 60rpx; color:white; font-weight:850; font-size:48rpx; }

.commission-summary { margin-top:16rpx; border-radius:16rpx; position:relative; display:flex; flex-wrap:wrap; gap:12rpx 28rpx; padding:12rpx 24rpx; font-size:24rpx; background:#fff; color:#175333; }
</style>
