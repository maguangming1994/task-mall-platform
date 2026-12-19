<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_rider" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <CampusArt :name="state?.status === 'approved' || state?.status === 'pending' ? 'landscape' : 'rider'" class="rider-art" :class="{compact: ['approved','pending'].includes(state?.status || '')}" />
    <view v-if="loading" class="state-panel">正在读取认证状态…</view>

    <button v-else-if="failed" class="submit" @click="load()">资格读取失败，点击重试</button>
    <view v-else-if="eligibility?.can_take_orders" class="state-panel approved">
      <CampusArt name="verified" class="verified-art" />
      <text class="state-title">{{ state?.status === 'approved' ? '骑手认证已通过' : '本校区接单资格已开通' }}</text>
      <text class="state-copy">你现在已具备接单资格，可前往快递代取等配送场景接单。</text>
      <view v-if="state?.status === 'approved'" class="result-row"><text>姓名</text><strong>{{ state.real_name }}</strong></view>
      <view v-if="state?.status === 'approved'" class="result-row"><text>学号</text><strong>{{ state.student_no }}</strong></view>
      <view v-if="modules.isEnabled('module_express_pickup')" class="rider-go" @click="goHall">前往跑腿大厅 ›</view>
      <view v-if="state?.status === 'approved'" class="result-row"><text>认证时间</text><strong>{{ state.reviewed_at ? formatDateTime(state.reviewed_at) : '—' }}</strong></view>
    </view>

    <view v-else-if="eligibility?.runner_status === 'suspended'" class="state-panel">
      <text class="state-title">跑腿资格已暂停</text>
      <text class="state-copy">{{ eligibility.runner_reason || '请联系管理员复核接单资格。' }}</text>
      <button class="rider-go" @click="contactSupport">联系客服复核</button>
    </view>
    <view v-else-if="eligibility?.other_campus || state?.status === 'approved' || eligibility?.runner_status === 'pending'" class="state-panel">
      <text class="state-title">{{ eligibility?.runner_status === 'pending' ? '跑腿申请审核中' : '本校区暂未开通接单资格' }}</text>
      <text class="state-copy">{{ eligibility?.runner_reason || (eligibility?.other_campus ? '原校区的认证不适用于当前校区。' : '请前往跑腿大厅查看申请状态。') }}</text>
      <button v-if="modules.isEnabled('module_express_pickup')" class="rider-go" @click="goHall">查看跑腿资格</button>
    </view>
    <view v-else-if="state?.status === 'pending'" class="state-panel pending">
      <CampusArt name="checking" class="pending-art" />
      <text class="state-title">审核中</text>
      <view class="rider-track"><view class="step completed">资料已提交</view>
        <view class="step current">平台审核中</view>
        <view class="step">等待结果</view></view>
      <text class="state-copy">你的骑手申请已提交，管理员会在 1-3 个工作日内完成审核，结果将通过站内通知发送。</text>
    </view>

    <view v-else class="form-panel">
      <view v-if="state?.status === 'rejected'" class="notice danger">
        上次审核未通过：{{ state.review_note || '请核对资料后重新提交' }}
      </view>

      <view class="field">
        <view class="field-label"><CampusArt name="person" class="field-art" />真实姓名</view>
        <input v-model="form.real_name" class="input" maxlength="40" placeholder="请输入真实姓名" />
      </view>
      <view class="field">
        <view class="field-label"><CampusArt name="phone" class="field-art" />手机号</view>
        <input v-model="form.phone" class="input" type="number" maxlength="11" placeholder="请输入本人实名手机号" />
      </view>
      <view class="field">
        <view class="field-label"><CampusArt name="student" class="field-art" />学号</view>
        <input v-model="form.student_no" class="input" maxlength="40" placeholder="请输入教务系统学号" />
      </view>
      <view class="field">
        <view class="field-label"><CampusArt name="id" class="field-art" />身份证号</view>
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
import CampusArt from '@/components/CampusArt.vue'
import { computed, reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { loadRiderApplication, submitRiderApplication, type RiderApplication, type RiderApplicationResult } from '@/api/rider'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'

const auth = useAuthStore()
function contactSupport() { uni.navigateTo({ url: '/pages/support/index?panel=contact' }) }
function goHall() { uni.navigateTo({ url: '/pages-express/runner-hall' }) }
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_rider'))
const state = ref<RiderApplication | null>(null)
const eligibility = ref<RiderApplicationResult | null>(null)
const failed = ref(false)
let sequence = 0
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
  const current = ++sequence
  loading.value = true
  failed.value = false
  try {
    const result = await loadRiderApplication(auth.accessToken)
    if (current !== sequence) return
    eligibility.value = result
    state.value = result.application
    if (result.application) {
      form.real_name = result.application.real_name
      form.student_no = result.application.student_no
      front.fileId = front.fileId || result.application.id_card_front_url
      back.fileId = back.fileId || result.application.id_card_back_url
      student.fileId = student.fileId || (result.application.student_card_url ?? '')
    }
  } catch (error) {
    if (current !== sequence) return
    failed.value = true
    uni.showToast({ title: error instanceof Error ? error.message : '认证状态加载失败', icon: 'none' })
  } finally {
    if (current === sequence) loading.value = false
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
    eligibility.value = result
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
.hero { background: linear-gradient(135deg, #00b875, #fbbf24); border-radius: 28rpx; padding: 30rpx; color: #fff; display: flex; align-items: center; gap: 24rpx; box-shadow: 0 18rpx 40rpx rgba(0, 154, 93, 0.22); }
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
.upload-plus { font-size: 40rpx; color: #00b875; }
.upload-text { font-size: 22rpx; color: #94a3b8; text-align: center; padding: 0 8rpx; }
.upload-caption { font-size: 21rpx; color: #94a3b8; text-align: center; }
.submit { height: 92rpx; line-height: 92rpx; background: #00b875; color: #fff; font-size: 30rpx; border-radius: 999rpx; box-shadow: 0 16rpx 30rpx rgba(0, 154, 93, 0.26); }
.submit[disabled] { opacity: 0.55; }
.secure-tip { text-align: center; font-size: 22rpx; color: #94a3b8; }

.page { padding: 0 20rpx calc(100rpx + env(safe-area-inset-bottom)); background: linear-gradient(#d5f8f8,#f8faf4 390rpx,#faf8f5); color: #111c29; }
.scenery { height: 152rpx; margin: 0 -20rpx; }
.card,.event-card,.trip-card,.form-panel,.state-panel { border: 1px solid #fff; border-radius: 28rpx; background: #fffefd; box-shadow: 0 8rpx 20rpx #644a2410; }
.section-title,.event-title,.route-text,.field-label { color: #0c1521; font-weight: 700; }
.field-art { width: 48rpx; height: 48rpx; margin-right: 12rpx; display: inline-block; vertical-align: middle; mix-blend-mode: multiply; }
.submit,.fab,.action.primary { background: linear-gradient(110deg,#00c783,#00ad69); font-weight: 700; font-size: 32rpx; border-radius: 54rpx; }
.input,.picker,.textarea { background: #f6f7f6; border-radius: 18rpx; color: #151e2c; }

.rider-art { height:305rpx; margin:0 -20rpx; }
.pending-art { width:388rpx; height:350rpx; }
.verified-art { width:582rpx; height:392rpx; }
.rider-track { font-size:23rpx; color:#08794e; background:#effbf2; border-radius:22rpx; padding:22rpx; margin:16rpx 0; }
.state-panel .state-title { font-weight:800; color:#0f1728; font-size:46rpx; }
.approved .state-title { color:#008e4c; }
.rider-go { width:100%; background:#00b86b; color:white; border-radius:48rpx; text-align:center; line-height:90rpx; font-weight:700; order:2; margin-top:34rpx; }
.page .field { display:flex; flex-direction:row; align-items:center; gap:12rpx; }
.field-label { width:224rpx; font-size:26rpx; }
.field .input { flex:1; min-width:0; }
.upload-empty { background:#f6fbf6; border-color:#afcdb9; }
.upload-plus { color:#00ac6d; }
.submit[disabled] { background:#e1e3e6; color:#767d89; box-shadow:none; }


.rider-art.compact { height:158rpx; }
.form-panel .submit { width:100%; opacity:1; }
.rider-track { display:flex; width:100%; background:none; padding:0; margin:42rpx 0; }
.step { flex:1; position:relative; text-align:center; color:#676e75; }
.step::before { content:''; display:block; margin:0 auto 14rpx; width:36rpx; height:36rpx; border-radius:50%; border:3rpx solid #dadddf; background:white; }
.step.completed::before { content:'✓'; color:white; background:#00ba70; border-color:#00ba70; line-height:36rpx; }
.step.current::before { border-color:#00ba70; background:radial-gradient(circle,#00ba70 40%,white 44%); }
.step + .step::after { content:''; position:absolute; top:20rpx; right:calc(50% + 21rpx); width:calc(100% - 42rpx); height:3rpx; background:#dadddf; }
.step.current::after { background:#00ba70; }

</style>