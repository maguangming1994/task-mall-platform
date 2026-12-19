<template>
  <view :style="navAreaStyle" class="page community-green green-form ad-form">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_community_ad" />
    <template v-else>
      <view class="green-top">
        <button class="green-back" aria-label="返回" @click="returnWall">‹</button>
        <text class="green-heading">社区广告投放</text>
      </view>
      <view class="green-sheet green-tabs"><text class="selected">社区广告投放</text><text @click="openHistory">历史投放</text></view>
      <view class="ad-hint"><text class="ci ci-horn" />按学校、按天投放，审核后在社区首页展示。</view>
      <view class="card board-row">
        <view class="field-head"><text class="ci ci-grid" /><text>投放板块</text><text class="field-tip">固定板块</text></view>
        <view class="section-chip">业务推广　✓</view>
        <text class="field-note">面向校园同学推广业务、服务或活动信息，提交后需人工审核。</text>
      </view>

      <view class="card">
        <view class="field-head"><text class="ci ci-cap" /><text>选择投放学校</text><text class="field-tip">{{ schools.length ? `已选 ${schools.length} 所` : '未选择' }}</text></view>
        <view class="school-summary" @click="openSchools">

          <view class="school-copy">
            <text v-if="schools.length" class="school-title">{{ schools.length ? `已选 ${schools.length} 所学校` : '选择投放学校' }}</text>
            <text class="school-sub">{{ schools.length ? `合计 ¥${formatYuan(schoolsTotal)} · 每所学校可单独设置时长` : '支持多选，按学校分别选择投放天数' }}</text>
          </view>
          <text class="arrow">›</text>
        </view>
        <view v-if="schools.length" class="selected-list">
          <view v-for="school in schools" :key="school.id" class="selected-row">
            <view class="selected-copy"><text class="selected-name">{{ school.name }}</text><text class="selected-city">{{ school.city || '—' }}</text></view>
            <text class="selected-days">{{ school.days }} 天 · ¥{{ formatYuan(priceOfDays(school.days)) }}</text>
          </view>
        </view>
      </view>

      <view class="card">
        <view class="field-head"><text class="ci ci-edit" /><text>投放内容</text><text class="field-count">{{ unicodeLength(content) }}/2000</text></view>
        <textarea v-model="content" class="content-input" :maxlength="2000" placeholder="说明推广内容、面向人群和服务信息，审核通过后展示在所选学校社区首页" />
        <view class="rules">
          <text>· 不发布虚假承诺、诱导交易或违反校园规范的内容</text>
          <text>· 图片需清晰真实，最多 9 张</text>
        </view>
      </view>

      <view class="card">
        <view class="field-head"><text class="ci ci-image" /><text>投放图片</text><text class="field-count">{{ images.length }}/9</text></view>
        <view class="upload-grid">
          <view v-for="image in images" :key="image.fileId" class="upload-item">
            <image :src="image.previewUrl" mode="aspectFill" />
            <text class="upload-remove" @click="removeImage(image.fileId)">×</text>
          </view>
          <view v-if="images.length < 9" class="upload-add" @click="addImage">
            <text class="ci ci-camera" />
            <small>{{ uploading ? '上传中…' : '添加图片' }}</small>
          </view>
        </view>
        <view v-if="uploadError" class="inline-error"><text>{{ uploadError }}</text><text @click="addImage">重试上传</text></view>
      </view>

      <view class="card">
        <view class="field-head"><text class="ci ci-card" /><text>支付方式</text><text class="field-tip">审核未通过将按原路退款</text></view>
        <view v-if="loadingPayment" class="payment-state">支付方式加载中…</view>
        <view v-else-if="!paymentOptions.length" class="payment-state">暂无可用的支付方式，请稍后再试。</view>
        <template v-else>
          <view
            v-for="item in paymentOptions"
            :key="item.code"
            :class="['pay-option', { on: paymentMethod === item.code, disabled: !item.enabled }]"
            @click="pickPaymentMethod(item.code)"
          >
            <view v-if="item.code === 'wechat'" class="wechat-symbol"><text>••</text><text>••</text></view>
            <text v-else :class="['ci', item.code === 'wallet' ? 'ci-wallet' : 'ci-qr', item.code]" />
            <view class="pay-copy"><text>{{ item.label }}</text><text class="pay-sub">{{ item.subtitle || item.reason }}</text></view>
            <view class="pay-radio" />
          </view>
        </template>
      </view>

      <view v-if="submitError" class="submit-error"><text>{{ submitError }}</text></view>
      <view v-else-if="packagesEmpty && !loadingPayment" class="package-notice"><text class="ci ci-horn" />暂无可用的投放套餐，请稍后再试。</view>

      <view v-if="schools.length && packages.length && !validPackages" class="submit-error">投放套餐已变更，请重新选择投放天数。</view>
      <view class="bottom-bar">
        <view class="total"><text class="total-label">合计</text><text class="total-amount">¥{{ formatYuan(schoolsTotal) }}</text></view>
        <button class="submit-btn" :disabled="submitting || uploading || loadingPayment || !validPackages || !content.trim() || !validMethod" :loading="submitting" @click="submit">提交审核</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { apiUrl } from '@/api/http'
import {
  createCommunityAdCampaign,
  createCommunityPromotionKey,
  listCommunityAdPackages,
  type CommunityAdPackageItem,
  type CommunityPaymentCapabilities,
  type CommunityPromotionPaymentMethod,
} from '@/api/community-promotion'
import {
  clearSelectedAdSchools,
  formatYuan,
  readSelectedAdSchools,
  writeSelectedAdSchools,
  type SelectedAdSchool,
} from '@/utils/communityPromotion'
import { requestCommunityWechatPayment } from '@/utils/communityPay'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { redirectToLogin } from '@/utils/authRedirect'
import { unicodeLength } from '@/utils/textInput'
import { defaultSceneMethod, scenePaymentOptions } from '@/platform/scenePayment'

interface EditableAdImage {
  fileId: string
  url: string
  previewUrl: string
}

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_community_ad'))
const auth = useAuthStore()
const schools = ref<SelectedAdSchool[]>([])
const content = ref('')
const images = ref<EditableAdImage[]>([])
const packages = ref<CommunityAdPackageItem[]>([])
const payment = ref<CommunityPaymentCapabilities | null>(null)
const paymentMethod = ref<CommunityPromotionPaymentMethod | ''>('')
const loadingPayment = ref(false)
const uploading = ref(false)
const submitting = ref(false)
const uploadError = ref('')
const submitError = ref('')
const packagesEmpty = ref(false)
const submitKey = ref(createCommunityPromotionKey('ad'))

const schoolsTotal = computed(() => schools.value.reduce((sum, school) => sum + priceOfDays(school.days), 0))
const validPackages = computed(() => schools.value.length > 0 &&
  schools.value.every(school => packages.value.some(item => item.days === school.days)))
const paymentOptions = computed(() => scenePaymentOptions('community_promotion'))

const validMethod = computed(() => paymentOptions.value.some(item => item.enabled && item.code === paymentMethod.value))

onLoad(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) { redirectToLogin(); return }
  await loadPaymentOptions()
})

onShow(() => {
  const stored = readSelectedAdSchools()
  if (!stored.length) return
  schools.value = stored
  clearSelectedAdSchools()
})

async function loadPaymentOptions() {
  loadingPayment.value = true
  submitError.value = ''
  try {
    const result = await listCommunityAdPackages(auth.accessToken, 'community_ad')
    packages.value = result.items
    payment.value = result.payment
    const selectedMethod = paymentMethod.value
    const selectedCapability = selectedMethod ? paymentOptions.value.find(item => item.code === selectedMethod) : undefined
    if (!selectedCapability?.enabled) paymentMethod.value = defaultSceneMethod('community_promotion') || ''
    packagesEmpty.value = !result.items.length
  } catch (error) {
    submitError.value = errorMessage(error)
  } finally {
    loadingPayment.value = false
  }
}

function priceOfDays(days: number) {
  return packages.value.find(item => item.days === days)?.price_cents || 0
}

function openSchools() {
  writeSelectedAdSchools(schools.value)
  uni.navigateTo({ url: '/pages/community-ad-schools/index' })
}

function returnWall() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/community/index' })
}
function openHistory() {
  uni.navigateTo({ url: '/pages/community-ad-history/index' })
}

async function addImage() {
  if (!auth.accessToken || uploading.value || images.value.length >= 9) return
  uploading.value = true
  uploadError.value = ''
  try {
    const uploaded = await chooseAndUploadPrivateImage(auth.accessToken, 'community')
    images.value.push({
      fileId: uploaded.fileId,
      url: apiUrl(`/files/${uploaded.fileId}/content`),
      previewUrl: uploaded.previewUrl,
    })
  } catch (error) {
    uploadError.value = errorMessage(error)
  } finally {
    uploading.value = false
  }
}

function removeImage(fileId: string) {
  images.value = images.value.filter(item => item.fileId !== fileId)
}

function pickPaymentMethod(method: CommunityPromotionPaymentMethod) {
  const option = paymentOptions.value.find(item => item.code === method)
  if (!option?.enabled) {
    uni.showToast({ title: option?.reason || '该支付方式暂不可用', icon: 'none' })
    return
  }
  paymentMethod.value = method
}

async function submit() {
  if (submitting.value || uploading.value || loadingPayment.value || !auth.accessToken) return
  submitError.value = ''
  if (!schools.value.length) { submitError.value = '请至少选择一所投放学校。'; return }
  if (unicodeLength(content.value.trim()) < 5) { submitError.value = '投放内容至少需要 5 个字符。'; return }
  const method = paymentMethod.value
  if (!validPackages.value) { submitError.value = '投放套餐已变更，请重新选择投放天数。'; return }
  if (!method || !validMethod.value) { submitError.value = '请选择可用的支付方式。'; return }

  submitting.value = true
  try {
    const result = await createCommunityAdCampaign(auth.accessToken, {
      section: 'business_promotion',
      content: content.value.trim(),
      images: images.value.map(item => item.url),
      schools: schools.value.map(school => ({ campus_id: school.campusId, days: school.days })),
      payment_method: method,
    }, submitKey.value)
    if (result.payment && method !== 'wallet') {
      await requestCommunityWechatPayment(result.payment.client_payload)
    }
    uni.showToast({ title: '已提交审核', icon: 'success' })
    submitKey.value = createCommunityPromotionKey('ad')
    schools.value = []
    content.value = ''
    images.value = []
    clearSelectedAdSchools()
    setTimeout(() => uni.redirectTo({ url: '/pages/community-ad-history/index' }), 600)
  } catch (error) {
    submitError.value = errorMessage(error)
    submitting.value = false
  }
}

function errorMessage(error: unknown) {
  return error instanceof Error ? error.message : '操作失败，请稍后重试。'
}
</script>

<style scoped>
@import "../community/community.css";

.page{min-height:100vh;padding:24rpx 24rpx 220rpx;box-sizing:border-box;background:linear-gradient(180deg,#F2FAF5 0,#F4F6F4 420rpx);color:#191B1F}
.hero{display:flex;align-items:flex-start;justify-content:space-between;gap:20rpx;padding:8rpx 4rpx 4rpx}
.hero-copy text{display:block}
.hero-title{color:#191B1F;font-size:22px;font-weight:900;letter-spacing:1rpx}
.hero-sub{margin-top:8rpx;color:#767C85;font-size:12px;line-height:1.5}
.history-link{padding:10rpx 18rpx;flex:none;border-radius:999rpx;background:#E7F9EF;color:#08A152;font-size:12px;font-weight:800}
.card{margin-top:18rpx;padding:26rpx;border-radius:24rpx;background:#fff;box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.field-head{display:flex;align-items:center;justify-content:space-between;gap:16rpx;color:#191B1F;font-size:14px;font-weight:800}
.field-tip,.field-count{color:#AEB3BB;font-size:11px;font-weight:400}
.field-note{display:block;margin-top:12rpx;color:#767C85;font-size:11px;line-height:1.55}
.section-chip{display:inline-flex;align-items:center;margin-top:16rpx;padding:12rpx 24rpx;border-radius:999rpx;background:#E7F9EF;color:#08A152;font-size:13px;font-weight:800;box-shadow:inset 0 0 0 2rpx #0BBF63}
.school-summary{display:flex;align-items:center;gap:16rpx;margin-top:16rpx;padding:20rpx;border-radius:18rpx;background:#F7F9F7}
.school-icon{display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;flex:none;border-radius:18rpx;background:#E7F9EF;color:#08A152;font-size:14px;font-weight:900}
.school-copy{min-width:0;flex:1}
.school-copy text{display:block}
.school-title{color:#191B1F;font-size:14px;font-weight:800}
.school-sub{margin-top:4rpx;color:#767C85;font-size:11px;line-height:1.5}
.arrow{flex:none;color:#AEB3BB;font-size:20px}
.selected-list{margin-top:14rpx;border-radius:18rpx;background:#FBFCFB}
.selected-row{display:flex;align-items:center;justify-content:space-between;gap:16rpx;padding:16rpx 18rpx}
.selected-row+.selected-row{border-top:1rpx solid #F0F3F1}
.selected-copy{min-width:0}
.selected-copy text{display:block}
.selected-name{overflow:hidden;color:#191B1F;font-size:13px;font-weight:700;text-overflow:ellipsis;white-space:nowrap}
.selected-city{margin-top:3rpx;color:#AEB3BB;font-size:10px}
.selected-days{flex:none;color:#08A152;font-size:11px;font-weight:800}
.content-input{width:100%;height:300rpx;margin-top:14rpx;color:#191B1F;font-size:14px;line-height:1.7}
.rules{margin-top:12rpx}
.rules text{display:block;color:#AEB3BB;font-size:11px;line-height:1.6}
.upload-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12rpx;margin-top:16rpx}
.upload-item,.upload-add{position:relative;height:190rpx;overflow:hidden;border-radius:18rpx}
.upload-item{background:#F7F9F8}
.upload-item image{width:100%;height:100%}
.upload-remove{position:absolute;right:8rpx;top:8rpx;display:flex;align-items:center;justify-content:center;width:38rpx;height:38rpx;border-radius:50%;background:rgba(23,26,23,.6);color:#fff;font-size:24rpx}
.upload-add{display:flex;flex-direction:column;align-items:center;justify-content:center;border:2rpx dashed #D7DBD8;background:#F7F9F8;color:#AEB3BB}
.upload-plus{font-size:38rpx}
.upload-add small{margin-top:6rpx;font-size:10px}
.inline-error{display:flex;justify-content:space-between;gap:16rpx;margin-top:14rpx;color:#FF3B30;font-size:12px}
.inline-error text:last-child{flex:none;color:#08A152;font-weight:700}
.payment-state{padding:24rpx 0;color:#767C85;font-size:13px;text-align:center}
.pay-option{display:flex;align-items:center;gap:14rpx;margin-top:12rpx;padding:18rpx;border:2rpx solid #EDEFEF;border-radius:18rpx}
.pay-option.on{border-color:#0BBF63;background:#F0FBF5}
.pay-option.disabled{opacity:.55}
.pay-icon{display:flex;align-items:center;justify-content:center;width:52rpx;height:52rpx;flex:none;border-radius:14rpx;font-size:13px;font-weight:900}
.pay-icon.wallet{background:#E7F9EF;color:#08A152}
.pay-icon.saobei{background:#EAF3FF;color:#1677FF}
.pay-icon.wechat{background:#EAF7EE;color:#07C160}
.pay-copy{min-width:0;flex:1}
.pay-copy text{display:block;color:#191B1F;font-size:13px;font-weight:800}
.pay-sub{margin-top:3rpx;color:#AEB3BB;font-size:10px;font-weight:400;line-height:1.4}
.pay-radio{color:#0BBF63;font-size:16px;font-weight:900}
.package-notice{display:flex;align-items:center;gap:12rpx;margin:18rpx 32rpx 0;padding:18rpx 22rpx;border-radius:18rpx;background:linear-gradient(100deg,#fff1ce,#fffaf0);color:#805011;font-size:25rpx}
.green-form .package-notice .ci{color:#bd790a;width:30rpx;height:30rpx}
.submit-error{margin:18rpx 32rpx 0;padding:20rpx 24rpx;border-radius:18rpx;background:#FFEEEA;color:#FF3B30;font-size:12px;line-height:1.55}
.bottom-bar{position:fixed;z-index:900;right:0;bottom:0;left:0;display:flex;align-items:center;gap:20rpx;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));border-top:1rpx solid #EDEFEF;background:#fff;box-shadow:0 -8rpx 24rpx rgba(23,26,23,.05)}
.total{min-width:0;flex:1}
.total text{display:block}
.total-label{color:#767C85;font-size:11px}
.total-amount{color:#F2620A;font-size:22px;font-weight:900}
.submit-btn{width:300rpx;height:84rpx;flex:none;margin:0;padding:0;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:15px;font-weight:800;line-height:84rpx;box-shadow:0 12rpx 28rpx rgba(11,191,99,.3)}
.submit-btn::after{border:0}
.submit-btn[disabled]{opacity:.45;box-shadow:none}


.ad-form.green-form .pay-option{min-height:52rpx;gap:30rpx;padding:5rpx 6rpx}
.ad-form.green-form .pay-option .pay-radio{width:29rpx;height:29rpx;border:2rpx solid #c4cccf;box-sizing:border-box;flex:none}
.ad-form.green-form .pay-option.on .pay-radio{background:#00a342;border-color:#00a342;box-shadow:inset 0 0 0 5rpx white}
.ad-form.green-form .pay-option .pay-copy{font-size:27rpx;color:#121b17;font-weight:650}
.ad-form.green-form .pay-option .pay-sub{font-size:23rpx;font-weight:400;color:#636b69}
.ad-form.green-form .pay-option .ci,.wechat-symbol{width:41rpx;height:41rpx;flex:none;position:relative}
.wechat-symbol text{position:absolute;left:0;top:3rpx;width:32rpx;height:26rpx;line-height:20rpx;font-size:14rpx;letter-spacing:3rpx;text-align:center;border-radius:50%;background:#00b314;color:white}
.wechat-symbol text+text{top:15rpx;left:14rpx;width:28rpx;height:24rpx;border:2rpx solid white}
.ad-form .card .upload-add small{font-size:24rpx}
.ad-form .bottom-bar .total-label{font-size:29rpx;color:#303731}

</style>
