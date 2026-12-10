<template>
  <view class="page">
    <view class="intro">
      <view class="intro-icon">复</view>
      <view class="intro-main">
        <text class="intro-title">复刻爆品视频</text>
        <text class="intro-desc">添加参考视频，AI 分析钩子、节奏和分镜结构，再用你的产品重新生成。</text>
      </view>
    </view>

    <view v-if="source" class="source-card">
      <view class="source-head">
        <view class="source-platform">{{ platformLabel(source.platform) }}</view>
        <text class="source-status" :class="{ ready: source.can_analyze }">
          {{ source.can_analyze ? '参考视频已就绪' : '仅解析到信息' }}
        </text>
      </view>
      <text class="source-title">{{ source.title || '未获取到视频标题' }}</text>
      <text class="source-meta">
        {{ source.author_name || '作者未知' }}
        <template v-if="source.duration_seconds"> · {{ source.duration_seconds }} 秒</template>
      </text>
      <image v-if="source.cover_url" class="source-cover" :src="source.cover_url" mode="aspectFill" />
      <view v-if="!source.can_analyze" class="source-warning">
        <text>该链接只支持解析公开信息，不直接下载原视频。请上传你拥有使用权的视频后继续。</text>
        <button class="warning-btn" @tap="tab = 'upload'">上传原视频</button>
      </view>
      <view v-else class="source-ready">
        <text>视频已保存，可以进入爆品结构分析。</text>
      </view>
    </view>

    <view class="tabs">
      <view class="tab" :class="{ active: tab === 'upload' }" @tap="tab = 'upload'">上传视频</view>
      <view class="tab" :class="{ active: tab === 'link' }" @tap="tab = 'link'">粘贴链接</view>
    </view>

    <view v-if="tab === 'upload'" class="panel">
      <view v-if="!videoFile" class="upload-box" @tap="chooseVideo">
        <text class="upload-icon">+</text>
        <text class="upload-title">选择本地视频</text>
        <text class="upload-desc">支持 MP4 / MOV，最长 60 秒，最大 100MB</text>
      </view>
      <view v-else class="file-card">
        <view class="file-main">
          <text class="file-name">{{ videoFile.name }}</text>
          <text class="file-meta">{{ formatSize(videoFile.size) }} · {{ videoFile.duration }} 秒</text>
        </view>
        <text class="file-change" @tap="chooseVideo">重选</text>
      </view>
      <view class="rights-row" @tap="rightsConfirmed = !rightsConfirmed">
        <view class="checkbox" :class="{ checked: rightsConfirmed }">{{ rightsConfirmed ? '✓' : '' }}</view>
        <text class="rights-text">我确认拥有该视频的使用权，且不包含未授权的人脸、声音或音乐。</text>
      </view>
      <button class="primary-btn" :disabled="!videoFile || !rightsConfirmed || uploading" @tap="uploadVideo">
        {{ uploading ? '上传中...' : '上传参考视频' }}
      </button>
    </view>

    <view v-else class="panel">
      <textarea
        v-model="linkInput"
        class="link-input"
        placeholder="粘贴抖音或快手视频链接"
        maxlength="500"
      />
      <button class="primary-btn" :disabled="parsing || !linkInput.trim()" @tap="parseLink">
        {{ parsing ? '解析中...' : '解析链接' }}
      </button>
      <text class="link-note">公开链接仅解析标题、作者、时长等信息，不下载原视频、不去水印。</text>
    </view>

    <view v-if="recent.length > 0" class="recent">
      <view class="section-head"><text class="section-title">最近参考视频</text></view>
      <view v-for="item in recent" :key="item.id" class="recent-row">
        <view class="recent-main">
          <text class="recent-title">{{ item.title || platformLabel(item.platform) + ' 参考视频' }}</text>
          <text class="recent-meta">{{ platformLabel(item.platform) }} · {{ item.can_analyze ? '可分析' : '需上传' }}</text>
        </view>
        <text class="recent-status" :class="{ ready: item.can_analyze }">{{ item.can_analyze ? '已就绪' : '待补充' }}</text>
      </view>
    </view>

    <text class="footer-note">复刻只复用视频结构和节奏，不复制原视频画面、音乐和配音。生成内容需经过审核。</text>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import {
  listAiLabReplicaSources,
  resolveAiLabReplicaLink,
  uploadAiLabReplicaSource,
  type AiLabReferenceSource,
  type AiLabScope,
} from '@/api/aiLab'
import { trackAiLab } from '@/utils/aiLabTrack'

const scope = ref<AiLabScope>('user')
const tab = ref<'upload' | 'link'>('upload')
const linkInput = ref('')
const parsing = ref(false)
const uploading = ref(false)
const rightsConfirmed = ref(false)
const source = ref<AiLabReferenceSource | null>(null)
const recent = ref<AiLabReferenceSource[]>([])
const videoFile = ref<{ path: string; name: string; size: number; duration: number } | null>(null)

const platformLabel = (platform: string) => platform === 'douyin' ? '抖音' : platform === 'kuaishou' ? '快手' : '本地上传'
const formatSize = (bytes: number) => bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`

onLoad((options) => {
  scope.value = options?.scope === 'store' ? 'store' : 'user'
})

onShow(() => {
  trackAiLab('replica_page_view', { scope: scope.value })
  void loadRecent()
})

async function loadRecent() {
  try {
    const result = await listAiLabReplicaSources(scope.value)
    recent.value = result.items
  } catch {
    recent.value = []
  }
}

function chooseVideo() {
  uni.chooseVideo({
    sourceType: ['album', 'camera'],
    maxDuration: 60,
    success(result) {
      videoFile.value = {
        path: result.tempFilePath,
        name: result.tempFilePath.split('/').pop() || '参考视频.mp4',
        size: result.size,
        duration: Math.round(result.duration),
      }
    },
  })
}

async function parseLink() {
  const url = linkInput.value.trim()
  if (!url) return
  parsing.value = true
  trackAiLab('replica_link_resolve', { scope: scope.value })
  try {
    source.value = await resolveAiLabReplicaLink(scope.value, url)
    uni.showToast({ title: source.value.can_analyze ? '视频已就绪' : '仅解析到公开信息', icon: 'none' })
    await loadRecent()
  } catch (error) {
    uni.showToast({ title: (error as Error).message || '链接解析失败', icon: 'none' })
  } finally {
    parsing.value = false
  }
}

async function uploadVideo() {
  if (!videoFile.value || !rightsConfirmed.value) return
  uploading.value = true
  trackAiLab('replica_upload', { scope: scope.value, duration: videoFile.value.duration })
  try {
    source.value = await uploadAiLabReplicaSource(scope.value, videoFile.value.path)
    trackAiLab('replica_source_ready', { scope: scope.value, platform: source.value.platform })
    uni.showToast({ title: '参考视频已保存', icon: 'success' })
    await loadRecent()
  } catch (error) {
    uni.showToast({ title: (error as Error).message || '上传失败', icon: 'none' })
  } finally {
    uploading.value = false
  }
}
</script>

<style scoped>
.page { min-height: 100vh; padding: 24rpx; background: #f6f7fb; box-sizing: border-box; }
.intro { display: flex; gap: 20rpx; padding: 26rpx; background: #111827; border-radius: 24rpx; }
.intro-icon { display: flex; align-items: center; justify-content: center; width: 64rpx; height: 64rpx; flex: 0 0 auto; background: #7c3aed; border-radius: 18rpx; color: #ffffff; font-size: 30rpx; font-weight: 700; }
.intro-main { flex: 1; min-width: 0; }
.intro-title { display: block; color: #ffffff; font-size: 32rpx; font-weight: 700; }
.intro-desc { display: block; margin-top: 10rpx; color: rgba(255, 255, 255, 0.68); font-size: 23rpx; line-height: 1.6; }
.source-card { margin-top: 20rpx; padding: 24rpx; background: #ffffff; border-radius: 22rpx; }
.source-head { display: flex; align-items: center; justify-content: space-between; }
.source-platform { padding: 4rpx 12rpx; background: #f3f4f6; border-radius: 999rpx; color: #4b5563; font-size: 21rpx; }
.source-status { color: #b45309; font-size: 22rpx; }
.source-status.ready { color: #047857; }
.source-title { display: block; margin-top: 12rpx; color: #111827; font-size: 28rpx; font-weight: 600; }
.source-meta { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 22rpx; }
.source-cover { width: 100%; height: 220rpx; margin-top: 16rpx; background: #eef1f6; border-radius: 14rpx; }
.source-warning { margin-top: 16rpx; padding: 16rpx; background: #fffbeb; border-radius: 12rpx; }
.source-warning text { color: #92400e; font-size: 22rpx; line-height: 1.6; }
.warning-btn { margin-top: 12rpx; height: 58rpx; line-height: 58rpx; padding: 0; background: #111827; color: #ffffff; border-radius: 999rpx; font-size: 22rpx; }
.source-ready { margin-top: 16rpx; padding: 14rpx 16rpx; background: #ecfdf5; border-radius: 12rpx; color: #047857; font-size: 22rpx; line-height: 1.6; }
.tabs { display: flex; gap: 12rpx; margin-top: 24rpx; padding: 6rpx; background: #ffffff; border-radius: 999rpx; }
.tab { flex: 1; height: 64rpx; line-height: 64rpx; text-align: center; border-radius: 999rpx; color: #6b7280; font-size: 25rpx; }
.tab.active { background: #111827; color: #ffffff; font-weight: 600; }
.panel { margin-top: 20rpx; padding: 24rpx; background: #ffffff; border-radius: 22rpx; }
.upload-box { display: flex; flex-direction: column; align-items: center; padding: 52rpx 20rpx; border: 2rpx dashed #d1d5db; border-radius: 18rpx; }
.upload-icon { display: flex; align-items: center; justify-content: center; width: 80rpx; height: 80rpx; background: #f5f3ff; border-radius: 999rpx; color: #7c3aed; font-size: 44rpx; line-height: 1; }
.upload-title { margin-top: 16rpx; color: #111827; font-size: 27rpx; font-weight: 600; }
.upload-desc { margin-top: 8rpx; color: #9ca3af; font-size: 21rpx; text-align: center; }
.file-card { display: flex; align-items: center; justify-content: space-between; padding: 20rpx; background: #f6f7fb; border-radius: 14rpx; }
.file-main { flex: 1; min-width: 0; }
.file-name { display: block; color: #111827; font-size: 25rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.file-meta { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 21rpx; }
.file-change { margin-left: 16rpx; color: #7c3aed; font-size: 23rpx; }
.rights-row { display: flex; gap: 14rpx; align-items: flex-start; margin-top: 20rpx; }
.checkbox { display: flex; align-items: center; justify-content: center; width: 34rpx; height: 34rpx; flex: 0 0 auto; margin-top: 2rpx; border: 2rpx solid #d1d5db; border-radius: 8rpx; color: #ffffff; font-size: 22rpx; }
.checkbox.checked { background: #7c3aed; border-color: #7c3aed; }
.rights-text { flex: 1; color: #6b7280; font-size: 22rpx; line-height: 1.6; }
.primary-btn { height: 76rpx; margin-top: 22rpx; line-height: 76rpx; padding: 0; background: #7c3aed; color: #ffffff; border-radius: 999rpx; font-size: 27rpx; font-weight: 600; }
.primary-btn[disabled] { background: #d1d5db; color: #6b7280; }
.link-input { width: 100%; height: 150rpx; padding: 18rpx; box-sizing: border-box; background: #f6f7fb; border-radius: 14rpx; color: #111827; font-size: 24rpx; line-height: 1.6; }
.link-note { display: block; margin-top: 14rpx; color: #9ca3af; font-size: 21rpx; line-height: 1.6; }
.recent { margin-top: 24rpx; }
.section-head { display: flex; align-items: baseline; justify-content: space-between; margin: 0 4rpx 10rpx; }
.section-title { color: #111827; font-size: 28rpx; font-weight: 600; }
.recent-row { display: flex; align-items: center; justify-content: space-between; padding: 20rpx 4rpx; border-bottom: 1rpx solid #eef1f6; }
.recent-main { flex: 1; min-width: 0; }
.recent-title { display: block; color: #111827; font-size: 24rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.recent-meta { display: block; margin-top: 4rpx; color: #9ca3af; font-size: 21rpx; }
.recent-status { color: #b45309; font-size: 21rpx; }
.recent-status.ready { color: #047857; }
.footer-note { display: block; margin: 28rpx 8rpx 12rpx; color: #9ca3af; font-size: 21rpx; line-height: 1.6; }
</style>