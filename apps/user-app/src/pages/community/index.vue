<template>
  <view class="page community-green wall-green" :class="{ 'style-v2': isStyleV2 }" :style="topSafeAreaStyle">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_community" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view :class="{ 'wall-dock': !hasPageHero }">
    <view v-if="!hasPageHero" class="green-top wall-head">
      <text class="green-heading">校园墙</text>
      <view class="wall-actions">
        <view class="wall-search" aria-label="搜索帖子" @click="openSearch"><image src="/static/icons/icon-search.svg" mode="aspectFit" /></view>
        <button class="icon-action has-dot" aria-label="社区消息" @click="openTarget('messages')">
          <image class="wall-bell" src="/static/icons/circle/bell-ink.png" mode="aspectFit"/>
        </button>

      </view>
    </view>

    <!-- 微信一次性订阅每次只能推送 1 条，额度用完时引导用户再次授权 -->
    <!-- #ifdef MP-WEIXIN -->
    <view v-if="showReminderBanner" class="reminder-banner">
      <text class="reminder-text">开启微信提醒，帖子审核通过、收到评论或回复时第一时间通知你</text>
      <text class="reminder-action" @click="enableReminder">{{ reminderOpening ? '开启中…' : '开启' }}</text>
    </view>
    <!-- #endif -->

    <view v-if="searching" class="search-panel" @click="focusSearch">
      <input v-model="keyword" confirm-type="search" :focus="searchFocused" placeholder="搜索当前列表的标题、正文或同学" @blur="searchFocused = false" @confirm="searching = false" />
      <text @click="clearSearch">{{ keyword ? '清空' : '取消' }}</text>
    </view>

    <!-- 主信息流 Tab：关注 / 发现 / 附近 / 精选 -->
    <view class="feed-tabs">
      <view
        v-for="tab in feedTabs"
        :key="tab.code"
        :class="['feed-tab', { active: activeView === 'square' && activeFeed === tab.code }]"
        @click="switchFeed(tab.code)"
      >{{ tab.label }}</view>
      <view :class="['feed-tab', 'mine-tab', { active: activeView === 'mine' }]" @click="switchView('mine')">我的</view>
    </view>

    </view>
    <scroll-view v-if="activeView === 'square'" class="sticky-bar" scroll-x :show-scrollbar="false" enhanced :bounces="false">
      <view class="category-row"><text v-if="activeFeed === 'discover'" class="category-caption">分类</text>
        <template v-if="activeFeed === 'discover'">
          <view :class="['category-tab', { active: !activeCategory }]" @click="selectCategory('')">全部</view>
          <view v-for="category in categories" :key="category.code" :class="['category-tab', { active: activeCategory === category.code }]" @click="selectCategory(category.code)">{{ category.label }}</view>
        </template>
        <view v-else class="feed-hint">{{ feedHint }}</view>
      </view>
    </scroll-view>

    <scroll-view v-if="activeView === 'square' && activeFeed === 'discover'" class="tool-scroll" scroll-x :show-scrollbar="false" enhanced :bounces="false">
      <view class="tool-row">
        <view class="tool-chip guide-chip" @click="openTarget('legal')">
          <image class="guide-art" :src="mineArtwork.push_team" mode="aspectFit" />
          <view class="chip-copy"><text class="chip-title">文明公约</text><text class="chip-sub">发布前必读</text></view>
        </view>
        <view v-for="topic in hotTopics" :key="topic.id" class="tool-chip hot-chip" @click="openTarget(topic.target)">
          <text class="chip-icon hot-icon">#</text>
          <view class="chip-copy"><text class="chip-title hot-title">{{ topic.label.replace(/^#/, '') }}</text></view>
        </view>
        <view v-for="(entry, index) in quickEntries" :key="entry.id || index" class="tool-chip" @click="openTarget(entry.target)">
          <view class="chip-icon quick-icon" :style="quickStyle(entry, index)"><image v-if="entry.icon_url" :src="communityHomeAssetUrl(entry.icon_url)" mode="aspectFit" /><text v-else>{{ fallbackQuickIcon(index) }}</text></view>
          <view class="chip-copy"><text class="chip-title">{{ entry.label }}</text><text class="chip-sub">{{ entry.description || fallbackQuickSubtitle(index) }}</text></view>
        </view>
      </view>
    </scroll-view>

    <DecorationRenderer
      v-if="decoration.sections.length"
      :page="decoration"
      @navigate="handleDecorationLink"
      @search="openSearch"
    />

    <template v-if="activeView === 'square'">
      <view v-if="!keyword && activeFeed === 'discover'" class="wall-shortcuts">
        <view @click="openTarget('/pages/circles/index?from=community')"><image class="shortcut-icon" :src="mineArtwork['circles']" mode="aspectFit" />校园圈子</view>
        <view @click="switchView('mine')"><image class="shortcut-icon" :src="mineArtwork['community-post']" mode="aspectFit" />我的发布</view>
        <view @click="openTarget('activities')"><image class="shortcut-icon" :src="mineArtwork['community-group']" mode="aspectFit" />组团大厅</view>
      </view>
      <view v-else-if="keyword.trim()" class="search-summary">
        <view @click="openSearch"><text>“{{ keyword.trim() }}”</text> · 已找到 {{ feedPosts.length }} 条</view>
        <text @click="resetSearch">清除搜索</text>
      </view>
      <view v-else class="feed-heading">
        <view class="feed-heading-left">
          <text class="search-glyph" @click="openSearch">⌕</text>
          <view><text class="feed-title">{{ keyword ? '搜索结果' : feedHeadingTitle }}</text><text class="feed-copy">{{ feedHeadingCopy }}</text></view>
        </view>
        <view class="feed-heading-links">
          <text class="group-link" @click="switchView('mine')">我的发布</text>
          <text class="group-link" @click="openTarget('activities')">组团大厅 ›</text>
        </view>
      </view>

      <view v-if="publicError && !posts.length" class="state-card error-card">
        <view class="state-illustration">!</view><text class="state-title">内容暂时走丢了</text><text class="state-copy">{{ publicError }}</text><button @click="refreshSquare">重新加载</button>
      </view>
      <view v-else-if="loadingPublic && !posts.length" class="skeleton-list"><view v-for="index in 3" :key="index" class="post-card skeleton-card tm-skeleton" /></view>
      <template v-else>
        <view v-if="sponsoredAd && !keyword && activeFeed === 'discover'" class="sponsored-card">
          <view class="sponsored-head">
            <text class="sponsored-badge">推广</text>
            <text class="sponsored-section">{{ sponsoredAd.section === 'business_promotion' ? '业务推广' : sponsoredAd.section }}</text>
          </view>
          <text class="sponsored-content">{{ sponsoredAd.content }}</text>
          <view v-if="sponsoredAd.images.length" class="sponsored-images">
            <image
              v-for="(image, imageIndex) in sponsoredAd.images.slice(0, 3)"
              :key="`${imageIndex}-${image}`"
              :src="communityHomeAssetUrl(image)"
              mode="aspectFill"
              @click="previewSponsoredImages(imageIndex)"
            />
          </view>
        </view>

        <view v-for="post in feedPosts" :key="post.id" :class="['post-card', { 'post-pinned': isPinnedPost(post.id) }]">
          <view class="post-head">
            <view class="author-row" @click="openUserProfile(post.author.id)">
              <view class="author-avatar">
                <image v-if="post.author.avatar_url" :src="post.author.avatar_url" mode="aspectFill" />
                <text v-else>{{ avatarText(post.author.nickname) }}</text>
              </view>
              <view class="author-info">
                <view class="author-name-row">
                  <text class="author-name">{{ post.author.nickname }}</text>
                  <text v-if="post.author.verified" class="verified-badge">校园认证</text>
                  <text v-if="post.author.is_talent" class="talent-badge">达人</text>
                  <text v-if="isPinnedPost(post.id)" class="pin-flag">置顶</text>
                  <text v-if="post.product?.id" class="goods-flag">好物</text>
                </view>
                <text v-if="!post.product?.id" class="topic-prefix">#{{ post.category_label }}</text><text v-if="post.location_name || post.author.campus_name" class="post-time">{{ formatRelativeTime(post.published_at || post.created_at) }}<text v-if="post.location_name || post.author.campus_name"> · {{ post.location_name || post.author.campus_name }}</text></text>
              </view>
            </view>
            <view class="head-right">
              <button
                v-if="followEnabled && !post.author.is_self && post.author.id"
                :class="['follow-btn', { followed: post.author.is_followed }]"
                :disabled="followLoadingId === post.id"
                @click="toggleFollow(post)"
              >{{ post.author.is_followed ? '已关注' : '＋ 关注' }}</button>
              <text v-if="post.product?.id || postVideoUrl(post)" class="more" @click="report('post', post.id)">•••</text>
            </view>
          </view>
          <text class="post-title" @click="openPost(post.id)">{{ post.title }}</text>
          <view :class="['post-content', { collapsed: !isExpanded(post.id) }]" @click="openPost(post.id)"><template v-for="(segment, index) in splitContentByUrl(post.content)" :key="`${segment.type}-${index}`"><text v-if="segment.type === 'url'" class="content-link" @click.stop="openExternalLink(segment.value)">{{ segment.value }}</text><text v-else>{{ segment.value }}</text></template></view>
          <text v-if="unicodeLength(post.content) > 92" class="expand-link" @click="toggleExpanded(post.id)">{{ isExpanded(post.id) ? '收起' : '展开全文' }}</text>
          <view v-if="postImages(post).length" :class="['media-grid', `count-${Math.min(postImages(post).length, 3)}`]">
            <image v-for="(attachment, imageIndex) in postImages(post).slice(0, 6)" :key="attachment.file_id" class="post-image" :src="communityAttachmentUrl(attachment)" mode="aspectFill" @click="previewPostImages(post, imageIndex)" />
          </view>
          <CommunityPostVideo v-if="postVideoUrl(post)" class="post-video" :src="postVideoUrl(post)" />
          <view v-if="post.product?.id" :class="['goods-chip', { disabled: !post.product.available }]" @click.stop="openProductFromList(post.product)">
            <image v-if="post.product.cover_url" class="goods-chip-cover" :src="goodsCoverUrl(post.product.cover_url)" mode="aspectFill" />
            <view v-else class="goods-chip-placeholder"><text class="ci ci-bag" /></view>
            <text class="goods-chip-name">{{ post.product.name }}</text>
            <text class="goods-chip-price">¥{{ formatYuan(post.product.price_amount) }}</text>
            <text v-if="post.product.available" class="goods-chip-buy">购买</text>
            <text v-else class="goods-chip-buy goods-chip-buy-disabled">下架</text>
          </view>
          <view v-if="post.location_name" class="loc-chip"><text class="loc-pin">⌖</text><text>{{ post.location_name }}</text></view>
          <view class="post-meta" :class="{ 'standard-meta': !post.product?.id && !postVideoUrl(post) }">
            <view class="meta-left">
              <text @click="toggleComments(post)"><text class="ci ci-chat" />评论 {{ post.comment_count }}</text>
              <text :class="{ liked: post.liked_by_me }" @click="toggleLike(post)"><text class="ci ci-like" /> {{ post.like_count || 0 }}</text>
              <text :class="{ favored: post.favorited_by_me }" @click="toggleFavorite(post)"><text class="ci ci-star" />收藏 {{ post.favorite_count || 0 }}</text>
            </view>
            <!-- #ifdef MP-WEIXIN -->
            <button class="share-btn" open-type="share" :data-post-id="post.id" aria-label="分享"><text class="ci ci-share" /></button>
            <text v-if="!post.product?.id && !postVideoUrl(post)" class="more" @click="report('post', post.id)">•••</text>
            <!-- #endif -->
            <!-- #ifndef MP-WEIXIN -->
            <text v-if="!post.product?.id && !postVideoUrl(post)" class="more" aria-label="更多操作" @click="postOptions(post)">•••</text>
            <text v-else class="share-glyph" aria-label="分享" @click="sharePost(post)"><text class="ci ci-share" />分享</text>
            <!-- #endif -->
          </view>
          <view v-if="openedPostId === post.id" class="comments-panel">
            <view class="comment-compose" @click="openCommentComposer(post)">友善评论，说说你的想法…</view>
            <view v-if="commentsLoading" class="comments-state">评论加载中…</view>
            <view v-else-if="commentsError" class="comments-state error"><text>{{ commentsError }}</text><text @click="loadComments(post.id)">重试</text></view>
            <view v-else-if="!comments.length" class="comments-state">还没有评论，来坐第一排吧。</view>
            <view v-for="item in comments" v-else :key="item.id" :class="['comment-row', { 'reply-row': item.parent_comment_id }]">
              <view class="comment-avatar" @click="openUserProfile(item.author.id)">{{ avatarText(item.author.nickname) }}</view>
              <view class="comment-main"><text class="comment-author" @click="openUserProfile(item.author.id)">{{ item.author.nickname }}<text v-if="item.parent_comment_id" class="comment-reply-target"> 回复 @{{ parentCommentAuthor(item) }}</text></text><text class="comment-content">{{ item.content }}</text><view><text v-if="!item.parent_comment_id" @click="openCommentComposer(post, item)">回复</text><text v-if="auth.user?.id !== item.author.id" @click="report('comment', item.id)">举报</text></view></view>
            </view>
          </view>
        </view>

        <view v-if="!feedPosts.length" class="state-card">
          <template v-if="keyword.trim()">
            <text class="state-title">{{ hasMore ? '已加载的动态中暂无匹配' : '当前列表中没有匹配的动态' }}</text>
            <text class="state-copy">换个关键词，或清除搜索查看全部动态。</text>
          </template>
          <template v-else-if="activeFeed === 'following'">
            <view class="state-illustration">＋</view>
            <text class="state-title">关注后，TA 的新动态会出现在这里</text>
            <text class="state-copy">去发现页关注有趣的同学，第一时间收到校园新鲜事。</text>
            <button @click="switchFeed('discover')">去发现同学</button>
          </template>
          <template v-else-if="activeFeed === 'nearby'">
            <view class="state-illustration">⌖</view>
            <text class="state-title">{{ strictCampus ? '本校暂无附近动态' : '附近暂时没有同校动态' }}</text>
            <text class="state-copy">{{ strictCampus ? '发布第一条动态，让本校同学看见你。' : '成为这栋楼第一个分享的人，让附近的同学看见你。' }}</text>
            <text v-if="strictCampus" class="strict-note">严格校区模式：仅展示本校同学的内容</text>
            <button v-if="modules.isEnabled('module_community_post')" @click="openCompose(activeCategory || undefined)">发布附近第一条</button>
          </template>
          <template v-else>
            <image class="wall-letter" src="/static/community-ui/wall-letter.svg" mode="aspectFit" />
            <text class="state-title">{{ strictCampus ? '本校暂无动态' : '这里还没有动态' }}</text>
            <text class="state-copy">{{ strictCampus ? '发布第一条动态，让本校同学看见你。' : '晒晒校园新鲜事，或向同学们提个问题。' }}</text>
            <text v-if="strictCampus" class="strict-note">严格校区模式：仅展示本校同学的内容</text>
            <button v-if="modules.isEnabled('module_community_post')" @click="openCompose(activeCategory || undefined)">发布第一条动态</button>
          </template>
        </view>
        <button v-if="hasMore" class="load-more" :loading="loadingMore" :disabled="loadingMore" @click="loadMore(false)">{{ loadingMore ? '加载中…' : keyword.trim() ? '加载下一页并继续查找' : manualHistory ? '查看更早的动态' : '加载更多校园动态' }}</button>
        <text v-else-if="feedPosts.length && !keyword.trim()" class="list-end">到底啦 · 先去校园里逛逛吧</text>
      </template>
    </template>

    <template v-else>
      <view class="mine-hero"><view><text>我的校园发布</text><text>审核、修改与处置记录都在这里</text></view><button v-if="modules.isEnabled('module_community_post')" @click="showPublishSheet = true">＋ 新发布</button></view>
      <view class="mine-summary" :class="{ 'four-cols': deletedCount > 0 }"><view><strong>{{ myPosts.length }}</strong><text>全部</text></view><view><strong>{{ pendingCount }}</strong><text>审核中</text></view><view><strong>{{ publishedCount }}</strong><text>已公开</text></view><view v-if="deletedCount"><strong>{{ deletedCount }}</strong><text>已删除</text></view></view>
      <view v-if="mineError" class="state-card error-card"><text class="state-title">我的发布加载失败</text><text class="state-copy">{{ mineError }}</text><button @click="loadMine">重试</button></view>
      <view v-for="post in myPosts" v-else :key="post.id" class="mine-card">
        <view class="mine-head">
          <view class="mine-head-left">
            <text :class="['status-pill', `status-${displayStatus(post).tone}`]">{{ displayStatus(post).label }}</text>
            <text v-if="post.pin" :class="['pin-pill', `pin-${pinBadgeTone(post)}`]">{{ pinBadgeLabel(post) }}</text>
          </view>
          <text>{{ formatRelativeTime(post.created_at) }}</text>
        </view>
        <text class="mine-title">{{ post.latest_version?.title || post.title }}</text><text class="mine-content">{{ post.latest_version?.content || post.content }}</text>
        <view v-if="post.latest_version?.review_status === 'rejected'" class="review-note">{{ post.latest_version.review_note || '内容暂未通过审核，请修改后重新提交。' }}</view>
        <view class="mine-actions">
          <button v-if="post.status === 'published' && !post.pin" class="pin-action" @click="openPinSheet(post)">置顶</button>
          <button v-if="post.can_edit && modules.isEnabled('module_community_post')" @click="openCompose(undefined, post.id)">编辑</button>
          <button v-if="post.can_delete" class="danger" @click="removePost(post)">删除</button>
        </view>
      </view>
      <view v-if="!loadingMine && !myPosts.length" class="state-card"><view class="state-illustration">写</view><text class="state-title">还没有发布记录</text><text class="state-copy">你发布的帖子会在这里显示审核状态。</text><button v-if="modules.isEnabled('module_community_post')" @click="showPublishSheet = true">开始发布</button></view>
    </template>

    <view v-if="showPublishSheet && canOpenPublishSheet" class="sheet-mask" @click="showPublishSheet = false">
      <view class="publish-sheet" role="dialog" aria-label="在校园发布" @click.stop>
        <view class="publish-title">在校园发布</view>
        <view class="publish-grid" :class="{ paired: publishOptions.length === 4 }">
          <button v-for="option in publishOptions" :key="option.code"
            :class="['publish-option', option.code]" hover-class="option-pressed" @click="option.open()">
            <image class="option-icon" :src="option.icon" mode="aspectFit" />
            <text class="option-title">{{ option.title }}</text>
            <text class="option-note">{{ option.note }}</text>
          </button>
        </view>
        <button class="sheet-cancel" @click="showPublishSheet = false">取消</button>
      </view>
    </view>

    <view v-if="pinSheetVisible" class="sheet-mask" @click="closePinSheet">
      <view class="pin-sheet" @click.stop>
        <view class="sheet-handle" />
        <view class="sheet-head"><view><text>帖子置顶</text><text>审核通过后按天展示在社区首页</text></view><text class="sheet-close" @click="closePinSheet">×</text></view>

        <view v-if="pinLoading" class="pin-state">置顶套餐加载中…</view>
        <view v-else-if="pinError" class="pin-state pin-error"><text>{{ pinError }}</text><text class="pin-retry" @click="loadPinPackages">重试</text></view>
        <template v-else>
          <text class="pin-post-title">{{ pinTargetPost?.latest_version?.title || pinTargetPost?.title || '当前帖子' }}</text>
          <view class="pin-packages">
            <view
              v-for="item in pinPackages"
              :key="item.id"
              :class="['pin-package', { on: pinPackageId === item.id }]"
              @click="pinPackageId = item.id"
            >
              <view class="pin-package-copy"><text class="pin-package-name">{{ item.name }}</text><text class="pin-package-days">展示 {{ item.days }} 天</text></view>
              <text class="pin-package-price">¥{{ formatYuan(item.price_cents) }}</text>
            </view>
          </view>
          <view v-if="!pinPackages.length" class="pin-state">暂无可购买的置顶套餐</view>

          <view class="pin-pay-head">支付方式</view>
          <view
            v-for="item in pinPaymentOptions"
            :key="item.code"
            :class="['pin-pay', { on: pinMethod === item.code, disabled: !item.enabled }]"
            @click="pickPinMethod(item.code)"
          >
            <text :class="['pin-pay-icon', item.code]">{{ item.code === 'wallet' ? '余' : item.code === 'wechat' ? '微' : '呗' }}</text>
            <view class="pin-pay-copy"><text>{{ item.label }}</text><text class="pin-pay-sub">{{ item.subtitle || item.reason }}</text></view>
            <text class="pin-radio">{{ pinMethod === item.code ? '✓' : '○' }}</text>
          </view>

          <view class="pin-summary">
            <text>应付金额</text>
            <text class="pin-summary-amount">¥{{ formatYuan(pinSelectedPrice) }}</text>
          </view>
          <button class="pin-submit" :disabled="pinSubmitting || !pinPackageId || !pinMethod" :loading="pinSubmitting" @click="submitPin">确认置顶</button>
        </template>
      </view>
    </view>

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

    </template>

    <view v-if="canOpenPublishSheet && !showPublishSheet && !pinSheetVisible" class="publish-fab" role="button" aria-label="发布" hover-class="none" @click.stop="openPublishSheet" @tap.stop="openPublishSheet">＋ 发布</view>
    <AppTabBar variant="flat" current-target="community" @compose="showPublishSheet = canOpenPublishSheet" />
  </view>
</template>

<script setup lang="ts">
import { mineArtwork } from '@/constants/mineArtwork'
import { communityPostPath, communityShareLink } from '@/utils/communityShare'
import CommunityPostVideo from '@/components/CommunityPostVideo.vue'
import { formatRelativeTime } from '@/utils/dateTime'
import { computed, nextTick, ref } from 'vue'
import { onLoad, onPullDownRefresh, onReachBottom, onShareAppMessage, onShow } from '@dcloudio/uni-app'
import AppTabBar from '@/components/AppTabBar.vue'
import CommunityCommentComposer from '@/components/CommunityCommentComposer.vue'
import {
  communityAttachmentUrl, communityHomeAssetUrl, createCommunityComment, createCommunityRequestKey, deleteCommunityPost,
  favoriteCommunityPost, followCommunityUser, likeCommunityPost,
  DEFAULT_COMMUNITY_PUBLISHING_RULES,
  listCommunityCategories, listCommunityComments, listCommunityPosts, listMyCommunityPosts,
  loadCommunityHome, reportCommunityContent, unfavoriteCommunityPost, unlikeCommunityPost, unfollowCommunityUser,
  type CommunityCategory, type CommunityComment, type CommunityFeed,
  type CommunityHomeConfig, type CommunityPost, type CommunityPublishingRules, type CommunityQuickEntry, type CommunitySponsoredAd,
} from '@/api/community'
import {
  createCommunityPromotionKey,
  listCommunityAdPackages,
  pinCommunityPost,
  type CommunityAdPackageItem,
  type CommunityPaymentCapabilities,
  type CommunityPromotionPaymentMethod,
} from '@/api/community-promotion'
import { apiUrl } from '@/api/http'
import { formatYuan, pinBadgeMeta } from '@/utils/communityPromotion'
import { requestCommunityWechatPayment } from '@/utils/communityPay'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { buildQueryString } from '@/utils/query'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import { unicodeLength } from '@/utils/textInput'
import { openExternalLink, safeHttpUrl, splitContentByUrl } from '@/utils/externalLink'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, loadPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { useModulesStore } from '@/stores/modules'
import { useCampusProfileStore } from '@/stores/campusProfile'
import { defaultSceneMethod, scenePaymentOptions } from '@/platform/scenePayment'
import { getWechatSubscriptionOptions } from '@/api/notifications'
import { primeCommunitySubscription, requestCommunitySubscriptionAndWait } from '@/utils/wechatSubscription'

const topSafeAreaStyle = createTopSafeAreaStyle()

const modules = useModulesStore()
const publishOptions = computed(() => {
  const post = modules.isEnabled('module_community_post')
  return [
    { code: 'publish-primary', visible: post, icon: mineArtwork['community-post'], title: '发布动态', note: '分享校园日常', open: () => openCompose() },
    { code: 'help', visible: post, icon: mineArtwork['community-qa'], title: '校园求助', note: '问问同学', open: () => openCompose('question') },
    { code: 'group', visible: post, icon: mineArtwork['community-group'], title: '发起组团', note: '约自习、运动', open: () => openTarget('activity-compose') },
    { code: 'mall', visible: post && modules.isEnabled('module_mall'), icon: mineArtwork.parcel, title: '分享好物', note: '选商品写推荐', open: () => openGoodsCompose() },
    { code: 'task', visible: modules.isEnabled('module_task_publish'), icon: mineArtwork.talent_publisher, title: '发布任务', note: '找同学接单', open: () => openTarget('publisher') },
    { code: 'ad', visible: modules.isEnabled('module_community_ad'), icon: mineArtwork.push_team, title: '投放广告', note: '选学校和天数', open: () => openTarget('community-ad') },
  ].filter(option => option.visible)
})
const canOpenPublishSheet = computed(() => publishOptions.value.length > 0)
const moduleEnabled = computed(() => modules.isEnabled('module_community'))
const followEnabled = computed(() => modules.isLaunched('module_follow'))
const campusProfile = useCampusProfileStore()
const strictCampus = computed(() => campusProfile.isStrict)

const feedTabs = computed(() => {
  const tabs: Array<{ code: CommunityFeed; label: string }> = [
    { code: 'discover', label: '发现' },
    { code: 'nearby', label: '附近' },
    { code: 'featured', label: '精选' },
  ]
  if (followEnabled.value) tabs.unshift({ code: 'following', label: '关注' })
  return tabs
})

const fallbackCategories: CommunityCategory[] = [
  { code: 'experience', label: '校园动态' }, { code: 'guide', label: '学习攻略' },
  { code: 'question', label: '互助求助' }, { code: 'showcase', label: '作品展示' },
]
const fallbackHome: CommunityHomeConfig = {
  brand: { logo_url: '', logo_text: '校', name: '任务商城校园', caption: '同学都在这里' },
  banner: { title: '校园新鲜事，就在这里发生', subtitle: '求助、组团、分享，让同学之间更近一点', image_url: null, link_type: 'posts', accent_color: '#20D68B' },
  quick_entries: [
    { id: 'publish', label: '发布帖子', description: '分享、吐槽、求助', icon_url: null, target: 'publish_post', enabled: true, color: '#39C8FF', sort_order: 10 },
    { id: 'group', label: '兴趣组团', description: '一起出发', icon_url: null, target: 'activities', enabled: true, color: '#FF5F78', sort_order: 20 },
    { id: 'task', label: '校园任务', description: '赚取奖励', icon_url: null, target: 'tasks', enabled: true, color: '#A65CFF', sort_order: 30 },
    { id: 'posts', label: '校园广场', description: '发现新鲜事', icon_url: null, target: 'posts', enabled: true, color: '#19D58B', sort_order: 40 },
  ],
  hot_topics: [
    { id: 'study', label: '#期末复习互助', target: 'guide', enabled: true, color: '#20D68B' },
    { id: 'sport', label: '#周末运动搭子', target: 'sport', enabled: true, color: '#FF5964' },
    { id: 'new', label: '#新生校园攻略', target: 'experience', enabled: true, color: '#4D9CFF' },
  ],
  version: null,
}

const auth = useAuthStore()
const home = ref<CommunityHomeConfig>(fallbackHome)
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())
/** 后台装修方案下发的社区视觉风格：v1 经典版 / v2 社区新版。 */
const isStyleV2 = computed(() => decoration.value.style_version === 'v2')
const hasPageHero = computed(() => decoration.value.sections.some((section) => section.type === 'campus_page_hero' && section.enabled !== false))
const categories = ref<CommunityCategory[]>(fallbackCategories)
const publishingRules = ref<CommunityPublishingRules>(DEFAULT_COMMUNITY_PUBLISHING_RULES)
const posts = ref<CommunityPost[]>([])
const pinnedPosts = ref<CommunityPost[]>([])
const sponsoredAd = ref<CommunitySponsoredAd | null>(null)
const myPosts = ref<CommunityPost[]>([])
const comments = ref<CommunityComment[]>([])
const commentComposerPost = ref<CommunityPost | null>(null)
const commentReply = ref<CommunityComment | null>(null)
const commentDraft = ref('')
const commentComposerVisible = ref(false)
const commentSubmitting = ref(false)
const commentSubmitError = ref('')
const commentRequestKey = ref('')
const activeView = ref<'square' | 'mine'>('square')
const activeFeed = ref<CommunityFeed>('discover')
const activeCategory = ref<CommunityCategory['code'] | ''>('')
const keyword = ref('')
const searching = ref(false)
const searchFocused = ref(false)
/** 社区模板剩余可推送次数；null 表示未知（未登录 / 接口失败 / 非小程序）。 */
const reminderQuota = ref<number | null>(null)
const reminderOpening = ref(false)
const showReminderBanner = computed(() => auth.isAuthenticated && modules.externalNotifications && reminderQuota.value === 0)

/** 读取社区互动模板的剩余授权次数，用于决定是否展示“开启提醒”引导。 */
async function loadReminderQuota() {
  if (!auth.isAuthenticated || !auth.accessToken) { reminderQuota.value = null; return }
  try {
    const options = await getWechatSubscriptionOptions(auth.accessToken)
    const group = options.groups.find((item) => item.context === 'community')
    reminderQuota.value = group ? group.grants.reduce((sum, grant) => sum + grant.available_count, 0) : null
  } catch { reminderQuota.value = null }
}

/** 用户点击“开启”时拉起一次性订阅授权，成功后刷新剩余次数。 */
async function enableReminder() {
  if (!auth.accessToken || reminderOpening.value) return
  reminderOpening.value = true
  try {
    const accepted = await requestCommunitySubscriptionAndWait(auth.accessToken, auth.user?.id)
    await loadReminderQuota()
    uni.showToast({ title: accepted ? '已开启，可收到 1 条提醒' : '未开启提醒', icon: accepted ? 'success' : 'none' })
  } finally { reminderOpening.value = false }
}

function resetSearch() {
  keyword.value = ''
  searching.value = false
  searchFocused.value = false
}
function openSearch() {
  if (activeView.value === 'mine') activeView.value = 'square'
  searching.value = true
  nextTick(() => { searchFocused.value = true })
}

function focusSearch() {
  searchFocused.value = true
}
const showPublishSheet = ref(false)
const openedPostId = ref('')
const expandedIds = ref<string[]>([])
const followLoadingId = ref('')
const page = ref(1)
const total = ref(0)
const loadingPublic = ref(false)
const loadingMore = ref(false)
const loadingMine = ref(false)
const commentsLoading = ref(false)
const publicError = ref('')
const mineError = ref('')
const commentsError = ref('')
const pinSheetVisible = ref(false)
const pinTargetPost = ref<CommunityPost | null>(null)
const pinPackages = ref<CommunityAdPackageItem[]>([])
const pinPayment = ref<CommunityPaymentCapabilities | null>(null)
const pinPackageId = ref('')
const pinMethod = ref<CommunityPromotionPaymentMethod | ''>('')
const pinRequestKey = ref('')
const pinLoading = ref(false)
const pinSubmitting = ref(false)
const pinError = ref('')

// 服务端按页返回。遇到时间分界时保留同页的剩余记录，避免手动继续时跳页。
const pendingHistory = ref<CommunityPost[]>([])
const manualHistory = ref(false)
const hasMore = computed(() => pendingHistory.value.length > 0 || posts.value.length < total.value)
function recentPost(post: CommunityPost, now: number) {
  const time = Date.parse(post.published_at || post.created_at)
  return time <= now && now - time <= 24 * 60 * 60 * 1000
}

onReachBottom(() => {
  if (activeView.value !== 'square' || showPublishSheet.value || pinSheetVisible.value || searching.value) return
  if (manualHistory.value || !hasMore.value || loadingPublic.value || loadingMore.value) return
  const last = posts.value[posts.value.length - 1]
  if (!last || !recentPost(last, Date.now())) {
    manualHistory.value = true
    return
  }
  void loadMore(true)
})
const quickEntries = computed(() => home.value.quick_entries.filter(item => item.enabled).sort((left, right) => (left.sort_order || 0) - (right.sort_order || 0)))
const hotTopics = computed(() => home.value.hot_topics.filter(item => item.enabled))
const feedHint = computed(() => {
  if (activeFeed.value === 'following') return '只看你关注的同学'
  if (activeFeed.value === 'nearby') return '同校同学的动态'
  if (activeFeed.value === 'featured') return '高赞热门内容'
  return ''
})
const feedHeadingTitle = computed(() => {
  if (activeFeed.value === 'following') return '关注动态'
  if (activeFeed.value === 'nearby') return '附近'
  if (activeFeed.value === 'featured') return '精选'
  return categories.value.find(item => item.code === activeCategory.value)?.label || '校园广场'
})
const feedHeadingCopy = computed(() => {
  if (activeFeed.value === 'following') return '关注同学的最新分享'
  if (activeFeed.value === 'nearby') return '同校动态 · 就在身边'
  if (activeFeed.value === 'featured') return '大家都在看的热门'
  return '校园真实动态 · 友善交流'
})
const deletedCount = computed(() => myPosts.value.filter(post => post.status === 'deleted').length)
const liveMyPosts = computed(() => myPosts.value.filter(post => post.status !== 'deleted'))
const pendingCount = computed(() => liveMyPosts.value.filter(post => post.latest_version?.review_status === 'pending').length)
const publishedCount = computed(() => liveMyPosts.value.filter(post => post.status === 'published').length)
const feedPosts = computed(() => {
  const pinnedIds = new Set(pinnedPosts.value.map(post => post.id))
  const all = [...pinnedPosts.value, ...posts.value.filter(post => !pinnedIds.has(post.id))]
  const query = keyword.value.trim().toLowerCase()
  return query ? all.filter(post => `${post.title} ${post.content} ${post.author.nickname}`.toLowerCase().includes(query)) : all
})
const pinSelectedPrice = computed(() => pinPackages.value.find(item => item.id === pinPackageId.value)?.price_cents || 0)
const pinPaymentOptions = computed(() => scenePaymentOptions('community_promotion'))

onLoad((options) => {
  const feed = typeof options?.feed === 'string' ? options.feed : ''
  if (['following', 'discover', 'nearby', 'featured'].includes(feed)) activeFeed.value = feed as CommunityFeed
  const category = typeof options?.category === 'string' ? options.category : ''
  if (category && fallbackCategories.some(item => item.code === category)) activeCategory.value = category as CommunityCategory['code']
  if (options?.view === 'mine' && ensureAuth()) activeView.value = 'mine'
})

onShow(async () => {
  void campusProfile.ensure()
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  if (!followEnabled.value && activeFeed.value === 'following') activeFeed.value = 'discover'
  // #ifdef MP-WEIXIN
  if (auth.isAuthenticated) {
    void primeCommunitySubscription(auth.accessToken, auth.user?.id)
    void loadReminderQuota()
  }
  // #endif
  if (activeView.value === 'mine' && auth.isAuthenticated) await loadMine()
  else await refreshSquare()
  await Promise.all([loadHomeConfig(), loadCategories(), loadDecoration()])
})
onPullDownRefresh(async () => { try { await modules.ensureReady(); if (!moduleEnabled.value) return; await Promise.all([activeView.value === 'mine' ? loadMine() : refreshSquare(), loadHomeConfig(), loadCategories(), loadDecoration()]) } finally { uni.stopPullDownRefresh() } })

onShareAppMessage((event) => {
  const id = event.from === 'button' ? event.target?.dataset?.postId : undefined
  const post = id ? feedPosts.value.find(item => item.id === id) : undefined
  return {
    title: post ? `${post.author.nickname}：${post.title}` : '校园墙 · 同学都在这里',
    path: post ? communityPostPath(post.id) : '/pages/community/index',
  }
})

async function loadHomeConfig() { try { const value = await loadCommunityHome(); home.value = { ...fallbackHome, ...value, brand: { ...fallbackHome.brand, ...(value.brand || {}) }, banner: value.banner?.title ? value.banner : fallbackHome.banner, quick_entries: value.quick_entries?.length ? value.quick_entries : fallbackHome.quick_entries, hot_topics: value.hot_topics?.length ? value.hot_topics : fallbackHome.hot_topics } } catch { home.value = fallbackHome } }
async function loadDecoration() { const config = await loadPageDecoration(); if (config?.pages?.community) decoration.value = config.pages.community }
function handleDecorationLink(link: string) {
  if (link.startsWith('tasks:')) {
    const categoryValue = link.slice('tasks:'.length)
    if (categoryValue) uni.setStorageSync('task_mall_hall_category', categoryValue)
    return uni.navigateTo({ url: '/pages/tasks/index' })
  }
  const routes: Record<string, string> = {
    tasks: '/pages/tasks/index',
    products: '/pages/products/index',
    community: '/pages/community/index',
    notifications: '/pages/notifications/index?category=community',
    orders: '/pages/orders/index',
    assets: '/pages/assets/index',
    push: '/pages/push-center/index',
    second_hand: '/pages/second-hand/index',
    secondhand: '/pages/second-hand/index',
    material: '/pages/material/index',
    express_pickup: '/pages-express/index',
    referrals: '/pages/referrals/index',
    identity: '/pages/identity-verification/index',
    address: '/pages/addresses/index',
    invite: '/pages/distribution/invite',
    mall: '/pages/products/index',
  }
  const url = routes[link]
  if (url) uni.navigateTo({ url })
}
async function loadCategories() {
  try {
    const value = await listCommunityCategories()
    categories.value = value.items.length ? value.items : fallbackCategories
    publishingRules.value = value.publishing_rules || DEFAULT_COMMUNITY_PUBLISHING_RULES
  } catch {
    categories.value = fallbackCategories
    publishingRules.value = DEFAULT_COMMUNITY_PUBLISHING_RULES
  }
}
let feedRevision = 0
function requestFeed(number: number) {
  const category = activeFeed.value === 'discover' ? activeCategory.value || undefined : undefined
  return listCommunityPosts(number, 10, category, auth.accessToken || undefined, activeFeed.value)
}
async function refreshSquare() {
  const revision = ++feedRevision
  manualHistory.value = false
  pendingHistory.value = []
  loadingPublic.value = true
  loadingMore.value = false
  publicError.value = ''
  try {
    const result = await requestFeed(1)
    if (revision !== feedRevision) return
    page.value = 1
    posts.value = result.items
    const now = Date.now()
    manualHistory.value = result.items.some(post => !recentPost(post, now))
    pinnedPosts.value = result.pinned || []
    sponsoredAd.value = result.sponsored || null
    total.value = result.pagination.total
  } catch (error) {
    if (revision !== feedRevision) return
    publicError.value = errorMessage(error)
    posts.value = []
    pinnedPosts.value = []
    total.value = 0
  } finally {
    if (revision === feedRevision) loadingPublic.value = false
  }
}
async function loadMore(automatic: boolean) {
  if (loadingPublic.value || loadingMore.value || !hasMore.value) return
  if (pendingHistory.value.length) {
    if (!automatic) posts.value.push(...pendingHistory.value.splice(0))
    return
  }
  const revision = feedRevision
  const next = page.value + 1
  loadingMore.value = true
  try {
    const result = await requestFeed(next)
    if (revision !== feedRevision) return
    const now = Date.now()
    const boundary = result.items.findIndex(post => !recentPost(post, now))
    if (boundary >= 0) manualHistory.value = true
    if (automatic && boundary >= 0) {
      posts.value.push(...result.items.slice(0, boundary))
      pendingHistory.value = result.items.slice(boundary)
    } else {
      posts.value.push(...result.items)
    }
    page.value = next
    total.value = result.items.length ? result.pagination.total : posts.value.length
  } catch (error) {
    if (revision === feedRevision) toast(error)
  } finally {
    if (revision === feedRevision) loadingMore.value = false
  }
}
async function loadMine() { if (!auth.accessToken) return; loadingMine.value = true; mineError.value = ''; try { myPosts.value = (await listMyCommunityPosts(auth.accessToken)).items } catch (error) { mineError.value = errorMessage(error) } finally { loadingMine.value = false } }
async function switchView(view: 'square' | 'mine') { if (view === 'mine' && !ensureAuth()) return; resetSearch(); activeView.value = view; if (view === 'mine') await loadMine(); else await refreshSquare() }
async function switchFeed(feed: CommunityFeed) {
  if (feed === 'following' && !followEnabled.value) feed = 'discover'
  if ((feed === 'following' || feed === 'nearby') && !ensureAuth()) return
  activeView.value = 'square'
  resetSearch()
  if (activeFeed.value === feed) return
  activeFeed.value = feed
  openedPostId.value = ''
  await refreshSquare()
}
async function selectCategory(category: CommunityCategory['code'] | '') { activeView.value = 'square'; if (activeCategory.value === category) return; activeCategory.value = category; await refreshSquare() }

function quickStyle(entry: CommunityQuickEntry, index: number) { const colors = ['#aeeaff','#ffc2cc','#d7c3ff','#a9f1d5']; return { background: entry.color || colors[index % colors.length] } }
function fallbackQuickIcon(index: number) { return ['助','团','任','＋'][index] || '校' }
function fallbackQuickSubtitle(index: number) { return ['同学互助','一起出发','赚取奖励','发现服务'][index] || '校园服务' }
function clearSearch() { if (keyword.value) keyword.value = ''; else searching.value = false }
function openTarget(target: string) {
  if (!target) return
  if (/^\/pages\/(circles|community-activities)\/index(\?|$)/.test(target) && !/[?&]from=/.test(target)) {
    target += (target.includes('?') ? '&' : '?') + 'from=community'
  }
  if (target.startsWith('/pages/')) return uni.navigateTo({ url: target })
  if (target.startsWith('search:')) { keyword.value = target.slice(7); searching.value = false; return }
  if (target.startsWith('compose:')) return openCompose(target.slice(8) as CommunityCategory['code'])
  const routes: Record<string, string> = { activities: '/pages/community-activities/index?from=community', 'activity-compose': '/pages/community-activity-compose/index', messages: '/pages/notifications/index?category=community', products: '/pages/products/index', tasks: '/pages/tasks/index', publisher: '/pages/publisher/index', legal: '/pages/legal/index?key=community_guidelines', 'community-ad': '/pages/community-ad/index' }
  if (target === 'compose' || target === 'publish_post') return openCompose()
  if (target === 'posts') { void selectCategory(''); return }
  if (target === 'notifications') return uni.navigateTo({ url: '/pages/notifications/index?category=community' })
  if (['experience','guide','question','showcase'].includes(target)) { activeFeed.value = 'discover'; void selectCategory(target as CommunityCategory['code']); return }
  if (['study','movie','dining','carpool','group_buy','gaming','sports','travel','other'].includes(target)) return uni.navigateTo({ url: `/pages/community-activities/index?from=community&category=${target}` })
  if (target === 'publish') { showPublishSheet.value = true; return }
  if (target === 'mine') { void switchView('mine'); return }
  const url = routes[target]
  if (url) uni.navigateTo({ url })
}
function openPublishSheet() { if (!canOpenPublishSheet.value) return; showPublishSheet.value = true }
function openCompose(category?: CommunityCategory['code'], postId?: string) { if (!ensureAuth()) return; showPublishSheet.value = false; const suffix = buildQueryString({ category, postId }); uni.navigateTo({ url: `/pages/community-compose/index${suffix ? `?${suffix}` : ''}` }) }
function openGoodsCompose() { if (!ensureAuth()) return; showPublishSheet.value = false; uni.navigateTo({ url: '/pages/community-compose/index?attach=product' }) }
function openPost(id: string) { uni.navigateTo({ url: communityPostPath(id) }) }
function openUserProfile(id: string | null) { if (id) uni.navigateTo({ url: `/pages/user-profile/index?id=${encodeURIComponent(id)}` }) }
function ensureAuth() { if (auth.isAuthenticated) return true; uni.showModal({ title: '登录后参与校园社区', content: '登录后可以发帖、点赞、关注、收藏和参加组团。', confirmText: '去登录', success: result => { if (result.confirm) navigateToLogin() } }); return false }
function avatarText(name: string) { return (name || '同').trim().slice(0, 1) }
function postImages(post: CommunityPost) { return (post.attachments || []).filter(item => item.type === 'image') }
function postVideoUrl(post: CommunityPost) {
  const attachment = (post.attachments || []).find(item => item.type === 'video')
  return (attachment ? communityAttachmentUrl(attachment) : '') || safeHttpUrl(post.external_video_url)
}
function toggleExpanded(id: string) { expandedIds.value = expandedIds.value.includes(id) ? expandedIds.value.filter(item => item !== id) : [...expandedIds.value, id] }
function isExpanded(id: string) { return expandedIds.value.includes(id) }
function previewPostImages(post: CommunityPost, current: number) { const urls = postImages(post).map(communityAttachmentUrl).filter(Boolean); if (urls.length) uni.previewImage({ urls, current: urls[current] }) }
function previewSponsoredImages(current: number) {
  const urls = (sponsoredAd.value?.images || []).map(communityHomeAssetUrl).filter(Boolean)
  if (urls.length) uni.previewImage({ urls, current })
}
function isPinnedPost(id: string) { return pinnedPosts.value.some(post => post.id === id) }
function goodsCoverUrl(url: string | null | undefined) {
  if (!url) return ''
  if (/^(https?:|data:|blob:)/i.test(url) || url.startsWith('/api/')) return url
  return apiUrl(url.startsWith('/') ? url : `/${url}`)
}
function openProductFromList(product: CommunityPost['product']) {
  if (!product?.available || !product.id) return
  uni.navigateTo({ url: `/pages-store/product?id=${encodeURIComponent(product.id)}` })
}
function pinBadgeLabel(post: CommunityPost) { return pinBadgeMeta(post.pin)?.label || '' }
function pinBadgeTone(post: CommunityPost) { return pinBadgeMeta(post.pin)?.tone || 'pending' }
function openPinSheet(post: CommunityPost) {
  if (!ensureAuth()) return
  pinTargetPost.value = post
  pinPackages.value = []
  pinPayment.value = null
  pinPackageId.value = ''
  pinMethod.value = ''
  pinRequestKey.value = createCommunityPromotionKey('pin')
  pinError.value = ''
  pinSheetVisible.value = true
  void loadPinPackages()
}
function closePinSheet() { if (!pinSubmitting.value) pinSheetVisible.value = false }
async function loadPinPackages() {
  pinLoading.value = true
  pinError.value = ''
  try {
    const result = await listCommunityAdPackages(auth.accessToken, 'post_pin')
    pinPackages.value = result.items
    pinPayment.value = result.payment
    if (!pinPackageId.value && result.items.length) pinPackageId.value = result.items[0].id
    const selectedMethod = pinMethod.value
    const currentAvailable = selectedMethod ? pinPaymentOptions.value.some(item => item.code === selectedMethod && item.enabled) : false
    if (!currentAvailable) pinMethod.value = defaultSceneMethod('community_promotion') || ''
  } catch (error) {
    pinError.value = errorMessage(error)
  } finally {
    pinLoading.value = false
  }
}
function pickPinMethod(method: CommunityPromotionPaymentMethod) {
  const option = pinPaymentOptions.value.find(item => item.code === method)
  if (!option?.enabled) {
    uni.showToast({ title: option?.reason || '该支付方式暂不可用', icon: 'none' })
    return
  }
  pinMethod.value = method
}
async function submitPin() {
  const post = pinTargetPost.value
  const method = pinMethod.value
  if (!auth.accessToken || !post || !pinPackageId.value || !method || pinSubmitting.value) return
  pinSubmitting.value = true
  pinError.value = ''
  try {
    const result = await pinCommunityPost(auth.accessToken, post.id, { package_id: pinPackageId.value, payment_method: method }, pinRequestKey.value)
    if (result.payment && method !== 'wallet') {
      await requestCommunityWechatPayment(result.payment.client_payload)
    }
    pinRequestKey.value = ''
    pinSheetVisible.value = false
    uni.showToast({ title: '已提交审核', icon: 'success' })
    await Promise.all([loadMine(), refreshSquare()])
  } catch (error) {
    pinError.value = errorMessage(error)
    await loadMine()
  } finally {
    pinSubmitting.value = false
  }
}
function postOptions(post: CommunityPost) {
  uni.showActionSheet({
    itemList: ['分享', '举报'],
    success: ({ tapIndex }) => tapIndex === 0 ? sharePost(post) : report('post', post.id),
  })
}
function sharePost(post: CommunityPost) {
  // #ifndef MP-WEIXIN
  uni.setClipboardData({ data: communityShareLink(communityPostPath(post.id)) })
  // #endif
}
const pendingLikes = new Set<string>()
const pendingFavorites = new Set<string>()
async function toggleLike(post: CommunityPost) {
  if (pendingLikes.has(post.id) || !ensureAuth() || !auth.accessToken) return
  pendingLikes.add(post.id)
  const previous = { liked: post.liked_by_me, count: post.like_count || 0 }
  post.liked_by_me = !previous.liked
  post.like_count = Math.max(0, previous.count + (post.liked_by_me ? 1 : -1))
  try {
    const result = post.liked_by_me ? await likeCommunityPost(auth.accessToken, post.id) : await unlikeCommunityPost(auth.accessToken, post.id)
    post.liked_by_me = result.liked_by_me
    post.like_count = result.like_count
  } catch (error) {
    post.liked_by_me = previous.liked
    post.like_count = previous.count
    toast(error)
  } finally {
    pendingLikes.delete(post.id)
  }
}
async function toggleFavorite(post: CommunityPost) {
  if (pendingFavorites.has(post.id) || !ensureAuth() || !auth.accessToken) return
  pendingFavorites.add(post.id)
  const previous = { favored: post.favorited_by_me, count: post.favorite_count || 0 }
  post.favorited_by_me = !previous.favored
  post.favorite_count = Math.max(0, previous.count + (post.favorited_by_me ? 1 : -1))
  try {
    const result = post.favorited_by_me ? await favoriteCommunityPost(auth.accessToken, post.id) : await unfavoriteCommunityPost(auth.accessToken, post.id)
    post.favorited_by_me = result.favorited_by_me
    post.favorite_count = result.favorite_count
  } catch (error) {
    post.favorited_by_me = previous.favored
    post.favorite_count = previous.count
    toast(error)
  } finally {
    pendingFavorites.delete(post.id)
  }
}
async function toggleFollow(post: CommunityPost) {
  if (!followEnabled.value || !ensureAuth() || !auth.accessToken || !post.author.id || followLoadingId.value) return
  if (post.author.is_followed) {
    const result = await uni.showModal({ title: '取消关注？', content: `取消后将不再优先看到「${post.author.nickname}」的动态。`, confirmText: '取消关注', confirmColor: '#e93f4f' })
    if (!result.confirm) return
  }
  const userId = post.author.id
  const previous = post.author.is_followed
  followLoadingId.value = post.id
  post.author.is_followed = !previous
  try {
    const state = post.author.is_followed ? await followCommunityUser(auth.accessToken, userId) : await unfollowCommunityUser(auth.accessToken, userId)
    for (const item of [...posts.value, ...pinnedPosts.value, ...myPosts.value]) {
      if (item.author.id === userId) item.author.is_followed = state.is_followed
    }
  } catch (error) {
    post.author.is_followed = previous
    toast(error)
  } finally {
    followLoadingId.value = ''
  }
}
async function toggleComments(post: CommunityPost) { if (openedPostId.value === post.id) { openedPostId.value = ''; comments.value = []; return } openedPostId.value = post.id; await loadComments(post.id) }
let commentRevision = 0
async function loadComments(postId: string) {
  if (openedPostId.value !== postId) return
  const revision = ++commentRevision
  const isCurrent = () => revision === commentRevision && openedPostId.value === postId
  commentsLoading.value = true
  commentsError.value = ''
  try {
    const result = await listCommunityComments(postId, auth.accessToken || undefined)
    if (isCurrent()) comments.value = result.items
  } catch (error) {
    if (isCurrent()) commentsError.value = errorMessage(error)
  } finally {
    if (isCurrent()) commentsLoading.value = false
  }
}
function parentCommentAuthor(comment: CommunityComment) { return comments.value.find(item => item.id === comment.parent_comment_id)?.author.nickname || '原评论' }
function openCommentComposer(post: CommunityPost, parent?: CommunityComment) {
  if (!ensureAuth() || !auth.accessToken) return
  const sameTarget = commentComposerPost.value?.id === post.id && commentReply.value?.id === parent?.id
  if (!sameTarget) {
    commentDraft.value = ''
    commentRequestKey.value = createCommunityRequestKey('comment')
  } else if (!commentRequestKey.value) {
    commentRequestKey.value = createCommunityRequestKey('comment')
  }
  commentComposerPost.value = post
  commentReply.value = parent || null
  commentSubmitError.value = ''
  commentComposerVisible.value = true
}
function closeCommentComposer() {
  if (!commentSubmitting.value) commentComposerVisible.value = false
}
async function submitComment(content: string) {
  const targetPost = commentComposerPost.value
  if (!targetPost || !auth.accessToken || commentSubmitting.value) return
  commentSubmitting.value = true
  commentSubmitError.value = ''
  try {
    const result = await createCommunityComment(auth.accessToken, targetPost.id, content, commentReply.value?.id, commentRequestKey.value)
    commentComposerVisible.value = false
    commentDraft.value = ''
    commentReply.value = null
    commentRequestKey.value = ''
    uni.showToast({ title: result.status === 'published' ? '评论成功' : '评论已提交审核', icon: 'success' })
    await Promise.all([loadComments(targetPost.id), refreshSquare()])
  } catch (error) {
    commentSubmitError.value = errorMessage(error)
  } finally {
    commentSubmitting.value = false
  }
}
async function report(type: 'post' | 'comment', id: string) { if (!ensureAuth() || !auth.accessToken) return; const description = await input('请说明举报原因'); if (!description) return; try { await reportCommunityContent(auth.accessToken, type, id, 'other', description); uni.showToast({ title: '举报已提交', icon: 'success' }) } catch (error) { toast(error) } }
async function removePost(post: CommunityPost) { if (!auth.accessToken) return; const result = await uni.showModal({ title: '删除这条发布？', content: '删除后无法恢复，已发放的帖子奖励会按规则处理。', confirmText: '删除', confirmColor: '#e93f4f' }); if (!result.confirm) return; try { await deleteCommunityPost(auth.accessToken, post.id); await Promise.all([loadMine(), refreshSquare()]); uni.showToast({ title: '已删除', icon: 'success' }) } catch (error) { toast(error) } }
function displayStatus(post: CommunityPost) { if (post.status === 'deleted') return { label: '已删除', tone: 'muted' }; const review = post.latest_version?.review_status; if (review === 'pending') return { label: '审核中', tone: 'pending' }; if (review === 'rejected') return { label: '未通过', tone: 'danger' }; if (post.status === 'published') return { label: '已公开', tone: 'success' }; return { label: '处理中', tone: 'pending' } }
function input(title: string): Promise<string | null> { return new Promise(resolve => uni.showModal({ title, editable: true, success: result => resolve(result.confirm ? result.content?.trim() || null : null) })) }
function errorMessage(error: unknown) { return error instanceof Error ? error.message : '操作失败，请稍后重试。' }
function toast(error: unknown) { uni.showToast({ title: errorMessage(error), icon: 'none' }) }
</script>

<style scoped>
@import "../community/community.css";

.page{--c-green:#0BBF63;--c-deep:#08A152;--c-soft:#E7F9EF;--c-softer:#F0FBF5;--c-line:#EDEFEF;--c-canvas:#F4F6F4;--t1:#191B1F;--t2:#767C85;--t3:#AEB3BB;--c-red:#FF3B30;--c-orange:#F2620A;min-height:100vh;padding:var(--tm-custom-header-top,calc(env(safe-area-inset-top) + 8px)) 22rpx 260rpx;box-sizing:border-box;background:radial-gradient(circle at 92% 2%,rgba(11,191,99,.1),transparent 300rpx),linear-gradient(180deg,#F2FAF5 0,#F4F6F4 420rpx);color:var(--t1)}
text{box-sizing:border-box}

/* 顶部标题栏 */
.wall-head{display:flex;align-items:center;justify-content:space-between;gap:16rpx;padding:6rpx 2rpx 4rpx}
.wall-title{color:var(--t1);font-size:22px;font-weight:900;letter-spacing:1rpx}
.wall-actions{display:flex;align-items:center;gap:14rpx}
.icon-action{display:flex;align-items:center;justify-content:center;width:64rpx;height:64rpx;margin:0;padding:0;border:0;border-radius:50%;background:#fff;box-shadow:0 8rpx 22rpx rgba(23,26,23,.07);line-height:64rpx}
.icon-action::after{border:0}
.bell-glyph{font-size:17px;line-height:1}
.icon-action.has-dot{position:relative}
.icon-action.has-dot::after{content:'';position:absolute;right:12rpx;top:12rpx;width:12rpx;height:12rpx;border:3rpx solid #fff;border-radius:50%;background:var(--c-red)}
.publish-btn{height:64rpx;margin:0;padding:0 26rpx;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);box-shadow:0 10rpx 22rpx rgba(11,191,99,.28);color:#fff;font-size:14px;font-weight:800;line-height:64rpx}
.publish-btn::after{border:0}

/* 搜索面板 */
.search-panel{display:flex;align-items:center;gap:16rpx;margin-top:14rpx;padding:10rpx 18rpx;border-radius:999rpx;background:#fff;box-shadow:0 10rpx 26rpx rgba(23,26,23,.06)}
.search-panel input{height:60rpx;flex:1;font-size:14px}
.search-panel>text{color:var(--c-deep);font-size:13px;font-weight:700}

/* 主 Tab */
.feed-tabs{display:flex;align-items:center;gap:34rpx;margin:18rpx 4rpx 4rpx}
.feed-tab{position:relative;padding:8rpx 2rpx;color:var(--t2);font-size:16px;font-weight:700}
.feed-tab.active{color:var(--t1);font-size:19px;font-weight:900}
.feed-tab.active::after{content:'';position:absolute;left:50%;bottom:-8rpx;width:34rpx;height:6rpx;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);transform:translateX(-50%)}
.feed-tab.mine-tab{margin-left:auto;padding:8rpx 20rpx;border:1rpx dashed #9FD8B6;border-radius:999rpx;background:var(--c-softer);color:var(--c-deep);font-size:12px}
.feed-tab.mine-tab.active{border-color:transparent;background:linear-gradient(135deg,#12D978,#08A152);color:#fff}

/* 吸顶分类栏 */
.sticky-bar{position:sticky;z-index:60;top:var(--tm-custom-header-top,calc(env(safe-area-inset-top) + 8px));margin:14rpx -22rpx 0;padding:10rpx 22rpx 12rpx;background:rgba(243,250,245,.94);backdrop-filter:blur(10px);white-space:nowrap}
.category-row{display:inline-flex;align-items:center;gap:12rpx;padding-right:28rpx}
.category-tab{padding:13rpx 26rpx;border-radius:999rpx;background:#fff;color:var(--t2);font-size:13px;font-weight:700;box-shadow:0 4rpx 12rpx rgba(23,26,23,.04)}
.category-tab.active{background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-weight:800;box-shadow:0 8rpx 20rpx rgba(11,191,99,.24)}
.feed-hint{padding:10rpx 6rpx;color:var(--t3);font-size:12px}

/* 轻量工具条（公约/热榜/快捷入口合并横滑，仅发现页） */
.tool-scroll{margin:14rpx -22rpx 0;padding:0 22rpx;box-sizing:border-box;white-space:nowrap}
.tool-row{display:inline-flex;gap:12rpx;padding:4rpx 28rpx 8rpx 2rpx}
.tool-chip{display:inline-flex;align-items:center;gap:12rpx;padding:14rpx 20rpx 14rpx 14rpx;border-radius:18rpx;background:#fff;box-shadow:0 6rpx 16rpx rgba(23,26,23,.05);vertical-align:top}
.chip-icon{display:flex;align-items:center;justify-content:center;width:52rpx;height:52rpx;flex:none;border-radius:14rpx;font-size:13px;font-weight:900}
.guide-chip{background:linear-gradient(135deg,#E7F9EF,#F0FBF5)}
.guide-check{background:var(--c-green);color:#fff}
.hot-icon{background:#FFEEEA;color:var(--c-red)}
.chip-copy{min-width:0}
.chip-title{display:block;overflow:hidden;max-width:200rpx;color:var(--t1);font-size:12px;font-weight:800;text-overflow:ellipsis;white-space:nowrap}
.chip-sub{display:block;overflow:hidden;max-width:160rpx;margin-top:3rpx;color:var(--t3);font-size:10px;text-overflow:ellipsis;white-space:nowrap}
.quick-icon image{width:34rpx;height:34rpx}
.quick-icon text{font-size:13px;font-weight:900}

/* Feed 标题 */
.feed-heading{display:flex;align-items:center;justify-content:space-between;gap:16rpx;margin:26rpx 2rpx 6rpx}
.feed-heading-left{display:flex;align-items:center;gap:14rpx;min-width:0}
.search-glyph{display:flex;align-items:center;justify-content:center;width:52rpx;height:52rpx;flex:none;border-radius:50%;background:#fff;color:var(--c-deep);font-size:18px;font-weight:800;box-shadow:0 6rpx 16rpx rgba(23,26,23,.06)}
.feed-title{position:relative;display:block;padding-left:16rpx;color:var(--t1);font-size:17px;font-weight:900}
.feed-title::before{content:'';position:absolute;left:0;top:6rpx;bottom:6rpx;width:6rpx;border-radius:999rpx;background:linear-gradient(180deg,#12D978,#08A152)}
.feed-copy{display:block;margin-top:4rpx;color:var(--t3);font-size:11px}
.feed-heading-links{display:flex;align-items:center;gap:12rpx;flex:none}
.group-link{padding:10rpx 16rpx;border-radius:999rpx;background:var(--c-soft);color:var(--c-deep);font-size:11px;font-weight:800}

/* 帖子卡片 */
.post-card,.mine-card{margin-top:14rpx;padding:26rpx;border-radius:24rpx;background:#fff;box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.post-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16rpx}
.author-row{display:flex;align-items:center;gap:14rpx;min-width:0}
.author-avatar,.comment-avatar{display:flex;align-items:center;justify-content:center;flex:none;overflow:hidden;border-radius:50%;background:linear-gradient(145deg,#DFF5E7,#E7F9EF);color:var(--c-deep);font-weight:900}
.author-avatar{width:76rpx;height:76rpx;font-size:15px}
.author-avatar image{width:100%;height:100%}
.author-info{min-width:0}
.author-name-row{display:flex;align-items:center;gap:8rpx}
.author-name{overflow:hidden;max-width:240rpx;color:var(--t1);font-size:14px;font-weight:850;text-overflow:ellipsis;white-space:nowrap}
.verified-badge{padding:3rpx 10rpx;flex:none;border-radius:8rpx;background:#FFF3E2;color:#D97706;font-size:10px;font-weight:800}
.talent-badge{padding:3rpx 10rpx;flex:none;border-radius:8rpx;background:#F3E8FF;color:#7E22CE;font-size:10px;font-weight:800}
.post-time{display:block;margin-top:4rpx;color:var(--t3);font-size:10px}
.head-right{display:flex;align-items:center;gap:10rpx;flex:none}
.follow-btn{height:52rpx;margin:0;padding:0 22rpx;border:1rpx solid var(--c-green);border-radius:999rpx;background:#fff;color:var(--c-deep);font-size:12px;font-weight:800;line-height:50rpx}
.follow-btn::after{border:0}
.follow-btn.followed{border-color:#C9E7D4;background:var(--c-softer);color:var(--t2)}
.follow-btn[disabled]{opacity:.6}
.more{padding:10rpx 6rpx;color:var(--t3);font-weight:900}
.post-title{display:block;margin-top:18rpx;color:var(--t1);font-size:15px;font-weight:850;line-height:1.5}
.topic-prefix{color:var(--c-green)}
.post-content{display:block;margin-top:8rpx;color:#3E454D;font-size:14px;line-height:1.7;white-space:pre-wrap;word-break:break-word}
.post-content.collapsed{display:-webkit-box;overflow:hidden;-webkit-box-orient:vertical;-webkit-line-clamp:3}
.content-link{color:#1677FF;text-decoration:underline;word-break:break-all}
.expand-link{display:block;margin-top:8rpx;color:var(--c-deep);font-size:13px;font-weight:700}
.media-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8rpx;margin-top:16rpx}
.media-grid.count-1{grid-template-columns:1fr}
.media-grid.count-2{grid-template-columns:repeat(2,1fr)}
.post-image{width:100%;height:180rpx;border-radius:14rpx;background:var(--c-canvas)}
.count-1 .post-image{height:320rpx}
.post-video{display:block;width:100%;height:360rpx;margin-top:16rpx;border-radius:14rpx;background:#111}
.goods-chip{display:flex;align-items:center;gap:14rpx;margin-top:16rpx;padding:14rpx 18rpx;border-radius:16rpx;background:#f7fbf8;border:1rpx solid #d3ecd8}
.goods-chip.disabled{background:#f5f5f5;border-color:#e5e5e5;opacity:.75}
.goods-chip-cover{width:72rpx;height:72rpx;border-radius:10rpx;background:#eef0ee;flex:none}
.goods-chip-placeholder{width:72rpx;height:72rpx;line-height:72rpx;text-align:center;border-radius:10rpx;background:linear-gradient(135deg,#ffe4cc,#ffd0a8);font-size:32rpx;flex:none}
.goods-chip-name{flex:1;min-width:0;font-size:24rpx;font-weight:700;color:#191b1f;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.goods-chip-price{font-size:26rpx;font-weight:800;color:#f2620a;flex:none}
.goods-chip-buy{padding:6rpx 14rpx;border-radius:999rpx;background:#08a152;color:#fff;font-size:20rpx;font-weight:700;flex:none}
.goods-chip-buy-disabled{background:#b8b8b8}
.loc-chip{display:inline-flex;align-items:center;gap:8rpx;margin-top:14rpx;padding:8rpx 16rpx;border-radius:999rpx;background:#F2F6F4;color:var(--t2);font-size:11px}
.loc-pin{color:var(--c-deep);font-size:12px}
.post-meta{display:flex;align-items:center;justify-content:space-between;margin-top:18rpx;padding-top:16rpx;border-top:1rpx solid #F2F4F3;color:var(--t3);font-size:12px}
.meta-left{display:flex;align-items:center;gap:36rpx}
.post-meta .liked{color:var(--c-red);font-weight:900}
.post-meta .favored{color:#F5A623;font-weight:900}
.share-btn{display:flex;align-items:center;justify-content:center;width:56rpx;height:48rpx;margin:0;padding:0;border:0;background:transparent;color:var(--t3);font-size:15px;line-height:48rpx}
.share-btn::after{border:0}
.share-glyph{padding:4rpx 8rpx;color:var(--t3);font-size:15px}

/* 评论面板 */
.comments-panel{margin-top:16rpx;padding:16rpx;border-radius:18rpx;background:#F7F9F7}
.comment-compose{padding:16rpx 20rpx;border-radius:999rpx;background:#fff;color:var(--t3);font-size:13px}
.comments-state{padding:22rpx;text-align:center;color:var(--t2);font-size:13px}
.comments-state.error{color:var(--c-red)}
.comment-row{display:flex;gap:12rpx;padding:16rpx 0;border-bottom:1rpx solid #EDEFEF}
.comment-row:last-child{border-bottom:0}
.comment-row.reply-row{margin-left:40rpx;padding-left:14rpx;border-left:3rpx solid #CDE8D2}
.comment-avatar{width:48rpx;height:48rpx;font-size:12px}
.comment-main{min-width:0;flex:1}
.comment-author,.comment-content{display:block}
.comment-author{color:var(--t1);font-size:13px;font-weight:800}
.comment-reply-target{margin-left:6rpx;color:var(--c-deep);font-size:12px;font-weight:700}
.comment-content{margin-top:4rpx;color:#3E454D;font-size:13px;line-height:1.6}
.comment-main>view{display:flex;gap:20rpx;margin-top:8rpx;color:var(--t3);font-size:12px}

/* 状态卡 */
.state-card{margin-top:16rpx;padding:56rpx 28rpx;border-radius:24rpx;background:#fff;text-align:center;box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.state-illustration{display:flex;align-items:center;justify-content:center;width:96rpx;height:96rpx;margin:0 auto;border-radius:28rpx;background:var(--c-soft);color:var(--c-deep);font-size:22px;font-weight:900}
.state-title{display:block;margin-top:24rpx;color:var(--t1);font-size:16px;font-weight:900}
.state-copy{display:block;margin:10rpx auto 0;max-width:460rpx;color:var(--t2);font-size:13px;line-height:1.6}
.strict-note{display:inline-block;margin-top:16rpx;padding:8rpx 20rpx;border-radius:999rpx;background:#F1F5F1;color:#5C7264;font-size:12px;line-height:1.5}
.state-card button,.load-more{height:72rpx;margin:24rpx auto 0;padding:0 40rpx;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:13px;font-weight:800;line-height:72rpx;box-shadow:0 10rpx 24rpx rgba(11,191,99,.22)}
.state-card button::after,.load-more::after,.mine-hero button::after,.mine-actions button::after,.sheet-cancel::after,.publish-fab::after{border:0}
.error-card .state-illustration{background:#FFEEEA;color:var(--c-red)}
.skeleton-card{height:260rpx}
.load-more{display:block;width:320rpx;padding:0}
.list-end{display:block;padding:36rpx 0;text-align:center;color:var(--t3);font-size:12px}

/* 推广广告与置顶 */
.sponsored-card{margin-top:14rpx;padding:24rpx 26rpx;border:1rpx solid #DDF3E7;border-radius:24rpx;background:linear-gradient(135deg,#F0FBF5,#FFF);box-shadow:0 10rpx 28rpx rgba(23,26,23,.05)}
.sponsored-head{display:flex;align-items:center;gap:10rpx}
.sponsored-badge{padding:4rpx 10rpx;border-radius:6rpx;background:var(--c-green);color:#fff;font-size:10px;font-weight:800}
.sponsored-section{color:var(--t2);font-size:11px;font-weight:700}
.sponsored-content{display:block;margin-top:12rpx;color:#2F363D;font-size:14px;line-height:1.65;white-space:pre-wrap}
.sponsored-images{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8rpx;margin-top:14rpx}
.sponsored-images image{width:100%;height:170rpx;border-radius:14rpx;background:#EFF5F1}
.sponsored-images image:only-child{grid-column:span 3;height:260rpx}
.post-pinned{border:1rpx solid #CDEFDC}
.pin-flag{margin-left:2rpx;padding:3rpx 10rpx;border-radius:8rpx;background:#E7F9EF;color:#08A152;font-size:10px;font-weight:800}
.goods-flag{margin-left:2rpx;padding:3rpx 10rpx;border-radius:8rpx;background:#FFF4E5;color:#F2620A;font-size:10px;font-weight:800}

/* 我的发布 */
.mine-hero{display:flex;align-items:center;justify-content:space-between;margin-top:20rpx;padding:28rpx;border-radius:24rpx;background:linear-gradient(135deg,#E7F9EF,#F0FBF5);box-shadow:0 10rpx 26rpx rgba(11,191,99,.1)}
.mine-hero>view text{display:block}
.mine-hero>view text:first-child{color:var(--t1);font-size:16px;font-weight:900}
.mine-hero>view text:last-child{margin-top:5rpx;color:var(--t2);font-size:12px}
.mine-hero button{width:auto;height:60rpx;margin:0;padding:0 24rpx;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:12px;font-weight:800;line-height:60rpx;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.mine-summary{display:grid;grid-template-columns:repeat(3,1fr);margin-top:16rpx;border-radius:20rpx;background:#fff;box-shadow:0 8rpx 22rpx rgba(23,26,23,.04)}
.mine-summary.four-cols{grid-template-columns:repeat(4,1fr)}
.mine-summary view{padding:22rpx;text-align:center}
.mine-summary view+view{border-left:1rpx solid #F2F4F3}
.mine-summary strong,.mine-summary text{display:block}
.mine-summary strong{color:var(--t1);font-size:17px}
.mine-summary text{margin-top:4rpx;color:var(--t3);font-size:11px}
.mine-head{display:flex;align-items:center;justify-content:space-between;color:var(--t3);font-size:12px}
.mine-head-left{display:flex;align-items:center;gap:8rpx;flex-wrap:wrap;min-width:0}
.pin-pill{padding:5rpx 12rpx;border-radius:999rpx;font-size:10px;font-weight:800}
.pin-success{background:#E7F9EF;color:#08A152}
.pin-pending{background:#EAF2FF;color:#3B82F6}
.pin-warning{background:#FFF4E5;color:#D97706}
.pin-danger{background:#FFEEEA;color:#FF3B30}
.status-pill{padding:5rpx 14rpx;border-radius:999rpx;font-size:11px;font-weight:800}
.status-success{background:#E7F9EF;color:#08A152}
.status-pending{background:#EAF2FF;color:#3B82F6}
.status-danger{background:#FFEEEA;color:#FF3B30}
.status-muted{background:#F2F4F3;color:#9AA3AD}
.mine-title{display:block;margin-top:16rpx;color:var(--t1);font-size:15px;font-weight:850}
.mine-content{display:-webkit-box;overflow:hidden;margin-top:8rpx;color:var(--t2);font-size:13px;line-height:1.6;-webkit-box-orient:vertical;-webkit-line-clamp:2}
.review-note{margin-top:14rpx;padding:14rpx 16rpx;border-radius:14rpx;background:#FFEEEA;color:#D0322B;font-size:12px;line-height:1.5}
.mine-actions{display:flex;align-items:center;justify-content:flex-end;gap:12rpx;margin-top:16rpx}
.mine-actions button{width:auto;height:56rpx;margin:0;padding:0 22rpx;border:1rpx solid var(--c-line);border-radius:999rpx;background:#fff;color:var(--t2);font-size:12px;font-weight:700;line-height:52rpx}
.mine-actions button.danger{border-color:#FFC9C4;color:var(--c-red)}
.mine-actions button.pin-action{border-color:#BFE9D0;color:var(--c-deep)}

/* 发布 Sheet */
.sheet-mask{position:fixed;z-index:1200;inset:0;display:flex;align-items:flex-end;justify-content:center;background:rgba(15,20,16,.45);backdrop-filter:blur(4px)}
.publish-sheet{max-height:90vh;overflow-y:auto;width:100%;max-width:750rpx;padding:16rpx 28rpx calc(28rpx + env(safe-area-inset-bottom));border-radius:32rpx 32rpx 0 0;background:#fff;box-sizing:border-box;box-shadow:0 -16rpx 48rpx rgba(15,20,16,.14)}
.sheet-handle{width:72rpx;height:8rpx;margin:0 auto 20rpx;border-radius:999rpx;background:#E3E7E3}
.sheet-head{display:flex;align-items:center;justify-content:space-between}
.sheet-head>view text{display:block}
.sheet-head>view text:first-child{color:var(--t1);font-size:18px;font-weight:900}
.sheet-head>view text:last-child{margin-top:4rpx;color:var(--t3);font-size:12px}
.sheet-close{display:flex;align-items:center;justify-content:center;width:56rpx;height:56rpx;border-radius:50%;background:#F2F4F3;color:var(--t2);font-size:18px}
/* 微信提醒授权引导 */
.reminder-banner{display:flex;align-items:center;gap:16rpx;margin:20rpx 28rpx 0;padding:20rpx 24rpx;border:1rpx solid #CBE8FF;border-radius:20rpx;background:#EAF7FF}
.reminder-text{flex:1;color:#1B5E8A;font-size:12px;line-height:1.5}
.reminder-action{flex:none;padding:10rpx 24rpx;border-radius:999rpx;background:#2B8DE0;color:#fff;font-size:12px;font-weight:700}
.publish-title{text-align:center;color:var(--t1);font-size:34rpx;font-weight:750;line-height:52rpx;margin:20rpx 0 24rpx}
.publish-grid{display:flex;flex-wrap:wrap;justify-content:center;row-gap:12rpx}
.publish-option{box-shadow:none;display:flex;flex-direction:column;align-items:center;width:33.333%;margin:0;padding:16rpx 0 20rpx;background:#fff;line-height:1.45;border-radius:24rpx}
.publish-grid.paired .publish-option{width:50%}
.publish-option::after{border:none}
.publish-option.option-pressed{background:#eff9f3}
.option-icon{display:block;width:92rpx;height:76rpx;margin-bottom:12rpx}
.option-title{color:var(--t1);font-size:28rpx;font-weight:700}
.option-note{margin-top:4rpx;color:#69766f;font-size:22rpx;font-weight:400}
.sheet-cancel{margin-top:24rpx;border-radius:24rpx;background:#f3f6f4;color:var(--t2);font-size:28rpx;font-weight:600;line-height:88rpx}

/* 置顶套餐 Sheet */
.pin-sheet{width:100%;max-width:750rpx;max-height:82vh;overflow-y:auto;padding:16rpx 28rpx calc(24rpx + env(safe-area-inset-bottom));border-radius:32rpx 32rpx 0 0;background:#fff;box-sizing:border-box;box-shadow:0 -16rpx 48rpx rgba(15,20,16,.14)}
.pin-state{padding:36rpx 0;text-align:center;color:var(--t2);font-size:13px}
.pin-error{color:var(--c-red)}
.pin-retry{display:block;margin-top:12rpx;color:var(--c-deep);font-weight:800}
.pin-post-title{display:block;margin-top:18rpx;padding:16rpx 18rpx;border-radius:16rpx;background:#F7F9F7;color:var(--t1);font-size:13px;font-weight:700;line-height:1.5}
.pin-packages{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10rpx;margin-top:16rpx}
.pin-package{display:flex;flex-direction:column;justify-content:space-between;padding:18rpx 12rpx;border:2rpx solid #EDEFEF;border-radius:18rpx;background:#fff;text-align:center}
.pin-package.on{border-color:var(--c-green);background:#F0FBF5;box-shadow:0 8rpx 18rpx rgba(11,191,99,.12)}
.pin-package-copy text{display:block}
.pin-package-name{color:var(--t1);font-size:13px;font-weight:800}
.pin-package-days{margin-top:4rpx;color:var(--t3);font-size:10px}
.pin-package-price{margin-top:10rpx;color:var(--c-deep);font-size:15px;font-weight:900}
.pin-pay-head{margin-top:22rpx;color:var(--t1);font-size:14px;font-weight:800}
.pin-pay{display:flex;align-items:center;gap:14rpx;margin-top:12rpx;padding:18rpx;border:2rpx solid #EDEFEF;border-radius:18rpx}
.pin-pay.on{border-color:var(--c-green);background:#F0FBF5}
.pin-pay.disabled{opacity:.55}
.pin-pay-icon{display:flex;align-items:center;justify-content:center;width:52rpx;height:52rpx;flex:none;border-radius:14rpx;font-size:13px;font-weight:900}
.pin-pay-icon.wallet{background:#E7F9EF;color:#08A152}
.pin-pay-icon.saobei{background:#EAF3FF;color:#1677FF}
.pin-pay-icon.wechat{background:#EAF7EE;color:#07C160}
.pin-pay-copy{min-width:0;flex:1}
.pin-pay-copy text{display:block;color:var(--t1);font-size:13px;font-weight:800}
.pin-pay-sub{margin-top:3rpx;color:var(--t3);font-size:10px;font-weight:400;line-height:1.4}
.pin-radio{color:var(--c-green);font-size:16px;font-weight:900}
.pin-summary{display:flex;align-items:center;justify-content:space-between;margin-top:20rpx;padding-top:16rpx;border-top:1rpx solid #F2F4F3;color:var(--t2);font-size:13px}
.pin-summary-amount{color:var(--c-orange);font-size:19px;font-weight:900}
.pin-submit{height:80rpx;margin-top:18rpx;border:0;border-radius:999rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:15px;font-weight:800;line-height:80rpx;box-shadow:0 12rpx 26rpx rgba(11,191,99,.28)}
.pin-submit::after{border:0}
.pin-submit[disabled]{opacity:.45;box-shadow:none}

/* 悬浮发布按钮 */


/* ============================================================
   风格二 · 社区新版（由后台装修方案 style_version = v2 开启）
   仅覆盖视觉，不改动结构与交互；风格一保持原样。
   ============================================================ */
.page.style-v2{
  --c-green:#16B364;--c-deep:#0B7A46;--c-soft:#DDF4E7;--c-softer:#F1FAF4;--c-line:#E9E6DC;
  background:#F7F5EF;
  color:#12211A;
}
.style-v2 .wall-head{padding:10rpx 2rpx 6rpx}
.style-v2 .wall-title{font-size:23px;font-weight:900;letter-spacing:-.4rpx;color:#12211A}
.style-v2 .icon-action{width:68rpx;height:68rpx;border:1rpx solid #ECEAE1;border-radius:22rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04)}
.style-v2 .publish-btn{height:68rpx;border-radius:22rpx;background:linear-gradient(145deg,#19C078,#08713F);box-shadow:0 12rpx 24rpx -12rpx rgba(8,113,63,.6);font-size:13px;font-weight:800;line-height:68rpx}

.style-v2 .search-panel{border:1rpx solid #ECEAE1;border-radius:24rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04)}

.style-v2 .feed-tabs{gap:36rpx;margin:22rpx 4rpx 6rpx}
.style-v2 .feed-tab{padding:8rpx 0;color:#63776B;font-size:15px;font-weight:600}
.style-v2 .feed-tab.active{color:#12211A;font-size:19px;font-weight:800}
.style-v2 .feed-tab.active::after{bottom:-8rpx;width:38rpx;height:7rpx;background:#0B7A46}
.style-v2 .feed-tab.mine-tab{padding:9rpx 22rpx;border:1rpx solid #DDE7DF;border-radius:18rpx;background:#fff;color:#0B7A46;font-size:12px}
.style-v2 .feed-tab.mine-tab.active{border-color:transparent;background:#04331F;color:#fff}

.style-v2 .sticky-bar{background:rgba(247,245,239,.95)}
.style-v2 .category-tab{padding:12rpx 26rpx;border:1rpx solid #ECEAE1;border-radius:18rpx;background:#fff;color:#63776B;font-weight:600;box-shadow:none}
.style-v2 .category-tab.active{border-color:#04331F;background:#04331F;color:#fff;font-weight:700;box-shadow:0 10rpx 20rpx -12rpx rgba(4,51,31,.7)}

.style-v2 .tool-chip{padding:14rpx 20rpx 14rpx 14rpx;border:1rpx solid #ECEAE1;border-radius:20rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04)}
.style-v2 .guide-chip{background:linear-gradient(135deg,#F1FAF4,#fff);border-color:#DDF4E7}
.style-v2 .chip-icon{border-radius:14rpx}
.style-v2 .chip-title{font-weight:700;color:#12211A}
.style-v2 .chip-sub{color:#93A49A}

.style-v2 .feed-title{font-size:17px;font-weight:800}
.style-v2 .feed-title::before{width:7rpx;border-radius:4rpx;background:#0B7A46}
.style-v2 .feed-copy{color:#93A49A}
.style-v2 .group-link{border:1rpx solid #DDF4E7;border-radius:14rpx;background:#F1FAF4;color:#0B7A46;font-weight:700}

.style-v2 .post-card,.style-v2 .mine-card{margin-top:16rpx;padding:28rpx;border-radius:40rpx;background:#fff;box-shadow:0 2rpx 8rpx rgba(18,33,26,.04),0 18rpx 34rpx -22rpx rgba(18,33,26,.2)}
.style-v2 .author-avatar{width:72rpx;height:72rpx;background:linear-gradient(145deg,#DDF4E7,#F1FAF4);color:#0B7A46}
.style-v2 .author-name{font-size:14px;font-weight:800;color:#12211A}
.style-v2 .verified-badge{border-radius:6rpx;background:#FEF4DC;color:#8A5A00}
.style-v2 .post-time{color:#93A49A}
.style-v2 .post-title{margin-top:20rpx;font-size:15px;font-weight:800;line-height:1.5;color:#12211A}
.style-v2 .topic-prefix{color:#0B7A46}
.style-v2 .post-content{margin-top:10rpx;color:#34473C;font-size:13px;line-height:1.75}
.style-v2 .post-image,.style-v2 .post-video{border-radius:18rpx}
.style-v2 .loc-chip{border-radius:12rpx;background:#F4F2EB;color:#63776B}
.style-v2 .post-meta{border-top:1rpx solid #F4F2EB;color:#93A49A}
.style-v2 .post-pinned{border-color:#DDF4E7;background:linear-gradient(180deg,#F7FDF9,#fff)}
.style-v2 .pin-flag{border-radius:6rpx;background:#DDF4E7;color:#0B7A46}
.style-v2 .sponsored-card{border-color:#DDF4E7;border-radius:40rpx;background:linear-gradient(135deg,#F1FAF4,#fff);box-shadow:0 18rpx 34rpx -22rpx rgba(18,33,26,.2)}
.style-v2 .sponsored-badge{border-radius:6rpx;background:#0B7A46}
.style-v2 .sponsored-content{color:#34473C}

.style-v2 .state-card{border-radius:40rpx;box-shadow:0 18rpx 34rpx -22rpx rgba(18,33,26,.2)}
.style-v2 .state-card button,.style-v2 .load-more{background:linear-gradient(145deg,#19C078,#08713F);box-shadow:0 12rpx 24rpx -14rpx rgba(8,113,63,.6)}
.style-v2 .publish-fab{border-radius:34rpx;background:linear-gradient(145deg,#19C078,#08713F);box-shadow:0 18rpx 34rpx -16rpx rgba(8,113,63,.6)}
.style-v2 .publish-sheet,.style-v2 .pin-sheet{border-radius:40rpx 40rpx 0 0}
.style-v2 .pin-package.on{border-color:#16B364;background:#F1FAF4}
.style-v2 .pin-submit{background:linear-gradient(145deg,#19C078,#08713F);border-radius:24rpx}

@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}}


.page.community-green.wall-green {
  --brand:#3864d9;--soft:#eef3ff;--ink:#182947;--t1:#182947;--t2:#586a85;--t3:#75839c;
  --c-green:#416ee5;--c-deep:#315bc9;--c-soft:#eaf1ff;--c-softer:#f5f8ff;--c-canvas:#f4f6fc;--c-line:#e7ebf5;
  padding:0 0 160rpx;background:#f4f6fc!important
}
.wall-green .wall-head.green-top {
  padding-right:20rpx;
  padding-top:max(calc(90rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px));
  padding-bottom:50rpx;
  min-height:calc(196rpx + env(safe-area-inset-top));
}
.wall-green .wall-actions {display:flex;align-items:center;gap:12rpx;margin-left:auto}
.wall-green .wall-search {font-size:38rpx;font-weight:700}
.wall-green .wall-actions .icon-action {width:52rpx;height:52rpx;display:flex;align-items:center;justify-content:center;padding:0;background:#ffffffab;border-radius:50%;margin:0}
.wall-bell {width:44rpx;height:44rpx}
.wall-green .wall-actions .publish-btn {box-shadow:0 5rpx 14rpx #00734430;background:linear-gradient(130deg,#32bc77,#008348);border-radius:36rpx;color:white;font-size:25rpx;padding:0 15rpx;line-height:56rpx;height:56rpx}
.wall-green .feed-tabs {position:relative;margin:-20rpx 0 0;background:white;border-radius:40rpx 40rpx 0 0;justify-content:space-around;padding:10rpx 16rpx;gap:0;border-bottom:1rpx solid #e6eee9}
.wall-green .feed-tabs .feed-tab {font-size:30rpx;color:#475773;padding:15rpx 0;background:none}
.wall-green .feed-tabs .active {color:#2957cb;font-weight:800;border-bottom:6rpx solid #3867df}
.wall-green .sticky-bar {background:white;position:relative;top:auto}
.wall-green .category-row {display:flex;align-items:center;gap:9rpx;padding:18rpx 18rpx 10rpx}
.category-caption {font-size:25rpx;font-weight:700}
.wall-green .category-row .category-tab {border-radius:32rpx;background:#f2f5fa;color:#4a5b75;font-size:22rpx;line-height:48rpx;padding:0 15rpx}
.wall-green .category-row .category-tab.active {color:white;background:linear-gradient(135deg,#588bff,#3b63de)}
.wall-green .tool-row {padding:10rpx 18rpx;gap:14rpx}
.wall-green .tool-row .hot-icon{width:auto;height:auto;font-size:30rpx}
.guide-art{width:42rpx;height:36rpx}
.wall-green .tool-row .tool-chip {gap:8rpx;background:#f3f5ff;color:#535a8d;border:0;box-shadow:none;min-height:60rpx;padding:8rpx 20rpx;border-radius:20rpx}
.wall-green .tool-row .chip-sub {display:none}
.wall-green .tool-row .chip-title,.wall-green .tool-row .chip-icon {color:inherit;background:none}
.wall-green .tool-row .guide-chip{background:#fff2e4;color:#a54c1a}
.wall-green .tool-row .hot-chip:nth-child(3n){background:#fceef4;color:#a0446b}
.wall-green .tool-row .hot-chip:nth-child(3n+1){background:#e9f6ff;color:#236799}
.wall-green .tool-row .hot-chip:nth-child(3n+2){background:#f0eeff;color:#6250b2}
.wall-shortcuts{display:flex;gap:14rpx;padding:18rpx 20rpx}
.wall-shortcuts > view{display:flex;align-items:center;justify-content:center;flex:1;gap:8rpx;min-height:96rpx;border-radius:24rpx;background:white;font-size:24rpx;font-weight:650;white-space:nowrap;color:#263756;box-shadow:0 5rpx 18rpx #344f8b0c}
.wall-shortcuts .shortcut-icon{width:68rpx;height:58rpx;flex:none}
.wall-green .post-card {margin:0 20rpx 18rpx;padding:26rpx 22rpx 22rpx;background:white;border:1rpx solid #e9edf6;border-radius:26rpx;box-shadow:0 5rpx 18rpx #25417b0b}
.wall-green .post-card .post-head{align-items:center}
.wall-green .author-name-row{flex-wrap:wrap;row-gap:5rpx}
.wall-green .author-name,.wall-green .post-time{max-width:100%;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.wall-green .post-card .post-title{margin-top:12rpx;overflow-wrap:anywhere}
.wall-green .post-card .goods-chip-placeholder{display:flex;align-items:center;justify-content:center;background:#f4fffa;border-radius:14rpx}
.wall-green .goods-chip-placeholder .ci{margin:0;width:46rpx;height:46rpx}
.wall-green .post-card .goods-chip-buy:not(.goods-chip-buy-disabled){background:linear-gradient(120deg,#26b86a,#008349)}
.wall-green .post-card .post-meta .ci{width:34rpx;height:34rpx;margin-right:8rpx}
.wall-green .post-card .post-title {font-size:31rpx;line-height:1.45;font-weight:800}
.wall-green .post-card .topic-prefix,.wall-green .post-card .follow-btn {background:#def7eb;color:#007542;border-radius:24rpx;padding:5rpx 14rpx;font-size:23rpx}
.wall-green .post-card .post-content{font-size:27rpx;line-height:1.55;margin-top:6rpx;overflow-wrap:anywhere}
.wall-green .media-grid.count-1 .post-image {height:364rpx;border-radius:19rpx}
.wall-green .publish-fab {
  position:fixed;right:26rpx;bottom:calc(148rpx + env(safe-area-inset-bottom));z-index:calc(var(--tm-z-bottom-nav, 950) + 5);
  display:flex;align-items:center;justify-content:center;white-space:nowrap;height:82rpx;padding:0 32rpx;
  color:white;font-size:29rpx;font-weight:750;border-radius:44rpx;background:linear-gradient(120deg,#ff805a,#ec4766);
  box-shadow:0 12rpx 28rpx rgba(222,69,94,.26);
  /* 真机反馈点击穿透到下层动态：显式声明可点击并独占命中区域 */
  pointer-events:auto;touch-action:manipulation;isolation:isolate;
}
.wall-green .search-panel {position:relative;margin:12rpx 24rpx 36rpx}


.wall-green .sticky-bar,.wall-green .tool-scroll {margin:0;padding:0;box-sizing:border-box;width:100%}
.wall-green .feed-tabs .feed-tab.mine-tab {margin:0;border:0}
.wall-green .feed-tabs .feed-tab.active::after {display:none}
.wall-green .feed-tabs .feed-tab {flex:1;text-align:center}
.wall-green .feed-tabs {padding:10rpx 18rpx 0}
.wall-green .wall-search {position:absolute;left:28rpx;align-self:center}


.wall-green .wall-search {display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;border-radius:50%;background:#ffffffa8}
.wall-green .wall-search image {width:38rpx;height:38rpx}
.wall-green .feed-tabs .feed-tab.active::after {content:'';display:block;position:absolute;left:50%;transform:translateX(-50%);bottom:0;width:68rpx;height:6rpx;border-radius:10rpx;background:#3867df}


.wall-dock{position:sticky;top:0;z-index:65;background:white}
/* Keep the curved tab edge below the title even when the WeChat capsule pushes it down. */
.wall-green .wall-dock .feed-tabs {margin-top:0}
.wall-green .wall-dock .wall-head + .feed-tabs {margin-top:-20rpx}
.wall-green .post-card .head-right .follow-btn{min-width:134rpx;height:50rpx;line-height:50rpx;padding:0 18rpx;color:#285bd5;border:0;background:#edf3ff;font-size:25rpx;font-weight:650}
.wall-green .post-card .head-right .follow-btn::after{border:0}
.wall-green .post-card .head-right .follow-btn.followed{background:#f0f3f1;color:#607669}
.wall-green .post-card .topic-prefix,.wall-green .post-card .goods-flag{color:#5554b6;background:#f1efff;border-radius:14rpx;padding:3rpx 14rpx;font-size:23rpx;font-weight:600}
.wall-green .post-card .author-avatar{height:80rpx;width:80rpx}
.wall-green .post-card .author-name{font-size:29rpx}
.wall-green .post-card .post-head{margin-bottom:10rpx}
.wall-green .post-card .post-meta{padding:18rpx 0 0}
.wall-green .post-card .post-meta .more{color:#27372e;padding:0 12rpx;font-size:27rpx}
.wall-green .standard-meta .meta-left>text:first-child{order:3}
.wall-green .post-meta .share-glyph{width:auto;white-space:nowrap}
.wall-green .post-video{width:100%;height:312rpx;border-radius:18rpx;overflow:hidden}


.search-summary{display:flex;align-items:center;justify-content:space-between;gap:16rpx;padding:24rpx 28rpx;font-size:26rpx;color:#314b3d}
.search-summary>view{min-width:0;overflow-wrap:anywhere}
.search-summary>text{flex:none;color:#345ec8;font-weight:650}
.page.wall-green .load-more{display:block;width:360rpx;margin:24rpx auto 40rpx;padding:0;text-align:center;background:#e9efff;color:#345ec8;box-shadow:none;border-radius:44rpx;font-size:27rpx}

.wall-green .tool-scroll{background:white;padding-bottom:10rpx}
.wall-green .wall-head .green-heading{color:#162a50}
.wall-green .category-row .category-tab.active{box-shadow:none}
.wall-green .post-card .post-meta{color:#66768e;border-color:#edf0f6}
.wall-green .post-card .author-avatar{background:#eaf1ff;color:#345bc7}
.wall-green .post-card .post-time{color:#728099}
.wall-green .post-card .post-meta .meta-left>text,.wall-green .post-card .post-meta .share-glyph{color:#596985}
.wall-green .post-card .post-meta .meta-left .liked{color:#e7516a}
.wall-green .post-card .post-meta .meta-left .favored{color:#b66c0c}
.wall-green .post-card .goods-chip{background:#fff5ea}
.wall-green .post-card .goods-chip-placeholder{color:#ce6829}
.wall-green .mine-hero{background:linear-gradient(120deg,#e4eeff,#f3edff);box-shadow:none}
.wall-green .state-card{margin:0 20rpx 24rpx;padding:58rpx 24rpx;border:0;border-radius:30rpx;box-shadow:0 8rpx 22rpx #334d8809}
.wall-letter{display:block;width:208rpx;height:144rpx;margin:0 auto 20rpx}
.wall-green .state-card button{width:fit-content;max-width:100%;background:#edf3ff;color:#2856be;box-shadow:none}
.wall-green .state-title{color:#1e3050}
.wall-green .state-copy{color:#6a7891}
</style>
