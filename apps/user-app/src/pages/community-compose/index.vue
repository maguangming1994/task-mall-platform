<template>
  <view :style="navAreaStyle" class="page community-green green-form post-form">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_community_post" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view class="green-top">
      <button class="green-back" aria-label="返回" @click="goBack">‹</button>
      <text class="green-heading">{{ editingId ? '编辑帖子' : '发布帖子' }}</text>
    </view>
    <view class="green-sheet green-tabs"><text class="selected">帖子内容</text><button :disabled="submitting || uploading" @click="saveDraft">存草稿</button></view>
    <view v-if="loading" class="state-card"><view class="state-spinner" /><text class="state-copy">正在读取帖子内容…</text></view>
    <view v-else-if="loadError" class="state-card error-card">
      <text class="state-title">帖子读取失败</text>
      <text class="state-copy">{{ loadError }}</text>
      <button class="btn-main" @click="loadEditing">重新加载</button>
    </view>
    <template v-else>
      <view v-if="reviewNote" class="review-alert"><text>上次审核未通过</text><text>{{ reviewNote }}</text></view>

      <view class="card editor-card">
        <view class="field-head"><text class="ci ci-edit" /><text>帖子标题</text><text class="field-count">{{ unicodeLength(title) }}/{{ publishingRules.post.title.max_length }}</text></view>
        <input v-model="title" class="title-input" :maxlength="publishingRules.post.title.max_length" placeholder="用一句话说明你想分享的内容" />
        <view class="divider" />
        <view class="field-head"><text class="ci ci-layers" /><text>内容分类</text><text class="field-count"></text></view>
        <view id="post-categories" class="chip-pick">
          <text v-for="item in categories" :key="item.code" :class="{ on: categoryCode === item.code }" @click="categoryCode = item.code">{{ item.label }}</text>
        </view>
        <view class="divider" />
        <view class="field-head"><text class="ci ci-doc" /><text>正文内容</text><text class="field-count">{{ unicodeLength(content) }}/{{ publishingRules.post.content.max_length }}</text></view>
        <textarea
          v-model="content"
          class="content-input"
          :maxlength="publishingRules.post.content.max_length"
          :cursor="contentCursor"
          placeholder="分享校园新鲜事，让更多同学看到…"
          @input="trackContentCursor"
          @blur="trackContentCursor"
        />
        <view class="editor-tools">
          <button :class="['emoji-toggle', { active: emojiVisible }]" aria-label="选择表情" @click="toggleEmojiPicker"><text class="ci ci-smile" />表情</button>

        </view>
        <EmojiPicker v-if="emojiVisible" @select="insertContentEmoji" />
      </view>

      <view class="card media-card">
        <view class="media-head"><view><text class="media-title"><text class="ci ci-image" />图片</text><text class="media-sub">最多 9 张，上传后需通过安全扫描</text></view><text class="field-count">{{ images.length }}/9</text></view>
        <view class="upload-grid">
          <view v-for="image in images" :key="image.fileId" class="upload-item">
            <image v-if="image.previewUrl" :src="image.previewUrl" mode="aspectFill" />
            <view v-else class="upload-placeholder"><text>已保存</text><small>发布后可预览</small></view>
            <text class="upload-remove" @click="removeImage(image.fileId)">×</text>
          </view>
          <view v-if="images.length < 9" :class="['upload-add', { disabled: uploading }]" @click="addImage"><text class="ci ci-camera" /><small>{{ uploading ? '上传中…' : '添加图片' }}</small></view>
        </view>
        <view v-if="uploadError" class="inline-error"><text>{{ uploadError }}</text><text @click="addImage">重试上传</text></view>
      </view>

      <view class="card media-card">
        <view class="media-head"><view><text class="media-title"><text class="ci ci-video" />视频（选填）</text><text class="media-sub">上传视频或视频直链二选一，MP4/MOV/WebM 不超过 100MB</text></view></view>
        <view v-if="video || externalVideoUrl || videoLinkEditing" class="video-editor">
          <video v-if="videoPreviewUrl" class="editor-video" :src="videoPreviewUrl" controls />
          <view v-else-if="video" class="video-saved"><text>视频已保存</text><small>发布后可预览</small></view>
          <input v-if="!video" v-model="externalVideoUrl" class="video-url-input" placeholder="粘贴 http/https 视频直链" />
          <text v-if="externalVideoUrl && !safeHttpUrl(externalVideoUrl)" class="video-url-error">请输入有效的 http/https 视频直链</text>
          <view class="video-actions">
            <button :disabled="uploading" @click="addVideo">{{ uploading ? '上传中…' : video ? '重新选择' : '改传视频' }}</button>
            <button :disabled="uploading" @click="removeVideo">删除视频</button>
          </view>
        </view>
        <view v-else class="video-source-grid">
          <view :class="['video-source', { disabled: uploading }]" @click="addVideo"><text class="ci ci-upload" /><small>{{ uploading ? '上传中…' : '上传视频' }}</small></view>
          <view :class="['video-source', { disabled: uploading }]" @click="showVideoLinkInput"><text class="ci ci-link" /><small>填写视频直链</small></view>
        </view>
        <view v-if="videoUploadError" class="inline-error"><text>{{ videoUploadError }}</text><text @click="addVideo">重试上传</text></view>
      </view>

      <view class="product-card" @click="!selectedProduct && openProductPicker()">
        <view class="product-card-head">
          <text class="product-card-title"><text class="ci ci-bag" />分享好物</text>
          <text class="product-card-sub">选择商品，同学看到帖子可直接购买</text>
        </view>
        <view v-if="!selectedProduct" class="product-card-add" @click.stop="openProductPicker()">
          <text class="add-ic">＋</text>
          <text class="add-label">选择商品</text>
        </view>
        <view v-else class="product-card-picked" @click.stop="openProductPicker()">
          <image v-if="selectedProduct.cover_url" class="picked-cover" :src="productCoverUrl(selectedProduct.cover_url)" mode="aspectFill" />
          <view v-else class="picked-cover picked-cover-placeholder"><image src="/static/community-ui/bag.svg" mode="aspectFit" style="width:48rpx;height:48rpx;vertical-align:middle;flex:none" /></view>
          <view class="picked-info">
            <text class="picked-name">{{ selectedProduct.name }}</text>
            <text class="picked-store">{{ selectedProduct.store_name || '门店商品' }}</text>
            <text class="picked-price">¥{{ formatYuan(selectedProduct.price_amount) }}</text>
          </view>
          <text class="picked-change">换</text>
          <view class="picked-remove" @click.stop="clearProduct">×</view>
        </view>
      </view>

      <view class="form-card">
        <view v-if="circleId" class="frow">
          <view class="ci ci-users" />
          <view class="frow-main">
            <text class="frow-val">发布到圈子 · {{ circleName }}</text>
            <text class="frow-sub">仅圈子成员可发布，发布后同步展示在校园广场</text>
          </view>
          <text class="spacer" />
        </view>
        <view v-else-if="!editingId" class="frow">
          <view class="ci ci-users" />
          <view class="frow-main">
            <text class="frow-val">同步到圈子{{ selectedCircleIds.length ? ` · 已选 ${selectedCircleIds.length}` : '（选填）' }}</text>
            <text class="frow-sub">最多选择 5 个已加入的圈子，不选则只发布到校园广场</text>
          </view>
          <text class="spacer" />
        </view>
        <view v-if="!circleId && !editingId" class="circle-picker">
          <text v-if="circlesLoading" class="circle-hint">正在加载我的圈子…</text>
          <text v-else-if="!joinedCircles.length" class="circle-hint">尚未加入任何圈子，可先到校园圈子加入后再同步发布</text>
          <view v-else class="circle-chips">
            <text
              v-for="item in joinedCircles"
              :key="item.id"
              :class="['circle-chip', { on: selectedCircleIds.includes(item.id) }]"
              @click="toggleCircle(item.id)"
            ><text class="pick-box">{{ selectedCircleIds.includes(item.id) ? '✓' : '' }}</text>{{ item.name }}</text>
          </view>
        </view>
        <view v-if="currentTopic && !editingId" class="frow" @click="joinTopic = !joinTopic">
          <view class="ci ci-flag" />
          <view class="frow-main">
            <text class="frow-val topic">参与今日话题 · {{ currentTopic.title }}</text>
            <text class="frow-sub">发布后将关联到当前话题，可不参与</text>
          </view>
          <text class="spacer" />
          <view :class="['topic-check', { on: joinTopic }]"><text v-if="joinTopic">✓</text></view>
        </view>
        <view class="frow" @click="openLocationPicker">
          <view class="ci ci-pin" />
          <text :class="['frow-val', { dim: !locationName }]">{{ locationName || '添加位置（选填）' }}</text>
          <text class="spacer" />
          <text v-if="locationName" class="frow-clear" @click.stop="clearLocation">×</text>
          <text class="frow-arrow">›</text>
        </view>
        <view v-if="locationEditing" class="loc-edit">
          <input v-model="locationName" focus :maxlength="80" placeholder="如：图书馆三楼 / 8 号宿舍楼" @input="clearLocationCoordinates" @blur="locationEditing = false" @confirm="locationEditing = false" />
        </view>
        <view class="frow" @click="selectVisibility">
          <view class="ci ci-lock" />
          <view class="frow-main">
            <text class="frow-val">{{ currentVisibility.label }}</text>
            <text class="frow-sub">{{ currentVisibility.hint }}</text>
          </view>
          <text class="spacer" />
          <text class="frow-arrow">›</text>
        </view>
      </view>

      <view v-if="postRewardPoints > 0" class="reward-card">
        <view class="reward-ic">★</view>
        <view class="reward-copy">审核通过后奖励 <text class="reward-strong">+{{ postRewardPoints }}积分</text><text class="once">每篇仅限一次。</text></view>
      </view>

      <view class="guidance">
        <text class="guidance-title"><text class="ci ci-shield" />发布前检查</text>
        <view><text class="check">✓</text><text>不公开手机号、地址、证件和订单隐私</text></view>
        <view><text class="check">✓</text><text>不发布广告、刷量或无法验证的收益承诺</text></view>
        <view><text class="check">✓</text><text>保持真实、友善，并尊重他人版权</text></view>
      </view>

      <view class="category-summary" @click="goToCategories"><text class="ci ci-tag" />#{{ selectedCategoryLabel }}<text class="spacer" />›</view>
      <view v-if="previewing" class="card preview-card">
        <view class="preview-head"><text>发布预览</text><text class="preview-edit" @click="resumeEditing">继续编辑</text></view>
        <text class="preview-category"># {{ selectedCategoryLabel }}</text>
        <text class="preview-title">{{ title || '未填写标题' }}</text>
        <view class="preview-content"><template v-for="(segment, index) in splitContentByUrl(content || '未填写正文')" :key="`${segment.type}-${index}`"><text v-if="segment.type === 'url'" class="content-link" @click="openExternalLink(segment.value)">{{ segment.value }}</text><text v-else>{{ segment.value }}</text></template></view>
        <text class="preview-meta">{{ locationName || '未添加位置' }} · {{ currentVisibility.label }}</text>
        <view v-if="images.length" class="preview-images"><image v-for="image in images.filter(item => item.previewUrl)" :key="image.fileId" :src="image.previewUrl" mode="aspectFill" /></view>
        <video v-if="videoPreviewUrl" class="preview-video" :src="videoPreviewUrl" controls />
        <view v-else-if="video" class="video-saved preview-video-saved"><text>视频已保存</text><small>发布后可预览</small></view>
      </view>

      <view v-if="submitError" class="submit-error"><text>提交没有成功</text><text>{{ submitError }}</text><text>正文、图片和视频设置均已保留，可以直接重试。</text></view>

      <view class="action-bar">
        <button class="ab-ghost" :disabled="submitting || uploading" @click="saveDraft">存草稿</button>
        <button class="ab-ghost" :disabled="submitting || uploading" @click="preview">预览</button>
        <button class="ab-main" :disabled="submitting || uploading" :loading="submitting" @click="submit">{{ submitLabel }}</button>
      </view>
    </template>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { computed, nextTick, ref, watch } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import EmojiPicker from '@/components/EmojiPicker.vue'
import {
  communityAttachmentUrl,
  createCommunityRequestKey,
  createCommunityPost,
  DEFAULT_COMMUNITY_PUBLISHING_RULES,
  getCurrentCommunityTopic,
  listCommunityCategories,
  listMyCommunityPosts,
  updateCommunityPost,
  type CommunityCategory,
  type CommunityPostPayload,
  type CommunityPublishingRules,
  type CommunityTopic,
  type CommunityShareableProduct,
  type CommunityVisibility,
} from '@/api/community'
import { chooseAndUploadPrivateVideo, choosePrivateImage, uploadPrivateImagePath } from '@/api/upload'
import { listCircles, type Circle } from '@/api/circles'
import { apiUrl } from '@/api/http'
import { openExternalLink, safeHttpUrl, splitContentByUrl } from '@/utils/externalLink'
import { useAuthStore } from '@/stores/auth'
import { redirectToLogin } from '@/utils/authRedirect'
import { insertTextAtCursor, unicodeLength } from '@/utils/textInput'
import { formatYuan } from '@/utils/communityPromotion'
import { primeCommunitySubscription, requestCommunitySubscriptionAndWait } from '@/utils/wechatSubscription'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_community_post'))
const followEnabled = computed(() => modules.isLaunched('module_follow'))

interface EditableImage { fileId: string; previewUrl: string }
interface EditableVideo { fileId: string; previewUrl: string }
interface SelectedProduct {
  id: string
  name: string
  cover_url: string | null
  price_amount: number
  store_id: number | null
  store_name: string | null
}
interface SavedDraft {
  title?: string
  content?: string
  categoryCode?: CommunityCategory['code']
  locationName?: string
  locationLatitude?: number | null
  locationLongitude?: number | null
  visibility?: CommunityVisibility
  images?: EditableImage[]
  video?: EditableVideo | null
  externalVideoUrl?: string
  videoLinkEditing?: boolean
  joinTopic?: boolean
  circleIds?: string[]
  product?: SelectedProduct | null
  requestKey?: string
}
interface TextareaEvent { detail?: { cursor?: number } }

const fallbackCategories: CommunityCategory[] = [
  { code: 'experience', label: '经验分享' }, { code: 'guide', label: '实用攻略' },
  { code: 'question', label: '互助问答' }, { code: 'showcase', label: '成果展示' },
]
const visibilityOptions = computed(() => {
  const options: Array<{ value: CommunityVisibility; label: string; hint: string }> = [
    { value: 'public', label: '所有人可见', hint: '公开帖子，展示你的作者信息' },
    { value: 'anonymous', label: '匿名发布', hint: '内容公开，其他读者看不到作者身份' },
  ]
  if (followEnabled.value) options.splice(1, 0, { value: 'followers', label: '关注者可见', hint: '仅你和关注你的用户可以查看' })
  return options
})
const auth = useAuthStore()
const editingId = ref('')
const circleId = ref('')
const circleName = ref('')
const joinedCircles = ref<Circle[]>([])
const selectedCircleIds = ref<string[]>([])
const circlesLoading = ref(false)
const title = ref('')
const content = ref('')
const contentCursor = ref(0)
const emojiVisible = ref(false)
function resumeEditing() {
  previewing.value = false
  uni.pageScrollTo({ scrollTop: 0, duration: 220 })
}
function goToCategories() {
  uni.pageScrollTo({ selector: '#post-categories', offsetTop: -140, duration: 220 })
}
const categoryCode = ref<CommunityCategory['code']>('experience')
const locationName = ref('')
const locationLatitude = ref<number | null>(null)
const locationLongitude = ref<number | null>(null)
const locationEditing = ref(false)
const visibility = ref<CommunityVisibility>('public')
watch(followEnabled, (enabled) => {
  if (!enabled && visibility.value === 'followers') visibility.value = 'public'
}, { immediate: true })
const categories = ref<CommunityCategory[]>(fallbackCategories)
const currentTopic = ref<CommunityTopic | null>(null)
const joinTopic = ref(true)
const publishingRules = ref<CommunityPublishingRules>(DEFAULT_COMMUNITY_PUBLISHING_RULES)
const postRewardPoints = ref(0)
const images = ref<EditableImage[]>([])
const video = ref<EditableVideo | null>(null)
const externalVideoUrl = ref('')
const videoLinkEditing = ref(false)
const selectedProduct = ref<SelectedProduct | null>(null)
const videoUploadError = ref('')
const reviewNote = ref('')
const previewing = ref(false)
const submitting = ref(false)
const uploading = ref(false)
const loading = ref(false)
const loadError = ref('')
const uploadError = ref('')
const submitError = ref('')
const submitRequestKey = ref(createCommunityRequestKey('post'))
const selectedCategoryLabel = computed(() => categories.value.find(item => item.code === categoryCode.value)?.label || '经验分享')
const currentVisibility = computed(() => visibilityOptions.value.find(item => item.value === visibility.value) || visibilityOptions.value[0]!)
const videoPreviewUrl = computed(() => video.value?.previewUrl || safeHttpUrl(externalVideoUrl.value))
const submitLabel = computed(() => editingId.value ? (reviewNote.value ? '修改并重新提交' : '提交新版本') : '发布')

onLoad(async (options?: Record<string, string | undefined>) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!auth.isAuthenticated) { redirectToLogin(); return }
  if (auth.accessToken) void primeCommunitySubscription(auth.accessToken, auth.user?.id)
  editingId.value = options?.postId || ''
  circleId.value = options?.circle_id || ''
  circleName.value = options?.circle_name ? decodeURIComponent(options.circle_name) : ''
  const requestedCategory = options?.category
  try {
    const result = await listCommunityCategories()
    categories.value = result.items
    publishingRules.value = result.publishing_rules || DEFAULT_COMMUNITY_PUBLISHING_RULES
    postRewardPoints.value = result.post_reward_points ?? 0
  } catch {
    categories.value = fallbackCategories
    publishingRules.value = DEFAULT_COMMUNITY_PUBLISHING_RULES
    postRewardPoints.value = 0
  }
  if (editingId.value) {
    await loadEditing()
  } else {
    await loadCurrentTopic()
    if (!circleId.value) await loadJoinedCircles()
    restoreDraft()
    if (!circleId.value) {
      selectedCircleIds.value = selectedCircleIds.value.filter((value) => joinedCircles.value.some((item) => item.id === value))
    }
  }
  if (!followEnabled.value && visibility.value === 'followers') visibility.value = 'public'
  if (requestedCategory && categories.value.some(item => item.code === requestedCategory)) categoryCode.value = requestedCategory as CommunityCategory['code']
  // 好物分享入口（attach=product）：自动弹出商品选择器，选完回到本页继续填内容
  if (options?.attach === 'product' && !editingId.value) void openProductPicker()
})

async function loadEditing() {
  if (!auth.accessToken || !editingId.value) return
  loading.value = true; loadError.value = ''
  try {
    const result = await listMyCommunityPosts(auth.accessToken, 1, 50)
    const post = result.items.find(item => item.id === editingId.value)
    if (!post) throw new Error('没有找到该帖子，可能已被删除。')
    if (!post.can_edit) throw new Error('当前帖子状态不可编辑。')
    const version = post.latest_version
    title.value = version?.title || post.title
    content.value = version?.content || post.content
    contentCursor.value = content.value.length
    categoryCode.value = version?.category_code || post.category_code
    locationName.value = post.location_name || ''
    locationLatitude.value = post.location_latitude ?? null
    locationLongitude.value = post.location_longitude ?? null
    visibility.value = post.visibility || 'public'
    const attachments = version?.attachments || post.attachments
    images.value = attachments.filter(item => item.type === 'image').map(item => ({ fileId: item.file_id, previewUrl: communityAttachmentUrl(item) }))
    const uploadedVideo = attachments.find(item => item.type === 'video')
    video.value = uploadedVideo ? { fileId: uploadedVideo.file_id, previewUrl: communityAttachmentUrl(uploadedVideo) } : null
    const externalUrl = version && version.external_video_url !== undefined ? version.external_video_url : post.external_video_url
    externalVideoUrl.value = uploadedVideo ? '' : externalUrl || ''
    videoLinkEditing.value = Boolean(externalVideoUrl.value)
    videoUploadError.value = ''
    reviewNote.value = version?.review_status === 'rejected' ? version.review_note || '内容暂未通过审核，请修改后重新提交。' : ''
    const p = post.product
    if (p && p.id) {
      selectedProduct.value = {
        id: p.id,
        name: p.name,
        cover_url: p.cover_url,
        price_amount: p.price_amount,
        store_id: p.store_id,
        store_name: p.store_name,
      }
    }
    restoreDraft()
  } catch (error) { loadError.value = errorMessage(error) }
  finally { loading.value = false }
}

async function loadCurrentTopic() {
  try {
    const result = await getCurrentCommunityTopic()
    currentTopic.value = result.topic
    if (currentTopic.value) joinTopic.value = true
  } catch {
    currentTopic.value = null
  }
}

async function loadJoinedCircles() {
  if (!auth.accessToken) return
  circlesLoading.value = true
  try {
    const result = await listCircles({ scope: 'joined', page_size: 50 }, auth.accessToken)
    joinedCircles.value = result.items
  } catch {
    joinedCircles.value = []
  } finally {
    circlesLoading.value = false
  }
}

function toggleCircle(value: string) {
  if (selectedCircleIds.value.includes(value)) {
    selectedCircleIds.value = selectedCircleIds.value.filter((item) => item !== value)
    return
  }
  if (selectedCircleIds.value.length >= 5) {
    uni.showToast({ title: '最多同步到 5 个圈子', icon: 'none' })
    return
  }
  selectedCircleIds.value = [...selectedCircleIds.value, value]
}

function draftKey() { return `tm-community-compose-draft:${editingId.value || 'new'}` }
function restoreDraft() {
  const draft = uni.getStorageSync(draftKey()) as SavedDraft | null
  if (!draft || typeof draft !== 'object') return
  title.value = draft.title ?? title.value
  content.value = draft.content ?? content.value
  contentCursor.value = content.value.length
  categoryCode.value = draft.categoryCode ?? categoryCode.value
  locationName.value = draft.locationName ?? locationName.value
  locationLatitude.value = draft.locationLatitude === undefined ? locationLatitude.value : draft.locationLatitude
  locationLongitude.value = draft.locationLongitude === undefined ? locationLongitude.value : draft.locationLongitude
  visibility.value = draft.visibility ?? visibility.value
  images.value = Array.isArray(draft.images) ? draft.images : images.value
  video.value = draft.video === undefined ? video.value : draft.video
  externalVideoUrl.value = draft.externalVideoUrl ?? externalVideoUrl.value
  videoLinkEditing.value = draft.videoLinkEditing ?? (draft.externalVideoUrl === undefined ? videoLinkEditing.value : Boolean(draft.externalVideoUrl))
  joinTopic.value = draft.joinTopic ?? joinTopic.value
  selectedCircleIds.value = Array.isArray(draft.circleIds) ? draft.circleIds : selectedCircleIds.value
  selectedProduct.value = draft.product === undefined ? selectedProduct.value : (draft.product ?? null)
  submitRequestKey.value = draft.requestKey || submitRequestKey.value
}
function validate() {
  const titleLength = unicodeLength(title.value.trim())
  const contentLength = unicodeLength(content.value.trim())
  const titleRule = publishingRules.value.post.title
  const contentRule = publishingRules.value.post.content
  if (titleLength < titleRule.min_length) return `标题至少需要 ${titleRule.min_length} 个字符`
  if (titleLength > titleRule.max_length) return `标题最多输入 ${titleRule.max_length} 个字符`
  if (contentLength < contentRule.min_length) return `正文至少需要 ${contentRule.min_length} 个字符`
  if (contentLength > contentRule.max_length) return `正文最多输入 ${contentRule.max_length} 个字符`
  if (externalVideoUrl.value.trim() && !safeHttpUrl(externalVideoUrl.value)) return '视频直链仅支持有效的 http/https 地址'
  return ''
}
function persistDraft() {
  uni.setStorageSync(draftKey(), {
    title: title.value,
    content: content.value,
    categoryCode: categoryCode.value,
    locationName: locationName.value,
    locationLatitude: locationLatitude.value,
    locationLongitude: locationLongitude.value,
    visibility: visibility.value,
    images: images.value,
    video: video.value,
    externalVideoUrl: externalVideoUrl.value,
    videoLinkEditing: videoLinkEditing.value,
    joinTopic: joinTopic.value,
    circleIds: selectedCircleIds.value,
    product: selectedProduct.value,
    requestKey: submitRequestKey.value,
    savedAt: Date.now(),
  })
}
function saveDraft() { persistDraft(); uni.showToast({ title: '草稿已保存在本机', icon: 'success' }) }
async function preview() {
  const message = validate()
  if (message) return uni.showToast({ title: message, icon: 'none' })
  previewing.value = true
  await nextTick()
  uni.pageScrollTo({ selector: '.preview-card', offsetTop: -130, duration: 220 })
}
async function openLocationPicker() {
  const itemList = ['地图定位选择', '手动填写位置']
  if (locationName.value || locationLatitude.value !== null || locationLongitude.value !== null) itemList.push('清除位置')
  const action = await uni.showActionSheet({ itemList }).catch(() => null)
  if (!action) return
  if (action.tapIndex === 0) { await pickMapLocation(); return }
  if (action.tapIndex === 1) { locationEditing.value = true; return }
  clearLocation()
}
async function pickMapLocation() {
  // #ifndef MP-WEIXIN
  locationEditing.value = true
  uni.showToast({ title: '当前平台请手动填写位置', icon: 'none' })
  return
  // #endif
  // #ifdef MP-WEIXIN
  try {
    const options: UniApp.ChooseLocationOptions = {}
    const latitude = locationLatitude.value
    const longitude = locationLongitude.value
    if (latitude !== null && longitude !== null) {
      options.latitude = latitude!
      options.longitude = longitude!
    }
    const picked = await uni.chooseLocation(options)
    locationName.value = (picked.name.trim() || picked.address.trim() || '已选位置').slice(0, 80)
    locationLatitude.value = picked.latitude
    locationLongitude.value = picked.longitude
    locationEditing.value = false
  } catch (error) {
    const message = String((error as { errMsg?: unknown } | null)?.errMsg || '')
    if (/cancel/i.test(message)) return
    if (/auth deny|auth denied|authorize denied|user denied|permission denied/i.test(message)) {
      const guide = await uni.showModal({ title: '需要位置权限', content: '请在设置中允许使用位置，再重新进行地图选点；也可以选择手动填写。', confirmText: '去设置', cancelText: '手动填写' }).catch(() => null)
      if (guide?.confirm) uni.openSetting({ fail: () => uni.showToast({ title: '无法打开设置，请手动填写位置', icon: 'none' }) })
      else if (guide) locationEditing.value = true
      return
    }
    uni.showToast({ title: '地图选点失败，可重试或手动填写', icon: 'none' })
  }
  // #endif
}
function clearLocation() {
  locationName.value = ''
  clearLocationCoordinates()
  locationEditing.value = false
}
function clearLocationCoordinates() {
  locationLatitude.value = null
  locationLongitude.value = null
}
async function selectVisibility() {
  const action = await uni.showActionSheet({ itemList: visibilityOptions.value.map(item => item.label) }).catch(() => null)
  if (!action) return
  visibility.value = visibilityOptions.value[action.tapIndex]?.value || 'public'
}
async function addImage() {
  if (!auth.accessToken || uploading.value || images.value.length >= 9) return
  uploadError.value = ''
  try {
    // 先选图再进入上传态：取消选图不会把页面卡在「上传中…」。
    const path = await choosePrivateImage()
    uploading.value = true
    const uploaded = await uploadPrivateImagePath(auth.accessToken, 'community', path)
    images.value.push({ fileId: uploaded.fileId, previewUrl: uploaded.previewUrl })
  }
  catch (error) { uploadError.value = errorMessage(error) }
  finally { uploading.value = false }
}
function removeImage(fileId: string) { images.value = images.value.filter(item => item.fileId !== fileId) }
async function addVideo() {
  if (!auth.accessToken || uploading.value) return
  uploading.value = true; videoUploadError.value = ''
  try {
    const uploaded = await chooseAndUploadPrivateVideo(auth.accessToken)
    video.value = { fileId: uploaded.fileId, previewUrl: uploaded.previewUrl }
    externalVideoUrl.value = ''
    videoLinkEditing.value = false
  } catch (error) { videoUploadError.value = errorMessage(error) }
  finally { uploading.value = false }
}
function showVideoLinkInput() {
  if (uploading.value) return
  video.value = null
  videoLinkEditing.value = true
  videoUploadError.value = ''
}
function removeVideo() {
  if (uploading.value) return
  video.value = null
  externalVideoUrl.value = ''
  videoLinkEditing.value = false
  videoUploadError.value = ''
}
function trackContentCursor(event: Event) {
  const nextCursor = Number((event as unknown as TextareaEvent).detail?.cursor)
  if (Number.isFinite(nextCursor) && nextCursor >= 0) contentCursor.value = nextCursor
}
function toggleEmojiPicker() {
  emojiVisible.value = !emojiVisible.value
  if (emojiVisible.value) uni.hideKeyboard()
}
function insertContentEmoji(emoji: string) {
  const maxLength = publishingRules.value.post.content.max_length
  const result = insertTextAtCursor(content.value, emoji, contentCursor.value, maxLength)
  if (!result.changed) return uni.showToast({ title: `正文最多输入 ${maxLength} 个字符`, icon: 'none' })
  content.value = result.value
  contentCursor.value = result.cursor
}
async function submit() {
  if (submitting.value || uploading.value) return
  const message = validate()
  if (message) return uni.showToast({ title: message, icon: 'none' })
  if (!auth.isAuthenticated) return redirectToLogin()
  submitting.value = true; submitError.value = ''
  const targetCircleIds = circleId.value ? [circleId.value] : selectedCircleIds.value
  const payload: CommunityPostPayload = {
    title: title.value.trim(),
    content: content.value.trim(),
    category_code: categoryCode.value,
    topic_id: !editingId.value && joinTopic.value && currentTopic.value ? currentTopic.value.id : null,
    circle_id: !editingId.value && targetCircleIds.length ? targetCircleIds[0]! : null,
    circle_ids: !editingId.value ? targetCircleIds : undefined,
    location_name: locationName.value.trim() || null,
    visibility: visibility.value,
    location_latitude: locationLatitude.value,
    location_longitude: locationLongitude.value,
    image_file_ids: images.value.map(item => item.fileId),
    video_file_id: video.value?.fileId || null,
    external_video_url: video.value ? null : safeHttpUrl(externalVideoUrl.value) || null,
    product_public_id: selectedProduct.value?.id || null,
  }
  try {
    // 发布前先完成社区订阅授权，额度留给后续他人评论/回复时的推送提醒。
    await requestCommunitySubscriptionAndWait(auth.accessToken, auth.user?.id)
    const post = editingId.value ? await updateCommunityPost(auth.accessToken, editingId.value, payload) : await createCommunityPost(auth.accessToken, payload, submitRequestKey.value)
    uni.removeStorageSync(draftKey())
    uni.showToast({ title: post.status === 'published' ? '发布成功' : '内容已提交审核', icon: 'success' })
    setTimeout(goBack, 600)
  } catch (error) {
    const reason = errorMessage(error)
    submitError.value = reason
    // 失败必须立刻弹出醒目的提示，避免用户只看到页面底部不显眼的错误块、误以为“发布卡住了”。
    // 内容安全拦截等业务错误会带较长中文原因，用 modal 完整展示（toast 长文案会被截断）。
    uni.showModal({ title: '发布未成功', content: reason, showCancel: false, confirmText: '我知道了' })
    persistDraft()
    submitting.value = false
  }
}
function goBack() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/community/index' })
}
function categoryTip(code: CommunityCategory['code']) { return ({ experience: '经历与复盘', guide: '方法与步骤', question: '问题与求助', showcase: '作品与成果' } as Record<CommunityCategory['code'], string>)[code] }
function productCoverUrl(url: string | null | undefined) {
  if (!url) return ''
  if (/^(https?:|data:|blob:)/i.test(url) || url.startsWith('/api/')) return url
  return apiUrl(url.startsWith('/') ? url : `/${url}`)
}
function productCardDisabled() { return !auth.isAuthenticated }
async function openProductPicker() {
  if (!auth.isAuthenticated) return redirectToLogin()
  uni.navigateTo({
    url: '/pages/community-product-picker/index',
    events: {
      select: (picked: CommunityShareableProduct) => {
        selectedProduct.value = {
          id: picked.id,
          name: picked.name,
          cover_url: picked.cover_url,
          price_amount: picked.price_amount,
          store_id: picked.store_id,
          store_name: picked.store_name,
        }
      },
    },
  })
}
function clearProduct() { selectedProduct.value = null }
function errorMessage(error: unknown) { return error instanceof Error ? error.message : '操作失败，请稍后重试。' }
</script>

<style scoped>
@import "../community/community.css";

.page{min-height:100vh;padding-bottom:180rpx;background:#F4F6F4;color:#191B1F}
.subnav{display:flex;align-items:center;height:88rpx;padding:0 16rpx;background:#fff}
.nav-back{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;margin:0;padding:0;color:#191B1F;font-size:40rpx;line-height:60rpx}
.nav-back::after{border:0}
/* #ifdef MP-WEIXIN */
/* 小程序原生导航栏已有返回键，页内返回键保留占位但不再显示，避免出现两个返回按钮 */
.nav-back{visibility:hidden}
/* #endif */
.nav-title{flex:1;font-size:32rpx;font-weight:700;text-align:center}
.nav-draft{display:flex;align-items:center;justify-content:center;height:68rpx;margin:0;padding:0 10rpx;color:#767C85;font-size:26rpx}
.nav-draft::after{border:0}
.nav-draft[disabled]{opacity:.5}
.card{margin:20rpx 24rpx 0;padding:28rpx;border-radius:32rpx;background:#fff}
.field-head{display:flex;align-items:center;justify-content:space-between;font-size:28rpx;font-weight:700}
.field-count{color:#AEB3BB;font-size:22rpx;font-weight:400}
.title-input{height:88rpx;color:#191B1F;font-size:32rpx;font-weight:700}
.divider{height:1rpx;margin:16rpx 0;background:#F5F6F6}
.chip-pick{display:flex;flex-wrap:wrap;gap:14rpx;margin-top:18rpx}
.chip-pick text{padding:14rpx 26rpx;border-radius:14rpx;background:#F2F4F3;color:#767C85;font-size:26rpx}
.chip-pick text.on{background:#E7F9EF;color:#08A152;font-weight:700;box-shadow:inset 0 0 0 2rpx #0BBF63}
.content-input{width:100%;height:320rpx;margin-top:14rpx;color:#191B1F;font-size:28rpx;line-height:1.7}
.editor-tools{display:flex;align-items:center;gap:14rpx;margin-top:14rpx}
.editor-tools>text{color:#AEB3BB;font-size:22rpx}
.emoji-toggle{display:flex;align-items:center;justify-content:center;width:64rpx;height:58rpx;flex:none;margin:0;padding:0;border:1rpx solid #EDEFEF;border-radius:16rpx;background:#F7F9F8;color:#08A152;font-size:30rpx;line-height:56rpx}
.emoji-toggle::after{border:0}
.emoji-toggle.active{border-color:#0BBF63;background:#E7F9EF}
.media-head{display:flex;align-items:center;justify-content:space-between}
.media-title,.media-sub{display:block}
.media-title{font-size:28rpx;font-weight:700}
.media-sub{margin-top:6rpx;color:#AEB3BB;font-size:22rpx}
.upload-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14rpx;margin-top:20rpx}
.upload-item,.upload-add{position:relative;height:200rpx;overflow:hidden;border-radius:20rpx}
.upload-item{background:#F7F9F8}
.upload-item image{width:100%;height:100%}
.upload-placeholder,.upload-add{display:flex;flex-direction:column;align-items:center;justify-content:center}
.upload-placeholder{width:100%;height:100%;color:#767C85}
.upload-placeholder text{font-size:24rpx;font-weight:700}
.upload-placeholder small{margin-top:6rpx;font-size:20rpx}
.upload-remove{position:absolute;top:10rpx;right:10rpx;display:flex;align-items:center;justify-content:center;width:40rpx;height:40rpx;border-radius:50%;background:rgba(23,26,23,.6);color:#fff;font-size:26rpx}
.upload-add{border:2rpx dashed #D7DBD8;background:#F7F9F8;color:#AEB3BB}
.upload-plus{font-size:40rpx}
.upload-add small{margin-top:6rpx;font-size:20rpx}
.inline-error{display:flex;justify-content:space-between;gap:16rpx;margin-top:16rpx;color:#FF3B30;font-size:24rpx}
.inline-error text:last-child{flex:none;color:#08A152;font-weight:700}
.upload-add.disabled,.video-source.disabled{opacity:.5}
.video-source-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14rpx;margin-top:20rpx}
.video-source{display:flex;flex-direction:column;align-items:center;justify-content:center;height:140rpx;border:2rpx dashed #D7DBD8;border-radius:20rpx;background:#F7F9F8;color:#AEB3BB}
.video-source small{margin-top:6rpx;font-size:22rpx}
.editor-video,.preview-video{display:block;width:100%;height:360rpx;margin-top:20rpx;border-radius:20rpx;background:#111}
.video-saved{display:flex;flex-direction:column;align-items:center;justify-content:center;height:200rpx;margin-top:20rpx;border-radius:20rpx;background:#F7F9F8;color:#767C85}
.video-saved small{margin-top:6rpx;color:#AEB3BB;font-size:20rpx}
.video-url-input{box-sizing:border-box;width:100%;height:76rpx;margin-top:16rpx;padding:0 20rpx;border:1rpx solid #EDEFEF;border-radius:16rpx;background:#F7F9F8;font-size:24rpx}
.video-url-error{display:block;margin-top:10rpx;color:#FF3B30;font-size:22rpx}
.video-actions{display:flex;gap:14rpx;margin-top:16rpx}
.video-actions button{flex:1;height:64rpx;margin:0;padding:0;border:1rpx solid #EDEFEF;border-radius:999rpx;background:#F2F4F3;color:#767C85;font-size:24rpx;line-height:62rpx}
.video-actions button::after{border:0}
.video-actions button[disabled]{opacity:.5}
.product-card{margin:20rpx 24rpx 0;padding:24rpx;border-radius:32rpx;background:#fff}
.product-card-head{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:16rpx}
.product-card-title{font-size:28rpx;font-weight:700;color:#191b1f}
.product-card-sub{font-size:22rpx;color:#aeb3bb}
.product-card-add{display:flex;align-items:center;justify-content:center;gap:12rpx;height:96rpx;background:#f2fbf6;border:2rpx dashed #0bbf63;border-radius:24rpx;color:#08a152;font-size:26rpx}
.product-card-add .add-ic{font-size:40rpx;font-weight:700}
.product-card-picked{position:relative;display:flex;align-items:center;gap:20rpx;padding:16rpx;border-radius:24rpx;background:#fafcf8;border:2rpx solid #edefef}
.picked-cover{width:112rpx;height:112rpx;border-radius:16rpx;background:#eef0ee;flex:none}
.picked-cover-placeholder{display:flex;align-items:center;justify-content:center;font-size:48rpx;background:linear-gradient(135deg,#ffe4cc,#ffd0a8)}
.picked-info{flex:1;min-width:0}
.picked-name{display:block;font-size:26rpx;font-weight:700;color:#191b1f;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.picked-store{display:block;font-size:22rpx;color:#767c85;margin-top:4rpx}
.picked-price{display:block;font-size:28rpx;font-weight:800;color:#f2620a;margin-top:6rpx}
.picked-change{width:60rpx;height:60rpx;line-height:60rpx;text-align:center;font-size:24rpx;color:#08a152;background:#f2fbf6;border-radius:50%;flex:none}
.picked-remove{position:absolute;top:-16rpx;right:-16rpx;width:44rpx;height:44rpx;line-height:40rpx;text-align:center;color:#fff;background:#767c85;border-radius:50%;font-size:32rpx;font-weight:700;box-shadow:0 2rpx 8rpx rgba(0,0,0,.1)}
.form-card{margin:20rpx 24rpx 0;padding:4rpx 28rpx;border-radius:32rpx;background:#fff}
.frow{display:flex;align-items:center;gap:20rpx;min-height:104rpx;padding:24rpx 0;border-bottom:1rpx solid #F5F6F6}
.frow:last-child{border-bottom:0}
.frow-ic{display:flex;align-items:center;justify-content:center;width:56rpx;height:56rpx;flex:none;border-radius:16rpx;font-size:26rpx;font-weight:800}
.frow-ic.green{background:#E7F9EF;color:#08A152}
.frow-ic.orange{background:#FFF2E5;color:#F2620A}
.frow-ic.blue{background:#EAF2FF;color:#3B82F6}
.frow-main{min-width:0}
.frow-val{font-size:28rpx;color:#191B1F}
.frow-sub{display:block;margin-top:4rpx;color:#AEB3BB;font-size:20rpx;line-height:1.4}
.frow-val.topic{color:#08A152;font-weight:700}
.frow-val.dim{color:#AEB3BB}
.spacer{flex:1}
.circle-picker{padding:0 0 24rpx}
.circle-hint{display:block;color:#AEB3BB;font-size:22rpx;line-height:1.5}
.circle-chips{display:flex;flex-wrap:wrap;gap:12rpx}
.circle-chip{padding:12rpx 22rpx;border-radius:999rpx;background:#F2F4F3;color:#767C85;font-size:24rpx}
.circle-chip.on{background:#E7F9EF;color:#08A152;font-weight:700;box-shadow:inset 0 0 0 2rpx #0BBF63}
.frow-arrow{color:#AEB3BB;font-size:30rpx}
.frow-clear{display:flex;align-items:center;justify-content:center;width:44rpx;height:44rpx;border-radius:50%;background:#F2F4F3;color:#767C85;font-size:26rpx}
.topic-check{display:flex;align-items:center;justify-content:center;width:44rpx;height:44rpx;flex:none;border:2rpx solid #D7DBD8;border-radius:50%;background:#fff;color:#fff;font-size:26rpx;font-weight:900}
.topic-check.on{border-color:#0BBF63;background:#0BBF63}
.loc-edit{padding:0 0 20rpx;border-bottom:1rpx solid #F5F6F6}
.loc-edit input{height:72rpx;padding:0 24rpx;border-radius:999rpx;background:#F4F8F5;font-size:26rpx}
.reward-card{display:flex;align-items:center;gap:20rpx;margin:20rpx 24rpx 0;padding:24rpx 28rpx;border-radius:32rpx;background:#fff}
.reward-ic{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;flex:none;border-radius:20rpx;background:#FFF2E5;color:#F2620A;font-size:28rpx;font-weight:800}
.reward-copy{min-width:0;flex:1;color:#767C85;font-size:24rpx;line-height:1.5}
.reward-strong{color:#F2620A;font-weight:800}
.guidance{margin:20rpx 24rpx 0;padding:26rpx 28rpx;border-radius:32rpx;background:#fff}
.guidance-title{display:block;margin-bottom:14rpx;font-size:28rpx;font-weight:700}
.guidance>view{display:flex;align-items:flex-start;gap:12rpx;margin-top:10rpx;color:#767C85;font-size:24rpx;line-height:1.55}
.check{color:#0BBF63;font-weight:900}
.preview-head{display:flex;align-items:center;justify-content:space-between;font-size:28rpx;font-weight:700}
.preview-edit{color:#08A152;font-size:24rpx}
.preview-category{display:block;margin-top:18rpx;color:#08A152;font-size:24rpx;font-weight:700}
.preview-title{display:block;margin-top:10rpx;font-size:32rpx;font-weight:800}
.preview-content{display:block;margin-top:12rpx;color:#3A3D43;font-size:26rpx;line-height:1.75;white-space:pre-wrap;word-break:break-word}
.content-link{color:#1677FF;text-decoration:underline;word-break:break-all}
.preview-meta{display:block;margin-top:14rpx;color:#767C85;font-size:22rpx}
.preview-images{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10rpx;margin-top:18rpx}
.preview-images image{width:100%;height:160rpx;border-radius:16rpx}
.preview-video-saved{height:160rpx}
.review-alert,.submit-error{margin:20rpx 24rpx 0;padding:24rpx 28rpx;border-radius:24rpx;background:#FFEEEA;color:#FF3B30;font-size:24rpx;line-height:1.55}
.review-alert text,.submit-error text{display:block}
.review-alert text:first-child,.submit-error text:first-child{font-weight:800}
.submit-error text:last-child{margin-top:6rpx;color:#767C85}
.state-card{margin:20rpx 24rpx 0;padding:90rpx 40rpx;border-radius:32rpx;background:#fff;text-align:center}
.state-spinner{width:56rpx;height:56rpx;margin:0 auto;border:6rpx solid #E7F9EF;border-top-color:#0BBF63;border-radius:50%;animation:cc-spin .8s linear infinite}
.state-title{display:block;font-size:30rpx;font-weight:700}
.state-copy{display:block;margin-top:14rpx;color:#767C85;font-size:24rpx;line-height:1.6}
.error-card .state-title{color:#FF3B30}
.btn-main{height:80rpx;margin:32rpx auto 0;padding:0 48rpx;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:28rpx;font-weight:700;line-height:80rpx}
.btn-main::after{border:0}
.action-bar{position:fixed;z-index:20;right:0;bottom:0;left:0;display:flex;gap:16rpx;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));border-top:1rpx solid #EDEFEF;background:#fff}
.action-bar button{height:84rpx;margin:0;border-radius:999rpx;font-size:28rpx;font-weight:700;line-height:84rpx}
.action-bar button::after{border:0}
.action-bar button[disabled]{opacity:.5}
.ab-ghost{flex:.7;border:1rpx solid #EDEFEF;background:#F2F4F3;color:#767C85}
.ab-main{flex:1.4;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;box-shadow:0 12rpx 28rpx rgba(11,191,99,.3)}
@keyframes cc-spin{to{transform:rotate(360deg)}}


.post-form .green-top{position:sticky;top:0;z-index:6;min-height:calc(210rpx + env(safe-area-inset-top));padding-top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px))}
.post-form .green-tabs{z-index:7}
.post-form .editor-tools .emoji-toggle{display:flex;align-items:center;font-size:26rpx;gap:12rpx}
.post-form .emoji-toggle .ci,.post-form .video-source+.video-source .ci{color:#606969}
.post-form .media-card .upload-add small,.post-form .media-card .video-source small{font-size:25rpx;margin-top:0}
.post-form .media-card .upload-add{height:140rpx;gap:8rpx}
.post-form .media-card .video-source:first-child small{color:#007331;font-weight:650}
.post-form .media-card .video-source+.video-source{border:1rpx solid #dce3e1;background:#f7f8fa}
.post-form .form-card .circle-chips{display:grid;grid-template-columns:1fr;gap:10rpx}
.post-form .circle-chips .circle-chip{display:flex;align-items:center;gap:16rpx;border-radius:16rpx;padding:15rpx 20rpx;color:#18291f;background:#f7f8f9;border:1rpx solid #e1e5e3;font-size:26rpx}
.pick-box{vertical-align:middle;margin-right:12rpx;display:inline-flex;width:28rpx;height:28rpx;align-items:center;justify-content:center;border:2rpx solid #839089;border-radius:7rpx}
.on .pick-box{color:white;background:#009847;border-color:#009847}
.post-form .form-card .frow-val,.category-summary{font-size:28rpx;font-weight:700;color:#121c17}
.post-form .form-card .frow-sub{color:#48554e;font-size:23rpx}
.post-form .reward-card{margin:0 32rpx 20rpx;padding:17rpx 24rpx;gap:22rpx}
.post-form .reward-card .reward-ic{color:white;background:linear-gradient(#ffca17,#f68a02);border:7rpx solid #ffe48b;border-radius:50%;font-size:40rpx;width:60rpx;height:60rpx}
.post-form .reward-card .reward-copy{font-size:27rpx;font-weight:700;color:#231d12}
.post-form .reward-copy .reward-strong{font-size:34rpx;color:#fc7100}
.once{display:block;font-size:23rpx;font-weight:400}
.post-form .guidance{background:white;margin:0 32rpx;padding:0}
.post-form .guidance>view{background:#e6f9ed;padding:7rpx 22rpx;margin:0;font-size:25rpx}
.post-form .guidance>view:first-of-type{border-radius:20rpx 20rpx 0 0;padding-top:18rpx}
.post-form .guidance>view:last-child{border-radius:0 0 20rpx 20rpx;padding-bottom:18rpx}
.post-form .guidance .check,.post-form .guidance-title .ci{color:#00943d}
.post-form .guidance .guidance-title{font-size:29rpx}
.category-summary{display:flex;align-items:center;gap:14rpx;margin:22rpx 32rpx;border-block:1rpx solid #e7eeea;padding:21rpx 0}
.post-form .action-bar{display:grid;grid-template-columns:1fr 1fr 1.3fr;gap:14rpx}
.post-form .action-bar button{width:100%;padding:0;font-size:30rpx;box-shadow:none}
.post-form .action-bar .ab-ghost{border-radius:32rpx}

</style>
