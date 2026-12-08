<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_rider" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="hero">
      <view class="hero-icon">骑</view>
      <view class="hero-main">
        <text class="hero-title">校园骑手认证</text>
        <text class="hero-sub">认证通过后可承接校园代取、跑腿等配送订单</text>
      </view>
    </view>

    <view v-if="loading" class="state-panel">正在读取认证状态…</view>

    <view v-else-if="state?.status === 'approved'" class="state-panel approved">
      <text class="approved-mark">✓</text>
      <text class="state-title">骑手认证已通过</text>
      <text class="state-copy">你现在已具备接单资格，可前往快递代取等配送场景接单。</text>
      <view class="result-row"><text>姓名</text><strong>{{ state.real_name }}</strong></view>
      <view class="result-row"><text>学号</text><strong>{{ state.student_no }}</strong></view>
      <view class="result-row"><text>认证时间</text><strong>{{ state.reviewed_at ? formatDateTime(state.reviewed_at) : '—' }}</strong></view>
    </view>

    <view v-else-if="state?.status === 'pending'" class="state-panel pending">
      <text class="pending-mark">⏳</text>
      <text class="state-title">资料审核中</text>
      <text class="state-copy">你的骑手申请已提交，管理员会在 1-3 个工作日内完成审核，结果将通过站内通知发送。</text>
    </view>

    <view v-else class="form-panel">
      <view v-if="state?.status === 'rejected'" class="notice danger">
        上次审核未通过：{{ state.review_note || '请核对资料后重新提交' }}
      </view>

      <view class="field">
        <text class="field-label">真实姓名</text>
        <input v-model="form.real_name" class="input" maxlength="40" placeholder="请输入真实姓名" />
      </view>
      <view class="field">
        <text class="field-label">手机号</text>
        <input v-model="form.phone" class="input" type="number" maxlength="11" placeholder="请输入本人实名手机号" />
      </view>
      <view class="field">
        <text class="field-label">学号</text>
        <input v-model="form.student_no" class="input" maxlength="40" placeholder="请输入教务系统学号" />
      </view>
      <view class="field">
        <text class="field-label">身份证号</text>
        <input v-model="form.id_card_no" class="input" maxlength="18" placeholder="请输入 18 位身份证号码" />
      </view>

      <view class="upload-grid">
        <view class="upload-item" @click="upload('front')">
          <image v-if="front.preview" class="upload-img" :src="front.preview" mode="aspectFill" />
          <view v-else class="upload-empty">
            <text class="upload-plus">＋</text>
            <text class="upload-text">{{ front.fileId ? '已上传 · 点击更换' : '身份证正面' }}</text>
          </view>
          <text class="upload-caption">身份证人像面</text>
        </view>
        <view class="upload-item" @click="upload('back')">
          <image v-if="back.preview" class="upload-img" :src="back.preview" mode="aspectFill" />
          <view v-else class="upload-empty">
            <text class="upload-plus">＋</text>
            <text class="upload-text">{{ back.fileId ? '已上传 · 点击更换' : '身份证反面' }}</text>
          </view>
          <text class="upload-caption">身份证国徽面</text>
        </view>
        <view class="upload-item" @click="upload('student')">
          <image v-if="student.preview" class="upload-img" :src="student.preview" mode="aspectFill" />
          <view v-else class="upload-empty">
            <text class="upload-plus">＋</text>
            <text class="upload-text">{{ student.fileId ? '已上传 · 点击更换' : '学生证（选填）' }}</text>
          </view>
          <text class="upload-caption">学生证内页</text>
        </view>
      </view>

      <button class="submit" :disabled="!canSubmit || submitting" @click="submit">{{ submitting ? '提交中…' : '提交骑手认证' }}</button>
      <text class="secure-tip">证件材料仅用于骑手资质审核，平台会按隐私政策加密存储</text>
    </view>
  </template>
  </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { loadRiderApplication, submitRiderApplication, type RiderApplication } from '@/api/rider'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_rider'))
const state = ref<RiderApplication | null>(null)
const loading = ref(true)
const submitting = ref(false)
const uploading = ref<'front' | 'back' | 'student' | null>(null)

const form = reactive({ real_name: '', phone: '', student_no: '', id_card_no: '' })
const front = reactive({ fileId: '', preview: '' })
const back = reactive({ fileId: '', preview: '' })
const student = reactive({ fileId: '', preview: '' })

const phonePattern = /^1[3-9]\d{9}$/
const idPattern = /^\d{17}[\dXx]$/

const canSubmit = computed(() => (
  form.real_name.trim().length >= 2
  && phonePattern.test(form.phone.trim())
  && form.student_no.trim().length > 0
  && idPattern.test(form.id_card_no.trim())
  && !!front.fileId
  && !!back.fileId
))

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})

async function load() {
  if (!auth.isAuthenticated) return navigateToLogin('/pages/rider-verification/index')
  loading.value = state.value === null
  try {
    const result = await loadRiderApplication(auth.accessToken)
    state.value = result.application
    if (result.application) {
      form.real_name = result.application.real_name
      form.student_no = result.application.student_no
      front.fileId = front.fileId || result.application.id_card_front_url
      back.fileId = back.fileId || result.application.id_card_back_url
      student.fileId = student.fileId || (result.application.student_card_url ?? '')
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '认证状态加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function upload(side: 'front' | 'back' | 'student') {
  if (!auth.accessToken || uploading.value !== null) return
  uploading.value = side
  try {
    const result = await chooseAndUploadPrivateImage(auth.accessToken, 'rider_application')
    const target = side === 'front' ? front : side === 'back' ? back : student
    target.fileId = result.fileId
    target.preview = result.previewUrl
  } catch (error) {
    if (error instanceof Error && /cancel/i.test(error.message)) return
    uni.showToast({ title: error instanceof Error ? error.message : '图片上传失败', icon: 'none' })
  } finally {
    uploading.value = null
  }
}

async function submit() {
  if (!canSubmit.value || submitting.value) return
  submitting.value = true
  try {
    const result = await submitRiderApplication(auth.accessToken, {
      real_name: form.real_name.trim(),
      phone: form.phone.trim(),
      student_no: form.student_no.trim(),
      id_card_no: form.id_card_no.trim().toUpperCase(),
      id_card_front_url: front.fileId,
      id_card_back_url: back.fileId,
      student_card_url: student.fileId || null,
    })
    state.value = result.application
    uni.showToast({ title: '已提交，等待审核', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提交失败，请稍后重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #ea580c, #fbbf24); border-radius: 28rpx; padding: 30rpx; color: #fff; display: flex; align-items: center; gap: 24rpx; box-shadow: 0 18rpx 40rpx rgba(234, 88, 12, 0.22); }
.hero-icon { width: 90rpx; height: 90rpx; border-radius: 24rpx; background: rgba(255, 255, 255, 0.22); display: flex; align-items: center; justify-content: center; font-size: 40rpx; font-weight: 700; }
.hero-main { display: flex; flex-direction: column; gap: 8rpx; }
.hero-title { font-size: 34rpx; font-weight: 700; }
.hero-sub { font-size: 24rpx; opacity: 0.92; }
.state-panel { margin-top: 24rpx; background: #fff; border-radius: 24rpx; padding: 50rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 14rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.approved-mark { width: 96rpx; height: 96rpx; border-radius: 50%; background: #dcfce7; color: #15803d; display: flex; align-items: center; justify-content: center; font-size: 50rpx; }
.pending-mark { font-size: 56rpx; }
.state-title { font-size: 32rpx; font-weight: 600; color: #0f172a; }
.state-copy { font-size: 25rpx; color: #64748b; text-align: center; line-height: 1.7; }
.result-row { width: 100%; display: flex; justify-content: space-between; padding: 18rpx 8rpx; border-bottom: 1rpx solid #f1f5f9; font-size: 26rpx; color: #64748b; }
.result-row strong { color: #0f172a; font-weight: 600; }
.form-panel { margin-top: 24rpx; background: #fff; border-radius: 24rpx; padding: 30rpx; display: flex; flex-direction: column; gap: 24rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.notice { border-radius: 16rpx; padding: 18rpx 22rpx; font-size: 24rpx; line-height: 1.6; }
.notice.danger { background: #fef2f2; color: #b91c1c; }
.field { display: flex; flex-direction: column; gap: 10rpx; }
.field-label { font-size: 25rpx; color: #64748b; }
.input { height: 80rpx; background: #f8fafc; border-radius: 16rpx; padding: 0 22rpx; font-size: 27rpx; color: #0f172a; border: 1rpx solid #e2e8f0; box-sizing: border-box; }
.upload-grid { display: flex; gap: 16rpx; }
.upload-item { flex: 1; display: flex; flex-direction: column; gap: 8rpx; }
.upload-empty, .upload-img { width: 100%; height: 180rpx; border-radius: 18rpx; border: 1rpx dashed #cbd5e1; background: #f8fafc; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6rpx; overflow: hidden; }
.upload-img { border-style: solid; }
.upload-plus { font-size: 40rpx; color: #ea580c; }
.upload-text { font-size: 22rpx; color: #94a3b8; text-align: center; padding: 0 8rpx; }
.upload-caption { font-size: 21rpx; color: #94a3b8; text-align: center; }
.submit { height: 92rpx; line-height: 92rpx; background: #ea580c; color: #fff; font-size: 30rpx; border-radius: 999rpx; box-shadow: 0 16rpx 30rpx rgba(234, 88, 12, 0.26); }
.submit[disabled] { opacity: 0.55; }
.secure-tip { text-align: center; font-size: 22rpx; color: #94a3b8; }
</style>