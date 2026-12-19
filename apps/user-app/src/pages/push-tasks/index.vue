<template>
  <view class="push-page promo">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_referrals" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 0;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 0;" />
    </view>
    <template v-else>
    <CampusArt name="promoSky" class="promo-sky" />
    <view class="banner">
      <CampusArt name="speaker" class="speaker-art" />
      <text class="banner-sub">领取推广位后按任务要求完成拉新，提交凭证审核通过后按等级结算佣金。</text>
    </view>

    <view v-if="loading" class="tip">加载中…</view>
    <view v-else-if="!tasks.length" class="empty">
      <text class="empty-title">当前没有进行中的推广任务</text>
      <text class="empty-desc">运营发布新任务后会出现在这里，可稍后再来看看。</text>
    </view>

    <view v-for="task in tasks" :key="task.id" class="task-card" @tap="openTask(task.id)">
      <view class="task-top">
        <CampusArt class="campaign-art" :name="pushArtwork(task.title)" />
        <view class="task-main">
          <text class="task-title">{{ task.title }}</text>
          <view class="unit-price">¥{{ task.reward_amount }}<text> / 单</text></view>
          <text class="desc">{{ task.description || '按任务说明完成校园推广' }}</text>
        </view>
        <text class="remaining">{{ task.remaining === null ? '不限量' : '剩余' + task.remaining }}</text>
      </view>
      <view class="task-foot">
        <view class="chips">
          <text v-if="isNotStarted(task)" class="chip">未开始</text>
          <text class="chip">每人限领 {{ task.per_user_limit }} 次</text>
          <text v-if="task.ends_at" class="chip">{{ formatDate(task.ends_at) }} 截止</text>
        </view>
        <text class="go">{{ taskStateText(task) }}</text>
      </view>
    </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { pushArtwork } from '@/utils/pushArtwork'
import CampusArt from '@/components/CampusArt.vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { listPushTasks, type PushTask } from '@/api/push'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatDate as formatBeijingDate } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_referrals'))
const tasks = ref<PushTask[]>([])
const page = ref(1)
const total = ref(0)
const loading = ref(false)

async function load(reset = false) {
  if (!modules.resolved || !moduleEnabled.value) return
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (reset) {
    page.value = 1
  }
  loading.value = tasks.value.length === 0
  try {
    const result = await listPushTasks(auth.accessToken, page.value)
    tasks.value = reset ? result.items : [...tasks.value, ...result.items]
    total.value = result.pagination.total
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '任务加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function openTask(id: string) { uni.navigateTo({ url: `/pages/push-task-detail/index?id=${encodeURIComponent(id)}` }) }
function isNotStarted(task: PushTask) { return task.starts_at !== null && new Date(task.starts_at).getTime() > Date.now() }
function taskStateText(task: PushTask) {
  if (task.ends_at !== null && new Date(task.ends_at).getTime() <= Date.now()) return '已结束'
  if (task.remaining !== null && task.remaining <= 0) return '名额已领完'
  if (isNotStarted(task)) return '未开始'
  return '去领取 ›'
}
function formatDate(value: string) { return formatBeijingDate(value) }

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load(true)
})
onReachBottom(() => {
  if (!modules.resolved || !moduleEnabled.value || tasks.value.length >= total.value || loading.value) return
  page.value += 1
  void load()
})
</script>

<style scoped>
@import '../push-center/promotion.css';
.push-page { min-height: 100vh; background: #f4f6f4; padding: 12px 12px 32px; box-sizing: border-box; }
.banner { background: linear-gradient(135deg, #12d978, #08a152); border-radius: 16px; padding: 16px; color: #fff; margin-bottom: 12px; }
.banner-title { font-size: 18px; font-weight: 800; }
.banner-sub { display: block; font-size: 12px; margin-top: 6px; line-height: 1.6; opacity: .9; }
.tip { text-align: center; color: #aeb3bb; font-size: 12px; padding: 30px 0; }
.empty { background: #fff; border-radius: 16px; padding: 28px 18px; display: flex; flex-direction: column; align-items: center; gap: 6px; }
.empty-title { font-size: 15px; font-weight: 700; }
.empty-desc { font-size: 12px; color: #767c85; text-align: center; }
.task-card { background: #fff; border-radius: 16px; padding: 14px; margin-bottom: 10px; }
.task-top { display: flex; gap: 10px; align-items: flex-start; }
.cover { width: 44px; height: 44px; border-radius: 12px; background: #fff2e5; color: #f2620a; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.task-main { flex: 1; }
.task-title { font-size: 15px; font-weight: 700; color: #191b1f; }
.desc { display: block; font-size: 12px; color: #767c85; margin-top: 4px; line-height: 1.5; }
.reward { text-align: right; }
.reward-amount { display: block; font-size: 18px; font-weight: 800; color: #ff3b30; }
.reward-label { font-size: 10px; color: #aeb3bb; }
.task-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 12px; padding-top: 10px; border-top: 1px solid #f2f4f3; }
.chips { display: flex; gap: 6px; flex-wrap: wrap; }
.chip { font-size: 10px; color: #767c85; background: #f4f6f4; border-radius: 4px; padding: 2px 6px; }
.go { font-size: 12px; color: #08a152; font-weight: 700; }

.promo .banner { display:flex; align-items:center; gap:18rpx; background:linear-gradient(115deg,#effce4,#d8f6df); padding:16rpx 24rpx; border-radius:26rpx; }
.speaker-art { width:176rpx; height:142rpx; mix-blend-mode:multiply; }
.promo .banner .banner-sub { color:#19552b; font-size:27rpx; line-height:1.6; font-weight:700; opacity:1; }
.campaign-art { width:210rpx; height:180rpx; border-radius:19rpx; }
.promo .task-top { gap:18rpx; }
.promo .task-foot { padding-top:20rpx; }
.promo .chips { gap:10rpx; flex-wrap:wrap; }
.promo .go { flex-shrink:0; padding:12rpx 24rpx; }


.promo .task-top { position:relative; align-items:flex-start; }
.promo .task-main { flex:1; }
.promo .task-title { display:block; padding-right:112rpx; overflow-wrap:anywhere; }
.remaining { position:absolute; right:0; top:0; background:#e6f9e8; color:#11622d; border-radius:30rpx; padding:7rpx 12rpx; font-size:22rpx; max-width:108rpx; overflow-wrap:anywhere; }
.unit-price { color:#f05f16; font-size:39rpx; font-weight:800; margin:6rpx 0; }
.unit-price text { font-size:23rpx; }
.promo .task-foot { gap:12rpx; }
.promo .chip { padding:4rpx; background:none; color:#48584d; }
.promo .go { font-size:28rpx; padding:14rpx 26rpx; }

</style>
