<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_material" />
  </view>
  <view v-else-if="!modules.resolved" class="st" :style="studySafeArea">
    <view class="st-top st-top--material" />
    <view class="st-sheet st-sheet--material st-sheet--white">
      <view class="md-skel st-skel" />
    </view>
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--material" src="/static/study-ui/hero-material.png" mode="scaleToFill" />

    <view class="st-top st-top--material">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">资料详情</text>
        <view class="st-nav-right">
          <view class="md-share" @click="posterVisible = true">
            <image class="md-share-ic" src="/static/study-ui/icons/share-ink.png" mode="aspectFit" />
            <text>分享</text>
          </view>
        </view>
      </view>
    </view>

    <view class="st-sheet st-sheet--material st-sheet--white">
      <view v-if="material" class="md-content">
        <view class="md-info">
          <view class="md-info-top">
            <image v-if="material.file_type === 'pdf'" class="md-art" src="/static/study-ui/file-pdf.png" mode="aspectFit" />
            <image v-else-if="material.file_type === 'word' || material.file_type === 'doc'" class="md-art" src="/static/study-ui/dict-book.png" mode="aspectFit" />
            <view v-else :class="['md-badge', `f-${material.file_type}`]">{{ fileBadge(material.file_type) }}</view>
            <view class="md-info-main">
              <text class="md-title">{{ material.title }}</text>
              <view class="md-meta">
                <image v-if="material.netdisk_type === 'baidu'" class="md-meta-ic" src="/static/study-ui/netdisk-baidu.png" mode="aspectFit" />
                <view v-else class="md-net-fallback">{{ material.netdisk_label.slice(0, 1) }}</view>
                <text class="md-meta-text">{{ material.netdisk_label }}</text>
              </view>
              <view class="md-meta">
                <image class="md-meta-ic" src="/static/study-ui/user-gray.png" mode="aspectFit" />
                <text class="md-meta-text">{{ material.uploader_name }}</text>
              </view>
            </view>
          </view>
          <view v-if="material.description" class="md-desc">
            <image class="md-desc-ic" src="/static/study-ui/icons/doc-gray.png" mode="aspectFit" />
            <text class="md-desc-text">{{ material.description }}</text>
          </view>
        </view>

        <!-- 已获取 -->
        <view v-if="link" class="md-link-card">
          <view class="md-link-head">
            <view class="md-ok">
              <image class="md-ok-ic" src="/static/study-ui/icons/check-white.png" mode="aspectFit" />
            </view>
            <text class="md-link-title">已获取网盘地址</text>
            <view class="md-copy-all" @click="copyAll">
              <image class="md-copy-ic" src="/static/study-ui/icons/copy-green.png" mode="aspectFit" />
              <text>复制全部</text>
            </view>
          </view>

          <view class="md-label">
            <image class="md-label-ic" src="/static/study-ui/icons/link-ink.png" mode="aspectFit" />
            <text>网盘链接</text>
          </view>
          <view class="md-value-row">
            <view class="md-value-box">
              <text class="md-value-text">{{ link }}</text>
            </view>
            <view class="md-copy-btn" @click="copyLink">
              <image class="md-copy-white" src="/static/study-ui/icons/copy-white.png" mode="aspectFit" />
              <text>复制链接</text>
            </view>
          </view>

          <view v-if="extractCode" class="md-label">
            <image class="md-label-ic" src="/static/study-ui/icons/lock-ink.png" mode="aspectFit" />
            <text>提取码</text>
          </view>
          <view v-if="extractCode" class="md-value-row">
            <view class="md-value-box">
              <text class="md-code-text">{{ extractCode }}</text>
            </view>
            <view class="md-copy-btn" @click="copyCode">
              <image class="md-copy-white" src="/static/study-ui/icons/copy-white.png" mode="aspectFit" />
              <text>复制</text>
            </view>
          </view>

          <view class="md-quota">
            <image class="md-quota-ic" src="/static/study-ui/icons/ticket-green.png" mode="aspectFit" />
            <text class="md-quota-label">今日剩余获取次数</text>
            <text class="md-quota-num">{{ quotaText }}</text>
          </view>
        </view>

        <!-- 未获取：额度可用 -->
        <view v-else-if="canFetch" class="md-action-card">
          <view class="md-action-head">
            <text class="md-action-title">获取资料</text>
            <text class="md-action-quota">{{ !auth.isAuthenticated ? '登录后查看额度' : remaining == null ? '额度暂不可用' : '剩余 ' + remaining + ' 次' }}</text>
          </view>
          <text class="md-action-note">获取后展示网盘链接与提取码，同一资料重复获取不再消耗次数。</text>
          <view class="md-action-btn" :class="{ 'is-disabled': fetching }" @click="doFetch()">
            {{ fetching ? '获取中…' : '获取网盘地址' }}
          </view>
        </view>

        <!-- 未获取：额度已用完 -->
        <view v-else class="md-action-card md-exhausted">
          <view class="md-action-btn is-disabled">今日额度已用完</view>
          <view class="md-reward-card">
            <text class="md-reward-title">投稿资料，审核通过立赠 {{ bonus }} 次长期额度</text>
            <view v-if="postEnabled || requestEnabled" class="md-reward-actions">
              <text v-if="postEnabled" class="md-reward-chip" @click="openPost">去投稿资料</text>
              <text v-if="requestEnabled" class="md-reward-chip" @click="openRequest">提交需求</text>
            </view>
          </view>
        </view>

        <view class="md-foot">
          <view class="md-foot-item" @click="openReport">
            <image class="md-foot-ic" src="/static/study-ui/icons/info-muted.png" mode="aspectFit" />
            <text>链接失效或举报</text>
          </view>
          <view class="md-foot-sep" />
          <view class="md-foot-item" @click="openLegal">
            <image class="md-foot-ic" src="/static/study-ui/icons/doc-muted.png" mode="aspectFit" />
            <text>用户协议</text>
          </view>
        </view>
      </view>

      <view v-else class="md-empty">
        <text class="md-empty-title">资料不存在或已下架</text>
      </view>

      <!-- 分享朋友圈：生成带二维码的海报后保存转发 -->
      <SharePosterSheet
        :visible="posterVisible"
        template-code="material_share"
        kicker="MATERIAL POSTER"
        heading="资料分享海报"
        :label="material?.category?.name || '校园资料'"
        :title="material?.title || ''"
        :content="material?.description || '校园资料互助，学习资料免费获取。'"
        :link="posterLink"
        qr-target-type="material"
        :qr-target-id="material?.id || materialId"
        @close="posterVisible = false"
      />
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  fetchMaterial,
  getMaterial,
  getMaterialMeta,
  reportMaterial,
  type MaterialItem,
  type MaterialMeta,
} from '@/api/material'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import { DEFAULT_WECHAT_SHARE_IMAGE, enableWechatShare, toWechatShareLink } from '@/platform/wechatJssdk'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
// 新增模块采用 fail-close：服务端未明确开启时不展示入口与内容
const moduleEnabled = computed(() => modules.isLaunched('module_material'))
const postEnabled = computed(() => modules.isLaunched('module_material_post'))
const requestEnabled = computed(() => modules.isLaunched('module_material_request'))

const materialId = ref('')
const material = ref<MaterialItem | null>(null)
const meta = ref<MaterialMeta | null>(null)
const link = ref('')
const extractCode = ref('')
const fetching = ref(false)
const posterVisible = ref(false)

// 海报二维码使用绝对地址，微信内扫码可直接打开资料详情
const posterLink = computed(() => toWechatShareLink(`/pages/material-detail/index?id=${encodeURIComponent(material.value?.id || materialId.value)}`))

const remaining = computed(() => meta.value?.quota?.total_remaining)
const canFetch = computed(() => {
  if (!auth.isAuthenticated) return true
  return remaining.value == null || remaining.value > 0 || Boolean(material.value?.already_fetched)
})
const quotaText = computed(() => {
  if (!auth.isAuthenticated) return '登录后查看'
  const q = meta.value?.quota
  return q ? `${q.total_remaining}` : '—'
})
const bonus = computed(() => meta.value?.bonus_per_approved ?? 10)

function fileBadge(type: string) {
  const map: Record<string, string> = { pdf: 'PDF', word: 'W', doc: 'W', excel: 'X', ppt: 'P', video: '▶', archive: 'Z' }
  return map[type] ?? '文'
}

async function load() {
  try {
    material.value = await getMaterial(auth.accessToken || undefined, materialId.value)
    await loadMeta()
    void enableWechatShare({
      title: material.value.title || '校园资料共享',
      desc: material.value.description || '校园资料互助，学习资料免费获取。',
      link: `/pages/material-detail/index?id=${encodeURIComponent(material.value.id)}`,
      imageUrl: DEFAULT_WECHAT_SHARE_IMAGE,
    })
    if (material.value.is_owner && material.value.share_url) {
      link.value = material.value.share_url
      extractCode.value = material.value.extract_code ?? ''
    } else if (auth.isAuthenticated && material.value.already_fetched) {
      // 已获取过：免费再次展示地址
      await doFetch(true)
    }
  } catch {
    uni.showToast({ title: '资料加载失败', icon: 'none' })
  }
}

async function doFetch(silent = false) {
  if (fetching.value) return
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  fetching.value = true
  try {
    const result = await fetchMaterial(auth.accessToken || '', materialId.value)
    link.value = result.share_url
    extractCode.value = result.extract_code || ''
    meta.value = { ...(meta.value as MaterialMeta), quota: result.quota }
    if (!silent) uni.showToast({ title: result.already_owned ? '已为你展示网盘地址' : '获取成功', icon: 'none' })
  } catch (error) {
    const err = error as { code?: string }
    if (err.code === 'MATERIAL_QUOTA_EXHAUSTED') {
      await loadMeta()
      uni.showToast({ title: '今日额度已用完', icon: 'none' })
    } else {
      uni.showToast({ title: '获取失败，请稍后重试', icon: 'none' })
    }
  } finally {
    fetching.value = false
  }
}

async function loadMeta() {
  try {
    meta.value = await getMaterialMeta(auth.accessToken || undefined)
  } catch {
    /* ignore */
  }
}

function copyText(value: string, tip = '已复制') {
  if (!value) return
  uni.setClipboardData({ data: value, success: () => uni.showToast({ title: tip, icon: 'none' }) })
}

function copyLink() {
  copyText(link.value, '链接已复制')
}

function copyCode() {
  copyText(extractCode.value, '提取码已复制')
}

function copyAll() {
  const code = extractCode.value ? `，提取码：${extractCode.value}` : ''
  copyText(`${link.value}${code}`, '已复制全部信息')
}

function openReport() {
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  const reasons = ['侵犯版权', '内容失效/无法打开', '包含违规内容', '其他问题']
  uni.showActionSheet({
    itemList: reasons,
    success: async ({ tapIndex }) => {
      try {
        await reportMaterial(auth.accessToken || '', materialId.value, { reason: reasons[tapIndex] })
        uni.showToast({ title: '举报已提交', icon: 'none' })
      } catch {
        uni.showToast({ title: '提交失败，请稍后重试', icon: 'none' })
      }
    },
  })
}

function openLegal() {
  uni.navigateTo({ url: '/pages/privacy/index' })
}

function openPost() {
  uni.navigateTo({ url: '/pages/material-post/index' })
}

function openRequest() {
  uni.navigateTo({ url: '/pages/material-request/index' })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/material/index' })
}

onLoad(async (query) => {
  materialId.value = String((query as Record<string, string>)?.id || '')
  await modules.ensureReady()
  if (!moduleEnabled.value || !materialId.value) return
  await load()
})
</script>

<style scoped>
@import "../../styles/study-ui.css";

.md-share {
  display: flex;
  height: 54rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: rgba(255, 255, 255, .94);
  box-shadow: 0 4rpx 14rpx rgba(20, 60, 30, .12);
  color: var(--st-ink);
  font-size: 24rpx;
  font-weight: 700;
}
.md-share-ic { width: 28rpx; height: 28rpx; }

.md-content { padding: 8rpx 24rpx 0; }

.md-info {
  padding: 20rpx 6rpx 0;
}
.md-info-top {
  display: flex;
  gap: 12rpx;
  padding-bottom: 20rpx;
}
.md-art { width: 276rpx; height: 292rpx; flex: none; margin-top: -10rpx; }
.md-badge {
  display: flex;
  width: 190rpx;
  height: 220rpx;
  margin: 10rpx 24rpx 0 16rpx;
  flex: none;
  align-items: center;
  justify-content: center;
  border-radius: 30rpx;
  background: linear-gradient(160deg, #6fb6ff 0%, #3d86e0 100%);
  color: #fff;
  font-size: 56rpx;
  font-weight: 800;
}
.md-badge.f-pdf { background: linear-gradient(160deg, #ff8a7a 0%, #ee4d3d 100%); }
.md-info-main { flex: 1; min-width: 0; padding-top: 10rpx; }
.md-title {
  display: block;
  color: var(--st-ink);
  font-size: 39rpx;
  font-weight: 800;
  line-height: 1.35;
}
.md-meta {
  display: flex;
  margin-top: 16rpx;
  align-items: center;
  gap: 10rpx;
}
.md-meta-ic { width: 30rpx; height: 30rpx; flex: none; }
.md-net-fallback {
  display: flex;
  width: 30rpx;
  height: 30rpx;
  align-items: center;
  justify-content: center;
  border-radius: 8rpx;
  background: #e7f7e9;
  color: #2fae54;
  font-size: 19rpx;
  font-weight: 800;
}
.md-meta-text { color: var(--st-ink-2); font-size: 26rpx; }

.md-desc {
  display: flex;
  padding: 22rpx 4rpx;
  align-items: flex-start;
  gap: 14rpx;
  border-top: 1rpx solid var(--st-line);
  border-bottom: 1rpx solid var(--st-line);
}
.md-desc-ic { width: 40rpx; height: 40rpx; flex: none; margin-top: 2rpx; }
.md-desc-text { flex: 1; color: var(--st-ink-2); font-size: 26rpx; line-height: 1.5; }

.md-link-card {
  margin-top: 30rpx;
  padding: 24rpx 22rpx 26rpx;
  border-radius: 28rpx;
  background: linear-gradient(135deg, #dbf6e0 0%, #e9faec 100%);
}
.md-link-head {
  display: flex;
  align-items: center;
  gap: 14rpx;
}
.md-ok {
  display: flex;
  width: 56rpx;
  height: 56rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: linear-gradient(135deg, #3ab95c 0%, #22a048 100%);
  box-shadow: 0 6rpx 12rpx rgba(47, 174, 84, .25);
  flex: none;
}
.md-ok-ic { width: 32rpx; height: 32rpx; }
.md-link-title { flex: 1; color: #1f8f44; font-size: 32rpx; font-weight: 800; }
.md-copy-all {
  display: flex;
  height: 56rpx;
  padding: 0 20rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: #fff;
  box-shadow: 0 4rpx 12rpx rgba(30, 90, 50, .10);
  color: #2fae54;
  font-size: 24rpx;
  font-weight: 700;
}
.md-copy-ic { width: 28rpx; height: 28rpx; }

.md-label {
  display: flex;
  margin-top: 24rpx;
  align-items: center;
  gap: 8rpx;
  color: var(--st-ink);
  font-size: 26rpx;
  font-weight: 700;
}
.md-label-ic { width: 30rpx; height: 30rpx; }
.md-value-row {
  display: flex;
  margin-top: 12rpx;
  align-items: center;
  gap: 12rpx;
}
.md-value-box {
  display: flex;
  flex: 1;
  min-width: 0;
  height: 66rpx;
  padding: 0 18rpx;
  align-items: center;
  border: 1rpx solid #e3e7e3;
  border-radius: 14rpx;
  background: #f5f7f5;
  box-sizing: border-box;
}
.md-value-text {
  overflow: hidden;
  color: var(--st-ink);
  font-size: 23rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.md-code-text { color: var(--st-ink); font-size: 28rpx; font-weight: 700; letter-spacing: 1rpx; }
.md-copy-btn {
  display: flex;
  height: 66rpx;
  padding: 0 18rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 14rpx;
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  box-shadow: 0 4rpx 10rpx rgba(47, 174, 84, .22);
  color: #fff;
  font-size: 23rpx;
  font-weight: 700;
  flex: none;
}
.md-copy-white { width: 26rpx; height: 26rpx; }

.md-quota {
  display: flex;
  height: 74rpx;
  margin-top: 24rpx;
  padding: 0 22rpx;
  align-items: center;
  gap: 14rpx;
  border-radius: 22rpx;
  background: #eaf9ec;
}
.md-quota-ic { width: 40rpx; height: 40rpx; flex: none; }
.md-quota-label { color: var(--st-ink); font-size: 27rpx; font-weight: 700; }
.md-quota-num { color: var(--st-green); font-size: 38rpx; font-weight: 800; }

.md-action-card {
  margin-top: 30rpx;
  padding: 26rpx 24rpx;
  border-radius: 28rpx;
  background: linear-gradient(135deg, #dbf6e0 0%, #e9faec 100%);
}
.md-action-head { display: flex; align-items: baseline; }
.md-action-title { color: var(--st-ink); font-size: 30rpx; font-weight: 800; }
.md-action-quota { margin-left: auto; color: #1f8f44; font-size: 24rpx; font-weight: 700; }
.md-action-note { display: block; margin-top: 10rpx; color: var(--st-ink-3); font-size: 23rpx; line-height: 1.6; }
.md-action-btn {
  display: flex;
  height: 84rpx;
  margin-top: 22rpx;
  align-items: center;
  justify-content: center;
  border-radius: 42rpx;
  background: linear-gradient(135deg, #35b85a 0%, #22a048 100%);
  box-shadow: 0 8rpx 18rpx rgba(47, 174, 84, .25);
  color: #fff;
  font-size: 28rpx;
  font-weight: 800;
}
.md-action-btn.is-disabled { background: #e8eae8; box-shadow: none; color: #a9afb5; }
.md-exhausted { background: #fff; border: 1rpx solid var(--st-line); }
.md-reward-card {
  margin-top: 20rpx;
  padding: 22rpx;
  border-radius: 20rpx;
  background: #fff8e8;
}
.md-reward-title { color: #b7791f; font-size: 23rpx; line-height: 1.6; }
.md-reward-actions { display: flex; margin-top: 16rpx; gap: 16rpx; }
.md-reward-chip {
  padding: 10rpx 22rpx;
  border: 1rpx solid #f3d9a4;
  border-radius: 999rpx;
  background: #fff;
  color: #b7791f;
  font-size: 22rpx;
}

.md-foot {
  display: flex;
  margin-top: 56rpx;
  padding-bottom: 10rpx;
  align-items: center;
  justify-content: center;
  gap: 30rpx;
}
.md-foot-item {
  display: flex;
  align-items: center;
  gap: 8rpx;
  color: var(--st-ink-2);
  font-size: 24rpx;
}
.md-foot-ic { width: 30rpx; height: 30rpx; }
.md-foot-sep { width: 2rpx; height: 26rpx; background: #d8ddd8; }

.md-skel { height: 420rpx; margin: 26rpx 24rpx 0; border-radius: 28rpx; }
.md-empty { padding: 160rpx 0; text-align: center; }
.md-empty-title { color: var(--st-muted); font-size: 26rpx; }
</style>
