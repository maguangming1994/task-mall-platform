<template>
  <view class="sh-page sh-page--tall sh-my">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_second_hand" />
    <view v-else-if="!modules.resolved" class="sh-skeleton">
      <view class="sh-skeleton-bar" style="height: 68rpx; border-radius: 34rpx;" />
      <view class="sh-skeleton-bar" style="height: 200rpx;" />
      <view class="sh-skeleton-bar" style="height: 200rpx;" />
    </view>
    <template v-else>
      <image class="sh-hero" src="/static/market-ui/hero.png" mode="aspectFill" />
      <view :class="['sh-nav', { 'sh-nav--left': navAlignLeft }]" :style="navStyle">
        <view class="sh-back" @click="goBack"><view class="sh-back-arrow" /></view>
        <text class="sh-nav-title">我发布的</text>
        <view class="sh-nav-action" :style="actionStyle" @click="goPublish">发布闲置</view>
      </view>

      <view class="sh-sheet">
        <view class="sh-seg">
          <view v-for="t in tabs" :key="t.key" :class="['sh-seg-item', { 'is-active': active === t.key }]" @click="switchTab(t.key)">
            <text>{{ t.label }}</text>
            <text v-if="counts[t.key] !== null" class="my-seg-n">{{ counts[t.key] }}</text>
          </view>
        </view>

        <view v-if="loading" class="my-list">
          <view v-for="i in 3" :key="i" class="my-card">
            <view class="my-cover tm-skeleton" />
            <view class="my-main">
              <view class="tm-skeleton" style="height: 32rpx; width: 70%; border-radius: 8rpx;" />
              <view class="tm-skeleton" style="height: 28rpx; width: 45%; border-radius: 8rpx; margin-top: 18rpx;" />
              <view class="tm-skeleton" style="height: 32rpx; width: 35%; border-radius: 8rpx; margin-top: 18rpx;" />
            </view>
          </view>
        </view>

        <view v-else-if="items.length" class="my-list">
          <view v-for="item in items" :key="item.id" class="my-card" :class="{ 'is-muted': item.audit_status === 'pending' }" @click="openDetail(item)">
            <view class="my-cover"><MarketPhoto :src="item.cover_url || item.cover" /></view>
            <view class="my-main">
              <view class="my-top">
                <text class="my-title">{{ item.title }}</text>
                <text class="my-tag" :class="tagClass(item)">{{ tagText(item) }}</text>
              </view>
              <view class="my-mid">
                <view class="my-metas">
                  <text class="my-meta">成色：{{ item.condition_label }}</text>
                  <text v-if="crossCampusName(item)" class="my-meta my-meta--warn">原·{{ crossCampusName(item) }}</text>
                  <text v-else-if="item.category" class="my-meta">分类：{{ item.category.name }}</text>
                  <text v-else class="my-meta">浏览 {{ item.view_count }}</text>
                </view>
                <view class="my-right">
                  <text class="my-price">¥{{ item.price }}</text>
                  <view class="my-ops" @click.stop>
                    <template v-if="item.status === 'off_shelf'">
                      <view class="my-op" @click="relist(item)">重新上架</view>
                    </template>
                    <template v-else-if="item.status === 'on_sale' && item.audit_status === 'pending'">
                      <text class="my-op-disabled">审核中不可操作</text>
                    </template>
                    <template v-else-if="item.status === 'on_sale'">
                      <view class="my-op" @click="edit(item)">编辑</view>
                      <view class="my-op" @click="offShelf(item)">下架</view>
                    </template>
                    <template v-else>
                      <view class="my-op" @click="openDetail(item)">查看</view>
                    </template>
                  </view>
                </view>
              </view>
              <text v-if="item.status === 'on_sale' && item.audit_status === 'pending'" class="my-reject">预计 10 分钟内完成审核</text>
              <text v-else-if="item.status === 'on_sale' && item.audit_status === 'rejected'" class="my-reject my-reject--err">{{ item.rejected_reason || '未通过审核，可编辑后重新提交' }}</text>
            </view>
          </view>
        </view>

        <view v-else class="sh-empty">
          <text class="sh-empty-title">{{ emptyTitle }}</text>
          <text class="sh-empty-sub">{{ emptySub }}</text>
          <view v-if="active !== 'sold'" class="sh-empty-btn" @click="goPublish">去发布闲置</view>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import MarketPhoto from '@/components/MarketPhoto.vue'
import { onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useMarketNav } from '@/utils/useMarketNav'
import {
  mySecondHandItems, deleteSecondHandItem, relistSecondHandItem,
  type SecondHandItem, type SecondHandItemStatus,
} from '@/api/second-hand'
import { resolveApiAssetUrl } from '@/api/http'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useCampusProfileStore } from '@/stores/campusProfile'
import { useCampusStore } from '@/stores/campus'
import { navigateToLogin } from '@/utils/authRedirect'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_second_hand'))
const campusProfile = useCampusProfileStore()
const campus = useCampusStore()
const currentCampusName = computed(() => campusProfile.campusName || campus.selected?.name || '')

function crossCampusName(item: SecondHandItem) {
  const name = item.campus_name?.trim()
  if (!name || !currentCampusName.value || name === currentCampusName.value) return ''
  return name
}

const auth = useAuthStore()
const { navStyle, actionStyle, navAlignLeft } = useMarketNav({ withAction: true })
const tabs = [
  { key: 'on_sale' as SecondHandItemStatus, label: '在售' },
  { key: 'sold' as SecondHandItemStatus, label: '已售' },
  { key: 'off_shelf' as SecondHandItemStatus, label: '已下架' },
]
const active = ref<SecondHandItemStatus>('on_sale')
const items = ref<SecondHandItem[]>([])
const counts = ref<Record<string, number | null>>({ on_sale: null, sold: null, off_shelf: null })
const loading = ref(false)

const emptyTitle = computed(() => ({ on_sale: '还没有在售宝贝', reserved: '暂无被预订的宝贝', sold: '还没有卖出记录', off_shelf: '没有已下架的宝贝' }[active.value]))
const emptySub = computed(() => ({ on_sale: '发布闲置，让同学看到你的好物', reserved: '宝贝被预订后会显示在这里', sold: '成交后这里会展示卖出的宝贝', off_shelf: '下架的宝贝可以重新上架' }[active.value]))

function resolveCover(id: string | null) { return resolveApiAssetUrl(id) }

function goBack() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/second-hand/index' }) })
}

function goPublish() {
  uni.navigateTo({ url: '/pages/second-hand-publish/index' })
}

function tagText(item: SecondHandItem) {
  if (item.status === 'sold') return '已售'
  if (item.status === 'off_shelf') return '已下架'
  if (item.audit_status === 'pending') return '审核中'
  if (item.audit_status === 'rejected') return '未通过'
  return '审核通过'
}

function tagClass(item: SecondHandItem) {
  if (item.status === 'sold' || item.status === 'off_shelf') return 'my-tag--gray'
  if (item.audit_status === 'pending') return 'my-tag--amber'
  if (item.audit_status === 'rejected') return 'my-tag--red'
  return 'my-tag--green'
}

onShow(handleShow)

async function handleShow() {
  void campusProfile.ensure()
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) {
    navigateToLogin()
    return
  }
  load()
  loadCounts()
}

async function load() {
  if (!auth.accessToken) return
  loading.value = items.value.length === 0
  try {
    const res = await mySecondHandItems(auth.accessToken, { status: active.value, page_size: 50 })
    items.value = res.items
  } catch {
    uni.showToast({ title: '加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

async function loadCounts() {
  if (!auth.accessToken) return
  const results = await Promise.allSettled(tabs.map(t => mySecondHandItems(auth.accessToken!, { status: t.key, page_size: 1 })))
  results.forEach((r, i) => {
    counts.value[tabs[i].key] = r.status === 'fulfilled' ? r.value.pagination.total : null
  })
}

function switchTab(key: SecondHandItemStatus) {
  if (active.value === key) return
  active.value = key
  load()
}

function edit(item: SecondHandItem) {
  uni.navigateTo({ url: `/pages/second-hand-publish/index?id=${item.id}` })
}

function openDetail(item: SecondHandItem) {
  if (item.status === 'on_sale' && item.audit_status === 'pending') {
    uni.showToast({ title: '审核中，暂不可查看', icon: 'none' })
    return
  }
  if (item.status === 'on_sale' && item.audit_status === 'rejected') {
    edit(item)
    return
  }
  uni.navigateTo({ url: `/pages/second-hand-detail/index?id=${item.id}` })
}

async function offShelf(item: SecondHandItem) {
  if (!auth.accessToken) return
  uni.showModal({
    title: '下架闲置',
    content: `确定下架「${item.title}」吗？下架后同学将无法看到这件闲置。`,
    confirmText: '下架',
    cancelText: '取消',
    success: async (result) => {
      if (!result.confirm) return
      try {
        await deleteSecondHandItem(auth.accessToken, item.id)
        uni.showToast({ title: '已下架', icon: 'success' })
        load()
        loadCounts()
      } catch (error) {
        uni.showToast({ title: error instanceof Error ? error.message : '下架失败', icon: 'none' })
      }
    },
  })
}

async function relist(item: SecondHandItem) {
  if (!auth.accessToken) return
  try {
    await relistSecondHandItem(auth.accessToken, item.id)
    uni.showToast({ title: '已重新上架，等待审核', icon: 'success' })
    load()
    loadCounts()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '上架失败', icon: 'none' })
  }
}
</script>

<style scoped>
@import "../second-hand/second-hand-ui.css";
</style>
