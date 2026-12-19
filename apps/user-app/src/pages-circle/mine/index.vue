<template>
  <view :style="navAreaStyle" class="circle-theme circle-admin mine-page" :class="{ managing: !!targetSection }">
    <CircleSky />
    <view v-if="ownerView" class="owner-head">
      <view>{{ circleStore.circle?.name }}</view>
      <text>{{ manage?.circle.description || '圈主工作台' }}</text>
    </view>
    <CirclePeopleHeader v-else-if="!targetSection" :preview="memberPreview" title="我的圈子" :unread="!!circleUnread" @messages="openCircleMessages" />
    <view v-if="targetSection" class="mine-nav">
      <view class="nav-pill" @click="backToMine">‹　{{ targetSection === 'members' ? '成员管理' : '圈公告' }}</view>
      <view class="nav-pill" @click="openCircleMessages">消息中心 ›</view>
    </view>
    <view v-if="targetSection" class="hero">
      <text class="hero-title">{{ circleStore.circle?.name || '我的圈子' }}</text>
      <text class="hero-kicker">{{ circleStore.roleLabel }}</text>
      <view class="admin-roster" @click="openDirectory"><view v-for="(person,i) in memberPreview" :key="person.user_id || i" class="mini-face"><CircleFace :src="person.avatar_url" :index="i" /></view>
        <text>{{ circleStore.circle?.member_count ?? memberPreview.length }} 位成员 ›</text>
      </view>
    </view>
    <view v-if="loading" class="skeleton">
      <view class="tm-skeleton skel-block" />
    </view>

    <template v-else>
      <view v-if="!targetSection && customActive && customPage" class="custom-deco">
        <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
      </view>
      <template v-if="!customActive || targetSection">
      <template v-if="!targetSection && !manage">
      <view class="profile">
        <view class="profile-deco" />
        <view class="profile-row">
          <view class="profile-avatar">
            <image v-if="auth.user?.avatar_url && !avatarFailed" :src="auth.user.avatar_url" mode="aspectFill" @error="avatarFailed = true" />
          </view>
          <view class="profile-copy">
            <view class="identity"><text class="profile-name">{{ nickname }}</text><text class="profile-badge">{{ circleStore.isManager ? circleStore.roleLabel : '普通成员' }}</text></view>
            <text class="profile-meta">{{ joinedLabel || circleStore.circle?.name }}</text>
          </view>
          <view class="switch-entry" @click="switchCircle">切换 ›</view>
        </view>
        <view v-if="learning && !manage" class="study-row" @click="explainLearning">
          <view class="record-title"><view class="bars"><view /><view /><view /></view>学习记录</view>
          <view>{{ learning.checkin_days }}<text class="unit">天</text><text>打卡天数</text></view>
          <view>{{ +(learning.study_seconds / 3600).toFixed(1) }}<text class="unit">小时</text><text>累计学习</text></view>
          <view>{{ learning.completion_rate == null ? '—' : learning.completion_rate + '%' }}<text>任务完成率</text></view>
          <text class="study-arrow">›</text>
        </view>
        <view v-if="circleStore.isManager || !learning" class="profile-stats">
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

      </template>
      <view v-if="targetSection && !manage" class="hint-card">暂无管理权限或管理数据加载失败</view>
      <view v-if="manage && !targetSection" class="owner-stack">
        <view class="owner-card owner-circle" @click="circleStore.isOwner ? openSettings() : switchCircle()">
          <image :src="manage.circle.cover_url || '/static/circle-ui/01/cover_campus.png'" mode="aspectFill" />
          <view>我的圈子<text>{{ manage.circle.name }}</text></view><text class="chev">›</text>
        </view>
        <view class="owner-card owner-info">
          <view class="owner-avatar"><image v-if="auth.user?.avatar_url" :src="auth.user.avatar_url" mode="aspectFill" /></view>
          <view class="owner-data">
            <view class="owner-name">{{ nickname }} <text>{{ circleStore.roleLabel }}</text></view>
            <view class="owner-stats">
              <view @click="openDirectory">{{ manage.stats.member_count }}<text>成员</text></view>
              <view @click="openPersonalLink('posts')">{{ manage.stats.post_count }}<text>动态</text></view>
              <view @click="openPersonalLink('tasks')">{{ manage.stats.task_count }}<text>任务</text></view>
              <view @click="openPersonalLink('courses')">{{ manage.stats.course_count }}<text>课程</text></view>
            </view>
          </view>
        </view>
        <view class="owner-card owner-tools">
          <view class="owner-title"><view class="crown-art" />{{ circleStore.isOwner ? '圈主工作台' : '管理员工作台' }}<text class="owner-more" @click="showOwnerMenu">更多 ⋯</text></view>
          <view class="owner-grid">
            <view @click="jumpTo('publish')"><CircleIcon class="tool-art" name="pen-brand" />发布公告</view>
            <view @click="jumpTo('members')"><CircleIcon class="tool-art" name="users-mist" />成员管理</view>
            <view @click="openPersonalLink('tasks')"><CircleIcon class="tool-art" name="task-active" />任务管理</view>
            <view @click="openPersonalLink('courses')"><CircleIcon class="tool-art" name="book-active" />课程管理</view>
          </view>
        </view>
        <view class="owner-card owner-pass"><CircleCodeBar :code="manage.code.join_code" :editable="circleStore.isOwner" @copy="copyCode" @edit="openSettings" /></view>
        <view class="poster-strip" @click="openPoster">
          <view>生成分享海报<text>一键生成精美邀请海报，邀请同学加入圈子。</text></view>
          <image :src="manage.circle.cover_url || '/static/circle-ui/01/cover_campus.png'" mode="aspectFill" />
          <text class="plane">➤</text><text class="poster-go">生成海报 ›</text>
        </view>
        <view class="owner-card owner-actions">
          <view @click="openAnnouncements"><CircleIcon class="line-icon" name="megaphone-amber" />公告管理<text class="chev">›</text></view>
          <view @click="jumpTo('members')"><CircleIcon class="line-icon" name="users-mist" />成员管理<text class="chev">›</text></view>
        </view>
      </view>
      <view v-if="manage && targetSection" class="workbench">
        <view v-if="targetSection === 'publish' && circleStore.isManager" id="publish" class="announce-card">
          <view class="announce-head">
            <text class="announce-title">发布公告</text>
            <text class="announce-history" @click="openAnnouncements">历史公告 ›</text>
          </view>
          <text class="field-title">公告标题</text>
          <input v-model="announcementTitle" class="notice-title" maxlength="30" placeholder="选填，最多 30 字" />
          <text class="field-title">公告内容 · {{ announcementDraft.length }}/{{ bodyLimit }}</text>
          <textarea v-model="announcementDraft" class="announce-input" :maxlength="bodyLimit" placeholder="发布公告，圈成员进入圈子即可看到" />
          <view class="notify-row"><text>发布时提醒成员</text><switch color="#095aff" :checked="notifyMembers" @change="onNotifyChange" /></view>
          <view class="announce-actions">
            <button class="btn-solid" :disabled="announcementDraft.length > bodyLimit || !!(announcementTitle.trim() && !announcementDraft.trim())" :loading="savingAnnouncement" @click="saveAnnouncement">保存公告</button>

          </view>
        </view>

        <template v-if="targetSection === 'members'">
        <view id="members" class="members-head">
          <text class="members-title">{{ recentOnly ? '近 7 天活跃成员' : '成员管理' }} <text class="members-count">{{ recentOnly ? manage.member_pagination.total : manage.stats.member_count }}</text></text>
          <view class="manage-art" />
        </view>
        <view class="manage-subtitle">管理圈子成员，维护良好学习环境</view>
        <view class="member-filter-row">
          <text class="batch-toggle" @click="toggleBatchMode">{{ batchMode ? '退出批量' : '批量管理 ›' }}</text>
          <text class="filter-chip" :class="{ active: !memberMutedOnly }" @click="setMutedFilter(false)">{{ recentOnly ? '活跃成员' : '全部成员' }}</text>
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
            <view class="member-avatar"><CircleFace :seed="member.nickname" /></view>
            <view class="member-copy">
              <view class="member-name-row">
                <text class="member-name">{{ member.nickname }}</text>
                <text v-if="member.muted_until" class="muted-tag">禁言至 {{ member.muted_until.slice(5, 16) }}</text>
              </view>
              <text class="member-meta">{{ member.joined_at ? '加入于 ' + member.joined_at.slice(0, 10) : sourceLabel(member.joined_via) }}</text>
            </view>
            <text class="member-role" :class="member.role">{{ roleLabel(member.role) }}</text>
            <button
              v-if="!batchMode && canManageMember(member)"
              class="member-action"
              @click.stop="openMemberActions(member)"
            >管理 ⌄</button>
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
        </template>
      </view>
      </template>



      <view v-if="!targetSection && !customActive && !manage" class="personal-links">
        <view v-for="entry in personalLinks" :key="entry.path" @click="openPersonalLink(entry.path)">
          <image class="shortcut-art" :src="entry.icon" mode="aspectFit" />
          <text>{{ entry.name }}</text>
          <text class="shortcut-sub">{{ entry.hint }}</text>
        </view>
      </view>
      <view v-if="!targetSection && (!manage || customActive)" class="links">
        <view v-if="manage" class="link-row" @click="openCircleMessages">圈子消息</view>
        <view v-if="manage" class="link-row" @click="switchCircle">切换圈子</view>
        <view v-if="circleStore.isOwner" class="link-row" @click="openSettings">
          <CircleIcon class="link-icon" name="settings-ink" />
          <text class="link-label">圈子设置</text>
          <text class="link-chev">›</text>
        </view>
        <view class="link-row" @click="backToCampus">
          <CircleIcon class="link-art" name="home-ink" />
          <text class="link-label">切换校园版</text>
          <text class="link-chev">›</text>
        </view>
        <view v-if="!circleStore.isOwner" class="link-row danger" @click="leaveCircle">
          <view class="link-art leave-art" />
          <text class="link-label">退出圈子</text>
          <text class="link-chev">›</text>
        </view>
      </view>
    </template>
    <CircleTabBar :current="targetSection ? undefined : 'mine'" />
    <view v-if="memberMenu" class="member-mask" @click.self="memberMenu = null">
      <view class="member-sheet">
        <view class="sheet-avatar"><CircleFace :seed="memberMenu.nickname" /></view>
        <view class="sheet-name">{{ memberMenu.nickname }}</view>
        <button v-for="(action,i) in memberMenu.actions" :key="action.label" :class="{ destructive: action.label === '移出圈子' || action.label === '转让圈主' }" @click="runMemberAction(i)">{{ action.label }}</button>
        <button class="cancel-action" @click="memberMenu = null">取消</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import CircleCodeBar from '@/components/circle/CircleCodeBar.vue'
import CircleSky from '@/components/circle/CircleSky.vue'
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import CirclePeopleHeader from '@/components/circle/CirclePeopleHeader.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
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
const memberPreview = ref<import('@/api/circles').CircleMemberBrief[]>([])
const avatarFailed = ref(false)
const joinedLabel = ref('')
const learning = ref<import('@/api/circles').CircleHomeResult['learning_stats']>(null)
const stats = ref<CircleShellStats | null>(null)
const manage = ref<CircleManageResult | null>(null)
const announcementTitle = ref('')
const notifyMembers = ref(true)
function onNotifyChange(event: Event | { detail: { value: boolean } }) {
  if ('detail' in event) notifyMembers.value = event.detail.value
}
const bodyLimit = computed(() => 500 - (announcementTitle.value.trim() ? announcementTitle.value.trim().length + 1 : 0))
const announcementDraft = ref('')
const savingAnnouncement = ref(false)
const memberWorking = ref(false)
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

const targetSection = ref('')
const ownerView = computed(() => !!manage.value && !targetSection.value && !customActive.value)
function showOwnerMenu() {
  const items = [
    { label: '圈子消息', open: openCircleMessages },
    { label: '切换圈子', open: switchCircle },
    { label: '切换校园版', open: backToCampus },
    circleStore.isOwner ? { label: '圈子设置', open: openSettings } : { label: '退出圈子', open: leaveCircle },
  ]
  uni.showActionSheet({
    itemList: items.map(item => item.label),
    success: ({ tapIndex }) => items[tapIndex]?.open(),
  })
}

const recentOnly = ref(false)
onLoad(query => {
  recentOnly.value = query?.recent === '1'
  if (query?.section === 'publish' || query?.section === 'members') targetSection.value = query.section
  if (targetSection.value) uni.setNavigationBarTitle({ title: targetSection.value === 'members' ? '成员管理' : '发布公告' })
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
    const home = await getCircleHome(circle.id, auth.accessToken || null, !targetSection.value)
    learning.value = home.learning_stats
    memberPreview.value = home.member_preview ?? []
    const joined = Date.parse((home.my_membership?.joined_at ?? '').replace(' ', 'T'))
    joinedLabel.value = Number.isFinite(joined) ? '加入圈子 ' + Math.max(0, Math.floor((Date.now() - joined) / 86400000)) + ' 天' : ''
    circleStore.updateRole(home.my_role ?? circle.role)
    stats.value = home.stats ?? null
    const saved = home.circle.announcement ?? ''
    const split = saved.indexOf('\n')
    announcementTitle.value = split > 0 && split <= 30 ? saved.slice(0, split) : ''
    announcementDraft.value = announcementTitle.value ? saved.slice(split + 1) : saved
    if (circleStore.isManager) {
      manage.value = await getCircleManage(circle.id, { member_page: 1, recent_only: recentOnly.value ? '1' : undefined }, auth.accessToken || null)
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

const personalLinks = [
  { path: 'posts', icon: '/static/circle-ui/02/q_chat.png', name: '我的动态', hint: '发布 · 评论 · 点赞' },
  { path: 'tasks', icon: '/static/circle-ui/02/q_task.png', name: '我的任务', hint: '待办 · 进行中 · 已完成' },
  { path: 'courses', icon: '/static/circle-ui/02/q_book.png', name: '我的课程', hint: '已学 · 收藏 · 进度' },
]
function openPersonalLink(path: string) {
  uni.navigateTo({ url: '/pages-circle/' + path + '/index' })
}
function explainLearning() {
  uni.showModal({ title: '学习记录', content: '打卡按本圈日期去重。时长按本圈可见课程的课时播放位置合计，包含其他入口的学习进度。完成率为本圈已审核通过的任务占未取消领取记录的比例。', showCancel: false })
}
function openDirectory() { uni.navigateTo({ url: '/pages-circle/members/index' }) }
function backToMine() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-circle/mine/index' })
}
function jumpTo(section: string) {
  uni.navigateTo({ url: '/pages-circle/mine/index?section=' + section })
}
function openPoster() {
  if (!manage.value?.code.join_code) {
    uni.showToast({ title: '请先配置入圈口令', icon: 'none' })
    return
  }
  uni.navigateTo({ url: '/pages-circle/invite/index' })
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
    await updateCircleAnnouncement(auth.accessToken, circle.id, [announcementTitle.value.trim(), announcementDraft.value.trim()].filter(Boolean).join('\n') || null, notifyMembers.value)
    backToMine()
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

const memberMenu = ref<{ nickname: string; actions: Array<{ label: string; run: () => void }> } | null>(null)
function runMemberAction(index: number) {
  const action = memberMenu.value?.actions[index]
  memberMenu.value = null
  action?.run()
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
    actions.unshift({ label: '解除禁言', run: () => void muteMember(member, { unmute: true }) })
  } else {
    actions.unshift({ label: '设置禁言时长', run: () => {
      memberMenu.value = {
        nickname: member.nickname,
        actions: [1, 7, 30].map(days => ({
          label: '禁言 ' + days + ' 天',
          run: () => void muteMember(member, { hours: days * 24 }),
        })),
      }
    } })
  }
  if (circleStore.isOwner) actions.push({ label: '转让圈主', run: () => confirmTransferOwner(member) })
  actions.push({ label: '移出圈子', run: () => confirmRemoveMember(member) })
  memberMenu.value = { nickname: member.nickname, actions }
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
      recent_only: recentOnly.value ? '1' : undefined, member_keyword: memberKeyword.value.trim() || undefined,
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
      { recent_only: recentOnly.value ? '1' : undefined, member_keyword: memberKeyword.value.trim() || undefined, member_muted: memberMutedOnly.value ? '1' : undefined, member_page: nextPage },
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
@import "./owner.css";
@import "../management.css";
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
.mine-nav,.tools { display:flex; align-items:center; justify-content:space-between }
.nav-pill { background:#ffffffea; color:#17366b; font-size:23rpx; font-weight:700; border-radius:42rpx; padding:10rpx 22rpx }
.tools { margin:24rpx 0; gap:8rpx }
.tools view { flex:1; font-size:22rpx; text-align:center; font-weight:600 }
.tools image { display:block; width:78rpx; height:72rpx; margin:0 auto 10rpx }
.circle-admin .profile { background:#fff; box-shadow:var(--tm-theme-shadow); color:#0d1b3e; border-radius:28rpx }
.profile .profile-meta,.profile .profile-stat-label { color:#627492; font-size:22rpx }
.profile .profile-stats { border-color:#e4ebfb }
.profile .profile-avatar,.profile .profile-badge { color:#145eff; background:#e7efff }
.profile .profile-stat-value { color:#0d1b3e }
.workbench .code-card,.workbench .announce-card { background:#f3f7ff; border-color:#dfebff }
.workbench .btn-solid,.workbench .code-btn { background:#145eff; color:#fff; border-radius:36rpx }
.workbench .member-avatar { background:#e7efff; color:#1859d8 }
.member-mask { position:fixed; inset:0; z-index:1200; display:flex; align-items:flex-end; background:rgba(7,18,45,.52) }
.member-sheet { background:white; border-radius:40rpx 40rpx 0 0; width:100%; padding:36rpx 30rpx calc(20rpx + env(safe-area-inset-bottom)); max-height:85vh; overflow:auto; box-sizing:border-box; text-align:center }
.sheet-avatar { width:88rpx; line-height:88rpx; border-radius:50%; margin:auto; background:#dae8ff; color:#145eff; font-size:35rpx }
.sheet-name { margin:14rpx 0 22rpx; font-size:30rpx; font-weight:700 }
.member-sheet button { margin-top:12rpx; background:#f1f6ff; color:#155aec; border-radius:42rpx; font-size:26rpx; line-height:78rpx }
.member-sheet .destructive { background:#fff1ef; color:#cc3939 }
.member-sheet .cancel-action { background:#f3f4f8; color:#3d4a64 }
.field-title {display:block;font-size:26rpx;font-weight:700;margin:22rpx 0 12rpx}
.notice-title,.notify-row {padding:18rpx 20rpx;border-radius:18rpx;background:#f5f8ff;font-size:26rpx;border:1rpx solid #dbe6fa}
.notify-row {display:flex;align-items:center;justify-content:space-between;margin:20rpx 0}
.circle-admin .profile {background:white;color:#102044;border-radius:30rpx;box-shadow:0 10rpx 30rpx #16418b0d}
.circle-admin .profile-name,.circle-admin .profile-stat-value {color:#102044}
.circle-admin .profile-meta,.circle-admin .profile-stat-label {color:#53678a}
.circle-admin .profile-badge,.circle-admin .profile-avatar {color:#1059ed;background:#e6efff}
.personal-links {display:flex;margin:20rpx 0;padding:26rpx 0;border-radius:26rpx;background:white}
.personal-links view {flex:1;text-align:center;font-size:27rpx;font-weight:700;color:#102044}

.invite-banner { display:flex;gap:14rpx;align-items:center;padding:18rpx;margin-top:16rpx;background:linear-gradient(110deg,#f4f8ff,#deebff);border-radius:24rpx;font-size:27rpx;font-weight:750 }
.invite-banner image { width:90rpx;height:90rpx }
.invite-banner view { flex:1 }
.invite-banner view text { display:block;color:#617293;font-size:21rpx;margin-top:6rpx;font-weight:400 }
.invite-banner > text { color:white;background:#095aff;border-radius:32rpx;padding:12rpx 20rpx;font-size:23rpx }
.workbench #publish { background:white;border:0;margin:0;padding:0 }
#publish .announce-input { min-height:340rpx;background:#f8faff;border:1rpx solid #dbe6fa }
#publish .btn-solid { width:100%;flex:1;font-size:28rpx;height:78rpx;line-height:78rpx }
.workbench #members { margin-top:0 }
.workbench .member-action { color:#095aff;border:1rpx solid #82adff;background:white;border-radius:36rpx }
.member-mask .member-sheet button:not(.cancel-action) { background:white;border:2rpx solid currentColor;line-height:66rpx }
.member-mask .member-sheet .destructive {color:#df3346}
.member-mask .member-sheet {max-height:85vh;overflow:auto}
.study-row {display:flex;align-items:center;padding:24rpx 0 8rpx;margin-top:20rpx;border-top:1rpx solid #e6edfa;text-align:center;font-size:26rpx;font-weight:750}
.study-row view {flex:1}
.study-row text {display:block;color:#586984;font-size:20rpx;font-weight:450;margin-top:8rpx}
.circle-admin .profile-deco {display:none}
.workbench .member-item {gap:12rpx;padding:18rpx 0}
.workbench .member-avatar {width:70rpx;height:70rpx;line-height:70rpx;border-radius:50%;flex:none}
.workbench .member-name {font-size:26rpx;font-weight:750}
.workbench .member-meta {font-size:20rpx;line-height:1.45;white-space:normal}
.workbench .member-action {font-size:21rpx;min-width:110rpx;padding:0 10rpx;flex:none}
.workbench .member-toolbar {background:#f4f7ff;border-radius:40rpx}
.member-mask .sheet-avatar {border-radius:50%;width:106rpx;height:106rpx;line-height:106rpx;font-size:44rpx}
.member-mask .member-sheet {border-radius:42rpx 42rpx 0 0;padding:40rpx 52rpx calc(34rpx + env(safe-area-inset-bottom))}

.circle-admin .profile .profile-badge {font-weight:700}
.workbench .member-copy {min-width:0}
.workbench .member-name-row {flex-wrap:wrap}
.workbench .member-item .member-role.member {display:none}
.workbench .member-name,.workbench .member-meta {overflow-wrap:anywhere}
.workbench .member-action {min-width:104rpx;line-height:50rpx;height:52rpx}
.workbench .code-value {overflow-wrap:anywhere;white-space:normal}
.member-mask .member-sheet {box-sizing:border-box}
.circle-admin .study-row view {min-width:0;overflow-wrap:anywhere}
.circle-admin .profile {padding:20rpx 26rpx 24rpx}
.profile-row .profile-avatar {width:124rpx;height:124rpx;overflow:hidden;background:url('/static/circle-ui/11/art-3.png') 8.68% 38.43% / 588.51% 1177.01% no-repeat}
.profile-avatar image {width:100%;height:100%}
.identity {display:flex;align-items:center;gap:14rpx}
.identity .profile-name {font-size:36rpx}
.identity .profile-badge {font-size:21rpx;height:36rpx;padding:0 12rpx;border-radius:12rpx}
.profile-copy .profile-meta {margin-top:9rpx;font-size:25rpx;color:#40506b}
.switch-entry {font-size:24rpx;color:#52637c;flex:none;padding:14rpx 0}
.profile .study-row {padding:20rpx 0 0;margin-top:14rpx;font-size:31rpx;color:#10182e}
.profile .study-row > view + view {border-left:2rpx solid #dce4ef}
.profile .study-row .unit {display:inline;font-size:20rpx;color:inherit;margin-left:3rpx}
.profile .study-row .record-title {font-size:24rpx}
.profile .study-row .study-arrow {font-size:42rpx;color:#263449;margin:0}
.bars {display:flex;justify-content:center;gap:6rpx;align-items:flex-end;margin-bottom:6rpx}
.bars view {max-width:12rpx;border-radius:5rpx;height:24rpx;background:linear-gradient(135deg,#d5c0ff,#7550ee)}
.bars view:nth-child(2) {height:34rpx}
.bars view:last-child {height:46rpx}
.personal-links > view + view {border-left:1rpx solid #e3eaf7}
.personal-links > view {font-size:30rpx}
.shortcut-sub {display:block;font-size:20rpx;font-weight:450;line-height:1.5;margin-top:10rpx;color:#384a69}
.circle-admin .links .link-row {min-height:91rpx;color:#10182e;background:white}
.circle-admin .links .link-label {font-size:28rpx;font-weight:700;color:#10182e}
.shortcut-art {display:block;width:94rpx;height:84rpx;margin:0 auto 12rpx}
.link-art {width:44rpx;flex:none;height:44rpx}
.leave-art {width:60rpx;height:60rpx;background-size:1280% 2560%;background-position-x:8.47%}
.leave-art {background-image:url('/static/circle-ui/11/art-3.png');background-repeat:no-repeat;background-position-y:83.13%}
.circle-admin .mine-nav {padding-top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px))}
.circle-admin .study-row .record-title {font-size:25rpx}
.circle-admin .personal-links > view {min-width:0}
.circle-admin .link-row .link-chev {font-size:38rpx;color:#39465d}
.member-avatar,.sheet-avatar {flex:none;overflow:hidden;border-radius:50%}
.admin-roster {display:flex;align-items:center;margin-top:16rpx;font-size:23rpx;color:#102043}
.mini-face {width:52rpx;height:52rpx;border-radius:50%;border:2rpx solid white}
.mini-face + .mini-face {margin-left:-12rpx}
.admin-roster text {margin-left:14rpx}
.circle-admin .hero-title {font-weight:850;margin:10rpx 0}
.circle-admin .workbench-title,.circle-admin .members-title,.circle-admin .announce-title {font-size:34rpx;font-weight:800}
.workbench .tools {background:#f4f7ff;border-radius:22rpx;padding:16rpx 0}
.workbench .tools image {width:86rpx;height:76rpx}
.workbench .invite-banner image {width:110rpx;height:98rpx}
.workbench .member-avatar,.member-mask .sheet-avatar {padding:0;box-sizing:border-box}
.people-art {width:90rpx;height:90rpx;background:url('/static/circle-ui/11/art-2.png') 6.71% 37.82% / 640% 1280% no-repeat;mix-blend-mode:multiply}
.workbench .tools .people-art {width:76rpx;height:76rpx;margin:0 auto 10rpx;flex:none}
.overview-title .people-art {width:50rpx;height:50rpx}
.mine-page.circle-admin {padding-top:0}
.circle-theme.circle-admin.mine-page:not(.managing) {padding-left:12rpx;padding-right:12rpx}
.mine-page.managing .mine-nav {padding:max(calc(24rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px)) 12rpx 0}
.mine-page.managing .hero {padding:30rpx 16rpx 12rpx}
.mine-page.managing .workbench {padding:26rpx 24rpx;margin-top:22rpx}
.mine-page .member-mask .member-sheet {padding:38rpx 46rpx calc(36rpx + env(safe-area-inset-bottom))}
.mine-page .member-mask .member-sheet button {margin-top:16rpx}
.mine-page .profile {padding:24rpx 28rpx}
.mine-page .study-row {padding:25rpx 0 8rpx;margin-top:20rpx}
.mine-page .personal-links {margin:22rpx 0;padding:30rpx 0}
.mine-page .links {margin-top:22rpx}
.mine-page .links .link-row {box-sizing:border-box;min-height:100rpx;padding:20rpx 28rpx}
.mine-page .workbench {margin-top:22rpx}

.mine-page.managing .members-head {position:relative;margin:6rpx 0 12rpx}
.manage-art {position:absolute;right:0;top:-12rpx;width:166rpx;height:135rpx;mask-image:radial-gradient(ellipse 62% 60%,black 69%,transparent 100%);background:url('/static/circle-ui/09/art-2.png') 91% 31.5% / 441.4% 1113% no-repeat}
.manage-subtitle {font-size:23rpx;color:#475979;max-width:72%;margin-bottom:34rpx}
.mine-page .member-filter-row {align-items:center;flex-wrap:wrap;gap:10rpx}
.mine-page .member-filter-row .batch-toggle {order:3;margin-left:auto;font-size:22rpx}
.mine-page .filter-chip {font-size:23rpx;padding:0 18rpx}
.mine-page .filter-chip.active {background:#095aff;color:white;border-color:#095aff}
.mine-page .workbench .member-item:not(.selecting) {background:#f8faff;border-radius:22rpx;padding:12rpx 14rpx;border:1rpx solid #edf1fa}
.mine-page .workbench .member-name {font-size:28rpx}
.mine-page .workbench .member-meta {font-size:22rpx}
.mine-page .profile {padding:30rpx 28rpx}
.mine-page .personal-links {padding:36rpx 0}

</style>
