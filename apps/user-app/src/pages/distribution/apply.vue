<template>
  <view class="apply-page">
    <view v-if="!modules.resolved" class="page-loading">加载中…</view>
    <ModulePlaceholder v-else-if="!modules.isEnabled('module_distribution')" code="module_distribution" />
    <template v-else>
      <view v-if="loading" class="page-loading">正在加载申请信息…</view>

      <view v-else-if="profile?.distributor" class="done-card">
        <text class="done-title">你已是分销员</text>
        <text class="done-desc">等级 {{ profile.distributor.level_code }} · 邀请码 {{ profile.distributor.invite_code }}</text>
        <button class="primary" @tap="backToCenter">返回分销中心</button>
      </view>

      <view v-else-if="submitted" class="done-card">
        <text class="done-title">{{ submitted === 'approved' ? '已成为分销员' : '申请已提交' }}</text>
        <text class="done-desc">{{ submitted === 'approved' ? '现在就可以分享商品赚取佣金了。' : '管理员审核通过后会通知你，请耐心等待。' }}</text>
        <button class="primary" @tap="backToCenter">返回分销中心</button>
      </view>

      <template v-else>
        <view v-if="profile?.pending_application" class="pending-card">
          <text class="pending-title">申请审核中</text>
          <text class="pending-desc">提交时间：{{ formatTime(profile.pending_application.created_at) }}</text>
          <text class="pending-desc">审核通过后即可分享商品赚取佣金。</text>
        </view>

        <view class="form-card">
          <text class="form-title">申请成为分销员</text>
          <text class="form-tip">{{ profile?.require_review ? '提交后需管理员审核，审核通过后生效。' : '提交后立即生效。' }}</text>

          <view class="field">
            <text class="label">真实姓名</text>
            <input v-model="form.real_name" class="input" maxlength="40" placeholder="用于审核核对身份" />
          </view>
          <view class="field">
            <text class="label">联系电话</text>
            <input v-model="form.contact_phone" class="input" type="number" maxlength="24" placeholder="便于审核联系" />
          </view>
          <view class="field">
            <text class="label">邀请码{{ profile?.invite_bind_required ? '（必填）' : '（选填）' }}</text>
            <input v-model="form.invite_code" class="input" maxlength="16" placeholder="填写上级邀请码，绑定上下级关系" />
          </view>
          <view class="field">
            <text class="label">申请说明（选填）</text>
            <textarea v-model="form.message" class="textarea" maxlength="500" placeholder="简单介绍你的推广渠道与计划" />
          </view>

          <button class="primary" :loading="submitting" @tap="submit">提交申请</button>
        </view>

        <view v-if="applications.length" class="history-card">
          <text class="history-title">申请记录</text>
          <view v-for="row in applications" :key="row.id" class="history-item">
            <view class="history-line">
              <text class="history-status" :class="row.status">{{ statusText(row.status) }}</text>
              <text class="history-time">{{ formatTime(row.created_at) }}</text>
            </view>
            <text v-if="row.review_remark" class="history-remark">审核备注：{{ row.review_remark }}</text>
          </view>
        </view>
      </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { reactive, ref } from 'vue'
import {
  getDistributionProfile,
  listDistributionApplications,
  submitDistributionApplication,
  type DistributionApplicationStatus,
  type DistributionApplicationSummary,
  type DistributionProfile,
} from '@/api/distribution'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const profile = ref<DistributionProfile | null>(null)
const applications = ref<DistributionApplicationSummary[]>([])
const loading = ref(true)
const submitting = ref(false)
const submitted = ref<'pending' | 'approved' | ''>('')
const form = reactive({ real_name: '', contact_phone: '', invite_code: '', message: '' })
let inviteFromQuery = ''

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    navigateToLogin('/pages/distribution/apply')
    return
  }
  await modules.ensureReady()
  if (!modules.isEnabled('module_distribution')) {
    loading.value = false
    return
  }
  loading.value = profile.value === null
  try {
    const [profileResult, applicationList] = await Promise.all([
      getDistributionProfile(auth.accessToken),
      listDistributionApplications(auth.accessToken),
    ])
    profile.value = profileResult
    applications.value = applicationList.items
    if (!form.invite_code && inviteFromQuery) form.invite_code = inviteFromQuery
    if (profileResult.distributor) submitted.value = ''
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function submit() {
  if (!form.real_name.trim()) { uni.showToast({ title: '请填写真实姓名', icon: 'none' }); return }
  if (!form.contact_phone.trim()) { uni.showToast({ title: '请填写联系电话', icon: 'none' }); return }
  if (profile.value?.invite_bind_required && !form.invite_code.trim()) {
    uni.showToast({ title: '请填写上级邀请码', icon: 'none' })
    return
  }
  submitting.value = true
  try {
    const result = await submitDistributionApplication(auth.accessToken, {
      real_name: form.real_name.trim(),
      contact_phone: form.contact_phone.trim(),
      invite_code: form.invite_code.trim() || undefined,
      message: form.message.trim() || undefined,
    })
    submitted.value = result.application.status === 'approved' ? 'approved' : 'pending'
    uni.showToast({ title: submitted.value === 'approved' ? '已成为分销员' : '申请已提交', icon: 'none' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function statusText(status: DistributionApplicationStatus) {
  return ({ pending: '审核中', approved: '已通过', rejected: '已驳回' } as const)[status]
}
function formatTime(value: string | null) { return formatDateTime(value) }
function backToCenter() {
  uni.reLaunch({ url: '/pages/distribution/index' })
}

onLoad((options?: Record<string, string | undefined>) => {
  inviteFromQuery = options?.code || ''
  if (inviteFromQuery) form.invite_code = inviteFromQuery
})
onShow(() => { void load() })
</script>

<style scoped>
.apply-page{min-height:100vh;padding:24rpx 24rpx 48rpx;box-sizing:border-box;background:#f4f6f4;color:#191b1f}
.page-loading{padding:100rpx 24rpx;text-align:center;color:#767c85;font-size:26rpx}
.form-card,.pending-card,.done-card,.history-card{margin-bottom:20rpx;padding:28rpx;border-radius:28rpx;background:#fff}
.form-title{display:block;font-size:32rpx;font-weight:750}
.form-tip{display:block;margin-top:10rpx;color:#767c85;font-size:23rpx;line-height:1.6}
.field{margin-top:24rpx}
.label{display:block;margin-bottom:10rpx;color:#4b5158;font-size:24rpx;font-weight:650}
.input,.textarea{width:100%;box-sizing:border-box;padding:0 22rpx;border:1rpx solid #e3e7e4;border-radius:18rpx;background:#f9fbfa;color:#191b1f;font-size:26rpx}
.input{height:84rpx;line-height:84rpx}
.textarea{height:170rpx;padding-top:18rpx;padding-bottom:18rpx;line-height:1.6}
.primary{height:82rpx;margin:32rpx 0 0;border:0;border-radius:999rpx;background:#08a152;color:#fff;font-size:28rpx;font-weight:700;line-height:82rpx}.primary::after{border:0}
.pending-title{display:block;font-size:29rpx;font-weight:700;color:#f2620a}
.pending-desc{display:block;margin-top:10rpx;color:#767c85;font-size:23rpx}
.done-card{display:flex;flex-direction:column;padding:56rpx 32rpx;text-align:center}
.done-title{font-size:34rpx;font-weight:750}
.done-desc{margin-top:16rpx;color:#767c85;font-size:24rpx;line-height:1.7}
.history-title{display:block;font-size:28rpx;font-weight:700}
.history-item{margin-top:20rpx;padding-top:20rpx;border-top:1rpx solid #eff2f0}
.history-line{display:flex;align-items:center;justify-content:space-between}
.history-status{padding:4rpx 14rpx;border-radius:999rpx;background:#f2f4f3;color:#767c85;font-size:21rpx}
.history-status.approved{background:#e7f9ef;color:#08a152}
.history-status.rejected{background:#fdecec;color:#e5484d}
.history-time{color:#8b9199;font-size:21rpx}
.history-remark{display:block;margin-top:10rpx;color:#8b9199;font-size:22rpx;line-height:1.6}
</style>
