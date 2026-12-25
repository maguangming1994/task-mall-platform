<template>
  <view class="push-page promo">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_referrals" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 0;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 0;" />
    </view>
    <template v-else>
    <CampusArt name="promoSky" class="promo-sky" />
    <view v-if="loading" class="tip">加载中…</view>
    <view v-else-if="detail" class="wrap">
      <view class="hero">
        <CampusArt class="poster-art" :name="pushArtwork(detail.task.title)" />
        <text class="title">{{ detail.task.title }}</text>
        <view class="reward-row">
          <text class="reward">¥{{ detail.task.reward_amount }}</text>
          <text class="reward-label">/ 单（按等级系数结算）</text>
        </view>
        <view class="chips">
          <text class="chip">剩余 {{ detail.task.remaining === null ? '不限' : detail.task.remaining }}</text>
          <text class="chip">每人限领 {{ detail.task.per_user_limit }} 次</text>
          <text v-if="detail.task.ends_at" class="chip">{{ formatDate(detail.task.ends_at) }} 截止</text>
        </view>
      </view>

      <view class="card">
        <text class="card-title">任务说明</text>
        <text class="desc">{{ detail.task.description || '按运营要求完成校园推广，提交现场凭证等待审核。' }}</text>
      </view>

      <view class="card">
        <text class="card-title">我的推广位</text>
        <view v-if="!detail.my_positions.length" class="muted">还没有领取推广位</view>
        <view v-for="position in detail.my_positions" :key="position.id" class="position-row" @tap="openPositionRow(position)">
          <view class="pos-main">
            <text class="pos-status">{{ positionStatus(position) }}</text>
            <text class="muted">{{ position.keyword || '未填写推广关键词' }} · {{ formatDate(position.claimed_at) }} 领取</text>
          </view>
          <text v-if="!isPositionExpired(position)" class="arrow">›</text>
        </view>
      </view>

      <view class="bottom-bar">
        <button v-if="!detail.is_member" class="primary-btn" @tap="goJoin">先加入团队</button>
        <button v-else-if="activePosition?.latest_submission?.status === 'pending'" class="primary-btn" disabled>待审核</button>
        <button v-else-if="activePosition?.latest_submission?.status === 'approved'" class="primary-btn" disabled>已通过</button>
        <button v-else-if="activePosition" class="primary-btn" @tap="openPosition(activePosition.id)">
          {{ activePosition.latest_submission?.status === 'rejected' ? '重新交单' : '去交单' }}
        </button>
        <button v-else class="primary-btn" :disabled="!canClaim" @tap="claim">{{ claimLabel }}</button>
      </view>
    </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { pushArtwork } from '@/utils/pushArtwork'
import CampusArt from '@/components/CampusArt.vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { claimPushPosition, getPushTask, type PushPosition, type PushTask } from '@/api/push'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatDate as formatBeijingDate } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_referrals'))
const taskId = ref('')
const detail = ref<{ task: PushTask; is_member: boolean; my_positions: PushPosition[] } | null>(null)
const loading = ref(false)

const activePosition = computed(() => detail.value?.my_positions.find((item) => !isPositionExpired(item)))
const canClaim = computed(() => {
  if (!detail.value) return false
  if (detail.value.task.status !== 'published') return false
  if (detail.value.task.starts_at !== null && new Date(detail.value.task.starts_at).getTime() > Date.now()) return false
  if (detail.value.task.ends_at !== null && new Date(detail.value.task.ends_at).getTime() <= Date.now()) return false
  if (detail.value.task.remaining !== null && detail.value.task.remaining <= 0) return false
  const activeCount = detail.value.my_positions.filter((item) => !isPositionExpired(item)).length
  return activeCount < detail.value.task.per_user_limit
})
const claimLabel = computed(() => {
  const current = detail.value
  if (!current) return '暂不可领取'
  if (current.task.status !== 'published') return '任务已关闭'
  if (current.task.starts_at !== null && new Date(current.task.starts_at).getTime() > Date.now()) {
    return `${formatDate(current.task.starts_at)} 开始`
  }
  if (current.task.ends_at !== null && new Date(current.task.ends_at).getTime() <= Date.now()) return '任务已结束'
  if (current.task.remaining !== null && current.task.remaining <= 0) return '名额已领完'
  const activeCount = current.my_positions.filter((item) => !isPositionExpired(item)).length
  if (activeCount >= current.task.per_user_limit) return '已达限领次数'
  return '领取推广位'
})

function isPositionExpired(position: PushPosition) {
  if (position.status !== 'active') return true
  const deadline = position.expires_at || detail.value?.task.ends_at || null
  return deadline !== null && new Date(deadline).getTime() <= Date.now()
}
function positionStatus(position: PushPosition) { return isPositionExpired(position) ? '已过期' : '进行中' }

async function load() {
  if (!modules.resolved || !moduleEnabled.value) return
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!taskId.value) return
  loading.value = !detail.value
  try {
    detail.value = await getPushTask(auth.accessToken, taskId.value)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '任务加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function claim() {
  if (!auth.accessToken || !detail.value) return
  const result = await uni.showModal({ title: '填写推广关键词', editable: true, placeholderText: '如：快手极速版校园拉新', content: '' })
  if (!result.confirm) return
  try {
    const position = await claimPushPosition(auth.accessToken, taskId.value, result.content || undefined)
    uni.showToast({ title: '推广位已领取', icon: 'success' })
    detail.value.my_positions.unshift(position)
    openPosition(position.id)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '领取失败', icon: 'none' })
  }
}

function openPosition(id: string) {
  uni.navigateTo({ url: `/pages/push-positions/index?highlight=${encodeURIComponent(id)}` })
}
function openPositionRow(position: PushPosition) {
  if (isPositionExpired(position)) return
  openPosition(position.id)
}
function goJoin() { uni.navigateTo({ url: '/pages/push-my-team/index' }) }
function formatDate(value: string | null) { return formatBeijingDate(value) }

onLoad((options) => { taskId.value = String(options?.id || '') })
onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})
</script>

<style scoped>
@import '../push-center/promotion.css';
.push-page { min-height: 100vh; background: #f4f6f4; padding: 12px 12px 90px; box-sizing: border-box; }
.wrap { display: flex; flex-direction: column; gap: 12px; }
.tip { text-align: center; color: #aeb3bb; font-size: 12px; padding: 40px 0; }
.hero { background: #fff; border-radius: 16px; padding: 18px; display: flex; flex-direction: column; align-items: center; }
.cover { width: 60px; height: 60px; border-radius: 18px; background: #fff2e5; color: #f2620a; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 800; }
.title { font-size: 18px; font-weight: 800; color: #191b1f; margin-top: 10px; text-align: center; }
.reward-row { display: flex; align-items: baseline; margin-top: 6px; }
.reward { font-size: 26px; font-weight: 800; color: #ff3b30; }
.reward-label { font-size: 11px; color: #aeb3bb; margin-left: 4px; }
.chips { display: flex; gap: 6px; flex-wrap: wrap; justify-content: center; margin-top: 10px; }
.chip { font-size: 10px; color: #767c85; background: #f4f6f4; border-radius: 4px; padding: 3px 8px; }
.card { background: #fff; border-radius: 16px; padding: 14px; }
.card-title { font-size: 15px; font-weight: 700; color: #191b1f; display: block; margin-bottom: 8px; }
.desc { font-size: 13px; color: #42526a; line-height: 1.7; }
.muted { display: block; color: #767c85; font-size: 12px; margin-top: 3px; }
.position-row { display: flex; align-items: center; padding: 10px 0; border-bottom: 1px solid #f2f4f3; }
.position-row:last-child { border-bottom: 0; }
.pos-main { flex: 1; }
.pos-status { font-size: 13px; font-weight: 600; }
.arrow { color: #aeb3bb; font-size: 18px; }
.bottom-bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; padding: 10px 14px calc(10px + env(safe-area-inset-bottom)); border-top: 1px solid #edefef; }
.primary-btn { width: 100%; height: 44px; line-height: 44px; border-radius: 22px; background: linear-gradient(135deg, #12d978, #08a152); color: #fff; font-size: 15px; font-weight: 700; }
.primary-btn[disabled] { background: #c9cfcb; }

.promo .hero { background:linear-gradient(125deg,#e4f9e8,#fafff9); color:#17271a; }
.promo .hero .team-name,.promo .hero .title { font-weight:800; font-size:36rpx; color:#102116; }
.promo .hero .campus,.promo .hero .slogan,.promo .hero .reward-label { color:#475c48; opacity:1; font-size:25rpx; }
.group-art { width:150rpx; height:155rpx; }
.poster-art { width:214rpx; height:176rpx; margin-bottom:18rpx; border-radius:20rpx; }
.promo .hero .reward { color:#ce4c1a; }
.promo .input,.promo .textarea { padding:22rpx; border-radius:18rpx; font-size:27rpx; box-sizing:border-box; background:#f3f7f4; }
.promo .wrap { gap:14rpx; }
.promo .bottom-bar .primary-btn { line-height:92rpx; font-size:32rpx; }

</style>
<style scoped>
.promo .card,.promo .hero{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;padding:32rpx}
.promo .card-title{border-left:6rpx solid #00ad60;padding-left:16rpx;font-weight:700}
.promo .chip{background:#ebf9f1;color:#087947;border-radius:36rpx}
.promo .position-row{border-top:1px solid #edf2ef;padding:26rpx 0}
.promo .pos-status{color:#078650;font-weight:600}
.promo .desc{line-height:1.8;color:#304439}
</style>
