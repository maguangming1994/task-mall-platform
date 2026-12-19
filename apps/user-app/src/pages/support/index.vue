<template>
  <view :style="navAreaStyle" class="page">
    <view class="subnav">
      <view class="back" role="button" aria-label="返回上一页" @click="goBack"><text>‹</text></view>
      <text class="nav-title">{{ panel === 'help' ? '帮助与反馈' : panel === 'contact' ? '联系客服' : '意见反馈' }}</text>
      <view class="nav-spacer" aria-hidden="true" />
    </view>

    <CampusArt class="support-sky" name="landscape" />
    <template v-if="panel === 'help'">
      <view class="card questions">
        <view class="query"><icon type="search" size="16" /><input v-model="query" placeholder="搜索常见问题" /></view>
        <view v-for="item in matches" :key="item.icon">
          <view class="qa-row" @click="expanded = expanded === item.icon ? '' : item.icon">
            <CampusArt :name="item.icon" class="question-icon" />
            <text class="question">{{ item.title }}</text><text class="chev">{{ expanded === item.icon ? '−' : '›' }}</text>
          </view>
          <view v-if="expanded === item.icon" class="answer">{{ item.answer }}</view>
        </view>
        <view v-if="!matches.length" class="answer">没有找到相关问题，可直接联系客服。</view>
      </view>
      <view class="card help-agent" @click="switchPanel('contact')">
        <CampusArt name="assistant" class="assistant" />
        <view><view class="agent-title">在线客服</view><view>工作日 9:00 - 21:00</view>
          <view>客服电话　400-820-1024</view><view>{{ support.qr_code_url ? '查看客服二维码' : '客服二维码待配置' }}</view>
        </view>
      </view>
      <view class="help-actions">
        <button v-if="modules.isLaunched('module_feedback')" class="help-secondary" @click="switchPanel('feedback')">意见反馈</button>
        <button class="help-primary" @click="switchPanel('contact')">联系客服</button>
      </view>
    </template>
    <template v-else-if="panel === 'contact'">
      <view class="card hotline">
        <CampusArt name="headset" class="headset" />
        <view class="agent-title">在线客服和热线</view>
        <view class="phone-number" @click="callService">400-820-1024</view>
      </view>
    <view class="card qr-card">
      <view class="sec-title"><text class="sec-name">客服二维码</text><text class="online-pill" :class="{ configured: Boolean(support.qr_code_url) }">{{ support.qr_code_url ? '已配置' : '待配置' }}</text></view>
      <view class="qr-stage">
        <view v-if="loading" class="qr-empty qr-loading" role="status" aria-live="polite">
          <view class="qr-spinner" aria-hidden="true" />
          <text>正在加载客服配置…</text>
        </view>
        <view v-else-if="loadError" class="qr-empty qr-error" role="alert">
          <text class="qr-empty-mark">!</text>
          <strong>客服二维码加载失败</strong>
          <text>{{ loadError }}</text>
          <button class="retry-button" @click="loadSupport">重新加载</button>
        </view>
        <view v-else-if="support.qr_code_url" class="qr-frame" role="button" aria-label="预览客服二维码" @click="previewQRCode">
          <image class="qr-image" :src="support.qr_code_url" mode="aspectFit" :show-menu-by-longpress="true" @error="loadError = '图片暂时无法显示，请重新加载'" />
        </view>
        <view v-else class="qr-empty">
          <text class="qr-empty-mark">码</text>
          <strong>客服二维码待配置</strong>
          <text>可拨打上方热线或返回帮助页提交意见反馈。</text>
        </view>
      </view>

      <text v-if="!loading && !loadError" class="scan-tip">{{ support.qr_code_url ? (support.qr_code_tip || '长按二维码识别，或使用扫一扫') : '配置后可扫码联系在线客服' }}</text>
      <button v-if="!loading && !loadError && support.qr_code_url" class="preview-button" @click="previewQRCode">查看二维码大图</button>
    </view>

    <view v-if="support.qr_code_url" class="card">
      <view class="sec-title"><text class="sec-name">扫码说明</text></view>
      <view class="guide-step"><strong>1</strong><text>长按二维码，选择识别图中二维码</text></view>
      <view class="guide-step"><strong>2</strong><text>进入客服小程序后发送你的问题</text></view>
      <view class="guide-step"><strong>3</strong><text>涉及订单或任务时，请同时提供相关编号</text></view>
    </view>

    </template>
    <view v-else-if="modules.isLaunched('module_feedback')" class="card feedback-card">
      <view class="agent-title">描述你遇到的问题或建议</view>
      <textarea v-model="feedback" :disabled="sending" class="feedback-input" maxlength="5000" placeholder="请输入详细内容，至少 5 个字" />
      <view class="char-count">{{ feedback.length }}/5000</view>
      <view class="agent-title">添加截图　{{ screenshots.length }}/3</view>
      <view class="feedback-files">
        <view v-for="(file, i) in screenshots" :key="file.fileId" class="feedback-image">
          <image :src="file.previewUrl" mode="aspectFill" @click="previewFile(i)" />
          <view class="remove-file" role="button" aria-label="移除截图" @click="!sending && screenshots.splice(i,1)">×</view>
        </view>
        <view v-if="screenshots.length < 3" class="plus-file" role="button" aria-label="添加截图" @click="pickFile">{{ uploading ? '…' : '＋' }}</view>
      </view>
      <view class="privacy-tip">请遮挡手机号、取件码等个人信息后再上传。</view>
      <button class="help-primary" :loading="sending" :disabled="sending || uploading" @click="submitFeedback">提交反馈</button>
    </view>
    <view v-else class="card answer">{{ modules.resolved ? '意见反馈暂未开放，可通过客服联系平台。' : '正在加载…' }}</view>
    <AppTabBar v-if="panel === 'help'" current-target="account" />
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import CampusArt from '@/components/CampusArt.vue'
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { createSupportTicket } from '@/api/support'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { onShow } from '@dcloudio/uni-app'
import { loadHomeContent, type HomeFloatingSupport } from '@/api/home'
import AppTabBar from '@/components/AppTabBar.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const support = ref<HomeFloatingSupport>({
  enabled: true,
  show_label: true,
  icon_text: '服',
  icon_url: '',
  label: '客服二维码',
  subtitle: '扫码添加校园客服',
  qr_code_url: '',
  qr_code_tip: '长按二维码识别，或使用扫一扫',
  position: 'right',
  bottom_offset_rpx: 170,
})
const loading = ref(false)
const loadError = ref('')
const feedback = ref('')
let supportLoaded = false

const auth = useAuthStore()
type Panel = 'help' | 'feedback' | 'contact'
const panel = ref<Panel>('help')
const expanded = ref('')
const query = ref('')
const faqs = [
  { icon: 'order', title: '如何接单？', answer: '进入任务大厅，选择任务并阅读领取条件和提交要求。点击立即接单后，可在我的任务中查看进度。' },
  { icon: 'points', title: '积分如何获取？', answer: '在任务大厅选择带积分奖励的任务，按要求完成并提交。奖励发放后可在资产明细中查看。' },
  { icon: 'store', title: '如何发布闲置？', answer: '进入闲置市场，点击发布，添加商品照片、价格与描述，确认信息后提交。' },
  { icon: 'seller', title: '如何联系卖家？', answer: '打开闲置商品详情，通过聊天入口联系卖家，可在消息列表中继续沟通。' },
]
const matches = computed(() => faqs.filter(f => (f.title + f.answer).includes(query.value.trim())))
const screenshots = ref<Array<{ fileId: string; previewUrl: string }>>([])
const uploading = ref(false)
const sending = ref(false)
onLoad(options => {
  if (options?.panel === 'contact' || options?.panel === 'feedback') panel.value = options.panel
})
function switchPanel(next: Panel) {
  if (next === 'feedback' && !auth.accessToken) return navigateToLogin('/pages/support/index?panel=feedback')
  panel.value = next
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
}
function callService() { uni.makePhoneCall({ phoneNumber: '4008201024' }) }
function previewFile(i: number) {
  uni.previewImage({ current: screenshots.value[i].previewUrl, urls: screenshots.value.map(f => f.previewUrl) })
}
async function pickFile() {
  if (sending.value || uploading.value || screenshots.value.length >= 3) return
  if (!auth.accessToken) return navigateToLogin('/pages/support/index?panel=feedback')
  uploading.value = true
  try {
    screenshots.value.push(await chooseAndUploadPrivateImage(auth.accessToken, 'support_feedback'))
  } catch (e) {
    if (!/cancel|取消/i.test(String(e))) uni.showToast({ title: e instanceof Error ? e.message : '上传失败', icon: 'none' })
  } finally { uploading.value = false }
}
async function submitFeedback() {
  if (sending.value || uploading.value) return
  if (!auth.accessToken) return navigateToLogin('/pages/support/index?panel=feedback')
  const content = feedback.value.trim()
  if (content.length < 5) return uni.showToast({ title: '请至少填写 5 个字', icon: 'none' })
  sending.value = true
  try {
    const ticket = await createSupportTicket(auth.accessToken, {
      category: 'other', subject: '意见反馈', related_type: 'feedback', content,
      attachment_file_ids: screenshots.value.map(f => f.fileId),
    })
    screenshots.value = []
    feedback.value = ''
    switchPanel('help')
    uni.showModal({ title: '反馈已提交', content: '客服工单号 ' + ticket.id, showCancel: false })
  } catch (e) {
    uni.showToast({ title: e instanceof Error ? e.message : '提交失败，请稍后重试', icon: 'none' })
  } finally { sending.value = false }
}

onShow(async () => {
  void modules.ensureReady()
  await loadSupport()
})

async function loadSupport() {
  if (loading.value) return
  // 已成功加载过客服配置时，返回页面只静默刷新，不再替换二维码区域。
  loading.value = !supportLoaded || !!loadError.value
  loadError.value = ''
  try {
    const content = await loadHomeContent()
    support.value = content.floating_support ?? { ...support.value, qr_code_url: '', qr_code_tip: '' }
    supportLoaded = true
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试'
    uni.showToast({ title: '客服二维码加载失败，请稍后重试', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function previewQRCode() {
  if (!support.value.qr_code_url) return
  uni.previewImage({ current: support.value.qr_code_url, urls: [support.value.qr_code_url] })
}

function goBack() {
  if (panel.value !== 'help') return switchPanel('help')
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<style scoped>
.support-topbar{display:flex;align-items:center;justify-content:space-between;height:84rpx;padding:max(calc(var(--status-bar-height) + 4rpx), var(--tm-custom-header-top, 0px)) 4rpx 0;box-sizing:content-box}.support-back{display:flex;width:64rpx;height:64rpx;align-items:center;justify-content:center;border-radius:18rpx;color:#10283f;font-size:30px;font-weight:350;line-height:1}.support-topbar-spacer{width:64rpx;height:64rpx}.support-page-title{color:#0d2740;font-size:22px;font-weight:950}
.page{min-height:100vh;padding:30rpx 26rpx 100rpx;box-sizing:border-box;background:radial-gradient(circle at 90% 0,rgba(55,211,211,.24),transparent 28%),linear-gradient(180deg,#eefaff 0,#f8fbfc 48%,#f5f8fa 100%)}
.support-hero{position:relative;overflow:hidden;padding:34rpx 32rpx;border-radius:30rpx;background:linear-gradient(128deg,#075eb7 0%,#0b82bd 54%,#168b80 100%);box-shadow:0 18rpx 42rpx rgba(16,86,139,.24);color:#fff}.support-hero::before,.support-hero::after{content:'';position:absolute;border-radius:50%;background:rgba(255,255,255,.09)}.support-hero::before{right:-52rpx;top:-80rpx;width:220rpx;height:220rpx}.support-hero::after{right:104rpx;bottom:-96rpx;width:150rpx;height:150rpx}.support-hero-kicker,.support-hero-title,.support-hero-copy,.service-title,.service-subtitle,.scan-tip,.guide-title,.guide-step text,.qr-empty text,.qr-empty strong{position:relative;z-index:1;display:block}.support-hero-kicker{color:#dffbff;font-size:13px;font-weight:900;letter-spacing:.14em;text-shadow:0 2rpx 8rpx rgba(3,42,78,.2)}.support-hero-title{margin-top:12rpx;color:#fff;font-size:24px;font-weight:950;line-height:1.3;text-shadow:0 3rpx 12rpx rgba(3,42,78,.26)}.support-hero-copy{max-width:590rpx;margin-top:10rpx;color:#effdff;font-size:14px;font-weight:650;line-height:1.65;text-shadow:0 2rpx 8rpx rgba(3,42,78,.18)}
.qr-card{margin-top:22rpx;padding:27rpx;border:1rpx solid #d9e9ef;border-radius:30rpx;background:#fff;box-shadow:0 16rpx 38rpx rgba(38,85,111,.1)}.qr-card-head{display:flex;align-items:center}.service-avatar{position:relative;display:flex;align-items:center;justify-content:center;width:76rpx;height:76rpx;border-radius:23rpx;background:linear-gradient(145deg,#8cf27c,#40d7c0);color:#123a4d;font-size:17px;font-weight:950}.service-avatar i{position:absolute;right:-2rpx;top:-2rpx;width:15rpx;height:15rpx;border:4rpx solid #fff;border-radius:50%;background:#20c878}.service-copy{min-width:0;margin-left:18rpx;flex:1}.service-title{font-size:17px;font-weight:900}.service-subtitle{margin-top:5rpx;color:#74818b;font-size:13px}.online-pill{padding:6rpx 14rpx;border-radius:999rpx;background:#fff1d1;color:#b36b00;font-size:13px;font-weight:850}.online-pill.configured{background:#ddf8e9;color:#087b4b}
.qr-stage{display:flex;justify-content:center;margin-top:30rpx}.qr-frame{position:relative;width:440rpx;height:440rpx;padding:28rpx;border:1rpx solid #e2ebee;border-radius:28rpx;background:#fff;box-shadow:0 12rpx 30rpx rgba(25,85,114,.1);box-sizing:border-box}.qr-image{width:100%;height:100%;border-radius:14rpx}.corner{position:absolute;width:42rpx;height:42rpx;border-color:#1594da}.corner-a{left:12rpx;top:12rpx;border-left:6rpx solid #1594da;border-top:6rpx solid #1594da;border-radius:10rpx 0 0}.corner-b{right:12rpx;top:12rpx;border-right:6rpx solid #1594da;border-top:6rpx solid #1594da;border-radius:0 10rpx 0 0}.corner-c{left:12rpx;bottom:12rpx;border-left:6rpx solid #1594da;border-bottom:6rpx solid #1594da;border-radius:0 0 0 10rpx}.corner-d{right:12rpx;bottom:12rpx;border-right:6rpx solid #1594da;border-bottom:6rpx solid #1594da;border-radius:0 0 10rpx}.qr-empty{display:flex;width:440rpx;height:440rpx;align-items:center;justify-content:center;flex-direction:column;padding:40rpx;border:2rpx dashed #9ccfe0;border-radius:28rpx;background:#f4fbfd;box-sizing:border-box;text-align:center}.qr-empty-mark{display:flex!important;align-items:center;justify-content:center;width:100rpx;height:100rpx;border-radius:30rpx;background:#dff4fb;color:#0e6f9b;font-size:22px;font-weight:950}.qr-empty strong{margin-top:24rpx;color:#16364a;font-size:17px}.qr-empty text:last-child{margin-top:10rpx;color:#5f707c;font-size:14px;line-height:1.55}.scan-tip{margin-top:22rpx;color:#536773;font-size:14px;text-align:center}.preview-button{height:78rpx;margin-top:22rpx;border:0;border-radius:22rpx;background:linear-gradient(135deg,#126bdb,#118fa5);color:#fff;font-size:15px;font-weight:850;line-height:78rpx}.preview-button::after{border:0}
.qr-loading{gap:16rpx;color:#57717f}.qr-spinner{width:32rpx;height:32rpx;border:4rpx solid #ccebe8;border-top-color:#1b9f92;border-radius:50%;animation:support-spin .9s linear infinite}.qr-error .qr-empty-mark{background:#ffe7e2;color:#b42318}.retry-button{height:60rpx;margin-top:20rpx;padding:0 22rpx;border:1rpx solid #c74a3b;border-radius:15rpx;background:#fff;color:#b42318;font-size:13px;line-height:58rpx}.retry-button::after{border:0}
.guide-card{margin-top:22rpx;padding:28rpx;border:1rpx solid #deeaee;border-radius:28rpx;background:rgba(255,255,255,.92)}.guide-title{font-size:17px;font-weight:900}.guide-step{display:flex;align-items:center;gap:17rpx;margin-top:20rpx}.guide-step strong{display:flex;width:42rpx;height:42rpx;align-items:center;justify-content:center;flex:none;border-radius:14rpx;background:#fff1a8;color:#725500;font-size:13px}.guide-step text{color:#53636e;font-size:14px;line-height:1.45}
@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}}
@keyframes support-spin{to{transform:rotate(360deg)}}
/* ===== 新视觉（设计屏 51 support） ===== */
.page{--green:#0BBF63;--green-deep:#08A152;--green-soft:#E7F9EF;--t1:#191B1F;--t2:#767C85;--t3:#AEB3BB;--line:#EDEFEF;background:#F4F6F4!important;padding:0 0 150rpx;color:var(--t1)}
.subnav{display:flex;align-items:center;padding:max(calc(var(--status-bar-height,20px) + 8rpx), var(--tm-custom-header-top, 0px)) 20rpx 8rpx;background:#F4F6F4}
.subnav .back{width:64rpx;height:64rpx;display:flex;align-items:center;justify-content:center;font-size:44rpx;color:var(--t1);line-height:1}
.nav-title{flex:1;text-align:center;font-size:32rpx;font-weight:800}
.nav-spacer{width:64rpx;height:64rpx}
.search-bar{background:#fff;padding:16rpx 24rpx}
.search-box{flex:1;height:68rpx;border-radius:34rpx;background:#F2F4F3;display:flex;align-items:center;gap:12rpx;padding:0 24rpx;color:var(--t3);font-size:25rpx}
.search-ic{font-size:30rpx;color:var(--t3)}
.card{background:#fff;border-radius:24rpx;margin:20rpx 24rpx 0;overflow:hidden}
.sec-title{display:flex;align-items:center;justify-content:space-between;padding:26rpx 28rpx 18rpx}
.sec-name{font-size:30rpx;font-weight:700;color:var(--t1);display:flex;align-items:center;gap:14rpx}
.sec-name::before{content:'';width:8rpx;height:28rpx;border-radius:4rpx;background:var(--green)}
.qa-row{display:flex;align-items:center;padding:28rpx;font-size:27rpx;font-weight:600;color:var(--t1);border-top:2rpx solid #F5F6F6}
.qa-row .chev{margin-left:auto;color:var(--t3);font-size:32rpx}
.sp-svc{display:flex;align-items:center;gap:20rpx;padding:24rpx 28rpx;border-top:2rpx solid #F5F6F6}
.svc-ic{width:68rpx;height:68rpx;border-radius:20rpx;background:var(--green-soft);color:var(--green-deep);display:flex;align-items:center;justify-content:center;font-size:28rpx;font-weight:800;flex:none}
.svc-tx{flex:1;min-width:0}
.svc-b{display:block;font-size:27rpx;font-weight:600;color:var(--t1)}
.svc-p{display:block;margin-top:6rpx;font-size:22rpx;color:var(--t3)}
.tag{font-size:20rpx;padding:6rpx 16rpx;border-radius:8rpx;background:#F2F4F3;color:var(--t2)}
.tag-green{background:var(--green-soft);color:var(--green-deep)}
.sp-svc .chev{color:var(--t3);font-size:32rpx}
.qr-card{border:0;box-shadow:none;padding-bottom:28rpx}
.online-pill{background:var(--green-soft)!important;color:var(--green-deep)!important;font-size:20rpx;padding:6rpx 16rpx;border-radius:8rpx;font-weight:600}
.qr-stage{display:flex;justify-content:center;margin-top:8rpx;padding:0 28rpx}
.qr-frame{width:400rpx;height:400rpx;padding:20rpx;border:2rpx solid var(--line);border-radius:28rpx;background:#F7F9F8;box-shadow:none;box-sizing:border-box}
.qr-image{border-radius:16rpx}
.qr-empty{width:400rpx;height:400rpx;border:3rpx dashed #D7DBD8;border-radius:28rpx;background:#F7F9F8;color:var(--t2)}
.qr-empty-mark{background:var(--green-soft)!important;color:var(--green-deep)!important;border-radius:28rpx;font-size:40rpx;font-weight:800}
.qr-empty strong{color:var(--t1);font-size:28rpx}
.qr-empty text:last-child{color:var(--t3);font-size:23rpx}
.scan-tip{display:block;color:var(--t2);font-size:23rpx;text-align:center;margin-top:24rpx;padding:0 28rpx}
.preview-button{height:80rpx;margin:24rpx 28rpx 0;width:calc(100% - 56rpx);border:0;border-radius:40rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:27rpx;font-weight:700;line-height:80rpx;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.preview-button::after{border:0}
.qr-spinner{border-color:var(--green-soft);border-top-color:var(--green)}
.retry-button{border-color:#F3C4BE;color:#B42318;border-radius:999rpx}
.retry-button::after{border:0}
.guide-step{display:flex;align-items:center;gap:20rpx;padding:20rpx 28rpx}
.guide-step strong{width:48rpx;height:48rpx;flex:none;border-radius:16rpx;background:var(--green-soft);color:var(--green-deep);font-size:25rpx;font-weight:800;display:flex;align-items:center;justify-content:center}
.guide-step text{color:var(--t2);font-size:25rpx;line-height:1.5}
.feedback-card{padding-bottom:10rpx}
.feedback-input{width:calc(100% - 56rpx);height:180rpx;margin:0 28rpx;padding:20rpx;box-sizing:border-box;border-radius:16rpx;background:#F7F9F8;font-size:26rpx;line-height:1.6}
.upload-grid{display:flex;gap:16rpx;padding:20rpx 28rpx 24rpx}
.upload-add{width:200rpx;height:150rpx;border-radius:18rpx;border:3rpx dashed #D7DBD8;background:#F7F9F8;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8rpx}
.up-plus{font-size:40rpx;color:var(--t3);line-height:1}
.up-text{font-size:22rpx;color:var(--t3)}
.feedback-action{padding:24rpx 24rpx 0}
.feedback-btn{height:88rpx;border-radius:44rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:30rpx;font-weight:700;line-height:88rpx;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.feedback-btn::after{border:0}

.page { background:linear-gradient(#d9fbf7,#fcf9f5 420rpx); padding:0 20rpx calc(184rpx + env(safe-area-inset-bottom)); }
.page .subnav { background:transparent; }
.support-sky { margin:0 -20rpx; height:158rpx; }
.page .card { margin:0 0 20rpx; padding:24rpx; border-radius:30rpx; background:#fffefd; box-shadow:0 6rpx 18rpx #624f2610; }
.query,.qa-row,.help-actions,.help-agent,.feedback-files { display:flex; gap:20rpx; align-items:center; }
.query { background:#eaf7ef; border-radius:46rpx; height:84rpx; padding:0 30rpx; margin-bottom:12rpx; }
.query input,.question { flex:1; }
.query input { font-size:27rpx; }
.page .qa-row { padding:16rpx 10rpx; font-size:31rpx; font-weight:700; color:#101824; min-height:84rpx; }
.question-icon { width:120rpx; height:92rpx; mix-blend-mode:multiply; }
.answer { padding:18rpx 20rpx; background:#effaf3; font-size:26rpx; line-height:1.65; color:#334d41; border-radius:18rpx; }
.assistant { width:208rpx; height:232rpx; }
.help-agent { color:#414d49; line-height:1.85; font-size:25rpx; }
.agent-title { font-size:34rpx; font-weight:750; color:#101720; }
.help-actions button { flex:1; }
.help-primary,.help-secondary { margin:0; border-radius:52rpx; font-size:32rpx; font-weight:700; line-height:96rpx; }
.help-primary { background:linear-gradient(110deg,#00c983,#00ad69); color:white; }
.help-secondary { color:#008556; background:#edfcf3; border:1px solid #bcdfc9; }
.hotline { text-align:center; }
.headset { width:390rpx; height:320rpx; margin:12rpx auto; }
.phone-number { font-size:55rpx; color:#00ac68; font-weight:800; }
.page .feedback-card { padding:44rpx 28rpx; }
.page .feedback-input { width:100%; box-sizing:border-box; height:340rpx; padding:24rpx; margin:24rpx 0 0; background:#f5f6f6; border:1px solid #e5e8e6; border-radius:20rpx; font-size:28rpx; }
.char-count,.privacy-tip { font-size:23rpx; color:#576762; margin:10rpx 0 36rpx; }
.char-count { text-align:right; }
.feedback-files { margin:30rpx 0; }
.feedback-image,.plus-file { position:relative; width:168rpx; height:168rpx; border-radius:20rpx; }
.plus-file { line-height:168rpx; font-size:58rpx; text-align:center; color:#8a9791; border:1px dashed #adbbb4; }
.feedback-image image { width:100%; height:100%; border-radius:20rpx; }
.remove-file { position:absolute; right:-12rpx; top:-14rpx; width:48rpx; line-height:48rpx; text-align:center; color:white; background:#283f36; border-radius:50%; }


.page .qr-empty { width:100%; height:auto; min-height:146rpx; padding:22rpx; background:#ecfaf2; border:0; text-align:center; }
.page .qr-empty .qr-empty-mark { display:none; }
.page .qr-stage { padding:0; }
.page .hotline { margin-top:-12rpx; }
.page .preview-button { background:#00ae69; border-radius:48rpx; }
.feedback-files .plus-file { color:#78828b; background:#fafbfa; }

</style>
