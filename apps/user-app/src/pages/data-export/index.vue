<template>
  <view class="mine-page dx-page">
    <MineSkyHeader title="个人数据副本" />

    <view class="mine-body">
      <view class="mine-card dx-hero">
        <image class="dx-hero-img" src="/static/mine/account/export.jpg" mode="aspectFit" />
        <text class="dx-hero-copy">副本采用私有受控下载，默认7天内有效。</text>
        <button class="mine-btn-primary dx-hero-btn" :disabled="copying" @click="createCopy">
          {{ copying ? '正在提交…' : '申请副本' }}
        </button>
      </view>

      <view class="dx-sec">
        <view class="dx-sec-head">
          <text class="mine-sec-title">申请记录</text>
        </view>
        <view class="mine-card">
          <view v-if="loading && !requests.length" class="dx-state" role="status" aria-live="polite">正在加载申请记录…</view>
          <view v-else-if="loadError && !requests.length" class="dx-state" role="alert">
            <text class="dx-state-error">{{ loadError }}</text>
            <button class="dx-retry" @click="load">重新加载</button>
          </view>
          <view v-else-if="requests.length" class="dx-records">
            <view v-for="item in requests" :key="item.id" class="dx-record">
              <view class="dx-record-main">
                <text class="dx-record-title">{{ requestName(item.request_type) }}</text>
                <text class="dx-record-meta">{{ statusName(item.status) }} · {{ formatDate(item.requested_at) }}</text>
                <text v-if="item.result_expires_at" class="dx-record-expire">下载有效期至 {{ formatDate(item.result_expires_at) }}</text>
              </view>
              <button v-if="item.result_file_id" class="dx-download" @click="download(item.result_file_id)">下载</button>
            </view>
          </view>
          <view v-else class="mine-empty">
            <image class="mine-empty-illus" src="/static/mine/account/requests.jpg" mode="aspectFit" />
            <text class="mine-empty-copy">暂无隐私请求。</text>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatDate } from '@/utils/dateTime'
import { onShow } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { createPrivacyCopy, createPrivacyIdempotencyKey, downloadPrivacyExport, listPrivacyRequests, type PrivacyRequestItem } from '@/api/privacy'
import { ApiError } from '@/api/http'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const requests = ref<PrivacyRequestItem[]>([])
const copying = ref(false)
const loading = ref(false)
const loadError = ref('')
const copyIdempotencyKey = ref<string | null>(null)
const requestNames: Record<string, string> = { access: '查询请求', copy: '个人数据副本', correction: '更正请求', deletion: '删除请求', withdraw_consent: '撤回授权' }
const statusNames: Record<string, string> = { submitted: '已提交', processing: '处理中', completed: '已完成', verifying: '待核验', rejected: '已拒绝', cooling_off: '冷静期' }

onShow(() => { void load() })

async function load() {
  if (!auth.isAuthenticated) { redirectToLogin(); return }
  loading.value = true
  loadError.value = ''
  try {
    const data = await listPrivacyRequests(auth.accessToken)
    requests.value = data.items
  } catch (error) { loadError.value = error instanceof Error ? error.message : '请检查网络后重试'; handleError(error) }
  finally { loading.value = false }
}

/* 申请副本：与隐私中心一致，使用幂等键避免重复提交 */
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

function handleError(error: unknown) { uni.showToast({ title: error instanceof ApiError ? error.message : '请求失败', icon: 'none' }) }
function requestName(value: string) { return requestNames[value] || '隐私请求' }
function statusName(value: string) { return statusNames[value] || '状态处理中' }
function isTerminalFailure(error: unknown) { return error instanceof ApiError && error.statusCode >= 400 && error.statusCode < 500 && ![408, 409, 425, 429].includes(error.statusCode) }
</script>

<style scoped>
/* 个人数据副本：蓝天头图 + 插画说明卡 + 卡外分区标题 + 申请记录，390 设计稿数值 ×2 = rpx。 */
.dx-page {
  --green-deep: #08a152;
  --t1: #161d18;
  --t2: #7c8580;
  --line: #f1f4f2;
  padding-bottom: 60rpx;
}

.dx-hero {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 40rpx 40rpx 44rpx;
}

.dx-hero-img {
  width: 380rpx;
  height: 300rpx;
}

.dx-hero-copy {
  margin-top: 20rpx;
  color: var(--t1);
  font-size: 32rpx;
  font-weight: 800;
  line-height: 1.6;
  text-align: center;
}

.dx-hero-btn {
  width: 100%;
  margin-top: 34rpx;
}

.dx-sec {
  margin-top: 30rpx;
}

.dx-sec-head {
  padding: 0 6rpx 16rpx;
}

.dx-state {
  padding: 60rpx 40rpx;
  color: #9aa3a0;
  font-size: 24rpx;
  line-height: 1.7;
  text-align: center;
}

.dx-state-error {
  display: block;
  color: #b45309;
}

.dx-retry {
  display: inline-block;
  height: 56rpx;
  margin: 18rpx 0 0;
  padding: 0 26rpx;
  border: 0;
  border-radius: 28rpx;
  background: #e7f9ef;
  color: var(--green-deep);
  font-size: 23rpx;
  font-weight: 600;
  line-height: 56rpx;
}

.dx-retry::after {
  border: 0;
}

.dx-records {
  padding: 4rpx 0;
}

.dx-record {
  display: flex;
  align-items: center;
  gap: 16rpx;
  padding: 24rpx 28rpx;
}

.dx-record + .dx-record {
  border-top: 1rpx solid var(--line);
}

.dx-record-main {
  min-width: 0;
  flex: 1;
}

.dx-record-title {
  display: block;
  color: var(--t1);
  font-size: 27rpx;
  font-weight: 600;
}

.dx-record-meta {
  display: block;
  margin-top: 8rpx;
  color: var(--t2);
  font-size: 22rpx;
}

.dx-record-expire {
  display: block;
  margin-top: 4rpx;
  color: #9aa3a0;
  font-size: 21rpx;
}

.dx-download {
  height: 56rpx;
  flex: none;
  margin: 0;
  padding: 0 26rpx;
  border: 0;
  border-radius: 28rpx;
  background: #e7f9ef;
  color: var(--green-deep);
  font-size: 22rpx;
  font-weight: 600;
  line-height: 56rpx;
}

.dx-download::after {
  border: 0;
}
</style>
