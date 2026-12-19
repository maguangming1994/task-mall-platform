<template>
  <view class="page" :class="{history: recordsView}">
    <TaskHeader warm :title="recordsView ? '我的中奖记录' : '幸运大转盘'" :fallback="recordsView ? '/pages/lottery/index' : '/pages/tasks/index'" />
    <image class="lottery-scene" :src="recordsView ? '/static/task-v2/check.jpg' : '/static/task-v2/spin.jpg'" mode="aspectFill" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_lottery" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 260rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 560rpx; border-radius: 32rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
      <template v-if="!recordsView">
      <view class="hero">
        <view class="hero-grid">
          <view class="hg-cell">
            <text class="hg-lab">今日免费</text>
            <text class="hg-num">{{ userState?.free_remaining ?? 0 }}<text class="hg-unit"> 次</text></text>
          </view>
          <view class="hg-sep" />
          <view class="hg-cell">
            <text class="hg-lab">可用积分</text>
            <text class="hg-num">{{ userState?.points_available ?? 0 }}</text>
          </view>
          <view class="hg-sep" />
          <view class="hg-cell">
            <text class="hg-lab">下次消耗</text>
            <text class="hg-num small">{{ nextCostLabel }}</text>
          </view>
        </view>
      </view>

      <view class="wheel-card">
        <view class="wheel-wrap">
          <view class="pointer" />
          <view v-if="prizes.length" class="wheel" :style="{ transform: `rotate(${rotation}deg)`, background: wheelGradient }">
            <view v-for="(p, i) in prizes" :key="p.public_id" class="wheel-label" :style="labelWrapStyle(i)">
              <view class="wheel-label-inner" :style="labelInnerStyle(i)">
                <image v-if="prizes.length <= 8" class="prize-image" :src="p.image || prizeArt(p.prize_type)" mode="aspectFit" />
                <text class="wl-name">{{ shortName(p) }}</text>
              </view>
            </view>
          </view>
          <view v-else class="wheel wheel-empty"><text class="wl-empty">暂无可抽取奖项</text></view>
          <view class="spin-btn" :class="{ disabled: spinning || confirming || !activityActive || !prizes.length }" @click="spin">
            <text class="spin-btn-txt">{{ spinning ? '抽奖中' : confirming ? '确认中' : '抽奖' }}</text>
            <text class="spin-btn-sub">{{ nextCostLabel }}</text>
          </view>
        </view>
        <view v-if="activityNote" class="activity-note">{{ activityNote }}</view>
      </view>

      <view class="card pool">
        <view class="sec-title" @click="expanded = !expanded">
          <image class="link-icon" src="/static/task-v2/prize.jpg" />
          <text class="sec-h">奖品池</text><text class="sec-more">共 {{ prizes.length }} 个奖项　{{ expanded ? '⌃' : '›' }}</text>
        </view>
        <template v-if="expanded">
        <scroll-view scroll-x class="prize-scroll" v-if="prizes.length">
          <view class="prize-row">
            <view v-for="p in prizes" :key="p.public_id" class="prize-chip">
              <image v-if="p.image" class="pc-img" :src="p.image" mode="aspectFill" />
              <view v-else class="pc-img pc-ic"><image src="/static/mine/gift.svg" mode="aspectFit" style="width:52rpx;height:52rpx;vertical-align:middle;flex:none" /></view>
              <text class="pc-name">{{ p.name }}</text>
              <text class="pc-sub">{{ prizeSub(p) }}</text>
            </view>
          </view>
        </scroll-view>
        <view v-else class="empty-line">暂无启用的奖项</view>
        </template>
      </view>
      <view class="card sec-title records-link" @click="openRecords">
        <image class="link-icon" src="/static/task-v2/records.jpg" />
        <text class="sec-h">我的中奖记录</text><text class="sec-more">›</text>
      </view>
      <view v-if="config?.rule_text" class="card rule-card">
        <view class="sec-title"><text class="sec-h">活动规则</text></view>
        <text class="rule-text">{{ config.rule_text }}</text>
      </view>
      </template>
      <template v-else>
      <view class="card">
        <view class="sec-title"><text class="sec-h">我的中奖记录</text><text class="sec-more">最近 20 条</text></view>
        <view v-if="recordsError" class="empty-line" @click="loadRecords">{{ recordsError }}</view>
        <view v-else-if="loading" class="empty-line">正在加载中奖记录…</view>
        <view v-else-if="records.length" class="record-list">
          <view v-for="r in records" :key="r.public_id" class="record-item">
            <view class="ri-main">
              <image class="record-art" :src="prizeArt(r.prize_type)" mode="aspectFit" />
              <view class="ri-info">
                <text class="ri-name">{{ r.prize_snapshot?.name ?? '（奖品已删除）' }}</text>
                <text class="ri-meta">{{ formatTime(r.created_at) }} · {{ r.cost_type === 'free' ? '免费' : `${r.cost_points} 积分` }}</text>
                <view v-if="r.shipping_address" class="ri-addr">
                  <text>{{ r.shipping_address.recipient }} {{ r.shipping_address.phone }}</text>
                  <text>{{ r.shipping_address.region }} {{ r.shipping_address.detail }}</text>
                </view>
                <view v-if="r.logistics_company" class="ri-addr">
                  <text>物流：{{ r.logistics_company }} {{ r.tracking_no }}</text>
                </view>
              </view>
              <view class="ri-side">
                <text class="ri-status" :style="{ color: statusLabel(r.status).color }">{{ statusLabel(r.status).text }}</text>
                <button v-if="r.prize_type === 'coupon' && r.status === 'issued'" class="ri-btn" @click="openCoupons">去使用 ›</button>
                <button v-if="r.status === 'pending_address' || r.status === 'pending_shipment'" class="ri-btn" @click="openAddress(r)">{{ r.status === 'pending_address' ? '填地址' : '改地址' }}</button>
                <button v-else-if="r.status === 'shipped'" class="ri-btn primary" @click="confirmReceipt(r)">确认收货</button>
              </view>
            </view>
          </view>
        </view>
        <view v-else class="empty-line">还没有中奖记录，快去抽奖吧</view>
      </view>

      <button class="result-btn return-wheel" @click="returnWheel">返回转盘</button>
      </template>
    </template>

    <!-- 抽奖结果 -->
    <view v-if="result" class="mask" @click="closeResult">
      <view class="result-modal" :class="{won: result.record.prize_type !== 'none' && result.record.status === 'issued'}" @click.stop>
        <image v-if="result.record.prize_type !== 'none' && result.record.status === 'issued'" class="prize-banner" src="/static/task-v2/jackpot.jpg" mode="aspectFit" aria-label="恭喜中奖" />
        <button class="dismiss-prize" aria-label="关闭中奖结果" @click="closeResult">×</button>
        <image class="result-art" :src="result.record.prize_type === 'points' ? '/static/task-v2/gold.jpg' : prizeArt(result.record.prize_type)" mode="aspectFit" />
        <text v-if="result.record.prize_type === 'none' || result.record.status !== 'issued'" class="result-title">{{ result.record.prize_type === 'none' ? '谢谢参与' : result.record.status === 'failed' ? '发放失败' : '恭喜中奖' }}</text>
        <text class="result-prize">{{ result.record.prize_snapshot?.name ?? '—' }}</text>
        <text class="result-tip">{{ resultTip(result.record) }}</text>
        <text v-if="userState" class="result-tip">剩余免费 {{ userState.free_remaining }} 次</text>
        <button class="result-btn" @click="closeResult">{{ result.record.status === 'issued' && result.record.prize_type !== 'none' ? '收下奖励' : '知道了' }}</button>
      </view>
    </view>

    <!-- 收货地址 -->
    <view v-if="addressTarget" class="mask" @click="closeAddress">
      <view class="addr-modal" @click.stop>
        <text class="addr-title">填写收货地址</text>
        <text class="addr-sub">奖品：{{ addressTarget.prize_snapshot?.name ?? '—' }}</text>
        <view class="addr-field"><text class="af-lab">收货人</text><input class="af-input" v-model="addressForm.recipient" placeholder="姓名" maxlength="20" /></view>
        <view class="addr-field"><text class="af-lab">手机号</text><input class="af-input" v-model="addressForm.phone" placeholder="11 位手机号" type="number" maxlength="11" /></view>
        <view class="addr-field"><text class="af-lab">所在地区</text><input class="af-input" v-model="addressForm.region" placeholder="省 / 市 / 区" maxlength="60" /></view>
        <view class="addr-field"><text class="af-lab">详细地址</text><input class="af-input" v-model="addressForm.detail" placeholder="街道、门牌号等" maxlength="120" /></view>
        <view class="addr-actions">
          <button class="addr-btn ghost" @click="closeAddress">取消</button>
          <button class="addr-btn primary" :disabled="submittingAddress" @click="saveAddress">{{ submittingAddress ? '提交中…' : '保存地址' }}</button>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import TaskHeader from '@/components/TaskHeader.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, reactive, ref } from 'vue'
import { ApiError } from '@/api/http'
import {
  confirmLotteryReceipt,
  getLotteryConfig,
  getLotteryRecords,
  spinLottery,
  submitLotteryAddress,
  type LotteryConfigResponse,
  type LotteryPrize,
  type LotteryRecord,
  type LotteryShippingAddress,
  type LotteryUserState,
} from '@/api/lottery'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_lottery'))
const auth = useAuthStore()

const recordsView = ref(false)
const expanded = ref(false)
const recordsError = ref('')
onLoad(query => { recordsView.value = query?.view === 'records' })
function openRecords() { if (spinning.value) return; uni.navigateTo({ url: '/pages/lottery/index?view=records' }) }
function returnWheel() {
  const pages = getCurrentPages()
  if (pages[pages.length - 2]?.route === 'pages/lottery/index') uni.navigateBack()
  else uni.redirectTo({ url: '/pages/lottery/index' })
}
function openCoupons() { uni.navigateTo({ url: '/pages/coupons/index' }) }
function prizeArt(type: string) {
  const icon = type === 'points' ? 'stack' : type === 'coupon' ? 'voucher' : type === 'physical' ? 'gift' : 'records'
  return `/static/task-v2/${icon}.jpg`
}
const config = ref<LotteryConfigResponse | null>(null)
const userState = ref<LotteryUserState | null>(null)
const records = ref<LotteryRecord[]>([])
const loading = ref(false)
const spinning = ref(false)
const confirming = ref(false)
const rotation = ref(0)
const result = ref<{ record: LotteryRecord } | null>(null)
const addressTarget = ref<LotteryRecord | null>(null)
const addressForm = reactive<LotteryShippingAddress>({ recipient: '', phone: '', region: '', detail: '' })
const submittingAddress = ref(false)

const prizes = computed<LotteryPrize[]>(() => config.value?.prizes ?? [])
const sectorAngle = computed(() => (prizes.value.length ? 360 / prizes.value.length : 0))
const activityActive = computed(() => config.value?.activity_status === 'active')
const activityNote = computed(() => {
  const status = config.value?.activity_status
  if (status === 'not_started') return '活动尚未开始，敬请期待'
  if (status === 'ended') return '活动已结束'
  return ''
})
const nextCostLabel = computed(() => {
  const us = userState.value
  if (!us) return '—'
  if (us.free_remaining > 0) return '免费'
  return `${us.point_cost_per_spin} 积分`
})

const wheelGradient = computed(() => {
  const n = prizes.value.length
  if (!n) return '#f3f4f6'
  const colors = ['#FFE3C2', '#E7F9EF', '#D6E9FF', '#FBE2F3', '#FFF1C9', '#DCF5EF', '#EFE2FF', '#FDE2E2']
  const a = 360 / n
  const stops = prizes.value
    .map((_, i) => `${colors[i % colors.length]} ${(i * a).toFixed(3)}deg ${((i + 1) * a).toFixed(3)}deg`)
    .join(', ')
  return `conic-gradient(from 0deg, ${stops})`
})

function shortName(p: LotteryPrize): string {
  if (p.prize_type === 'points') return `${p.points_amount ?? 0} 积分`
  const name = p.name || ''
  return name.length > 5 ? `${name.slice(0, 4)}…` : name
}

function prizeSub(p: LotteryPrize): string {
  if (p.prize_type === 'points') return `${p.points_amount ?? 0} 积分`
  if (p.prize_type === 'coupon') return '优惠券'
  if (p.prize_type === 'physical') return '实物奖品'
  return '谢谢参与'
}

function labelWrapStyle(i: number): Record<string, string> {
  const a = sectorAngle.value
  const center = i * a + a / 2
  return { transform: `rotate(${center}deg)` }
}
function labelInnerStyle(i: number): Record<string, string> {
  const a = sectorAngle.value
  const center = i * a + a / 2
  return { transform: `rotate(${-center}deg)` }
}

function resultTip(record: LotteryRecord): string {
  if (record.status === 'failed') return '奖品暂未发放，请联系客服'
  switch (record.prize_type) {
    case 'points':
      return `+${record.prize_snapshot?.points_amount ?? 0} 积分已发放至账户`
    case 'coupon':
      return '优惠券已发放至账户，可在卡券中查看'
    case 'physical':
      return '请在我的中奖记录中填写收货地址'
    default:
      return '再接再厉，下次一定会中大奖！'
  }
}

function statusLabel(status: string): { text: string; color: string } {
  switch (status) {
    case 'issued':
      return { text: '已发放', color: '#08A152' }
    case 'pending_address':
      return { text: '待填地址', color: '#F2620A' }
    case 'pending_shipment':
      return { text: '待发货', color: '#F2620A' }
    case 'shipped':
      return { text: '已发货', color: '#1677FF' }
    case 'completed':
      return { text: '已完成', color: '#08A152' }
    case 'failed':
      return { text: '发放失败', color: '#FF2442' }
    default:
      return { text: status, color: '#767C85' }
  }
}

function formatTime(value: string | null | undefined): string {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

onShow(load)

async function load() {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) return navigateToLogin()
  loading.value = true
  try {
    if (recordsView.value) return await loadRecords()
    const cfg = await getLotteryConfig(auth.accessToken)
    config.value = cfg
    userState.value = cfg.user_state
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败，请稍后重试', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function loadRecords() {
  recordsError.value = ''
  try {
    const res = await getLotteryRecords(auth.accessToken, 1)
    records.value = res.data
  } catch {
    recordsError.value = '中奖记录加载失败，点击重试'
  }
}

async function spin() {
  if (spinning.value || confirming.value || !activityActive.value || !prizes.value.length || !auth.accessToken) return
  const state = userState.value
  if (!state) {
    uni.showToast({ title: '账户状态加载中，请稍后重试', icon: 'none' })
    return
  }
  const isFree = state.free_remaining > 0
  if (!isFree && state.points_available < state.point_cost_per_spin) {
    uni.showModal({
      title: '积分不足',
      content: `本次抽奖需 ${state.point_cost_per_spin} 积分，当前可用 ${state.points_available} 积分。可通过签到或完成任务赚取积分。`,
      confirmText: '去赚积分',
      cancelText: '知道了',
      success: (res) => {
        if (res.confirm) uni.navigateTo({ url: '/pages/tasks/index' })
      },
    })
    return
  }
  confirming.value = true
  const confirmed = await new Promise<boolean>((resolve) => {
    uni.showModal({
      title: isFree ? '免费抽奖' : '积分抽奖',
      content: isFree
        ? `今日还有 ${state.free_remaining} 次免费机会，本次不消耗积分。`
        : `本次将消耗 ${state.point_cost_per_spin} 积分，当前可用 ${state.points_available} 积分，抽奖后剩余 ${state.points_available - state.point_cost_per_spin} 积分。`,
      confirmText: '开始抽奖',
      cancelText: '再想想',
      success: (res) => resolve(Boolean(res.confirm)),
      fail: () => resolve(false),
    })
  })
  confirming.value = false
  if (!confirmed) return
  spinning.value = true
  try {
    const res = await spinLottery(auth.accessToken)
    userState.value = res.user_state
    const winIndex = prizes.value.findIndex(p => p.public_id === res.record.prize_public_id)
    if (winIndex < 0) {
      result.value = { record: res.record }
      spinning.value = false
      return
    }
    const a = sectorAngle.value || 1
    const center = winIndex * a + a / 2
    const targetMod = (((360 - center) % 360) + 360) % 360
    const currentMod = ((rotation.value % 360) + 360) % 360
    let delta = targetMod - currentMod
    if (delta < 0) delta += 360
    rotation.value += 5 * 360 + delta
    setTimeout(() => {
      result.value = { record: res.record }
      spinning.value = false
    }, 4200)
  } catch (error) {
    spinning.value = false
    const msg = error instanceof ApiError ? error.message : '抽奖失败，请稍后重试'
    uni.showToast({ title: msg, icon: 'none' })
  }
}

function closeResult() {
  result.value = null
}

function openAddress(record: LotteryRecord) {
  addressTarget.value = record
  const a = record.shipping_address
  addressForm.recipient = a?.recipient ?? ''
  addressForm.phone = a?.phone ?? ''
  addressForm.region = a?.region ?? ''
  addressForm.detail = a?.detail ?? ''
}

function closeAddress() {
  addressTarget.value = null
}

async function saveAddress() {
  if (!addressTarget.value || !auth.accessToken) return
  if (!addressForm.recipient.trim() || !addressForm.phone.trim() || !addressForm.region.trim() || !addressForm.detail.trim()) {
    uni.showToast({ title: '请填写完整的收货信息', icon: 'none' })
    return
  }
  if (!/^1\d{10}$/.test(addressForm.phone.trim())) {
    uni.showToast({ title: '请输入正确的手机号', icon: 'none' })
    return
  }
  submittingAddress.value = true
  try {
    const updated = await submitLotteryAddress(auth.accessToken, addressTarget.value.public_id, {
      recipient: addressForm.recipient.trim(),
      phone: addressForm.phone.trim(),
      region: addressForm.region.trim(),
      detail: addressForm.detail.trim(),
    })
    const idx = records.value.findIndex((r) => r.public_id === updated.public_id)
    if (idx >= 0) records.value[idx] = updated
    addressTarget.value = null
    uni.showToast({ title: '地址已提交，等待发货', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败，请稍后重试', icon: 'none' })
  } finally {
    submittingAddress.value = false
  }
}

async function confirmReceipt(record: LotteryRecord) {
  uni.showModal({
    title: '确认收货',
    content: '确认已收到该奖品？',
    success: async (r) => {
      if (!r.confirm || !auth.accessToken) return
      try {
        const updated = await confirmLotteryReceipt(auth.accessToken, record.public_id)
        const idx = records.value.findIndex((x) => x.public_id === updated.public_id)
        if (idx >= 0) records.value[idx] = updated
        uni.showToast({ title: '已确认收货', icon: 'success' })
      } catch (error) {
        uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请稍后重试', icon: 'none' })
      }
    },
  })
}
</script>

<style scoped>
.page { min-height: 100vh; padding: 0 0 48rpx; background: #F4F6F4; color: #191B1F; }
.hero { background: linear-gradient(135deg, #FF9A3D, #F2620A); padding: 28rpx 24rpx 80rpx; }
.hero-grid { display: flex; align-items: center; justify-content: space-around; padding: 20rpx 12rpx; border-radius: 28rpx; background: rgba(255, 255, 255, 0.16); }
.hg-cell { flex: 1; text-align: center; color: #fff; }
.hg-lab { display: block; font-size: 24rpx; opacity: 0.9; margin-bottom: 8rpx; }
.hg-num { display: block; font-size: 44rpx; font-weight: 800; line-height: 1.1; }
.hg-num.small { font-size: 30rpx; font-weight: 700; }
.hg-unit { font-size: 22rpx; font-weight: 600; }
.hg-sep { width: 2rpx; height: 56rpx; background: rgba(255, 255, 255, 0.3); }

.wheel-card { margin: -56rpx 24rpx 0; padding: 36rpx 0 28rpx; border-radius: 32rpx; background: #fff; box-shadow: 0 2rpx 4rpx rgba(23, 26, 23, 0.03), 0 12rpx 40rpx rgba(23, 26, 23, 0.06); }
.wheel-wrap { position: relative; width: 560rpx; height: 560rpx; margin: 0 auto; }
.pointer { position: absolute; top: -8rpx; left: 50%; transform: translateX(-50%); z-index: 5; width: 0; height: 0; border-left: 22rpx solid transparent; border-right: 22rpx solid transparent; border-top: 40rpx solid #FF2442; filter: drop-shadow(0 4rpx 6rpx rgba(255, 36, 66, 0.4)); }
.wheel { width: 560rpx; height: 560rpx; border-radius: 50%; border: 8rpx solid #FFD9A8; box-sizing: border-box; transition: transform 4s cubic-bezier(0.17, 0.67, 0.16, 0.99); position: relative; overflow: hidden; }
.wheel-empty { display: flex; align-items: center; justify-content: center; background: #f3f4f6; }
.wl-empty { font-size: 26rpx; color: #AEB3BB; }
.wheel-label { position: absolute; left: 50%; top: 50%; width: 0; height: 0; }
.wheel-label-inner { position: absolute; left: 50%; top: -172rpx; width: 168rpx; margin-left: -84rpx; text-align: center; }
.wl-name { display: block; font-size: 22rpx; font-weight: 700; color: #5a3d1a; line-height: 1.25; }
.spin-btn { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 4; width: 156rpx; height: 156rpx; border-radius: 50%; background: linear-gradient(135deg, #FFB057, #F2620A); color: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; box-shadow: 0 10rpx 24rpx rgba(242, 98, 10, 0.45); border: 0; }
.spin-btn::after { border: 0; }
.spin-btn-txt { font-size: 36rpx; font-weight: 800; line-height: 1; }
.spin-btn-sub { margin-top: 6rpx; font-size: 20rpx; opacity: 0.92; }
.spin-btn.disabled { background: #d6d8dc; color: #8a8f99; box-shadow: none; }
.activity-note { margin: 20rpx 28rpx 0; padding: 16rpx 22rpx; border-radius: 18rpx; background: #FFF4E6; color: #B25B00; font-size: 24rpx; text-align: center; }

.card { margin: 20rpx 24rpx 0; padding-bottom: 16rpx; border-radius: 28rpx; background: #fff; overflow: hidden; box-shadow: 0 2rpx 4rpx rgba(23, 26, 23, 0.03), 0 10rpx 32rpx rgba(23, 26, 23, 0.04); }
.sec-title { display: flex; align-items: center; justify-content: space-between; padding: 26rpx 28rpx 16rpx; }
.sec-h { display: flex; align-items: center; font-size: 30rpx; font-weight: 700; }
.sec-h::before { content: ""; width: 8rpx; height: 28rpx; margin-right: 14rpx; border-radius: 4rpx; background: #F2620A; }
.sec-more { font-size: 24rpx; color: #AEB3BB; }
.empty-line { padding: 36rpx 0; text-align: center; font-size: 26rpx; color: #AEB3BB; }

.prize-scroll { white-space: nowrap; padding: 4rpx 20rpx 20rpx; }
.prize-row { display: inline-flex; gap: 16rpx; }
.prize-chip { display: inline-flex; flex-direction: column; align-items: center; width: 168rpx; padding: 18rpx 10rpx; border-radius: 20rpx; background: #F7F9F8; }
.pc-img { width: 88rpx; height: 88rpx; border-radius: 50%; background: #FFE3C2; }
.pc-ic { display: flex; align-items: center; justify-content: center; font-size: 44rpx; }
.pc-name { margin-top: 12rpx; font-size: 24rpx; font-weight: 700; color: #191B1F; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pc-sub { margin-top: 4rpx; font-size: 20rpx; color: #767C85; }

.record-list { padding: 0 28rpx 8rpx; }
.record-item { padding: 22rpx 0; border-bottom: 2rpx solid #F1F3F2; }
.record-item:last-child { border-bottom: 0; }
.ri-main { display: flex; align-items: flex-start; justify-content: space-between; gap: 16rpx; }
.ri-info { flex: 1; min-width: 0; }
.ri-name { display: block; font-size: 28rpx; font-weight: 700; color: #191B1F; }
.ri-meta { display: block; margin-top: 6rpx; font-size: 22rpx; color: #AEB3BB; }
.ri-addr { margin-top: 8rpx; font-size: 22rpx; color: #767C85; line-height: 1.5; }
.ri-addr text { display: block; }
.ri-side { display: flex; flex-direction: column; align-items: flex-end; gap: 10rpx; flex-shrink: 0; }
.ri-status { font-size: 24rpx; font-weight: 700; }
.ri-btn { height: 56rpx; margin: 0; padding: 0 22rpx; border-radius: 28rpx; background: #FFF1E6; color: #F2620A; font-size: 24rpx; font-weight: 700; line-height: 52rpx; border: 0; }
.ri-btn.primary { background: linear-gradient(135deg, #12D978, #08A152); color: #fff; }
.ri-btn::after { border: 0; }

.rule-card { padding-bottom: 28rpx; }
.rule-text { display: block; padding: 0 28rpx; font-size: 26rpx; line-height: 1.7; color: #3A3D43; white-space: pre-wrap; }

.mask { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.5); display: flex; align-items: center; justify-content: center; z-index: 999; }
.result-modal { width: 560rpx; padding: 48rpx 40rpx 36rpx; border-radius: 32rpx; background: #fff; text-align: center; }
.result-emoji { display: block; font-size: 80rpx; }
.result-title { display: block; margin-top: 12rpx; font-size: 34rpx; font-weight: 800; color: #191B1F; }
.result-prize { display: block; margin-top: 16rpx; font-size: 40rpx; font-weight: 800; color: #F2620A; }
.result-tip { display: block; margin-top: 14rpx; font-size: 24rpx; color: #767C85; line-height: 1.6; }
.result-btn { margin-top: 32rpx; height: 84rpx; border-radius: 42rpx; background: linear-gradient(135deg, #FF9A3D, #F2620A); color: #fff; font-size: 30rpx; font-weight: 800; line-height: 80rpx; border: 0; }
.result-btn::after { border: 0; }

.addr-modal { width: 600rpx; padding: 36rpx 32rpx 28rpx; border-radius: 28rpx; background: #fff; }
.addr-title { display: block; font-size: 32rpx; font-weight: 800; color: #191B1F; }
.addr-sub { display: block; margin-top: 6rpx; font-size: 24rpx; color: #767C85; }
.addr-field { display: flex; align-items: center; margin-top: 20rpx; padding: 0 22rpx; height: 84rpx; border-radius: 16rpx; background: #F7F9F8; }
.af-lab { width: 140rpx; font-size: 26rpx; color: #767C85; flex-shrink: 0; }
.af-input { flex: 1; font-size: 28rpx; color: #191B1F; }
.addr-actions { display: flex; gap: 16rpx; margin-top: 28rpx; }
.addr-btn { flex: 1; height: 80rpx; border-radius: 40rpx; font-size: 28rpx; font-weight: 700; line-height: 76rpx; border: 0; }
.addr-btn.ghost { background: #F1F3F2; color: #767C85; }
.addr-btn.primary { background: linear-gradient(135deg, #FF9A3D, #F2620A); color: #fff; }
.addr-btn::after { border: 0; }
.page{background:linear-gradient(#fff2c9,#ffb34e 70%,#ffe4b9);padding-bottom:calc(48rpx + env(safe-area-inset-bottom))}
.page.history{background:linear-gradient(#e6f9ed,#fff7e8)}
.lottery-scene{display:block;width:100%;height:315rpx;mask-image:linear-gradient(transparent,black 10%,black 92%,transparent)}
.history .lottery-scene{height:184rpx}
.hero{background:none;position:relative;padding:0 32rpx;margin-top:-22rpx}
.hero-grid{background:#fffae9eb;border:3rpx solid #fff;box-shadow:0 6rpx 19rpx #ce6c1420}
.hg-cell .hg-lab{color:#663412;font-weight:650;font-size:26rpx}
.hg-cell .hg-num{color:#ef5c00}
.hg-sep{background:#ffd798}
.wheel-card{background:none;box-shadow:none;margin:0;padding:48rpx 0}
.wheel-wrap,.wheel{width:622rpx;height:622rpx}
.wheel-wrap{border-radius:50%;box-shadow:0 0 0 10rpx #ffbd24,0 0 0 16rpx #fff3a6,0 22rpx 36rpx #c96805a1}
.wheel-wrap::after{content:'';position:absolute;inset:-12rpx;border-radius:50%;border:10rpx dotted #fff8cc;pointer-events:none}
.wheel{border:10rpx solid #ff940e}
.wheel-label-inner{top:-204rpx;transform-origin:50% 0}
.prize-image{width:85rpx;height:59rpx;margin-top:-38rpx;mix-blend-mode:multiply;mask-image:radial-gradient(ellipse,#000 54%,transparent 73%)}
.wl-name{font-size:25rpx;font-weight:800}
.spin-btn{width:187rpx;height:187rpx;border:10rpx solid #ffd157;background:radial-gradient(circle at 42% 26%,#ffb537,#ff4a00 72%);box-shadow:0 5rpx 16rpx #df4a09aa,inset 0 0 16rpx #fff8b6}
.pointer{top:-18rpx;border-top-width:69rpx}
.pool,.records-link,.history .card,.rule-card{background:linear-gradient(120deg,#fffefa,#fff4df);border:3rpx solid #fff;box-shadow:0 8rpx 16rpx #bd6b1218}
.pool,.records-link{padding:0}
.pool .sec-title,.records-link{display:flex;align-items:center;justify-content:flex-start;gap:22rpx;padding:17rpx 30rpx}
.link-icon{width:66rpx;height:66rpx;mix-blend-mode:multiply}
.sec-more{margin-left:auto}
.history .card{position:relative;margin-top:-12rpx}
.ri-main{align-items:center}
.record-art{width:104rpx;height:78rpx;mix-blend-mode:multiply}
.ri-info{flex:1}
.ri-name{color:#f26709;font-size:32rpx}
.result-modal{background:radial-gradient(#fffef8,#fff0cc);border:7rpx solid #ffba44;border-radius:48rpx;box-shadow:0 0 38rpx #ffaf4966;max-width:84vw;box-sizing:border-box}
.result-art{width:230rpx;height:146rpx;mix-blend-mode:multiply}
.result-title{font-size:42rpx;color:#ea5700}
.result-prize{font-size:55rpx;overflow-wrap:anywhere}
.result-btn{background:linear-gradient(110deg,#00d87b,#00a343);font-size:34rpx}
.return-wheel{margin:42rpx 32rpx 0}
.result-art{mask-image:radial-gradient(ellipse,#000 52%,transparent 73%)}
.page:not(.history) .lottery-scene{height:290rpx}
.wheel-card{padding:37rpx 0 25rpx}
.pool .sec-title,.records-link{padding-block:12rpx}
.wl-name{white-space:nowrap}

.result-modal { position:relative; }
.result-modal.won { margin-top:116rpx; padding-top:86rpx; display:flex; flex-direction:column; align-items:center; }
.prize-banner { position:absolute; width:108%; height:264rpx; left:-4%; top:-188rpx; mask-image:radial-gradient(ellipse 60% 60%,#000 58%,transparent 90%); }
.dismiss-prize { position:absolute; top:-100rpx; right:-22rpx; width:66rpx; height:66rpx; line-height:58rpx; border-radius:50%; border:2rpx solid #fff; background:#5032186b; color:white; font-size:44rpx; padding:0; }
.result-modal.won .result-prize { order:-1; margin:0 0 10rpx; }
.result-modal.won .result-btn { width:100%; }
.history .ri-status { padding:8rpx 16rpx; border-radius:28rpx; background:#eff8ee; }
.history .ri-meta { font-size:23rpx; color:#76634f; }
.history .ri-name { overflow-wrap:anywhere; }
.history .ri-info { min-width:0; }

</style>
