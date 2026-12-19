<template>
  <view class="page talent-flow" :style="safeArea">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_talent" />
    <view v-else-if="!modules.resolved" class="card empty-card">
      <text class="empty-title">正在加载</text>
      <text class="empty-copy">请稍候</text>
    </view>
    <template v-else>
    <view class="subnav">
      <view class="subnav-back" @click="goBack">‹</view>
      <text class="subnav-title">达人任务发布</text>
      <view class="subnav-right" />
    </view>

    <view v-if="!auth.isAuthenticated" class="card empty-card">
      <text class="empty-title">请先登录</text>
      <text class="empty-copy">登录后可申请达人任务发布权限，并查看保证金账户。</text>
    </view>

    <view v-else-if="loading" class="card">
      <view class="loading-line" /><view class="loading-line short" /><view class="loading-line" />
    </view>

    <view v-else-if="error" class="card empty-card">
      <text class="empty-title">加载失败</text>
      <text class="empty-copy">{{ error }}</text>
      <button class="primary-button" @click="load">重新加载</button>
    </view>

    <template v-else-if="status">
      <view class="card hero-card">
        <view class="hero-head">
          <view>
            <text class="hero-label">达人发布身份{{ status.publisher_type_label ? ` · ${status.publisher_type_label}` : '' }}</text>
            <text class="hero-title">{{ status.can_publish_talent_tasks ? '已开通发布权限' : status.application?.status === 'pending' ? '申请审核中' : '尚未开通' }}</text>
          </view>
          <image class="publisher-medal" src="/static/task-v2/medal.jpg" mode="aspectFit" />
          <text v-if="!status.can_publish_talent_tasks && status.application?.status === 'rejected'" class="hero-badge pending">未通过</text>
        </view>
        <text class="hero-copy">发布达人专属任务需支付固定服务费，并从钱包冻结保证金；任务奖励全部发放完成后保证金自动退回钱包。</text>
        <view class="fee-grid">
          <view><text class="fee-label">发布服务费</text><text class="fee-value">{{ money(status.deposit_account.fee_cents) }}</text></view>
          <view><text class="fee-label">保证金</text><text class="fee-value">{{ money(status.deposit_account.deposit_cents) }}</text></view>
        </view>
      </view>

      <view class="card">
        <text class="card-title">保证金账户</text>
        <view class="metric-grid">
          <view class="metric"><text class="metric-value">{{ money(status.deposit_account.wallet_available_cents) }}</text><text class="metric-label">钱包可用余额</text></view>
          <view class="metric"><text class="metric-value">{{ money(status.deposit_account.held_cents) }}</text><text class="metric-label">当前冻结保证金</text></view>
          <view class="metric"><text class="metric-value">{{ money(status.deposit_account.total_released_cents) }}</text><text class="metric-label">累计自动退还</text></view>
          <view class="metric"><text class="metric-value">{{ money(status.deposit_account.total_refunded_cents) }}</text><text class="metric-label">累计驳回退款</text></view>
        </view>
        <button v-if="status.can_publish_talent_tasks" class="primary-button" @click="goPublisher">发布达人任务</button>
        <button v-if="auth.user?.can_publish_tasks" class="normal-entry" @click="goNormal">发布普通任务</button>
        <text v-else class="normal-help">普通任务需单独开通发布权限，请联系平台管理员。</text>
      </view>

      <view v-if="!status.can_publish_talent_tasks" class="card">
        <text class="card-title">{{ status.application?.status === 'pending' ? '申请进度' : '申请开通' }}</text>
        <template v-if="status.application?.status === 'pending'">
          <text class="section-copy">申请已提交，请等待平台审核。审核通过后即可发布达人专属任务。</text>
          <text class="reason-text">入驻主体：{{ status.application.applicant_type_label }}</text>
          <text v-if="status.application.organization_name" class="reason-text">机构名称：{{ status.application.organization_name }}</text>
          <text class="reason-text">申请理由：{{ status.application.application_reason || '未填写' }}</text>
        </template>
        <template v-else>
          <text v-if="status.application?.status === 'rejected'" class="reject-text">上次申请被驳回：{{ status.application.review_note || '未填写原因' }}</text>
          <text class="field-label">入驻主体</text>
          <view class="type-row">
            <view v-for="item in status.applicant_types" :key="item.value" :class="['type-chip', applicantType === item.value ? 'on' : '']" @click="applicantType = item.value">
              <text class="type-chip-title">{{ item.label }}</text>
              <text class="type-chip-desc">{{ item.value === 'mcn' ? '以机构身份投放，可管理多个达人账号' : '以个人身份发布任务，资料按自然人核验' }}</text>
            </view>
          </view>
          <template v-if="applicantType === 'mcn'">
            <text class="field-label">机构名称</text>
            <input v-model="organizationName" class="input" maxlength="120" placeholder="与营业执照一致" />
            <text class="field-label">统一社会信用代码</text>
            <input v-model="organizationCode" class="input" maxlength="18" placeholder="18 位统一社会信用代码" />
            <text class="field-label">联系人</text>
            <input v-model="contactName" class="input" maxlength="60" placeholder="机构对接人姓名" />
            <text class="field-label">联系电话</text>
            <input v-model="contactPhone" class="input" maxlength="11" type="number" placeholder="机构对接人手机号" />
          </template>
          <text class="field-label">申请理由</text>
          <textarea v-model="reason" class="textarea" maxlength="2000" placeholder="说明你的达人任务发布用途、内容方向与预算来源" />
          <button class="primary-button" :loading="submitting" :disabled="submitting" @click="submit">提交申请</button>
        </template>
      </view>

      <view v-if="status.deposit_account.transactions.length" class="card">
        <text class="card-title">保证金流水</text>
        <view v-for="item in status.deposit_account.transactions" :key="item.id" class="txn-row">
          <view>
            <text class="txn-reason">{{ item.reason }}</text>
            <text class="txn-time">{{ formatTime(item.created_at) }}</text>
          </view>
          <text :class="['txn-amount', item.change_held_cents >= 0 ? 'hold' : 'release']">{{ item.change_held_cents >= 0 ? '+' : '' }}{{ money(item.change_held_cents) }}</text>
        </view>
      </view>
    </template>

    <view class="bottom-space" />
    </template>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const safeArea = createTopSafeAreaStyle()
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { applyTalentPublisher, getTalentPublisherStatus, type TalentPublisherApplicantType, type TalentPublisherStatus } from '@/api/talentPublisher'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { formatDateTime } from '@/utils/dateTime'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))
const status = ref<TalentPublisherStatus | null>(null)
const loading = ref(true)
const submitting = ref(false)
const reason = ref('')
const applicantType = ref<TalentPublisherApplicantType>('individual')
const organizationName = ref('')
const organizationCode = ref('')
const contactName = ref('')
const contactPhone = ref('')
const error = ref('')

function money(cents: number) {
  return `¥${(Math.abs(cents) / 100).toFixed(2)}`
}

function formatTime(value: string | null) {
  return formatDateTime(value)
}

async function load() {
  if (!auth.isAuthenticated) {
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  try {
    status.value = await getTalentPublisherStatus(auth.accessToken)
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : '请检查网络后重试'
  } finally {
    loading.value = false
  }
}

async function submit() {
  if (applicantType.value === 'mcn') {
    if (!organizationName.value.trim()) return uni.showToast({ title: '请填写机构名称', icon: 'none' })
    if (!/^[0-9A-Za-z]{18}$/.test(organizationCode.value.trim())) return uni.showToast({ title: '请填写 18 位统一社会信用代码', icon: 'none' })
  }
  submitting.value = true
  try {
    await applyTalentPublisher(auth.accessToken, {
      applicant_type: applicantType.value,
      organization_name: applicantType.value === 'mcn' ? organizationName.value.trim() : undefined,
      organization_code: applicantType.value === 'mcn' ? organizationCode.value.trim().toUpperCase() : undefined,
      contact_name: contactName.value.trim() || undefined,
      contact_phone: contactPhone.value.trim() || undefined,
      reason: reason.value.trim() || undefined,
    })
    uni.showToast({ title: '申请已提交', icon: 'success' })
    reason.value = ''
    await load()
  } catch (cause) {
    uni.showToast({ title: cause instanceof Error ? cause.message : '申请提交失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function goNormal() { uni.navigateTo({ url: '/pages/publisher/index' }) }
function goPublisher() {
  uni.navigateTo({ url: '/pages/publisher/index?kind=talent' })
}

function goBack() {
  uni.navigateBack()
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) {
    loading.value = false
    return
  }
  await load()
})
</script>

<style scoped>
@import '../../pages-talent/publisher-theme.css';

.page { min-height: 100vh; padding: 0 28rpx 80rpx; box-sizing: border-box; background: var(--pub-page,#f4f6f4); }
.subnav { display: flex; align-items: center; justify-content: space-between; height: 96rpx; }
.subnav-back { width: 64rpx; font-size: 44rpx; color: var(--pub-ink,#191b1f); line-height: 1; }
.subnav-title { font-size: 32rpx; font-weight: 800; color: var(--pub-ink,#191b1f); }
.subnav-right { width: 64rpx; }
.card { margin-top: 24rpx; padding: 28rpx; border-radius: 24rpx; background: #fff; box-shadow: 0 8rpx 24rpx rgba(25, 27, 31, .04); }
.hero-head { display: flex; align-items: flex-start; justify-content: space-between; }
.hero-label { display: block; font-size: 24rpx; color: #2355a1; }
.hero-title { display: block; margin-top: 8rpx; font-size: 40rpx; font-weight: 900; color: #fff; }
.hero-badge { padding: 8rpx 18rpx; border-radius: 999rpx; font-size: 22rpx; font-weight: 700; }
.hero-badge.pending { color: #5a3a00; background: #ffd977; }
.hero-copy { display: block; margin-top: 20rpx; font-size: 24rpx; line-height: 1.7; color: #294871; }
.fee-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16rpx; margin-top: 24rpx; }
.fee-grid > view { padding: 20rpx; border-radius: 18rpx; background: rgba(255, 255, 255, .1); }
.fee-label { display: block; font-size: 22rpx; color: #2355a1; }
.fee-value { display: block; margin-top: 6rpx; font-size: 34rpx; font-weight: 900; color: #fff; }
.card-title { display: block; font-size: 30rpx; font-weight: 800; color: var(--pub-ink,#191b1f); }
.metric-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16rpx; margin: 20rpx 0; }
.metric { padding: 20rpx; border-radius: 18rpx; background: var(--pub-page,#f4f6f4); }
.metric-value { display: block; font-size: 32rpx; font-weight: 900; color: var(--pub-ink,#191b1f); }
.metric-label { display: block; margin-top: 4rpx; font-size: 22rpx; color: var(--pub-muted,#767c85); }
.section-copy { display: block; margin-top: 12rpx; font-size: 24rpx; line-height: 1.7; color: var(--pub-muted,#767c85); }
.reason-text { display: block; margin-top: 14rpx; font-size: 24rpx; color: var(--pub-ink,#191b1f); }
.reject-text { display: block; margin-bottom: 16rpx; padding: 16rpx; border-radius: 14rpx; font-size: 24rpx; color: #b42318; background: #fff1f0; }
.field-label { display: block; margin: 20rpx 0 10rpx; font-size: 24rpx; font-weight: 700; color: var(--pub-ink,#191b1f); }
.type-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16rpx; }
.type-chip { padding: 20rpx; border: 2rpx solid var(--pub-line,#e6e9e7); border-radius: 18rpx; background: #f3f7ff; }
.type-chip.on { border-color: var(--pub-deep,#08a152); background: var(--pub-soft,#eafaf1); }
.type-chip-title { display: block; font-size: 26rpx; font-weight: 800; color: var(--pub-ink,#191b1f); }
.type-chip-desc { display: block; margin-top: 8rpx; font-size: 21rpx; line-height: 1.5; color: var(--pub-muted,#767c85); }
.input { width: 100%; height: 80rpx; padding: 0 20rpx; box-sizing: border-box; border-radius: 16rpx; font-size: 26rpx; background: var(--pub-page,#f4f6f4); }
.textarea { width: 100%; min-height: 180rpx; padding: 20rpx; box-sizing: border-box; border-radius: 16rpx; font-size: 26rpx; background: var(--pub-page,#f4f6f4); }
.primary-button { margin-top: 24rpx; height: 84rpx; border: 0; border-radius: 18rpx; font-size: 28rpx; font-weight: 800; color: #fff; background: linear-gradient(135deg, var(--pub-light,#12d978), var(--pub-deep,#08a152)); }
.primary-button::after { border: 0; }
.txn-row { display: flex; align-items: center; justify-content: space-between; padding: 20rpx 0; border-bottom: 1rpx solid var(--pub-line,#edefef); }
.txn-row:last-child { border-bottom: 0; }
.txn-reason { display: block; font-size: 26rpx; color: var(--pub-ink,#191b1f); }
.txn-time { display: block; margin-top: 4rpx; font-size: 22rpx; color: #9aa0a6; }
.txn-amount { font-size: 28rpx; font-weight: 800; }
.txn-amount.hold { color: #b42318; }
.txn-amount.release { color: var(--pub-deep,#08a152); }
.empty-card { display: flex; flex-direction: column; align-items: center; padding: 80rpx 28rpx; }
.empty-title { font-size: 30rpx; font-weight: 800; color: var(--pub-ink,#191b1f); }
.empty-copy { margin-top: 12rpx; font-size: 24rpx; color: var(--pub-muted,#767c85); text-align: center; }
.bottom-space { height: 60rpx; }
.loading-line { width: 100%; height: 24rpx; margin: 12rpx 0; border-radius: 999rpx; background: var(--pub-line,#edefef); }
.loading-line.short { width: 60%; }
/* #ifdef MP-WEIXIN */
.page { padding-top: var(--tm-custom-header-top); }
/* #endif */

.page .hero-card{border-radius:34rpx;padding:34rpx}
.publisher-medal{width:92rpx;height:92rpx;flex:none;border-radius:28rpx;background:#fff}
.page .fee-grid{border-radius:20rpx;background:rgba(255,255,255,.72);padding:14rpx}
.page .hero-card .primary-button,.normal-entry{border-radius:48rpx;background:#1769fa;color:white;font-weight:750;font-size:28rpx;line-height:84rpx}
.normal-entry{margin-top:14rpx;background:#fff;color:#1555cf}.normal-help{display:block;color:#294871;font-size:23rpx;margin-top:20rpx;line-height:1.6}
.page .fee-value{color:#09132d}.page .fee-label{color:#405879}
.page .fee-grid>view+view{border-left:1rpx solid #c8ddff;border-radius:0}
.page .primary-button{border-radius:44rpx;box-shadow:0 8rpx 20rpx #1769fa22}
.page .type-chip.on{background:#e8f0ff;border-color:#1769fa}
</style>