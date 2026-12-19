<template>
  <view class="push-page promo">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_referrals" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 0;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 0;" />
    </view>
    <template v-else>
    <CampusArt name="promoSky" class="promo-sky" />
    <view class="tabs">
      <view :class="['tab', tab === 'positions' ? 'on' : '']" @tap="switchList('positions')">我的推广位</view>
      <view :class="['tab', tab === 'submissions' ? 'on' : '']" @tap="switchList('submissions')" >交单记录</view>
    </view>

    <view v-if="loading" class="tip">加载中…</view>
    <view v-else-if="loadError" class="empty" @tap="load">{{ loadError }}，点击重试</view>

    <template v-else-if="tab === 'positions'">
      <view v-if="!positions.length" class="empty">
        <text class="empty-title">还没有领取推广位</text>
        <text class="empty-desc">先去推广任务列表领取一个推广位，再回来交单。</text>
        <button class="primary-btn" @tap="goTasks">去领取推广位</button>
      </view>
      <view v-for="position in positions" :key="position.id" class="card claimed-slot">
        <CampusArt class="slot-art" :name="pushArtwork(position.task?.title)" />
        <view class="card-head">
          <text class="card-title">{{ position.task?.title || '推广任务' }}</text>
          <text :class="['status', isExpired(position) ? '' : 'active']">{{ positionLabel(position, isExpired(position)) }}</text>
        </view>
        <text class="keyword">关键词：{{ position.keyword || '未填写' }}</text>
        <text class="muted">领取　{{ formatTime(position.claimed_at) }}</text>
        <text class="muted">截止　{{ positionDeadline(position) ? formatTime(positionDeadline(position)) : '不限' }}</text>
        <text v-if="position.latest_submission?.status === 'pending'" class="muted">交单状态：待审核</text>
        <text v-else-if="position.latest_submission?.status === 'approved'" class="muted">交单状态：已通过</text>
        <text v-else-if="position.latest_submission?.status === 'rejected'" class="reject">上次未通过：{{ position.latest_submission.reject_reason || '凭证不符合要求' }}</text>
        <text class="unit">单价　<text class="money">¥{{ position.task?.reward_amount || '0.00' }}</text></text>
        <view v-if="!isExpired(position) && !isSubmitted(position)" class="card-foot">
          <view class="foot-actions">
            <button class="ghost-mini" @tap="releasePosition(position)">放弃</button>
            <button class="primary-mini" @tap="goSubmit(position)">
              {{ position.latest_submission?.status === 'rejected' ? '重新交单' : '去交单' }}
            </button>
          </view>
        </view>
      </view>
    </template>

    <template v-else>
      <view v-if="!submissions.length" class="empty">
        <text class="empty-title">还没有交单记录</text>
        <text class="empty-desc">完成推广后上传凭证，审核通过即会计入佣金。</text>
      </view>
      <view v-for="submission in submissions" :key="submission.id" class="card">
        <view class="card-head">
          <text class="card-title">{{ submission.task?.title || '地推交单' }}</text>
          <text :class="['status', submission.status === 'approved' ? 'active' : submission.status === 'rejected' ? 'rejected' : '']">{{ statusText(submission.status) }}</text>
        </view>
        <text class="muted">{{ formatTime(submission.created_at) }} 提交 · {{ submission.level_code }} 等级</text>
        <text v-if="submission.status === 'approved'" class="muted">佣金 ¥{{ submission.commission }} · {{ submission.settled ? '已结算' : '待结算' }}</text>
        <text v-if="submission.status === 'rejected'" class="reject">驳回原因：{{ submission.reject_reason || '凭证不符合要求' }}</text>
      </view>
    </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { pushArtwork } from '@/utils/pushArtwork'
import { usePushPositionClock } from '@/composables/usePushPositionClock'
import { positionLabel, positionDeadline, positionUnavailable } from '@/utils/pushPosition'
import CampusArt from '@/components/CampusArt.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { listPushPositions, listPushSubmissions, releasePushPosition, type PushPosition, type PushSubmission } from '@/api/push'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatDateTime } from '@/utils/dateTime'

const now = usePushPositionClock()
const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_referrals'))
const tab = ref<'positions' | 'submissions'>('positions')
const positions = ref<PushPosition[]>([])
const submissions = ref<PushSubmission[]>([])
const loading = ref(false)
const loadError = ref('')
let requestId = 0

async function load() {
  if (!modules.resolved || !moduleEnabled.value) return
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  const current = ++requestId
  const target = tab.value
  loading.value = true
  loadError.value = ''
  try {
    if (target === 'positions') {
      const result = await listPushPositions(auth.accessToken)
      if (current === requestId) positions.value = result.items
    } else {
      const result = await listPushSubmissions(auth.accessToken)
      if (current === requestId) submissions.value = result.items
    }
  } catch {
    if (current === requestId) loadError.value = target === 'positions' ? '推广位加载失败' : '交单记录加载失败'
  } finally {
    if (current === requestId) loading.value = false
  }
}

function switchList(target: 'positions' | 'submissions') {
  tab.value = target
  void load()
}
function goTasks() { uni.navigateTo({ url: '/pages/push-tasks/index' }) }
function goSubmit(position: PushPosition) {
  if (positionUnavailable(position, Date.now()) || isSubmitted(position)) return
  uni.navigateTo({ url: `/pages/push-submit/index?id=${encodeURIComponent(position.id)}` })
}
function releasePosition(position: PushPosition) {
  uni.showModal({
    title: '放弃推广位',
    content: '放弃后该推广位名额会退回，需重新领取。',
    success: async (result) => {
      if (!result.confirm || positionUnavailable(position, Date.now())) return
      try {
        const released = await releasePushPosition(auth.accessToken!, position.id)
        uni.showToast({ title: positionLabel(released, false), icon: 'none' })
        await load()
      } catch (error) {
        uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' })
      }
    },
  })
}
function formatTime(value: string | null) { return formatDateTime(value) }
function isExpired(position: PushPosition) {
  return positionUnavailable(position, now.value)
}
function isSubmitted(position: PushPosition) {
  return position.latest_submission?.status === 'pending' || position.latest_submission?.status === 'approved'
}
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
.tabs { display: flex; gap: 8px; margin-bottom: 12px; }
.tab { padding: 7px 16px; border-radius: 16px; background: #fff; color: #767c85; font-size: 12px; }
.tab.on { background: #e7f9ef; color: #08a152; font-weight: 700; }
.tip { text-align: center; color: #aeb3bb; font-size: 12px; padding: 40px 0; }
.empty { background: #fff; border-radius: 16px; padding: 28px 18px; display: flex; flex-direction: column; align-items: center; gap: 6px; }
.empty-title { font-size: 15px; font-weight: 700; }
.empty-desc { font-size: 12px; color: #767c85; text-align: center; }
.primary-btn { margin-top: 8px; height: 40px; line-height: 40px; padding: 0 22px; border-radius: 20px; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 13px; font-weight: 700; }
.card { background: #fff; border-radius: 16px; padding: 14px; margin-bottom: 10px; }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.card-title { font-size: 14px; font-weight: 700; }
.status { font-size: 11px; color: #aeb3bb; background: #f4f6f4; border-radius: 4px; padding: 2px 6px; }
.status.active { color: #08a152; background: #e7f9ef; }
.status.rejected { color: #b91c1c; background: #fff5f5; }
.muted { display: block; color: #767c85; font-size: 12px; margin-top: 6px; }
.reject { display: block; color: #b91c1c; font-size: 12px; margin-top: 6px; }
.card-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 12px; padding-top: 10px; border-top: 1px solid #f2f4f3; }
.foot-actions { display: flex; gap: 8px; }
.ghost-mini { height: 30px; line-height: 30px; padding: 0 14px; border-radius: 15px; background: #f4f6f4; color: #767c85; font-size: 12px; font-weight: 700; }
.money { font-size: 12px; color: #f2620a; font-weight: 700; }
.primary-mini { height: 30px; line-height: 30px; padding: 0 16px; border-radius: 15px; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 12px; font-weight: 700; }

.promo .claimed-slot { position:relative; padding-left:212rpx; min-height:226rpx; }
.slot-art { position:absolute; left:16rpx; top:28rpx; width:178rpx; height:160rpx; border-radius:20rpx; }
.promo .card-foot { flex-wrap:wrap; gap:12rpx; }
.promo .foot-actions { gap:12rpx; }
.promo .card .muted { display:block; margin-top:12rpx; }
.promo .card .status { white-space:nowrap; }


.promo .claimed-slot { padding-left:242rpx; min-height:250rpx; }
.slot-art { left:14rpx; width:210rpx; height:200rpx; top:50%; transform:translateY(-50%); }
.keyword { display:inline-block; background:#eaf8e8; color:#176134; padding:8rpx 14rpx; margin-top:14rpx; border-radius:12rpx; font-size:24rpx; overflow-wrap:anywhere; }
.claimed-slot .unit { display:block; margin-top:14rpx; color:#58665d; font-size:24rpx; }
.promo .claimed-slot .card-foot { padding-top:16rpx; margin-top:14rpx; }
.foot-actions { width:100%; }
.foot-actions button { flex:1; margin:0; padding:0 6rpx; height:68rpx; line-height:68rpx; border-radius:38rpx; }

</style>
