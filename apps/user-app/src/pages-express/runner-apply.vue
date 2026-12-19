<template>
  <view v-if="modules.resolved && !moduleEnabled" class="page">
    <ModulePlaceholder code="module_rider" />
  </view>
  <view v-else class="page pickup-surface">
    <CampusArt class="parcel-scene" name="parcelSky" />
    <view v-if="loading" class="empty">加载中…</view>
    <button v-else-if="loadFailed" class="submit" @tap="load">加载失败，点击重试</button>
    <template v-else>
      <view v-if="!runner || runner.status === 'rejected'" class="apply-intro">
        <CampusArt name="applyForm" class="application-icon" />
        <view><view class="apply-title">跑腿员申请</view>请填写本人的真实姓名和手机号</view>
      </view>
      <view v-if="runner" class="status-card" :class="runner.status">
        <text class="status-title">{{ statusTitle }}</text>
        <text class="status-desc">{{ statusDesc }}</text>
      </view>

      <view v-if="!runner || runner.status === 'rejected'" class="section">
        <view class="field">
          <view class="field-label"><CampusArt class="parcel-symbol" name="recipient" />真实姓名</view>
          <input v-model="realName" class="field-input" placeholder="与校园卡一致" maxlength="50" />
        </view>
        <view class="field">
          <view class="field-label"><CampusArt class="parcel-symbol" name="telephone" />手机号</view>
          <input v-model="phone" class="field-input" type="number" placeholder="11 位手机号" maxlength="11" />
        </view>
      </view>

      <button v-if="runner?.status === 'suspended'" class="submit" @tap="contactSupport">联系客服申请复核</button>
      <view v-else class="tip">审核通过后即可在「跑腿大厅」抢单；完成代取后酬劳进入结算批次，打款后进入钱包余额。</view>

      <button
        v-if="!runner || runner.status === 'rejected'"
        class="submit"
        :loading="submitting"
        :disabled="submitting"
        @tap="submit"
      >提交申请</button>
    </template>
  </view>
</template>

<script setup lang="ts">
import CampusArt from '@/components/CampusArt.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { applyExpressPickupRunner, getExpressPickupRunnerProfile, type ExpressPickupRunnerProfile } from '@/api/express-pickup'
import { useAuthStore } from '@/stores/auth'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_rider'))
const runner = ref<ExpressPickupRunnerProfile | null>(null)
const loading = ref(false)
const submitting = ref(false)
const realName = ref('')
const phone = ref('')
const contactSupport = () => uni.navigateTo({ url: '/pages/support/index?panel=contact' })
const loadFailed = ref(false)
let loaded = false

const statusTitle = computed(() => {
  switch (runner.value?.status) {
    case 'active': return '已通过跑腿认证'
    case 'pending': return '申请审核中'
    case 'rejected': return '申请未通过'
    case 'suspended': return '跑腿资格已挂起'
    default: return ''
  }
})

const statusDesc = computed(() => {
  switch (runner.value?.status) {
    case 'active': return '可前往跑腿大厅接单。'
    case 'pending': return '管理员审核通过后会通知你。'
    case 'rejected': return runner.value.reject_reason || '可修改资料后重新提交。'
    case 'suspended': return (runner.value.reject_reason ? '暂停原因：' + runner.value.reject_reason + '。' : '') + '请联系客服申请复核，由校区管理员恢复资格。'
    default: return ''
  }
})

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async () => {
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  // 首次进入才显示整页加载，返回页面时静默刷新跑腿申请状态。
  loadFailed.value = false
  loading.value = !loaded
  try {
    const result = await getExpressPickupRunnerProfile(auth.accessToken)
    runner.value = result.runner
    if (result.runner) {
      realName.value = result.runner.real_name
      phone.value = result.runner.phone
    }
  } catch (error) {
    loadFailed.value = true
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loaded = true
    loading.value = false
  }
}

const submit = async () => {
  if (!auth.accessToken) return
  if (!realName.value.trim()) return toast('请填写真实姓名')
  if (!/^1[3-9]\d{9}$/.test(phone.value)) return toast('请填写正确的手机号')
  submitting.value = true
  try {
    runner.value = await applyExpressPickupRunner(auth.accessToken, { real_name: realName.value.trim(), phone: phone.value })
    toast('申请已提交，请等待审核')
  } catch (error) {
    toast(error instanceof Error ? error.message : '提交失败')
  } finally {
    submitting.value = false
  }
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void load()
})
</script>

<style scoped>
@import './pickup.css';
.page { min-height: 100vh; background: #f5f6f8; padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.empty { padding: 160rpx 0; text-align: center; color: #9ca3af; font-size: 26rpx; }
.status-card { border-radius: 20rpx; padding: 32rpx; background: #ebf9ee; margin-bottom: 16rpx; }
.status-card.active { background: #ecfdf5; }
.status-card.rejected { background: #fef2f2; }
.status-title { font-size: 30rpx; font-weight: 700; color: #111827; display: block; }
.status-desc { font-size: 24rpx; color: #6b7280; margin-top: 8rpx; display: block; line-height: 1.6; }
.section { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx; }
.field { display: flex; align-items: center; padding: 24rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.field:last-child { border-bottom: none; }
.field-label { width: 180rpx; font-size: 26rpx; color: #374151; }
.field-input { flex: 1; font-size: 26rpx; color: #111827; }
.tip { font-size: 22rpx; color: #9ca3af; line-height: 1.6; padding: 24rpx 8rpx; }
.submit { background: #20a94c; color: #fff; border-radius: 999rpx; font-size: 30rpx; }

.pickup-surface .field { padding:19rpx 0; }
.pickup-surface .field-label { display:flex; align-items:center; gap:12rpx; width:234rpx; flex-shrink:0; font-size:26rpx; font-weight:650; color:#19221d; }
.parcel-symbol { width:42rpx; height:42rpx; mix-blend-mode:multiply; }
.field .field-input { font-size:26rpx; color:#17231d; min-width:0; }

.apply-intro { display:flex; align-items:center; gap:22rpx; padding:30rpx; margin-bottom:20rpx; background:linear-gradient(115deg,#f7fff8,#d8f6e2); border-radius:28rpx; font-size:25rpx; color:#42644a; }
.application-icon { width:142rpx; height:140rpx; border-radius:30rpx; }
.apply-title { font-size:38rpx; font-weight:800; color:#132619; margin-bottom:12rpx; }
.page .tip { font-size:25rpx; color:#56695a; }

</style>
