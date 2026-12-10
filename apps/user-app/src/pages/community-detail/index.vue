<template>
  <view class="page" :class="{ 'style-v2': styleVersion === 'v2' }">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_community" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view class="subnav">
      <button class="nav-back" aria-label="返回社区" @click="goCommunity">‹</button>
      <view class="nav-spacer" />
      <button v-if="post" class="nav-more" aria-label="更多操作" @click="report('post', post.id)">•••</button>
      <view v-else class="nav-more" />
    </view>
    <view v-if="loading" class="loading-shell">
      <view class="loading-hero tm-skeleton" />
      <view class="loading-line tm-skeleton" />
      <view class="loading-line short tm-skeleton" />
      <view class="loading-comments tm-skeleton" />
    </view>
    <view v-else-if="invalidId" class="state-card">
      <view class="state-icon">链</view>
      <text class="state-title">动态链接无效</text>
      <text class="state-copy">请从社区列表重新打开一条动态。</text>
      <button class="btn-main" @click="goCommunity">返回社区</button>
    </view>
    <view v-else-if="loadError" class="state-card error">
      <view class="state-icon">!</view>
      <text class="state-title">动态加载失败</text>
      <text class="state-copy">{{ loadError }}</text>
      <button class="btn-main" @click="loadPost">重新加载</button>
    </view>
    <view v-else-if="notFound" class="state-card">
      <view class="state-icon">空</view>
      <text class="state-title">这条动态不存在或已下线</text>
      <text class="state-copy">你可以回到社区，看看其他校园分享。</text>
      <button class="btn-main" @click="goCommunity">返回社区</button>
    </view>
    <template v-else-if="post">
      <view class="card post-card">
        <view class="publisher">
          <view class="avatar" @click="openUserProfile(post.author.id)">
            <image v-if="post.author.avatar_url" :src="post.author.avatar_url" mode="aspectFill" />
            <text v-else>{{ avatarText(post.author.nickname) }}</text>
          </view>
          <view class="pub-main" @click="openUserProfile(post.author.id)">
            <text class="pub-name">{{ post.author.nickname }}</text>
            <text class="pub-sub">校园伙伴 · {{ formatTime(post.published_at || post.created_at) }}</text>
          </view>
          <button class="btn-follow" @click="openSharePanel">分享</button>
        </view>
        <view class="post-body">
          <text class="post-topic"># {{ post.category_label }}</text>
          <text class="post-title">{{ post.title }}</text>
          <view class="post-content"><template v-for="(segment, index) in splitContentByUrl(post.content)" :key="`${segment.type}-${index}`"><text v-if="segment.type === 'url'" class="content-link" @click="openExternalLink(segment.value)">{{ segment.value }}</text><text v-else>{{ segment.value }}</text></template></view>
        </view>
        <view v-if="images.length" :class="['post-imgs', `count-${Math.min(images.length, 3)}`]">
          <image v-for="(item, index) in images" :key="item.file_id" :src="communityAttachmentUrl(item)" mode="aspectFill" @click="previewImages(index)" />
        </view>
        <video v-if="videoUrl" class="post-video" :src="videoUrl" controls />
        <view v-if="post.product?.id" :class="['goods-card', { disabled: !post.product.available }]" @click="openProduct(post.product)">
          <image v-if="post.product.cover_url" class="goods-cover" :src="goodsCoverUrl(post.product.cover_url)" mode="aspectFill" />
          <view v-else class="goods-cover goods-cover-placeholder"><text>🛍</text></view>
          <view class="goods-info">
            <text class="goods-label">好物推荐</text>
            <text class="goods-name">{{ post.product.name }}</text>
            <text class="goods-store">{{ post.product.store_name || '门店商品' }}</text>
            <view class="goods-bottom">
              <text class="goods-price">¥{{ formatYuan(post.product.price_amount) }}</text>
              <text v-if="post.product.available" class="goods-buy">去购买</text>
              <text v-else class="goods-buy goods-buy-disabled">已下架</text>
            </view>
          </view>
        </view>
        <view class="metrics">
          <text :class="['metric-like', { liked: post.liked_by_me }]" @click="toggleLike">{{ post.liked_by_me ? '♥' : '♡' }} {{ post.like_count }} 赞</text>
          <text :class="['metric-like', { liked: post.favorited_by_me }]" @click="toggleFavorite">{{ post.favorited_by_me ? '★' : '☆' }} {{ post.favorite_count }} 收藏</text>
          <view class="metric metric-comment">
            <view class="comment-bubble" />
            <text>{{ post.comment_count }} 评论</text>
          </view>
        </view>
      </view>

      <view class="card comments-card">
        <view class="sec-head"><text>全部评论</text><text class="sec-count">{{ comments.length }}</text></view>
        <view v-if="commentsLoading" class="cstate">评论加载中…</view>
        <view v-else-if="commentsError" class="cstate error"><text>{{ commentsError }}</text><text class="cstate-retry" @click="retryComments">重新加载</text></view>
        <view v-else-if="!comments.length" class="cstate">还没有评论，来坐第一排吧。</view>
        <view v-for="item in comments" v-else :key="item.id" :class="['cmt', { 'cmt-reply-row': item.parent_comment_id }]">
          <view class="cmt-av" @click="openUserProfile(item.author.id)">{{ avatarText(item.author.nickname) }}</view>
          <view class="cmt-main">
            <view class="cmt-nm">
              <text @click="openUserProfile(item.author.id)">{{ item.author.nickname }}<text v-if="item.parent_comment_id" class="cmt-reply-target"> 回复 @{{ parentCommentAuthor(item) }}</text></text>
              <text class="cmt-time">{{ formatTime(item.created_at) }}</text>
            </view>
            <text class="cmt-txt">{{ item.content }}</text>
            <view class="cmt-actions">
              <text v-if="!item.parent_comment_id" @click="openCommentComposer(item)">回复</text>
              <text v-if="auth.user?.id !== item.author.id" @click="report('comment', item.id)">举报</text>
              <text v-else class="cmt-del" @click="removeComment(item)">删除</text>
            </view>
          </view>
        </view>
      </view>

      <view class="cmt-bar">
        <view class="cmt-input" @click="openCommentComposer()">说点什么…</view>
        <view class="cmt-ic" :class="{ hot: post.liked_by_me }" @click="toggleLike"><text class="cmt-ic-ico">{{ post.liked_by_me ? '♥' : '♡' }}</text><text>{{ post.like_count }}</text></view>
        <view class="cmt-ic" @click="openSharePanel"><text class="cmt-ic-ico">↗</text><text>分享</text></view>
      </view>
    </template>

    <CommunityCommentComposer
      v-model="commentDraft"
      :visible="commentComposerVisible"
      :reply-to="commentReply?.author.nickname || ''"
      :submitting="commentSubmitting"
      :error="commentSubmitError"
      :min-length="publishingRules.comment.min_length"
      :max-length="publishingRules.comment.max_length"
      @close="closeCommentComposer"
      @submit="submitComment"
    />

    <view v-if="shareVisible" class="share-mask" @click.self="closeSharePanel">
      <view class="share-sheet">
        <view class="share-sheet-head"><view><text class="share-kicker">SHARE POST</text><text class="share-title">分享这条校园动态</text></view><button class="share-close" @click="closeSharePanel">×</button></view>
        <view class="share-options">
          <!-- #ifdef MP-WEIXIN -->
          <button class="share-option" open-type="share" @click="closeSharePanel"><text class="share-option-icon friend">友</text><text class="share-option-name">好友</text></button>
          <!-- #endif -->
          <!-- #ifndef MP-WEIXIN -->
          <button class="share-option" @click="shareToFriend"><text class="share-option-icon friend">友</text><text class="share-option-name">分享好友</text></button>
          <!-- #endif -->
          <button class="share-option" @click="shareToTimeline"><text class="share-option-icon timeline">圈</text><text class="share-option-name">朋友圈</text></button>
          <button class="share-option" @click="openPoster"><text class="share-option-icon poster">报</text><text class="share-option-name">生成海报</text></button>
          <button class="share-option" @click="copyCommunityLink"><text class="share-option-icon link">链</text><text class="share-option-name">复制链接</text></button>
        </view>
        <text class="share-tip">链接会直接打开这条动态，海报可保存后转发。</text>
      </view>
    </view>

    <view v-if="posterVisible" class="poster-mask" @click.self="closePoster">
      <view class="poster-sheet">
        <view class="poster-head"><view><text class="poster-kicker">POSTER</text><text class="poster-title">动态分享海报</text></view><button class="poster-close" @click="closePoster">×</button></view>
        <view class="poster-preview" :style="posterPreviewStyle">
          <canvas id="communityPosterCanvas" canvas-id="communityPosterCanvas" class="poster-canvas" :style="posterCanvasStyle" :width="posterWidth" :height="posterHeight" />
          <view v-if="!posterReady" class="poster-loading"><view class="poster-loading-dot" /><text>正在生成分享海报</text></view>
        </view>
        <text class="poster-tip">保存海报后可发送给好友或发布到朋友圈。</text>
        <view class="poster-actions"><button class="poster-copy" @click="copyCommunityLink">复制链接</button><button class="poster-save" :disabled="!posterReady" @click="savePoster">保存海报</button></view>
      </view>
    </view>
    </template>
  </view>
</template>
<script setup lang="ts">
import { formatDateTime as formatTime } from '@/utils/dateTime'
import { onLoad, onShareAppMessage, onShareTimeline } from '@dcloudio/uni-app'
import { enableWechatShare } from '@/platform/wechatJssdk'
import qrcode from 'qrcode-generator'
import { computed, nextTick, ref } from 'vue'
import CommunityCommentComposer from '@/components/CommunityCommentComposer.vue'
import { communityAttachmentUrl, createCommunityComment, createCommunityRequestKey, DEFAULT_COMMUNITY_PUBLISHING_RULES, deleteCommunityComment, favoriteCommunityPost, getCommunityPost, likeCommunityPost, listCommunityCategories, listCommunityComments, reportCommunityContent, unfavoriteCommunityPost, unlikeCommunityPost, type CommunityComment, type CommunityPost, type CommunityPublishingRules } from '@/api/community'
import { recordBrowseView } from '@/api/activity'
import { getCachedPosterTemplate, getPosterBackground, prefetchPosterTemplate, type PosterTemplate } from '@/api/poster'
import { loadPosterQr, prefetchPosterQr, type PosterQr } from '@/utils/posterQr'
import { applyPosterVars, buildPosterVars } from '@/utils/posterVars'
import { primeCommunitySubscription, requestCommunitySubscription } from '@/utils/wechatSubscription'
import { ApiError, apiUrl } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useCommunityStyle } from '@/composables/useCommunityStyle'
import { openExternalLink, safeHttpUrl, splitContentByUrl } from '@/utils/externalLink'
import { formatYuan } from '@/utils/communityPromotion'

const { styleVersion, ensureStyle } = useCommunityStyle()

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_community'))

const auth = useAuthStore()
const post = ref<CommunityPost | null>(null)
const comments = ref<CommunityComment[]>([])
const publishingRules = ref<CommunityPublishingRules>(DEFAULT_COMMUNITY_PUBLISHING_RULES)
const commentReply = ref<CommunityComment | null>(null)
const commentDraft = ref('')
const commentComposerVisible = ref(false)
const commentSubmitting = ref(false)
const commentSubmitError = ref('')
const commentRequestKey = ref('')
const loading = ref(true)
const commentsLoading = ref(false)
const commentsError = ref('')
const loadError = ref('')
const invalidId = ref(false)
const notFound = ref(false)
const shareVisible = ref(false)
const posterVisible = ref(false)
const posterReady = ref(false)
const posterWidth = ref(330)
const posterHeight = ref(520)
const posterTemplate = ref<PosterTemplate | null>(null)
const posterQr = ref<PosterQr>({ link: '' })
const postId = ref('')
const DEFAULT_POSTER_TEMPLATE: PosterTemplate = {
  public_id: 'default',
  code: 'community_post',
  name: '默认模板',
  canvas_width: 330,
  canvas_height: 520,
  background_type: 'gradient',
  background_value: { stops: ['#0e799d', '#19c6d1', '#76df63'], angle: 135 },
  banner_config: {
    label_text: 'TASK MALL · CAMPUS', label_color: '#10213a', label_bg: '#ffdb4d',
    title_text: '校园动态', title_color: '#ffffff',
  },
  body_config: { card_bg: 'rgba(255,255,255,.96)', category_color: '#60798d', content_color: '#173c58' },
  qrcode_config: {
    cta_text: '扫码查看动态详情', cta_color: '#173c58',
    helper_text: '分享给同学，一起发现校园', helper_color: '#173c58',
    brand_watermark: '任务商城 · 校园社区', brand_color: '#748895',
    footer_text: '任务商城 · 校园成长与奖励平台', footer_color: '#ffffff',
  },
}
const images = computed(() => (post.value?.attachments || []).filter((item) => item.type === 'image'))
const videoUrl = computed(() => {
  const attachment = (post.value?.attachments || []).find((item) => item.type === 'video')
  return (attachment ? communityAttachmentUrl(attachment) : '') || safeHttpUrl(post.value?.external_video_url)
})
const posterCanvasStyle = computed(() => `width:${posterWidth.value}px;height:${posterHeight.value}px`)
const posterPreviewStyle = computed(() => `width:${posterWidth.value}px;height:${posterHeight.value}px`)
const sharePath = computed(() => `/pages/community-detail/index?id=${encodeURIComponent(post.value?.id || postId.value)}`)

onLoad(async (query) => {
  void ensureStyle()
  await modules.ensureReady()
  if (!moduleEnabled.value) { loading.value = false; return }
  if (auth.accessToken) void primeCommunitySubscription(auth.accessToken, auth.user?.id)
  void loadPublishingRules()
  postId.value = typeof query?.id === 'string' ? query.id.trim() : ''
  invalidId.value = !postId.value
  if (invalidId.value) { loading.value = false; return }
  void loadPost()
  // #ifdef MP-WEIXIN
  uni.showShareMenu({ withShareTicket: true, menus: ['shareAppMessage', 'shareTimeline'] })
  // #endif
})

onShareAppMessage(() => ({ title: shareTitle(), path: sharePath.value }))
onShareTimeline(() => ({ title: shareTitle(), query: `id=${encodeURIComponent(post.value?.id || postId.value)}` }))

async function loadPublishingRules() {
  try {
    publishingRules.value = (await listCommunityCategories()).publishing_rules || DEFAULT_COMMUNITY_PUBLISHING_RULES
  } catch {
    publishingRules.value = DEFAULT_COMMUNITY_PUBLISHING_RULES
  }
}

async function loadPost() {
  if (!postId.value) return
  loading.value = true
  loadError.value = ''
  notFound.value = false
  post.value = null
  try {
    post.value = await getCommunityPost(postId.value, auth.accessToken || undefined)
    if (post.value) {
      prefetchPosterQr('community_post', post.value.id, shareLink())
      prefetchPosterTemplate('community_post', post.value.campus_id)
      if (auth.isAuthenticated) void recordBrowseView(auth.accessToken, 'post', post.value.id).catch(() => undefined)
    }
  } catch (error) {
    if (error instanceof ApiError && error.statusCode === 404) notFound.value = true
    else loadError.value = error instanceof Error ? error.message : '请检查网络后重试。'
    loading.value = false
    return
  }
  loading.value = false
  // 公众号内：配置 JSSDK 分享卡片；小程序端与浏览器端该调用会自动跳过。
  void enableWechatShare({ title: shareTitle(), link: shareLink(), imageUrl: images.value[0]?.url ?? undefined })
  await loadComments(postId.value)
}

async function loadComments(id: string) {
  commentsLoading.value = true
  commentsError.value = ''
  try { comments.value = (await listCommunityComments(id, auth.accessToken || undefined)).items }
  catch (error) { commentsError.value = error instanceof Error ? error.message : '评论加载失败，请稍后重试' }
  finally { commentsLoading.value = false }
}

function retryComments() { if (post.value) void loadComments(post.value.id) }
function parentCommentAuthor(comment: CommunityComment) { return comments.value.find(item => item.id === comment.parent_comment_id)?.author.nickname || '原评论' }
function ensureAuth() {
  if (auth.isAuthenticated) return true
  uni.showModal({ title: '登录后参与社区', content: '登录后可以点赞、评论和举报内容。', confirmText: '去登录', success: (result) => { if (result.confirm) navigateToLogin() } })
  return false
}
/** 本地登录态已失效：清理后重新引导登录，避免互动按钮反复失败。 */
function handleAuthExpired() {
  auth.clear()
  uni.showModal({ title: '登录状态已失效', content: '请重新登录后再参与互动。', confirmText: '去登录', success: (result) => { if (result.confirm) navigateToLogin() } })
}
function handleActionError(error: unknown) {
  if (error instanceof ApiError && error.statusCode === 401) { handleAuthExpired(); return }
  toast(error)
}
async function toggleLike() {
  if (!post.value || !ensureAuth() || !auth.accessToken) return
  try {
    const result = post.value.liked_by_me ? await unlikeCommunityPost(auth.accessToken, post.value.id) : await likeCommunityPost(auth.accessToken, post.value.id)
    post.value.liked_by_me = result.liked_by_me
    post.value.like_count = result.like_count
  } catch (error) { handleActionError(error) }
}
async function toggleFavorite() {
  if (!post.value || !ensureAuth() || !auth.accessToken) return
  try {
    const result = post.value.favorited_by_me
      ? await unfavoriteCommunityPost(auth.accessToken, post.value.id)
      : await favoriteCommunityPost(auth.accessToken, post.value.id)
    post.value.favorited_by_me = result.favorited_by_me
    post.value.favorite_count = result.favorite_count
    uni.showToast({ title: result.favorited_by_me ? '已收藏' : '已取消收藏', icon: 'none' })
  } catch (error) { handleActionError(error) }
}
function openCommentComposer(parent?: CommunityComment) {
  if (!post.value || !ensureAuth() || !auth.accessToken) return
  const sameTarget = commentReply.value?.id === parent?.id
  if (!sameTarget) {
    commentDraft.value = ''
    commentRequestKey.value = createCommunityRequestKey('comment')
  } else if (!commentRequestKey.value) {
    commentRequestKey.value = createCommunityRequestKey('comment')
  }
  commentReply.value = parent || null
  commentSubmitError.value = ''
  commentComposerVisible.value = true
}
function closeCommentComposer() {
  if (!commentSubmitting.value) commentComposerVisible.value = false
}
async function submitComment(content: string) {
  if (!post.value || !auth.accessToken || commentSubmitting.value) return
  // 评论是用户点击触发的动作，先同步拉起订阅授权，再提交评论，避免失去微信要求的手势上下文。
  requestCommunitySubscription(auth.accessToken, auth.user?.id)
  commentSubmitting.value = true
  commentSubmitError.value = ''
  try {
    const result = await createCommunityComment(auth.accessToken, post.value.id, content, commentReply.value?.id, commentRequestKey.value)
    commentComposerVisible.value = false
    commentDraft.value = ''
    commentReply.value = null
    commentRequestKey.value = ''
    uni.showToast({ title: result.status === 'published' ? '评论成功' : '评论已提交审核', icon: 'success' })
    await loadComments(post.value.id)
    post.value.comment_count = comments.value.length
  } catch (error) {
    if (error instanceof ApiError && error.statusCode === 401) handleAuthExpired()
    else commentSubmitError.value = error instanceof Error ? error.message : '评论提交失败，请稍后重试。'
  } finally {
    commentSubmitting.value = false
  }
}
async function removeComment(item: CommunityComment) {
  if (!post.value || !ensureAuth() || !auth.accessToken) return
  const result = await uni.showModal({ title: '删除评论', content: '删除后不可恢复，确定删除这条评论吗？', confirmText: '删除', confirmColor: '#FF3B30' })
  if (!result.confirm) return
  try {
    await deleteCommunityComment(auth.accessToken, item.id)
    uni.showToast({ title: '已删除', icon: 'success' })
    await loadComments(post.value.id)
    post.value.comment_count = comments.value.length
  } catch (error) { handleActionError(error) }
}
async function report(type: 'post' | 'comment', id: string) {
  if (!ensureAuth() || !auth.accessToken) return
  const result = await uni.showModal({ title: '举报内容', editable: true, placeholderText: '请说明具体问题，平台会保护你的隐私' })
  if (!result.confirm || !result.content?.trim()) return
  try { await reportCommunityContent(auth.accessToken, type, id, 'other', result.content.trim()); uni.showToast({ title: '举报已提交', icon: 'success' }) }
  catch (error) { handleActionError(error) }
}
function previewImages(index: number) { const urls = images.value.map(communityAttachmentUrl).filter(Boolean); if (urls.length) uni.previewImage({ urls, current: urls[index] }) }

function shareTitle() { return post.value ? `${post.value.title}｜校园动态` : '校园动态分享' }
function shareLink() {
  const configured = String(import.meta.env.VITE_H5_PUBLIC_URL || '').replace(/\/$/, '')
  if (configured) return `${configured.replace(/#.*$/, '')}/#${sharePath.value}`
  // #ifdef H5
  const url = new URL(window.location.href)
  url.search = ''
  url.hash = sharePath.value
  return url.toString()
  // #endif
  // #ifndef H5
  return sharePath.value
  // #endif
}
function openSharePanel() { if (post.value) shareVisible.value = true }
function closeSharePanel() { shareVisible.value = false }
async function shareToFriend() {
  closeSharePanel()
  // #ifdef H5
  if (typeof navigator.share === 'function') {
    try { await navigator.share({ title: shareTitle(), text: shareTitle(), url: shareLink() }); return }
    catch (error) { if (isShareAbort(error)) return }
  }
  // #endif
  copyCommunityLink()
}
async function shareToTimeline() {
  closeSharePanel()
  // #ifdef MP-WEIXIN
  uni.showShareMenu({ withShareTicket: true, menus: ['shareAppMessage', 'shareTimeline'] })
  return undefined
  // #endif
  // #ifdef H5
  if (typeof navigator.share === 'function') {
    try { await navigator.share({ title: shareTitle(), text: `推荐一条校园动态：${shareTitle()}`, url: shareLink() }); return }
    catch (error) { if (isShareAbort(error)) return }
  }
  // #endif
  copyCommunityLink()
}
function isShareAbort(error: unknown) { return Boolean(error && typeof error === 'object' && 'name' in error && error.name === 'AbortError') }
function copyCommunityLink() { closeSharePanel(); uni.setClipboardData({ data: shareLink(), success: () => uni.showToast({ title: '链接已复制', icon: 'success' }) }) }

async function openPoster() {
  if (!post.value) return
  closeSharePanel()
  posterReady.value = false
  posterTemplate.value = DEFAULT_POSTER_TEMPLATE
  posterVisible.value = true

  // 模板与小程序码并行获取；小程序码优先，仅超时/不可用时回退 H5 二维码。
  const templatePromise = getCachedPosterTemplate('community_post', post.value.campus_id)
  const qrPromise = loadPosterQr('community_post', post.value?.id || postId.value, shareLink())
  const [response, qr] = await Promise.all([templatePromise, qrPromise])
  if (!posterVisible.value) return

  if (response) posterTemplate.value = response
  posterQr.value = qr

  const system = uni.getSystemInfoSync()
  const baseW = posterTemplate.value?.canvas_width || 330
  const baseH = posterTemplate.value?.canvas_height || 520
  const fitW = Math.max(300, Math.min(360, system.windowWidth - 48))
  posterWidth.value = fitW
  posterHeight.value = Math.round(fitW * (baseH / baseW))

  nextTick(() => setTimeout(drawPoster, 30))
}

function closePoster() { posterVisible.value = false }
function roundedRect(ctx: UniApp.CanvasContext, x: number, y: number, width: number, height: number, radius: number) {
  const r = Math.min(radius, width / 2, height / 2)
  ctx.beginPath(); ctx.moveTo(x + r, y); ctx.lineTo(x + width - r, y); ctx.arcTo(x + width, y, x + width, y + r, r); ctx.lineTo(x + width, y + height - r); ctx.arcTo(x + width, y + height, x + width - r, y + height, r); ctx.lineTo(x + r, y + height); ctx.arcTo(x, y + height, x, y + height - r, r); ctx.lineTo(x, y + r); ctx.arcTo(x, y, x + r, y, r); ctx.closePath()
}
function posterLines(value: string, limit = 14) { const chars = Array.from(value); return [chars.slice(0, limit).join(''), chars.slice(limit, limit * 2).join('')].filter(Boolean) }

function applyBackground(ctx: UniApp.CanvasContext, width: number, height: number, scale: number, template: PosterTemplate) {
  const bg = template.background_value || {}
  const type = template.background_type

  if (type === 'gradient') {
    const stops = Array.isArray(bg.stops) && bg.stops.length >= 2 ? (bg.stops as string[]) : ['#0e799d', '#19c6d1', '#76df63']
    const gradient = ctx.createLinearGradient(0, 0, width, height)
    stops.forEach((c, i) => gradient.addColorStop(i / Math.max(1, stops.length - 1), c))
    ctx.setFillStyle(gradient); ctx.fillRect(0, 0, width, height)
    // 圆角装饰（和原设计一致）
    ctx.setFillStyle('rgba(255,255,255,.14)'); ctx.beginPath(); ctx.arc(scale * 288, scale * 56, scale * 82, 0, Math.PI * 2); ctx.fill()
  } else if (type === 'solid') {
    ctx.setFillStyle((bg.color as string) || '#ffffff'); ctx.fillRect(0, 0, width, height)
  } else {
    // image 背景：先铺底色兜底，图片加载完成后重绘
    ctx.setFillStyle('#ffffff'); ctx.fillRect(0, 0, width, height)
  }
}

/** 绘制二维码：有微信小程序码时直接贴图，否则用 H5 链接本地生成 */
function drawQrContent(ctx: UniApp.CanvasContext, size: number, x: number, y: number) {
  if (posterQr.value.imagePath) {
    ctx.drawImage(posterQr.value.imagePath, x, y, size, size)
    return
  }
  const qr = qrcode(0, 'M'); qr.addData(posterQr.value.link || shareLink()); qr.make()
  const cells = qr.getModuleCount(); const cell = size / cells
  ctx.setFillStyle('#11344f')
  for (let row = 0; row < cells; row += 1) for (let col = 0; col < cells; col += 1) if (qr.isDark(row, col)) ctx.fillRect(x + col * cell, y + row * cell, Math.ceil(cell), Math.ceil(cell))
}

async function drawPoster() {
  if (!post.value || !posterTemplate.value) return
  const tpl = posterTemplate.value
  const background = await getPosterBackground(tpl)
  if (!posterVisible.value) return
  const ctx = uni.createCanvasContext('communityPosterCanvas')
  paintPoster(ctx, background)
  ctx.draw(false, () => { posterReady.value = true })
}

/** 图片与纯色背景共用同一套内容绘制，避免二次绘制产生残块或配置不一致。 */
function paintPoster(ctx: UniApp.CanvasContext, background: { path: string; width: number; height: number } | null) {
  if (!post.value || !posterTemplate.value) return
  const currentPost = post.value
  const tpl = posterTemplate.value
  const width = posterWidth.value; const height = posterHeight.value; const scale = width / 330; const px = (v: number) => v * scale
  const banner = tpl.banner_config || {}
  const body = tpl.body_config || {}
  const qr = tpl.qrcode_config || {}
  const opt = (value: unknown, fallback: number) => { const n = Number(value); return Number.isFinite(n) ? n : fallback }
  // 文案占位符：保留后端已替换的学校变量，同时支持分类/标题/正文/年份/自定义参数
  const vars = buildPosterVars({
    label: currentPost.category_label,
    title: currentPost.title,
    content: currentPost.content,
    campusName: currentPost.campus_name,
    customParams: tpl.custom_params,
  })
  const txt = (value: unknown, fallback: string) => applyPosterVars((value as string) || fallback, vars)

  if (background) {
    const imageRatio = background.width / background.height
    const canvasRatio = width / height
    let drawW = width; let drawH = height; let drawX = 0; let drawY = 0
    if (imageRatio > canvasRatio) { drawW = height * imageRatio; drawX = (width - drawW) / 2 }
    else { drawH = width / imageRatio; drawY = (height - drawH) / 2 }
    ctx.drawImage(background.path, drawX, drawY, drawW, drawH)
  } else {
    applyBackground(ctx, width, height, scale, tpl)
  }

  const bannerOx = opt(banner.offset_x, 0)
  const bannerOy = opt(banner.offset_y, 0)
  const labelBg = (banner.label_bg as string) || '#ffdc53'
  const labelColor = (banner.label_color as string) || '#073764'
  const titleColor = (banner.title_color as string) || '#ffffff'
  // 胶囊宽 140，容纳 "TASK MALL · CAMPUS"，中心 x=22+140/2=92
  roundedRect(ctx, px(22 + bannerOx), px(23 + bannerOy), px(140), px(24), px(12)); ctx.setFillStyle(labelBg); ctx.fill()
  ctx.setFillStyle(labelColor); ctx.setFontSize(px(11)); ctx.setTextAlign('center')
  ctx.fillText(txt(banner.label_text, 'TASK MALL · CAMPUS'), px(92 + bannerOx), px(39 + bannerOy)); ctx.setTextAlign('left')
  ctx.setFillStyle(titleColor); ctx.setFontSize(px(15))
  ctx.fillText(txt(banner.title_text, '校园动态'), px(22 + bannerOx), px(75 + bannerOy))
  // 标题字号 26、行高 35（和任务海报一致）；基准可用宽 286px，286/26=11，故每行最多 11 字
  ctx.setFontSize(px(26))
  posterLines(currentPost.title, 11).forEach((line, index) => ctx.fillText(line, px(22 + bannerOx), px(116 + bannerOy + index * 35)))

  const cardBg = (body.card_bg as string) || 'rgba(255,255,255,.96)'
  const catColor = (body.category_color as string) || '#60798d'
  const contentColor = (body.content_color as string) || '#173c58'
  const cardX = opt(body.x, 18); const cardY = opt(body.y, 188)
  const cardW = opt(body.bg_w, 294); const cardH = opt(body.bg_h, 296)
  if (cardBg.trim().toLowerCase() !== 'transparent') {
    ctx.setFillStyle(cardBg); roundedRect(ctx, px(cardX), px(cardY), px(cardW), px(cardH), px(opt(body.radius, 24))); ctx.fill()
  }
  // 卡片内文字：和任务海报对齐（category 起始 y=220，正文 y=252，行高 28）
  ctx.setFillStyle(catColor); ctx.setFontSize(px(12))
  ctx.fillText(`# ${currentPost.category_label}`, px(cardX + 20), px(cardY + 32))
  ctx.setFillStyle(contentColor); ctx.setFontSize(px(15))
  const contentMaxWidth = px(cardW - 40)
  // 卡片宽 294，内边距 40，可用 254px；254/15≈16.9，故每行最多 16 字
  posterLines(currentPost.content, 16).slice(0, 3).forEach((line, index) => ctx.fillText(line, px(cardX + 20), px(cardY + 64 + index * 28), contentMaxWidth))

  const ctaBg = (qr.cta_bg as string) || '#edf8fc'
  // CTA 位置对齐任务海报：胶囊 x=cardX+18, y=cardY+116（≈304-188）
  if (ctaBg.trim().toLowerCase() !== 'transparent') {
    ctx.setFillStyle(ctaBg); roundedRect(ctx, px(cardX + 18), px(cardY + 116), px(cardW - 36), px(40), px(20)); ctx.fill()
  }
  ctx.setFillStyle((qr.cta_color as string) || '#173c58'); ctx.setFontSize(px(12))
  const ctaText = txt(qr.cta_text, '扫码查看详情')
  const ctaCenterX = px(cardX + 18 + (cardW - 36) / 2)
  const ctaCenterY = px(cardY + 116 + 20)
  ctx.setTextAlign('center'); ctx.setTextBaseline('middle')
  ctx.fillText(ctaText, ctaCenterX, ctaCenterY, px(cardW - 60))
  ctx.setTextAlign('left'); ctx.setTextBaseline('normal')

  // QR 码（和任务海报对齐：38, 382, 84）
  const qrSize = px(84); const qrX = px(opt(qr.x, 38)); const qrY = px(opt(qr.y, 382))
  const qrBg = (qr.qr_bg as string) || '#ffffff'
  if (qrBg.trim().toLowerCase() !== 'transparent') {
    ctx.setFillStyle(qrBg); ctx.fillRect(qrX - px(7), qrY - px(7), qrSize + px(14), qrSize + px(14))
  }
  drawQrContent(ctx, qrSize, qrX, qrY)

  // Helper + Brand：x=151, helper Y=414, brand Y=438；helper 字号 13 避免长文案被 maxWidth 压缩
  ctx.setFillStyle((qr.helper_color as string) || '#173c58'); ctx.setFontSize(px(13))
  ctx.fillText(txt(qr.helper_text, '分享给同学，一起发现校园'), px(151), px(414), px(160))
  ctx.setFillStyle((qr.brand_color as string) || '#748895'); ctx.setFontSize(px(10))
  ctx.fillText(txt(qr.brand_watermark, '任务商城 · 校园社区'), px(151), px(438))
  // Footer：和任务海报对齐 px(22), height - px(17)
  ctx.setFillStyle((qr.footer_color as string) || '#fff'); ctx.setFontSize(px(10))
  ctx.fillText(txt(qr.footer_text, '任务商城 · 校园成长与奖励平台'), px(22), height - px(17))
}
function savePoster() {
  if (!posterReady.value) return
  uni.canvasToTempFilePath({ canvasId: 'communityPosterCanvas', width: posterWidth.value, height: posterHeight.value, destWidth: posterWidth.value * 3, destHeight: posterHeight.value * 3, success: (result) => {
    // #ifdef H5
    const anchor = document.createElement('a'); anchor.href = result.tempFilePath; anchor.download = `${post.value?.title || '校园动态'}-分享海报.png`; anchor.click(); uni.showToast({ title: '海报已下载', icon: 'success' })
    // #endif
    // #ifndef H5
    uni.saveImageToPhotosAlbum({ filePath: result.tempFilePath, success: () => uni.showToast({ title: '海报已保存', icon: 'success' }), fail: () => uni.showToast({ title: '请允许保存到相册', icon: 'none' }) })
    // #endif
  }, fail: () => uni.showToast({ title: '海报生成失败，请重试', icon: 'none' }) })
}
function avatarText(value: string) { return (value || '同').trim().slice(0, 1) }
function openUserProfile(id: string | null) { if (id) uni.navigateTo({ url: `/pages/user-profile/index?id=${encodeURIComponent(id)}` }) }
function toast(error: unknown) { uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' }) }
function goCommunity() { uni.reLaunch({ url: '/pages/community/index' }) }
function goodsCoverUrl(url: string | null | undefined) {
  if (!url) return ''
  if (/^(https?:|data:|blob:)/i.test(url) || url.startsWith('/api/')) return url
  return apiUrl(url.startsWith('/') ? url : `/${url}`)
}
function openProduct(product: CommunityPost['product']) {
  if (!product?.available || !product.id) return
  uni.navigateTo({ url: `/pages-store/product?id=${encodeURIComponent(product.id)}` })
}
</script>
<style scoped>
.page{min-height:100vh;padding-bottom:150rpx;background:#F4F6F4;color:#191B1F}
.subnav{display:flex;align-items:center;height:88rpx;padding:0 16rpx;background:#fff}
.nav-back{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;margin:0;padding:0;color:#191B1F;font-size:40rpx;line-height:60rpx}
.nav-back::after{border:0}
/* #ifdef MP-WEIXIN */
/* 小程序原生导航栏已有返回键，页内返回键保留占位但不再显示，避免出现两个返回按钮 */
.nav-back{visibility:hidden}
/* #endif */
.nav-spacer{flex:1}
.nav-more{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;margin:0;padding:0;color:#767C85;font-size:22rpx;letter-spacing:2rpx}
.nav-more::after{border:0}
.loading-shell{display:flex;flex-direction:column;gap:18rpx;padding:24rpx}
.loading-hero{height:420rpx;border-radius:32rpx}
.loading-line{width:78%;height:28rpx;border-radius:12rpx}
.loading-line.short{width:48%}
.loading-comments{height:360rpx;border-radius:32rpx}
.state-card{margin:20rpx 24rpx 0;padding:100rpx 40rpx;border-radius:32rpx;background:#fff;text-align:center}
.state-icon{display:flex;align-items:center;justify-content:center;width:120rpx;height:120rpx;margin:0 auto;border-radius:32rpx;background:#E7F9EF;color:#08A152;font-size:34rpx;font-weight:800}
.state-card.error .state-icon{background:#FFEEEA;color:#FF3B30}
.state-title{display:block;margin-top:24rpx;font-size:30rpx;font-weight:700}
.state-copy{display:block;margin:12rpx auto 0;max-width:560rpx;color:#767C85;font-size:24rpx;line-height:1.6}
.btn-main{height:80rpx;margin:32rpx auto 0;padding:0 48rpx;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:28rpx;font-weight:700;line-height:80rpx}
.btn-main::after{border:0}
.card{margin:20rpx 24rpx 0;border-radius:32rpx;background:#fff}
.post-card{overflow:hidden;padding-bottom:24rpx}
.publisher{display:flex;align-items:center;gap:20rpx;padding:28rpx 30rpx 12rpx}
.avatar{display:flex;align-items:center;justify-content:center;width:88rpx;height:88rpx;flex:none;overflow:hidden;border-radius:50%;background:#E7F9EF;color:#08A152;font-size:34rpx;font-weight:800}
.avatar image{width:100%;height:100%}
.pub-main{min-width:0;flex:1}
.pub-name{display:block;font-size:28rpx;font-weight:700}
.pub-sub{display:block;margin-top:6rpx;color:#AEB3BB;font-size:22rpx}
.btn-follow{height:56rpx;margin:0;padding:0 28rpx;border:1rpx solid #EDEFEF;border-radius:999rpx;background:#fff;color:#08A152;font-size:24rpx;font-weight:700;line-height:54rpx}
.btn-follow::after{border:0}
.post-body{padding:8rpx 30rpx 0}
.post-topic{display:inline-block;padding:8rpx 16rpx;border-radius:999rpx;background:#E7F9EF;color:#08A152;font-size:22rpx;font-weight:700}
.post-title{display:block;margin-top:16rpx;font-size:34rpx;font-weight:800;line-height:1.4}
.post-content{display:block;margin-top:12rpx;color:#26282D;font-size:28rpx;line-height:1.75;white-space:pre-wrap;word-break:break-word}
.content-link{color:#1677FF;text-decoration:underline;word-break:break-all}
.post-imgs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10rpx;margin:12rpx 30rpx 0}
.post-imgs.count-1{grid-template-columns:1fr}
.post-imgs image{width:100%;height:300rpx;border-radius:20rpx;background:#F2F4F3}
.post-imgs.count-1 image{height:420rpx}
.post-video{display:block;width:calc(100% - 60rpx);height:420rpx;margin:16rpx 30rpx 0;border-radius:20rpx;background:#111}
.goods-card{display:flex;gap:24rpx;margin:20rpx 28rpx 0;padding:24rpx;border-radius:24rpx;background:#f7fbf8;border:2rpx solid #d3ecd8;box-shadow:0 4rpx 16rpx rgba(12,145,72,.06)}
.goods-card.disabled{background:#f5f5f5;border-color:#e5e5e5;opacity:.75}
.goods-cover{width:160rpx;height:160rpx;border-radius:16rpx;background:#eef0ee;flex:none}
.goods-cover-placeholder{display:flex;align-items:center;justify-content:center;font-size:64rpx;background:linear-gradient(135deg,#ffe4cc,#ffd0a8)}
.goods-info{flex:1;min-width:0;display:flex;flex-direction:column}
.goods-label{font-size:20rpx;color:#08a152;background:#e7f9ef;padding:2rpx 10rpx;border-radius:8rpx;align-self:flex-start;font-weight:700}
.goods-name{font-size:28rpx;font-weight:700;color:#191b1f;margin-top:10rpx;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;line-height:1.35}
.goods-store{font-size:22rpx;color:#767c85;margin-top:4rpx}
.goods-bottom{display:flex;align-items:center;justify-content:space-between;margin-top:auto;padding-top:10rpx}
.goods-price{font-size:32rpx;font-weight:800;color:#f2620a}
.goods-buy{padding:6rpx 18rpx;border-radius:999rpx;background:linear-gradient(135deg,#12d978,#08a152);color:#fff;font-size:22rpx;font-weight:700}
.goods-buy-disabled{background:#b8b8b8}
.metrics{display:flex;align-items:center;gap:48rpx;margin:20rpx 14rpx 0;padding:20rpx 16rpx 0;border-top:1rpx solid #F5F6F6;color:#767C85;font-size:24rpx}
.metric-like{color:#767C85}
.metric-like.liked{color:#FF3B30;font-weight:700}
.metric{display:flex;align-items:center;gap:8rpx;color:#767C85;font-size:24rpx}
.comment-bubble{position:relative;flex:none;width:30rpx;height:26rpx;border:2rpx solid currentColor;border-radius:8rpx;box-sizing:border-box}
.comment-bubble::after{content:"";position:absolute;left:6rpx;bottom:-7rpx;width:10rpx;height:10rpx;background:#fff;border-right:2rpx solid currentColor;border-bottom:2rpx solid currentColor;transform:rotate(45deg)}
.comments-card{padding-bottom:8rpx}
.sec-head{display:flex;align-items:center;justify-content:space-between;padding:26rpx 30rpx 18rpx;font-size:30rpx;font-weight:700}
.sec-count{color:#AEB3BB;font-size:24rpx;font-weight:400}
.cstate{padding:44rpx 30rpx;color:#AEB3BB;font-size:24rpx;text-align:center}
.cstate.error{color:#FF3B30}
.cstate-retry{display:inline-block;margin-left:16rpx;color:#08A152;font-weight:700}
.cmt{display:flex;gap:20rpx;padding:26rpx 30rpx;border-top:1rpx solid #F5F6F6}
.cmt-reply-row{margin-left:60rpx;padding-left:24rpx;border-left:4rpx solid #E7F9EF}
.cmt-av{display:flex;align-items:center;justify-content:center;width:72rpx;height:72rpx;flex:none;border-radius:50%;background:#E7F9EF;color:#08A152;font-size:26rpx;font-weight:800}
.cmt-main{min-width:0;flex:1}
.cmt-nm{display:flex;align-items:center;justify-content:space-between;gap:20rpx;font-size:24rpx;color:#767C85}
.cmt-time{color:#AEB3BB;font-size:22rpx}
.cmt-reply-target{color:#08A152;font-size:22rpx;font-weight:700}
.cmt-txt{display:block;margin-top:8rpx;color:#26282D;font-size:28rpx;line-height:1.6;white-space:pre-wrap}
.cmt-actions{display:flex;gap:28rpx;margin-top:10rpx;color:#AEB3BB;font-size:22rpx}
.cmt-del{color:#FF3B30}
.cmt-bar{position:fixed;z-index:50;right:0;bottom:0;left:0;display:flex;align-items:center;gap:24rpx;height:120rpx;padding:0 28rpx calc(0rpx + env(safe-area-inset-bottom));border-top:1rpx solid #EDEFEF;background:#fff;box-sizing:border-box}
.cmt-input{overflow:hidden;flex:1;height:72rpx;padding:0 28rpx;border-radius:999rpx;background:#F2F4F3;color:#AEB3BB;font-size:26rpx;line-height:72rpx;white-space:nowrap}
.cmt-ic{display:flex;flex-direction:column;align-items:center;gap:2rpx;color:#767C85;font-size:20rpx}
.cmt-ic-ico{font-size:40rpx;line-height:1}
.cmt-ic.hot{color:#FF3B30}
.share-mask,.poster-mask{position:fixed;z-index:80;inset:0;display:flex;align-items:flex-end;justify-content:center;padding:24rpx;box-sizing:border-box;background:rgba(23,26,23,.45)}
.share-sheet,.poster-sheet{width:100%;max-width:720rpx;padding:30rpx 28rpx calc(28rpx + env(safe-area-inset-bottom));box-sizing:border-box;border-radius:36rpx;background:#fff;box-shadow:0 30rpx 80rpx rgba(23,26,23,.25)}
.share-sheet-head,.poster-head{display:flex;align-items:center;justify-content:space-between}
.share-kicker,.poster-kicker,.share-title,.poster-title{display:block}
.share-kicker,.poster-kicker{color:#08A152;font-size:22rpx;font-weight:800;letter-spacing:2rpx}
.share-title,.poster-title{margin-top:6rpx;color:#191B1F;font-size:34rpx;font-weight:800}
.share-close,.poster-close{width:62rpx;height:62rpx;margin:0;padding:0;border:0;border-radius:50%;background:#F2F4F3;color:#767C85;font-size:34rpx;line-height:58rpx}
.share-close::after,.poster-close::after{border:0}
.share-options{display:grid;grid-template-columns:repeat(4,1fr);gap:14rpx;margin-top:30rpx}
.share-option{display:flex;flex-direction:column;align-items:center;gap:12rpx;margin:0;padding:0;border:0;background:transparent;color:#3A3D43;font-size:24rpx;line-height:1.25}
.share-option::after{border:0}
.share-option-icon{display:flex;align-items:center;justify-content:center;width:84rpx;height:84rpx;border-radius:26rpx;color:#fff;font-size:28rpx;font-weight:800}
.share-option-icon.friend{background:linear-gradient(135deg,#12D978,#08A152)}
.share-option-icon.timeline{background:linear-gradient(135deg,#5AC8FA,#3B82F6)}
.share-option-icon.poster{background:linear-gradient(135deg,#FF9A3D,#F2620A)}
.share-option-icon.link{background:linear-gradient(135deg,#AEB3BB,#767C85)}
.share-option-name{font-weight:600}
.share-tip,.poster-tip{display:block;margin-top:28rpx;padding:20rpx 22rpx;border-radius:20rpx;background:#F7F9F8;color:#767C85;font-size:24rpx;line-height:1.5}
.poster-mask{z-index:90;align-items:center;padding:28rpx}
.poster-sheet{padding-bottom:28rpx}
.poster-preview{position:relative;margin:24rpx auto 0;overflow:hidden;border-radius:24rpx;background:#F7F9F8}
.poster-canvas{display:block}
.poster-loading{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18rpx;background:rgba(244,246,244,.94);color:#767C85;font-size:26rpx}
.poster-loading-dot{width:42rpx;height:42rpx;border:6rpx solid #E7F9EF;border-top-color:#0BBF63;border-radius:50%;animation:poster-spin .8s linear infinite}
.poster-actions{display:grid;grid-template-columns:1fr 1.35fr;gap:16rpx;margin-top:20rpx}
.poster-copy,.poster-save{height:80rpx;margin:0;border:0;border-radius:999rpx;font-size:26rpx;font-weight:700;line-height:80rpx}
.poster-copy::after,.poster-save::after{border:0}
.poster-copy{background:#F2F4F3;color:#767C85}
.poster-save{background:linear-gradient(135deg,#12D978,#08A152);color:#fff}
.poster-save[disabled]{background:#EDEFEF;color:#AEB3BB}
@keyframes poster-spin{to{transform:rotate(360deg)}}

/* ============================================================
   风格二 · 社区新版（由后台装修方案 style_version = v2 开启）
   ============================================================ */
.page.style-v2{background:#F7F5EF;color:#12211A}
.style-v2 .subnav{height:96rpx;background:transparent;padding:0 24rpx}
.style-v2 .nav-back{width:72rpx;height:72rpx;border:1rpx solid #ECEAE1;border-radius:22rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04);color:#12211A;font-size:36rpx;line-height:68rpx}
.style-v2 .nav-more{border:1rpx solid #ECEAE1;border-radius:22rpx;background:#fff;color:#84958C;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04)}
.style-v2 .card{margin:16rpx 24rpx 0;border-radius:40rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04),0 18rpx 34rpx -22rpx rgba(18,33,26,.2)}
.style-v2 .post-card{padding-bottom:20rpx}
.style-v2 .publisher{padding:30rpx 30rpx 14rpx}
.style-v2 .avatar{width:84rpx;height:84rpx;background:linear-gradient(145deg,#DDF4E7,#F1FAF4);color:#0B7A46}
.style-v2 .pub-name{font-size:28rpx;font-weight:800;color:#12211A}
.style-v2 .pub-sub{color:#93A49A}
.style-v2 .btn-follow{height:56rpx;border:1rpx solid #0B7A46;border-radius:20rpx;background:#fff;color:#0B7A46;font-size:23rpx;font-weight:700}
.style-v2 .post-body{padding:10rpx 30rpx 0}
.style-v2 .post-topic{padding:7rpx 16rpx;border:1rpx solid #DDF4E7;border-radius:10rpx;background:#F1FAF4;color:#0B7A46;font-size:21rpx;font-weight:700}
.style-v2 .post-title{margin-top:18rpx;color:#12211A;font-size:36rpx;line-height:1.42;letter-spacing:-.3rpx}
.style-v2 .post-content{margin-top:14rpx;color:#34473C;font-size:27rpx;line-height:1.82}
.style-v2 .post-imgs{gap:10rpx;margin:16rpx 30rpx 0}
.style-v2 .post-imgs image,.style-v2 .post-video{border-radius:24rpx}
.style-v2 .metrics{margin:22rpx 18rpx 0;padding:20rpx 0 0;border-top:1rpx solid #F4F2EB;color:#93A49A}
.style-v2 .comment-bubble::after{background:#fff}
.style-v2 .comments-card{padding-bottom:12rpx}
.style-v2 .sec-head{padding:28rpx 30rpx 16rpx;font-size:30rpx;font-weight:800;color:#12211A}
.style-v2 .cmt{border-top:1rpx solid #F4F2EB}
.style-v2 .cmt-av{background:linear-gradient(145deg,#DDF4E7,#F1FAF4);color:#0B7A46}
.style-v2 .cmt-nm{color:#63776B}
.style-v2 .cmt-txt{color:#34473C;font-size:27rpx}
.style-v2 .cmt-actions{color:#93A49A}
.style-v2 .cmt-reply-target{color:#0B7A46}
.style-v2 .cmt-reply-row{border-left-color:#DDF4E7}
.style-v2 .cmt-bar{border-top:1rpx solid #ECEAE1;background:rgba(255,255,255,.97)}
.style-v2 .cmt-input{height:70rpx;border-radius:20rpx;background:#F4F2EB;color:#93A49A}
.style-v2 .state-card{border-radius:40rpx}
.style-v2 .state-icon{background:#DDF4E7;color:#0B7A46}
.style-v2 .btn-main{border-radius:20rpx;background:linear-gradient(145deg,#19C078,#08713F)}
.style-v2 .loading-hero,.style-v2 .loading-comments{border-radius:40rpx}
</style>
