<template>
  <view class="page">
    <view class="hero">
      <text class="eyebrow">YUNLABA DELIVERY</text>
      <text class="title">连接门店配送</text>
      <text class="subtitle">确认门店与云喇叭店铺的对应关系，授权完成后门店配送单才可推送给骑手。</text>
      <view class="source-row"><text>云喇叭店铺标识</text><text class="source-value">{{ maskedUuid || '读取中' }}</text></view>
    </view>

    <view v-if="loading" class="state-card"><view class="spinner" /><text>正在核对可授权门店…</text></view>
    <view v-else-if="error" class="state-card">
      <text class="state-title">暂时无法读取授权信息</text>
      <text class="state-copy">{{ error }}</text>
      <button class="secondary" @tap="load">重新加载</button>
    </view>
    <view v-else-if="stores.length === 0" class="state-card">
      <text class="state-title">暂无可授权门店</text>
      <text class="state-copy">只有已启用门店的店主或店长可以完成授权。请先完成开店审核，或联系店主添加店长权限。</text>
      <button class="secondary" @tap="goMyStores">查看我的店铺</button>
    </view>

    <template v-else>
      <view class="section-head"><text class="section-title">选择授权门店</text><text class="section-count">{{ stores.length }} 家可管理</text></view>
      <view class="store-list">
        <view
          v-for="store in stores"
          :key="store.id"
          class="store-card"
          :class="{ selected: selectedId === store.id }"
          @tap="selectedId = store.id"
        >
          <view class="store-marker"><image src="/static/mall-v2/house.jpg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
          <view class="store-main">
            <view class="store-name-row"><text class="store-name">{{ store.name }}</text><text v-if="store.mapping" class="mapping" :class="store.mapping.status">{{ mappingLabel(store) }}</text></view>
            <text class="store-campus">{{ store.campus_name || '未配置校区' }}</text>
            <text class="store-address">{{ store.address || '门店地址待完善' }}</text>
            <text v-if="store.mapping?.authorization?.status === 'failed'" class="error-copy">上次授权未完成，可重新确认。</text>
          </view>
          <view class="radio" :class="{ checked: selectedId === store.id }"><view v-if="selectedId === store.id" /></view>
        </view>
      </view>

      <view v-if="selectedStore" class="confirm-panel">
        <view class="confirm-line"><text>授权门店</text><text>{{ selectedStore.name }}</text></view>
        <view class="confirm-line"><text>经营校区</text><text>{{ selectedStore.campus_name || '-' }}</text></view>
        <text class="safe-note">授权仅用于门店映射和配送订单推送。平台不会在页面中展示或保存你的云喇叭 Secret。</text>
        <button class="primary" :loading="submitting" :disabled="submitting || selectedStore.mapping?.status === 'active'" @tap="authorize">
          {{ selectedStore.mapping?.status === 'active' ? '该门店已完成授权' : '确认授权并连接云喇叭' }}
        </button>
        <button v-if="selectedStore.mapping?.status === 'pending'" class="refresh" :disabled="submitting" @tap="load">刷新授权状态</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { ApiError } from '@/api/http'
import {
  authorizeYunlabaStore,
  getYunlabaAuthorizationContext,
  type YunlabaAuthorizationStore,
} from '@/api/yunlaba'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const source = ref('')
const uuid = ref('')
const authState = ref('')
const stores = ref<YunlabaAuthorizationStore[]>([])
const selectedId = ref('')
const loading = ref(false)
const submitting = ref(false)
const error = ref('')
const selectedStore = computed(() => stores.value.find(store => store.id === selectedId.value) || null)
const maskedUuid = computed(() => {
  const value = uuid.value
  return value.length > 12 ? `${value.slice(0, 6)}••••${value.slice(-4)}` : value
})

const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const currentUrl = () => `/pages-store/yunlaba-authorize?source=${encodeURIComponent(source.value)}&uuid=${encodeURIComponent(uuid.value)}&state=${encodeURIComponent(authState.value)}${selectedId.value ? `&store_id=${selectedId.value}` : ''}`

const load = async () => {
  if (!auth.accessToken) {
    redirectToLogin(currentUrl())
    return
  }
  loading.value = true
  error.value = ''
  try {
    const result = await getYunlabaAuthorizationContext(auth.accessToken, source.value, uuid.value)
    stores.value = result.stores
    if (!stores.value.some(store => store.id === selectedId.value)) {
      selectedId.value = (stores.value.find(store => store.mapping?.status !== 'active') || stores.value[0])?.id || ''
    }
  } catch (cause) {
    // 本地仍留有 accessToken 时也会进入这里；清理失效会话并携带原授权参数去登录。
    if (cause instanceof ApiError && cause.statusCode === 401) {
      auth.clear()
      redirectToLogin(currentUrl())
      return
    }
    error.value = cause instanceof Error ? cause.message : '授权信息加载失败。'
  } finally {
    loading.value = false
  }
}

const mappingLabel = (store: YunlabaAuthorizationStore) => {
  if (store.mapping?.status === 'active') return '已授权'
  if (store.mapping?.authorization?.status === 'processing') return '确认中'
  return '待授权'
}

const authorize = () => {
  const store = selectedStore.value
  if (!store || store.mapping?.status === 'active') return
  uni.showModal({
    title: '确认店铺映射',
    content: `将「${store.name}」与当前云喇叭店铺连接。后续仅该门店的配送订单会进入此流程。`,
    confirmText: '确认授权',
    success: async result => {
      if (!result.confirm || !auth.accessToken) return
      submitting.value = true
      try {
        const response = await authorizeYunlabaStore(auth.accessToken, {
          source: source.value,
          uuid: uuid.value,
          state: authState.value || uuid.value,
          store_id: store.id,
        }, `yunlaba-authorize-${store.id}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`)
        toast(response.status === 'active' ? '门店授权已完成' : '授权结果确认中，请稍后刷新')
        await load()
      } catch (cause) {
        toast(cause instanceof Error ? cause.message : '授权未完成，请重试。')
        await load()
      } finally {
        submitting.value = false
      }
    },
  })
}

const goMyStores = () => uni.redirectTo({ url: '/pages-store/index' })

onLoad(options => {
  source.value = String(options?.source || '').trim()
  // 云喇叭授权跳转把店铺 uuid 放在 state 参数（另带 timestamp/sign），兼容两种参数名；
  // state 同时是店铺映射接口要求的授权校验码，需原样带回。
  authState.value = String(options?.state || '').trim()
  uuid.value = String(options?.uuid || options?.state || '').trim()
  selectedId.value = String(options?.store_id || '').trim()
  if (!source.value || !uuid.value) {
    error.value = '授权链接缺少 source 或 uuid，请从云喇叭商家小程序重新进入。'
    return
  }
  void load()
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; box-sizing: border-box; padding: 28rpx 28rpx 72rpx; background: #f3f6fa; color: #14213d; }
.hero { position: relative; overflow: hidden; padding: 36rpx 32rpx 30rpx; border-radius: 28rpx; background: #173f73; color: #fff; box-shadow: 0 18rpx 46rpx rgba(23, 63, 115, 0.18); }
.hero::after { content: ''; position: absolute; width: 240rpx; height: 240rpx; right: -80rpx; top: -110rpx; border: 44rpx solid rgba(255,255,255,.07); border-radius: 50%; }
.eyebrow { display: block; font-size: 19rpx; letter-spacing: 4rpx; color: #a9c9ec; }
.title { display: block; margin-top: 12rpx; font-size: 42rpx; font-weight: 700; letter-spacing: 2rpx; }
.subtitle { display: block; max-width: 590rpx; margin-top: 16rpx; font-size: 24rpx; line-height: 1.7; color: #d7e6f5; }
.source-row { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; margin-top: 28rpx; padding-top: 22rpx; border-top: 1rpx solid rgba(255,255,255,.18); font-size: 22rpx; color: #b9cee3; }
.source-value { color: #fff; font-family: monospace; }
.section-head { display: flex; justify-content: space-between; align-items: center; margin: 32rpx 4rpx 18rpx; }
.section-title { font-size: 29rpx; font-weight: 650; }
.section-count { font-size: 21rpx; color: #7a8ba3; }
.store-card { display: flex; align-items: center; gap: 20rpx; padding: 24rpx; margin-bottom: 16rpx; border: 2rpx solid transparent; border-radius: 22rpx; background: #fff; transition: border-color .2s, transform .2s; }
.store-card.selected { border-color: #2b6cb0; transform: translateY(-2rpx); box-shadow: 0 10rpx 30rpx rgba(28, 68, 112, .08); }
.store-marker { display: flex; flex: 0 0 72rpx; height: 72rpx; align-items: center; justify-content: center; border-radius: 18rpx; background: #eaf2fa; color: #245d94; font-size: 30rpx; font-weight: 700; }
.store-main { flex: 1; min-width: 0; }
.store-name-row { display: flex; align-items: center; gap: 12rpx; }
.store-name { overflow: hidden; font-size: 28rpx; font-weight: 650; text-overflow: ellipsis; white-space: nowrap; }
.mapping { flex-shrink: 0; padding: 4rpx 10rpx; border-radius: 8rpx; background: #fff4df; color: #9b6114; font-size: 19rpx; }
.mapping.active { background: #e5f6ed; color: #217a4b; }
.store-campus, .store-address, .error-copy { display: block; margin-top: 7rpx; font-size: 21rpx; color: #718096; }
.store-address { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #97a3b3; }
.error-copy { color: #b25b33; }
.radio { display: flex; flex: 0 0 34rpx; height: 34rpx; align-items: center; justify-content: center; border: 2rpx solid #c9d4e1; border-radius: 50%; }
.radio.checked { border-color: #2b6cb0; }
.radio view { width: 18rpx; height: 18rpx; border-radius: 50%; background: #2b6cb0; }
.confirm-panel { margin-top: 26rpx; padding: 26rpx; border-radius: 22rpx; background: #fff; }
.confirm-line { display: flex; justify-content: space-between; gap: 24rpx; margin-bottom: 14rpx; font-size: 23rpx; color: #758399; }
.confirm-line text:last-child { color: #1d2d44; text-align: right; }
.safe-note { display: block; margin: 22rpx 0; font-size: 21rpx; line-height: 1.65; color: #8a96a8; }
.primary, .secondary { border: 0; border-radius: 16rpx; background: #245d94; color: #fff; font-size: 26rpx; }
.primary::after, .secondary::after { border: 0; }
.primary[disabled] { background: #b7c5d3; color: #eef2f6; }
.refresh { margin-top: 12rpx; background: transparent; color: #245d94; font-size: 23rpx; }
.state-card { display: flex; flex-direction: column; align-items: center; margin-top: 28rpx; padding: 70rpx 36rpx; border-radius: 24rpx; background: #fff; text-align: center; color: #8290a3; font-size: 24rpx; }
.state-title { color: #1d2d44; font-size: 30rpx; font-weight: 650; }
.state-copy { margin: 16rpx 0 28rpx; line-height: 1.7; }
.secondary { min-width: 240rpx; font-size: 24rpx; }
.spinner { width: 42rpx; height: 42rpx; margin-bottom: 24rpx; border: 4rpx solid #d9e5f0; border-top-color: #245d94; border-radius: 50%; animation: spin .8s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
