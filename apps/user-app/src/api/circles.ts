import { apiRequest } from '@/api/http'
import type { DecorationPageConfig } from '@/api/decoration'
import { buildQueryString } from '@/utils/query'

export type CircleRole = 'owner' | 'admin' | 'member'

export type CircleAccessMode = 'campus' | 'code' | 'review'

export interface Circle {
  application_status?: 'pending' | 'approved' | 'rejected' | 'cancelled' | null
  id: string
  campus_id: number | null
  access_mode: CircleAccessMode
  name: string
  description: string | null
  cover_url: string | null
  category: string
  member_count: number
  post_count?: number
  joined_by_me: boolean
  can_post?: boolean
  joinable_by_code?: boolean
  created_at: string | null
  members?: Array<{ user_id: string | null; nickname: string; role: CircleRole }>
  my_role?: CircleRole | null
}

/** 口令预览：在 Circle 基础上补充口令可用性与登录态提示 */
export interface CircleCodePreview extends Circle {
  is_code_entry: boolean
  remaining_uses: number | null
  code_expires_at: string | null
  requires_login: boolean
}

export interface CircleListResult {
  items: Circle[]
  pagination: { page: number; page_size: number; total: number; has_more: boolean }
}

export function listCircles(
  params: { keyword?: string; category?: string; scope?: 'joined'; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<CircleListResult>({ path: `/circles${query ? `?${query}` : ''}`, accessToken })
}

export function getCircle(id: string, accessToken?: string | null) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}`, accessToken })
}

export function listCircleMembers(
  id: string,
  params: { keyword?: string; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: Array<{ user_id: string | null; nickname: string; role: CircleRole; joined_at: string | null }>; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/members${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function joinCircle(token: string, id: string) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}/join`, method: 'POST', accessToken: token, data: {} })
}

export function leaveCircle(token: string, id: string) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}/join`, method: 'DELETE', accessToken: token })
}

/** 口令验证：未登录也可预览圈子介绍 */
export function previewCircleByCode(code: string, accessToken?: string | null) {
  return apiRequest<CircleCodePreview>({ path: `/circles/by-code/${encodeURIComponent(code)}`, accessToken })
}

/** 凭口令加入圈子（不校验校区） */
export function joinCircleByCode(token: string, code: string) {
  return apiRequest<Circle & { my_role: CircleRole }>({
    path: '/circles/join-by-code',
    method: 'POST',
    accessToken: token,
    data: { code },
  })
}

export interface CircleShellInfo {
  id: string
  name: string
  description: string | null
  announcement: string | null
  announcement_updated_at: string | null
  cover_url: string | null
  category: string
  access_mode: CircleAccessMode
  member_count: number
  post_count: number
  joinable_by_code: boolean
}

export interface CircleMemberBrief {
  avatar_url?: string | null
  user_id: string | null
  nickname: string
  role: CircleRole
}

export interface CircleShellStats {
  member_count: number
  post_count: number
  task_count: number
  course_count: number
}

export interface CirclePostItem {
  id: string
  title: string
  content: string
  author: { id: string | null; nickname: string }
  category_code?: string | null
  like_count: number
  liked_by_me: boolean
  comment_count: number
  is_pinned: boolean
  is_featured: boolean
  published_at: string | null
}

/** 圈内动态筛选：全部 / 精华 / 问答 / 经验 / 资料 */
export type CirclePostFilter = 'all' | 'featured' | 'question' | 'experience' | 'guide'

/** 任务大厅的任务结构由后台任务内容动态决定，这里只约束通用字段 */
export interface CircleTaskItem {
  my_claim_id?: string | null
  can_claim?: boolean
  id: string
  title?: string
  category?: string
  task_type?: string
  rewards?: Array<{ type: string; points?: number; amount_cents?: number }>
  published_at?: string | null
  [key: string]: unknown
}

export interface CircleCourseItem {
  id: string
  title: string
  subtitle: string | null
  summary: string | null
  cover: string | null
  type: string
  sale_type: string
  price_cents: number
  points_price: number
  student_count: number
  lesson_count: number
  rating: number
  tutor: { id: string | null; name: string | null } | null
  enrollment: CircleCourseEnrollment | null
}

export interface CircleCourseEnrollment {
  id: string
  status: string
  progress: number
}

export interface CircleCourseLesson {
  id: number
  type: string
  title: string
  duration_seconds: number
  is_trial: boolean
}

export interface CircleCourseChapter {
  id: number
  title: string
  lessons: CircleCourseLesson[]
}

export interface CircleCourseDetail extends CircleCourseItem {
  intro: string | null
  chapters: CircleCourseChapter[]
}

export interface CircleHomeResult {
  learning_stats?: { checkin_days: number; study_seconds: number; completion_rate: number | null } | null
  circle: CircleShellInfo
  is_member: boolean
  locked: boolean
  my_role: CircleRole | null
  can_manage?: boolean
  announcement_unread?: boolean
  my_membership?: {
    role: CircleRole
    joined_via: string
    joined_at: string | null
    /** 禁言到期时间；为空表示未被禁言或已自动解除 */
    muted_until?: string | null
    mute_reason?: string | null
  }
  member_preview?: CircleMemberBrief[]
  stats?: CircleShellStats
  recent_posts?: CirclePostItem[]
  recent_tasks?: CircleTaskItem[]
}

export interface CircleManageMember {
  user_id: string | null
  nickname: string
  role: CircleRole
  joined_via: string
  joined_at: string | null
  last_active_at: string | null
  muted_until: string | null
  mute_reason: string | null
}

export interface CircleManageResult {
  overview?: { recent_count: number; recent: Array<{ user_id: string | null; nickname: string }>; announcement_count: number; latest: string | null } | null
  circle: CircleShellInfo
  my_role: CircleRole
  stats: {
    member_count: number
    new_members_7d: number
    post_count: number
    task_count: number
    course_count: number
  }
  code: {
    enabled: boolean
    join_code: string | null
    expires_at: string | null
    max_uses: number | null
    used_count: number
    remaining_uses: number | null
  }
  members: CircleManageMember[]
  member_pagination: { page: number; page_size: number; total: number; has_more: boolean }
}

export function getCircleHome(id: string, accessToken?: string | null, learningStats = false) {
  return apiRequest<CircleHomeResult>({ path: `/circles/${encodeURIComponent(id)}/home${learningStats ? '?learning_stats=1' : ''}`, accessToken })
}

export function listCirclePosts(
  id: string,
  params: { keyword?: string; filter?: CirclePostFilter; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: CirclePostItem[]; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/posts${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function listCircleTasks(
  id: string,
  params: { page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: CircleTaskItem[]; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/tasks${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function listCircleCourses(
  id: string,
  params: { status?: 'all' | 'learning' | 'completed'; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: CircleCourseItem[]; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/courses${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function getCircleCourse(id: string, courseId: string, accessToken?: string | null) {
  return apiRequest<{ course: CircleCourseDetail; enrollment: CircleCourseEnrollment | null }>({
    path: `/circles/${encodeURIComponent(id)}/courses/${encodeURIComponent(courseId)}`,
    accessToken,
  })
}

export interface CircleMaterialItem {
  id: string
  title: string
  description: string | null
  category: { id: string; name: string } | null
  netdisk_type: string
  netdisk_label: string
  file_type: string | null
  uploader_name: string
  view_count: number
  fetch_count: number
  is_circle_material: boolean
  created_at: string | null
}

export interface CircleMaterialDetail {
  id: string
  title: string
  description: string | null
  category: { id: string; name: string } | null
  netdisk_type: string
  netdisk_label: string
  file_type: string | null
  uploader: { id: string | null; name: string }
  view_count: number
  fetch_count: number
  created_at: string | null
  is_circle_material: boolean
}

export function listCircleMaterials(
  id: string,
  params: { keyword?: string; category_id?: string; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: CircleMaterialItem[]; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/materials${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function getCircleMaterial(id: string, materialId: string, accessToken?: string | null) {
  return apiRequest<{ material: CircleMaterialDetail; already_fetched: boolean }>({
    path: `/circles/${encodeURIComponent(id)}/materials/${encodeURIComponent(materialId)}`,
    accessToken,
  })
}

export function getJoinRequests(accessToken: string, id: string) {
  return apiRequest<{ items: Array<{ id: number; nickname: string; created_at: string }> }>({
    path: `/circles/${encodeURIComponent(id)}/applications`, accessToken,
  })
}

export function reviewJoin(accessToken: string, id: string, requestId: number, decision: 'approved' | 'rejected', reason: string) {
  return apiRequest({ path: `/circles/${encodeURIComponent(id)}/applications/${requestId}`, method: 'POST', accessToken, data: { decision, reason } })
}

export interface CircleSettingsPayload {
  access_mode?: CircleAccessMode
  name?: string
  description?: string | null
  category?: string | null
  cover_url?: string | null
  cover_file_id?: string | null
  join_code?: string | null
  code_expires_at?: string | null
  code_max_uses?: number | null
}

export interface CircleSettingsResult {
  circle: {
    id: string
    name: string
    description: string | null
    cover_url: string | null
    category: string
    join_code: string | null
    code_expires_at: string | null
    code_max_uses: number | null
    code_used_count: number
    remaining_uses: number | null
  }
}

/** 圈主维护圈子名称、简介、封面与入圈口令 */
export function updateCircleSettings(token: string, circleId: string, payload: CircleSettingsPayload) {
  return apiRequest<CircleSettingsResult>({
    path: `/circles/${encodeURIComponent(circleId)}/settings`,
    method: 'PUT',
    accessToken: token,
    data: { ...payload },
  })
}

export interface CircleAnnouncementItem {
  id: string | null
  content: string
  publisher: { id: string | null; nickname: string } | null
  created_at: string | null
}

export function listCircleAnnouncements(
  id: string,
  params: { page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{
    items: CircleAnnouncementItem[]
    pagination: { page: number; page_size: number; total: number; has_more: boolean }
    unread: boolean
  }>({
    path: `/circles/${encodeURIComponent(id)}/announcements${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function markCircleAnnouncementsRead(token: string, id: string) {
  return apiRequest<{ unread: boolean; read_at: string | null }>({
    path: `/circles/${encodeURIComponent(id)}/announcements/read`,
    method: 'POST',
    accessToken: token,
    data: {},
  })
}

export function updateCircleAnnouncement(token: string, circleId: string, announcement: string | null, notify = true) {
  return apiRequest<{ announcement: string | null }>({
    path: `/circles/${encodeURIComponent(circleId)}/announcement`,
    method: 'PUT',
    accessToken: token,
    data: { announcement, notify },
  })
}

export function updateCircleMemberRole(token: string, circleId: string, userId: string, role: CircleRole) {
  return apiRequest<{ user_id: string; role: CircleRole }>({
    path: `/circles/${encodeURIComponent(circleId)}/members/${encodeURIComponent(userId)}/role`,
    method: 'PUT',
    accessToken: token,
    data: { role },
  })
}

export function removeCircleMember(token: string, circleId: string, userId: string) {
  return apiRequest<{ user_id: string; removed: boolean }>({
    path: `/circles/${encodeURIComponent(circleId)}/members/${encodeURIComponent(userId)}`,
    method: 'DELETE',
    accessToken: token,
  })
}

/** 禁言 / 解除禁言：hours 与 mutedUntil 二选一，unmute 为 true 表示解禁 */
export function muteCircleMember(
  token: string,
  circleId: string,
  userId: string,
  payload: { hours?: number; muted_until?: string; unmute?: boolean; reason?: string | null },
) {
  return apiRequest<{ user_id: string; muted_until: string | null; mute_reason: string | null; is_muted: boolean }>({
    path: `/circles/${encodeURIComponent(circleId)}/members/${encodeURIComponent(userId)}/mute`,
    method: 'PUT',
    accessToken: token,
    data: { ...payload },
  })
}

export function batchRemoveCircleMembers(token: string, circleId: string, userIds: string[]) {
  return apiRequest<{ removed_count: number; user_ids: string[] }>({
    path: `/circles/${encodeURIComponent(circleId)}/members/batch-remove`,
    method: 'POST',
    accessToken: token,
    data: { user_ids: userIds },
  })
}

export interface CircleAnnouncementReadResult {
  total: number
  read_count: number
  unread_count: number
  items: Array<{ user_id: string | null; nickname: string; last_active_at: string | null }>
  pagination: { page: number; page_size: number; total: number; has_more: boolean }
}

/** 公告已读明细：仅圈主与管理员可查看未读成员 */
export function getCircleAnnouncementReads(
  token: string,
  circleId: string,
  params: { status?: 'read' | 'unread'; page?: number; page_size?: number } = {},
) {
  const query = buildQueryString(params)
  return apiRequest<CircleAnnouncementReadResult>({
    path: `/circles/${encodeURIComponent(circleId)}/announcement-reads${query ? `?${query}` : ''}`,
    accessToken: token,
  })
}

export function remindCircleAnnouncement(token: string, circleId: string) {
  return apiRequest<{ notified_count: number }>({
    path: `/circles/${encodeURIComponent(circleId)}/announcements/remind`,
    method: 'POST',
    accessToken: token,
    data: {},
  })
}

export function getCircleManage(
  id: string,
  params: { recent_only?: '1'; overview?: '1'; member_keyword?: string; member_role?: CircleRole; member_muted?: '0' | '1'; member_page?: number; member_page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<CircleManageResult>({
    path: `/circles/${encodeURIComponent(id)}/manage${query ? `?${query}` : ''}`,
    accessToken,
  })
}

/** 圈子 DIY 装修页面键，与圈子壳一级页一致 */
export type CirclePageKey = 'home' | 'posts' | 'tasks' | 'courses' | 'mine'

export interface CircleDecorationResult {
  circle_id: string
  pages: Partial<Record<CirclePageKey, DecorationPageConfig>>
}

export function getCircleDecoration(id: string, accessToken?: string | null) {
  return apiRequest<CircleDecorationResult>({
    path: `/circles/${encodeURIComponent(id)}/decoration`,
    accessToken,
  })
}

/** 圈内点赞/取消点赞，liked 传入当前状态，取反调用 */export function likeCirclePost(token: string, circleId: string, postId: string, liked: boolean) {
  return apiRequest<{ post_id: string; like_count: number; liked_by_me: boolean }>({
    path: `/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/like`,
    method: liked ? 'DELETE' : 'POST',
    accessToken: token,
    data: {},
  })
}

export interface CircleCommentItem {
  id: string
  content: string
  author: { id: string | null; nickname: string }
  parent_comment_id: string | null
  created_at: string | null
}

export function listCirclePostComments(
  circleId: string,
  postId: string,
  params: { page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{ items: CircleCommentItem[]; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/comments${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function createCirclePostComment(
  token: string,
  circleId: string,
  postId: string,
  content: string,
  parentCommentId?: string | null,
) {
  return apiRequest<CircleCommentItem & { status: string }>({
    path: `/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/comments`,
    method: 'POST',
    accessToken: token,
    headers: { 'Idempotency-Key': `circle-comment-${Date.now()}-${Math.random().toString(36).slice(2)}` },
    data: { content, parent_comment_id: parentCommentId ?? null },
  })
}

export interface CircleMyPostItem {
  id: string
  title: string
  status: 'pending_review' | 'rejected' | string
  review_note: string | null
  review_reason_code: string | null
  created_at: string | null
}

export function getMyCirclePosts(id: string, accessToken?: string | null) {
  return apiRequest<{ items: CircleMyPostItem[]; count: number }>({
    path: `/circles/${encodeURIComponent(id)}/my-posts`,
    accessToken,
  })
}

export interface CircleNotificationSummary {
  unread_count: number
  latest: Array<{
    id: string
    title: string
    body: string
    read_at: string | null
    created_at: string | null
  }>
}

export function getCircleNotificationSummary(id: string, accessToken?: string | null) {
  return apiRequest<CircleNotificationSummary>({
    path: `/circles/${encodeURIComponent(id)}/notification-summary`,
    accessToken,
  })
}

export interface CirclePostHighlight {
  id: string
  is_pinned: boolean
  is_featured: boolean
  circle_pinned_at: string | null
  circle_pinned_until: string | null
  circle_featured_at: string | null
  circle_featured_until: string | null
  circle_pin_order: number
}

export interface CirclePostHighlightPayload {
  pinned?: boolean
  featured?: boolean
  pin_order?: number
  pinned_days?: number | null
  featured_days?: number | null
}

export function highlightCirclePost(
  token: string,
  circleId: string,
  postId: string,
  payload: CirclePostHighlightPayload,
) {
  return apiRequest<CirclePostHighlight>({
    path: `/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/highlight`,
    method: 'PUT',
    accessToken: token,
    data: { ...payload },
  })
}

export interface CircleCheckinRecord {
  id: string
  checkin_date: string
  content: string
  reward_points: number
  synced_post_id: string | null
  synced_post_status?: string | null
  created_at: string | null
}

export interface CircleCheckinStatus {
  today_checked: boolean
  streak_days: number
  total_days: number
  reward_points: number
  daily_reward_claimed: boolean
  content_min_length: number
  content_max_length: number
  max_images: number
  recent: CircleCheckinRecord[]
}

export interface CircleCheckinResult {
  id: string
  checkin_date: string
  content: string
  reward_points: number
  streak_days: number
  post_id: string | null
  post_status: string | null
}

/** 圈内打卡状态：今日是否已打、连续与累计天数、最近记录 */
export function getCircleCheckinStatus(id: string, accessToken?: string | null) {
  return apiRequest<CircleCheckinStatus>({
    path: `/circles/${encodeURIComponent(id)}/checkin`,
    accessToken,
  })
}

export function submitCircleCheckin(
  token: string,
  id: string,
  payload: { content: string; image_file_ids?: string[]; sync_to_circle?: boolean },
) {
  return apiRequest<CircleCheckinResult>({
    path: `/circles/${encodeURIComponent(id)}/checkin`,
    method: 'POST',
    accessToken: token,
    data: { ...payload },
  })
}

export function listCircleCheckins(
  id: string,
  params: { page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<{
    items: CircleCheckinRecord[]
    pagination: { page: number; page_size: number; total: number; has_more: boolean }
  }>({
    path: `/circles/${encodeURIComponent(id)}/checkins${query ? `?${query}` : ''}`,
    accessToken,
  })
}
