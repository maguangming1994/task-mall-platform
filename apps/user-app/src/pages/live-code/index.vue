<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_referrals" />
    <template v-else>
      <view v-if="loading" class="state">
        <view class="spinner" aria-hidden="true" />
        <text class="state-copy">正在加载…</text>
      </view>

      <view v-else-if="errorMessage" class="state">
        <text class="state-mark">!</text>
        <text class="state-title">活码加载失败</text>
        <text class="state-copy">{{ errorMessage }}</text>
        <button class="retry" @click="load">重新加载</button>
      </view>

      <view v-else-if="code" class="content">
        <view class="hero">
          <text class="kicker">扫码查看</text>
          <text class="title">{{ code.title }}</text>
        </view>

        <view class="card">
          <view class="qr-frame" @click="preview">
            <image class="qr-image" :src="imageUrl" mode="aspectFit" :show-menu-by-longpress="true" />
          </view>
          <text class="tip">长按识别二维码，或点击查看大图</text>
          <button class="preview-button" @click="preview">查看大图</button>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { resolveApiAssetUrl } from '@/api/http'
import { getLiveCode, type LiveCodeDetail } from '@/api/liveCode'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_referrals'))

const code = ref<LiveCodeDetail | null>(null)
const loading = ref(true)
const errorMessage = ref('')
let liveCodeId = ''
let loaded = false

const imageUrl = computed(() => resolveApiAssetUrl(code.value?.qr_image_url))

onLoad((options?: Record<string, string | undefined>) => {
  liveCodeId = readScene(options)
  if (!liveCodeId) {
    loading.value = false
    errorMessage.value = '活码链接无效，请重新扫码。'
    return
  }
  void load()
})

function readScene(options?: Record<string, string | undefined>) {
  if (!options) return ''
  if (options.id) return options.id
  if (!options.scene) return ''
  let scene = options.scene
  try { scene = decodeURIComponent(scene) } catch { /* 保留微信传入的原始场景值。 */ }
  // 兼容 scene=id=xxx&from=xx 的键值形式，纯 ID 场景直接返回。
  if (scene.includes('=')) {
    const pairs = scene.split(/[&,;]/).map((part) => part.split('='))
    const pair = pairs.find(([key]) => key === 'id')
    return pair?.slice(1).join('=') || ''
  }
  return scene
}

async function load() {
  if (!liveCodeId || (loading.value && loaded)) return
  loading.value = true
  errorMessage.value = ''
  try {
    code.value = await getLiveCode(liveCodeId)
    loaded = true
    uni.setNavigationBarTitle({ title: code.value.title || '扫码查看' })
  } catch (error) {
    code.value = null
    errorMessage.value = error instanceof Error ? error.message : '请检查网络后重试。'
  } finally {
    loading.value = false
  }
}

function preview() {
  if (!imageUrl.value) return
  uni.previewImage({ current: imageUrl.value, urls: [imageUrl.value] })
}
</script>

<style scoped>
.page{min-height:100vh;padding:24rpx 26rpx 80rpx;box-sizing:border-box;background:#F4F6F4;color:#191B1F}
.state{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:70vh;padding:0 60rpx;text-align:center}
.state-mark{display:flex;width:100rpx;height:100rpx;align-items:center;justify-content:center;border-radius:30rpx;background:#E7F9EF;color:#08A152;font-size:44rpx;font-weight:800}
.state-title{margin-top:26rpx;font-size:32rpx;font-weight:800}
.state-copy{margin-top:14rpx;color:#767C85;font-size:26rpx;line-height:1.6}
.retry{margin-top:30rpx;height:76rpx;padding:0 44rpx;border:0;border-radius:38rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:26rpx;font-weight:700;line-height:76rpx}
.retry::after{border:0}
.spinner{width:44rpx;height:44rpx;border:5rpx solid #D9F5E5;border-top-color:#0BBF63;border-radius:50%;animation:live-code-spin .9s linear infinite}
.content{max-width:750rpx;margin:0 auto}
.hero{padding:34rpx 32rpx;border-radius:30rpx;background:linear-gradient(128deg,#08A152 0%,#0BBF63 58%,#37D3D3 100%);color:#fff;box-shadow:0 18rpx 42rpx rgba(11,191,99,.22)}
.kicker{display:block;color:#E7FFF2;font-size:24rpx;font-weight:800;letter-spacing:.14em}
.title{display:block;margin-top:14rpx;font-size:42rpx;font-weight:900;line-height:1.35}
.card{margin-top:24rpx;padding:32rpx;border-radius:30rpx;background:#fff;box-shadow:0 16rpx 38rpx rgba(24,74,52,.08)}
.qr-frame{display:flex;align-items:center;justify-content:center;width:460rpx;height:460rpx;margin:0 auto;padding:22rpx;border:2rpx solid #EDEFEF;border-radius:28rpx;background:#F7F9F8;box-sizing:border-box}
.qr-image{width:100%;height:100%;border-radius:16rpx}
.tip{display:block;margin-top:26rpx;color:#767C85;font-size:25rpx;text-align:center}
.preview-button{height:80rpx;margin-top:26rpx;border:0;border-radius:40rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:27rpx;font-weight:700;line-height:80rpx;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.preview-button::after{border:0}
@keyframes live-code-spin{to{transform:rotate(360deg)}}
</style>