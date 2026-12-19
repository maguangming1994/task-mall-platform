<template>
  <view class="mine-page legal-page">
    <MineSkyHeader :title="permissions ? '授权管理' : '协议与隐私'" :fallback="permissions ? '/pages/legal/index' : '/pages/account/index'" compact />
    <view class="mine-body legal-body">
      <view class="mine-card summary">
        <image class="summary-icon" :src="mineArtwork.legal" mode="aspectFit" />
        <view class="details">
          <view class="headline">{{ permissions ? '管理你的授权' : '隐私政策摘要' }}</view>
          <view class="caption">{{ permissions ? '你可以查看个人信息，调整设备权限和消息通知。' : '我们仅在登录、实名认证、任务审核、商城履约和售后服务所必需的范围内处理个人信息，并记录后台操作审计，你可以随时查询与撤回授权。' }}</view>
        </view>
      </view>

      <template v-if="!permissions">
        <view class="mine-card section">
          <view class="section-head">
            <text class="section-title">协议与政策</text>
            <text v-if="!loading && !loadError" class="meta">{{ documents.length }} 份有效文件</text>
          </view>
          <view v-if="loading" class="state" role="status">正在加载协议与政策…</view>
          <view v-else-if="loadError" class="state" role="alert">
            <view>协议加载失败</view>
            <view class="caption">{{ loadError }}</view>
            <button class="retry" @click="load">重新加载</button>
          </view>
          <view v-else-if="!documents.length" class="state">暂无可查看的有效文件</view>
          <view v-for="doc in (loading || loadError ? [] : documents)" :key="doc.id" class="entry document-row"
            role="button" hover-class="pressed" @click="readDocument(doc.document_type)">
            <view :class="['chip', doc.document_type === 'privacy_policy' ? 'mint' : 'blue']">
              <image class="row-icon" :src="documentArtwork(doc.document_type)" mode="aspectFit" />
            </view>
            <view class="details">
              <view class="entry-name">{{ doc.title }}</view>
              <view class="meta">版本 {{ doc.version }} · {{ dateText(doc.effective_at) }}</view>
            </view>
            <text v-if="isPending(doc.id)" class="badge">待确认</text>
            <text class="chevron">›</text>
          </view>
        </view>
      </template>

      <view class="mine-card section">
        <view class="section-head">
          <text class="section-title">{{ permissions ? '权限设置' : '授权管理' }}</text>
          <text v-if="!permissions" class="link" role="button" @click="openPermissions">管理授权 ›</text>
        </view>
        <view v-for="(item, i) in accessItems" :key="item.title" class="entry permission-row" role="button"
          hover-class="pressed" @click="openAccess(i)">
          <view :class="['chip', i === 0 ? 'mint' : i === 1 ? 'blue' : 'gold']">
            <image class="row-icon" :src="item.icon" mode="aspectFit" />
          </view>
          <view class="details entry-name">{{ item.title }}</view>
          <text :class="permissions ? 'link' : 'meta'">{{ permissions ? item.action : item.note }}</text>
          <text class="chevron">›</text>
        </view>
      </view>

      <template v-if="permissions">
        <view class="mine-card help">
          <view class="section-title">如何撤回授权？</view>
          <view class="caption">可在设备的系统设置中调整相册、相机和通知权限。关闭后，使用对应功能时可能需要重新授权。</view>
        </view>
        <button class="secondary back-docs" @click="backToOverview">返回协议与隐私</button>
      </template>
      <template v-else-if="!loading && !loadError && pending.length">
        <checkbox-group @change="onConfirm">
          <label class="consent-row">
            <checkbox value="agree" :checked="confirmed" color="#0BBF63" />
            <text>我已阅读并同意{{ pendingTitles }}。</text>
          </label>
        </checkbox-group>
        <button class="accept-button" :loading="submitting" :disabled="submitting || !confirmed" @click="confirmPending">确认并继续（{{ pending.length }}）</button>
      </template>
      <view v-else-if="!loading && !loadError && documents.length && auth.isAuthenticated" class="status">✓ 已是最新版本</view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { documentArtwork } from '@/constants/legalArtwork'
import { mineArtwork } from '@/constants/mineArtwork'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import { formatDate as dateText } from '@/utils/dateTime'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { acceptLegalDocument, loadCurrentLegalDocuments, loadPendingLegalDocuments, type LegalDocument } from '@/api/legal'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const documents = ref<LegalDocument[]>([])
const pending = ref<LegalDocument[]>([])
const pendingTitles = computed(() => pending.value.map(doc => '《' + doc.title + '》').join('、'))
const confirmed = ref(false)
const submitting = ref(false)
const loading = ref(false)
const loadError = ref('')
const permissions = ref(false)
function openSettings() {
  // #ifdef MP-WEIXIN
  uni.openSetting({ fail: () => uni.showToast({title:'无法打开设置',icon:'none'}) })
  // #endif
  // #ifndef MP-WEIXIN
  uni.showModal({ title: '相册与相机', content: '请在浏览器的网站权限或设备系统设置中管理相机和照片访问。', showCancel: false })
  // #endif
}
function openPrivacy() { uni.navigateTo({url:'/pages/privacy/index'}) }
function openNotifications() { uni.navigateTo({url:'/pages/notifications/index'}) }
const focusType = ref('')

onLoad((query) => {
  permissions.value = query?.view === 'permissions'
  // 支持实名页等场景带 ?key=document_type 直达指定协议
  if (query?.key) focusType.value = String(query.key)
})

onShow(() => { if (!permissions.value) void load() })

async function load() {
  loading.value = documents.value.length === 0
  loadError.value = ''
  try {
    const current = await loadCurrentLegalDocuments()
    documents.value = orderDocuments(current)
    pending.value = auth.isAuthenticated ? await loadPendingLegalDocuments(auth.accessToken) : []
    confirmed.value = pending.value.length === 0
    if (focusType.value) {
      const target = documents.value.find(item => item.document_type === focusType.value)
      if (target) readDocument(target.document_type)
      focusType.value = ''
    }
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试'
    uni.showToast({ title: loadError.value, icon: 'none' })
  } finally {
    loading.value = false
  }
}

/* 固定协议展示顺序：用户协议、隐私政策、实名认证、支付服务，其余按返回顺序追加 */
function orderDocuments(items: LegalDocument[]) {
  const order = ['user_agreement', 'privacy_policy', 'identity_service', 'payment_service']
  return [...items].sort((a, b) => {
    const ia = order.indexOf(a.document_type)
    const ib = order.indexOf(b.document_type)
    return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib)
  })
}

function readDocument(type: string) {
  uni.navigateTo({ url: '/pages/legal-consent/index?mode=read&focus=' + encodeURIComponent(type) })
}

function openPermissions() {
  uni.navigateTo({ url: '/pages/legal/index?view=permissions' })
}

const accessItems = [
  { title: '基础信息', icon: mineArtwork['community-group'], note: '登录后按需授权', action: '隐私与账号', open: openPrivacy },
  { title: '相册与相机', icon: '/static/legal/camera.svg', note: '上传图片时使用', action: '去设置', open: openSettings },
  { title: '消息通知', icon: mineArtwork.bell, note: '在消息中心管理', action: '去管理', open: openNotifications },
]

function openAccess(index: number) {
  if (permissions.value) accessItems[index].open()
  else openPermissions()
}

function backToOverview() {
  const pages = getCurrentPages()
  if (pages.length > 1 && pages[pages.length - 2].route === 'pages/legal/index') uni.navigateBack()
  else uni.redirectTo({ url: '/pages/legal/index' })
}

function isPending(id: string) {
  return pending.value.some(item => item.id === id)
}

async function confirmPending() {
  if (submitting.value || !confirmed.value) return
  if (!pending.value.length) {
    uni.showToast({ title: '当前已是最新版本', icon: 'none' })
    return
  }
  if (!auth.isAuthenticated) return navigateToLogin()
  submitting.value = true
  try {
    for (const document of pending.value) {
      // 顺序同意，避免并发造成的版本竞争
      await acceptLegalDocument(auth.accessToken, document.id)
    }
    await load()
    uni.showToast({ title: '协议已确认', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '确认失败', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function onConfirm(event: { detail: { value: string[] } }) {
  confirmed.value = event.detail.value.includes('agree')
}
</script>

<style scoped>
@import '../../styles/legal.css';
.summary { display:flex; align-items:center; gap:22rpx; padding:30rpx 26rpx; background:linear-gradient(115deg,#e6fff1,#fff 74%); }
.summary-icon { width:96rpx; height:72rpx; padding:12rpx 0; border-radius:24rpx; background:#fff; flex:none; }
.section { padding:0 26rpx 6rpx; }
.section-head { display:flex; align-items:center; justify-content:space-between; padding:26rpx 0 10rpx; }
.entry { display:flex; align-items:center; gap:16rpx; min-height:110rpx; padding:14rpx 0; box-sizing:border-box; }
.entry + .entry { border-top:1rpx solid #edf1ee; }
.pressed { background:#f6faf7; }
.badge { padding:6rpx 12rpx; border-radius:12rpx; font-size:21rpx; color:#9d560b; background:#fff3de; }
.chevron { color:#9aa8a2; font-size:38rpx; line-height:1; }
.help { padding:28rpx; }
.status { font-size:25rpx; text-align:center; margin:34rpx auto; color:#478264; }
</style>
