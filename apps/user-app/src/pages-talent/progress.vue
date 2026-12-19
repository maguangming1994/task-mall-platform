<script setup lang="ts">
import TalentBanner from '@/components/TalentBanner.vue'
import TalentArt from '@/components/TalentArt.vue'
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { listMyTalentApplications, withdrawTalentApplication, type TalentApplication } from '@/api/talent'
import { formatDateTime } from '@/utils/dateTime'

const modules = useModulesStore()
const auth = useAuthStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))
const applications = ref<TalentApplication[]>([])
const loading = ref(false)
const failed = ref(false)
const ready = ref(false)

const statusText: Record<string, string> = {
  pending: '审核中',
  approved: '已通过',
  rejected: '需补充资料',
  withdrawn: '已撤回',
}

async function load() {
  if (!auth.isAuthenticated || loading.value) return
  failed.value = false
  loading.value = true
  try {
    const result = await listMyTalentApplications(auth.accessToken as string)
    applications.value = result.items
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

function goApply() {
  uni.navigateTo({ url: '/pages-talent/apply' })
}

function retry(id: string) {
  uni.navigateTo({ url: '/pages-talent/apply?retry=' + encodeURIComponent(id) })
}

function goCenter() {
  uni.navigateTo({ url: '/pages-talent/center' })
}

async function withdraw(item: TalentApplication) {
  const choice = await uni.showModal({ title: '撤回申请', content: '撤回后本次申请作废，可修改资料后重新提交。', confirmText: '撤回', cancelText: '取消' }).catch(() => null)
  if (!choice?.confirm || !auth.accessToken) return
  try {
    await withdrawTalentApplication(item.id, auth.accessToken)
    uni.showToast({ title: '已撤回', icon: 'success' })
    await load()
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '撤回失败', icon: 'none' })
  }
}

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-talent/progress')
    return
  }
  await load()
  ready.value = true
})

onShow(() => {
  if (ready.value && auth.isAuthenticated && moduleEnabled.value) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <TalentBanner title="入驻进度" variant="progress" />
      <view v-if="failed" class="card" @click="load">进度加载失败，点击重试</view>
      <view v-else-if="!ready || loading" class="card">正在查询申请进度…</view>
      <view v-else-if="!applications.length" class="empty">
        <view class="review-heading">入驻进度</view>
        <view class="empty-art"><TalentArt name="noApplication" /></view>
        <text class="empty-title">还没有入驻申请</text>
        <text class="empty-copy">成为达人后可接内容合作、查看收益结算。</text>
        <view class="btn" @click="goApply">立即申请入驻</view>
      </view>

      <template v-else>
        <view v-for="(item, index) in applications" :key="item.id" class="card">
          <view v-if="!index" class="review-heading">入驻进度</view>
          <view v-if="index === 0" :class="['result', 'state-' + item.status]">
            <view class="result-art"><TalentArt :name="item.status === 'approved' ? 'talent_center' : item.status === 'withdrawn' ? 'talent_apply' : item.status" /></view>
            <view>{{ statusText[item.status] }}
              <view class="explain">{{ item.status === 'pending' ? '平台审核中，请等待审核结果' : item.status === 'rejected' ? '请根据审核意见修改后重新提交' : item.status === 'approved' ? '欢迎加入校园创作者' : '可重新申请入驻' }}</view>
            </view>
          </view>
          <view v-if="!index && item.status === 'pending'" class="timeline">
            <view class="step submitted-step"><text class="dot">✓</text>已提交资料</view>
            <view class="step current"><text class="dot" />平台审核中</view>
            <view class="step"><text class="dot" />等待结果</view>
          </view>
          <view v-if="item.review_remark" class="feedback">
            {{ item.status === 'rejected' ? '驳回原因' : '审核意见' }}
            <view class="remark">{{ item.review_remark }}</view>
          </view>
          <view class="section-heading">{{ index ? '历史申请' : '申请信息' }}</view>
          <view class="row">
            <image v-if="auth.user?.avatar_url" class="avatar" :src="auth.user.avatar_url" mode="aspectFill" />
            <view v-else class="avatar initials">{{ item.nickname.slice(0, 1) }}</view>
            <text class="title">{{ item.nickname }}</text>
            <text :class="['status', 'state-' + item.status]">{{ statusText[item.status] ?? item.status }}</text>
          </view>
          <text class="meta">{{ item.primary_platform_name || item.primary_platform_code }} · {{ item.talent_types.map((t) => t.name).join(' / ') }}</text>
          <text class="meta">提交时间：{{ formatDateTime(item.created_at) }}</text>
          <view v-for="account in item.accounts" :key="account.platform_code + account.account_id" class="account">
            <text class="account-name">{{ account.platform_name }} · {{ account.account_nickname || account.account_id }}</text>
            <text class="account-meta">粉丝 {{ account.follower_count }} · 点赞 {{ account.like_count }} · 收藏 {{ account.collect_count }}</text>
          </view>
          <view v-if="item.status === 'pending'" class="btn ghost" @click="withdraw(item)">撤回申请</view>
          <view v-if="!index && item.status === 'withdrawn'" class="btn" @click="goApply">重新申请</view>
          <view v-if="!index && item.status === 'rejected'" class="btn" @click="retry(item.id)">修改后重新提交</view>
          <view v-if="item.status === 'approved'" class="btn small" @click="goCenter">进入达人中心</view>
        </view>
      </template>
    </template>
  </view>
</template>

<style scoped>
.page { min-height: 100vh; box-sizing: border-box; padding: 0 16rpx 48rpx; background: #eaf2ff; color: #0a1329; }
.card,.empty { padding: 28rpx 24rpx 46rpx; margin-bottom: 20rpx; border-radius: 30rpx; background: #fafbff; box-shadow: 0 6rpx 20rpx #244b8d10; }
.review-heading,.section-heading,.feedback { text-align: left; font-size: 40rpx; font-weight: 800; margin: 0 12rpx 30rpx; }
.empty { text-align: center; min-height: 1040rpx; }
.empty-art { width: 408rpx; height: 360rpx; margin: 98rpx auto 40rpx; border-radius: 32rpx; }
.empty-title { display: block; font-size: 52rpx; font-weight: 800; }
.empty-copy { display: block; margin: 14rpx auto 68rpx; font-size: 31rpx; color: #4b5261; }
.empty .btn { margin-inline: 20rpx; line-height: 112rpx; }
.btn { margin-top: 30rpx; border-radius: 34rpx; background: linear-gradient(110deg,#1c72fb,#1060ee); text-align: center; color: white; font-weight: 700; line-height: 94rpx; font-size: 35rpx; }
.ghost { background: transparent; color: #184993; box-shadow: inset 0 0 0 2rpx #7092c2; }
.result { display: flex; align-items: center; gap: 24rpx; padding: 14rpx 24rpx; border-radius: 27rpx; background: linear-gradient(115deg,#e0ecff,#ecf3ff); font-size: 46rpx; font-weight: 800; }
.result.state-rejected { background: #ffedf0; }
.result-art { width: 210rpx; height: 196rpx; border-radius: 32rpx; -webkit-mask-image: radial-gradient(ellipse,black 56%,transparent 75%); mask-image: radial-gradient(ellipse,black 56%,transparent 75%); }
.explain { font-size: 26rpx; color: #384255; font-weight: 400; margin-top: 12rpx; line-height: 1.5; }
.timeline { margin: 22rpx 0; }
.step { display: flex; align-items: center; position: relative; gap: 38rpx; margin-bottom: 18rpx; padding: 0 24rpx; height: 86rpx; font-size: 32rpx; color: #434956; }
.step + .step::before { content: ''; position: absolute; left: 43rpx; bottom: 64rpx; height: 62rpx; border-left: 3rpx dashed #c0cbdd; }
.step.current::before { border-left: 3rpx solid #206ff6; }
.submitted-step { color: #101523; }
.dot { width: 38rpx; height: 38rpx; line-height: 38rpx; text-align: center; border-radius: 50%; box-sizing: border-box; border: 2rpx solid #8797b0; }
.submitted-step .dot,.current .dot { background: #176bf2; border-color: #176bf2; color: white; }
.current { background: #e6efff; color: #114db9; border-radius: 20rpx; font-weight: 700; }
.current .dot { box-shadow: inset 0 0 0 8rpx white; }
.feedback { margin-top: 52rpx; }
.remark { white-space: pre-wrap; overflow-wrap: anywhere; background: #f0f3fa; border: 1px solid #dfe5ef; margin-top: 22rpx; padding: 30rpx; font-size: 30rpx; font-weight: 400; border-radius: 20rpx; }
.section-heading { padding-top: 28rpx; border-top: 1px solid #e3e8f1; font-size: 36rpx; }
.row { display: flex; gap: 18rpx; align-items: center; }
.avatar { width: 88rpx; height: 88rpx; border-radius: 50%; }
.title { flex: 1; overflow-wrap: anywhere; font-size: 33rpx; font-weight: 700; }
.status { color: #175acd; background: #eaf2ff; padding: 8rpx 22rpx; font-size: 25rpx; border-radius: 28rpx; font-weight: 600; }
.status.state-rejected { color: #b93239; background: #fff0f0; }
.meta,.account-meta { display: block; font-size: 24rpx; color: #525e75; margin-top: 10rpx; }
.account { margin-top: 20rpx; padding: 20rpx; border-radius: 18rpx; background: #f0f5ff; overflow-wrap: anywhere; }
.account-name { font-size: 27rpx; font-weight: 600; }

.initials { background: #e1edff; color: #1959b7; font-size: 40rpx; line-height: 88rpx; text-align: center; font-weight: 700; }
.result { color: #0c142c; }

</style>
