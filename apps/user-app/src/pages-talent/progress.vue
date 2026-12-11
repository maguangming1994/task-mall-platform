<script setup lang="ts">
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

const statusText: Record<string, string> = {
  pending: '审核中',
  approved: '已通过',
  rejected: '已驳回',
  withdrawn: '已撤回',
}

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = true
  try {
    const result = await listMyTalentApplications(auth.accessToken as string)
    applications.value = result.items
  } catch {
    applications.value = []
  } finally {
    loading.value = false
  }
}

function goApply() {
  uni.navigateTo({ url: '/pages-talent/apply' })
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
})

onShow(() => {
  if (auth.isAuthenticated && moduleEnabled.value) void load()
})
</script>

<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <view v-if="!applications.length" class="empty">
        <text class="empty-title">还没有入驻申请</text>
        <text class="empty-copy">成为达人后可接内容合作、查看收益结算。</text>
        <view class="btn" @click="goApply">立即申请入驻</view>
      </view>

      <template v-else>
        <view v-for="item in applications" :key="item.id" class="card">
          <view class="row">
            <text class="title">{{ item.nickname }}</text>
            <text :class="['status', item.status]">{{ statusText[item.status] ?? item.status }}</text>
          </view>
          <text class="meta">{{ item.primary_platform_name || item.primary_platform_code }} · {{ item.talent_types.map((t) => t.name).join(' / ') }}</text>
          <text class="meta">提交时间：{{ formatDateTime(item.created_at) }}</text>
          <view v-for="account in item.accounts" :key="account.platform_code + account.account_id" class="account">
            <text class="account-name">{{ account.platform_name }} · {{ account.account_nickname || account.account_id }}</text>
            <text class="account-meta">粉丝 {{ account.follower_count }} · 点赞 {{ account.like_count }} · 收藏 {{ account.collect_count }}</text>
          </view>
          <text v-if="item.review_remark" class="remark">驳回原因：{{ item.review_remark }}</text>
          <view v-if="item.status === 'pending'" class="btn ghost" @click="withdraw(item)">撤回申请</view>
          <view v-if="item.status === 'rejected'" class="btn small" @click="goApply">修改后重新提交</view>
          <view v-if="item.status === 'approved'" class="btn small" @click="goCenter">进入达人中心</view>
        </view>
      </template>
    </template>
  </view>
</template>

<style scoped>
.page { --green: #0BBF63; --green-deep: #08A152; --ink: #10213A; --muted: #748099; min-height: 100vh; background: #F4F6F8; padding: 24rpx 24rpx 60rpx; }
.empty { margin-top: 120rpx; text-align: center; }
.empty-title { display: block; font-size: 32rpx; font-weight: 800; color: var(--ink); }
.empty-copy { display: block; margin-top: 12rpx; font-size: 24rpx; color: var(--muted); }
.empty .btn { display: inline-block; min-width: 300rpx; padding: 0 40rpx; }
.card { padding: 24rpx; margin-bottom: 20rpx; background: #fff; border-radius: 20rpx; }
.row { display: flex; justify-content: space-between; align-items: center; }
.title { font-size: 30rpx; font-weight: 800; color: var(--ink); }
.status { font-size: 22rpx; font-weight: 700; }
.status.pending { color: #B77B12; }
.status.approved { color: var(--green-deep); }
.status.rejected { color: #F04438; }
.status.withdrawn { color: var(--muted); }
.meta { display: block; margin-top: 8rpx; font-size: 22rpx; color: var(--muted); }
.account { margin-top: 16rpx; padding: 14rpx 16rpx; background: #F7F9FB; border-radius: 12rpx; }
.account-name { display: block; font-size: 24rpx; font-weight: 700; color: var(--ink); }
.account-meta { display: block; margin-top: 6rpx; font-size: 21rpx; color: var(--muted); }
.remark { display: block; margin-top: 14rpx; font-size: 22rpx; color: #F04438; line-height: 1.6; }
.btn { margin-top: 24rpx; height: 84rpx; line-height: 84rpx; text-align: center; border-radius: 42rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 27rpx; font-weight: 800; }
.btn.small { margin-top: 18rpx; height: 72rpx; line-height: 72rpx; font-size: 25rpx; }
.btn.ghost { background: #EAF7EF; color: var(--green-deep); }
</style>