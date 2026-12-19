<template>
  <view v-if="visibleSections.length" class="deco" :style="pageStyle">
    <CampusReward :status="rewardStatus" @close="rewardStatus = null" />
    <view v-if="page.title" class="deco-page-title">{{ page.title }}</view>
    <view v-for="section in visibleSections" :key="section.id" :style="sectionStyle(section)">
      <view
        v-if="section.type === 'campus_hero'"
        class="deco-hero"
        :style="{ height: `${numberValue(section.props.height_rpx, 1180)}rpx` }"
      >
        <image
          v-if="stringValue(section.props.background_url)"
          class="deco-hero-bg"
          :src="assetUrl(stringValue(section.props.background_url))"
          mode="aspectFill"
        />
        <view class="deco-hero-shade" />
        <view class="deco-hero-bokeh b1" />
        <view class="deco-hero-bokeh b2" />
        <view class="deco-hero-bokeh b3" />

        <view v-if="section.props.show_brand !== false" class="deco-hero-brand">
          <text class="deco-hero-mini">{{ stringValue(section.props.brand_text) || '校圈' }}</text>
          <text v-if="stringValue(section.props.location_text)" class="deco-hero-loc">◎ {{ stringValue(section.props.location_text) }}</text>
          <text class="deco-hero-scan">⌗</text>
        </view>

        <view v-if="section.props.show_hotline !== false" class="deco-hero-call">
          <text class="deco-hero-call-ic">☎</text>
          <text class="deco-hero-call-time">{{ stringValue(section.props.hotline_time) || '12:09' }}</text>
          <text class="deco-hero-call-label">{{ stringValue(section.props.hotline_label) || '校园热线' }}</text>
        </view>

        <view class="deco-hero-title">
          <text class="deco-hero-3d">{{ stringValue(section.props.title) || '校圈' }}</text>
          <view class="deco-hero-ribbon">
            <text>{{ stringValue(section.props.subtitle) || '校园生活 · 轻松搞定' }}</text>
          </view>
          <view v-if="section.props.show_tagline !== false && stringValue(section.props.tagline)" class="deco-hero-tagline">
            <text class="deco-hero-tagline-star">✦</text>
            <text>{{ stringValue(section.props.tagline) }}</text>
            <text class="deco-hero-tagline-star">✦</text>
          </view>
        </view>

        <image
          v-if="stringValue(section.props.mascot_url)"
          class="deco-hero-mascot"
          :src="assetUrl(stringValue(section.props.mascot_url))"
          mode="aspectFill"
        />
        <image
          v-if="stringValue(section.props.prop_tea_url)"
          class="deco-hero-prop tea"
          :src="assetUrl(stringValue(section.props.prop_tea_url))"
          mode="aspectFill"
        />
        <image
          v-if="stringValue(section.props.prop_bag_url)"
          class="deco-hero-prop bag"
          :src="assetUrl(stringValue(section.props.prop_bag_url))"
          mode="aspectFill"
        />

        <view class="deco-hero-services">
          <view
            v-for="(item, index) in heroServiceItems(section)"
            :key="index"
            class="deco-hero-svc"
            :class="`tone-${stringValue(item.tone) || 'blue'}`"
            @click="navigate(stringValue(item.link_type), item)"
          >
            <view class="deco-hero-svc-ic">
              <image
                v-if="stringValue(item.icon_url)"
                :src="assetUrl(stringValue(item.icon_url))"
                mode="aspectFill"
                class="deco-hero-svc-img"
              />
              <text v-else-if="stringValue(item.mark)" class="deco-hero-svc-mark">{{ stringValue(item.mark) }}</text>
              <image v-else src="/static/icons/cat-all.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" />
            </view>
            <text class="deco-hero-svc-label">{{ stringValue(item.label) }}</text>
            <text class="deco-hero-svc-sub">{{ stringValue(item.subtitle) }}</text>
            <view class="deco-hero-svc-go"><text>GO</text><text class="deco-hero-svc-arrow">›</text></view>
          </view>
        </view>
      </view>

      <view
        v-else-if="section.type === 'campus_page_hero'"
        class="deco-phero"
        :style="{ height: `${numberValue(section.props.height_rpx, 380)}rpx` }"
      >
        <image
          v-if="stringValue(section.props.background_url)"
          class="deco-phero-bg"
          :src="assetUrl(stringValue(section.props.background_url))"
          mode="aspectFill"
        />
        <view class="deco-phero-shade" />
        <view class="deco-phero-bokeh b1" />
        <view class="deco-phero-bokeh b2" />
        <view v-if="section.props.show_brand !== false" class="deco-phero-brand">
          <text class="deco-phero-mini">{{ stringValue(section.props.brand_text) || '校圈' }}</text>
          <text v-if="stringValue(section.props.location_text)" class="deco-phero-loc">◎ {{ stringValue(section.props.location_text) }}</text>
          <text class="deco-phero-scan">⌗</text>
        </view>
        <view class="deco-phero-title">
          <text class="deco-phero-3d">{{ stringValue(section.props.title) || '校园圈' }}</text>
          <view v-if="stringValue(section.props.ribbon)" class="deco-phero-ribbon">
            <text>{{ stringValue(section.props.ribbon) }}</text>
          </view>
        </view>
        <view v-if="section.props.show_search !== false" class="deco-phero-search" @click="emit('search')">
          <text class="deco-phero-search-ic">⌕</text>
          <text class="deco-phero-search-ph">{{ stringValue(section.props.search_placeholder) || '搜索帖子、同学或话题' }}</text>
          <view
            v-if="section.props.show_bell !== false"
            class="deco-phero-bell"
            @click.stop="navigate('notifications', section.props)"
          ><image src="/static/mine/bell.svg" mode="aspectFit" style="width:30rpx;height:30rpx;vertical-align:middle;flex:none" /></view>
        </view>
      </view>

      <view v-else-if="section.type === 'banner'" class="deco-banner-wrap">
        <swiper
          class="deco-banner"
          :style="{ height: `${numberValue(section.props.height_rpx, 280)}rpx`, borderRadius: `${numberValue(section.props.radius_rpx, 24)}rpx` }"
          :autoplay="boolValue(section.props.autoplay, true)"
          :interval="numberValue(section.props.interval_ms, 4500)"
          :duration="numberValue(section.props.duration_ms, 300)"
          :current="bannerCurrent(section.id)"
          circular
          @change="onBannerChange(section.id, $event)"
        >
          <swiper-item v-for="(item, index) in bannerItems(section)" :key="index">
            <view class="deco-banner-item" @click="navigate(stringValue(item.link_type), item)">
              <image v-if="stringValue(item.image_url)" :src="assetUrl(stringValue(item.image_url))" mode="aspectFill" class="deco-banner-img" />
              <view v-else class="deco-banner-img deco-placeholder">轮播图</view>
              <view v-if="section.props.show_title !== false" class="deco-banner-mask">
                <text v-if="stringValue(item.title)" class="deco-banner-title">{{ stringValue(item.title) }}</text>
                <text v-if="stringValue(item.subtitle)" class="deco-banner-sub">{{ stringValue(item.subtitle) }}</text>
                <text v-if="stringValue(item.button_text)" class="deco-banner-btn">{{ stringValue(item.button_text) }}</text>
              </view>
            </view>
          </swiper-item>
        </swiper>
        <view
          v-if="stringValue(section.props.indicator) !== 'none'"
          class="deco-banner-indicator"
          :class="'pos-' + (stringValue(section.props.indicator_position) || 'bottom-right')"
        >
          <text v-if="stringValue(section.props.indicator) === 'numbers'" class="deco-banner-indicator-num">{{ bannerCurrent(section.id) + 1 }}/{{ Math.max(1, bannerItems(section).length) }}</text>
          <view
            v-else
            v-for="(item, index) in bannerItems(section)"
            :key="index"
            class="deco-banner-dot"
            :class="{ 'is-active': index === bannerCurrent(section.id), 'is-bar': stringValue(section.props.indicator) === 'bars' }"
          />
        </view>
      </view>

      <view v-else-if="section.type === 'nav_bar'" class="deco-nav" :class="{ 'is-border': section.props.show_border === true }" @click="navigate(stringValue(section.props.link_type), section.props)">
        <view class="deco-nav-main">
          <text class="deco-nav-title">{{ stringValue(section.props.title) || '页面标题' }}</text>
          <text v-if="stringValue(section.props.subtitle)" class="deco-nav-sub">{{ stringValue(section.props.subtitle) }}</text>
        </view>
        <text v-if="stringValue(section.props.link_type) && stringValue(section.props.link_type) !== 'none'" class="deco-nav-more">›</text>
      </view>

      <view v-else-if="section.type === 'search_box'" class="deco-search" @click="navigate(stringValue(section.props.link_type) || 'products', section.props)">
        <text class="deco-search-ico">⌕</text>
        <text class="deco-search-ph">{{ stringValue(section.props.placeholder) || '搜索任务、商品或帖子' }}</text>
      </view>

      <view v-else-if="section.type === 'announcement'" class="deco-announce" @click="navigate(stringValue(section.props.link_type), section.props)">
        <view class="deco-announce-icon" :style="{ width: `${numberValue(section.props.icon_size_rpx, 48)}rpx`, height: `${numberValue(section.props.icon_size_rpx, 48)}rpx` }">
          <image v-if="stringValue(section.props.icon_url)" :src="assetUrl(stringValue(section.props.icon_url))" mode="aspectFit" class="deco-announce-icon-img" />
          <text v-else>{{ stringValue(section.props.icon_text) || '公' }}</text>
        </view>
        <view class="deco-announce-main">
          <text class="deco-announce-title" :style="{ fontSize: `${numberValue(section.props.title_size_rpx, 28)}rpx` }">{{ stringValue(section.props.title) || '平台公告' }}</text>
          <view class="deco-announce-view">
            <view
              v-if="announcementNodes(section)"
              class="deco-announce-viewport"
            >
              <text
                v-if="section.props.scroll !== false"
                class="deco-announce-marquee"
                :style="{ color: stringValue(section.props.text_color) || '#8A6A1F', animationDuration: `${14 - numberValue(section.props.speed, 3) * 2}s` }"
              >{{ announcementNodes(section) }}　　{{ announcementNodes(section) }}</text>
              <text
                v-else
                class="deco-announce-content"
                :style="{ color: stringValue(section.props.text_color) || '#8A6A1F' }"
              >{{ announcementNodes(section) }}</text>
            </view>
          </view>
        </view>
        <text v-if="section.props.show_arrow !== false" class="deco-announce-arrow">›</text>
      </view>

      <view v-else-if="section.type === 'quick_grid'" class="deco-grid" :style="{ rowGap: `${numberValue(section.props.row_gap_rpx, 20)}rpx` }">
        <view
          v-for="(item, index) in gridEntries(section)"
          :key="index"
          class="deco-grid-item"
          :style="{ width: `${100 / numberValue(section.props.columns, 4)}%` }"
          @click="openCategory(item)"
        >
          <view
            class="deco-grid-icon-wrap"
            :style="{ width: `${numberValue(section.props.icon_size_rpx, 84)}rpx`, height: `${numberValue(section.props.icon_size_rpx, 84)}rpx` }"
          >
            <image
              v-if="stringValue(item.icon_url)"
              :src="assetUrl(stringValue(item.icon_url))"
              mode="aspectFit"
              class="deco-grid-icon"
              :style="{ borderRadius: stringValue(section.props.icon_shape) === 'circle' ? '50%' : '24rpx' }"
            />
            <view
              v-else
              class="deco-grid-icon deco-grid-mark"
              :style="gridMarkStyle(item)"
            ><text v-if="stringValue(item.mark)">{{ stringValue(item.mark) }}</text><image v-else src="/static/icons/cat-all.svg" mode="aspectFit" style="width:36rpx;height:36rpx;vertical-align:middle;flex:none" /></view>
            <view v-if="stringValue(item.badge_type) === 'dot'" class="deco-grid-badge-dot" />
            <text v-else-if="stringValue(item.badge_type) === 'text'" class="deco-grid-badge-text">{{ stringValue(item.badge_text) || '新' }}</text>
            <image
              v-else-if="stringValue(item.badge_type) === 'image' && stringValue(item.badge_image)"
              :src="assetUrl(stringValue(item.badge_image))"
              mode="aspectFit"
              class="deco-grid-badge-img"
            />
          </view>
          <text
            class="deco-grid-label"
            :style="{ fontSize: `${numberValue(section.props.label_size_rpx, 24)}rpx`, color: stringValue(section.props.label_color) || '#3C4961' }"
          >{{ stringValue(item.label) }}</text>
          <text
            v-if="stringValue(item.note)"
            class="deco-grid-note"
            :style="{ fontSize: `${Math.max(18, numberValue(section.props.label_size_rpx, 24) - 6)}rpx` }"
          >{{ stringValue(item.note) }}</text>
        </view>
      </view>

      <view
        v-else-if="section.type === 'image_banner'"
        class="deco-image-banner"
        :style="{ height: `${numberValue(section.props.height_rpx, 200)}rpx` }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFill" class="deco-image-banner-img" />
        <view v-else class="deco-image-banner-img deco-placeholder">横幅图片</view>
      </view>

      <view
        v-else-if="section.type === 'image_text'"
        class="deco-image-text"
        :class="{ 'is-right': stringValue(section.props.layout) === 'right' }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFill" class="deco-image-text-img" />
        <view v-else class="deco-image-text-img deco-placeholder">图片</view>
        <view class="deco-image-text-main">
          <text class="deco-image-text-title">{{ stringValue(section.props.title) }}</text>
          <text v-if="stringValue(section.props.description)" class="deco-image-text-desc">{{ stringValue(section.props.description) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'category_nav'" class="deco-cats">
        <scroll-view scroll-x class="deco-cats-scroll">
          <view class="deco-cats-inner">
            <view
              v-for="(item, index) in listValue(section.props.items)"
              :key="index"
              class="deco-cat"
              :class="{ 'is-first': index === 0 }"
              @click="openCategory(item)"
            >{{ stringValue(item.label) || '分类' }}</view>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'coupon'" class="deco-coupons">
        <text class="deco-coupons-title">{{ stringValue(section.props.title) || '优惠券' }}</text>
        <scroll-view scroll-x class="deco-coupons-scroll">
          <view class="deco-coupons-inner">
            <template v-if="stringValue(section.props.source) === 'center'">
              <view v-for="coupon in couponItems.slice(0, numberValue(section.props.limit, 3))" :key="coupon.id" class="deco-coupon">
                <text class="deco-coupon-value">{{ couponValueText(coupon) }}</text>
                <text class="deco-coupon-title">{{ coupon.name }}</text>
                <text class="deco-coupon-cond">{{ couponConditionText(coupon) }}</text>
                <text
                  class="deco-coupon-btn"
                  :class="{ 'is-disabled': coupon.claimed || coupon.remaining <= 0 }"
                  @click.stop="claimCouponItem(coupon)"
                >{{ coupon.claimed ? '已领取' : (coupon.remaining <= 0 ? '已抢光' : '立即领取') }}</text>
              </view>
              <view v-if="!couponItems.length" class="deco-coupon">
                <text class="deco-coupon-title">暂无可领取的优惠券</text>
              </view>
            </template>
            <template v-else>
              <view v-for="(item, index) in listValue(section.props.items)" :key="index" class="deco-coupon" @click="navigate(stringValue(item.link_type), item)">
                <text class="deco-coupon-value">{{ stringValue(item.value_text) || '¥10' }}</text>
                <text class="deco-coupon-title">{{ stringValue(item.title) || '优惠券' }}</text>
                <text class="deco-coupon-cond">{{ stringValue(item.condition) }}</text>
                <text class="deco-coupon-btn">{{ stringValue(item.button_text) || '立即领取' }}</text>
              </view>
            </template>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'product_grid'" class="deco-list">
        <view class="deco-list-head">
          <text class="deco-list-title">{{ stringValue(section.props.title) || '精选商品' }}</text>
          <text class="deco-list-more" @click="navigate('products')">查看全部 ›</text>
        </view>
        <view class="deco-products" :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 2)}, minmax(0,1fr))` }">
          <view v-for="product in productsFor(section).slice(0, numberValue(section.props.limit, 6))" :key="product.id" class="deco-product" @click="openProduct(product.id)">
            <image v-if="productCover(product)" :src="productCover(product)" mode="aspectFill" class="deco-product-img" />
            <view v-else class="deco-product-img deco-placeholder"><image src="/static/community-ui/bag.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
            <text class="deco-product-name">{{ product.name }}</text>
            <text v-if="section.props.show_subtitle !== false && product.subtitle" class="deco-product-sub">{{ product.subtitle }}</text>
            <view class="deco-product-meta">
              <text v-if="section.props.show_price !== false" class="deco-product-price">{{ productPriceText(product, stringValue(section.props.price_mode)) }}</text>
              <text v-if="section.props.show_category === true && product.category" class="deco-product-tag">{{ product.category.name }}</text>
            </view>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'campus_stores'" class="deco-list">
        <view class="deco-list-head">
          <view class="deco-list-heading">
            <text class="deco-list-title">{{ stringValue(section.props.title) || '本校商家' }}</text>
            <text v-if="stringValue(section.props.subtitle)" class="deco-list-sub">{{ stringValue(section.props.subtitle) }}</text>
          </view>
          <text class="deco-list-more" @click="openStoreList">{{ stringValue(section.props.more_text) || '查看全部' }} ›</text>
        </view>
        <view
          :class="['deco-stores', { 'is-grid': stringValue(section.props.layout) === 'grid' }]"
          :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 2)}, minmax(0,1fr))` }"
        >
          <view
            v-for="store in campusStores.slice(0, numberValue(section.props.limit, 6))"
            :key="store.id"
            class="deco-store"
            @click="openStore(store.id)"
          >
            <image v-if="store.logo_url" :src="assetUrl(store.logo_url)" mode="aspectFill" class="deco-store-logo" />
            <view v-else class="deco-store-logo deco-placeholder"><image src="/static/icons/module-mall.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
            <view class="deco-store-main">
              <view class="deco-store-row">
                <text class="deco-store-name">{{ store.name }}</text>
                <text v-if="store.is_good_store" class="deco-store-good">好店</text>
                <text v-if="section.props.show_status !== false" :class="['deco-store-status', { 'is-off': !store.is_open_now }]">{{ store.is_open_now ? '营业中' : '休息中' }}</text>
              </view>
              <text v-if="section.props.show_rating !== false" class="deco-store-meta">★ {{ (store.rating_avg || 5).toFixed(1) }} · 月售 {{ store.monthly_sales || 0 }}<text v-if="section.props.show_products !== false"> · {{ store.product_count || 0 }} 件商品</text></text>
              <text v-if="store.announcement" class="deco-store-note">{{ store.announcement }}</text>
            </view>
          </view>
        </view>
        <text v-if="!campusStores.length" class="deco-empty">本校区暂未入驻商家</text>
      </view>

      <view v-else-if="section.type === 'special_products'" class="deco-list">
        <view class="deco-list-head">
          <view class="deco-list-heading">
            <text class="deco-list-title">{{ stringValue(section.props.title) || '今日特价' }}</text>
            <text v-if="stringValue(section.props.subtitle)" class="deco-list-sub">{{ stringValue(section.props.subtitle) }}</text>
          </view>
          <view v-if="showDealCountdown(section)" class="deco-deal-countdown">
            <text class="deco-deal-countdown-label">{{ stringValue(section.props.countdown_text) || '距结束' }}</text>
            <text class="deco-deal-countdown-clock">{{ countdownFor(section) }}</text>
          </view>
          <text v-else class="deco-list-more" @click="navigate(stringValue(section.props.link_type), section.props)">{{ stringValue(section.props.more_text) || '更多' }} ›</text>
        </view>

        <scroll-view v-if="dealLayout(section) === 'carousel'" scroll-x :show-scrollbar="false" class="deco-deals-scroll">
          <view class="deco-deals">
            <view v-for="deal in dealCardsFor(section)" :key="deal.key" class="deco-deal" @click="openDeal(deal)">
              <view class="deco-deal-media">
                <image v-if="deal.cover" :src="assetUrl(deal.cover)" mode="aspectFill" class="deco-deal-img" />
                <view v-else class="deco-deal-img deco-placeholder">特</view>
                <text v-if="deal.tag" class="deco-deal-tag">{{ deal.tag }}</text>
              </view>
              <text class="deco-deal-name">{{ deal.name }}</text>
              <text v-if="deal.storeName" class="deco-deal-store">{{ deal.storeName }}</text>
              <view class="deco-deal-price-row">
                <text class="deco-deal-price"><text class="deco-deal-symbol">¥</text>{{ deal.price }}</text>
                <text v-if="deal.original" class="deco-deal-origin">¥{{ deal.original }}</text>
              </view>
              <text v-if="deal.stockText" class="deco-deal-stock">{{ deal.stockText }}</text>
              <text class="deco-deal-btn">立即抢</text>
            </view>
          </view>
        </scroll-view>

        <view
          v-else
          class="deco-deals-grid"
          :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 2)}, minmax(0,1fr))` }"
        >
          <view v-for="deal in dealCardsFor(section)" :key="deal.key" class="deco-deal" @click="openDeal(deal)">
            <view class="deco-deal-media">
              <image v-if="deal.cover" :src="assetUrl(deal.cover)" mode="aspectFill" class="deco-deal-img" />
              <view v-else class="deco-deal-img deco-placeholder">特</view>
              <text v-if="deal.tag" class="deco-deal-tag">{{ deal.tag }}</text>
            </view>
            <text class="deco-deal-name">{{ deal.name }}</text>
            <text v-if="deal.storeName" class="deco-deal-store">{{ deal.storeName }}</text>
            <view class="deco-deal-price-row">
              <text class="deco-deal-price"><text class="deco-deal-symbol">¥</text>{{ deal.price }}</text>
              <text v-if="deal.original" class="deco-deal-origin">¥{{ deal.original }}</text>
            </view>
            <text v-if="deal.stockText" class="deco-deal-stock">{{ deal.stockText }}</text>
            <text class="deco-deal-btn">立即抢</text>
          </view>
        </view>
        <text v-if="!dealCardsFor(section).length" class="deco-empty">暂无可展示的特价商品</text>
      </view>

      <view v-else-if="section.type === 'post_list'" class="deco-list deco-postlist">
        <view class="deco-list-head">
          <text class="deco-list-title">{{ stringValue(section.props.title) || '社区热帖' }}</text>
          <text class="deco-list-more" @click="navigate('community')">进入社区 ›</text>
        </view>
        <view
          v-for="post in postsFor(section).slice(0, numberValue(section.props.limit, 6))"
          :key="post.id"
          class="deco-post"
          @click="openPost(post.id)"
        >
          <view class="deco-post-head">
            <template v-if="section.props.show_avatar !== false">
              <image v-if="post.author?.avatar_url" class="deco-post-avatar" :src="assetUrl(post.author.avatar_url)" mode="aspectFill" />
              <view v-else class="deco-post-avatar deco-post-avatar-mark">{{ (post.author?.nickname || '同').slice(0, 1) }}</view>
            </template>
            <view class="deco-post-author">
              <view class="deco-post-name-row">
                <text class="deco-post-name">{{ post.author?.nickname || '同学' }}</text>
                <text v-if="section.props.show_pin_badge !== false && post.pin?.status === 'active'" class="deco-post-pin">置顶</text>
                <text v-if="section.props.show_category_badge !== false && post.category_label" class="deco-post-tag">{{ post.category_label }}</text>
              </view>
              <text class="deco-post-time">{{ formatPostTime(post.published_at || post.created_at) }}<text v-if="post.author?.campus_name"> · {{ post.author.campus_name }}</text></text>
            </view>
          </view>
          <text class="deco-post-title">{{ post.title }}</text>
          <text v-if="section.props.show_excerpt === true" class="deco-post-excerpt">{{ postExcerpt(post) }}</text>
          <view v-if="postImages(post).length" class="deco-post-media">
            <image
              v-for="(attachment, imageIndex) in postImages(post).slice(0, 3)"
              :key="attachment.file_id || imageIndex"
              class="deco-post-media-img"
              :src="communityAttachmentUrl(attachment)"
              mode="aspectFill"
            />
          </view>
          <view v-if="section.props.show_stats !== false" class="deco-post-stats">
            <text v-if="section.props.show_like_button !== false" class="deco-post-stat" :class="{ 'is-liked': post.liked_by_me === true, 'is-busy': likingPostId === post.id }" @click.stop="togglePostLike(post)">{{ post.liked_by_me ? '♥' : '♡' }} {{ post.like_count || 0 }}</text>
            <text v-else class="deco-post-stat">♡ {{ post.like_count || 0 }}</text>
            <view class="deco-post-stat"><image src="/static/mine/chat.svg" mode="aspectFit" style="width:24rpx;height:24rpx;vertical-align:middle;flex:none" /> {{ post.comment_count || 0 }}</view>
            <text v-if="section.props.show_comment_button === true" class="deco-post-cta" @click.stop="openPost(post.id)">写评论</text>
            <text v-else class="deco-post-stat deco-post-stat-share">↗</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'task_list'" class="deco-list">
        <view class="deco-list-head">
          <text class="deco-list-title">{{ stringValue(section.props.title) || '推荐任务' }}</text>
          <text class="deco-list-more" @click="navigate('tasks')">去任务大厅 ›</text>
        </view>
        <view
          v-for="task in tasksFor(section).slice(0, numberValue(section.props.limit, 5))"
          :key="`deco-task-${task.id}`"
          class="deco-task-card"
          @click="openTask(task.id)"
        >
          <view class="deco-task-head">
            <image v-if="task.publisher?.avatar_url" class="deco-task-avatar" :src="assetUrl(task.publisher.avatar_url)" mode="aspectFill" />
            <view v-else class="deco-task-avatar deco-task-avatar-fallback">{{ (task.publisher?.display_name || '同').slice(0, 1) }}</view>
            <view class="deco-task-head-main">
              <view class="deco-task-name-row">
                <text class="deco-task-name">{{ task.publisher?.display_name || '同学' }}</text>
                <text v-if="task.publisher?.publisher_badge" class="deco-task-badge">{{ task.publisher.publisher_badge }}</text>
              </view>
              <text class="deco-task-meta">{{ task.published_at ? String(task.published_at).slice(0, 10) : '' }}</text>
            </view>
          </view>
          <text class="deco-task-body">{{ task.description_text || task.description || task.title }}</text>
          <view class="deco-task-tags">
            <text v-if="task.bounty" class="deco-task-tag deco-task-tag-red">悬赏</text>
            <text v-if="task.urgent" class="deco-task-tag deco-task-tag-orange">加急</text>
            <text v-for="tag in (task.tags || []).slice(0, 3)" :key="tag" class="deco-task-tag deco-task-tag-gray">{{ tag }}</text>
          </view>
          <view v-if="task.gallery?.length" class="deco-task-gallery" :class="`g-${Math.min(task.gallery.length, 3)}`">
            <image v-for="(img, gi) in task.gallery.slice(0, 3)" :key="gi" class="deco-task-gallery-img" :src="assetUrl(img)" mode="aspectFill" />
          </view>
          <view class="deco-task-foot">
            <text class="deco-task-pts">{{ taskRewardText(task) }}</text>
            <text v-if="task.location_text" class="deco-task-loc">@ {{ task.location_text }}</text>
            <button class="deco-task-btn" :class="{ 'deco-task-btn--disabled': !task.can_claim }" :disabled="!task.can_claim" @click.stop="openTask(task.id)">{{ task.can_claim ? '去接单' : '暂不可领' }}</button>
          </view>
        </view>
        <view v-if="!tasksFor(section).length" class="deco-task-empty">暂无任务</view>
      </view>

      <view v-else-if="section.type === 'rich_text'" class="deco-rich">
        <rich-text :nodes="stringValue(section.props.html)" />
      </view>

      <view v-else-if="section.type === 'spacer'" :style="{ height: `${numberValue(section.props.height_rpx, 24)}rpx` }" />

      <view v-else-if="section.type === 'page_title'" class="deco-title" :class="{ 'is-center': stringValue(section.props.align) === 'center' }">
        <text class="deco-title-main">{{ stringValue(section.props.title) || '页面标题' }}</text>
        <text v-if="stringValue(section.props.subtitle)" class="deco-title-sub">{{ stringValue(section.props.subtitle) }}</text>
      </view>

      <view v-else-if="section.type === 'list_nav'" class="deco-listnav">
        <view v-for="(item, index) in listValue(section.props.items)" :key="index" class="deco-listnav-item" :class="{ 'is-first': index === 0 }" @click="navigate(stringValue(item.link_type), item)">
          <image v-if="stringValue(item.icon_url)" :src="assetUrl(stringValue(item.icon_url))" mode="aspectFill" class="deco-listnav-icon" />
          <view v-else class="deco-listnav-icon deco-listnav-mark"><image src="/static/icons/cat-all.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
          <view class="deco-listnav-main">
            <text class="deco-listnav-title">{{ stringValue(item.title) || '入口' }}</text>
            <text v-if="stringValue(item.subtitle)" class="deco-listnav-sub">{{ stringValue(item.subtitle) }}</text>
          </view>
          <text class="deco-listnav-arrow">›</text>
        </view>
      </view>

      <view v-else-if="section.type === 'tag_group'" class="deco-tags">
        <text v-if="stringValue(section.props.title)" class="deco-tags-title">{{ stringValue(section.props.title) }}</text>
        <view class="deco-tags-wrap">
          <text v-for="(item, index) in listValue(section.props.items)" :key="index" class="deco-tag" @click="navigate(stringValue(item.link_type), item)">{{ stringValue(item.label) || '标签' }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'image_group'" class="deco-images" :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 2)}, minmax(0,1fr))` }">
        <template v-for="(item, index) in listValue(section.props.items)" :key="index">
          <image
            v-if="stringValue(item.image_url)"
            :src="assetUrl(stringValue(item.image_url))"
            mode="aspectFill"
            class="deco-images-item"
            @click="navigate(stringValue(item.link_type), item)"
          />
          <view v-else class="deco-images-item deco-placeholder" @click="navigate(stringValue(item.link_type), item)">图片</view>
        </template>
      </view>

      <view v-else-if="section.type === 'button_group'" class="deco-buttons">
        <view
          v-for="(item, index) in listValue(section.props.items)"
          :key="index"
          class="deco-btn"
          :class="{ 'is-primary': index === 0 }"
          @click="navigate(stringValue(item.link_type), item)"
        >{{ stringValue(item.label) || '立即查看' }}</view>
      </view>

      <view v-else-if="section.type === 'divider'" class="deco-divider" :style="{ borderTopStyle: stringValue(section.props.line_style) === 'dashed' ? 'dashed' : 'solid', borderTopColor: stringValue(section.props.color) || '#E7EBF2' }" />

      <view v-else-if="section.type === 'activity_group'" class="deco-activities">
        <text class="deco-activities-title">{{ stringValue(section.props.title) || '校园活动' }}</text>
        <scroll-view scroll-x class="deco-activities-scroll">
          <view class="deco-activities-inner">
            <view v-for="(item, index) in listValue(section.props.items)" :key="index" class="deco-activity" @click="navigate(stringValue(item.link_type), item)">
              <image v-if="stringValue(item.image_url)" :src="assetUrl(stringValue(item.image_url))" mode="aspectFill" class="deco-activity-img" />
              <view v-else class="deco-activity-img deco-placeholder">活动</view>
              <text class="deco-activity-title">{{ stringValue(item.title) || '活动' }}</text>
              <text v-if="stringValue(item.subtitle)" class="deco-activity-sub">{{ stringValue(item.subtitle) }}</text>
            </view>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'member_card'" class="deco-member" @click="navigate(stringValue(section.props.link_type), section.props)">
        <view class="deco-member-main">
          <text class="deco-member-title">{{ stringValue(section.props.title) || '会员中心' }}</text>
          <text v-if="stringValue(section.props.description)" class="deco-member-desc">{{ stringValue(section.props.description) }}</text>
        </view>
        <text class="deco-member-btn">{{ stringValue(section.props.button_text) || '去开通' }}</text>
      </view>

      <view v-else-if="section.type === 'cart_entry'" class="deco-cart" @click="openCart">
        <view class="deco-cart-main">
          <text class="deco-cart-title">{{ stringValue(section.props.title) || '购物车' }}</text>
          <text v-if="stringValue(section.props.description)" class="deco-cart-desc">{{ stringValue(section.props.description) }}</text>
        </view>
        <text class="deco-cart-btn">{{ stringValue(section.props.button_text) || '去结算' }}</text>
      </view>

      <view v-else-if="section.type === 'qr_code'" class="deco-qr">
        <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFit" class="deco-qr-img" />
        <view v-else class="deco-qr-img deco-placeholder">二维码</view>
        <view class="deco-qr-main">
          <text class="deco-qr-title">{{ stringValue(section.props.title) || '扫码加入' }}</text>
          <text v-if="stringValue(section.props.description)" class="deco-qr-desc">{{ stringValue(section.props.description) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'location_search'" class="deco-loc">
        <view class="deco-loc-campus" @click="navigate('tasks')">
          <text class="deco-loc-pin">⌖</text>
          <text>{{ stringValue(section.props.campus_text) || '当前校区' }}</text>
        </view>
        <view class="deco-loc-search" @click="navigate(stringValue(section.props.link_type) || 'products', section.props)">
          <text class="deco-search-ico">⌕</text>
          <text class="deco-search-ph">{{ stringValue(section.props.placeholder) || '搜索任务、商品或帖子' }}</text>
        </view>
      </view>

      <view
        v-else-if="section.type === 'order_marquee'"
        class="deco-marquee"
        :style="{ background: stringValue(section.props.bg_color) || '#FFF8E8', opacity: numberValue(section.props.opacity, 100) / 100 }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <text class="deco-marquee-icon">{{ stringValue(section.props.icon_text) || '动' }}</text>
        <view class="deco-marquee-view">
          <view class="deco-marquee-inner" :style="{ animationDuration: `${16 - numberValue(section.props.speed, 3) * 2}s` }">
            <text class="deco-marquee-text" :style="{ color: stringValue(section.props.text_color) || '#8A6A1F' }">{{ marqueeText(section) }}</text>
          </view>
        </view>
      </view>

      <video
        v-else-if="section.type === 'video' && stringValue(section.props.video_url)"
        class="deco-video"
        :src="assetUrl(stringValue(section.props.video_url))"
        :poster="assetUrl(stringValue(section.props.poster_url))"
        :style="videoStyle(section)"
        controls
        object-fit="cover"
      />

      <view v-else-if="section.type === 'tab_nav'" class="deco-tabsnav" :class="{ 'is-sticky': section.props.sticky === true }">
        <view
          v-for="(item, index) in listValue(section.props.items)"
          :key="index"
          class="deco-tabsnav-item"
          :class="{ 'is-first': index === 0 }"
          :style="index === 0
            ? { background: stringValue(section.props.active_color) || '#0BBF63', color: '#fff' }
            : { background: stringValue(section.props.background_color) || '#F2F4F8' }"
          @click="navigate(stringValue(item.link_type), item)"
        >{{ stringValue(item.label) || '选项' }}</view>
      </view>

      <view v-else-if="section.type === 'ad_banner'" class="deco-ad" :style="{ height: `${numberValue(section.props.height_rpx, 160)}rpx` }" @click="navigate(stringValue(section.props.link_type), section.props)">
        <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFill" class="deco-ad-img" />
        <view v-else class="deco-ad-img deco-placeholder">广告位</view>
        <text v-if="section.props.show_badge !== false" class="deco-ad-badge">广告</text>
      </view>

      <view v-else-if="section.type === 'image_showcase'" class="deco-showcase" :class="{ 'is-right': stringValue(section.props.layout) === 'right' }">
        <view
          v-for="(item, index) in listValue(section.props.items).slice(0, 3)"
          :key="index"
          class="deco-showcase-item"
          :class="index === 0 ? 'is-big' : 'is-small'"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <image v-if="stringValue(item.image_url)" :src="assetUrl(stringValue(item.image_url))" mode="aspectFill" class="deco-showcase-img" />
          <view v-else class="deco-showcase-img deco-placeholder">图</view>
          <text v-if="stringValue(item.title)" class="deco-showcase-label">{{ stringValue(item.title) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'notice_bar'" class="deco-notice" :class="'tone-' + (stringValue(section.props.tone) || 'warning')" @click="navigate(stringValue(section.props.link_type), section.props)">
        <text v-if="section.props.show_icon !== false" class="deco-notice-icon">!</text>
        <view class="deco-notice-main">
          <text class="deco-notice-title" :style="{ fontSize: `${numberValue(section.props.title_size_rpx, 26)}rpx` }">{{ stringValue(section.props.title) || '温馨提示' }}</text>
          <text
            v-if="stringValue(section.props.content)"
            class="deco-notice-content"
            :style="{ fontSize: `${numberValue(section.props.content_size_rpx, 22)}rpx` }"
          >{{ stringValue(section.props.content) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'hot_tags'" class="deco-tags">
        <text class="deco-tags-title">{{ stringValue(section.props.title) || '热门标签' }}</text>
        <view class="deco-tags-wrap">
          <view v-for="(item, index) in listValue(section.props.items)" :key="index" class="deco-hot-tag" @click="navigate(stringValue(item.link_type), item)">
            <text>{{ stringValue(item.label) || '标签' }}</text>
            <text v-if="item.hot === true" class="deco-hot-badge">HOT</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'title_bar'" class="deco-titlebar" @click="navigate(stringValue(section.props.link_type), section.props)">
        <view class="deco-titlebar-main">
          <text
            class="deco-titlebar-title"
            :style="{ fontSize: `${numberValue(section.props.title_size_rpx, 32)}rpx`, color: stringValue(section.props.title_color) || '#1F2937' }"
          >{{ stringValue(section.props.title) || '标题' }}</text>
          <text v-if="stringValue(section.props.subtitle)" class="deco-titlebar-sub">{{ stringValue(section.props.subtitle) }}</text>
        </view>
        <text class="deco-titlebar-more" :style="{ color: stringValue(section.props.more_color) || '#0BBF63' }">{{ stringValue(section.props.more_text) || '更多' }} ›</text>
      </view>

      <view v-else-if="section.type === 'tile_ad'" class="deco-tiles" :class="'layout-' + (stringValue(section.props.layout) || 'big-left')" :style="{ gap: `${numberValue(section.props.gap_rpx, 8)}rpx` }">
        <view
          v-for="(item, index) in listValue(section.props.items).slice(0, 3)"
          :key="index"
          class="deco-tile"
          :style="tileStyle(section, index)"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <image v-if="stringValue(item.image_url)" :src="assetUrl(stringValue(item.image_url))" mode="aspectFill" class="deco-tile-img" />
          <view class="deco-tile-mask">
            <text v-if="stringValue(item.tag)" class="deco-tile-tag" :style="{ background: stringValue(section.props.tag_bg) || '#0BBF63', color: stringValue(section.props.tag_color) || '#FFFFFF' }">{{ stringValue(item.tag) }}</text>
            <text class="deco-tile-title" :style="{ fontSize: `${numberValue(section.props.title_size_rpx, 30)}rpx`, color: stringValue(section.props.title_color) || '#FFFFFF' }">{{ stringValue(item.title) }}</text>
            <text v-if="stringValue(item.subtitle)" class="deco-tile-sub" :style="{ fontSize: `${numberValue(section.props.subtitle_size_rpx, 22)}rpx`, color: stringValue(section.props.subtitle_color) || '#F2F4F8' }">{{ stringValue(item.subtitle) }}</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'popup' && popupVisible[section.id]" class="deco-popup-mask" @click="section.props.closable !== false ? closePopup(section) : null">
        <view class="deco-popup" :style="{ width: `${numberValue(section.props.width_rpx, 560)}rpx`, borderRadius: `${numberValue(section.props.radius_rpx, 20)}rpx` }" @click.stop>
          <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFill" class="deco-popup-img" />
          <view class="deco-popup-body">
            <text class="deco-popup-title">{{ stringValue(section.props.title) || '新人礼包' }}</text>
            <text v-if="stringValue(section.props.content)" class="deco-popup-content">{{ stringValue(section.props.content) }}</text>
            <view class="deco-popup-btn" @click="popupAction(section)">{{ stringValue(section.props.button_text) || '立即查看' }}</view>
          </view>
          <text v-if="section.props.closable !== false" class="deco-popup-close" @click="closePopup(section)">×</text>
        </view>
      </view>

      <view
        v-else-if="section.type === 'today_topic'"
        class="deco-topic"
        :style="{ height: `${numberValue(section.props.height_rpx, 360)}rpx`, borderRadius: `${numberValue(section.props.radius_rpx, 24)}rpx` }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <image v-if="topicCover(section)" :src="assetUrl(topicCover(section))" mode="aspectFill" class="deco-topic-img" />
        <view v-else class="deco-topic-img deco-topic-fallback" />
        <view class="deco-topic-mask" :style="{ opacity: numberValue(section.props.overlay_opacity, 45) / 100 }" />
        <view class="deco-topic-top">
          <view class="deco-topic-tag">
            <text class="deco-topic-dot" />
            <text>{{ topicTag(section) }}</text>
          </view>
          <text v-if="topicHot(section)" class="deco-topic-hot">{{ topicHot(section) }}</text>
        </view>
        <view class="deco-topic-bottom">
          <text class="deco-topic-title">{{ topicTitle(section) }}</text>
          <view v-if="section.props.show_avatars !== false" class="deco-topic-people">
            <text v-if="topicSubtitle(section)" class="deco-topic-sub">{{ topicSubtitle(section) }}</text>
            <view class="deco-topic-avatars">
              <template v-if="topicAvatars(section).length">
                <image
                  v-for="(avatar, index) in topicAvatars(section)"
                  :key="index"
                  :src="assetUrl(avatar)"
                  mode="aspectFill"
                  class="deco-topic-avatar"
                  :style="{ zIndex: 10 - index }"
                />
              </template>
              <template v-else>
                <view
                  v-for="n in 3"
                  :key="n"
                  class="deco-topic-avatar deco-topic-avatar-fallback"
                  :style="{ zIndex: 10 - n }"
                >同</view>
              </template>
            </view>
          </view>
        </view>
      </view>

      <view
        v-else-if="section.type === 'category_grid'"
        class="deco-catgrid"
        :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 6)}, minmax(0, 1fr))` }"
      >
        <view
          v-for="(item, index) in listValue(section.props.items)"
          :key="index"
          class="deco-catgrid-item"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <view
            class="deco-catgrid-tile"
            :style="{
              width: `${numberValue(section.props.tile_size_rpx, 96)}rpx`,
              height: `${numberValue(section.props.tile_size_rpx, 96)}rpx`,
              borderRadius: `${numberValue(section.props.radius_rpx, 22)}rpx`,
              background: categoryTileBg(item),
            }"
          >
            <image v-if="stringValue(item.icon_url)" :src="assetUrl(stringValue(item.icon_url))" mode="aspectFit" class="deco-catgrid-img" />
            <text v-else-if="stringValue(item.mark)" class="deco-catgrid-mark">{{ stringValue(item.mark) }}</text>
              <image v-else src="/static/icons/cat-all.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" />
            <text v-if="stringValue(item.count_text)" class="deco-catgrid-count">{{ stringValue(item.count_text) }}</text>
          </view>
          <text class="deco-catgrid-label" :style="{ color: stringValue(section.props.label_color) || '#3C4961' }">{{ stringValue(item.label) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'hot_list'" class="deco-hotlist">
        <view class="deco-hotlist-head" @click="navigate(stringValue(section.props.link_type), section.props)">
          <view class="deco-hotlist-title-wrap">
            <image src="/static/mine/megaphone.svg" mode="aspectFit" style="width:32rpx;height:32rpx;vertical-align:middle;flex:none" />
            <text class="deco-hotlist-title">{{ stringValue(section.props.title) || '校园热榜' }}</text>
          </view>
          <text v-if="stringValue(section.props.more_text)" class="deco-hotlist-more">{{ stringValue(section.props.more_text) }} ›</text>
        </view>
        <view
          v-for="(item, index) in hotEntries(section)"
          :key="index"
          class="deco-hotlist-row"
          :class="{ 'is-first': index === 0 }"
          @click="openHotEntry(item)"
        >
          <text class="deco-hotlist-rank" :style="{ color: hotRankColor(index) }">{{ index + 1 }}</text>
          <text class="deco-hotlist-name">{{ stringValue(item.title) }}</text>
          <text
            v-if="stringValue(item.tag_text) && stringValue(item.tag_tone) !== 'none'"
            class="deco-hotlist-tag"
            :class="'tone-' + (stringValue(item.tag_tone) || 'red')"
          >{{ stringValue(item.tag_text) }}</text>
          <text v-if="section.props.show_heat !== false && stringValue(item.heat_text)" class="deco-hotlist-heat">{{ stringValue(item.heat_text) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'brand_card'" class="deco-brand" @click="navigate(stringValue(section.props.link_type), section.props)">
        <image v-if="stringValue(section.props.logo_url)" :src="assetUrl(stringValue(section.props.logo_url))" mode="aspectFit" class="deco-brand-logo-img" />
        <text v-else class="deco-brand-logo">{{ stringValue(section.props.logo_text) || 'TM' }}</text>
        <view class="deco-brand-main">
          <text class="deco-brand-name">{{ stringValue(section.props.name) || '任务商城' }}</text>
          <text v-if="stringValue(section.props.caption)" class="deco-brand-caption">{{ stringValue(section.props.caption) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'point_card'" class="deco-point" @click="navigate(stringValue(section.props.link_type) || 'assets', section.props)">
        <view class="deco-point-top">
          <view class="deco-point-left">
            <text class="deco-point-label">{{ stringValue(section.props.points_label) || '我的积分' }} ›</text>
            <text class="deco-point-num">
              {{ pointAccount?.available_points?.toLocaleString() || '0' }}
              <text v-if="auth.isAuthenticated" class="deco-point-tip">今日已赚 +{{ pointAccount?.points_earned_today ?? 0 }}</text>
            </text>
          </view>
          <text class="deco-point-btn" :class="{ signed: checkedInToday }" @click.stop="handleCheckIn">
            {{ signing ? '签到中…' : (checkedInToday ? '今日已签' : (stringValue(section.props.sign_button_text) || '每日签到')) }}
          </text>
        </view>
        <view v-if="!isCircleContext && auth.isAuthenticated && checkWeek?.week.length" class="campus-week">
          <view v-for="day in checkWeek.week" :key="day.date">
            <text :class="{today:day.is_today,done:day.checked_in}">{{ day.checked_in ? '✓' : day.date < checkWeek.today ? '–' : checkWeek.rules.daily_reward_points }}</text>
            {{ day.is_today ? '今天' : day.weekday }}
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'recommendation_card'" class="deco-reco" @click="navigate(stringValue(section.props.link_type), section.props)">
        <text v-if="stringValue(section.props.section_title)" class="deco-reco-section-title">{{ stringValue(section.props.section_title) }}</text>
        <text v-if="stringValue(section.props.section_subtitle)" class="deco-reco-section-subtitle">{{ stringValue(section.props.section_subtitle) }}</text>
        <view class="deco-reco-card">
          <image v-if="stringValue(section.props.background_url)" :src="assetUrl(stringValue(section.props.background_url))" mode="aspectFill" class="deco-reco-bg" />
          <image v-if="stringValue(section.props.icon_url)" :src="assetUrl(stringValue(section.props.icon_url))" mode="aspectFit" class="deco-reco-icon-img" />
          <text v-else-if="stringValue(section.props.icon_text)" class="deco-reco-icon">{{ stringValue(section.props.icon_text) }}</text>
          <view class="deco-reco-main">
            <view class="deco-reco-title-row">
              <text class="deco-reco-title">{{ stringValue(section.props.title) }}</text>
              <text v-if="stringValue(section.props.tag)" class="deco-reco-tag">{{ stringValue(section.props.tag) }}</text>
            </view>
            <text class="deco-reco-desc">{{ stringValue(section.props.description) }}</text>
            <view class="deco-reco-meta">
              <text v-if="stringValue(section.props.reward_text)" class="deco-reco-reward">{{ stringValue(section.props.reward_text) }}</text>
              <text v-if="stringValue(section.props.time_text)" class="deco-reco-time">{{ stringValue(section.props.time_text) }}</text>
            </view>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'product_section'" class="deco-section">
        <view class="deco-section-head">
          <text class="deco-section-title">{{ stringValue(section.props.section_title) || '精选兑换' }}</text>
          <text v-if="stringValue(section.props.section_subtitle)" class="deco-section-subtitle">{{ stringValue(section.props.section_subtitle) }}</text>
        </view>
        <view class="deco-section-cards">
          <view
            v-for="(card, index) in (Array.isArray(section.props.cards) ? section.props.cards : [])"
            :key="`ps-${index}`"
            class="deco-section-card"
            :class="`tone-${card.tone || 'blue'}`"
            @click="navigate(stringValue(card.link_type), card)"
          >
            <image v-if="stringValue(card.image_url)" :src="assetUrl(stringValue(card.image_url))" mode="aspectFill" class="deco-section-card-img" />
            <text v-if="stringValue(card.eyebrow)" class="deco-section-card-eyebrow">{{ stringValue(card.eyebrow) }}</text>
            <text class="deco-section-card-title">{{ stringValue(card.title) }}</text>
            <text class="deco-section-card-price">{{ stringValue(card.price_text) }}</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'trust_card'" class="deco-trust" @click="navigate(stringValue(section.props.link_type), section.props)">
        <image v-if="stringValue(section.props.background_url)" :src="assetUrl(stringValue(section.props.background_url))" mode="aspectFill" class="deco-trust-bg" />
        <image v-if="stringValue(section.props.icon_url)" :src="assetUrl(stringValue(section.props.icon_url))" mode="aspectFit" class="deco-trust-icon" />
        <view class="deco-trust-main">
          <text class="deco-trust-title">{{ stringValue(section.props.title) || '每一笔资产都有记录' }}</text>
          <text class="deco-trust-desc">{{ stringValue(section.props.description) }}</text>
        </view>
        <text class="deco-trust-arrow">›</text>
      </view>

      <view
        v-else-if="section.type === 'identity_card'"
        class="deco-identity"
        :style="{
          backgroundImage: stringValue(section.props.background_url) ? `url(${assetUrl(stringValue(section.props.background_url))})` : 'linear-gradient(135deg,#2f67df,#1e4fbf)',
          backgroundSize: 'cover',
          backgroundPosition: 'center',
        }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <view class="deco-identity-main">
          <text class="deco-identity-school">{{ identitySchool(section) || '学校名称' }}</text>
          <view class="deco-identity-meta">
            <text v-if="identityCampus(section)">{{ identityCampus(section) }}</text>
            <text v-if="identityRole(section)" class="deco-identity-role">{{ identityRole(section) }}</text>
          </view>
        </view>
        <text v-if="section.props.show_switch !== false" class="deco-identity-switch">
          {{ stringValue(section.props.caption) || '切换校区' }} ›
        </text>
      </view>

      <view v-else-if="section.type === 'circle_group'" class="deco-circles">
        <view class="deco-circles-head">
          <text class="deco-circles-title">{{ stringValue(section.props.title) || '热门圈子' }}</text>
          <text v-if="stringValue(section.props.more_text)" class="deco-circles-more" @click="navigate(stringValue(section.props.link_type), section.props)">
            {{ stringValue(section.props.more_text) }} ›
          </text>
        </view>
        <scroll-view
          v-if="stringValue(section.props.layout) !== 'grid'"
          scroll-x
          enable-flex
          class="deco-circles-scroll"
          :show-scrollbar="false"
        >
          <view class="deco-circles-track">
            <view
              v-for="(item, index) in circleEntries(section)"
              :key="`circle-${index}`"
              class="deco-circle"
              @click="navigate(stringValue(item.link_type), item)"
            >
              <image v-if="stringValue(item.cover_url)" :src="assetUrl(stringValue(item.cover_url))" mode="aspectFill" class="deco-circle-cover" />
              <view v-else class="deco-circle-cover deco-circle-fallback"><image src="/static/icons/service-circle.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
              <view class="deco-circle-body">
                <text class="deco-circle-name">{{ stringValue(item.name) || '圈子' }}</text>
                <text v-if="section.props.show_members !== false && stringValue(item.members_text)" class="deco-circle-members">{{ stringValue(item.members_text) }}</text>
                <text
                  v-if="section.props.show_join !== false"
                  class="deco-circle-join"
                  :class="{ joined: item.joined === true }"
                >{{ stringValue(item.action_text) || (item.joined === true ? '已加入' : '+ 加入') }}</text>
              </view>
            </view>
          </view>
        </scroll-view>
        <view
          v-else
          class="deco-circles-grid"
          :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 3)}, minmax(0, 1fr))` }"
        >
          <view
            v-for="(item, index) in circleEntries(section)"
            :key="`circle-${index}`"
            class="deco-circle"
            @click="navigate(stringValue(item.link_type), item)"
          >
            <image v-if="stringValue(item.cover_url)" :src="assetUrl(stringValue(item.cover_url))" mode="aspectFill" class="deco-circle-cover" />
            <view v-else class="deco-circle-cover deco-circle-fallback"><image src="/static/icons/service-circle.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" /></view>
            <view class="deco-circle-body">
              <text class="deco-circle-name">{{ stringValue(item.name) || '圈子' }}</text>
              <text v-if="section.props.show_members !== false && stringValue(item.members_text)" class="deco-circle-members">{{ stringValue(item.members_text) }}</text>
              <text
                v-if="section.props.show_join !== false"
                class="deco-circle-join"
                :class="{ joined: item.joined === true }"
              >{{ item.joined === true ? '已加入' : '+ 加入' }}</text>
            </view>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'teamup_group'" class="deco-teamup">
        <view class="deco-teamup-head">
          <view class="deco-teamup-head-main">
            <text class="deco-teamup-title">{{ stringValue(section.props.title) || '找搭子' }}</text>
            <text v-if="stringValue(section.props.subtitle)" class="deco-teamup-subtitle">{{ stringValue(section.props.subtitle) }}</text>
          </view>
          <text v-if="stringValue(section.props.more_text)" class="deco-teamup-more">{{ stringValue(section.props.more_text) }} ›</text>
        </view>
        <scroll-view scroll-x enable-flex class="deco-teamup-scroll" :show-scrollbar="false">
          <view class="deco-teamup-track">
            <view
              v-for="(item, index) in teamupEntries(section)"
              :key="`teamup-${index}`"
              class="deco-teamup-card"
              @click="navigate(stringValue(item.link_type), item)"
            >
              <image v-if="stringValue(item.cover_url)" :src="assetUrl(stringValue(item.cover_url))" mode="aspectFill" class="deco-teamup-cover" />
              <view v-else class="deco-teamup-cover deco-teamup-cover-fallback">{{ stringValue(item.tag_text) || '搭' }}</view>
              <view class="deco-teamup-body">
                <text class="deco-teamup-name">{{ stringValue(item.title) || '招募标题' }}</text>
                <view class="deco-teamup-tags">
                  <text v-if="stringValue(item.tag_text)" class="deco-teamup-tag">{{ stringValue(item.tag_text) }}</text>
                  <text class="deco-teamup-count">{{ numberValue(item.joined, 0) }}/{{ numberValue(item.quota, 0) || '-' }}</text>
                </view>
                <view class="deco-teamup-bar">
                  <view class="deco-teamup-bar-inner" :style="{ width: `${teamupPercent(item)}%` }" />
                </view>
                <text v-if="stringValue(item.deadline_text)" class="deco-teamup-deadline">{{ stringValue(item.deadline_text) }}</text>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'provider_group'" class="deco-providers">
        <text class="deco-providers-title">{{ stringValue(section.props.title) || '附近的服务者' }}</text>
        <text v-if="stringValue(section.props.subtitle)" class="deco-providers-subtitle">{{ stringValue(section.props.subtitle) }}</text>
        <view
          v-for="(item, index) in providerEntries(section)"
          :key="`provider-${index}`"
          class="deco-provider"
          :class="{ 'is-first': index === 0 }"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <image v-if="stringValue(item.avatar_url)" :src="assetUrl(stringValue(item.avatar_url))" mode="aspectFill" class="deco-provider-avatar" />
          <view v-else class="deco-provider-avatar deco-provider-avatar-fallback">{{ stringValue(item.name).slice(0, 1) || '人' }}</view>
          <view class="deco-provider-main">
            <view class="deco-provider-row">
              <text class="deco-provider-name">{{ stringValue(item.name) || '服务者' }}</text>
              <text v-if="stringValue(item.price_text)" class="deco-provider-price">{{ stringValue(item.price_text) }}</text>
            </view>
            <text v-if="stringValue(item.meta_text)" class="deco-provider-meta">{{ stringValue(item.meta_text) }}</text>
            <view v-if="section.props.show_credit !== false && badgeValue(item.badges).length" class="deco-provider-badges">
              <text v-for="(badge, badgeIndex) in badgeValue(item.badges)" :key="badgeIndex" class="deco-provider-badge">{{ badge }}</text>
            </view>
          </view>
          <text class="deco-provider-cta">去联系</text>
        </view>
      </view>

      <view v-else-if="section.type === 'service_grid'" class="deco-service">
        <text v-if="stringValue(section.props.title)" class="deco-service-title">{{ stringValue(section.props.title) }}</text>
        <view
          class="deco-service-grid"
          :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 4)}, minmax(0, 1fr))` }"
        >
          <view
            v-for="(item, index) in listValue(section.props.items)"
            :key="`service-${index}`"
            class="deco-service-item"
            @click="navigate(stringValue(item.link_type), item)"
          >
            <view
              class="deco-service-icon"
              :class="'tone-' + (stringValue(item.tone) || 'green')"
              :style="{ width: `${numberValue(section.props.icon_size_rpx, 84)}rpx`, height: `${numberValue(section.props.icon_size_rpx, 84)}rpx` }"
            >
              <image v-if="stringValue(item.icon_url)" :src="assetUrl(stringValue(item.icon_url))" mode="aspectFit" class="deco-service-icon-img" />
              <text v-else-if="stringValue(item.mark)" class="deco-service-mark">{{ stringValue(item.mark) }}</text>
              <image v-else src="/static/icons/cat-all.svg" mode="aspectFit" style="width:42rpx;height:42rpx;vertical-align:middle;flex:none" />
            </view>
            <text class="deco-service-label">{{ stringValue(item.label) || '服务' }}</text>
            <text v-if="stringValue(item.note)" class="deco-service-note">{{ stringValue(item.note) }}</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'channel_filter'" class="deco-channels" @click="navigate(stringValue(section.props.link_type), section.props)">
        <scroll-view scroll-x enable-flex class="deco-channels-primary" :show-scrollbar="false">
          <view class="deco-channels-primary-track">
            <view
              v-for="(label, index) in textList(section.props.primary_text)"
              :key="`channel-${index}`"
              class="deco-channel"
              :class="{ active: index === numberValue(section.props.primary_active, 0) }"
            >
              <text>{{ label }}</text>
              <view v-if="index === numberValue(section.props.primary_active, 0)" class="deco-channel-line" />
            </view>
          </view>
        </scroll-view>
        <scroll-view scroll-x enable-flex class="deco-channels-secondary" :show-scrollbar="false">
          <view class="deco-channels-secondary-track">
            <text
              v-for="(label, index) in textList(section.props.secondary_text)"
              :key="`chip-${index}`"
              class="deco-chip"
              :class="{ active: index === numberValue(section.props.secondary_active, 0) }"
            >{{ label }}</text>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'creator_group'" class="deco-creators">
        <view class="deco-creators-head">
          <view class="deco-creators-head-main">
            <text class="deco-creators-title">{{ stringValue(section.props.title) || '活跃创作者' }}</text>
            <text v-if="stringValue(section.props.subtitle)" class="deco-creators-subtitle">{{ stringValue(section.props.subtitle) }}</text>
          </view>
          <text v-if="stringValue(section.props.more_text)" class="deco-creators-more">{{ stringValue(section.props.more_text) }} ›</text>
        </view>
        <scroll-view scroll-x enable-flex class="deco-creators-scroll" :show-scrollbar="false">
          <view class="deco-creators-track">
            <view
              v-for="(item, index) in creatorEntries(section)"
              :key="`creator-${index}`"
              class="deco-creator"
              @click="navigate(stringValue(item.link_type), item)"
            >
              <image v-if="stringValue(item.avatar_url)" :src="assetUrl(stringValue(item.avatar_url))" mode="aspectFill" class="deco-creator-avatar" />
              <view v-else class="deco-creator-avatar deco-creator-avatar-fallback">{{ stringValue(item.name).slice(0, 1) || '人' }}</view>
              <text class="deco-creator-name">{{ stringValue(item.name) || '创作者' }}</text>
              <text v-if="stringValue(item.meta_text)" class="deco-creator-meta">{{ stringValue(item.meta_text) }}</text>
              <text v-if="stringValue(item.followers_text)" class="deco-creator-followers">{{ stringValue(item.followers_text) }}</text>
              <text class="deco-creator-follow" :class="{ followed: creatorFollowed(item) }" @click.stop="toggleCreatorFollow(item)">{{ creatorFollowed(item) ? '已关注' : '+ 关注' }}</text>
            </view>
          </view>
        </scroll-view>
      </view>

      <view v-else-if="section.type === 'certification_list'" class="deco-certs">
        <text v-if="stringValue(section.props.title)" class="deco-certs-title">{{ stringValue(section.props.title) }}</text>
        <view
          v-for="(item, index) in listValue(section.props.items)"
          :key="`cert-${index}`"
          class="deco-cert"
          :class="{ 'is-first': index === 0 }"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <view class="deco-cert-icon" :class="'tone-' + (stringValue(item.tone) || 'blue')">
            <text v-if="stringValue(item.icon_text)">{{ stringValue(item.icon_text) }}</text><image v-else src="/static/icons/service-verify.svg" mode="aspectFit" style="width:36rpx;height:36rpx;vertical-align:middle;flex:none" />
          </view>
          <view class="deco-cert-main">
            <text class="deco-cert-label">{{ stringValue(item.label) }}</text>
            <text v-if="stringValue(item.desc)" class="deco-cert-desc">{{ stringValue(item.desc) }}</text>
          </view>
          <text class="deco-cert-status" :class="{ actionable: !!stringValue(item.status_text) }">{{ stringValue(item.status_text) || '›' }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'publish_entry_group'" class="deco-publish">
        <text class="deco-publish-title">{{ stringValue(section.props.title) || '发布' }}</text>
        <text v-if="stringValue(section.props.subtitle)" class="deco-publish-subtitle">{{ stringValue(section.props.subtitle) }}</text>
        <view
          class="deco-publish-grid"
          :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 2)}, minmax(0, 1fr))` }"
        >
          <view
            v-for="(item, index) in listValue(section.props.items)"
            :key="`publish-${index}`"
            class="deco-publish-card"
            :class="'tone-' + (stringValue(item.tone) || 'blue')"
            @click="navigate(stringValue(item.link_type), item)"
          >
            <view class="deco-publish-icon"><text v-if="stringValue(item.icon_text)">{{ stringValue(item.icon_text) }}</text><image v-else src="/static/icons/module-task-publish.svg" mode="aspectFit" style="width:36rpx;height:36rpx;vertical-align:middle;flex:none" /></view>
            <view class="deco-publish-main">
              <text class="deco-publish-label">{{ stringValue(item.label) }}</text>
              <text v-if="stringValue(item.desc)" class="deco-publish-desc">{{ stringValue(item.desc) }}</text>
              <text v-if="stringValue(item.badge)" class="deco-publish-badge">{{ stringValue(item.badge) }}</text>
            </view>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'price_card_group'" class="deco-prices">
        <view class="deco-prices-head">
          <view class="deco-prices-head-main">
            <text class="deco-prices-title">{{ stringValue(section.props.title) || '服务价格' }}</text>
            <text v-if="stringValue(section.props.subtitle)" class="deco-prices-subtitle">{{ stringValue(section.props.subtitle) }}</text>
          </view>
          <text v-if="stringValue(section.props.more_text)" class="deco-prices-more">{{ stringValue(section.props.more_text) }} ›</text>
        </view>
        <scroll-view scroll-x enable-flex class="deco-prices-scroll" :show-scrollbar="false">
          <view class="deco-prices-track">
            <view
              v-for="(item, index) in listValue(section.props.items)"
              :key="`price-${index}`"
              class="deco-price-card"
              @click="navigate(stringValue(item.link_type), item)"
            >
              <image v-if="stringValue(item.cover_url)" :src="assetUrl(stringValue(item.cover_url))" mode="aspectFill" class="deco-price-cover" />
              <view class="deco-price-head">
                <text class="deco-price-name">{{ stringValue(item.name) }}</text>
                <text v-if="stringValue(item.tag_text)" class="deco-price-tag">{{ stringValue(item.tag_text) }}</text>
              </view>
              <view class="deco-price-value">
                <text class="deco-price-amount">{{ stringValue(item.price_text) }}</text>
                <text class="deco-price-unit">{{ stringValue(item.unit_text) }}</text>
              </view>
              <text v-if="stringValue(item.desc)" class="deco-price-desc">{{ stringValue(item.desc) }}</text>
              <text class="deco-price-cta">立即购买</text>
            </view>
          </view>
        </scroll-view>
      </view>

      <view
        v-else-if="section.type === 'stat_grid'"
        class="deco-stats"
        :style="{ gridTemplateColumns: `repeat(${numberValue(section.props.columns, 3)}, minmax(0, 1fr))` }"
      >
        <view
          v-for="(item, index) in listValue(section.props.items)"
          :key="`stat-${index}`"
          class="deco-stat"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <view class="deco-stat-value">
            <text class="deco-stat-number">{{ stringValue(item.value) || '0' }}</text>
            <text v-if="stringValue(item.unit)" class="deco-stat-unit">{{ stringValue(item.unit) }}</text>
          </view>
          <text class="deco-stat-label">{{ stringValue(item.label) }}</text>
        </view>
      </view>

      <view v-else-if="section.type === 'join_progress'" class="deco-joins">
        <text v-if="stringValue(section.props.title)" class="deco-joins-title">{{ stringValue(section.props.title) }}</text>
        <view
          v-for="(item, index) in joinProgressEntries(section)"
          :key="`join-${index}`"
          class="deco-join"
          :class="{ 'is-first': index === 0 }"
          @click="navigate(stringValue(item.link_type), item)"
        >
          <view class="deco-join-head">
            <text class="deco-join-label">{{ stringValue(item.label) }}</text>
            <text class="deco-join-count">{{ numberValue(item.joined, 0) }}/{{ numberValue(item.quota, 0) || '-' }}</text>
          </view>
          <view class="deco-join-bar">
            <view class="deco-join-bar-inner" :style="{ width: `${teamupPercent(item)}%` }" />
          </view>
          <view class="deco-join-foot">
            <text v-if="stringValue(item.deadline_text)" class="deco-join-deadline">{{ stringValue(item.deadline_text) }}</text>
            <text v-if="numberValue(item.quota, 0) > 0" class="deco-join-remain">还差 {{ joinRemaining(item) }} 人</text>
            <text
              v-if="stringValue(item.activity_id)"
              class="deco-join-action"
              :class="{ joined: item.joined_by_me === true, disabled: item.can_join === false && item.joined_by_me !== true && item.is_creator !== true }"
              @click.stop="toggleActivityJoin(item)"
            >{{ joinActionLabel(item) }}</text>
          </view>
        </view>
      </view>

      <view v-else-if="section.type === 'badge_group'" class="deco-badges">
        <text v-if="stringValue(section.props.title)" class="deco-badges-title">{{ stringValue(section.props.title) }}</text>
        <view class="deco-badges-list">
          <text
            v-for="(item, index) in badgeEntries(section)"
            :key="`badge-${index}`"
            class="deco-badge-item"
            :class="'tone-' + (stringValue(item.tone) || 'green')"
          >{{ stringValue(item.text) }}</text>
        </view>
      </view>

      <view
        v-else-if="section.type === 'invite_banner'"
        class="deco-invite"
        :style="{
          backgroundImage: stringValue(section.props.background_url) ? `url(${assetUrl(stringValue(section.props.background_url))})` : 'linear-gradient(120deg,#2f67df,#7a5cff)',
          backgroundSize: 'cover',
          backgroundPosition: 'center',
        }"
        @click="navigate(stringValue(section.props.link_type), section.props)"
      >
        <view class="deco-invite-main">
          <text class="deco-invite-title">{{ stringValue(section.props.title) || '邀请好友' }}</text>
          <text v-if="stringValue(section.props.subtitle)" class="deco-invite-subtitle">{{ stringValue(section.props.subtitle) }}</text>
          <text v-if="inviteRewardText(section)" class="deco-invite-reward">{{ inviteRewardText(section) }}</text>
        </view>
        <text class="deco-invite-btn">{{ stringValue(section.props.button_text) || '立即邀请' }}</text>
      </view>

      <view v-else-if="section.type === 'floating_box'" class="deco-float" :style="{ bottom: `${numberValue(section.props.bottom_rpx, 180)}rpx` }" @click="navigate(stringValue(section.props.link_type), section.props)">
        <image v-if="stringValue(section.props.image_url)" :src="assetUrl(stringValue(section.props.image_url))" mode="aspectFill" class="deco-float-img" />
        <text v-else>{{ stringValue(section.props.icon_text) || '客' }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { resolveApiAssetUrl } from '@/api/http'
import { listProductCategories, listProducts, type MallProduct, type ProductCategory } from '@/api/products'
import { listSpecialProducts, listStores, type StoreSpecialProduct, type StoreSummary } from '@/api/stores'
import { communityAttachmentUrl, followCommunityUser, getCurrentCommunityTopic, joinCommunityActivity, leaveCommunityActivity, likeCommunityPost, listCommunityActivities, listCommunityActivityCategories, listCommunityPosts, unfollowCommunityUser, unlikeCommunityPost, type CommunityActivity, type CommunityActivityCategory, type CommunityCategory, type CommunityPost, type CommunityTopic } from '@/api/community'
import { listCommunityProviders, type CommunityProvider } from '@/api/express-pickup'
import { listCirclePosts, listCircleTasks, type CirclePostItem } from '@/api/circles'
import { listHallTasks, type HallTask } from '@/api/tasks'
import { claimCoupon, listCouponCenter, getPointAccount, type CouponCenterItem } from '@/api/assets'
import CampusReward from '@/components/CampusReward.vue'
import { getDailyCheckIn, submitDailyCheckIn, type DailyCheckInStatus } from '@/api/growth'
import { getDistributionProfile, getDistributionTeam } from '@/api/distribution'
import { loadIdentityVerification } from '@/api/identity'
import { listNotifications, type AppNotification } from '@/api/notifications'
import { loadHomeContent, type HomeCarouselItem } from '@/api/home'
import type { DecorationPageConfig, DecorationSection } from '@/api/decoration'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { navigateToLogin } from '@/utils/authRedirect'
import { openDecorationPublishPage } from '@/utils/decorationLink'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'

const props = defineProps<{ page: DecorationPageConfig; linkOverrides?: Record<string, string>; context?: 'campus' | 'circle' }>()
const emit = defineEmits<{ (event: 'navigate', link: string): void; (event: 'search'): void }>()

const auth = useAuthStore()
const circleStore = useCircleStore()
// 圈子壳里的装修页面：动态/任务组件自动读取当前圈子数据，避免串到校区内容
const isCircleContext = computed(() => props.context === 'circle')
const pointAccount = ref<{ available_points: number; points_earned_today: number } | null>(null)
const checkedInToday = ref(false)
const rewardStatus = ref<DailyCheckInStatus | null>(null)
const checkWeek = ref<DailyCheckInStatus | null>(null)
const signing = ref(false)
const followingUserId = ref('')
const followOverrides = ref<Record<string, boolean>>({})
const inviteStats = ref<{ invited: number; commission: number } | null>(null)
const needsPointCard = computed(() => visibleSections.value.some((section) => section.type === 'point_card'))
async function loadPointAccount() {
  if (!auth.accessToken) return
  try {
    const [account, checkIn] = await Promise.allSettled([getPointAccount(auth.accessToken), getDailyCheckIn(auth.accessToken)])
    if (account.status === 'fulfilled') {
      pointAccount.value = {
        available_points: account.value.available_points,
        points_earned_today: account.value.points_earned_today ?? 0,
      }
    }
    if (checkIn.status === 'fulfilled') {
      checkWeek.value = checkIn.value
      checkedInToday.value = checkIn.value.checked_in_today ?? false
    }
  } catch { /* 未登录或接口异常时保持 0 */ }
}
const productsByCategory = ref<Record<string, MallProduct[]>>({})
const postsByCategory = ref<Record<string, CommunityPost[]>>({})
const tasksByCategory = ref<Record<string, HallTask[]>>({})
const currentTopic = ref<CommunityTopic | null>(null)
const hotPosts = ref<CommunityPost[]>([])
const activitiesByCategory = ref<Record<string, CommunityActivity[]>>({})
const activityCategoriesList = ref<CommunityActivityCategory[]>([])
const communityProviders = ref<CommunityProvider[]>([])
const creatorAuthors = ref<Record<string, unknown>[]>([])
const badgeItems = ref<Array<{ text: string; tone: string }> | null>(null)
const likingPostId = ref('')
const joiningActivityId = ref('')
const couponItems = ref<CouponCenterItem[]>([])
const productCategoriesList = ref<ProductCategory[]>([])
const platformSlides = ref<HomeCarouselItem[]>([])
const systemNotices = ref<AppNotification[]>([])
const popupVisible = ref<Record<string, boolean>>({})
const bannerIndex = ref<Record<string, number>>({})
function bannerCurrent(id: string): number {
  return bannerIndex.value[id] ?? 0
}
function onBannerChange(id: string, event: { detail?: { current?: number } }) {
  bannerIndex.value = { ...bannerIndex.value, [id]: Number(event.detail?.current || 0) }
}
const claimingCouponId = ref<string | null>(null)
const loadingProducts = new Set<string>()
const loadingPosts = new Set<string>()
const loadingTasks = new Set<string>()
const loadingActivities = new Set<string>()

const visibleSections = computed(() => props.page.sections.filter((section) => isDecorationSectionVisible(section)))

const pageStyle = computed(() => {
  const style: Record<string, string> = {}
  if (props.page.background_color) style.backgroundColor = props.page.background_color
  if (props.page.background_url) {
    style.backgroundImage = `url(${resolveApiAssetUrl(props.page.background_url)})`
    style.backgroundSize = 'cover'
    style.backgroundPosition = 'center'
  }
  if (props.page.background_color || props.page.background_url) {
    style.borderRadius = '24rpx'
    style.padding = '16rpx'
  }
  return style
})

function sectionStyle(section: DecorationSection): Record<string, string> {
  const style = section.style
  if (!style) return {}
  const result: Record<string, string> = {}
  const rpx = (value: number) => `${value}rpx`
  if (style.margin.top) result.marginTop = rpx(style.margin.top)
  if (style.margin.right) result.marginRight = rpx(style.margin.right)
  if (style.margin.bottom) result.marginBottom = rpx(style.margin.bottom)
  if (style.margin.left) result.marginLeft = rpx(style.margin.left)
  if (style.padding.top) result.paddingTop = rpx(style.padding.top)
  if (style.padding.right) result.paddingRight = rpx(style.padding.right)
  if (style.padding.bottom) result.paddingBottom = rpx(style.padding.bottom)
  if (style.padding.left) result.paddingLeft = rpx(style.padding.left)
  if (style.corner_radius && style.radius_corners) {
    result.borderTopLeftRadius = rpx(style.radius_corners.top_left)
    result.borderTopRightRadius = rpx(style.radius_corners.top_right)
    result.borderBottomLeftRadius = rpx(style.radius_corners.bottom_left)
    result.borderBottomRightRadius = rpx(style.radius_corners.bottom_right)
  } else if (style.radius) {
    result.borderRadius = rpx(style.radius)
  }
  if (typeof style.opacity === 'number' && style.opacity < 100) result.opacity = `${Math.max(20, style.opacity) / 100}`
  if (style.border) {
    result.border = `1rpx solid ${style.border_color || '#E7EBF2'}`
  }
  if (style.shadow) result.boxShadow = '0 12rpx 32rpx rgba(15,25,20,.10)'
  if (style.background_type === 'color' && style.background_color) result.backgroundColor = style.background_color
  if (style.background_type === 'image' && style.background_image) {
    result.backgroundImage = `url(${resolveApiAssetUrl(style.background_image)})`
    result.backgroundSize = 'cover'
    result.backgroundPosition = 'center'
  }
  if (style.background_type === 'gradient' && style.background_gradient) result.backgroundImage = style.background_gradient
  return result
}

function videoStyle(section: DecorationSection): Record<string, string> {
  const ratio = stringValue(section.props.ratio)
  if (ratio === '16:9') return { width: '100%', height: '388rpx' }
  if (ratio === '4:3') return { width: '100%', height: '517rpx' }
  if (ratio === '1:1') return { width: '100%', height: '690rpx' }
  return { height: `${numberValue(section.props.height_rpx, 220)}rpx` }
}

function postExcerpt(post: CommunityPost): string {
  const source = post.latest_version?.content || post.content || ''
  return source.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 60)
}

function postImages(post: CommunityPost) {
  return (post.attachments || []).filter((item) => item.type === 'image')
}

function formatPostTime(value?: string | null): string {
  if (!value) return ''
  const timestamp = Date.parse(value)
  if (Number.isNaN(timestamp)) return ''
  const minutes = Math.floor((Date.now() - timestamp) / 60000)
  if (minutes < 1) return '刚刚'
  if (minutes < 60) return `${minutes} 分钟前`
  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours} 小时前`
  const days = Math.floor(hours / 24)
  if (days < 7) return `${days} 天前`
  return value.slice(0, 10)
}

function escapeHtml(value: string): string {
  return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

function bannerItems(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'platform' && platformSlides.value.length) {
    const limit = numberValue(section.props.limit, 5)
    return platformSlides.value.slice(0, limit).map((slide) => ({
      image_url: slide.image_url,
      title: slide.kicker || slide.title,
      subtitle: slide.description,
      button_text: slide.button_text,
      link_type: slide.link_type,
    }))
  }
  return listValue(section.props.items)
}

function announcementNodes(section: DecorationSection): string {
  if (stringValue(section.props.data_source) === 'system' && systemNotices.value.length) {
    const limit = Math.min(numberValue(section.props.limit, 3), systemNotices.value.length)
    return escapeHtml(systemNotices.value.slice(0, limit).map((notice) => `${notice.title}：${notice.body}`).join('　·　'))
  }
  return stringValue(section.props.content)
}

function gridEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'product_category' && productCategoriesList.value.length) {
    const limit = numberValue(section.props.limit, 8)
    return productCategoriesList.value.slice(0, limit).map((category) => ({
      label: category.name,
      mark: '',
      icon_url: '',
      enabled: true,
      category_id: category.id,
      link_type: 'products',
      badge_type: 'none',
    }))
  }
  return listValue(section.props.items).filter((entry) => entry.enabled !== false)
}

function heroServiceItems(section: DecorationSection): Record<string, unknown>[] {
  return listValue(section.props.items).filter((item) => item.enabled !== false)
}

const GRID_TONE_MAP: Record<string, { bg: string; color: string }> = {
  green: { bg: '#E7F9EF', color: '#0BBF63' },
  blue: { bg: '#EAF2FF', color: '#3B82F6' },
  orange: { bg: '#FFF2E5', color: '#F2620A' },
  violet: { bg: '#F1EAFF', color: '#8B5CF6' },
  pink: { bg: '#FFEAF1', color: '#F43F7F' },
  cyan: { bg: '#E3F7F5', color: '#12A59B' },
  yellow: { bg: '#FFF6DC', color: '#D99400' },
  gray: { bg: '#F0F2F5', color: '#8A919C' },
  warm: { bg: '#FFF6DE', color: '#D99400' },
}
function gridMarkStyle(item: Record<string, unknown>): Record<string, string> {
  const tone = stringValue(item.tone) || 'green'
  const style = GRID_TONE_MAP[tone] || GRID_TONE_MAP.green
  return { background: style.bg, color: style.color }
}

function tileStyle(section: DecorationSection, index: number): Record<string, string> {
  const layout = stringValue(section.props.layout) || 'big-left'
  const radius = `${numberValue(section.props.radius_rpx, 12)}rpx`
  if (layout === 'three') return { borderRadius: radius, height: '200rpx' }
  if (index === 0) return { borderRadius: radius, gridRow: '1 / span 2', gridColumn: layout === 'big-right' ? '2' : '1' }
  return { borderRadius: radius, gridColumn: layout === 'big-right' ? '1' : '2', height: '160rpx' }
}

const needsProductCategories = computed(() => visibleSections.value.some((section) => section.type === 'quick_grid' && stringValue(section.props.data_source) === 'product_category'))
const needsSystemNotices = computed(() => visibleSections.value.some((section) => section.type === 'announcement' && stringValue(section.props.data_source) === 'system'))
const needsPlatformSlides = computed(() => visibleSections.value.some((section) => section.type === 'banner' && stringValue(section.props.data_source) === 'platform'))
const needsCurrentTopic = computed(() => visibleSections.value.some((section) => section.type === 'today_topic' && stringValue(section.props.data_source) !== 'manual'))
const needsHotPosts = computed(() => visibleSections.value.some((section) => section.type === 'hot_list' && stringValue(section.props.data_source) === 'posts'))
const activityCategoriesNeeded = computed(() => Array.from(new Set(visibleSections.value
  .filter((section) => (section.type === 'teamup_group' || section.type === 'join_progress') && stringValue(section.props.data_source) === 'activities')
  .map((section) => stringValue(section.props.category)))))
const needsActivityCategories = computed(() => visibleSections.value.some((section) => section.type === 'circle_group' && stringValue(section.props.data_source) === 'activity_categories'))
const needsProviders = computed(() => visibleSections.value.some((section) => section.type === 'provider_group' && stringValue(section.props.data_source) === 'providers'))
const needsCreatorAuthors = computed(() => visibleSections.value.some((section) => section.type === 'creator_group' && stringValue(section.props.data_source) === 'post_authors'))
const needsBadgeIdentity = computed(() => visibleSections.value.some((section) => section.type === 'badge_group' && stringValue(section.props.data_source) === 'identity'))

async function loadPlatformSlides() {
  if (platformSlides.value.length) return
  try {
    const content = await loadHomeContent()
    platformSlides.value = content.carousel.items
  } catch {
    platformSlides.value = []
  }
}

async function loadProductCategories() {
  if (productCategoriesList.value.length) return
  try {
    const result = await listProductCategories()
    productCategoriesList.value = result.items
  } catch {
    productCategoriesList.value = []
  }
}

async function loadCurrentTopic() {
  if (currentTopic.value) return
  try {
    const result = await getCurrentCommunityTopic()
    currentTopic.value = result.topic
  } catch {
    currentTopic.value = null
  }
}

async function loadHotPosts() {
  if (hotPosts.value.length) return
  try {
    if (isCircleContext.value) {
      const circle = circleStore.circle
      hotPosts.value = circle
        ? (await listCirclePosts(circle.id, { page_size: 10 }, auth.accessToken || null)).items.map(toDecorationPost)
        : []
      return
    }
    const result = await listCommunityPosts(1, 10)
    hotPosts.value = result.items
  } catch {
    hotPosts.value = []
  }
}

async function loadActivitiesFor(category: string) {
  if (category in activitiesByCategory.value || loadingActivities.has(category)) return
  loadingActivities.add(category)
  try {
    const result = await listCommunityActivities(
      { category: category || undefined, page_size: 50 },
      auth.accessToken || undefined,
    )
    activitiesByCategory.value = { ...activitiesByCategory.value, [category]: result.items }
  } catch {
    loadingActivities.delete(category)
  }
}

async function loadActivityCategories() {
  if (activityCategoriesList.value.length) return
  try {
    const result = await listCommunityActivityCategories()
    activityCategoriesList.value = result.items
  } catch {
    activityCategoriesList.value = []
  }
}

async function loadCommunityProviders() {
  if (communityProviders.value.length) return
  try {
    const result = await listCommunityProviders(12)
    communityProviders.value = result.items
  } catch {
    communityProviders.value = []
  }
}

async function loadCreatorAuthors() {
  if (creatorAuthors.value.length) return
  try {
    const result = await listCommunityPosts(1, 20, undefined, auth.accessToken || undefined)
    const authors = new Map<string, Record<string, unknown>>()
    result.items.forEach((post) => {
      const author = post.author
      if (!author?.id || authors.has(author.id)) return
      authors.set(author.id, {
        user_id: author.id,
        name: author.nickname,
        avatar_url: author.avatar_url || '',
        meta_text: author.campus_name || '校园用户',
        followers_text: '',
        followed: author.is_followed,
        link_type: 'user',
      })
    })
    creatorAuthors.value = Array.from(authors.values())
  } catch {
    creatorAuthors.value = []
  }
}

async function loadBadgeIdentity() {
  if (!auth.accessToken) {
    badgeItems.value = null
    return
  }
  const [identity, profile] = await Promise.allSettled([
    loadIdentityVerification(auth.accessToken),
    getDistributionProfile(auth.accessToken),
  ])
  const items: Array<{ text: string; tone: string }> = []
  if (identity.status === 'fulfilled') {
    if (identity.value.status === 'verified') items.push({ text: '实名认证', tone: 'green' })
    else if (identity.value.status === 'pending') items.push({ text: '实名审核中', tone: 'orange' })
  }
  if (profile.status === 'fulfilled' && profile.value.distributor) {
    const levelName = profile.value.level.levels.find((level) => level.code === profile.value.level.level_code)?.name
    items.push({ text: levelName ? `分销员 · ${levelName}` : '分销员', tone: 'violet' })
  }
  badgeItems.value = items
}

function badgeEntries(section: DecorationSection): Array<Record<string, unknown>> {
  if (stringValue(section.props.data_source) === 'identity') {
    return (badgeItems.value ?? []).map((item) => ({ text: item.text, tone: item.tone }))
  }
  return listValue(section.props.items)
}

async function togglePostLike(post: CommunityPost) {
  if (!auth.accessToken) return navigateToLogin()
  if (likingPostId.value) return
  likingPostId.value = post.id
  try {
    const result = post.liked_by_me
      ? await unlikeCommunityPost(auth.accessToken, post.id)
      : await likeCommunityPost(auth.accessToken, post.id)
    updatePostLike(post.id, result.like_count, result.liked_by_me)
  } catch {
    uni.showToast({ title: '操作失败，请稍后重试', icon: 'none' })
  } finally {
    likingPostId.value = ''
  }
}

function updatePostLike(postId: string, likeCount: number, liked: boolean) {
  const apply = (list: CommunityPost[]) => list.map((post) => post.id === postId
    ? { ...post, like_count: likeCount, liked_by_me: liked }
    : post)
  const nextPosts: Record<string, CommunityPost[]> = {}
  Object.keys(postsByCategory.value).forEach((key) => {
    nextPosts[key] = apply(postsByCategory.value[key])
  })
  postsByCategory.value = nextPosts
  hotPosts.value = apply(hotPosts.value)
}

async function loadSystemNotices() {
  if (!auth.accessToken || systemNotices.value.length) return
  try {
    const result = await listNotifications(auth.accessToken, { category: 'system', page_size: 10 })
    systemNotices.value = result.items
  } catch {
    systemNotices.value = []
  }
}

function popupStorageKey(section: DecorationSection): string {
  return `decoration_popup_${section.id}`
}

function shouldShowPopup(section: DecorationSection): boolean {
  const frequency = stringValue(section.props.frequency) || 'daily'
  if (frequency === 'every') return true
  const stored = uni.getStorageSync(popupStorageKey(section))
  if (!stored) return true
  if (frequency === 'daily') return stored !== new Date().toISOString().slice(0, 10)
  return false
}

function initPopups() {
  const next: Record<string, boolean> = {}
  visibleSections.value.forEach((section) => {
    if (section.type === 'popup') next[section.id] = shouldShowPopup(section)
  })
  popupVisible.value = next
}

function closePopup(section: DecorationSection) {
  popupVisible.value = { ...popupVisible.value, [section.id]: false }
  const frequency = stringValue(section.props.frequency) || 'daily'
  if (frequency === 'once') uni.setStorageSync(popupStorageKey(section), '1')
  if (frequency === 'daily') uni.setStorageSync(popupStorageKey(section), new Date().toISOString().slice(0, 10))
}

function popupAction(section: DecorationSection) {
  closePopup(section)
  navigate(stringValue(section.props.link_type), section.props)
}

const productCategories = computed(() => Array.from(new Set(visibleSections.value.filter((section) => section.type === 'product_grid').map((section) => stringValue(section.props.category_id)))))
const postCategories = computed(() => Array.from(new Set(visibleSections.value.filter((section) => section.type === 'post_list').map((section) => stringValue(section.props.category_code)))))
const taskCategories = computed(() => Array.from(new Set(visibleSections.value.filter((section) => section.type === 'task_list').map((section) => stringValue(section.props.category)))))

async function loadProductsFor(category: string) {
  if (category in productsByCategory.value || loadingProducts.has(category)) return
  loadingProducts.add(category)
  try {
    const result = await listProducts(category || undefined)
    productsByCategory.value = { ...productsByCategory.value, [category]: result.items.slice(0, 20) }
  } catch {
    loadingProducts.delete(category)
  }
}
async function loadPostsFor(category: string) {
  if (category in postsByCategory.value || loadingPosts.has(category)) return
  loadingPosts.add(category)
  try {
    if (isCircleContext.value) {
      const circle = circleStore.circle
      if (!circle) {
        postsByCategory.value = { ...postsByCategory.value, [category]: [] }
        return
      }
      const result = await listCirclePosts(circle.id, { page_size: 20 }, auth.accessToken || null)
      postsByCategory.value = { ...postsByCategory.value, [category]: result.items.map(toDecorationPost) }
      return
    }
    const result = await listCommunityPosts(1, 20, (category || undefined) as CommunityCategory['code'] | undefined)
    postsByCategory.value = { ...postsByCategory.value, [category]: result.items }
  } catch {
    loadingPosts.delete(category)
  }
}
async function loadTasksFor(category: string) {
  if (category in tasksByCategory.value || loadingTasks.has(category)) return
  loadingTasks.add(category)
  try {
    if (isCircleContext.value) {
      const circle = circleStore.circle
      if (!circle) {
        tasksByCategory.value = { ...tasksByCategory.value, [category]: [] }
        return
      }
      const result = await listCircleTasks(circle.id, { page_size: 20 }, auth.accessToken || null)
      const items = result.items as unknown as HallTask[]
      // 圈子任务接口按圈子聚合，分类筛选在前端完成，保持装修组件配置语义一致
      const filtered = category ? items.filter((task) => String((task as unknown as Record<string, unknown>).category || '') === category) : items
      tasksByCategory.value = { ...tasksByCategory.value, [category]: filtered.slice(0, 10) }
      return
    }
    const result = await listHallTasks({ category: category || undefined }, auth.accessToken)
    tasksByCategory.value = { ...tasksByCategory.value, [category]: result.items.slice(0, 10) }
  } catch {
    loadingTasks.delete(category)
  }
}

/** 圈内动态接口字段较少，这里补齐装修组件需要的展示字段 */
function toDecorationPost(post: CirclePostItem): CommunityPost {
  return {
    id: post.id,
    title: post.title,
    content: post.content,
    author: {
      id: post.author.id,
      nickname: post.author.nickname,
      avatar_url: null,
      campus_name: null,
      verified: false,
      is_followed: false,
      is_self: false,
    },
    category_label: post.is_featured ? '精华' : '',
    like_count: post.like_count,
    comment_count: post.comment_count,
    liked_by_me: post.liked_by_me === true,
    attachments: [],
    published_at: post.published_at,
    created_at: post.published_at ?? '',
    pin: post.is_pinned ? { id: post.id, status: 'active', starts_at: null, ends_at: null } : null,
  } as unknown as CommunityPost
}

const campusStores = ref<StoreSummary[]>([])
const specialProducts = ref<StoreSpecialProduct[]>([])
const loadingCampusStores = ref(false)
const loadingSpecials = ref(false)
const dealNow = ref(Date.now())
let dealTicker: ReturnType<typeof setInterval> | null = null

const needsCampusStores = computed(() => visibleSections.value.some((section) => section.type === 'campus_stores'))
const needsSpecialProducts = computed(() => visibleSections.value.some((section) => section.type === 'special_products' && stringValue(section.props.data_source) !== 'manual'))

async function loadCampusStores() {
  if (loadingCampusStores.value || campusStores.value.length) return
  loadingCampusStores.value = true
  try {
    const result = await listStores({ page_size: 20, sort: 'rating' })
    campusStores.value = result.items
  } catch { /* 商家读取失败时保持空状态 */ } finally {
    loadingCampusStores.value = false
  }
}
async function loadSpecials() {
  if (loadingSpecials.value || specialProducts.value.length) return
  loadingSpecials.value = true
  try {
    const result = await listSpecialProducts({ limit: 30 })
    specialProducts.value = result.items
  } catch { /* 特价读取失败时保持空状态 */ } finally {
    loadingSpecials.value = false
  }
}

interface DealCard {
  key: string
  name: string
  cover: string
  price: string
  original: string
  tag: string
  storeName: string
  stockText: string
  productId: string
  source: Record<string, unknown>
}

function yuanText(cents: number | null | undefined): string {
  if (!cents || cents <= 0) return ''
  return (cents / 100).toFixed(2).replace(/\.00$/, '')
}
function dealLayout(section: DecorationSection): string {
  return stringValue(section.props.layout) || 'carousel'
}
function dealCardsFor(section: DecorationSection): DealCard[] {
  const limit = numberValue(section.props.limit, 6)
  if (stringValue(section.props.data_source) === 'manual') {
    const items = Array.isArray(section.props.items) ? section.props.items as Record<string, unknown>[] : []
    return items.slice(0, limit).map((item, index) => ({
      key: `manual-${index}`,
      name: stringValue(item.name) || '特价商品',
      cover: stringValue(item.cover_url),
      price: stringValue(item.price_text).replace(/^¥/, '') || '—',
      original: stringValue(item.original_price_text).replace(/^¥/, ''),
      tag: stringValue(item.tag_text),
      storeName: stringValue(item.store_name),
      stockText: '',
      productId: stringValue(item.product_id),
      source: item,
    }))
  }
  return specialProducts.value.slice(0, limit).map((product) => ({
    key: product.id,
    name: product.name,
    cover: product.cover_url || '',
    price: yuanText(product.special_price_amount) || '—',
    original: yuanText(product.original_price_amount),
    tag: '特价',
    storeName: product.store?.name || '',
    stockText: product.available_quantity > 0 ? `剩 ${product.available_quantity} 件` : '已抢光',
    productId: product.id,
    source: { link_type: 'product', link_value: product.id },
  }))
}
function dealCountdownSeconds(section: DecorationSection): number {
  const raw = stringValue(section.props.ends_at)
  if (!raw) return 0
  const end = new Date(raw.replace(' ', 'T')).getTime()
  if (Number.isNaN(end)) return 0
  return Math.max(0, Math.floor((end - dealNow.value) / 1000))
}
function showDealCountdown(section: DecorationSection): boolean {
  return section.props.show_countdown !== false && dealCountdownSeconds(section) > 0
}
function countdownFor(section: DecorationSection): string {
  const total = dealCountdownSeconds(section)
  const hours = Math.floor(total / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const seconds = total % 60
  return [hours, minutes, seconds].map((value) => String(value).padStart(2, '0')).join(':')
}
function openDeal(deal: DealCard) {
  if (deal.productId) {
    uni.navigateTo({ url: `/pages-store/product?id=${encodeURIComponent(deal.productId)}` })
    return
  }
  navigate(stringValue(deal.source.link_type) || 'products', deal.source)
}
function openStoreList() { uni.navigateTo({ url: '/pages-store/stores' }) }
function openStore(id: string) { uni.navigateTo({ url: `/pages-store/store-home?id=${encodeURIComponent(id)}` }) }

function productsFor(section: DecorationSection): MallProduct[] {
  return productsByCategory.value[stringValue(section.props.category_id)] ?? []
}
function postsFor(section: DecorationSection): CommunityPost[] {
  return postsByCategory.value[stringValue(section.props.category_code)] ?? []
}
function tasksFor(section: DecorationSection): HallTask[] {
  return tasksByCategory.value[stringValue(section.props.category)] ?? []
}
function taskRewardText(task: HallTask): string {
  const rewards = task.rewards || []
  if (!rewards.length) return '+0 积分'
  return rewards.map((reward) => {
    if (reward.type === 'wallet_balance') return `+¥${Number(reward.balance_amount || 0).toFixed(2)}`
    if (reward.type === 'coupon') return `+${reward.quantity || 1}张券`
    return `+${Number(reward.points || 0).toLocaleString()} 积分`
  }).join(' + ')
}

const needsCouponCenter = computed(() => visibleSections.value.some((section) => section.type === 'coupon' && stringValue(section.props.source) === 'center'))
const needsInviteStats = computed(() => visibleSections.value.some((section) => section.type === 'invite_banner' && stringValue(section.props.data_source) === 'referral'))

async function loadInviteStats() {
  if (!auth.accessToken) return
  const [profile, team] = await Promise.allSettled([
    getDistributionProfile(auth.accessToken),
    getDistributionTeam(auth.accessToken),
  ])
  // 未开通分销或非分销员没有真实邀请数据，保留后台填写的静态文案。
  if (profile.status !== 'fulfilled' || !profile.value.distributor) {
    inviteStats.value = null
    return
  }
  inviteStats.value = {
    invited: team.status === 'fulfilled' ? team.value.member_count : 0,
    commission: profile.status === 'fulfilled' ? (profile.value.distributor?.total_commission_amount ?? 0) : 0,
  }
}

async function loadCouponCenter() {
  if (!auth.accessToken) return
  try {
    const result = await listCouponCenter(auth.accessToken)
    couponItems.value = result.items
  } catch {
    couponItems.value = []
  }
}

watch(() => productCategories.value.join('\n'), () => { productCategories.value.forEach((category) => { void loadProductsFor(category) }) }, { immediate: true })
watch(() => postCategories.value.join('\n'), () => { postCategories.value.forEach((category) => { void loadPostsFor(category) }) }, { immediate: true })
watch(() => taskCategories.value.join('\n'), () => { taskCategories.value.forEach((category) => { void loadTasksFor(category) }) }, { immediate: true })
watch(needsCouponCenter, (value) => { if (value) void loadCouponCenter() }, { immediate: true })
watch(() => auth.accessToken, (token) => { if (token && needsCouponCenter.value) void loadCouponCenter() })
watch(() => [needsInviteStats.value, auth.accessToken] as const, ([needs, token]) => { if (needs && token) void loadInviteStats() }, { immediate: true })
watch(() => [needsPointCard.value, auth.accessToken] as const, ([needs, token]) => { if (needs && token) void loadPointAccount() }, { immediate: true })
watch(needsProductCategories, (value) => { if (value) void loadProductCategories() }, { immediate: true })
watch(needsPlatformSlides, (value) => { if (value) void loadPlatformSlides() }, { immediate: true })
watch(needsCampusStores, (value) => { if (value) void loadCampusStores() }, { immediate: true })
watch(needsSpecialProducts, (value) => { if (value) void loadSpecials() }, { immediate: true })
watch(needsCurrentTopic, (value) => { if (value) void loadCurrentTopic() }, { immediate: true })
watch(needsHotPosts, (value) => { if (value) void loadHotPosts() }, { immediate: true })
watch(() => activityCategoriesNeeded.value.join('\n'), () => { activityCategoriesNeeded.value.forEach((category) => { void loadActivitiesFor(category) }) }, { immediate: true })
watch(needsActivityCategories, (value) => { if (value) void loadActivityCategories() }, { immediate: true })
watch(needsProviders, (value) => { if (value) void loadCommunityProviders() }, { immediate: true })
watch(needsCreatorAuthors, (value) => { if (value) void loadCreatorAuthors() }, { immediate: true })
watch(() => [needsBadgeIdentity.value, auth.accessToken] as const, ([needs, token]) => {
  if (needs && token) void loadBadgeIdentity()
  else if (needs && !token) badgeItems.value = null
}, { immediate: true })
watch(() => auth.accessToken, () => {
  activitiesByCategory.value = {}
  activityCategoriesNeeded.value.forEach((category) => { void loadActivitiesFor(category) })
})
watch(() => [needsSystemNotices.value, auth.accessToken] as const, ([needs, token]) => { if (needs && token) void loadSystemNotices() }, { immediate: true })
watch(() => visibleSections.value.map((section) => section.id).join('|'), initPopups, { immediate: true })
onMounted(initPopups)
onMounted(() => {
  dealTicker = setInterval(() => { dealNow.value = Date.now() }, 1000)
})
onUnmounted(() => {
  if (dealTicker) clearInterval(dealTicker)
})

const CATEGORY_TILE_MAP: Record<string, string> = {
  green: 'linear-gradient(160deg,#3DDC84,#16B85C)',
  blue: 'linear-gradient(160deg,#6FB0FF,#3B82F6)',
  orange: 'linear-gradient(160deg,#FFB05C,#FF8A3D)',
  violet: 'linear-gradient(160deg,#B78BFF,#8B5CF6)',
  pink: 'linear-gradient(160deg,#FF9BB8,#FF6B95)',
  cyan: 'linear-gradient(160deg,#5EE0D5,#12A59B)',
  yellow: 'linear-gradient(160deg,#FFD95E,#F5B800)',
  warm: 'linear-gradient(160deg,#FFD95E,#F5B800)',
  gray: 'linear-gradient(160deg,#C9D1DC,#8A919C)',
}
function categoryTileBg(item: Record<string, unknown>): string {
  return CATEGORY_TILE_MAP[stringValue(item.tone)] || CATEGORY_TILE_MAP.green
}
function hotRankColor(index: number): string {
  return ['#FF3B30', '#FF8A00', '#F5B800', '#8FA6C4', '#9AA5B8'][index] || '#9AA5B8'
}
function formatHeat(value: number): string {
  if (value >= 10000) return `${(value / 10000).toFixed(1).replace(/\.0$/, '')}w`
  return String(value)
}
function hotEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'posts' && hotPosts.value.length) {
    const limit = numberValue(section.props.limit, 4)
    const tags = [{ text: '热', tone: 'red' }, { text: '新', tone: 'green' }, { text: '荐', tone: 'purple' }]
    return hotPosts.value.slice(0, limit).map((post, index) => ({
      title: post.title,
      tag_text: tags[index]?.text ?? '',
      tag_tone: tags[index]?.tone ?? 'none',
      heat_text: formatHeat(post.like_count || post.comment_count || 0),
      link_type: 'post',
      post_id: post.id,
    }))
  }

  return listValue(section.props.items)
}
function openHotEntry(item: Record<string, unknown>) {
  const postId = stringValue(item.post_id)
  if (postId) {
    openPost(postId)
    return
  }
  navigate(stringValue(item.link_type), item)
}
function topicData(section: DecorationSection): CommunityTopic | null {
  return stringValue(section.props.data_source) === 'topic' ? currentTopic.value : null
}
function topicTitle(section: DecorationSection): string {
  return topicData(section)?.title || stringValue(section.props.title) || '今日话题'
}
function topicCover(section: DecorationSection): string {
  return topicData(section)?.cover_url || stringValue(section.props.cover_url)
}
function topicTag(section: DecorationSection): string {
  return topicData(section)?.tag_text || stringValue(section.props.tag_text) || '今日话题'
}
function topicHot(section: DecorationSection): string {
  return topicData(section)?.participant_text || stringValue(section.props.hot_text)
}
function topicSubtitle(section: DecorationSection): string {
  const topic = topicData(section)
  if (topic) {
    return [topic.category_label, topic.subtitle].filter(Boolean).join(' · ')
  }
  return stringValue(section.props.subtitle)
}
function topicAvatars(section: DecorationSection): string[] {
  const fromTopic = topicData(section)?.avatars ?? []
  if (fromTopic.length) return fromTopic
  if (!Array.isArray(section.props.avatars)) return []

  return section.props.avatars.filter((url): url is string => typeof url === 'string' && url !== '')
}

function stringValue(value: unknown): string {
  return typeof value === 'string' ? value : ''
}
function numberValue(value: unknown, fallback: number): number {
  return typeof value === 'number' ? value : fallback
}
function boolValue(value: unknown, fallback: boolean): boolean {
  return typeof value === 'boolean' ? value : fallback
}
function listValue(value: unknown): Record<string, unknown>[] {
  return Array.isArray(value) ? value as Record<string, unknown>[] : []
}
function circleEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'activity_categories') {
    return activityCategoriesList.value.slice(0, numberValue(section.props.limit, 8)).map((category) => ({
      name: `${category.label}圈`,
      cover_url: '',
      members_text: `${category.count ?? 0} 个活动`,
      action_text: '去看看',
      link_type: 'activity_category',
      category_code: category.code,
    }))
  }
  return listValue(section.props.items).slice(0, numberValue(section.props.limit, 6))
}

function activitiesFor(section: DecorationSection): CommunityActivity[] {
  return activitiesByCategory.value[stringValue(section.props.category)] ?? []
}

function formatActivityStart(value?: string | null): string {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  const hour = String(date.getHours()).padStart(2, '0')
  const minute = String(date.getMinutes()).padStart(2, '0')
  return `${date.getMonth() + 1}月${date.getDate()}日 ${hour}:${minute} 开始`
}

function activityEntry(activity: CommunityActivity): Record<string, unknown> {
  return {
    title: activity.title,
    cover_url: activity.images?.[0]?.url ? assetUrl(activity.images[0].url as string) : '',
    tag_text: activity.category_label,
    joined: activity.participant_count,
    quota: activity.participant_limit,
    deadline_text: formatActivityStart(activity.starts_at),
    activity_id: activity.id,
    joined_by_me: activity.joined_by_me,
    can_join: activity.can_join,
    is_creator: activity.is_creator,
    link_type: 'activity',
  }
}

function teamupEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'activities') {
    return activitiesFor(section).slice(0, numberValue(section.props.limit, 4)).map(activityEntry)
  }
  return listValue(section.props.items).slice(0, numberValue(section.props.limit, 4))
}

function joinProgressEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'activities') {
    return activitiesFor(section).slice(0, numberValue(section.props.limit, 4)).map((activity) => ({
      label: activity.title,
      joined: activity.participant_count,
      quota: activity.participant_limit,
      deadline_text: formatActivityStart(activity.starts_at),
      activity_id: activity.id,
      joined_by_me: activity.joined_by_me,
      can_join: activity.can_join,
      is_creator: activity.is_creator,
      link_type: 'activity',
    }))
  }
  return listValue(section.props.items).slice(0, numberValue(section.props.limit, 4))
}

function providerEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'providers') {
    return communityProviders.value.slice(0, numberValue(section.props.limit, 6)).map((provider) => ({
      name: provider.name,
      avatar_url: provider.avatar_url || '',
      meta_text: `已完成 ${provider.completed_count} 单`,
      badges: provider.badges,
      price_text: '',
      link_type: 'user',
      user_id: provider.user_id,
    }))
  }
  return listValue(section.props.items).slice(0, numberValue(section.props.limit, 6))
}

function replaceCachedActivity(updated: CommunityActivity) {
  const next: Record<string, CommunityActivity[]> = {}
  Object.keys(activitiesByCategory.value).forEach((key) => {
    next[key] = activitiesByCategory.value[key].map((activity) => (activity.id === updated.id ? updated : activity))
  })
  activitiesByCategory.value = next
}

function joinActionLabel(item: Record<string, unknown>): string {
  const activityId = stringValue(item.activity_id)
  if (joiningActivityId.value === activityId) return '处理中…'
  if (item.joined_by_me === true) return '取消报名'
  if (item.is_creator === true) return '我发起的'
  if (item.can_join === false) return '已满员'
  return '我要报名'
}

async function toggleActivityJoin(item: Record<string, unknown>) {
  const activityId = stringValue(item.activity_id)
  if (!activityId) return
  if (item.joined_by_me !== true && (item.can_join === false || item.is_creator === true)) return
  if (!auth.accessToken) return navigateToLogin()
  if (joiningActivityId.value) return
  joiningActivityId.value = activityId
  try {
    const updated = item.joined_by_me === true
      ? await leaveCommunityActivity(auth.accessToken, activityId)
      : await joinCommunityActivity(auth.accessToken, activityId)
    replaceCachedActivity(updated)
    uni.showToast({ title: updated.joined_by_me ? '报名成功' : '已取消报名', icon: 'none' })
  } catch {
    uni.showToast({ title: '操作失败，请稍后重试', icon: 'none' })
  } finally {
    joiningActivityId.value = ''
  }
}
function teamupPercent(item: Record<string, unknown>): number {
  const quota = numberValue(item.quota, 0)
  if (quota <= 0) return 0
  return Math.min(100, Math.round(numberValue(item.joined, 0) / quota * 100))
}
function joinRemaining(item: Record<string, unknown>): number {
  return Math.max(0, numberValue(item.quota, 0) - numberValue(item.joined, 0))
}
function badgeValue(value: unknown): string[] {
  return Array.isArray(value) ? value.filter((badge): badge is string => typeof badge === 'string' && badge !== '') : []
}
function textList(value: unknown): string[] {
  return typeof value === 'string' ? value.split(/[\/,，、]/).map((entry) => entry.trim()).filter(Boolean) : []
}
function creatorEntries(section: DecorationSection): Record<string, unknown>[] {
  if (stringValue(section.props.data_source) === 'post_authors') {
    return creatorAuthors.value.slice(0, numberValue(section.props.limit, 6))
  }
  return listValue(section.props.items).slice(0, numberValue(section.props.limit, 6))
}
function marqueeText(section: DecorationSection): string {
  const texts = listValue(section.props.items)
    .map((item) => stringValue(item.text))
    .filter((text) => text !== '')
  return texts.length ? `${texts.join('　·　')}　·　` : '暂无动态'
}
function assetUrl(url: string): string {
  return resolveApiAssetUrl(url)
}
function productCover(product: MallProduct): string {
  const image = product.gallery_images?.[0]?.url
  return image ? resolveApiAssetUrl(image) : ''
}
function navigate(link: string, source: Record<string, unknown> = {}) {
  if (!link || link === 'none') return
  if (openDecorationPublishPage(link)) return
  // 圈子 DIY 页面：把通用跳转映射到圈子壳一级页，避免跳出圈子上下文
  const override = props.linkOverrides?.[link]
  if (override) {
    if (override.startsWith('/pages-circle/')) {
      uni.reLaunch({ url: override })
    } else {
      uni.navigateTo({ url: override, fail: () => uni.showToast({ title: '页面打开失败', icon: 'none' }) })
    }
    return
  }
  if (link === 'custom_page') {
    const schemeId = stringValue(source.link_scheme_id)
    const pagePath = stringValue(source.link_path) || (schemeId ? `pages/decoration/index?id=${schemeId}` : '')
    if (!pagePath) {
      uni.showToast({ title: '未配置跳转页面', icon: 'none' })
      return
    }
    uni.navigateTo({
      url: `/${pagePath.replace(/^\/+/, '')}`,
      fail: () => uni.showToast({ title: '页面打开失败', icon: 'none' }),
    })
    return
  }
  if (link === 'mini_program') {
    const miniAppId = stringValue(source.link_app_id)
    if (!miniAppId) {
      uni.showToast({ title: '未配置目标小程序 AppID', icon: 'none' })
      return
    }
    uni.navigateToMiniProgram({
      appId: miniAppId,
      path: stringValue(source.link_path) || undefined,
      fail: () => uni.showToast({ title: '跳转失败，请确认已关联该小程序', icon: 'none' }),
    })
    return
  }
  if (link === 'web') {
    const webUrl = stringValue(source.link_value)
    if (!webUrl) {
      uni.showToast({ title: '未配置网页链接', icon: 'none' })
      return
    }
    uni.navigateTo({ url: `/pages/webview/index?url=${encodeURIComponent(webUrl)}` })
    return
  }
  if (link === 'activity') {
    const activityId = stringValue(source.activity_id)
    if (!activityId) return
    uni.navigateTo({ url: `/pages/community-activity-detail/index?id=${encodeURIComponent(activityId)}` })
    return
  }
  if (link === 'activity_category') {
    const categoryCode = stringValue(source.category_code)
    uni.navigateTo({ url: `/pages/community-activities/index${categoryCode ? `?category=${encodeURIComponent(categoryCode)}` : ''}` })
    return
  }
  if (link === 'user') {
    const userId = stringValue(source.user_id)
    if (!userId) return
    uni.navigateTo({ url: `/pages/user-profile/index?id=${encodeURIComponent(userId)}` })
    return
  }
  if (link === 'stores') {
    uni.navigateTo({ url: '/pages-store/stores' })
    return
  }
  emit('navigate', link)
}
function openProduct(id: string) { uni.navigateTo({ url: `/pages/product-detail/index?id=${encodeURIComponent(id)}` }) }
function openCart() { uni.navigateTo({ url: '/pages/cart/index' }) }
function openCategory(item: Record<string, unknown>) {
  const extType = stringValue(item.link_ext_type)
  if (extType === 'miniprogram') {
    const miniAppId = stringValue(item.mini_app_id)
    if (!miniAppId) {
      uni.showToast({ title: '未配置目标小程序 AppID', icon: 'none' })
      return
    }
    uni.navigateToMiniProgram({
      appId: miniAppId,
      path: stringValue(item.mini_path) || undefined,
      fail: () => uni.showToast({ title: '跳转失败，请确认已关联该小程序', icon: 'none' }),
    })
    return
  }
  if (extType === 'h5') {
    const h5Url = stringValue(item.h5_url)
    if (!h5Url) {
      uni.showToast({ title: '未配置 H5 链接', icon: 'none' })
      return
    }
    uni.navigateTo({ url: `/pages/webview/index?url=${encodeURIComponent(h5Url)}` })
    return
  }
  const categoryId = stringValue(item.category_id)
  if (categoryId) {
    uni.setStorageSync('task_mall_products_category', categoryId)
    uni.switchTab({ url: '/pages/products/index', fail: () => uni.navigateTo({ url: '/pages/products/index' }) })
    return
  }
  navigate(stringValue(item.link_type), item)
}
function productPriceText(product: MallProduct, mode: string): string {
  const options = product.skus.flatMap((sku) => sku.purchase_options.filter((option) => option.enabled))
  const cash = options.filter((option) => option.purchase_mode !== 'points' && option.cash_amount > 0).map((option) => option.cash_amount).sort((left, right) => left - right)[0]
  const points = options.filter((option) => option.purchase_mode !== 'cash' && option.points > 0).map((option) => option.points).sort((left, right) => left - right)[0]
  const cashText = cash ? `¥${(cash / 100).toFixed(2).replace(/\.00$/, '')}` : ''
  const pointsText = points ? `${points}积分` : ''
  if (mode === 'points') return pointsText
  if (mode === 'cash') return cashText
  if (mode === 'cash_points') return [cashText, pointsText].filter(Boolean).join(' + ')
  return cashText || pointsText
}
function couponValueText(coupon: CouponCenterItem): string {
  return coupon.cash_discount_amount > 0 ? `¥${(coupon.cash_discount_amount / 100).toFixed(0)}` : `${coupon.points_discount}积分`
}
function couponConditionText(coupon: CouponCenterItem): string {
  const rules: string[] = []
  if (coupon.minimum_cash_amount > 0) rules.push(`满¥${(coupon.minimum_cash_amount / 100).toFixed(0)}可用`)
  if (coupon.minimum_points > 0) rules.push(`满${coupon.minimum_points}积分可用`)
  rules.push(`${coupon.valid_days}天有效`)
  return rules.join(' · ')
}
async function claimCouponItem(coupon: CouponCenterItem) {
  if (coupon.claimed || coupon.remaining <= 0 || claimingCouponId.value) return
  if (!auth.accessToken) {
    navigateToLogin()
    return
  }
  claimingCouponId.value = coupon.id
  try {
    await claimCoupon(auth.accessToken, coupon.id)
    coupon.claimed = true
    coupon.remaining = Math.max(0, coupon.remaining - 1)
    uni.showToast({ title: '领取成功', icon: 'success' })
  } catch {
    uni.showToast({ title: '领取失败，请稍后重试', icon: 'none' })
  } finally {
    claimingCouponId.value = null
  }
}
function openPost(id: string) { uni.navigateTo({ url: `/pages/community-detail/index?id=${encodeURIComponent(id)}` }) }
function openTask(id: string) { uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(id)}` }) }

async function handleCheckIn() {
  if (checkedInToday.value || signing.value) return
  if (!auth.accessToken) return navigateToLogin()
  signing.value = true
  try {
    const status = await submitDailyCheckIn(auth.accessToken)
    checkedInToday.value = status.checked_in_today
    await loadPointAccount()
    if (!isCircleContext.value && status.checked_in_today) rewardStatus.value = status
    else uni.showToast({
      title: status.today_reward_points > 0 ? `签到成功 +${status.today_reward_points} 积分` : '签到成功',
      icon: 'none',
    })
  } catch {
    uni.showToast({ title: '签到失败，请稍后重试', icon: 'none' })
  } finally {
    signing.value = false
  }
}

function identitySchool(section: DecorationSection): string {
  if (stringValue(section.props.data_source) === 'current_user') {
    return auth.user?.campus?.name || stringValue(section.props.school_text)
  }
  return stringValue(section.props.school_text)
}
function identityCampus(section: DecorationSection): string {
  if (stringValue(section.props.data_source) === 'current_user') return ''
  return stringValue(section.props.campus_text) || '校本部'
}
function identityRole(section: DecorationSection): string {
  if (stringValue(section.props.data_source) === 'current_user') {
    if (!auth.user) return ''
    return auth.user.real_name_status === 'verified' ? '已实名认证' : '未认证'
  }
  return stringValue(section.props.role_text)
}

function creatorFollowed(item: Record<string, unknown>): boolean {
  const userId = stringValue(item.user_id)
  if (userId && userId in followOverrides.value) return followOverrides.value[userId]
  return item.followed === true
}
async function toggleCreatorFollow(item: Record<string, unknown>) {
  const userId = stringValue(item.user_id)
  if (!userId) {
    uni.showToast({ title: '该创作者未绑定用户，暂不能关注', icon: 'none' })
    return
  }
  if (!auth.accessToken) return navigateToLogin()
  if (followingUserId.value) return
  const next = !creatorFollowed(item)
  followingUserId.value = userId
  try {
    if (next) await followCommunityUser(auth.accessToken, userId)
    else await unfollowCommunityUser(auth.accessToken, userId)
    followOverrides.value = { ...followOverrides.value, [userId]: next }
    uni.showToast({ title: next ? '已关注' : '已取消关注', icon: 'none' })
  } catch {
    uni.showToast({ title: '操作失败，请稍后重试', icon: 'none' })
  } finally {
    followingUserId.value = ''
  }
}

function inviteRewardText(section: DecorationSection): string {
  if (stringValue(section.props.data_source) === 'referral' && inviteStats.value) {
    return `已邀请 ${inviteStats.value.invited} 人 · 累计 ¥${(inviteStats.value.commission / 100).toFixed(2)}`
  }
  return stringValue(section.props.reward_text)
}
</script>

<style scoped>
.deco { display: flex; flex-direction: column; gap: 0; margin: 20rpx 0; padding: 0 24rpx; box-sizing: border-box; }
.deco-page-title { font-size: 32rpx; font-weight: 700; color: #1f2937; margin-bottom: 16rpx; }
.deco-placeholder { display: flex; align-items: center; justify-content: center; background: #eef2f9; color: #9aa6bc; font-size: 24rpx; }
.deco-banner-wrap { position: relative; width: 100%; }
.deco-banner { width: 100%; height: 280rpx; border-radius: 24rpx; overflow: hidden; position: relative; }
.deco-banner-item { position: relative; width: 100%; height: 100%; }
.deco-banner-img { width: 100%; height: 100%; }
.deco-banner-indicator { position: absolute; display: flex; align-items: center; gap: 8rpx; z-index: 2; }
.deco-banner-indicator.pos-top-left { top: 16rpx; left: 20rpx; }
.deco-banner-indicator.pos-top-center { top: 16rpx; left: 50%; transform: translateX(-50%); }
.deco-banner-indicator.pos-top-right { top: 16rpx; right: 20rpx; }
.deco-banner-indicator.pos-bottom-left { bottom: 16rpx; left: 20rpx; }
.deco-banner-indicator.pos-bottom-center { bottom: 16rpx; left: 50%; transform: translateX(-50%); }
.deco-banner-indicator.pos-bottom-right { bottom: 16rpx; right: 20rpx; }
.deco-banner-dot { width: 12rpx; height: 12rpx; border-radius: 999rpx; background: rgba(255,255,255,.5); }
.deco-banner-dot.is-bar { width: 24rpx; height: 6rpx; }
.deco-banner-dot.is-active { background: #fff; }
.deco-banner-indicator-num { padding: 2rpx 12rpx; border-radius: 999rpx; background: rgba(0,0,0,.4); color: #fff; font-size: 18rpx; }
.deco-banner-mask { position: absolute; left: 0; right: 0; bottom: 0; padding: 24rpx; background: linear-gradient(180deg, rgba(0,0,0,0) 30%, rgba(0,0,0,.55)); display: flex; flex-direction: column; gap: 6rpx; }
.deco-banner-title { color: #fff; font-size: 32rpx; font-weight: 700; }
.deco-banner-sub { color: rgba(255,255,255,.9); font-size: 24rpx; }
.deco-banner-btn { align-self: flex-start; margin-top: 8rpx; padding: 8rpx 24rpx; border-radius: 999rpx; background: #fff; color: #2f67df; font-size: 24rpx; font-weight: 600; }
.deco-nav { display: flex; align-items: center; justify-content: space-between; padding: 8rpx 4rpx 16rpx; }
.deco-nav.is-border { border-bottom: 1rpx solid #EDEFF3; }
.deco-nav-main { display: flex; flex-direction: column; gap: 4rpx; }
.deco-nav-title { font-size: 30rpx; font-weight: 700; color: #1f2937; }
.deco-nav-sub { font-size: 24rpx; color: #7a859b; }
.deco-nav-more { font-size: 32rpx; color: #b7c0cc; }
.deco-search { height: 68rpx; border-radius: 999rpx; background: #f2f4f8; display: flex; align-items: center; gap: 10rpx; padding: 0 24rpx; }
.deco-search-ico { color: #9aa6bc; font-size: 26rpx; }
.deco-search-ph { color: #9aa6bc; font-size: 24rpx; }
.deco-announce { display: flex; align-items: center; gap: 16rpx; padding: 20rpx 24rpx; border-radius: 20rpx; background: #fff8e8; }
.deco-announce-icon { width: 48rpx; height: 48rpx; border-radius: 12rpx; background: #ffd43b; color: #8a5c00; font-size: 24rpx; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.deco-announce-icon-img { width: 100%; height: 100%; border-radius: 12rpx; }
.deco-announce-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.deco-announce-title { font-size: 28rpx; font-weight: 600; color: #5c4300; }
.deco-announce-view { overflow: hidden; white-space: nowrap; flex: 1; }
.deco-announce-marquee { display: inline-block; white-space: nowrap; font-size: 24rpx; animation: deco-announce-scroll 10s linear infinite; padding-right: 40rpx; }
.deco-announce-content { display: inline-block; font-size: 24rpx; color: #8a6a1f; }
@keyframes deco-announce-scroll { 0% { transform: translateX(100%); } 100% { transform: translateX(-100%); } }
.deco-announce-arrow { color: #b79a52; font-size: 32rpx; }
.deco-grid { display: flex; flex-wrap: wrap; padding: 20rpx 8rpx; background: #fff; border-radius: 24rpx; }
.deco-grid-item { display: flex; flex-direction: column; align-items: center; gap: 10rpx; padding: 10rpx 0; }
.deco-grid-icon-wrap { position: relative; }
.deco-grid-icon { width: 100%; height: 100%; border-radius: 24rpx; }
.deco-grid-mark { display: flex; align-items: center; justify-content: center; background: #eaf1ff; color: #2f67df; font-size: 32rpx; font-weight: 700; }
.deco-grid-label { font-size: 24rpx; color: #3c4961; }
.deco-grid-note { font-size: 18rpx; color: #9aa5b8; line-height: 1.2; margin-top: -6rpx; }
.deco-grid-badge-dot { position: absolute; top: 0; right: 0; width: 14rpx; height: 14rpx; border-radius: 999rpx; background: #ff5964; }
.deco-grid-badge-text { position: absolute; top: -8rpx; right: -10rpx; padding: 0 8rpx; border-radius: 999rpx; background: #ff5964; color: #fff; font-size: 18rpx; font-weight: 700; line-height: 1.5; }
.deco-grid-badge-img { position: absolute; top: -12rpx; right: -12rpx; width: 40rpx; height: 40rpx; }
.deco-image-banner { width: 100%; border-radius: 24rpx; overflow: hidden; }
.deco-image-banner-img { width: 100%; height: 100%; }
.deco-image-text { display: flex; gap: 20rpx; padding: 20rpx; background: #fff; border-radius: 24rpx; align-items: center; }
.deco-image-text.is-right { flex-direction: row-reverse; }
.deco-image-text-img { width: 160rpx; height: 160rpx; border-radius: 16rpx; flex-shrink: 0; }
.deco-image-text-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 8rpx; }
.deco-image-text-title { font-size: 28rpx; font-weight: 600; color: #1f2937; }
.deco-image-text-desc { font-size: 24rpx; color: #7a859b; }
.deco-cats { width: 100%; }
.deco-cats-scroll { width: 100%; white-space: nowrap; }
.deco-cats-inner { display: inline-flex; gap: 16rpx; }
.deco-cat { flex-shrink: 0; padding: 12rpx 28rpx; border-radius: 999rpx; background: #f2f4f8; color: #3c4961; font-size: 24rpx; font-weight: 600; }
.deco-cat.is-first { background: #0bbf63; color: #fff; }
.deco-coupons { background: #fff; border-radius: 24rpx; padding: 20rpx; }
.deco-coupons-title { font-size: 28rpx; font-weight: 700; color: #1f2937; display: block; margin-bottom: 16rpx; }
.deco-coupons-scroll { width: 100%; white-space: nowrap; }
.deco-coupons-inner { display: inline-flex; gap: 16rpx; }
.deco-coupon { flex-shrink: 0; width: 300rpx; border-radius: 18rpx; background: #fff4ec; padding: 20rpx; display: flex; flex-direction: column; gap: 4rpx; }
.deco-coupon-value { font-size: 34rpx; font-weight: 800; color: #f2620a; }
.deco-coupon-title { font-size: 24rpx; font-weight: 600; color: #1f2937; }
.deco-coupon-cond { font-size: 20rpx; color: #9a7b67; }
.deco-coupon-btn { align-self: flex-start; margin-top: 8rpx; font-size: 20rpx; font-weight: 700; color: #f2620a; border: 1rpx solid #f2620a; border-radius: 999rpx; padding: 2rpx 16rpx; }
.deco-list { padding: 20rpx; background: #fff; border-radius: 24rpx; }
.deco-list-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16rpx; }
.deco-list-title { font-size: 30rpx; font-weight: 700; color: #1f2937; }
.deco-list-more { font-size: 24rpx; color: #7a859b; }
.deco-products { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16rpx; }
.deco-product { display: flex; flex-direction: column; gap: 8rpx; }
.deco-product-img { width: 100%; height: 200rpx; border-radius: 16rpx; }
.deco-product-name { font-size: 24rpx; color: #3c4961; }
.deco-product-sub { font-size: 22rpx; color: #8b95a6; }
.deco-product-meta { display: flex; align-items: center; gap: 12rpx; flex-wrap: wrap; }
.deco-product-price { font-size: 26rpx; font-weight: 700; color: #f2620a; }
.deco-product-tag { font-size: 18rpx; color: #2f67df; background: #eaf1ff; border-radius: 6rpx; padding: 2rpx 8rpx; }
.deco-coupon-btn.is-disabled { color: #b9a08f; border-color: #d9c8bb; }
.deco-task { display: flex; flex-direction: column; gap: 6rpx; padding: 16rpx 0; border-top: 1rpx solid #f0f2f7; }
.deco-postlist { background: transparent; padding: 0; }
.deco-postlist .deco-list-head { padding: 0 8rpx; }
.deco-post { display: flex; flex-direction: column; gap: 14rpx; padding: 26rpx; margin-bottom: 16rpx; background: #fff; border-radius: 30rpx; box-shadow: 0 2rpx 8rpx rgba(18,33,26,.04), 0 18rpx 34rpx -26rpx rgba(18,33,26,.28); }
.deco-post-head { display: flex; align-items: center; gap: 16rpx; }
.deco-post-avatar { width: 72rpx; height: 72rpx; border-radius: 999rpx; flex-shrink: 0; background: #eef4f0; }
.deco-post-avatar-mark { display: flex; align-items: center; justify-content: center; color: #067A46; font-size: 26rpx; font-weight: 700; }
.deco-post-author { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6rpx; }
.deco-post-name-row { display: flex; align-items: center; gap: 10rpx; min-width: 0; }
.deco-post-name { font-size: 28rpx; font-weight: 600; color: #0E1F17; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-post-tag { flex-shrink: 0; font-size: 20rpx; font-weight: 500; color: #067A46; background: #DFF5E9; padding: 4rpx 12rpx; border-radius: 999rpx; }
.deco-post-time { font-size: 22rpx; color: #84958C; }
.deco-post-title { font-size: 30rpx; font-weight: 600; line-height: 1.5; color: #0E1F17; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.deco-post-excerpt { font-size: 24rpx; line-height: 1.6; color: #5C6E65; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.deco-post-media { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8rpx; }
.deco-post-media-img { width: 100%; height: 196rpx; border-radius: 16rpx; background: #eef4f0; }
.deco-post-stats { display: flex; align-items: center; gap: 36rpx; font-size: 22rpx; color: #84958C; }
.deco-post-stat.is-liked { color: #e5484d; font-weight: 700; }
.deco-post-stat.is-busy { opacity: .5; }
.deco-post-stat-share { margin-left: auto; font-size: 26rpx; }
.deco-task-title { font-size: 28rpx; color: #1f2937; font-weight: 600; }
.deco-task-desc { font-size: 24rpx; color: #7a859b; }
/* 首页任务流富卡片（装修 task_list 接管时与首页外观对齐） */
.deco-task-card { display: flex; flex-direction: column; gap: 12rpx; padding: 22rpx 0; border-top: 1rpx solid #f0f2f7; }
.deco-task-head { display: flex; align-items: center; gap: 16rpx; }
.deco-task-avatar { width: 64rpx; height: 64rpx; border-radius: 50%; flex-shrink: 0; background: #eef2f9; }
.deco-task-avatar-fallback { display: flex; align-items: center; justify-content: center; font-size: 26rpx; color: #7a859b; }
.deco-task-head-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.deco-task-name-row { display: flex; align-items: center; gap: 8rpx; }
.deco-task-name { font-size: 26rpx; font-weight: 700; color: #1f2937; }
.deco-task-badge { padding: 2rpx 10rpx; border-radius: 6rpx; background: #eaf7ef; color: #0a9d54; font-size: 18rpx; }
.deco-task-meta { font-size: 20rpx; color: #9aa5b8; }
.deco-task-body { font-size: 26rpx; color: #3c4961; line-height: 1.5; }
.deco-task-tags { display: flex; flex-wrap: wrap; gap: 8rpx; }
.deco-task-tag { padding: 2rpx 12rpx; border-radius: 8rpx; font-size: 20rpx; }
.deco-task-tag-red { background: #ffe9ea; color: #ff5964; }
.deco-task-tag-orange { background: #fff2e5; color: #f2620a; }
.deco-task-tag-gray { background: #f0f2f5; color: #7a859b; }
.deco-task-gallery { display: grid; gap: 8rpx; }
.deco-task-gallery.g-1 { grid-template-columns: 1fr; }
.deco-task-gallery.g-2 { grid-template-columns: 1fr 1fr; }
.deco-task-gallery.g-3 { grid-template-columns: 1fr 1fr 1fr; }
.deco-task-gallery-img { width: 100%; height: 160rpx; border-radius: 12rpx; }
.deco-task-foot { display: flex; align-items: center; gap: 16rpx; }
.deco-task-pts { font-size: 26rpx; font-weight: 700; color: #ff5964; }
.deco-task-loc { font-size: 20rpx; color: #9aa5b8; flex: 1; }
.deco-task-btn { margin-left: auto; padding: 8rpx 24rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 22rpx; font-weight: 600; border: 0; line-height: 1.6; }
.deco-task-btn--disabled { background: #e3e8ef; color: #9aa5b8; }
.deco-task-empty { padding: 40rpx 0; text-align: center; font-size: 24rpx; color: #9aa5b8; }
.deco-rich { padding: 20rpx; background: #fff; border-radius: 24rpx; font-size: 26rpx; color: #3c4961; line-height: 1.7; }
.deco-float { position: fixed; right: 24rpx; z-index: 30; width: 96rpx; height: 96rpx; border-radius: 50%; background: #0bbf63; color: #fff; font-size: 28rpx; font-weight: 700; display: flex; align-items: center; justify-content: center; box-shadow: 0 12rpx 28rpx rgba(11,191,99,.35); }
.deco-float-img { width: 96rpx; height: 96rpx; border-radius: 50%; }
.deco-title { display: flex; flex-direction: column; gap: 6rpx; }
.deco-title.is-center { align-items: center; text-align: center; }
.deco-title-main { font-size: 36rpx; font-weight: 800; color: #1f2937; }
.deco-title-sub { font-size: 24rpx; color: #7a859b; }
.deco-listnav { background: #fff; border-radius: 24rpx; padding: 0 24rpx; }
.deco-listnav-item { display: flex; align-items: center; gap: 20rpx; padding: 22rpx 0; border-top: 1rpx solid #f1f3f7; }
.deco-listnav-item.is-first { border-top: 0; }
.deco-listnav-icon { width: 56rpx; height: 56rpx; border-radius: 16rpx; flex-shrink: 0; }
.deco-listnav-mark { display: flex; align-items: center; justify-content: center; background: #eaf1ff; color: #2f67df; font-size: 24rpx; font-weight: 700; }
.deco-listnav-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.deco-listnav-title { font-size: 26rpx; font-weight: 600; color: #1f2937; }
.deco-listnav-sub { font-size: 22rpx; color: #8b95a6; }
.deco-listnav-arrow { color: #b7c0cc; font-size: 30rpx; }
.deco-tags { background: #fff; border-radius: 24rpx; padding: 24rpx; }
.deco-tags-title { font-size: 26rpx; font-weight: 700; color: #1f2937; display: block; margin-bottom: 16rpx; }
.deco-tags-wrap { display: flex; flex-wrap: wrap; gap: 12rpx; }
.deco-tag { padding: 8rpx 22rpx; border-radius: 999rpx; background: #f2f4f8; color: #3c4961; font-size: 22rpx; }
.deco-images { display: grid; gap: 12rpx; }
.deco-images-item { width: 100%; height: 180rpx; border-radius: 16rpx; background: #eef2f9; }
.deco-buttons { display: flex; gap: 16rpx; }
.deco-btn { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 999rpx; background: #f2f4f8; color: #3c4961; font-size: 24rpx; font-weight: 600; }
.deco-btn.is-primary { background: #0bbf63; color: #fff; }
.deco-divider { width: 100%; border-top-width: 1rpx; border-top-style: solid; border-top-color: #e7ebf2; }
.deco-activities { background: #fff; border-radius: 24rpx; padding: 20rpx; }
.deco-activities-title { font-size: 28rpx; font-weight: 700; color: #1f2937; display: block; margin-bottom: 16rpx; }
.deco-activities-scroll { width: 100%; white-space: nowrap; }
.deco-activities-inner { display: inline-flex; gap: 16rpx; }
.deco-activity { flex-shrink: 0; width: 260rpx; display: flex; flex-direction: column; gap: 6rpx; }
.deco-activity-img { width: 260rpx; height: 150rpx; border-radius: 16rpx; }
.deco-activity-title { font-size: 24rpx; font-weight: 600; color: #1f2937; }
.deco-activity-sub { font-size: 20rpx; color: #8b95a6; }
.deco-member { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 24rpx 28rpx; border-radius: 24rpx; background: linear-gradient(135deg,#2a3142,#4b5563); }
.deco-member-main { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-member-title { font-size: 28rpx; font-weight: 700; color: #fff; }
.deco-member-desc { font-size: 22rpx; color: rgba(255,255,255,.75); }
.deco-member-btn { flex-shrink: 0; padding: 10rpx 24rpx; border-radius: 999rpx; background: #ffd86b; color: #6b4a00; font-size: 22rpx; font-weight: 700; }
.deco-cart { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 22rpx 28rpx; border-radius: 24rpx; background: #eaf7ef; }
.deco-cart-main { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-cart-title { font-size: 28rpx; font-weight: 700; color: #0a3d23; }
.deco-cart-desc { font-size: 22rpx; color: #4f7a63; }
.deco-cart-btn { flex-shrink: 0; padding: 10rpx 24rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 22rpx; font-weight: 700; }
.deco-qr { display: flex; align-items: center; gap: 24rpx; padding: 24rpx; background: #fff; border-radius: 24rpx; }
.deco-qr-img { width: 160rpx; height: 160rpx; border-radius: 16rpx; flex-shrink: 0; }
.deco-qr-main { display: flex; flex-direction: column; gap: 6rpx; min-width: 0; }
.deco-qr-title { font-size: 28rpx; font-weight: 700; color: #1f2937; }
.deco-qr-desc { font-size: 22rpx; color: #8b95a6; }
.deco-loc { display: flex; align-items: center; gap: 16rpx; }
.deco-loc-campus { flex-shrink: 0; display: flex; align-items: center; gap: 6rpx; padding: 12rpx 20rpx; border-radius: 999rpx; background: #eaf7ef; color: #0a3d23; font-size: 22rpx; font-weight: 600; }
.deco-loc-pin { color: #0bbf63; font-size: 24rpx; }
.deco-loc-search { flex: 1; height: 68rpx; border-radius: 999rpx; background: #f2f4f8; display: flex; align-items: center; gap: 10rpx; padding: 0 24rpx; min-width: 0; }
.deco-marquee { display: flex; align-items: center; gap: 12rpx; padding: 16rpx 20rpx; border-radius: 16rpx; background: #fff8e8; overflow: hidden; }
.deco-marquee-icon { width: 40rpx; height: 40rpx; border-radius: 12rpx; background: #ffd43b; color: #8a5c00; font-size: 20rpx; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.deco-marquee-view { flex: 1; overflow: hidden; white-space: nowrap; }
.deco-marquee-inner { display: inline-block; white-space: nowrap; animation: deco-marquee 14s linear infinite; }
.deco-marquee-text { font-size: 22rpx; color: #8a6a1f; }
@keyframes deco-marquee { 0% { transform: translateX(100%); } 100% { transform: translateX(-100%); } }
.deco-video { width: 100%; border-radius: 20rpx; overflow: hidden; background: #1f2430; }
.deco-tabsnav { display: flex; gap: 12rpx; }
.deco-tabsnav.is-sticky { position: sticky; top: 0; z-index: 20; background: rgba(255,255,255,.96); padding: 12rpx 0; }
.deco-tabsnav-item { flex: 1; text-align: center; padding: 14rpx 0; border-radius: 14rpx; background: #f2f4f8; color: #3c4961; font-size: 24rpx; font-weight: 600; }
.deco-tabsnav-item.is-first { background: #0bbf63; color: #fff; }
.deco-ad { position: relative; width: 100%; border-radius: 20rpx; overflow: hidden; }
.deco-ad-img { width: 100%; height: 100%; }
.deco-ad-badge { position: absolute; right: 12rpx; bottom: 12rpx; padding: 2rpx 10rpx; border-radius: 8rpx; background: rgba(0,0,0,.45); color: #fff; font-size: 18rpx; }
.deco-showcase { display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: 144rpx 144rpx; gap: 12rpx; }
.deco-showcase-item { position: relative; border-radius: 16rpx; overflow: hidden; }
.deco-showcase-item.is-big { grid-row: 1 / span 2; }
.deco-showcase.is-right .is-big { grid-column: 2; grid-row: 1 / span 2; }
.deco-showcase-img { width: 100%; height: 100%; }
.deco-showcase-label { position: absolute; left: 12rpx; bottom: 12rpx; padding: 2rpx 10rpx; border-radius: 8rpx; background: rgba(0,0,0,.35); color: #fff; font-size: 20rpx; }
.deco-notice { display: flex; align-items: flex-start; gap: 14rpx; padding: 20rpx 24rpx; border-radius: 18rpx; }
.deco-notice.tone-warning { background: #fff2e5; color: #8a4b00; }
.deco-notice.tone-info { background: #eaf2ff; color: #1e3a8a; }
.deco-notice.tone-success { background: #eaf7ef; color: #0a3d23; }
.deco-notice.tone-normal { background: #f4f6fa; color: #3c4961; }
.deco-notice-icon { font-size: 24rpx; font-weight: 800; line-height: 1.4; }
.deco-notice-main { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-notice-title { font-size: 26rpx; font-weight: 700; }
.deco-notice-content { font-size: 22rpx; opacity: .85; }
.deco-hot-tag { display: inline-flex; align-items: center; gap: 6rpx; padding: 8rpx 22rpx; border-radius: 999rpx; background: #f2f4f8; color: #3c4961; font-size: 22rpx; }
.deco-hot-badge { font-size: 16rpx; font-weight: 800; color: #fff; background: #ff5964; border-radius: 6rpx; padding: 0 6rpx; }
.deco-titlebar { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.deco-titlebar-main { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-titlebar-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-titlebar-sub { font-size: 22rpx; color: #8b95a6; }
.deco-titlebar-more { flex-shrink: 0; font-size: 22rpx; color: #0bbf63; font-weight: 600; }
.deco-tiles { display: grid; grid-template-columns: 1fr 1fr; grid-auto-rows: 160rpx; }
.deco-tiles.layout-three { grid-template-columns: repeat(3, minmax(0, 1fr)); grid-auto-rows: auto; }
.deco-tile { position: relative; overflow: hidden; background: #eef2f9; }
.deco-tile-img { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
.deco-tile-mask { position: absolute; left: 0; right: 0; bottom: 0; padding: 16rpx; display: flex; flex-direction: column; gap: 4rpx; background: linear-gradient(180deg, rgba(0,0,0,0) 20%, rgba(0,0,0,.55)); }
.deco-tile-tag { align-self: flex-start; padding: 0 10rpx; border-radius: 8rpx; font-size: 18rpx; font-weight: 700; margin-bottom: 4rpx; }
.deco-tile-title { font-weight: 700; }
.deco-tile-sub { opacity: .95; }
.deco-popup-mask { position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 999; background: rgba(10,20,15,.55); display: flex; align-items: center; justify-content: center; }
.deco-popup { position: relative; background: #fff; overflow: hidden; box-shadow: 0 24rpx 60rpx rgba(0,0,0,.2); }
.deco-popup-img { width: 100%; height: 320rpx; }
.deco-popup-body { padding: 28rpx 32rpx 32rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; text-align: center; }
.deco-popup-title { font-size: 34rpx; font-weight: 800; color: #1f2937; }
.deco-popup-content { font-size: 26rpx; color: #7a859b; line-height: 1.6; }
.deco-popup-btn { margin-top: 8rpx; padding: 16rpx 56rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 28rpx; font-weight: 700; }
.deco-popup-close { position: absolute; top: 16rpx; right: 16rpx; width: 48rpx; height: 48rpx; border-radius: 999rpx; background: rgba(0,0,0,.35); color: #fff; font-size: 32rpx; line-height: 44rpx; text-align: center; }
/* 社区话题模板：今日话题 / 分类宫格 / 校园热榜 */
.deco-topic { position: relative; width: 100%; overflow: hidden; background: #23302a; }
.deco-topic-img { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
.deco-topic-fallback { background: linear-gradient(135deg, #2f4a3c, #16251d); }
.deco-topic-mask { position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: linear-gradient(180deg, rgba(0,0,0,.15) 0%, rgba(0,0,0,.08) 45%, rgba(0,0,0,.62) 100%); }
.deco-topic-top { position: absolute; top: 24rpx; left: 24rpx; right: 24rpx; display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.deco-topic-tag { display: flex; align-items: center; gap: 8rpx; padding: 8rpx 20rpx; border-radius: 999rpx; background: rgba(255,255,255,.92); color: #1f2937; font-size: 22rpx; font-weight: 700; }
.deco-topic-dot { width: 12rpx; height: 12rpx; border-radius: 999rpx; background: #ff4d3d; }
.deco-topic-hot { padding: 8rpx 18rpx; border-radius: 999rpx; background: #ff6b3d; color: #fff; font-size: 22rpx; font-weight: 700; }
.deco-topic-bottom { position: absolute; left: 26rpx; right: 24rpx; bottom: 26rpx; display: flex; flex-direction: column; gap: 14rpx; }
.deco-topic-title { color: #fff; font-size: 44rpx; font-weight: 800; line-height: 1.32; white-space: pre-line; text-shadow: 0 4rpx 18rpx rgba(0,0,0,.4); }
.deco-topic-people { display: flex; align-items: center; gap: 12rpx; }
.deco-topic-sub { padding: 4rpx 14rpx; border-radius: 999rpx; background: rgba(0,0,0,.3); color: rgba(255,255,255,.92); font-size: 20rpx; }
.deco-topic-avatars { display: flex; align-items: center; padding-left: 12rpx; }
.deco-topic-avatar { width: 44rpx; height: 44rpx; border-radius: 999rpx; border: 3rpx solid rgba(255,255,255,.92); margin-left: -12rpx; background: #cfe3d6; }
.deco-topic-avatar-fallback { display: flex; align-items: center; justify-content: center; color: #5b719a; font-size: 18rpx; background: linear-gradient(135deg, #dde8fa, #c9daf6); }
.deco-catgrid { display: grid; gap: 18rpx 8rpx; padding: 8rpx 4rpx; }
.deco-catgrid-item { display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.deco-catgrid-tile { position: relative; display: flex; align-items: center; justify-content: center; box-shadow: 0 8rpx 18rpx rgba(15,25,20,.08); }
.deco-catgrid-img { width: 56rpx; height: 56rpx; }
.deco-catgrid-mark { color: #fff; font-size: 40rpx; font-weight: 800; }
.deco-catgrid-count { position: absolute; left: 10rpx; bottom: 6rpx; color: rgba(255,255,255,.9); font-size: 18rpx; font-weight: 600; }
.deco-catgrid-label { font-size: 22rpx; font-weight: 500; }
.deco-hotlist { background: #fff; border-radius: 24rpx; padding: 24rpx 26rpx 10rpx; }
.deco-hotlist-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; margin-bottom: 6rpx; }
.deco-hotlist-title-wrap { display: flex; align-items: center; gap: 8rpx; }
.deco-hotlist-fire { font-size: 30rpx; }
.deco-hotlist-title { font-size: 30rpx; font-weight: 800; color: #1f2937; }
.deco-hotlist-more { font-size: 22rpx; color: #98a2b3; }
.deco-hotlist-row { display: flex; align-items: center; gap: 16rpx; padding: 22rpx 0; border-top: 1rpx solid #f4f5f7; }
.deco-hotlist-row.is-first { border-top: 0; }
.deco-hotlist-rank { flex-shrink: 0; width: 34rpx; text-align: center; font-size: 30rpx; font-weight: 800; }
.deco-hotlist-name { flex: 1; min-width: 0; font-size: 26rpx; color: #1f2937; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-hotlist-tag { flex-shrink: 0; padding: 2rpx 10rpx; border-radius: 6rpx; font-size: 18rpx; font-weight: 700; }
.deco-hotlist-tag.tone-red { background: #ffe9e8; color: #ff3b30; }
.deco-hotlist-tag.tone-green { background: #e6f8ec; color: #0bbf63; }
.deco-hotlist-tag.tone-purple { background: #f1eaff; color: #8b5cf6; }
.deco-hotlist-tag.tone-gray { background: #f0f2f5; color: #8a919c; }
.deco-hotlist-heat { flex-shrink: 0; font-size: 22rpx; color: #98a2b3; }

/* 首页核心区块（brand/point/recommendation/product_section/trust） */
.deco-brand { display: flex; align-items: center; gap: 18rpx; padding: 8rpx 4rpx; }
.deco-brand-logo { width: 76rpx; height: 76rpx; border-radius: 20rpx; background: linear-gradient(135deg,#0bbf63,#0a9d54); color: #fff; font-size: 34rpx; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.deco-brand-logo-img { width: 76rpx; height: 76rpx; border-radius: 20rpx; flex-shrink: 0; }
.deco-brand-main { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-brand-name { font-size: 34rpx; font-weight: 800; color: #1f2937; }
.deco-brand-caption { font-size: 20rpx; letter-spacing: 2rpx; color: #9aa5b8; }
.deco-point { background: linear-gradient(135deg,#0bbf63,#0a9d54); border-radius: 24rpx; padding: 28rpx 30rpx; color: #fff; }
.deco-point-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.deco-point-left { display: flex; flex-direction: column; gap: 6rpx; min-width: 0; }
.deco-point-label { font-size: 26rpx; font-weight: 700; }
.deco-point-tip { font-size: 20rpx; opacity: .85; }
.deco-point-num { font-size: 30rpx; font-weight: 800; margin-top: 4rpx; }
.deco-point-btn.signed { background: rgba(255,255,255,.12); opacity: .7; }
.deco-point-btn { flex-shrink: 0; padding: 12rpx 26rpx; border-radius: 999rpx; background: rgba(255,255,255,.22); font-size: 24rpx; font-weight: 600; }
.deco-reco { display: flex; flex-direction: column; gap: 10rpx; }
.deco-reco-section-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-reco-section-subtitle { font-size: 22rpx; color: #8b95a6; }
.deco-reco-card { position: relative; overflow: hidden; display: flex; gap: 18rpx; background: #fff; border-radius: 22rpx; padding: 24rpx; box-shadow: 0 6rpx 20rpx rgba(15,30,20,.06); }
.deco-reco-bg { position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: .25; }
.deco-reco-icon-img { width: 64rpx; height: 64rpx; border-radius: 18rpx; flex-shrink: 0; }
.deco-reco-icon { width: 64rpx; height: 64rpx; border-radius: 18rpx; background: #eaf7ef; color: #0a9d54; font-size: 30rpx; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.deco-reco-main { display: flex; flex-direction: column; gap: 8rpx; min-width: 0; flex: 1; }
.deco-reco-title-row { display: flex; align-items: center; gap: 10rpx; }
.deco-reco-title { font-size: 28rpx; font-weight: 700; color: #1f2937; }
.deco-reco-tag { padding: 2rpx 12rpx; border-radius: 8rpx; background: #fff2e5; color: #d96b1a; font-size: 20rpx; }
.deco-reco-desc { font-size: 22rpx; color: #7a859b; line-height: 1.5; }
.deco-reco-meta { display: flex; align-items: center; gap: 16rpx; }
.deco-reco-reward { font-size: 24rpx; font-weight: 700; color: #ff5964; }
.deco-reco-time { font-size: 20rpx; color: #9aa5b8; }
.deco-section { display: flex; flex-direction: column; gap: 14rpx; }
.deco-section-head { display: flex; flex-direction: column; gap: 4rpx; }
.deco-section-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-section-subtitle { font-size: 22rpx; color: #8b95a6; }
.deco-section-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 16rpx; }
.deco-section-card { position: relative; border-radius: 20rpx; padding: 24rpx; min-height: 160rpx; display: flex; flex-direction: column; justify-content: flex-end; gap: 6rpx; overflow: hidden; }
.deco-section-card.tone-blue { background: linear-gradient(135deg,#e8f1ff,#d4e4ff); }
.deco-section-card.tone-warm { background: linear-gradient(135deg,#fff3e6,#ffe4cc); }
.deco-section-card.tone-green { background: linear-gradient(135deg,#e7f9ef,#ccf0dd); }
.deco-section-card.tone-orange { background: linear-gradient(135deg,#fff2e5,#ffd9b8); }
.deco-section-card-img { position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: .35; }
.deco-section-card-eyebrow { font-size: 20rpx; color: #6b7893; }
.deco-section-card-title { font-size: 28rpx; font-weight: 700; color: #1f2937; }
.deco-section-card-price { font-size: 24rpx; font-weight: 700; color: #ff5964; }
.deco-trust { position: relative; overflow: hidden; display: flex; align-items: center; gap: 16rpx; background: #f4f6fa; border-radius: 20rpx; padding: 24rpx 26rpx; }
.deco-trust-bg { position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: .2; }
.deco-trust-icon { width: 56rpx; height: 56rpx; border-radius: 14rpx; flex-shrink: 0; }
.deco-trust-main { display: flex; flex-direction: column; gap: 6rpx; min-width: 0; flex: 1; }
.deco-trust-title { font-size: 26rpx; font-weight: 700; color: #1f2937; }
.deco-trust-desc { font-size: 22rpx; color: #7a859b; line-height: 1.5; }
.deco-trust-arrow { font-size: 32rpx; color: #9aa5b8; flex-shrink: 0; }

/* 社区装修：身份卡 / 圈子 / 搭子 / 接单者 / 服务宫格 */
.deco-identity { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; border-radius: 24rpx; padding: 28rpx 30rpx; color: #fff; overflow: hidden; box-shadow: 0 12rpx 30rpx rgba(30,79,191,.18); }
.deco-identity-main { display: flex; flex-direction: column; gap: 8rpx; min-width: 0; }
.deco-identity-school { font-size: 34rpx; font-weight: 800; line-height: 1.3; }
.deco-identity-meta { display: flex; align-items: center; gap: 12rpx; font-size: 22rpx; opacity: .9; }
.deco-identity-role { padding: 2rpx 12rpx; border-radius: 999rpx; background: rgba(255,255,255,.2); font-size: 20rpx; }
.deco-identity-switch { flex-shrink: 0; padding: 8rpx 18rpx; border-radius: 999rpx; background: rgba(255,255,255,.18); font-size: 22rpx; }

.deco-circles { background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx 20rpx; }
.deco-circles-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 0 4rpx 16rpx; }
.deco-circles-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-circles-more { font-size: 22rpx; color: #98a2b3; }
.deco-circles-scroll { width: 100%; }
.deco-circles-track { display: flex; gap: 16rpx; padding-bottom: 4rpx; }
.deco-circles-grid { display: grid; gap: 16rpx; }
.deco-circle { flex: 0 0 190rpx; border-radius: 18rpx; background: #f7f8fa; overflow: hidden; }
.deco-circles-grid .deco-circle { flex: none; }
.deco-circle-cover { width: 100%; height: 132rpx; display: block; }
.deco-circle-fallback { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg,#e8f1ff,#d4e4ff); color: #2f67df; font-size: 44rpx; font-weight: 800; }
.deco-circle-body { display: flex; flex-direction: column; gap: 4rpx; padding: 12rpx 14rpx 14rpx; }
.deco-circle-name { font-size: 24rpx; font-weight: 700; color: #1f2937; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-circle-members { font-size: 20rpx; color: #8b95a6; }
.deco-circle-join { align-self: flex-start; margin-top: 6rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background: #eaf1ff; color: #2f67df; font-size: 20rpx; font-weight: 600; }
.deco-circle-join.joined { background: #eef0f4; color: #8a919c; }

.deco-teamup { background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx 20rpx; }
.deco-teamup-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16rpx; padding: 0 4rpx 16rpx; }
.deco-teamup-head-main { display: flex; flex-direction: column; gap: 4rpx; }
.deco-teamup-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-teamup-subtitle { font-size: 22rpx; color: #8b95a6; }
.deco-teamup-more { flex-shrink: 0; font-size: 22rpx; color: #98a2b3; }
.deco-teamup-scroll { width: 100%; }
.deco-teamup-track { display: flex; gap: 16rpx; padding-bottom: 4rpx; }
.deco-teamup-card { flex: 0 0 280rpx; border-radius: 18rpx; border: 1rpx solid #eef0f3; background: #fff; overflow: hidden; }
.deco-teamup-cover { width: 100%; height: 150rpx; display: block; }
.deco-teamup-cover-fallback { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg,#e7f9ef,#ccf0dd); color: #0a9d54; font-size: 40rpx; font-weight: 800; }
.deco-teamup-body { display: flex; flex-direction: column; gap: 8rpx; padding: 14rpx 16rpx 16rpx; }
.deco-teamup-name { font-size: 26rpx; font-weight: 700; color: #1f2937; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-teamup-tags { display: flex; align-items: center; gap: 8rpx; }
.deco-teamup-tag { padding: 2rpx 10rpx; border-radius: 6rpx; background: #eaf1ff; color: #2f67df; font-size: 18rpx; }
.deco-teamup-count { font-size: 20rpx; color: #8b95a6; }
.deco-teamup-bar { height: 6rpx; border-radius: 999rpx; background: #eef0f4; overflow: hidden; }
.deco-teamup-bar-inner { height: 100%; border-radius: 999rpx; background: #0bbf63; }
.deco-teamup-deadline { font-size: 20rpx; color: #b07a2b; }

.deco-providers { background: #fff; border-radius: 24rpx; padding: 24rpx 26rpx 6rpx; }
.deco-providers-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-providers-subtitle { display: block; margin-top: 4rpx; font-size: 22rpx; color: #8b95a6; }
.deco-provider { display: flex; align-items: center; gap: 18rpx; padding: 22rpx 0; border-top: 1rpx solid #f4f5f7; }
.deco-provider.is-first { margin-top: 12rpx; border-top: 0; }
.deco-provider-avatar { width: 76rpx; height: 76rpx; border-radius: 999rpx; flex-shrink: 0; background: #eef0f4; }
.deco-provider-avatar-fallback { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg,#e8f1ff,#d4e4ff); color: #2f67df; font-size: 28rpx; font-weight: 800; }
.deco-provider-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.deco-provider-row { display: flex; align-items: center; gap: 12rpx; }
.deco-provider-name { font-size: 28rpx; font-weight: 700; color: #1f2937; }
.deco-provider-price { font-size: 24rpx; font-weight: 700; color: #ff5964; }
.deco-provider-meta { font-size: 20rpx; color: #8b95a6; }
.deco-provider-badges { display: flex; flex-wrap: wrap; gap: 6rpx; margin-top: 2rpx; }
.deco-provider-badge { padding: 2rpx 10rpx; border-radius: 6rpx; background: #eaf7ef; color: #0a9d54; font-size: 18rpx; }
.deco-provider-cta { flex-shrink: 0; padding: 8rpx 18rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 20rpx; font-weight: 700; }

.deco-service { background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx 20rpx; }
.deco-service-title { display: block; padding: 0 4rpx 16rpx; font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-service-grid { display: grid; gap: 20rpx 8rpx; }
.deco-service-item { display: flex; flex-direction: column; align-items: center; gap: 6rpx; }
.deco-service-icon { display: flex; align-items: center; justify-content: center; border-radius: 28rpx; overflow: hidden; }
.deco-service-icon-img { width: 60%; height: 60%; }
.deco-service-mark { color: #fff; font-size: 36rpx; font-weight: 800; }
.deco-service-label { font-size: 22rpx; font-weight: 600; color: #1f2937; text-align: center; }
.deco-service-note { font-size: 18rpx; color: #9aa5b8; text-align: center; }
.deco-service-icon.tone-green { background: linear-gradient(160deg,#3ddc84,#16b85c); }
.deco-service-icon.tone-blue { background: linear-gradient(160deg,#6fb0ff,#3b82f6); }
.deco-service-icon.tone-orange { background: linear-gradient(160deg,#ffb05c,#ff8a3d); }
.deco-service-icon.tone-violet { background: linear-gradient(160deg,#b78bff,#8b5cf6); }
.deco-service-icon.tone-pink { background: linear-gradient(160deg,#ff9bb8,#ff6b95); }
.deco-service-icon.tone-cyan { background: linear-gradient(160deg,#5ee0d5,#12a59b); }

/* P1：双层筛选 / 创作者 / 认证列表 / 场景发布 / 价格卡 / 数据格 */
.deco-channels { background: #fff; border-radius: 24rpx; padding: 4rpx 24rpx 18rpx; }
.deco-channels-primary { width: 100%; }
.deco-channels-primary-track { display: flex; gap: 40rpx; border-bottom: 1rpx solid #f0f2f5; }
.deco-channel { position: relative; display: flex; flex-direction: column; align-items: center; padding: 24rpx 0 20rpx; font-size: 26rpx; color: #8b95a6; white-space: nowrap; }
.deco-channel.active { color: #1f2937; font-weight: 800; }
.deco-channel-line { position: absolute; left: 50%; bottom: 0; width: 36rpx; height: 6rpx; border-radius: 999rpx; background: #2f6bff; transform: translateX(-50%); }
.deco-channels-secondary { width: 100%; margin-top: 16rpx; }
.deco-channels-secondary-track { display: flex; gap: 12rpx; }
.deco-chip { flex-shrink: 0; padding: 6rpx 18rpx; border-radius: 999rpx; background: #f5f6f8; color: #6b7280; font-size: 19rpx; }
.deco-chip.active { background: #eaf1ff; color: #2f67df; font-weight: 700; }

.deco-creators { background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx 20rpx; }
.deco-creators-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16rpx; padding: 0 4rpx 16rpx; }
.deco-creators-head-main { display: flex; flex-direction: column; gap: 4rpx; }
.deco-creators-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-creators-subtitle { font-size: 22rpx; color: #8b95a6; }
.deco-creators-more { flex-shrink: 0; font-size: 22rpx; color: #98a2b3; }
.deco-creators-scroll { width: 100%; }
.deco-creators-track { display: flex; gap: 16rpx; padding-bottom: 4rpx; }
.deco-creator { flex: 0 0 200rpx; display: flex; flex-direction: column; align-items: center; gap: 4rpx; padding: 20rpx 12rpx 18rpx; border-radius: 18rpx; background: #f8f9fb; }
.deco-creator-avatar { width: 88rpx; height: 88rpx; border-radius: 999rpx; background: #e9edf5; }
.deco-creator-avatar-fallback { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg,#e8f1ff,#d4e4ff); color: #2f67df; font-size: 32rpx; font-weight: 800; }
.deco-creator-name { max-width: 100%; font-size: 24rpx; font-weight: 700; color: #1f2937; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-creator-meta { max-width: 100%; font-size: 18rpx; color: #8b95a6; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-creator-followers { font-size: 18rpx; color: #9aa5b8; }
.deco-creator-follow { margin-top: 6rpx; padding: 4rpx 20rpx; border-radius: 999rpx; background: #eaf1ff; color: #2f67df; font-size: 19rpx; font-weight: 700; }
.deco-creator-follow.followed { background: #eef0f4; color: #8a919c; }

.deco-certs { background: #fff; border-radius: 24rpx; padding: 24rpx 26rpx 6rpx; }
.deco-certs-title { display: block; font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-cert { display: flex; align-items: center; gap: 18rpx; padding: 20rpx 0; border-top: 1rpx solid #f4f5f7; }
.deco-cert.is-first { margin-top: 12rpx; border-top: 0; }
.deco-cert-icon { width: 64rpx; height: 64rpx; border-radius: 16rpx; display: flex; align-items: center; justify-content: center; font-size: 24rpx; font-weight: 800; flex-shrink: 0; }
.deco-cert-icon.tone-blue { background: #eaf1ff; color: #2f67df; }
.deco-cert-icon.tone-green { background: #eaf7ef; color: #0a9d54; }
.deco-cert-icon.tone-orange { background: #fff2e6; color: #d97706; }
.deco-cert-icon.tone-violet { background: #f1ecff; color: #7a5cff; }
.deco-cert-icon.tone-pink { background: #ffecf2; color: #e2517a; }
.deco-cert-icon.tone-cyan { background: #e6f8f6; color: #0e9488; }
.deco-cert-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4rpx; }
.deco-cert-label { font-size: 26rpx; font-weight: 700; color: #1f2937; }
.deco-cert-desc { font-size: 20rpx; color: #8b95a6; }
.deco-cert-status { flex-shrink: 0; font-size: 20rpx; color: #b6bec9; }
.deco-cert-status.actionable { color: #2f67df; font-weight: 600; }

.deco-publish { background: #fff; border-radius: 24rpx; padding: 24rpx 22rpx 22rpx; }
.deco-publish-title { display: block; font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-publish-subtitle { display: block; margin-top: 4rpx; font-size: 22rpx; color: #8b95a6; }
.deco-publish-grid { display: grid; gap: 16rpx; margin-top: 16rpx; }
.deco-publish-card { display: flex; align-items: center; gap: 14rpx; padding: 18rpx; border-radius: 18rpx; }
.deco-publish-card.tone-blue { background: linear-gradient(135deg,#eaf1ff,#dce8ff); }
.deco-publish-card.tone-green { background: linear-gradient(135deg,#e9f9f0,#d8f3e3); }
.deco-publish-card.tone-orange { background: linear-gradient(135deg,#fff2e6,#ffe7d1); }
.deco-publish-card.tone-violet { background: linear-gradient(135deg,#f1ecff,#e7deff); }
.deco-publish-card.tone-pink { background: linear-gradient(135deg,#ffecf2,#ffdde8); }
.deco-publish-card.tone-cyan { background: linear-gradient(135deg,#e6f8f6,#d5f2ef); }
.deco-publish-icon { width: 60rpx; height: 60rpx; border-radius: 16rpx; background: #fff; display: flex; align-items: center; justify-content: center; font-size: 24rpx; font-weight: 800; flex-shrink: 0; }
.deco-publish-card.tone-blue .deco-publish-icon { color: #2f67df; }
.deco-publish-card.tone-green .deco-publish-icon { color: #0a9d54; }
.deco-publish-card.tone-orange .deco-publish-icon { color: #d97706; }
.deco-publish-card.tone-violet .deco-publish-icon { color: #7a5cff; }
.deco-publish-card.tone-pink .deco-publish-icon { color: #e2517a; }
.deco-publish-card.tone-cyan .deco-publish-icon { color: #0e9488; }
.deco-publish-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2rpx; }
.deco-publish-label { font-size: 24rpx; font-weight: 700; color: #1f2937; }
.deco-publish-desc { font-size: 18rpx; color: #6b7280; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.deco-publish-badge { font-size: 16rpx; color: #d97706; }

.deco-prices { background: #fff; border-radius: 24rpx; padding: 24rpx 20rpx 20rpx; }
.deco-prices-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16rpx; padding: 0 4rpx 16rpx; }
.deco-prices-head-main { display: flex; flex-direction: column; gap: 4rpx; }
.deco-prices-title { font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-prices-subtitle { font-size: 22rpx; color: #8b95a6; }
.deco-prices-more { flex-shrink: 0; font-size: 22rpx; color: #98a2b3; }
.deco-prices-scroll { width: 100%; }
.deco-prices-track { display: flex; gap: 16rpx; padding-bottom: 4rpx; }
.deco-price-card { flex: 0 0 300rpx; display: flex; flex-direction: column; padding: 18rpx 20rpx 20rpx; border: 1rpx solid #eef0f3; border-radius: 18rpx; background: #fff; }
.deco-price-cover { width: 100%; height: 120rpx; border-radius: 12rpx; margin-bottom: 10rpx; background: #f2f4f7; }
.deco-price-head { display: flex; align-items: center; justify-content: space-between; gap: 8rpx; }
.deco-price-name { font-size: 24rpx; font-weight: 700; color: #1f2937; }
.deco-price-tag { padding: 2rpx 10rpx; border-radius: 6rpx; background: #fff0e6; color: #d97706; font-size: 16rpx; }
.deco-price-value { display: flex; align-items: baseline; gap: 4rpx; margin-top: 10rpx; }
.deco-price-amount { font-size: 40rpx; font-weight: 800; color: #ff5964; }
.deco-price-unit { font-size: 18rpx; color: #9aa5b8; }
.deco-price-desc { min-height: 40rpx; margin-top: 6rpx; font-size: 18rpx; color: #8b95a6; line-height: 1.45; }
.deco-price-cta { align-self: flex-start; margin-top: 10rpx; padding: 6rpx 20rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 18rpx; font-weight: 700; }

.deco-stats { display: grid; gap: 10rpx; background: #fff; border-radius: 24rpx; padding: 28rpx 16rpx; }
.deco-stat { display: flex; flex-direction: column; align-items: center; gap: 2rpx; }
.deco-stat-value { display: flex; align-items: baseline; gap: 2rpx; }
.deco-stat-number { font-size: 38rpx; font-weight: 800; color: #1f2937; }
.deco-stat-unit { font-size: 18rpx; color: #8b95a6; }
.deco-stat-label { font-size: 20rpx; color: #6b7280; }

/* P2：帖子增强 / 报名进度 / 徽章组 / 邀请好友 */
.deco-post-pin { padding: 2rpx 10rpx; border-radius: 999rpx; background: #ffedef; color: #ff5964; font-size: 18rpx; }
.deco-post-cta { margin-left: auto; padding: 4rpx 16rpx; border-radius: 999rpx; background: #eaf7ef; color: #0a9d54; font-size: 20rpx; font-weight: 700; }

.deco-joins { background: #fff; border-radius: 24rpx; padding: 24rpx 26rpx 8rpx; }
.deco-joins-title { display: block; font-size: 32rpx; font-weight: 800; color: #1f2937; }
.deco-join { padding: 20rpx 0; border-top: 1rpx solid #f4f5f7; }
.deco-join.is-first { margin-top: 12rpx; border-top: 0; }
.deco-join-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.deco-join-label { font-size: 26rpx; font-weight: 700; color: #1f2937; }
.deco-join-count { font-size: 22rpx; font-weight: 700; color: #2f67df; }
.deco-join-bar { height: 8rpx; margin-top: 10rpx; border-radius: 999rpx; background: #eef0f4; overflow: hidden; }
.deco-join-bar-inner { height: 100%; border-radius: 999rpx; background: linear-gradient(90deg,#3ddc84,#0bbf63); }
.deco-join-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 8rpx; }
.deco-join-deadline { font-size: 20rpx; color: #b07a2b; }
.deco-join-remain { font-size: 20rpx; font-weight: 700; color: #0a9d54; }
.deco-join-action { margin-left: auto; padding: 4rpx 20rpx; border-radius: 999rpx; background: #0bbf63; color: #fff; font-size: 20rpx; font-weight: 700; }
.deco-join-action.joined { background: #eaf7ef; color: #0a9d54; }
.deco-join-action.disabled { background: #e3e8ef; color: #9aa5b8; }

.deco-badges { background: #fff; border-radius: 24rpx; padding: 24rpx 26rpx; }
.deco-badges-title { display: block; margin-bottom: 12rpx; font-size: 26rpx; font-weight: 800; color: #1f2937; }
.deco-badges-list { display: flex; flex-wrap: wrap; gap: 12rpx; }
.deco-badge-item { padding: 6rpx 18rpx; border-radius: 999rpx; font-size: 20rpx; font-weight: 700; }
.deco-badge-item.tone-green { background: #eaf7ef; color: #0a9d54; }
.deco-badge-item.tone-blue { background: #eaf1ff; color: #2f67df; }
.deco-badge-item.tone-orange { background: #fff2e6; color: #d97706; }
.deco-badge-item.tone-violet { background: #f1ecff; color: #7a5cff; }
.deco-badge-item.tone-pink { background: #ffecf2; color: #e2517a; }
.deco-badge-item.tone-cyan { background: #e6f8f6; color: #0e9488; }

.deco-invite { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 28rpx 30rpx; border-radius: 24rpx; color: #fff; overflow: hidden; }
.deco-invite-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6rpx; }
.deco-invite-title { font-size: 34rpx; font-weight: 800; }
.deco-invite-subtitle { font-size: 22rpx; opacity: .9; }
.deco-invite-reward { align-self: flex-start; margin-top: 6rpx; padding: 4rpx 14rpx; border-radius: 999rpx; background: rgba(255,255,255,.18); font-size: 18rpx; }
.deco-invite-btn { flex-shrink: 0; padding: 10rpx 24rpx; border-radius: 999rpx; background: #fff; color: #2f67df; font-size: 22rpx; font-weight: 800; }

/* 蓝狐校园首屏：校园背景 + 吉祥物 + 3D 标题 + 四宫格服务菜单 */
.deco-hero { position: relative; width: 100%; overflow: hidden; background: #9FD4FF; }
.deco-hero-bg { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
.deco-hero-shade {
  position: absolute; top: 0; left: 0; right: 0; bottom: 0;
  background: linear-gradient(180deg, rgba(28,112,220,.34) 0%, rgba(80,170,255,.12) 28%, rgba(255,255,255,0) 52%, rgba(232,246,255,.9) 92%, #EAF7FF 100%);
}
.deco-hero-bokeh { position: absolute; border-radius: 50%; opacity: .55; }
.deco-hero-bokeh.b1 { left: -80rpx; top: 240rpx; width: 300rpx; height: 300rpx; background: rgba(255,255,255,.55); }
.deco-hero-bokeh.b2 { right: -100rpx; top: 140rpx; width: 360rpx; height: 360rpx; background: rgba(165,220,255,.55); }
.deco-hero-bokeh.b3 { left: 50%; margin-left: -120rpx; top: 60rpx; width: 240rpx; height: 240rpx; background: rgba(255,255,255,.35); }

.deco-hero-brand { position: absolute; left: 32rpx; right: 32rpx; top: 104rpx; z-index: 7; display: flex; align-items: center; gap: 14rpx; }
.deco-hero-mini { font-size: 28rpx; font-weight: 800; color: #fff; letter-spacing: .06em; text-shadow: 0 2rpx 8rpx rgba(10,60,140,.35); }
.deco-hero-loc { padding: 6rpx 18rpx; border-radius: 999rpx; background: rgba(255,255,255,.55); font-size: 22rpx; font-weight: 600; color: #17406F; }
.deco-hero-scan { margin-left: auto; width: 56rpx; height: 56rpx; border-radius: 50%; background: rgba(255,255,255,.72); color: #1E5AFF; font-size: 28rpx; display: flex; align-items: center; justify-content: center; }

.deco-hero-call {
  position: absolute; right: 28rpx; top: 436rpx; z-index: 8; width: 148rpx; height: 176rpx;
  border-radius: 40rpx; background: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8rpx;
  box-shadow: 0 28rpx 60rpx rgba(20,80,160,.22), 0 0 0 2rpx rgba(47,107,255,.06);
}
.deco-hero-call-ic {
  width: 68rpx; height: 68rpx; border-radius: 50%; background: linear-gradient(180deg,#42D98B,#0FBF6A);
  color: #fff; font-size: 30rpx; display: flex; align-items: center; justify-content: center;
  box-shadow: 0 12rpx 28rpx rgba(15,191,106,.35);
}
.deco-hero-call-time { font-size: 24rpx; font-weight: 800; color: #123A6B; }
.deco-hero-call-label { font-size: 16rpx; color: #9AAEC4; }

.deco-hero-title { position: absolute; left: 0; right: 0; top: 184rpx; z-index: 6; display: flex; flex-direction: column; align-items: center; }
.deco-hero-3d {
  font-size: 120rpx; line-height: 1.05; font-weight: 900; letter-spacing: .04em; color: #FFD84D;
  -webkit-text-stroke: 11rpx #1746D6; paint-order: stroke fill;
  text-shadow: 0 8rpx 0 #2F6BFF, 0 16rpx 0 #0B41D8, 0 26rpx 0 rgba(9,44,150,.35), 0 36rpx 48rpx rgba(11,65,216,.28);
}
.deco-hero-ribbon {
  margin-top: 14rpx; height: 64rpx; padding: 0 52rpx; border-radius: 14rpx;
  background: linear-gradient(180deg,#5A9BFF 0%,#1E5AFF 55%,#0B41D8 100%);
  color: #fff; font-size: 26rpx; font-weight: 700; letter-spacing: .08em;
  display: flex; align-items: center; justify-content: center;
  box-shadow: 0 14rpx 0 rgba(9,44,150,.18), 0 24rpx 44rpx rgba(11,65,216,.28), inset 0 2rpx 0 rgba(255,255,255,.35);
}
.deco-hero-tagline { display: flex; align-items: center; gap: 10rpx; margin-top: 18rpx; font-size: 22rpx; font-weight: 700; letter-spacing: .14em; color: #2F6BFF; text-shadow: 0 2rpx 0 rgba(255,255,255,.9); }
.deco-hero-tagline-star { font-size: 18rpx; color: #FFC93C; }

.deco-hero-mascot {
  position: absolute; left: 50%; bottom: 224rpx; transform: translateX(-50%);
  width: 524rpx; height: 584rpx; z-index: 4;
  -webkit-mask-image: radial-gradient(ellipse 68% 62% at 50% 42%, #000 56%, transparent 82%);
  mask-image: radial-gradient(ellipse 68% 62% at 50% 42%, #000 56%, transparent 82%);
}
.deco-hero-prop { position: absolute; z-index: 5; border-radius: 28rpx; box-shadow: 0 20rpx 40rpx rgba(20,80,160,.22); }
.deco-hero-prop.tea { left: 60rpx; bottom: 376rpx; width: 96rpx; height: 116rpx; transform: rotate(-8deg); }
.deco-hero-prop.bag { right: 52rpx; bottom: 380rpx; width: 104rpx; height: 116rpx; transform: rotate(7deg); }

.deco-hero-services {
  position: absolute; left: 24rpx; right: 24rpx; bottom: 24rpx; z-index: 7;
  display: flex; gap: 12rpx; padding: 12rpx; border-radius: 44rpx;
  background: rgba(255,255,255,.38); border: 2rpx solid rgba(255,255,255,.7);
  box-shadow: 0 32rpx 68rpx rgba(20,80,160,.16), inset 0 2rpx 0 rgba(255,255,255,.6);
}
.deco-hero-svc {
  flex: 1; min-width: 0; height: 276rpx; border-radius: 34rpx; overflow: hidden;
  display: flex; flex-direction: column; align-items: center; padding: 18rpx 10rpx 14rpx;
  background: linear-gradient(180deg,#FFFFFF 0%,#ECF6FF 100%);
  border: 2rpx solid rgba(255,255,255,.95); box-shadow: 0 16rpx 36rpx rgba(20,80,160,.1);
}
.deco-hero-svc-ic {
  width: 116rpx; height: 116rpx; border-radius: 36rpx; overflow: hidden; flex: none;
  display: flex; align-items: center; justify-content: center;
  background: #E6F2FF; box-shadow: 0 12rpx 28rpx rgba(47,107,255,.18), inset 0 2rpx 0 rgba(255,255,255,.45);
}
.deco-hero-svc-img { width: 100%; height: 100%; }
.deco-hero-svc-mark { font-size: 44rpx; font-weight: 800; color: #1E5AFF; }
.deco-hero-svc-label { margin-top: 12rpx; font-size: 24rpx; font-weight: 800; color: #1B3A6B; white-space: nowrap; }
.deco-hero-svc-sub { margin-top: 2rpx; font-size: 16rpx; font-weight: 600; color: #8CA3BC; white-space: nowrap; transform: scale(.92); }
.deco-hero-svc-go {
  margin-top: auto; width: 100%; height: 46rpx; border-radius: 24rpx;
  display: flex; align-items: center; justify-content: center; gap: 6rpx;
  color: #fff; font-size: 16rpx; font-weight: 800; letter-spacing: .1em;
}
.deco-hero-svc-arrow { font-size: 20rpx; line-height: 1; }
.deco-hero-svc.tone-blue .deco-hero-svc-ic { background: linear-gradient(158deg,#8FC2FF,#2F6BFF); }
.deco-hero-svc.tone-blue .deco-hero-svc-go { background: linear-gradient(180deg,#6AA7FF,#2F6BFF); }
.deco-hero-svc.tone-green .deco-hero-svc-ic { background: linear-gradient(158deg,#8FF0C2,#12B76A); }
.deco-hero-svc.tone-green .deco-hero-svc-go { background: linear-gradient(180deg,#5EE3A0,#12B76A); }
.deco-hero-svc.tone-purple .deco-hero-svc-ic { background: #E6F2FF; }
.deco-hero-svc.tone-purple .deco-hero-svc-go { background: linear-gradient(180deg,#B79BFF,#7B5CFF); }
.deco-hero-svc.tone-yellow .deco-hero-svc-ic { background: linear-gradient(158deg,#FFE08A,#F5A700); }
.deco-hero-svc.tone-yellow .deco-hero-svc-go { background: linear-gradient(180deg,#FFD75E,#F5A700); }

/* 蓝狐二级页头部：圈子 / 发现 / 消息 */
.deco-phero { position: relative; width: 100%; overflow: hidden; background: #9FD4FF; }
.deco-phero-bg { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
.deco-phero-shade {
  position: absolute; top: 0; left: 0; right: 0; bottom: 0;
  background: linear-gradient(180deg, rgba(22,90,205,.5) 0%, rgba(40,120,230,.28) 46%, rgba(234,247,255,.92) 96%);
}
.deco-phero-bokeh { position: absolute; border-radius: 50%; opacity: .5; }
.deco-phero-bokeh.b1 { left: -70rpx; top: 120rpx; width: 260rpx; height: 260rpx; background: rgba(255,255,255,.5); }
.deco-phero-bokeh.b2 { right: -80rpx; top: 40rpx; width: 300rpx; height: 300rpx; background: rgba(165,220,255,.5); }
.deco-phero-brand { position: absolute; left: 32rpx; right: 32rpx; top: 88rpx; z-index: 4; display: flex; align-items: center; gap: 14rpx; }
.deco-phero-mini { font-size: 28rpx; font-weight: 800; color: #fff; letter-spacing: .06em; text-shadow: 0 2rpx 8rpx rgba(10,60,140,.35); }
.deco-phero-loc { padding: 6rpx 18rpx; border-radius: 999rpx; background: rgba(255,255,255,.55); font-size: 22rpx; font-weight: 600; color: #17406F; }
.deco-phero-scan { margin-left: auto; width: 56rpx; height: 56rpx; border-radius: 50%; background: rgba(255,255,255,.72); color: #1E5AFF; font-size: 28rpx; display: flex; align-items: center; justify-content: center; }
.deco-phero-title { position: absolute; left: 0; right: 0; top: 150rpx; z-index: 3; display: flex; flex-direction: column; align-items: center; }
.deco-phero-3d {
  font-size: 104rpx; line-height: 1.05; font-weight: 900; letter-spacing: .06em; color: #FFD84D;
  -webkit-text-stroke: 10rpx #1746D6; paint-order: stroke fill;
  text-shadow: 0 8rpx 0 #2F6BFF, 0 15rpx 0 #0B41D8, 0 24rpx 0 rgba(9,44,150,.35), 0 32rpx 40rpx rgba(11,65,216,.28);
}
.deco-phero-ribbon {
  margin-top: 12rpx; height: 56rpx; padding: 0 44rpx; border-radius: 12rpx;
  background: linear-gradient(180deg,#5A9BFF 0%,#1E5AFF 55%,#0B41D8 100%);
  color: #fff; font-size: 24rpx; font-weight: 700; letter-spacing: .08em;
  display: flex; align-items: center; justify-content: center;
  box-shadow: 0 12rpx 0 rgba(9,44,150,.16), 0 20rpx 36rpx rgba(11,65,216,.26), inset 0 2rpx 0 rgba(255,255,255,.35);
}
.deco-phero-search {
  position: absolute; left: 32rpx; right: 32rpx; bottom: 28rpx; z-index: 5;
  height: 76rpx; padding: 0 20rpx; border-radius: 38rpx; background: rgba(255,255,255,.95);
  display: flex; align-items: center; gap: 12rpx;
  box-shadow: 0 12rpx 26rpx rgba(20,80,160,.16);
}
.deco-phero-search-ic { font-size: 30rpx; color: #7E93B0; }
.deco-phero-search-ph { flex: 1; min-width: 0; font-size: 24rpx; color: #A9BACE; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.deco-phero-bell { flex: none; width: 56rpx; height: 56rpx; border-radius: 50%; background: #EEF5FF; color: #1E5AFF; font-size: 24rpx; display: flex; align-items: center; justify-content: center; }

/* 本校商家 */
.deco-list-heading { display: flex; flex-direction: column; gap: 4rpx; min-width: 0; }
.deco-list-sub { font-size: 20rpx; color: #9AA6BC; }
.deco-stores { display: flex; flex-direction: column; gap: 16rpx; }
.deco-stores.is-grid { display: grid; gap: 16rpx; }
.deco-store { display: flex; gap: 16rpx; align-items: center; background: #F7FAFF; border-radius: 20rpx; padding: 16rpx; box-sizing: border-box; min-width: 0; }
.deco-stores.is-grid .deco-store { flex-direction: column; align-items: flex-start; }
.deco-store-logo { width: 72rpx; height: 72rpx; border-radius: 20rpx; flex: none; background: #E8F0FF; color: #1E5AFF; font-size: 30rpx; font-weight: 800; display: flex; align-items: center; justify-content: center; }
.deco-store-main { flex: 1; min-width: 0; }
.deco-store-row { display: flex; align-items: center; gap: 10rpx; }
.deco-store-name { flex: 1; min-width: 0; font-size: 26rpx; font-weight: 700; color: #1F2937; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.deco-store-good { flex-shrink: 0; padding: 2rpx 10rpx; border-radius: 999rpx; font-size: 18rpx; color: #7C3AED; background: #F3ECFF; }
.deco-store-status { flex: none; font-size: 18rpx; font-weight: 600; color: #12B76A; background: #E7F9EF; border-radius: 8rpx; padding: 2rpx 10rpx; }
.deco-store-status.is-off { color: #9AAEC4; background: #F0F5FC; }
.deco-store-meta { display: block; margin-top: 6rpx; font-size: 20rpx; color: #8CA3BC; }
.deco-store-note { display: block; margin-top: 6rpx; font-size: 20rpx; color: #9AAEC4; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }

/* 特价商品 */
.deco-deal-countdown { display: flex; align-items: center; gap: 8rpx; flex: none; }
.deco-deal-countdown-label { font-size: 20rpx; color: #7E93B0; }
.deco-deal-countdown-clock { font-size: 22rpx; font-weight: 700; color: #fff; background: #173A6B; border-radius: 8rpx; padding: 4rpx 10rpx; }
.deco-deals-scroll { width: 100%; }
.deco-deals { display: flex; gap: 16rpx; padding: 2rpx 0 6rpx; }
.deco-deal { flex: none; width: 240rpx; background: #fff; border-radius: 20rpx; padding: 12rpx; box-sizing: border-box; box-shadow: 0 6rpx 18rpx rgba(20,80,160,.08); }
.deco-deals-grid { display: grid; gap: 16rpx; }
.deco-deals-grid .deco-deal { width: auto; }
.deco-deal-media { position: relative; width: 100%; height: 160rpx; border-radius: 14rpx; overflow: hidden; background: #EAF3FF; }
.deco-deal-img { width: 100%; height: 100%; }
.deco-deal-tag { position: absolute; left: 8rpx; top: 8rpx; font-size: 18rpx; font-weight: 700; color: #fff; background: linear-gradient(135deg,#FF7A59,#FF3D6E); border-radius: 8rpx; padding: 2rpx 8rpx; }
.deco-deal-name { display: block; margin-top: 10rpx; font-size: 24rpx; font-weight: 700; color: #1F2937; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.deco-deal-store { display: block; margin-top: 4rpx; font-size: 20rpx; color: #8CA3BC; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.deco-deal-price-row { display: flex; align-items: baseline; gap: 8rpx; margin-top: 8rpx; }
.deco-deal-price { font-size: 32rpx; font-weight: 800; color: #F5456B; }
.deco-deal-symbol { font-size: 20rpx; margin-right: 2rpx; }
.deco-deal-origin { font-size: 20rpx; color: #A5B7CB; text-decoration: line-through; }
.deco-deal-stock { display: block; margin-top: 6rpx; font-size: 18rpx; color: #F5456B; }
.deco-deal-btn { display: block; margin-top: 10rpx; height: 52rpx; line-height: 52rpx; text-align: center; font-size: 22rpx; font-weight: 700; color: #fff; border-radius: 999rpx; background: linear-gradient(135deg,#FF8A5C,#FF3D6E); }
.deco-empty { display: block; text-align: center; font-size: 22rpx; color: #9AA6BC; padding: 28rpx 0; }

.campus-week{display:flex;margin-top:22rpx;padding:14rpx 0;background:#ffffff21;border-radius:24rpx}
.campus-week view{flex:1;text-align:center;font-size:20rpx}
.campus-week text{display:block;margin:0 auto 8rpx;width:44rpx;line-height:44rpx;background:#fff3;border-radius:50%;font-weight:700}
.campus-week .today{background:#ffa008;box-shadow:0 0 0 3rpx white}
.campus-week .done{background:white;color:#00ae56}

</style>
