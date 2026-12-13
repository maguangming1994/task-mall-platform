<template>
  <CirclePageShell current="mine" compact>
    <view v-if="loading" class="skeleton">
      <view class="tm-skeleton skel-block" />
    </view>

    <template v-else>
      <view v-if="customActive && customPage" class="custom-deco">
        <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
      </view>
      <template v-if="!customActive">
      <view class="profile">
        <view class="profile-deco" />
        <view class="profile-row">
          <view class="profile-avatar">{{ nickname.slice(0, 1) }}</view>
          <view class="profile-copy">
            <text class="profile-name">{{ nickname }}</text>
            <text class="profile-meta">{{ circleStore.roleLabel }} · {{ circleStore.circle?.name || '我的圈子' }}</text>
          </view>
          <view class="profile-badge">
            <CircleIcon class="profile-badge-icon" name="crown-cream" />
            <text>{{ circleStore.roleLabel }}</text>
          </view>
        </view>
        <view class="profile-stats">
          <view class="profile-stat">
            <text class="profile-stat-value">{{ stats?.member_count ?? 0 }}</text>
            <text class="profile-stat-label">圈成员</text>
          </view>
          <view class="profile-stat">
            <text class="profile-stat-value">{{ stats?.post_count ?? 0 }}</text>
            <text class="profile-stat-label">动态</text>
          </view>
          <view class="profile-stat">
            <text class="profile-stat-value">{{ stats?.task_count ?? 0 }}</text>
            <text class="profile-stat-label">任务</text>
          </view>
          <view class="profile-stat">
            <text class="profile-stat-value">{{ stats?.course_count ?? 0 }}</text>
            <text class="profile-stat-label">课程</text>
          </view>
        </view>
      </view>

      <view class="hint-card">
        <text class="hint-text">当前为圈子入口，课程、考试、资料与圈内任务可直接使用；商城、跑腿等校区交易需回到校园版并绑定学校。</text>
      </view>

      <view v-if="manage" class="workbench">
        <view class="workbench-head">
          <text class="workbench-title">圈主工作台</text>
          <text class="workbench-note">近 7 天新增 {{ manage.stats.new_members_7d }} 人</text>
        </view>

        <view class="code-card">
          <view class="code-copy">
            <text class="code-label">入圈口令 · {{ manage.code.expires_at ? `${manage.code.expires_at.slice(5, 10)} 到期` : '长期有效' }}</text>
            <text class="code-value">{{ manage.code.join_code || '未设置' }}</text>
            <text class="code-meta">
              {{ manage.code.remaining_uses === null ? '不限次数' : `剩余 ${manage.code.remaining_uses} 次` }} · 已用 {{ manage.code.used_count }} 次
            </text>
          </view>
          <button class="code-btn" :disabled="!manage.code.join_code" @click="copyCode">
            <CircleIcon class="code-btn-icon" name="copy-white" />
            <text>复制</text>
          </button>
        </view>

        <view v-if="circleStore.isManager" class="announce-card">
          <view class="announce-head">
            <text class="announce-title">圈公告</text>
            <text class="announce-history" @click="openAnnouncements">历史公告 ›</text>
          </view>
          <textarea v-model="announcementDraft" class="announce-input" maxlength="500" placeholder="发布公告，圈成员进入圈子即可看到" />
          <view class="announce-actions">
            <button class="btn-solid" :loading="savingAnnouncement" @click="saveAnnouncement">保存公告</button>
            <button class="btn-ghost" :disabled="!manage.code.join_code" @click="openPoster">生成分享海报</button>
          </view>
        </view>

        <view class="members-head">
          <text class="members-title">成员管理 <text class="members-count">{{ manage.stats.member_count }}</text></text>
          <text class="batch-toggle" @click="toggleBatchMode">{{ batchMode ? '退出批量' : '批量管理 ›' }}</text>
        </view>
        <view class="member-filter-row">
          <text class="filter-chip" :class="{ active: !memberMutedOnly }" @click="setMutedFilter(false)">全部成员</text>
          <text class="filter-chip" :class="{ active: memberMutedOnly }" @click="setMutedFilter(true)">禁言中</text>
        </view>
        <view class="member-toolbar">
          <CircleIcon class="member-search-icon" name="search-muted" />
          <input
            v-model="memberKeyword"
            class="member-search"
            confirm-type="search"
            placeholder="搜索成员昵称"
            @confirm="searchMembers"
          />
          <text class="member-search-btn" @click="searchMembers">{{ loadingMembers ? '搜索中' : '搜索' }}</text>
        </view>
        <view class="member-list">
          <view
            v-for="member in manage.members"
            :key="member.user_id ?? member.nickname"
            class="member-item"
            :class="{ selecting: batchMode && isSelected(member), locked: batchMode && !canBatchSelect(member) }"
            @click="batchMode ? toggleSelected(member) : undefined"
          >
            <view v-if="batchMode" class="member-check" :class="{ checked: isSelected(member) }">{{ isSelected(member) ? '✓' : '' }}</view>
            <view class="member-avatar">{{ member.nickname.slice(0, 1) }}</view>
            <view class="member-copy">
              <view class="member-name-row">
                <text class="member-name">{{ member.nickname }}</text>
                <text v-if="member.muted_until" class="muted-tag">禁言至 {{ member.muted_until.slice(5, 16) }}</text>
              </view>
              <text class="member-meta">{{ sourceLabel(member.joined_via) }} · {{ member.last_active_at ? `最近活跃 ${member.last_active_at.slice(5, 16)}` : '暂无活跃记录' }}</text>
            </view>
            <text class="member-role" :class="member.role">{{ roleLabel(member.role) }}</text>
            <button
              v-if="!batchMode && canManageMember(member)"
              class="member-action"
              @click.stop="openMemberActions(member)"
            >管理</button>
          </view>
        </view>
        <view v-if="batchMode" class="batch-bar">
          <text class="batch-count">已选 {{ selectedUserIds.length }} 人</text>
          <button
            class="batch-remove-btn"
            :disabled="!selectedUserIds.length || memberWorking"
            @click="confirmBatchRemove"
          >移出所选</button>
        </view>
        <button v-if="manage.member_pagination.has_more" class="load-more-btn" :loading="loadingMembers" @click="loadMoreMembers">
          加载更多成员
        </button>
      </view>
      </template>

      <SharePosterSheet
        :visible="posterVisible"
        kicker="CIRCLE INVITE"
        heading="圈子邀请海报"
        label="圈子邀请"
        :title="circleStore.circle?.name || '加入我的圈子'"
        :content="`入圈口令：${manage?.code.join_code || ''}，扫码或输入口令即可加入。`"
        :link="circleInviteLink"
        qr-target-type="circle"
        :qr-target-id="circleStore.circle?.id || ''"
        canvas-id="circlePosterCanvas"
        @close="posterVisible = false"
      />

      <view class="links">
        <view v-if="circleStore.isOwner" class="link-row" @click="openSettings">
          <CircleIcon class="link-icon" name="settings-ink" />
          <text class="link-label">圈子设置</text>
          <text class="link-chev">›</text>
        </view>
        <view class="link-row" @click="openCircleMessages">
          <CircleIcon class="link-icon" name="bell-ink" />
          <text class="link-label">圈子消息</text>
          <text v-if="circleUnread" class="link-badge">{{ circleUnread }}</text>
          <text v-else class="link-chev">›</text>
        </view>
        <view class="link-row" @click="switchCircle">
          <CircleIcon class="link-icon" name="code-ink" />
          <text class="link-label">切换圈子</text>
          <text class="link-chev">›</text>
        </view>
        <view class="link-row" @click="backToCampus">
          <CircleIcon class="link-icon" name="home-ink" />
          <text class="link-label">返回校园版</text>
          <text class="link-chev">›</text>
        </view>
        <view v-if="!circleStore.isOwner" class="link-row danger" @click="leaveCircle">
          <CircleIcon class="link-icon" name="back-ink" />
          <text class="link-label">退出圈子</text>
          <text class="link-chev">›</text>
        </view>
      </view>
    </template>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import {
  batchRemoveCircleMembers,
  getCircleHome,
  getCircleManage,
  getCircleNotificationSummary,
  leaveCircle as leaveCircleApi,
  listCircles,
  muteCircleMember,
  removeCircleMember,
  updateCircleAnnouncement,
  updateCircleMemberRole,
  type CircleManageMember,
  type CircleManageResult,
  type CircleRole,
  type CircleShellStats,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { CIRCLE_HOME_ROUTE, useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'
import { navigateToLogin } from '@/utils/authRedirect'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const loading = ref(true)
const stats = ref<CircleShellStats | null>(null)
const manage = ref<CircleManageResult | null>(null)
const announcementDraft = ref('')
const savingAnnouncement = ref(false)
const memberWorking = ref(false)
const posterVisible = ref(false)
const memberKeyword = ref('')
const loadingMembers = ref(false)
const circleUnread = ref(0)
const batchMode = ref(false)
const selectedUserIds = ref<string[]>([])
const memberMutedOnly = ref(false)

const customPage = computed(() => {
  const circle = circleStore.circle
  if (!circle || decorationStore.circleId !== circle.id) return null
  return decorationStore.page('mine')
})
const customActive = computed(() => Boolean(customPage.value?.sections.some((section) => isDecorationSectionVisible(section))))

const circleLinkOverrides: Record<string, string> = {
  tasks: '/pages-circle/tasks/index',
  community: '/pages-circle/posts/index',
  mall: '/pages-circle/courses/index',
  material: '/pages-circle/materials/index',
}

const nickname = computed(() => auth.user?.nickname || auth.user?.phone_masked || '圈成员')

// 海报二维码指向口令入圈页，扫码后直接带入口令预览
const circleInviteLink = computed(() => {
  const code = manage.value?.code.join_code
  return code ? `/pages-circle/join/index?code=${encodeURIComponent(code)}` : ''
})

onShow(() => {
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  void decorationStore.ensure(circle.id, auth.accessToken || null)
  void loadCircleUnread(circle.id)
  try {
    const home = await getCircleHome(circle.id, auth.accessToken || null)
    circleStore.updateRole(home.my_role ?? circle.role)
    stats.value = home.stats ?? null
    announcementDraft.value = home.circle.announcement ?? ''
    if (circleStore.isManager) {
      manage.value = await getCircleManage(circle.id, { member_page: 1 }, auth.accessToken || null)
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子信息加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function sourceLabel(value: string) {
  if (value === 'code') return '口令入圈'
  if (value === 'invite') return '后台邀请'
  return '浏览加入'
}

function roleLabel(role: CircleRole) {
  if (role === 'owner') return '圈主'
  if (role === 'admin') return '管理员'
  return '成员'
}

function copyCode() {
  const code = manage.value?.code.join_code
  if (!code) return
  uni.setClipboardData({
    data: code,
    success: () => uni.showToast({ title: '口令已复制', icon: 'success' }),
  })
}

function openPoster() {
  if (!manage.value?.code.join_code) {
    uni.showToast({ title: '请先配置入圈口令', icon: 'none' })
    return
  }
  posterVisible.value = true
}

function openSettings() {
  uni.navigateTo({ url: '/pages-circle/settings/index' })
}

async function loadCircleUnread(circleId: string) {
  if (!auth.accessToken) return
  try {
    const result = await getCircleNotificationSummary(circleId, auth.accessToken)
    circleUnread.value = result.unread_count
  } catch {
    circleUnread.value = 0
  }
}

function openCircleMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function openAnnouncements() {
  uni.navigateTo({ url: '/pages-circle/announcements/index' })
}

async function saveAnnouncement() {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || savingAnnouncement.value) return
  savingAnnouncement.value = true
  try {
    const result = await updateCircleAnnouncement(auth.accessToken, circle.id, announcementDraft.value.trim() || null)
    announcementDraft.value = result.announcement ?? ''
    uni.showToast({ title: '公告已保存', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '公告保存失败', icon: 'none' })
  } finally {
    savingAnnouncement.value = false
  }
}

function canManageMember(member: CircleManageMember) {
  if (!circleStore.isManager || member.user_id === auth.user?.id || member.role === 'owner') return false
  // 管理员只能处理普通成员，任命/移除管理员仍由圈主操作
  return circleStore.isOwner || member.role === 'member'
}

function openMemberActions(member: CircleManageMember) {
  const circle = circleStore.circle
  if (!circle || !member.user_id || !auth.accessToken || memberWorking.value) return
  const actions: Array<{ label: string; run: () => void }> = []
  if (circleStore.isOwner) {
    if (member.role === 'member') actions.push({ label: '设为管理员', run: () => void changeMemberRole(member, 'admin') })
    if (member.role === 'admin') actions.push({ label: '取消管理员', run: () => void changeMemberRole(member, 'member') })
  }
  // 禁言仅对本圈发言生效，到期自动恢复，也可随时手动解除
  if (member.muted_until) {
    actions.push({ label: '解除禁言', run: () => void muteMember(member, { unmute: true }) })
  } else {
    actions.push({ label: '禁言 1 天', run: () => void muteMember(member, { hours: 24 }) })
    actions.push({ label: '禁言 7 天', run: () => void muteMember(member, { hours: 168 }) })
    actions.push({ label: '禁言 30 天', run: () => void muteMember(member, { hours: 720 }) })
  }
  if (circleStore.isOwner) actions.push({ label: '转让圈主', run: () => confirmTransferOwner(member) })
  actions.push({ label: '移出圈子', run: () => confirmRemoveMember(member) })
  uni.showActionSheet({
    itemList: actions.map((item) => item.label),
    success(result) {
      actions[result.tapIndex]?.run()
    },
  })
}

async function muteMember(member: CircleManageMember, payload: { hours?: number; unmute?: boolean }) {
  const circle = circleStore.circle
  if (!circle || !member.user_id || !auth.accessToken || memberWorking.value) return
  memberWorking.value = true
  try {
    const result = await muteCircleMember(auth.accessToken, circle.id, member.user_id, payload)
    uni.showToast({
      title: result.is_muted ? `已禁言至 ${(result.muted_until || '').slice(5, 16)}` : '已解除禁言',
      icon: 'none',
    })
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '禁言设置失败', icon: 'none' })
  } finally {
    memberWorking.value = false
  }
}

function toggleBatchMode() {
  batchMode.value = !batchMode.value
  selectedUserIds.value = []
}

/** 批量移出只允许选择自己有权处理的成员：管理员仅普通成员，圈主可含管理员 */
function canBatchSelect(member: CircleManageMember) {
  if (!circleStore.isManager || !member.user_id || member.user_id === auth.user?.id || member.role === 'owner') return false
  return circleStore.isOwner || member.role === 'member'
}

function isSelected(member: CircleManageMember) {
  return Boolean(member.user_id && selectedUserIds.value.includes(member.user_id))
}

function toggleSelected(member: CircleManageMember) {
  if (!canBatchSelect(member) || !member.user_id) return
  selectedUserIds.value = isSelected(member)
    ? selectedUserIds.value.filter((id) => id !== member.user_id)
    : [...selectedUserIds.value, member.user_id]
}

function confirmBatchRemove() {
  if (!selectedUserIds.value.length) return
  uni.showModal({
    title: '批量移出',
    content: `确认将所选 ${selectedUserIds.value.length} 位成员移出本圈？移出后需重新入圈。`,
    confirmText: '移出',
    confirmColor: '#c23b3b',
    success(result) {
      if (result.confirm) void batchRemove()
    },
  })
}

async function batchRemove() {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || memberWorking.value) return
  memberWorking.value = true
  try {
    const result = await batchRemoveCircleMembers(auth.accessToken, circle.id, selectedUserIds.value)
    uni.showToast({ title: `已移出 ${result.removed_count} 人`, icon: 'success' })
    batchMode.value = false
    selectedUserIds.value = []
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '批量移出失败', icon: 'none' })
  } finally {
    memberWorking.value = false
  }
}

async function changeMemberRole(member: CircleManageMember, role: CircleRole) {
  const circle = circleStore.circle
  if (!circle || !member.user_id || !auth.accessToken) return
  memberWorking.value = true
  try {
    await updateCircleMemberRole(auth.accessToken, circle.id, member.user_id, role)
    uni.showToast({ title: role === 'admin' ? '已设为管理员' : '已取消管理员', icon: 'success' })
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员角色调整失败', icon: 'none' })
  } finally {
    memberWorking.value = false
  }
}

function confirmTransferOwner(member: CircleManageMember) {
  uni.showModal({
    title: '转让圈主',
    content: `确认将圈主转让给「${member.nickname}」？转让后你将成为普通成员，无法再管理圈子。`,
    confirmText: '确认转让',
    confirmColor: '#c23b3b',
    success(result) {
      if (result.confirm) void transferOwner(member)
    },
  })
}

async function transferOwner(member: CircleManageMember) {
  const circle = circleStore.circle
  if (!circle || !member.user_id || !auth.accessToken) return
  memberWorking.value = true
  try {
    await updateCircleMemberRole(auth.accessToken, circle.id, member.user_id, 'owner')
    // 转让后当前用户降为普通成员，工作台立即收起
    circleStore.updateRole('member')
    manage.value = null
    uni.showToast({ title: '已转让圈主', icon: 'success' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '转让失败，请稍后重试', icon: 'none' })
  } finally {
    memberWorking.value = false
  }
}

function confirmRemoveMember(member: CircleManageMember) {
  uni.showModal({
    title: '移出圈子',
    content: `确认将「${member.nickname}」移出本圈？移出后需重新入圈。`,
    confirmText: '移出',
    confirmColor: '#c23b3b',
    success(result) {
      if (result.confirm) void removeMember(member)
    },
  })
}

async function removeMember(member: CircleManageMember) {
  const circle = circleStore.circle
  if (!circle || !member.user_id || !auth.accessToken) return
  memberWorking.value = true
  try {
    await removeCircleMember(auth.accessToken, circle.id, member.user_id)
    uni.showToast({ title: '已移出圈子', icon: 'success' })
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '移出失败，请稍后重试', icon: 'none' })
  } finally {
    memberWorking.value = false
  }
}

/** 按当前关键词与禁言筛选重新拉取第一页成员 */
async function refreshMembers() {
  const circle = circleStore.circle
  if (!circle) return
  const result = await getCircleManage(
    circle.id,
    {
      member_keyword: memberKeyword.value.trim() || undefined,
      member_muted: memberMutedOnly.value ? '1' : undefined,
      member_page: 1,
    },
    auth.accessToken || null,
  )
  manage.value = result
}

/** 切换「全部成员 / 禁言中」筛选 */
async function setMutedFilter(only: boolean) {
  if (memberMutedOnly.value === only || loadingMembers.value) return
  memberMutedOnly.value = only
  loadingMembers.value = true
  try {
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员筛选失败', icon: 'none' })
  } finally {
    loadingMembers.value = false
  }
}

async function searchMembers() {
  if (!circleStore.circle || loadingMembers.value) return
  loadingMembers.value = true
  try {
    await refreshMembers()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员搜索失败', icon: 'none' })
  } finally {
    loadingMembers.value = false
  }
}

async function loadMoreMembers() {
  const circle = circleStore.circle
  const current = manage.value
  if (!circle || !current || !current.member_pagination.has_more || loadingMembers.value) return
  loadingMembers.value = true
  try {
    const nextPage = current.member_pagination.page + 1
    const result = await getCircleManage(
      circle.id,
      { member_keyword: memberKeyword.value.trim() || undefined, member_muted: memberMutedOnly.value ? '1' : undefined, member_page: nextPage },
      auth.accessToken || null,
    )
    manage.value = { ...result, members: [...current.members, ...result.members] }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员加载失败', icon: 'none' })
  } finally {
    loadingMembers.value = false
  }
}

async function switchCircle() {
  if (!auth.accessToken) {
    navigateToLogin('/pages-circle/join/index')
    return
  }
  try {
    const result = await listCircles({ scope: 'joined', page_size: 20 }, auth.accessToken)
    const options = result.items.filter((item) => item.id !== circleStore.circle?.id)
    if (!options.length) {
      uni.showToast({ title: '还没有加入其他圈子', icon: 'none' })
      return
    }
    uni.showActionSheet({
      itemList: options.slice(0, 6).map((item) => item.name),
      success(selected) {
        const target = options[selected.tapIndex]
        if (!target) return
        circleStore.enter({
          id: target.id,
          name: target.name,
          cover_url: target.cover_url,
          category: target.category,
          access_mode: target.access_mode,
          role: target.my_role ?? 'member',
          member_count: target.member_count,
        })
        uni.reLaunch({ url: CIRCLE_HOME_ROUTE })
      },
    })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子列表加载失败', icon: 'none' })
  }
}

function backToCampus() {  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}

function leaveCircle() {
  const circle = circleStore.circle
  if (!circle) return
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages-circle/join/index')
    return
  }
  uni.showModal({
    title: '退出圈子',
    content: `确认退出「${circle.name}」？退出后需要重新输入口令才能进入。`,
    confirmText: '退出',
    cancelText: '取消',
    success: async (result) => {
      if (!result.confirm) return
      try {
        await leaveCircleApi(auth.accessToken, circle.id)
        circleStore.clear()
        uni.reLaunch({ url: '/pages/index/index' })
      } catch (error) {
        uni.showToast({ title: error instanceof Error ? error.message : '退出失败，请稍后重试', icon: 'none' })
      }
    },
  })
}
</script>

<style scoped>
.skeleton { padding: 4rpx; }
.skel-block { height: 240rpx; border-radius: 32rpx; }
.custom-deco { padding-bottom: 8rpx; }

.profile { position: relative; overflow: hidden; padding: 28rpx; border-radius: 40rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 70%); color: #fff; box-shadow: 0 24rpx 48rpx rgba(11, 122, 77, .2); }
.profile-deco { position: absolute; right: -84rpx; bottom: -128rpx; width: 264rpx; height: 264rpx; border-radius: 50%; background: rgba(255, 219, 77, .18); }
.profile-row { position: relative; z-index: 1; display: flex; align-items: center; gap: 18rpx; }
.profile-avatar { display: flex; width: 84rpx; height: 84rpx; align-items: center; justify-content: center; flex: none; border: 1rpx solid rgba(255, 255, 255, .4); border-radius: 50%; background: rgba(255, 255, 255, .2); font-size: 32rpx; font-weight: 800; }
.profile-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.profile-name { overflow: hidden; font-size: 30rpx; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
.profile-meta { color: rgba(255, 255, 255, .78); font-size: 19rpx; }
.profile-badge { display: inline-flex; height: 40rpx; padding: 0 16rpx; align-items: center; gap: 5rpx; flex: none; border-radius: 999rpx; background: rgba(255, 219, 77, .24); color: #fff5c6; font-size: 17rpx; font-weight: 700; }
.profile-badge-icon { width: 22rpx; height: 22rpx; }
.profile-stats { position: relative; z-index: 1; display: flex; margin-top: 24rpx; padding-top: 20rpx; border-top: 1rpx solid rgba(255, 255, 255, .18); }
.profile-stat { flex: 1; }
.profile-stat-value { display: block; font-size: 30rpx; font-weight: 800; }
.profile-stat-label { display: block; margin-top: 2rpx; color: rgba(255, 255, 255, .74); font-size: 17rpx; }

.hint-card { margin-top: 16rpx; padding: 18rpx 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 24rpx; background: #fff; }
.hint-text { color: var(--tm-theme-ink-3); font-size: 19rpx; line-height: 1.6; }

.workbench { margin-top: 16rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 34rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.workbench-head { display: flex; align-items: center; justify-content: space-between; }
.workbench-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 800; }
.workbench-note { color: var(--tm-theme-ink-3); font-size: 19rpx; }

.code-card { display: flex; align-items: center; gap: 18rpx; margin-top: 18rpx; padding: 20rpx 22rpx; border: 1rpx solid #d5efdf; border-radius: 26rpx; background: linear-gradient(135deg, #eaf8f0, #f8fdf9); }
.code-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.code-label { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.code-value { color: var(--tm-theme-ink); font-size: 36rpx; font-weight: 800; letter-spacing: .16em; }
.code-meta { color: var(--tm-theme-ink-3); font-size: 17rpx; }
.code-btn { display: inline-flex; height: 60rpx; margin: 0; padding: 0 22rpx; align-items: center; gap: 6rpx; flex: none; border-radius: 18rpx; background: var(--tm-theme-brand); color: #fff; font-size: 21rpx; font-weight: 700; line-height: 60rpx; }
.code-btn[disabled] { opacity: .5; }
.code-btn-icon { width: 24rpx; height: 24rpx; }

.announce-card { margin-top: 18rpx; padding: 20rpx 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 26rpx; background: #fff; }
.announce-head { display: flex; align-items: center; justify-content: space-between; }
.announce-title { color: var(--tm-theme-ink); font-size: 23rpx; font-weight: 700; }
.announce-history { color: var(--tm-theme-brand); font-size: 19rpx; }
.announce-input { width: 100%; min-height: 120rpx; margin-top: 12rpx; padding: 16rpx 18rpx; border-radius: 18rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 1.6; box-sizing: border-box; }
.announce-actions { display: flex; gap: 12rpx; margin-top: 14rpx; }
.btn-solid { height: 60rpx; margin: 0; padding: 0 22rpx; border-radius: 16rpx; background: var(--tm-theme-brand); color: #fff; font-size: 21rpx; font-weight: 700; line-height: 60rpx; }
.btn-ghost { height: 60rpx; margin: 0; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 16rpx; background: #fff; color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 58rpx; }
.btn-ghost[disabled] { opacity: .5; }

.members-head { display: flex; align-items: center; justify-content: space-between; margin-top: 24rpx; }
.members-title { color: var(--tm-theme-ink); font-size: 25rpx; font-weight: 800; }
.members-count { margin-left: 6rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; font-weight: 600; }
.batch-toggle { color: var(--tm-theme-brand); font-size: 19rpx; font-weight: 600; }
.member-filter-row { display: flex; gap: 12rpx; margin-top: 14rpx; }
.filter-chip { height: 48rpx; padding: 0 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 999rpx; background: #fff; color: var(--tm-theme-ink-2); font-size: 19rpx; line-height: 46rpx; }
.filter-chip.active { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-weight: 600; }
.member-toolbar { display: flex; align-items: center; gap: 10rpx; margin-top: 14rpx; padding: 0 18rpx; height: 68rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 20rpx; background: var(--tm-theme-soft); }
.member-search-icon { width: 26rpx; height: 26rpx; flex: none; }
.member-search { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 21rpx; }
.member-search-btn { flex: none; color: var(--tm-theme-brand); font-size: 20rpx; font-weight: 700; }
.member-list { display: flex; flex-direction: column; gap: 12rpx; margin-top: 14rpx; }
.member-item { display: flex; align-items: center; gap: 14rpx; padding: 14rpx 16rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 22rpx; background: #fff; }
.member-item.selecting { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand-soft); }
.member-item.locked { opacity: .5; }
.member-avatar { display: flex; width: 56rpx; height: 56rpx; align-items: center; justify-content: center; flex: none; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 22rpx; font-weight: 700; }
.member-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.member-name-row { display: flex; align-items: center; gap: 8rpx; }
.member-name { overflow: hidden; color: var(--tm-theme-ink); font-size: 22rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.muted-tag { flex: none; height: 28rpx; padding: 0 10rpx; border-radius: 999rpx; background: #fdeaea; color: #c23b3b; font-size: 16rpx; line-height: 28rpx; }
.member-meta { color: var(--tm-theme-ink-3); font-size: 17rpx; }
.member-role { flex: none; height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink-3); font-size: 16rpx; font-weight: 600; line-height: 32rpx; }
.member-role.owner { background: #fff1de; color: #a86912; }
.member-role.admin { background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); }
.member-action { flex: none; height: 48rpx; margin: 0; padding: 0 16rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 14rpx; background: #fff; color: var(--tm-theme-ink-2); font-size: 18rpx; line-height: 46rpx; }
.member-check { display: flex; width: 36rpx; height: 36rpx; align-items: center; justify-content: center; flex: none; border: 1rpx solid var(--tm-theme-line); border-radius: 50%; background: #fff; color: #fff; font-size: 18rpx; }
.member-check.checked { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand); }
.batch-bar { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; margin-top: 18rpx; padding: 16rpx 20rpx; border-radius: 20rpx; background: var(--tm-theme-brand-soft); }
.batch-count { color: var(--tm-theme-ink-2); font-size: 20rpx; }
.batch-remove-btn { flex: none; height: 56rpx; margin: 0; padding: 0 22rpx; border-radius: 14rpx; background: #c23b3b; color: #fff; font-size: 20rpx; line-height: 56rpx; }
.batch-remove-btn[disabled] { opacity: .5; }
.load-more-btn { height: 68rpx; margin-top: 16rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: #fff; color: var(--tm-theme-ink-3); font-size: 20rpx; line-height: 66rpx; }

.links { margin-top: 16rpx; overflow: hidden; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.link-row { display: flex; align-items: center; gap: 16rpx; padding: 22rpx 24rpx; }
.link-row + .link-row { border-top: 1rpx solid #f1f5f1; }
.link-icon { width: 32rpx; height: 32rpx; flex: none; }
.link-label { flex: 1; color: var(--tm-theme-ink-2); font-size: 23rpx; }
.link-chev { color: #b9c6bd; font-size: 26rpx; }
.link-badge { display: inline-flex; min-width: 30rpx; height: 30rpx; padding: 0 8rpx; align-items: center; justify-content: center; border-radius: 999rpx; background: #f26b4e; color: #fff; font-size: 16rpx; font-weight: 700; }
.link-row.danger .link-label { color: #c23b3b; }
</style>
