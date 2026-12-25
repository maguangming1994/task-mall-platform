<template>
  <view :style="circleSafeArea" class="cu" :class="{ 'community-green campus-directory': communityMode }">
    <image v-if="!communityMode" class="cu-hero cu-hero-01" src="/static/circle-ui/01/hero.png" mode="scaleToFill" />
    <view v-if="!communityMode" class="cu-hero-fade" style="top: 332rpx" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_circle" />
    <template v-else-if="communityMode">
      <view class="green-top"><view class="green-back" @click="returnCommunity">‹</view><text class="green-heading">校园圈子</text></view>
      <view class="green-sheet directory-body">
        <view class="directory-banner">
          <view class="directory-art" />
          <text class="directory-heading">找到同频的同学</text>
          <text>一起学习、运动与生活</text>
          <view class="code-entry" @click="openCodeEntry">支持口令或直接加入 ›</view>
        </view>
        <view class="directory-tools">
          <view class="directory-input"><view class="lookup-lens" @click="search" /><input v-model="keyword" placeholder="搜索圈子名称" confirm-type="search" @confirm="search" /><text v-if="keyword" @click="keyword=''; search()">×</text></view>
          <picker :range="directoryOptions" range-key="label" :value="directoryIndex" @change="pickCategory"><view class="directory-filter">{{ directoryOptions[directoryIndex].label }} ﹀</view></picker>
        </view>
        <text v-if="!loading && !loadError && items.length" class="join-guide">需审核的圈子，申请后请等待圈主审核。</text>
        <view v-if="loading" class="directory-state">正在加载圈子…</view>
        <view v-else-if="loadError" class="directory-state" @click="load">{{ loadError }}　点击重试</view>
        <view v-else-if="!items.length" class="directory-state">
          <view class="directory-empty" />
          <text class="directory-heading">{{ keyword || activeCategory ? '没有找到匹配的圈子' : '暂时没有可加入的圈子' }}</text>
          <text>切换到全部圈子，发现感兴趣的校园圈子。</text>
          <button @click="keyword=''; activeCategory=''; load()">查看全部圈子 ›</button>
        </view>
        <view v-for="circle in items" v-else :key="circle.id" class="directory-card" @click="openDetail(circle.id)">
          <image v-if="circle.cover_url" class="directory-cover" :src="circle.cover_url" mode="aspectFill" />
          <view v-else class="directory-cover fallback-cover" :class="{ library: circle.category === 'study' }" />
          <view class="directory-name">{{ circle.name }}<text>{{ directoryLabel(circle.category) }}</text></view>
          <text class="directory-copy">{{ circle.description || '欢迎加入校园圈子' }}</text>
          <view class="directory-foot">{{ circle.member_count }} 位成员<button :disabled="circle.application_status==='pending'&&!circle.joined_by_me" :class="{pending:circle.application_status==='pending'&&!circle.joined_by_me}" @click.stop="circle.joined_by_me ? openDetail(circle.id) : toggleJoin(circle)">{{ circle.joined_by_me ? '查看' : circle.access_mode === 'code' ? '口令入圈' : circle.application_status === 'pending' ? '审核中' : circle.application_status === 'rejected' ? '重新申请' : circle.access_mode === 'review' ? '申请加入' : '加入' }}</button></view>
        </view>
      </view>
    </template>
    <view v-else class="cu-body">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToCampus">
          <text>‹</text>
          <text>{{ discovering ? '发现圈子' : '校园版' }}</text>
          <text>›</text>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">探索圈子</text>
        <text class="cu-sub">不绑学校，也能用口令加入圈子</text>
      </view>

      <!-- 口令入圈 -->
      <view v-if="!discovering" class="cu-card code-card">
        <view class="code-head">
          <image class="code-key" src="/static/circle-ui/01/key.png" mode="aspectFit" />
          <text class="code-title">口令入圈</text>
          <text class="code-link" @click="openCodeHelp">什么是圈子口令? ›</text>
        </view>
        <view class="code-row">
          <view class="code-field">
            <input
              v-model="code"
              class="code-input"
              placeholder="请输入圈子口令"
              placeholder-class="code-ph"
              maxlength="32"
              confirm-type="search"
              @confirm="queryCode"
            />
            <text v-if="code" class="code-clear" @click="code = ''">✕</text>
          </view>
          <view class="code-btn" @click="queryCode">{{ querying ? '查询中' : '查询' }}</view>
        </view>
      </view>

      <!-- 查询结果 -->
      <template v-if="previewCircle">
        <text class="result-title">查询结果</text>
        <view class="cu-card result-card">
          <view class="result-main">
            <view class="cu-cover result-cover">
              <image class="cu-cover-img" :src="previewCircle.cover_url || '/static/circle-ui/01/cover_campus.png'" mode="aspectFill" />
            </view>
            <view class="result-copy">
              <text class="cu-circle-name">{{ previewCircle.name }}</text>
              <view class="result-meta">
                <CircleIcon class="cu-row-icon" name="users-mist" />
                <text>{{ previewCircle.member_count }} 位成员</text>
                <view class="cu-row-sep" />
                <CircleIcon class="cu-row-icon" name="file-muted" />
                <text>{{ previewCircle.post_count ?? 0 }} 条动态</text>
              </view>
              <text class="cu-circle-desc">{{ previewCircle.description || '圈主还没有填写圈子简介。' }}</text>
            </view>
          </view>
          <view v-if="previewCircle.joined_by_me" class="cu-btn result-btn" @click="enterPreviewCircle">直接进入圈子</view>
          <view v-else class="cu-btn result-btn" @click="joinByCode">{{ joining ? '正在入圈…' : '加入圈子' }}</view>
        </view>
      </template>

      <!-- 发现圈子 -->
      <view v-else class="cu-card discover-card" :class="{ expanded: discovering }">
        <view class="discover-head">
          <text v-if="!discovering" class="cu-h2">发现圈子</text>
          <view class="discover-search">
            <view class="lookup-lens" @click="search" />
            <input
              v-model="keyword"
              class="cu-search-input"
              :placeholder="discovering ? '搜索圈子名称、简介' : '搜索圈子名称'"
              placeholder-class="code-ph"
              confirm-type="search"
              @confirm="search"
            />
          </view>
        </view>
        <scroll-view v-if="discovering" scroll-x class="filters">
          <text v-for="item in directoryOptions" :key="item.value || 'all'" class="filter-chip"
            :class="{ selected: activeCategory === item.value }" @click="selectCategory(item.value)">{{ item.value ? item.label : '全部' }}</text>
        </scroll-view>
        <view v-else class="cat-row">
          <view
            v-for="item in categories"
            :key="item.value"
            class="cat-item"
            :class="{ on: activeCategory === item.value }"
            @click="selectCategory(item.value)"
          >
            <image class="cat-art" :src="item.icon" mode="aspectFit" />
            <text class="cat-name">{{ item.label }}</text>
          </view>
        </view>
      </view>

      <view v-if="loading" class="cu-card loading-card">
        <view class="tm-skeleton skel-row" />
        <view class="tm-skeleton skel-row" />
      </view>

      <template v-else-if="!previewCircle">
        <view v-if="items.length" class="cu-list">
          <view v-for="circle in items" :key="circle.id" class="cu-circle" @click="openDetail(circle.id)">
            <view class="cu-cover">
              <image v-if="circle.cover_url" class="cu-cover-img" :src="circle.cover_url" mode="aspectFill" />
              <image v-else class="cu-cover-img" :src="defaultCover(circle.category)" mode="aspectFill" />
            </view>
            <view class="cu-circle-main">
              <view class="circle-top-row">
                <text class="cu-circle-name">{{ circle.name }}</text>
                <view class="cu-join" :class="{ joined: circle.joined_by_me }" @click.stop="toggleJoin(circle)">
                  {{ circle.joined_by_me ? '进入' : circle.application_status === 'pending' ? '审核中' : circle.application_status === 'rejected' ? '重新申请' : circle.access_mode === 'review' ? '申请加入' : '加入' }}
                </view>
              </view>
              <view class="cu-row">
                <view class="globe" />
                <text>{{ accessLabel(circle) }}</text>
              </view>
              <view class="cu-row">
                <CircleIcon class="cu-row-icon" name="users-mist" />
                <text>{{ circle.member_count }} 位成员</text>
                <view class="cu-row-sep" />
                <CircleIcon class="cu-row-icon" name="file-muted" />
                <text>{{ circle.post_count ?? 0 }} 条动态</text>
              </view>
              <text class="cu-circle-desc">{{ circle.description || '暂无圈子简介' }}</text>
            </view>
          </view>
        </view>

        <view v-else class="cu-empty">
          <image class="cu-empty-art" src="/static/circle-ui/01/empty_box.png" mode="aspectFit" />
          <text class="cu-empty-title">暂无可浏览的圈子</text>
          <text class="cu-empty-note">可以尝试搜索圈子，或输入圈子口令加入</text>
          <view class="cu-btn-ghost cu-empty-btn" @click="backToCampus">
            <text>‹</text>
            <text>返回校园版</text>
          </view>
        </view>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
function defaultCover(category?: string | null) {
  const key = category === 'study' ? 'study' : category === 'music' ? 'music' : category === 'sports' ? 'sport' : 'campus'
  return '/static/circle-ui/01/cover_' + key + '.png'
}
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { joinCircle, joinCircleByCode, listCircles, previewCircleByCode, type Circle, type CircleCodePreview } from '@/api/circles'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const modules = useModulesStore()
const circleStore = useCircleStore()
const moduleEnabled = computed(() => modules.isEnabled('module_circle'))

const code = ref('')
const querying = ref(false)
const joining = ref(false)
const previewCircle = ref<CircleCodePreview | null>(null)

const keyword = ref('')
const discovering = ref(false)
const activeCategory = ref('')
const loading = ref(true)
const items = ref<Circle[]>([])

const categories = [
  { value: 'study', label: '学习', icon: '/static/circle-ui/01/cat_study.png' },
  { value: 'sports', label: '运动', icon: '/static/circle-ui/01/cat_sport.png' },
  { value: 'music', label: '音乐', icon: '/static/circle-ui/01/cat_music.png' },
  { value: 'tech', label: '科技', icon: '/static/circle-ui/01/cat_tech.png' },
  { value: 'life', label: '兴趣', icon: '/static/circle-ui/01/cat_life.png' },
]

const communityMode = ref(false)
const loadError = ref('')
const directoryOptions = [{ value: '', label: '全部圈子' }, ...categories]
const directoryIndex = computed(() => Math.max(0, directoryOptions.findIndex(o => o.value === activeCategory.value)))
function directoryLabel(code: string) { return code === 'market' ? '二手交易' : categories.find(o => o.value === code)?.label || '综合' }
function pickCategory(e: { detail: { value: string | number } }) {
  activeCategory.value = directoryOptions[Number(e.detail.value)]?.value || ''
  void load()
}
function openCodeEntry() { uni.navigateTo({ url: '/pages/circles/index' }) }
function returnCommunity() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/community/index' })
}
onLoad((query) => {
  communityMode.value = query?.from === 'community'
  const incoming = typeof query?.code === 'string' ? query.code.trim() : ''
  if (incoming) {
    code.value = incoming
    void queryCode()
  }
})

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})

let directoryRevision = 0
async function load() {
  const revision = ++directoryRevision
  loadError.value = ''
  loading.value = true
  try {
    const result = await listCircles({
      keyword: keyword.value.trim() || undefined,
      category: activeCategory.value || undefined,
    }, auth.accessToken || null)
    if (revision === directoryRevision) items.value = result.items
  } catch (error) {
    if (revision !== directoryRevision) return
    loadError.value = error instanceof Error ? error.message : '圈子加载失败'
    uni.showToast({ title: error instanceof Error ? error.message : '圈子加载失败', icon: 'none' })
  } finally {
    if (revision === directoryRevision) loading.value = false
  }
}

function search() {
  if (!communityMode.value) discovering.value = true
  void load()
}

function selectCategory(value: string) {
  discovering.value = true
  activeCategory.value = activeCategory.value === value ? '' : value
  void load()
}

async function queryCode() {
  const value = code.value.trim()
  if (!value) {
    uni.showToast({ title: '请输入圈子口令', icon: 'none' })
    return
  }
  querying.value = true
  previewCircle.value = null
  try {
    previewCircle.value = await previewCircleByCode(value, auth.accessToken || null)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '口令无效或已失效', icon: 'none' })
  } finally {
    querying.value = false
  }
}

function openCodeHelp() {
  uni.showModal({
    title: '什么是圈子口令',
    content: '口令由圈主生成，是加入私密圈子的凭证；在「口令入圈」输入口令即可查询并加入。',
    showCancel: false,
    confirmText: '知道了',
  })
}

async function joinByCode() {
  const value = code.value.trim()
  if (!value || joining.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin(`/pages/circles/index?code=${encodeURIComponent(value)}`)
    return
  }
  joining.value = true
  try {
    const circle = await joinCircleByCode(auth.accessToken, value)
    circleStore.enter({
      id: circle.id,
      name: circle.name,
      cover_url: circle.cover_url,
      category: circle.category,
      access_mode: circle.access_mode,
      role: circle.my_role,
      member_count: circle.member_count,
    })
    uni.reLaunch({ url: '/pages-circle/home/index' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加入失败，请稍后重试', icon: 'none' })
  } finally {
    joining.value = false
  }
}

function enterPreviewCircle() {
  const circle = previewCircle.value
  if (!circle) return
  circleStore.enter({
    id: circle.id,
    name: circle.name,
    cover_url: circle.cover_url,
    category: circle.category,
    access_mode: circle.access_mode,
    role: circle.my_role ?? 'member',
    member_count: circle.member_count,
  })
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

async function toggleJoin(circle: Circle) {
  if (communityMode.value && !circle.joined_by_me && circle.access_mode === 'code') return openCodeEntry()
  if (circle.joined_by_me) {
    enterCircle(circle)
    return
  }
  if (!auth.isAuthenticated) {
    navigateToLogin(communityMode.value ? '/pages/circles/index?from=community' : '/pages/circles/index')
    return
  }
  try {
    const updated = await joinCircle(auth.accessToken, circle.id)
    circle.application_status = updated.application_status
    if (updated.application_status === 'pending') {
      uni.showToast({ title: '申请已提交，等待圈主审核', icon: 'none' })
      return
    }
    circle.joined_by_me = updated.joined_by_me
    circle.member_count = updated.member_count
    if (communityMode.value) openDetail(updated.id)
    else enterCircle(updated)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '加入失败，请稍后重试', icon: 'none' })
  }
}

function enterCircle(circle: Circle) {
  circleStore.enter({
    id: circle.id,
    name: circle.name,
    cover_url: circle.cover_url,
    category: circle.category,
    access_mode: circle.access_mode,
    role: circle.my_role ?? 'member',
    member_count: circle.member_count,
  })
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/circles-detail/index?id=${encodeURIComponent(id)}${communityMode.value ? '&from=community' : ''}` })
}

function accessLabel(circle: Circle) {
  return circle.access_mode === 'code' ? '口令圈' : '公开圈子'
}

function backToCampus() {
  if (discovering.value) {
    discovering.value = false
    keyword.value = ''
    activeCategory.value = ''
    void load()
    return
  }
  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<style scoped>
@import "../community/community.css";

@import "../../pages-circle/circle-ui.css";

.code-card, .discover-card.expanded { margin-top: 96rpx; }
.expanded .discover-search { width: 100%; flex: 1; }
.filters { white-space: nowrap; margin-top: 24rpx; width: 100%; }
.filter-chip { display: inline-block; padding: 10rpx 30rpx; border-radius: 36rpx; background: #eff3fb; margin-right: 14rpx; font-size: 25rpx; }
.filter-chip.selected { background: #105aff; color: white; }
.code-head { display: flex; align-items: center; gap: 12rpx; }
.code-key { width: 56rpx; height: 56rpx; flex: none; }
.code-title { color: #0d1b3e; font-size: 42rpx; font-weight: 800; }
.code-link { margin-left: auto; color: #2f6bff; font-size: 25rpx; }
.code-row { display: flex; margin-top: 22rpx; align-items: center; gap: 16rpx; }
.code-field {
  display: flex; height: 72rpx; padding: 0 24rpx; align-items: center; flex: 1; min-width: 0;
  gap: 12rpx; border: 2rpx solid #e2eafb; border-radius: 999rpx; background: #f6f9ff;
}
.code-input { flex: 1; min-width: 0; height: 100%; font-size: 29rpx; }
.code-clear { flex: none; width: 34rpx; height: 34rpx; border-radius: 50%; background: #c7d2e5; color: #fff; font-size: 20rpx; line-height: 34rpx; text-align: center; }
.code-btn {
  display: flex; width: 148rpx; height: 72rpx; align-items: center; justify-content: center; flex: none;
  border-radius: 999rpx; background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%);
  box-shadow: 0 12rpx 24rpx rgba(11, 91, 255, .24); color: #fff; font-size: 28rpx; font-weight: 700;
}
.code-ph { color: #9aa8c0; }

.result-title { display: block; margin: 30rpx 0 0 4rpx; color: #0d1b3e; font-size: 38rpx; font-weight: 800; }
.result-card { margin-top: 18rpx; }
.result-main { display: flex; gap: 22rpx; }
.result-cover { width: 148rpx; height: 148rpx; }
.result-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 10rpx; }
.result-meta { display: flex; align-items: center; gap: 8rpx; color: #5b6a83; font-size: 23rpx; }
.result-btn { margin-top: 26rpx; }

.discover-card { margin-top: 96rpx; padding: 26rpx 24rpx 22rpx; }
.discover-head { display: flex; align-items: center; gap: 20rpx; }
.discover-search {
  display: flex; height: 62rpx; padding: 0 20rpx; align-items: center; flex: 1; min-width: 0;
  gap: 10rpx; border-radius: 999rpx; background: #f4f7ff;
}
.cat-row { display: flex; margin-top: 24rpx; justify-content: space-between; }
.cat-item { display: flex; align-items: center; flex-direction: column; gap: 10rpx; }
.cat-art { width: 100rpx; height: 76rpx; }
.cat-name { color: #25324c; font-size: 28rpx; font-weight: 600; }
.cat-item.on .cat-name { color: #0b5bff; }
.cat-item.on .cat-art { transform: translateY(-2rpx) scale(1.04); }

.loading-card { margin-top: 24rpx; }
.skel-row { height: 150rpx; border-radius: 24rpx; }
.skel-row + .skel-row { margin-top: 18rpx; }

.circle-top-row { display: flex; align-items: flex-start; gap: 12rpx; }
.circle-top-row .cu-circle-name { flex: 1; min-width: 0; }
.cu-join { width: 132rpx; height: 58rpx; font-size: 25rpx; }
.cover-letter { color: #fff; }
.globe {
  position: relative; width: 24rpx; height: 24rpx; flex: none;
  border: 2rpx solid #8fa3c4; border-radius: 50%;
}
.globe::after { content: ''; position: absolute; top: 50%; left: -1rpx; right: -1rpx; height: 2rpx; background: #8fa3c4; }

.campus-directory .green-top {min-height:calc(222rpx + env(safe-area-inset-top))}
.directory-body {padding:22rpx 24rpx 80rpx}
.directory-banner {position:relative;isolation:isolate;overflow:hidden;background:linear-gradient(130deg,#dcf9ea,#d8f6f0);border-radius:40rpx;padding:40rpx 32rpx;color:#103d29;font-size:32rpx;line-height:1.6}
.directory-heading {display:block;font-weight:850;font-size:46rpx;line-height:1.4;color:#003d1c}
.directory-art {position:absolute;z-index:-1;inset:0 0 0 auto;width:37%;background:url('/static/community-ui/04.png') 23.37% 20.25% / 855% 583% no-repeat;mask-image:linear-gradient(90deg,transparent,black 20%)}
.code-entry {display:table;background:#bcefd4;border-radius:36rpx;padding:6rpx 20rpx;margin-top:18rpx;font-size:24rpx}
.directory-tools,.directory-input,.directory-foot {display:flex;align-items:center;gap:16rpx}
.directory-tools {margin:30rpx 0}
.directory-input {flex:1;min-width:0;background:#f1f3f4;border-radius:44rpx;padding:0 20rpx;height:76rpx;color:#738078;font-size:40rpx}
.directory-input input {min-width:0;flex:1;font-size:26rpx}
.directory-filter {background:#dcf8e8;border-radius:46rpx;line-height:76rpx;padding:0 26rpx;font-weight:700;color:#045e32;font-size:27rpx}
.directory-card {border-radius:28rpx;padding:14rpx 14rpx 18rpx;margin-bottom:22rpx;box-shadow:0 8rpx 24rpx #183b3614;border:1rpx solid #e5eeea}
.directory-cover {width:100%;height:208rpx;display:block;border-radius:20rpx}
.fallback-cover {background:url('/static/community-ui/04.png') 49% 51.2% / 334% 800% no-repeat}
.fallback-cover.library {background-position:49% 83.6%}
.directory-name {font-size:32rpx;font-weight:800;margin:14rpx 8rpx;overflow-wrap:anywhere}
.directory-name text {font-size:22rpx;background:#dff8e6;border-radius:20rpx;padding:6rpx 14rpx;color:#10693c;margin-left:16rpx}
.directory-copy,.directory-foot {font-size:26rpx;line-height:1.5;color:#42554c;padding:0 8rpx;overflow-wrap:anywhere}
.directory-foot {justify-content:space-between;margin-top:16rpx}
.directory-foot button,.directory-state button {flex:none;box-shadow:0 5rpx 14rpx #00834422;background:linear-gradient(130deg,#2ab760,#007743);border-radius:50rpx;font-size:28rpx;color:white;font-weight:700;margin:0;padding:0 48rpx;line-height:64rpx}
.directory-state {display:flex;flex-direction:column;align-items:center;gap:26rpx;padding:65rpx 0;font-size:26rpx;color:#45574e;text-align:center}
.directory-state .directory-heading {font-size:36rpx;color:#14251d}
.directory-state button {line-height:88rpx;padding:0 58rpx}
.directory-empty {width:420rpx;height:340rpx;background:url('/static/community-ui/04.png') 8.4% 65.2% / 530% 441% no-repeat}


.cu.campus-directory {background:white;min-height:100vh;display:flex;flex-direction:column;padding-bottom:env(safe-area-inset-bottom);box-sizing:border-box}
.directory-search-icon {width:32rpx;height:32rpx;opacity:.62;flex:none}
.directory-body {flex:1;min-height:calc(100vh - 200rpx);box-sizing:border-box}

.lookup-lens{position:relative;width:25rpx;height:25rpx;box-sizing:border-box;border:3rpx solid #71827c;border-radius:50%;margin:0 10rpx 5rpx 3rpx;flex:none}
.lookup-lens::after{content:"";position:absolute;width:13rpx;height:3rpx;border-radius:4rpx;background:#71827c;right:-10rpx;bottom:-5rpx;transform:rotate(45deg)}
</style>
<style scoped>
.cu .directory-card{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;margin-bottom:22rpx}
.cu .directory-foot{border-top:1px solid #edf2ef;padding-top:22rpx}
.cu .directory-foot button{background:linear-gradient(120deg,#00bc70,#009d58);color:white;border-radius:50rpx}
.cu .directory-foot .pending{background:#f0f3f2;color:#69766f}
.cu .directory-cover{border-radius:24rpx}
.cu .code-entry{font-weight:600;color:#007747}
.join-guide{display:block;font-size:25rpx;color:#567468;margin:24rpx 4rpx;line-height:1.6}
</style>
