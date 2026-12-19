<template>
  <view v-if="modules.resolved && !moduleEnabled" class="st" :style="studySafeArea">
    <ModulePlaceholder code="module_material_post" />
  </view>
  <view v-else class="st" :style="studySafeArea">
    <image class="st-hero st-hero--material" src="/static/study-ui/hero-material.png" mode="scaleToFill" />

    <view class="st-top st-top--material">
      <view class="st-nav">
        <view class="st-back" @click="goBack">
          <image class="st-back-icon" src="/static/study-ui/icons/back-ink.png" mode="aspectFit" />
        </view>
        <text class="st-nav-title">投稿资料</text>
      </view>
    </view>

    <view class="st-sheet st-sheet--material st-sheet--white">
      <view class="st-seg">
        <view :class="['st-seg-item', { 'is-on': tab === 'post' }]" @click="tab = 'post'">
          <image class="st-seg-icon" :src="tab === 'post' ? '/static/study-ui/icons/upload-cloud-green.png' : '/static/study-ui/icons/upload-cloud-ink.png'" mode="aspectFit" />
          <text>投稿资料</text>
        </view>
        <view :class="['st-seg-item', { 'is-on': tab === 'mine' }]" @click="switchMine">
          <image class="st-seg-icon" :src="tab === 'mine' ? '/static/study-ui/icons/layers-green.png' : '/static/study-ui/icons/layers-ink.png'" mode="aspectFit" />
          <text>我的投稿</text>
        </view>
      </view>

      <template v-if="tab === 'post'">
        <view class="mp-reward">
          <image class="mp-reward-gift" src="/static/study-ui/gift.png" mode="aspectFit" />
          <view class="mp-reward-main">
            <text class="mp-reward-title">审核通过立赠<text class="mp-reward-num">{{ bonus }}</text>次获取机会</text>
            <text class="mp-reward-sub">长期有效，可无限累计，不随每日额度重置。</text>
          </view>
        </view>

        <view class="mp-section-label">
          <image class="mp-section-ic" src="/static/study-ui/icons/cloud-green.png" mode="aspectFit" />
          <text class="mp-section-title">网盘分享</text>
          <text class="mp-parse-tag">智能解析</text>
        </view>

        <view class="mp-field mp-textarea-wrap">
          <textarea
            v-model="shareText"
            class="mp-textarea"
            :maxlength="8000"
            placeholder="请粘贴百度网盘、夸克网盘或阿里网盘分享文本，自动提取名称、链接与提取码。"
            placeholder-class="mp-ph"
          />
          <text class="mp-counter">{{ shareText.length }}/8000</text>
        </view>

        <view v-if="parsed.share_url" class="mp-parsed">
          <text class="mp-parsed-title">解析结果</text>
          <view class="mp-parsed-row"><text class="mp-parsed-label">资料名称</text><text class="mp-parsed-value">{{ parsed.title }}</text></view>
          <view class="mp-parsed-row"><text class="mp-parsed-label">网盘类型</text><text class="mp-parsed-value">{{ netdiskLabel(parsed.netdisk_type) }}</text></view>
          <view class="mp-parsed-row"><text class="mp-parsed-label">分享链接</text><text class="mp-parsed-value link">{{ parsed.share_url }}</text></view>
          <view class="mp-parsed-row"><text class="mp-parsed-label">提取码</text><text class="mp-parsed-value code">{{ parsed.extract_code || '无' }}</text></view>
        </view>
        <text v-else-if="shareText.trim()" class="mp-parse-error">暂未识别到网盘链接，请确认已粘贴完整分享文案。</text>

        <view class="mp-row">
          <image class="mp-row-ic" src="/static/study-ui/icons/doc-green.png" mode="aspectFit" />
          <text class="mp-row-label">资料名称（可选）</text>
          <view class="mp-input-box">
            <input v-model="title" class="mp-input" maxlength="60" placeholder="默认使用解析名称" placeholder-class="mp-ph" />
          </view>
        </view>

        <view class="mp-row">
          <image class="mp-row-ic" src="/static/study-ui/icons/grid-green.png" mode="aspectFit" />
          <text class="mp-row-label">资料分类</text>
          <view class="mp-input-box mp-select" @click="pickCategory">
            <text :class="['mp-select-text', { ph: !categoryId }]">{{ categoryLabel }}</text>
            <image class="mp-select-arrow" src="/static/study-ui/icons/chevron-down-gray.png" mode="aspectFit" />
          </view>
        </view>

        <view class="mp-agree">
          <view :class="['mp-checkbox', { checked: agreed }]" @click="agreed = !agreed">
            <image v-if="agreed" class="mp-checkbox-ic" src="/static/study-ui/icons/check-white.png" mode="aspectFit" />
          </view>
          <text class="mp-agree-text">我已阅读并承诺遵守<text class="mp-agree-link" @click.stop="openLegal('material_copyright')">《资料上传版权承诺》</text>及<text class="mp-agree-link" @click.stop="openLegal('user_agreement')">《用户协议》</text>。</text>
        </view>

        <view class="mp-submit-wrap">
          <view :class="['st-btn-primary', { 'is-disabled': submitting || !canSubmit }]" @click="submit">
            {{ submitting ? '提交中…' : '确认投稿并提交审核' }}
          </view>
        </view>
      </template>

      <template v-else>
        <view v-if="loadingMine" class="mp-mine">
          <view v-for="i in 2" :key="i" class="mp-mine-skel st-skel" />
        </view>
        <view v-else-if="loadFailed" class="st-empty">
        <text class="st-empty-title">投稿记录加载失败</text>
        <view class="st-empty-btn" @click="loadMine()">重新加载</view>
      </view>
      <view v-else-if="mineList.length" class="mp-mine">
          <view v-for="(item, index) in mineList" :key="item.id" class="mp-mine-card">
            <image v-if="index === 0" class="mp-mine-art" src="/static/study-ui/clipboard-clock.png" mode="aspectFit" />
            <view :class="['mp-status-pill', `p-${item.status}`]">{{ statusLabel(item.status) }}</view>
            <text class="mp-mine-title" @click="openDetail(item)">{{ item.title }}</text>
            <view class="mp-net-pill">
              <image v-if="item.netdisk_type === 'baidu'" class="mp-net-ic" src="/static/study-ui/netdisk-baidu.png" mode="aspectFit" />
              <view v-else class="mp-net-fallback"><image src="/static/icons/service-material.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
              <text>{{ item.netdisk_label }}</text>
            </view>

            <view class="mp-timeline">
              <view v-for="(step, i) in timelineOf(item.status)" :key="step.label" class="mp-step">
                <view v-if="i < 2" :class="['mp-step-line', { on: step.state === 'done' }]" />
                <view :class="['mp-step-dot', `is-${step.state}`]">
                  <image v-if="step.state === 'done'" class="mp-step-check" src="/static/study-ui/icons/check-white.png" mode="aspectFit" />
                  <view v-else-if="step.state === 'active'" class="mp-step-inner" />
                  <text v-else-if="step.state === 'error'" class="mp-step-x">×</text>
                </view>
                <text :class="['mp-step-label', `is-${step.state}`]">{{ step.label }}</text>
              </view>
            </view>

            <text v-if="item.status === 'rejected' && item.reject_reason" class="mp-reason">驳回原因：{{ item.reject_reason }}</text>

            <view v-if="item.status === 'pending'" class="mp-mine-reward">
              <image class="mp-mine-reward-ic" src="/static/study-ui/gift.png" mode="aspectFit" />
              <text class="mp-mine-reward-text">审核通过后可获<text class="mp-reward-num">{{ bonus }}</text>次获取机会。</text>
            </view>
          </view>

          <view class="st-more" @click="loadMine(false)">
            <text v-if="loadingMore">加载中…</text>
            <text v-else-if="hasMore">加载更多</text>
            <text v-else>已经到底啦</text>
          </view>
        </view>
        <view v-else class="st-empty mp-empty">
          <image class="st-empty-art mp-empty-art" src="/static/study-ui/clipboard-clock.png" mode="aspectFit" />
          <text class="st-empty-title">还没有投稿记录</text>
          <text class="st-empty-sub">分享一份学习资料，审核通过可得长期获取额度。</text>
        </view>

        <view class="mp-mine-fab">
          <view class="st-btn-primary" @click="tab = 'post'">{{ mineList.length ? '继续投稿' : '去投稿' }}</view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const studySafeArea = createTopSafeAreaStyle()
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  getMaterialMeta,
  listMyMaterials,
  parseShareText,
  submitMaterial,
  type MaterialCategory,
  type MaterialItem,
  type MaterialMeta,
} from '@/api/material'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

const PAGE_SIZE = 20

const auth = useAuthStore()
const modules = useModulesStore()
// 新增模块采用 fail-close：服务端未明确开启时不展示入口与内容
const moduleEnabled = computed(() => modules.isLaunched('module_material_post'))

const tab = ref<'post' | 'mine'>('post')
const meta = ref<MaterialMeta | null>(null)
const categories = ref<MaterialCategory[]>([])
const shareText = ref('')
const title = ref('')
const categoryId = ref('')
const agreed = ref(false)
const submitting = ref(false)
const mineList = ref<MaterialItem[]>([])
const loadingMine = ref(false)
const loadingMore = ref(false)
const minePage = ref(1)
const hasMore = ref(false)

const parsed = computed(() => parseShareText(shareText.value))
const bonus = computed(() => meta.value?.bonus_per_approved ?? 10)
const canSubmit = computed(() => agreed.value && Boolean(parsed.value.share_url) && shareText.value.trim().length >= 5)
const categoryLabel = computed(() => categories.value.find((c) => c.id === categoryId.value)?.name || '未分类')

function netdiskLabel(type: string) {
  const map: Record<string, string> = { baidu: '百度网盘', quark: '夸克网盘', aliyun: '阿里云盘', other: '其他资源' }
  return map[type] ?? '其他资源'
}

function statusLabel(status: string) {
  const map: Record<string, string> = { pending: '审核中', approved: '已通过', rejected: '已驳回', offline: '已下架' }
  return map[status] ?? status
}

function timelineOf(status: string) {
  const base = [
    { label: '已提交', state: 'done' },
    { label: '审核中', state: 'active' },
    { label: '待发放', state: 'todo' },
  ]
  if (status === 'approved') return [base[0], { label: '审核通过', state: 'done' }, { label: '已上架', state: 'done' }]
  if (status === 'rejected') return [base[0], { label: '未通过', state: 'error' }, { label: '未发放', state: 'todo' }]
  if (status === 'offline') return [base[0], { label: '已通过', state: 'done' }, { label: '已下架', state: 'error' }]
  return base
}

async function loadMeta() {
  try {
    meta.value = await getMaterialMeta(auth.accessToken || undefined)
    categories.value = meta.value.categories
  } catch {
    /* ignore */
  }
}

const loadFailed = ref(false)
async function loadMine(reset = true) {
  if (!auth.isAuthenticated) return
  if (reset) {
    loadFailed.value = false
    minePage.value = 1
    loadingMine.value = true
  } else {
    if (loadingMore.value || !hasMore.value) return
    loadingMore.value = true
  }
  try {
    const res = await listMyMaterials(auth.accessToken || '', minePage.value, PAGE_SIZE)
    mineList.value = reset ? res.items : [...mineList.value, ...res.items]
    hasMore.value = mineList.value.length < res.pagination.total
    if (res.items.length > 0) minePage.value = res.pagination.page + 1
  } catch {
    if (reset) loadFailed.value = true
    uni.showToast({ title: '加载失败', icon: 'none' })
  } finally {
    loadingMine.value = false
    loadingMore.value = false
  }
}

function pickCategory() {
  const options = ['未分类', ...categories.value.map((c) => c.name)]
  uni.showActionSheet({
    itemList: options,
    success: ({ tapIndex }) => {
      categoryId.value = tapIndex === 0 ? '' : categories.value[tapIndex - 1]?.id || ''
    },
  })
}

function switchMine() {
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  tab.value = 'mine'
  void loadMine()
}

async function submit() {
  if (!auth.isAuthenticated) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (!canSubmit.value) {
    if (!parsed.value.share_url) uni.showToast({ title: '请粘贴含网盘链接的分享文案', icon: 'none' })
    else if (!agreed.value) uni.showToast({ title: '请先勾选版权承诺', icon: 'none' })
    return
  }
  submitting.value = true
  try {
    await submitMaterial(auth.accessToken || '', {
      share_text: shareText.value.trim(),
      title: title.value.trim() || undefined,
      category_id: categoryId.value || undefined,
      agreement_accepted: true,
    })
    uni.showToast({ title: '已提交审核', icon: 'success' })
    shareText.value = ''
    title.value = ''
    categoryId.value = ''
    agreed.value = false
    tab.value = 'mine'
    await loadMine()
  } catch (error) {
    const err = error as { code?: string }
    const messageMap: Record<string, string> = {
      MATERIAL_PARSE_FAILED: '未能识别网盘链接',
      MATERIAL_DUPLICATE_SUBMISSION: '该资料已提交过，请勿重复投稿',
    }
    uni.showToast({ title: messageMap[err.code ?? ''] || '提交失败，请稍后重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}

function openDetail(item: MaterialItem) {
  uni.navigateTo({ url: `/pages/material-detail/index?id=${encodeURIComponent(item.id)}` })
}

function openLegal(type: string) {
  uni.navigateTo({ url: `/pages/legal/index?key=${encodeURIComponent(type)}` })
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/material/index' })
}

onLoad(async (query) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (String((query as Record<string, string>)?.tab || '') === 'mine') {
    if (!auth.isAuthenticated) {
      navigateToLogin()
      return
    }
    tab.value = 'mine'
    void loadMine()
  }
  void loadMeta()
})
</script>

<style scoped>
@import "../../styles/study-ui.css";

/* 奖励提示卡 */
.mp-reward {
  display: flex;
  height: 166rpx;
  margin: 26rpx 20rpx 0;
  padding: 0 18rpx 0 6rpx;
  align-items: center;
  border-radius: 28rpx;
  background: #f1faf5;
  box-sizing: border-box;
}
.mp-reward-gift { width: 164rpx; height: 155rpx; flex: none; }
.mp-reward-main { flex: 1; min-width: 0; margin-left: 8rpx; }
.mp-reward-title { display: block; color: var(--st-ink); font-size: 31rpx; font-weight: 800; line-height: 1.35; }
.mp-reward-num { margin: 0 4rpx; color: var(--st-green); font-size: 38rpx; font-weight: 800; }
.mp-reward-sub { display: block; margin-top: 6rpx; color: var(--st-ink-3); font-size: 21rpx; line-height: 1.4; }

.mp-section-label {
  display: flex;
  margin: 32rpx 24rpx 0;
  align-items: center;
  gap: 12rpx;
}
.mp-section-ic { width: 40rpx; height: 40rpx; }
.mp-section-title { color: var(--st-ink); font-size: 32rpx; font-weight: 800; }
.mp-parse-tag {
  margin-left: 4rpx;
  padding: 4rpx 16rpx;
  border-radius: 8rpx;
  background: #e4f7e7;
  color: var(--st-green);
  font-size: 22rpx;
  font-weight: 600;
  line-height: 1.4;
}

.mp-field {
  margin: 18rpx 20rpx 0;
  border: 1rpx solid var(--st-field-line);
  border-radius: 20rpx;
  background: var(--st-field);
  box-sizing: border-box;
}
.mp-textarea-wrap { position: relative; height: 252rpx; padding: 22rpx 22rpx 40rpx; }
.mp-textarea {
  width: 100%;
  height: 182rpx;
  color: var(--st-ink);
  font-size: 26rpx;
  line-height: 1.55;
}
.mp-ph { color: var(--st-muted); }
.mp-counter {
  position: absolute;
  right: 22rpx;
  bottom: 16rpx;
  color: var(--st-muted);
  font-size: 22rpx;
}

.mp-parsed {
  margin: 18rpx 20rpx 0;
  padding: 20rpx 22rpx;
  border-radius: 20rpx;
  background: #eef9f0;
}
.mp-parsed-title { display: block; margin-bottom: 8rpx; color: #1f8f44; font-size: 23rpx; font-weight: 800; }
.mp-parsed-row { display: flex; padding: 5rpx 0; gap: 12rpx; }
.mp-parsed-label { flex: none; width: 120rpx; color: var(--st-muted); font-size: 21rpx; }
.mp-parsed-value { flex: 1; min-width: 0; color: var(--st-ink); font-size: 21rpx; word-break: break-all; }
.mp-parsed-value.link { color: #2b6ce6; }
.mp-parsed-value.code { font-weight: 800; letter-spacing: 2rpx; }
.mp-parse-error { display: block; margin: 14rpx 24rpx 0; color: #e5484d; font-size: 21rpx; }

.mp-row {
  display: flex;
  margin: 28rpx 24rpx 0;
  align-items: center;
  gap: 10rpx;
}
.mp-row-ic { width: 34rpx; height: 34rpx; flex: none; }
.mp-row-label { flex: none; color: var(--st-ink); font-size: 28rpx; font-weight: 700; }
.mp-input-box {
  display: flex;
  flex: 1;
  min-width: 0;
  height: 82rpx;
  margin-left: 8rpx;
  padding: 0 20rpx;
  align-items: center;
  border: 1rpx solid var(--st-field-line);
  border-radius: 18rpx;
  background: var(--st-field);
  box-sizing: border-box;
}
.mp-input { flex: 1; min-width: 0; height: 82rpx; color: var(--st-ink); font-size: 25rpx; }
.mp-select-text { flex: 1; color: var(--st-ink); font-size: 25rpx; }
.mp-select-text.ph { color: var(--st-muted); }
.mp-select-arrow { width: 28rpx; height: 28rpx; flex: none; }

.mp-agree {
  display: flex;
  margin: 32rpx 24rpx 0;
  align-items: flex-start;
  gap: 14rpx;
}
.mp-checkbox {
  display: flex;
  width: 36rpx;
  height: 36rpx;
  margin-top: 4rpx;
  align-items: center;
  justify-content: center;
  border: 2rpx solid #c9d0c9;
  border-radius: 10rpx;
  background: #fff;
  box-sizing: border-box;
  flex: none;
}
.mp-checkbox.checked { border-color: var(--st-green); background: var(--st-green); }
.mp-checkbox-ic { width: 24rpx; height: 24rpx; }
.mp-agree-text { flex: 1; color: var(--st-ink); font-size: 23rpx; line-height: 1.7; }
.mp-agree-link { color: var(--st-green); font-weight: 700; }

.mp-submit-wrap { margin: 34rpx 24rpx 0; padding-bottom: 40rpx; }

/* 我的投稿 */
.mp-mine { padding: 22rpx 20rpx 0; }
.mp-mine-card {
  margin-bottom: 22rpx;
  padding: 26rpx 24rpx 28rpx;
  border: 1rpx solid #f0f3f0;
  border-radius: 28rpx;
  background: #fff;
  box-shadow: 0 8rpx 22rpx rgba(30, 80, 40, .05);
  text-align: center;
}
.mp-mine-art { display: block; width: 352rpx; height: 334rpx; margin: 0 auto; }
.mp-status-pill {
  display: inline-flex;
  margin-top: 14rpx;
  padding: 10rpx 46rpx;
  align-items: center;
  justify-content: center;
  border-radius: 999rpx;
  background: #e4f7e7;
  color: var(--st-green);
  font-size: 28rpx;
  font-weight: 800;
  line-height: 1.3;
}
.mp-status-pill.p-rejected { background: #feeceb; color: #d92d20; }
.mp-status-pill.p-offline { background: #f2f4f2; color: #6b737b; }
.mp-mine-title {
  overflow-wrap: anywhere;
  display: block;
  margin-top: 20rpx;
  color: var(--st-ink);
  font-size: 36rpx;
  font-weight: 800;
  line-height: 1.35;
}
.mp-net-pill {
  display: inline-flex;
  margin-top: 18rpx;
  padding: 8rpx 24rpx;
  align-items: center;
  gap: 8rpx;
  border-radius: 999rpx;
  background: #f2f4f2;
  color: var(--st-ink);
  font-size: 24rpx;
}
.mp-net-ic { width: 28rpx; height: 28rpx; }
.mp-net-fallback {
  display: flex;
  width: 28rpx;
  height: 28rpx;
  align-items: center;
  justify-content: center;
  border-radius: 8rpx;
  background: #e7f7e9;
  color: var(--st-green);
  font-size: 18rpx;
  font-weight: 800;
}

.mp-timeline {
  display: flex;
  margin: 40rpx 10rpx 0;
}
.mp-step {
  position: relative;
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
}
.mp-step-line {
  position: absolute;
  top: 24rpx;
  left: 50%;
  width: 100%;
  height: 4rpx;
  background: #e5e8e5;
}
.mp-step-line.on { background: var(--st-green); }
.mp-step-dot {
  position: relative;
  z-index: 1;
  display: flex;
  width: 52rpx;
  height: 52rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: #e5e8e5;
  box-sizing: border-box;
}
.mp-step-dot.is-done { background: linear-gradient(135deg, #3ab95c 0%, #22a048 100%); }
.mp-step-dot.is-active { border: 4rpx solid var(--st-green); background: #fff; }
.mp-step-dot.is-error { background: #e5484d; }
.mp-step-check { width: 30rpx; height: 30rpx; }
.mp-step-inner { width: 18rpx; height: 18rpx; border-radius: 50%; background: var(--st-green); }
.mp-step-x { color: #fff; font-size: 30rpx; line-height: 1; }
.mp-step-label { margin-top: 12rpx; color: var(--st-ink-2); font-size: 24rpx; }
.mp-step-label.is-active { color: var(--st-green); font-weight: 700; }
.mp-step-label.is-error { color: #d92d20; }
.mp-reason { display: block; margin-top: 20rpx; color: #d92d20; font-size: 22rpx; }

.mp-mine-reward {
  display: flex;
  height: 78rpx;
  margin-top: 28rpx;
  padding: 0 18rpx;
  align-items: center;
  justify-content: center;
  gap: 8rpx;
  border-radius: 22rpx;
  background: #eef9f1;
}
.mp-mine-reward-ic { width: 52rpx; height: 52rpx; }
.mp-mine-reward-text { color: var(--st-ink); font-size: 26rpx; font-weight: 600; }

.mp-empty { padding-top: 40rpx; }
.mp-empty-art { width: 352rpx; height: 334rpx; }
.mp-mine-skel { height: 420rpx; margin-bottom: 22rpx; border-radius: 28rpx; }
.mp-mine-fab {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 30;
  padding: 18rpx 24rpx calc(22rpx + env(safe-area-inset-bottom));
  background: linear-gradient(180deg, rgba(255, 255, 255, 0) 0%, #fff 34%);
}
.st-sheet--material { padding-bottom: calc(60rpx + env(safe-area-inset-bottom)); }
.mp-mine, .mp-empty { padding-bottom: 124rpx; }
</style>
