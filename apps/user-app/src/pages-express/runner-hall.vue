<template>
  <view v-if="modules.resolved && !moduleEnabled" class="page">
    <ModulePlaceholder code="module_rider" />
  </view>
  <view v-else class="page pickup-surface">
    <CampusArt v-if="loading || runnerStatus === 'active'" class="parcel-scene" name="parcelSky" />
    <view v-if="loading" class="empty">加载中…</view>
    <button v-else-if="loadFailed" class="notice-btn" @tap="load()">加载失败，点击重试</button>
    <template v-else>
      <view v-if="runnerStatus !== 'active'" class="notice">
        <CampusArt name="delivery" class="delivery-art" />
        <text class="notice-title">{{ runnerStatus === 'pending' ? '跑腿申请审核中' : runnerStatus === 'suspended' ? '跑腿资格已暂停' : runnerStatus === 'rejected' ? '跑腿申请未通过' : '还不是跑腿员' }}</text>
        <template v-if="runnerStatus === 'suspended'">
          <text v-if="reason" class="notice-desc">暂停原因：{{ reason }}</text>
          <text class="notice-desc">请联系客服申请复核，由校区管理员恢复资格。</text>
          <button class="notice-btn" @tap="contactSupport">联系客服</button>
        </template>
        <template v-else>
        <text class="notice-desc">{{ runnerStatus === 'rejected' ? reason || '可修改资料后重新申请。' : '通过认证后即可抢单赚取酬劳' }}</text>
        <view class="onboarding">
          <view><CampusArt name="applyForm" class="join-art" />提交资料</view>→
          <view><CampusArt name="passed" class="join-art" />资格审核</view>→
          <view><CampusArt name="routeCar" class="join-art" />开始抢单</view>
        </view>
        <button class="notice-btn" @tap="goApply">{{ runnerStatus === 'pending' ? '查看申请进度' : runnerStatus === 'rejected' ? '修改资料并重新申请' : '申请成为跑腿员' }}</button>
        </template>
      </view>
      <template v-else>
        <view class="runner-label"><text class="certified">✓</text>已认证</view>
        <view class="filters">
          <view v-for="opt in sorts" :key="opt.code" :class="['chip',{active:sort === opt.code}]" @tap="changeSort(opt.code)">{{ opt.label }}</view>
        </view>
        <view v-if="orders.length === 0"  class="empty">暂无待接单需求，稍后再来看看。</view>
        <view v-else class="list">
          <view v-for="order in orders" :key="order.id" class="card">
            <view class="trip">
              <ParcelRoute :order="order" hall />
              <view class="package-tag">
                <CampusArt class="package-icon" name="parcelBox" />
                <text>包裹 · {{ order.package_count }}件</text>
              </view>
            </view>
            <view class="deadline">
              <CampusArt name="deadline" class="time-icon" />
              <text>{{ order.expected_at ? order.expected_at.slice(0,16).replace('T',' ') + ' 前送达' : '送达时间不限' }}</text>
              <text class="reward">¥{{ expressMoney(order.reward_cents) }}</text>
            </view>
            <button class="accept" :loading="busyId === order.id" :disabled="busyId === order.id" @tap="accept(order.id)">立即接单</button>
          </view>
        </view>
        <button v-if="hasMore" class="notice-btn" :loading="fetching" :disabled="fetching" @tap="load(true)">加载更多</button>
        <view v-if="orders.length" class="hall-note">ⓘ　接单后可在「我的跑腿」查看取件码和联系方式。</view>
      </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import ParcelRoute from './ParcelRoute.vue'
import CampusArt from '@/components/CampusArt.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  acceptExpressPickupOrder,
  expressMoney,
  getExpressPickupRunnerProfile,
  listRunnerHall,
  type RunnerHallItem,
} from '@/api/express-pickup'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const orders = ref<RunnerHallItem[]>([])
const sorts = [{ code:'all',label:'全部订单' },{ code:'time',label:'最早送达' },{ code:'fee',label:'酬劳最高' }]
const sort = ref('all')
const hasMore = ref(false)
const fetching = ref(false)
let page = 0
let sequence = 0
function changeSort(code: string) {
  if (sort.value === code) return
  sort.value = code
  void load()
}
const reason = ref('')
const loadFailed = ref(false)
const contactSupport = () => uni.navigateTo({ url: '/pages/support/index?panel=contact' })
const runnerStatus = ref<string>('none')
const loading = ref(false)
const busyId = ref<string | null>(null)

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async (append = false) => {
  if (!auth.accessToken) {
    // 登录成功后回到跑腿大厅，避免丢失回跳。
    navigateToLogin('/pages-express/runner-hall')
    return
  }
  loadFailed.value = false
  if (append && fetching.value) return
  const current = ++sequence
  const next = append ? page + 1 : 1
  fetching.value = true
  loading.value = !append
  try {
    const profile = await getExpressPickupRunnerProfile(auth.accessToken)
    if (current !== sequence) return
    reason.value = profile.runner?.reject_reason || ''
    runnerStatus.value = profile.runner?.status ?? 'none'
    if (runnerStatus.value === 'active') {
      const hall = await listRunnerHall(auth.accessToken, sort.value, next)
      if (current !== sequence) return
      const seen = new Set(orders.value.map(order => order.id))
      orders.value = append ? [...orders.value, ...hall.items.filter(item => !seen.has(item.id))] : hall.items
      page = next
      hasMore.value = hall.has_more
    } else orders.value = []
  } catch (error) {
    if (current !== sequence) return
    loadFailed.value = !append
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    if (current === sequence) loading.value = fetching.value = false
  }
}

const accept = async (id: string) => {
  if (!auth.accessToken) return
  busyId.value = id
  try {
    await acceptExpressPickupOrder(auth.accessToken, id)
    toast('接单成功，请尽快取件')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '接单失败')
  } finally {
    busyId.value = null
  }
}

const goApply = () => uni.navigateTo({ url: '/pages-express/runner-apply' })

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_rider'))

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void load()
})
</script>

<style scoped>
@import './pickup.css';
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.notice { background: #fff; border-radius: 20rpx; padding: 40rpx 32rpx; display: flex; flex-direction: column; align-items: center; }
.notice-title { font-size: 30rpx; font-weight: 600; color: #111827; }
.notice-desc { font-size: 24rpx; color: #6b7280; margin-top: 12rpx; text-align: center; line-height: 1.6; }
.notice-btn { margin-top: 24rpx; background: #20a94c; color: #fff; border-radius: 999rpx; font-size: 28rpx; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.card { background: #fff; border-radius: 20rpx; padding: 24rpx; }
.card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12rpx; }
.card-no { font-size: 26rpx; color: #111827; font-weight: 600; }
.reward { font-size: 32rpx; color: #ef4444; font-weight: 700; }
.row { display: flex; font-size: 24rpx; margin-top: 6rpx; }
.label { width: 72rpx; color: #9ca3af; }
.value { flex: 1; color: #374151; }
.accept { margin-top: 20rpx; background: #20a94c; color: #fff; border-radius: 999rpx; font-size: 28rpx; }

.pickup-surface .notice { margin:0 -20rpx; padding:0 0 54rpx; text-align:center; border-radius:0 0 32rpx 32rpx; overflow:hidden; }
.delivery-art { width:100%; height:620rpx; }
.notice .notice-title { font-size:55rpx; font-weight:800; margin:22rpx 0; }
.notice .notice-desc { padding:0 36rpx; color:#415449; font-size:26rpx; }
.onboarding { display:flex; justify-content:space-evenly; align-items:center; font-size:28rpx; color:#145a2c; width:100%; margin:40rpx 0; }
.join-art { width:160rpx; height:152rpx; margin-bottom:10rpx; }
.notice .notice-btn { width:90%; font-size:32rpx; }
.runner-label { background:#dcf8e5; padding:24rpx 32rpx; color:#147537; font-size:32rpx; font-weight:750; border-radius:24rpx; }
.pickup-surface .reward { color:#db580a; font-size:36rpx; }


.pickup-surface .parcel-scene { height:160rpx; }
.runner-label { display:flex; align-items:center; gap:14rpx; background:linear-gradient(105deg,#effdf4,#d6f8e3); color:#17291c; }
.certified { background:#20b549; color:white; width:48rpx; text-align:center; line-height:48rpx; border-radius:50%; }
.trip,.deadline,.package-tag { display:flex; align-items:center; gap:12rpx; }
.trip { align-items:flex-start; }
.package-tag { max-width:40%; padding:10rpx 14rpx; font-size:23rpx; background:#effaf1; color:#285638; border-radius:20rpx; overflow-wrap:anywhere; }
.package-icon,.time-icon { width:40rpx; height:40rpx; mix-blend-mode:multiply; }
.deadline { margin-top:14rpx; font-size:25rpx; color:#506157; }
.deadline .reward { margin-left:auto; font-size:42rpx; font-weight:800; color:#f46112; }
.pickup-surface .accept { line-height:78rpx; margin-top:16rpx; }
.hall-note { padding:22rpx; margin-top:28rpx; border-radius:20rpx; background:#e7f9eb; color:#26412c; font-size:24rpx; }
.notice .notice-btn { line-height:98rpx; font-size:36rpx; }
.notice .notice-desc { font-size:30rpx; }
.onboarding { margin:58rpx 0; }


.pickup-surface .filters .chip { font-size:28rpx; padding:16rpx 6rpx; }
.join-art { border-radius:28rpx; }

</style>
