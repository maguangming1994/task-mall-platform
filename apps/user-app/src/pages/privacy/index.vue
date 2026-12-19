<template>
  <view class="mine-page pv-page">
    <MineSkyHeader title="隐私与账号" />

    <view class="mine-body">
      <view class="mine-card pv-list">
        <view class="pv-row" hover-class="pv-row-hover" :hover-stay-time="80" @click="openAccountSecurity">
          <view class="mine-icon-chip">
            <image class="pv-row-ic" src="/static/mine/privacy-account.svg" mode="aspectFit" />
          </view>
          <text class="pv-row-label">账号与安全</text>
          <text class="pv-row-value">{{ auth.user?.phone_masked || '未绑定手机号' }}</text>
          <text class="pv-chevron">›</text>
        </view>

        <view class="pv-row" hover-class="pv-row-hover" :hover-stay-time="80" @click="openPersonalInfo">
          <view class="mine-icon-chip">
            <image class="pv-row-ic" src="/static/mine/privacy-person.svg" mode="aspectFit" />
          </view>
          <text class="pv-row-label">个人信息管理</text>
          <text class="pv-chevron">›</text>
        </view>

        <view class="pv-row" hover-class="pv-row-hover" :hover-stay-time="80" @click="openSystemPermission">
          <view class="mine-icon-chip">
            <image class="pv-row-ic" src="/static/mine/privacy-permission.svg" mode="aspectFit" />
          </view>
          <text class="pv-row-label">权限管理</text>
          <text class="pv-chevron">›</text>
        </view>

        <view class="pv-row" hover-class="pv-row-hover" :hover-stay-time="80" @click="clearCache">
          <view class="mine-icon-chip">
            <image class="pv-row-ic" src="/static/mine/privacy-cache.svg" mode="aspectFit" />
          </view>
          <text class="pv-row-label">清除缓存</text>
          <text class="pv-row-value">{{ cacheSizeText }}</text>
          <text class="pv-chevron">›</text>
        </view>

        <view class="pv-row" hover-class="pv-row-hover" :hover-stay-time="80" @click="showAbout">
          <view class="mine-icon-chip">
            <image class="pv-row-ic" src="/static/mine/privacy-about.svg" mode="aspectFit" />
          </view>
          <text class="pv-row-label">关于校园</text>
          <text class="pv-row-value">{{ versionText }}</text>
          <text class="pv-chevron">›</text>
        </view>
      </view>

      <view class="mine-card pv-logout" hover-class="pv-logout-hover" :hover-stay-time="80" @click="confirmLogout">
        <text class="pv-logout-text">退出当前账号</text>
      </view>

      <!-- 个人数据副本 -->
      <view class="pv-sec">
        <view class="pv-sec-head">
          <text class="pv-sec-title">个人数据副本</text>
        </view>
        <view class="mine-card pv-copy-card">
          <view class="pv-copy" @click="createCopy">
            <image class="pv-copy-ic" src="/static/mine/privacy-folder.svg" mode="aspectFit" />
            <view class="pv-copy-main">
              <view class="pv-copy-title-row">
                <text class="pv-copy-title">申请副本</text>
                <text class="pv-copy-sub">私有受控下载</text>
              </view>
              <text class="pv-copy-hint">默认7天内有效</text>
            </view>
            <button class="pv-pill" :disabled="copying" @click.stop="createCopy">申请副本</button>
          </view>

          <view v-if="loading && !requests.length" class="pv-state" role="status" aria-live="polite">正在加载隐私权益…</view>
          <view v-else-if="loadError" class="pv-state" role="alert">
            <text class="pv-state-error">{{ loadError }}</text>
            <button class="pv-retry" @click="load">重新加载</button>
          </view>
          <template v-else-if="requests.length">
            <view v-for="item in requests" :key="item.id" class="pv-record">
              <view class="pv-record-main">
                <text class="pv-record-title">{{ requestName(item.request_type) }}</text>
                <text class="pv-record-meta">{{ statusName(item.status) }} · {{ formatDate(item.requested_at) }}</text>
              </view>
              <button v-if="item.result_file_id" class="pv-download" @click="download(item.result_file_id)">下载</button>
            </view>
          </template>
          <view v-else class="pv-record-empty">
            <image class="pv-doc-ic" src="/static/mine/privacy-doc.svg" mode="aspectFit" />
            <text class="pv-record-empty-text">暂无隐私请求</text>
          </view>
        </view>
      </view>

      <!-- 注销账号 -->
      <view class="pv-sec">
        <view class="pv-sec-head">
          <text class="pv-sec-title">注销账号</text>
        </view>
        <view class="mine-card pv-cancel" hover-class="pv-row-hover" :hover-stay-time="80" @click="openAccountCancel">
          <image class="pv-cancel-ic" src="/static/mine/privacy-warn.svg" mode="aspectFit" />
          <text class="pv-cancel-text">{{ cancelBrief }}</text>
          <view class="pv-cancel-link">
            <text>查看详情</text>
            <text class="pv-cancel-arrow">›</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatDate } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { createPrivacyCopy, createPrivacyIdempotencyKey, downloadPrivacyExport, listPrivacyRequests, loadCancellation, loadCancellationEligibility, type CancellationEligibility, type CancellationRequest, type PrivacyRequestItem } from '@/api/privacy'
import { ApiError } from '@/api/http'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const requests = ref<PrivacyRequestItem[]>([])
const eligibility = ref<CancellationEligibility | null>(null)
const cancellation = ref<CancellationRequest | null>(null)
const copying = ref(false)
const loading = ref(false)
const loadError = ref('')
const copyIdempotencyKey = ref<string | null>(null)
const requestNames: Record<string, string> = { access: '查询请求', copy: '个人数据副本', correction: '更正请求', deletion: '删除请求', withdraw_consent: '撤回授权' }
const statusNames: Record<string, string> = { submitted: '已提交', processing: '处理中', completed: '已完成', verifying: '待核验', rejected: '已拒绝', cooling_off: '冷静期' }
const blockerNames: Record<string, string> = { ongoing_order: '存在进行中订单', ongoing_after_sale: '存在进行中售后', ongoing_refund: '存在进行中退款', ongoing_withdrawal: '存在进行中提现', active_dispute: '存在争议或法律冻结', frozen_assets: '存在冻结资产', wallet_balance_not_zero: '账户余额不为零' }

/* 清缓存时必须保留的键：登录会话、设备指纹、管理员会话、校区选择 */
const CACHE_KEEP_KEYS = ['task_mall_auth', 'task_mall_device_id', 'task_mall_admin_session', 'task_mall_selected_campus']
const cacheSizeText = ref('计算中…')
const versionText = getVersionText()

/* 注销卡片文案：优先提示冷静期，其次按资格返回可申请/不可申请原因 */
const cancelBrief = computed(() => {
  if (loading.value) return '正在核对注销状态…'
  if (loadError.value) return '状态暂不可用，请进入详情重试。'
  if (cancellation.value?.status === 'cooling_off') return '注销冷静期进行中，可在详情中撤销申请。'
  if (!eligibility.value) return '注销前会检查订单、售后与账户余额。'
  if (eligibility.value.eligible) return '当前满足注销条件，可提交申请。'
  const names = eligibility.value.blockers.map(blockerName).slice(0, 2).join('、')
  return `${names || '存在待处理事项'}，暂不能申请。`
})

onShow(() => {
  void load()
  refreshCacheSize()
})

async function load() {
  if (!auth.isAuthenticated) { redirectToLogin(); return }
  loading.value = true
  loadError.value = ''
  try {
    const [requestData, eligibilityData, cancellationData] = await Promise.all([listPrivacyRequests(auth.accessToken), loadCancellationEligibility(auth.accessToken), loadCancellation(auth.accessToken)])
    requests.value = requestData.items; eligibility.value = eligibilityData; cancellation.value = cancellationData
  } catch (error) { loadError.value = error instanceof Error ? error.message : '请检查网络后重试'; handleError(error) }
  finally { loading.value = false }
}

/* 账号与安全：展示昵称、UID，并提供换绑手机号/实名认证入口 */
function openAccountSecurity() {
  uni.navigateTo({ url: '/pages/account-security/index' })
}

/* 个人信息管理：实名、数据副本 */
async function openPersonalInfo() {
  const action = await uni.showActionSheet({
    itemList: ['实名认证', '申请个人数据副本'],
  }).catch(() => null)
  if (!action) return
  if (action.tapIndex === 0) {
    uni.navigateTo({ url: '/pages/identity-verification/index' })
  } else {
    await createCopy()
  }
}

/* 跳系统设置管理相机/相册/通知等授权 */
function openSystemPermission() {
  // #ifdef MP-WEIXIN
  uni.openSetting({
    success: () => undefined,
    fail: () => uni.showToast({ title: '无法打开系统设置', icon: 'none' }),
  })
  // #endif
  // #ifndef MP-WEIXIN
  uni.showModal({
    title: '权限管理',
    content: '请在手机「设置 - 应用 - 校圈 - 权限」中管理相机、相册、通知等授权。',
    showCancel: false,
    confirmText: '知道了',
  })
  // #endif
}

function refreshCacheSize() {
  try {
    const info = uni.getStorageInfoSync()
    const kb = Number(info.currentSize || 0)
    cacheSizeText.value = kb >= 1024 ? `${(kb / 1024).toFixed(1)}MB` : `${kb}KB`
  } catch {
    cacheSizeText.value = '—'
  }
}

async function clearCache() {
  const confirmed = await uni.showModal({
    title: '清除缓存',
    content: '将清除本地图片缓存与临时数据，登录状态不会退出。',
    confirmText: '清除',
    confirmColor: '#08A152',
  }).catch(() => null)
  if (!confirmed?.confirm) return
  try {
    const info = uni.getStorageInfoSync()
    info.keys.forEach((key) => {
      if (!CACHE_KEEP_KEYS.includes(key)) {
        try { uni.removeStorageSync(key) } catch { /* 忽略单项失败 */ }
      }
    })
    refreshCacheSize()
    uni.showToast({ title: '缓存已清除', icon: 'success' })
  } catch {
    uni.showToast({ title: '清除失败，请稍后重试', icon: 'none' })
  }
}

/* 退出当前账号：便于切换账号或结束演示体验 */
async function confirmLogout() {
  const result = await uni.showModal({
    title: '退出账号',
    content: '确认退出当前登录账号？退出后需重新登录才能查看个人数据。',
    confirmText: '退出',
    confirmColor: '#E54D42',
  })
  if (!result.confirm) return
  await auth.logout()
  uni.reLaunch({ url: '/pages/index/index' })
}

function showAbout() {  uni.showModal({
    title: '关于校园',
    content: `校圈 ${versionText}\n校园任务与闲置交易平台。`,
    showCancel: false,
    confirmText: '知道了',
  })
}

function getVersionText(): string {
  let version = 'v1.0.0'
  try {
    const system = uni.getSystemInfoSync()
    // #ifdef APP-PLUS
    if (system.appVersion) version = `v${system.appVersion}`
    // #endif
    // #ifdef MP-WEIXIN
    const accountInfo = uni.getAccountInfoSync?.()
    const mini = accountInfo?.miniProgram
    if (mini?.version) {
      version = `v${mini.version}`
    } else if (mini?.envVersion) {
      version = ({ develop: '开发版', trial: '体验版', release: '正式版' } as Record<string, string>)[mini.envVersion] || '正式版'
    }
    // #endif
  } catch { /* 使用默认值 */ }
  return version
}

async function createCopy() {
  if (copying.value) return
  copying.value = true
  if (!copyIdempotencyKey.value) copyIdempotencyKey.value = createPrivacyIdempotencyKey('privacy-copy')
  const idempotencyKey = copyIdempotencyKey.value
  try {
    await createPrivacyCopy(auth.accessToken, idempotencyKey)
    copyIdempotencyKey.value = null
    uni.showToast({ title: '副本申请已提交', icon: 'success' })
    await load()
  } catch (error) {
    if (isTerminalFailure(error)) copyIdempotencyKey.value = null
    handleError(error)
  } finally { copying.value = false }
}
async function download(fileId: string) {
  try { const path = await downloadPrivacyExport(auth.accessToken, fileId); uni.openDocument({ filePath: path, showMenu: true }) } catch { uni.showToast({ title: '下载失败', icon: 'none' }) }
}
/* 注销申请独立成页，这里只负责入口跳转 */
function openAccountCancel() { uni.navigateTo({ url: '/pages/account-cancel/index' }) }
function handleError(error: unknown) { uni.showToast({ title: error instanceof ApiError ? error.message : '请求失败', icon: 'none' }) }
function requestName(value: string) { return requestNames[value] || '隐私请求' }
function statusName(value: string) { return statusNames[value] || '状态处理中' }
function blockerName(value: string) { return blockerNames[value] || '存在待处理事项' }
function isTerminalFailure(error: unknown) { return error instanceof ApiError && error.statusCode >= 400 && error.statusCode < 500 && ![408, 409, 425, 429].includes(error.statusCode) }
</script>

<style scoped>
/* 隐私与账号：蓝天头图 + 绿色图标行白卡 + 卡外分区标题（绿色竖条）+ 数据副本/注销卡片，390 设计稿数值 ×2 = rpx。 */
.pv-page {
  --green: #0bbf63;
  --green-deep: #08a152;
  --t1: #161d18;
  --t2: #7c8580;
  --t3: #afb6b2;
  --line: #f1f4f2;
  padding-bottom: 64rpx;
}

.pv-list {
  padding: 6rpx 0;
}

.pv-row {
  display: flex;
  align-items: center;
  gap: 20rpx;
  padding: 24rpx 28rpx;
}

.pv-row + .pv-row {
  border-top: 1rpx solid var(--line);
}

.pv-row-hover {
  background: #f7faf8;
}

.pv-row-ic {
  display: block;
  width: 38rpx;
  height: 38rpx;
}

.pv-row-label {
  flex: 1;
  min-width: 0;
  color: var(--t1);
  font-size: 28rpx;
  font-weight: 600;
  white-space: nowrap;
}

.pv-row-value {
  overflow: hidden;
  max-width: 46%;
  color: var(--t2);
  font-size: 24rpx;
  text-align: right;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pv-chevron {
  flex: none;
  color: #c6ccc9;
  font-size: 34rpx;
  font-weight: 300;
  line-height: 1;
}

.pv-logout {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 96rpx;
  margin-top: 20rpx;
}

.pv-logout-hover {
  background: #fdf6f5;
}

.pv-logout-text {
  color: #d14343;
  font-size: 28rpx;
  font-weight: 600;
}

.pv-sec {
  margin-top: 24rpx;
}

.pv-sec-head {
  display: flex;
}

.pv-sec-title {
  display: flex;
  align-items: center;
  height: 54rpx;
  padding: 0 32rpx 0 24rpx;
  border-radius: 0 27rpx 27rpx 0;
  background: #ddf7e4;
  color: var(--t1);
  font-size: 28rpx;
  font-weight: 800;
  letter-spacing: .5rpx;
  white-space: nowrap;
}

.pv-copy-card {
  margin-top: 12rpx;
  padding-bottom: 6rpx;
}

.pv-copy {
  display: flex;
  align-items: center;
  gap: 20rpx;
  padding: 26rpx 24rpx 22rpx;
}

.pv-copy-ic {
  width: 84rpx;
  height: 84rpx;
  flex: none;
}

.pv-copy-main {
  min-width: 0;
  flex: 1;
}

.pv-copy-title-row {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.pv-copy-title {
  flex: none;
  color: var(--t1);
  font-size: 28rpx;
  font-weight: 700;
  white-space: nowrap;
}

.pv-copy-sub {
  overflow: hidden;
  color: var(--t2);
  font-size: 22rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pv-copy-hint {
  display: block;
  margin-top: 8rpx;
  color: #9aa3a0;
  font-size: 21rpx;
}

.pv-pill {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 62rpx;
  flex: none;
  margin: 0;
  padding: 0 28rpx;
  border-radius: 31rpx;
  background: linear-gradient(135deg, #19cf78, #0aa957);
  box-shadow: 0 10rpx 22rpx rgba(11, 191, 99, .22);
  color: #fff;
  font-size: 24rpx;
  font-weight: 700;
  line-height: 62rpx;
  white-space: nowrap;
}

.pv-pill::after {
  border: 0;
}

.pv-pill[disabled] {
  background: #d7dcd9;
  box-shadow: none;
  color: #fff;
}

.pv-state {
  padding: 26rpx 24rpx;
  border-top: 1rpx solid var(--line);
  color: #9aa3a0;
  font-size: 23rpx;
  line-height: 1.6;
  text-align: center;
}

.pv-state-error {
  display: block;
  color: #b45309;
}

.pv-retry {
  display: inline-block;
  height: 56rpx;
  margin: 16rpx 0 0;
  padding: 0 26rpx;
  border: 0;
  border-radius: 28rpx;
  background: #e7f9ef;
  color: var(--green-deep);
  font-size: 23rpx;
  font-weight: 600;
  line-height: 56rpx;
}

.pv-retry::after {
  border: 0;
}

.pv-record {
  display: flex;
  align-items: center;
  gap: 16rpx;
  padding: 22rpx 24rpx;
  border-top: 1rpx solid var(--line);
}

.pv-record-main {
  min-width: 0;
  flex: 1;
}

.pv-record-title {
  display: block;
  color: var(--t1);
  font-size: 26rpx;
  font-weight: 600;
}

.pv-record-meta {
  display: block;
  margin-top: 6rpx;
  color: #9aa3a0;
  font-size: 21rpx;
}

.pv-download {
  height: 54rpx;
  flex: none;
  margin: 0;
  padding: 0 24rpx;
  border: 0;
  border-radius: 27rpx;
  background: #e7f9ef;
  color: var(--green-deep);
  font-size: 22rpx;
  font-weight: 600;
  line-height: 54rpx;
}

.pv-download::after {
  border: 0;
}

.pv-record-empty {
  display: flex;
  align-items: center;
  gap: 18rpx;
  padding: 22rpx 24rpx;
  border-top: 1rpx solid var(--line);
}

.pv-doc-ic {
  width: 56rpx;
  height: 56rpx;
  flex: none;
}

.pv-record-empty-text {
  color: #9aa3a0;
  font-size: 24rpx;
}

.pv-cancel {
  display: flex;
  align-items: center;
  gap: 20rpx;
  margin-top: 12rpx;
  padding: 26rpx 24rpx;
}

.pv-cancel-ic {
  width: 60rpx;
  height: 60rpx;
  flex: none;
}

.pv-cancel-text {
  min-width: 0;
  flex: 1;
  color: var(--t1);
  font-size: 26rpx;
  font-weight: 600;
  line-height: 1.5;
}

.pv-cancel-link {
  display: flex;
  align-items: center;
  gap: 4rpx;
  flex: none;
  color: var(--green);
  font-size: 23rpx;
  font-weight: 600;
  white-space: nowrap;
}

.pv-cancel-arrow {
  font-size: 28rpx;
  font-weight: 400;
  line-height: 1;
}
</style>
