<template>
  <view :style="navAreaStyle" class="page" :class="{'community-green group-detail':fromCommunity && step==='detail',enrolling:step!=='detail'}">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_community" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view v-if="fromCommunity && step==='detail'" class="green-top"><view class="green-back" @click="goBack">‹</view><text class="green-heading">活动详情</text></view>
    <view v-else-if="step==='detail'" class="subnav" :class="{overlay:activity && !loading && !error}">
      <view class="back" @click="goBack"><text>‹</text></view>
      <text class="nav-title">校园活动专题</text>
      <view class="nav-action" role="button" aria-label="分享活动" @click="share"><view class="share-icon"><view /></view></view>
    </view>
    <view v-if="loading" class="card tm-skeleton loading" />
    <view v-else-if="error" class="state-card"><view class="state-icon">!</view><text class="state-title">详情加载失败</text><text class="state-copy">{{ error }}</text><button class="state-btn" @click="load">重新加载</button></view>
    <view v-else-if="activity && step==='success'" class="success">
      <image src="/static/campus-v2/success.jpg" mode="widthFix" class="success-art" />
      <view class="success-heading">报名成功</view>
      <view class="success-note">你已成功报名「{{ activity.title }}」</view>
      <view class="ticket">
        <image src="/static/campus-v2/student.jpg" mode="aspectFill" />
        <view class="ticket-main">
          <view>{{ activity.title }}</view>
          <view class="fact"><view class="calendar-icon" />活动时间：<text>{{ shortTime(activity.starts_at) }}</text></view>
          <view class="fact"><view class="pin-icon" />活动地点：<text>{{ activity.location || '校内地点待定' }}</text></view>
        </view>
      </view>
      <button class="confirm" @click="openPrimaryNavigation('tasks')">去任务大厅 ›</button>
      <button class="confirm secondary" @click="openPrimaryNavigation('home')">返回首页</button>
      <view class="flow-back" role="button" aria-label="返回活动详情" @click="step='detail'">‹</view>
    </view>
    <view v-else-if="activity && step==='confirm'" class="enrollment">
      <view class="signup-scene">
        <image class="signup-sky" src="/static/campus-v2/signup.jpg" mode="aspectFill" />
        <view class="leaf-corner"><image src="/static/campus-v2/activity-sky.jpg" /></view>
        <view class="flow-back" role="button" aria-label="返回活动详情" @click="!submitting && (step='detail')">‹</view>
        <view class="flow-title">活动报名</view>
        <view class="event-heading">{{ activity.title }}</view>
        <view class="school-pill"><view class="cap-icon" />{{ schoolName }}</view>
      </view>
      <view class="form">
        <view class="form-label"><view class="calendar-icon" />选择场次</view>
        <view class="sessions">
          <view v-for="slot in sessions" :key="slot.id" class="slot" :class="{chosen:selected.id===slot.id}" @click="!submitting && (selectedId=slot.id)">
            <text v-if="selected.id===slot.id" class="checked">✓</text>{{ shortTime(slot.starts_at) }}
          </view>
        </view>
        <view class="form-label"><view class="pin-icon" />集合地点</view>
        <view class="slot chosen">{{ selected.location || '校内地点待定' }}</view>
        <view class="form-label"><view class="person-icon" />姓名<text class="quota">当前报名账号</text></view>
        <view class="person">
          <image :src="profileImage" mode="aspectFill" />
          <text>{{ auth.user?.nickname || '当前账号' }}</text>
        </view>
        <button class="confirm" :disabled="submitting || !selected.can_join" :loading="submitting" @click="join">确认报名</button>
      </view>
    </view>
    <template v-else-if="activity">
      <template v-if="fromCommunity">
        <image v-if="firstImage" class="community-cover" :src="firstImage" mode="aspectFill" @click="preview(0)" />
        <view v-else class="community-cover art-cover" :class="{ sport: activity.category_code === 'sports' }" />
        <view class="event-summary">
          <view class="event-title"><text>{{ activity.title }}</text><text>{{ activity.category_label }}</text><text>{{ statusLabel }}</text></view>
          <view class="event-fact"><view class="ci ci-calendar" /><text>活动时间</text>{{ shortTime(activity.starts_at) }}</view>
          <view class="event-fact"><view class="ci ci-pin" /><text>集合地点</text>{{ activity.location || '校内地点待定' }}</view>
          <view class="event-fact"><view class="ci ci-users" /><text>报名情况</text><view class="count-summary"><text>{{ activity.participant_count }}</text>/{{ activity.participant_limit }}人　|　余 {{ activity.remaining_slots }} 名额</view></view>
        </view>
      </template>
      <template v-else>
      <view class="festival">
        <image class="festival-art" src="/static/campus-v2/activity-sky.jpg" mode="scaleToFill" />
        <view class="festival-copy">
          <view class="festival-title" :class="{long:activity.title.length>6,extended:activity.title.length>14}">{{ activity.title }}</view>
          <view class="festival-ribbon">{{ activity.category_label }} · 校园组团{{ schoolName === '校园活动' ? '' : ' · ' + schoolName }}</view>
        </view>
      </view>
      <view class="announcement">
        <view class="slice horn"><image src="/static/campus-v2/activity-art.jpg" /></view>
        <view class="announce-copy">
          <view>活动{{ statusLabel }}</view>
          <text>{{ activity.joined_by_me ? '你已报名，请按时参加' : activity.can_join ? '名额有限，先到先得！' : activity.is_creator ? '你是本次活动发起人' : '请查看活动详情' }}</text>
        </view>
        <view class="attendance" role="button" aria-label="查看参加的同学" @click="showParticipants">
          <view>已报名 <text>{{ activity.participant_count }}</text>/{{ activity.participant_limit }}</view>
          <view class="meter"><view :style="{width:progress+'%'}" /></view>
        </view>
      </view>
      <view class="festival-nav">
        <view v-for="entry in shortcuts" :key="entry.label" @click="entry.target==='rules' ? showRules() : openPrimaryNavigation(entry.target)">
          <view :class="['slice',entry.icon]"><image src="/static/campus-v2/activity-art.jpg" /></view>{{ entry.label }}
        </view>
      </view>
      <view class="festival-info">
        <view class="slice gift"><image src="/static/campus-v2/activity-art.jpg" /></view>
        <view class="info-heading">活动信息</view>
        <view class="fact"><view class="calendar-icon" /><text class="fact-name">活动时间</text><text>{{ shortTime(activity.starts_at) }}</text></view>
        <view class="fact"><view class="pin-icon" /><text class="fact-name">集合地点</text><text>{{ activity.location || '校内地点待定' }}</text></view>
        <view class="intro" @click="showRules">{{ activity.details }}</view>
      </view>
      </template>
      <view class="festival-action">
        <button v-if="fromCommunity" class="ab-main" @click="share"><text class="ci ci-share" />分享给同学</button>
        <button v-if="activity.is_creator" class="ab-main" disabled>我发起的</button>
        <button v-else-if="activity.joined_by_me" class="ab-danger" :disabled="submitting" :loading="submitting" @click="fromCommunity ? exitVisible = true : leave()">退出活动</button>
        <button v-else class="ab-main" :disabled="submitting || !activity.can_join" @click="beginJoin">{{ joinLabel }}<text v-if="activity.can_join">　›</text></button>
      </view>
      <view v-if="exitVisible" class="exit-mask" @click.self="exitVisible=false">
        <view class="exit-panel">
          <view class="exit-art" /><text class="exit-title">确认退出活动？</text>
          <text class="exit-name">{{ activity.title }}</text>
          <text>退出后名额会释放给其他同学。</text>
          <view class="exit-buttons"><button @click="exitVisible=false">继续参加</button><button :disabled="submitting" @click="leave(true)">确认退出</button></view>
        </view>
      </view>
      <view v-if="fromCommunity" id="participants" class="card participants-card">
        <view class="sec-title"><text class="sec-name"><text class="ci ci-users" />参加的同学</text></view>
        <view class="roster">
          <view class="faces">
            <view v-for="person in activity.participant_preview.filter(p => p.role !== 'creator')" :key="person.id || person.nickname" class="face" :aria-label="person.nickname" @click="showName(person.nickname)">{{ avatarText(person.nickname) }}</view>
            <text v-if="!activity.participant_preview.some(p => p.role !== 'creator')" class="participant-empty">还没有其他同学加入</text>
          </view>
          <view class="organizer">{{ activity.creator.nickname }}<text>发起人</text></view>
        </view>
      </view>
      <view v-else id="participants" class="card participants-card"><view class="sec-title"><text class="sec-name"><text v-if="fromCommunity" class="ci ci-users" />参加的同学</text><text class="more">{{ activity.participant_count }} 人 · {{ activity.creator.nickname }} 发起</text></view><view class="participant-list"><view v-for="person in activity.participant_preview" :key="`${person.role}-${person.id}`" class="participant"><view class="participant-avatar">{{ avatarText(person.nickname) }}</view><text class="participant-name">{{ person.nickname }}</text><text v-if="person.role==='creator'" class="participant-role">发起人</text></view><text v-if="!activity.participant_preview.length" class="participant-empty">还没有同学加入</text></view></view>

      <view class="card details-card"><view class="sec-title"><text class="sec-name"><text v-if="fromCommunity" class="ci ci-doc" />活动详情</text></view><view v-if="fromCommunity" class="desc"><text class="ci ci-book" /><text>{{ activity.details }}</text></view><text v-else class="desc">{{ activity.details }}</text><view class="rule-note"><text class="rule-title">安全提醒</text><text class="rule-copy">请选择校园公共区域见面；不要提前向陌生人转账；如活动内容与描述不符，请及时退出并举报。</text></view></view>

      <view v-if="activity.images.length>0" class="card"><view class="sec-title"><text class="sec-name">活动图片</text><text class="more">{{ activity.images.length }} 张</text></view><view class="image-grid"><image v-for="(item,index) in activity.images" :key="item.file_id" :src="communityActivityImageUrl(item)" mode="aspectFill" @click="preview(index)" /></view></view>

      <view v-if="activity.review_note" class="review-note"><text class="review-title">审核说明</text><text class="review-copy">{{ activity.review_note }}</text></view>
    </template>
    <view v-else class="state-card"><view class="state-icon">活</view><text class="state-title">没有找到这个活动</text><text class="state-copy">活动可能已结束或被下线，请返回活动大厅查看其他活动。</text><button class="state-btn" @click="goBack">返回活动大厅</button></view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { formatDateTime as formatStart } from '@/utils/dateTime'
import { computed, ref } from 'vue'
import { openPrimaryNavigation } from '@/api/navigation'
import { onLoad } from '@dcloudio/uni-app'
import { useCampusStore } from '@/stores/campus'
import { ApiError, resolveApiAssetUrl } from '@/api/http'
import { listCommunityActivities, communityActivityImageUrl, getCommunityActivity, joinCommunityActivity, leaveCommunityActivity, type CommunityActivity } from '@/api/community'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { DEFAULT_WECHAT_SHARE_IMAGE, enableWechatShare } from '@/platform/wechatJssdk'

const modules=useModulesStore()
const moduleEnabled=computed(()=>modules.isEnabled('module_community'))

const auth=useAuthStore()
const id=ref('')
const activity=ref<CommunityActivity|null>(null)
const loading=ref(true)
const submitting=ref(false)
const fromCommunity = ref(false)
const exitVisible = ref(false)
const step=ref<'detail'|'confirm'|'success'>('detail')
const campus = useCampusStore()
const schoolName = computed(() => campus.selected?.name || auth.user?.campus?.name || '校园活动')
const profileImage = computed(() => resolveApiAssetUrl(auth.user?.avatar_file_id || null) || '/static/campus-v2/student.jpg')
const shortcuts = [
  {label:'活动规则',target:'rules',icon:'rules-art'},
  {label:'任务大厅',target:'tasks',icon:'tasks-art'},
  {label:'校园商城',target:'products',icon:'shop-art'},
  {label:'校园社区',target:'community',icon:'social-art'}
] as const
const progress = computed(() => activity.value?.participant_limit
  ? Math.min(100,100 * activity.value.participant_count / activity.value.participant_limit) : 0)
function shortTime(value:string) {
  const stamp = formatStart(value, '')
  if (!stamp) return '时间待定'
  const [year,month,day] = stamp.slice(0,10).split('-').map(Number)
  const weekday = '日一二三四五六'[new Date(Date.UTC(year,month-1,day)).getUTCDay()]
  const today = formatStart(new Date().toISOString()).slice(0,10)
  const [y,m,d] = today.split('-').map(Number)
  const now = Date.UTC(y,m-1,d)
  const monday = now - ((new Date(now).getUTCDay()+6)%7)*86400000
  const start = Date.UTC(year,month-1,day)
  const prefix = start >= monday && start < monday + 7*86400000 ? '本周'+weekday : month+'月'+day+'日'
  return prefix+' '+stamp.slice(11)
}
const alternatives = ref<CommunityActivity[]>([])
const selectedId = ref('')
const sessions = computed(() => activity.value ? [activity.value,...alternatives.value] : [])
const selected = computed(() => sessions.value.find(a=>a.id===selectedId.value) || activity.value!)
async function beginJoin(){
  const current = activity.value
  if (!ensureAuth() || !current?.can_join) return
  alternatives.value = []
  selectedId.value = current.id
  step.value='confirm'
  uni.pageScrollTo({scrollTop:0,duration:0})
  if (!current.creator.id) return
  const list = await listCommunityActivities({category:current.category_code,page_size:30},auth.accessToken || undefined).catch(()=>null)
  if (activity.value !== current || step.value !== 'confirm') return
  alternatives.value = (list?.items || []).filter(a=>a.can_join && a.id!==current.id &&
    a.creator.id===current.creator.id && a.title===current.title && a.details===current.details &&
    a.starts_at!==current.starts_at)
}
function showName(title: string) { uni.showToast({title,icon:'none'}) }
function showParticipants() { uni.pageScrollTo({selector:'#participants', duration:250}) }
function showRules(){
  uni.showModal({title:'活动规则',content:activity.value?.details || '以活动发起人公布的活动说明为准。',showCancel:false})
}
const error=ref('')
const firstImage=computed(()=>activity.value?.images?.[0]?communityActivityImageUrl(activity.value.images[0]):'')
const statusLabel=computed(()=>activity.value?.status==='approved'&&activity.value.remaining_slots===0?'已满员':({pending_review:'审核中',approved:'报名中',closed:'已关闭',rejected:'未通过'} as Record<string,string>)[activity.value?.status||'']||'处理中')
const joinLabel=computed(()=>activity.value?.remaining_slots===0?'已经满员':activity.value?.status!=='approved'?'暂不可报名':'立即报名')

onLoad(async (options?:Record<string,string|undefined>)=>{fromCommunity.value=options?.from==='community';await modules.ensureReady();if(!moduleEnabled.value){loading.value=false;return}id.value=options?.id||'';void load()})
async function load() {
  if (!id.value) {
    error.value = '缺少组团编号'
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  try {
    activity.value = await getCommunityActivity(id.value, auth.accessToken || undefined)
    if (activity.value) void enableWechatShare({
      title: activity.value.title || '校园组团',
      desc: activity.value.details || '一起参加校园组团，名额有限。',
      link: `/pages/community-activity-detail/index?id=${encodeURIComponent(activity.value.id)}${fromCommunity.value ? '&from=community' : ''}`,
      imageUrl: firstImage.value || DEFAULT_WECHAT_SHARE_IMAGE
    })
  } catch (cause) {
    activity.value = null
    if (!(cause instanceof ApiError && cause.statusCode === 404)) error.value = message(cause)
  } finally {
    loading.value = false
  }
}
function ensureAuth(){if(auth.isAuthenticated)return true;uni.showModal({title:'登录后报名',content:'登录后即可参加校园组团并接收活动消息。',confirmText:'去登录',success:result=>{if(result.confirm)navigateToLogin()}});return false}
async function join(){if(submitting.value||!ensureAuth()||!auth.accessToken||!selected.value?.can_join)return;submitting.value=true;try{activity.value=await joinCommunityActivity(auth.accessToken,selected.value.id);id.value=activity.value.id;uni.pageScrollTo({scrollTop:0,duration:0});if(activity.value.joined_by_me)step.value='success';else step.value='detail'}catch(cause){toast(cause)}finally{submitting.value=false}}
async function leave(confirmed=false){if(!auth.accessToken||!activity.value||submitting.value)return;if(!confirmed){const result=await uni.showModal({title:'退出这个组团？',content:'退出后名额会释放给其他同学。',cancelText:'取消',confirmText:'确认退出'});if(!result.confirm)return}exitVisible.value=false;submitting.value=true;try{activity.value=await leaveCommunityActivity(auth.accessToken,id.value);uni.showToast({title:'已退出组团',icon:'success'})}catch(cause){toast(cause)}finally{submitting.value=false}}
function preview(current:number){if(!activity.value)return;const urls=activity.value.images.map(communityActivityImageUrl).filter(Boolean);if(urls.length)uni.previewImage({urls,current:urls[current]})}
function share(){
  // #ifdef H5
  if (typeof navigator !== 'undefined' && /MicroMessenger/i.test(navigator.userAgent)) {
    uni.showModal({ title: '分享组团', content: '请点击右上角「···」，选择「发送给朋友」或「分享到朋友圈」。', showCancel: false })
    return
  }
  // #endif
  uni.showModal({ title: '分享组团', content: '当前环境暂不支持直接分享卡片，可复制页面链接邀请同学。', showCancel: false })
}
function goBack(){const pages=getCurrentPages();pages.length>1?uni.navigateBack():uni.redirectTo({url:'/pages/community-activities/index'+(fromCommunity.value?'?from=community':'')})}
function avatarText(value:string){return(value||'同').slice(0,1)}
function message(value:unknown){return value instanceof Error?value.message:'操作失败，请稍后重试'}
function toast(value:unknown){uni.showToast({title:message(value),icon:'none'})}
</script>

<style scoped>
@import "../community/community.css";

.page{--ink:#111827;min-height:100vh;padding:calc(22rpx + env(safe-area-inset-top)) 24rpx 0;box-sizing:border-box;background:linear-gradient(180deg,#e8ffd2 0,#f8fff2 420rpx,#f7f8fa 900rpx);color:var(--ink)}.topbar,.badges,.creator,.stats-card,.section-title,.info-row,.footer{display:flex;align-items:center}.topbar{justify-content:space-between}.topbar>text{font-size:17px;font-weight:950}.back,.share{display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;border:3rpx solid var(--ink);border-radius:19rpx;background:#fff;box-shadow:0 5rpx 0 var(--ink);font-size:21px;font-weight:950}.detail-card{margin-top:24rpx;padding:23rpx;border:3rpx solid var(--ink);border-radius:25rpx;background:#fff;box-shadow:0 8rpx 0 rgba(17,24,39,.12)}.detail-card.hero{padding:0;overflow:hidden}.cover{width:100%;height:360rpx;border-bottom:3rpx solid var(--ink)}.cover.fallback{display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#ffe33d,#ff6f88)}.cover.fallback text{display:flex;align-items:center;justify-content:center;width:130rpx;height:130rpx;border:4rpx solid var(--ink);border-radius:42rpx;background:#fff;font-size:30px;font-weight:950;box-shadow:0 10rpx 0 var(--ink)}.hero-content{padding:22rpx}.badges{gap:10rpx}.badges text{padding:5rpx 11rpx;border-radius:999rpx;background:#eceff2;font-size:10px;font-weight:900}.badges .status-open{background:#c9f7e4;color:#087952}.badges .status-full{background:#ffe5ac;color:#8d5900}.badges .status-pending{background:#dceeff;color:#175b9c}.badges .status-danger{background:#ffe0e5;color:#b7293d}.badges .status-muted{background:#e8eaed;color:#67717f}.title{display:block;margin-top:15rpx;font-size:21px;font-weight:950;line-height:1.35}.creator{gap:8rpx;margin-top:18rpx}.creator view{display:flex;align-items:center;justify-content:center;width:44rpx;height:44rpx;border:2rpx solid var(--ink);border-radius:50%;background:#ffcb6d;font-size:12px;font-weight:950}.creator>text:nth-child(2){font-size:13px;font-weight:850}.creator>text:last-child{padding:4rpx 8rpx;border-radius:8rpx;background:#edf0f2;color:#6e7785;font-size:10px}.stats-card{display:grid;grid-template-columns:repeat(3,1fr);padding:0}.stats-card view{padding:22rpx;text-align:center}.stats-card view+view{border-left:2rpx solid var(--ink)}.stats-card strong,.stats-card text{display:block}.stats-card strong{font-size:19px}.stats-card text{margin-top:4rpx;color:#747d8b;font-size:12px}.section-title{justify-content:space-between;padding-bottom:17rpx;border-bottom:2rpx solid var(--ink)}.section-title text:first-child{font-size:15px;font-weight:950}.section-title text:last-child{color:#808895;font-size:10px;font-weight:900;letter-spacing:2rpx}.info-row{gap:15rpx;padding:18rpx 0}.info-row+.info-row{border-top:1rpx dashed #ced4dc}.info-icon{display:flex;align-items:center;justify-content:center;width:58rpx;height:58rpx;flex:none;border:2rpx solid var(--ink);border-radius:18rpx;font-size:13px;font-weight:950}.info-icon.yellow{background:#ffe13c}.info-icon.blue{background:#63d4ff}.info-icon.green{background:#64e7b5}.info-row>view:last-child text{display:block}.info-row>view:last-child text:first-child{font-size:12px;color:#7a8390}.info-row>view:last-child text:last-child{margin-top:4rpx;font-size:13px;font-weight:900}.details{display:block;padding:20rpx 2rpx;color:#414a59;font-size:14px;line-height:1.75;white-space:pre-wrap}.rule-note{padding:17rpx;border:2rpx solid var(--ink);border-radius:16rpx;background:#fff3b2}.rule-note text{display:block}.rule-note text:first-child{font-size:13px;font-weight:950}.rule-note text:last-child{margin-top:6rpx;color:#5c6573;font-size:12px;line-height:1.55}.image-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:9rpx;margin-top:17rpx}.image-grid image{width:100%;height:220rpx;border:2rpx solid var(--ink);border-radius:15rpx}.review-note{margin-top:22rpx;padding:19rpx;border:2rpx solid #e23b51;border-radius:17rpx;background:#fff0f2;color:#b9273b}.review-note text{display:block}.review-note text:first-child{font-size:13px;font-weight:950}.review-note text:last-child{margin-top:6rpx;font-size:12px}.state-card{margin-top:28rpx;padding:60rpx 25rpx;text-align:center;border:3rpx solid var(--ink);border-radius:25rpx;background:#fff}.state-card>view{display:flex;align-items:center;justify-content:center;width:86rpx;height:86rpx;margin:auto;border:3rpx solid var(--ink);border-radius:27rpx;background:#ff7183;box-shadow:0 7rpx 0 var(--ink);font-size:21px;font-weight:950}.state-card>text{display:block}.state-card>text:nth-child(2){margin-top:22rpx;font-size:15px;font-weight:950}.state-card>text:nth-child(3){margin-top:7rpx;color:#747d8a;font-size:13px}.state-card button{height:62rpx;margin-top:19rpx;border:2rpx solid var(--ink);border-radius:999rpx;background:#39dfa1;font-size:13px;font-weight:950;line-height:58rpx}.state-card button::after,.footer button::after{border:0}.loading{height:650rpx}.bottom-space{height:150rpx}.footer{position:fixed;z-index:20;right:0;bottom:0;left:0;gap:12rpx;padding:17rpx 24rpx calc(17rpx + env(safe-area-inset-bottom));border-top:3rpx solid var(--ink);background:#fff}.footer button{height:72rpx;margin:0;border:3rpx solid var(--ink);border-radius:999rpx;font-size:13px;font-weight:950;line-height:66rpx;box-shadow:0 6rpx 0 var(--ink)}.footer .secondary{width:35%;background:#fff}.footer .primary,.footer .danger{flex:1;background:#23dd9c}.footer .danger{background:#ff6d7f}.footer button[disabled]{opacity:.45}@media screen and (min-width:768px){.page{width:750rpx;margin:auto}.footer{left:50%;width:750rpx;box-sizing:border-box;transform:translateX(-50%)}}
.participant-list{display:flex;gap:18rpx;margin-top:20rpx;overflow-x:auto}.participant{flex:none;width:96rpx;text-align:center}.participant>view{display:flex;align-items:center;justify-content:center;width:62rpx;height:62rpx;margin:auto;border-radius:22rpx;background:#e4f5f1;color:#167568;font-size:14px;font-weight:900}.participant>text{display:block;margin-top:7rpx;overflow:hidden;font-size:12px;font-weight:750;text-overflow:ellipsis;white-space:nowrap}.participant>text:last-child:not(:first-child){color:#d46a22;font-size:10px}.participant-empty{color:#747d8a;font-size:13px}
.page{background:radial-gradient(circle at 92% 0,rgba(55,205,212,.18),transparent 28%),linear-gradient(180deg,#eefaff 0,#f7fbfd 44%,#f4f8fa 100%)!important;color:#173b53!important}.topbar .back,.topbar .share{border:1rpx solid #cfe1e9!important;background:#fff!important;box-shadow:none!important;color:#1475c5}.detail-card,.stats-card,.state-card{border:1rpx solid #dce9ef!important;box-shadow:0 12rpx 30rpx rgba(34,78,103,.075)!important;background:rgba(255,255,255,.97)!important}.detail-card.hero{background:#fff!important}.cover{border-bottom:1rpx solid #dce9ef!important}.cover.fallback{background:linear-gradient(145deg,#dff5ff,#e7faef)!important}.cover.fallback text{border:0;background:rgba(255,255,255,.82);box-shadow:none;color:#1475c5}.creator view,.info-icon{border:0!important;background:#e7f8fb!important;color:#1475c5}.stats-card view+view{border-left:1rpx solid #e1edf1!important}.section-title{border-bottom:1rpx solid #e1edf1!important}.rule-note{border:1rpx solid #f0dfb2!important;background:#fff8e8!important}.image-grid image{border:1rpx solid #dce9ef!important}.review-note{border:1rpx solid #f0c8c1!important;background:#fff4f1!important}.state-card>view{border:0!important;background:#e8f7fb!important;box-shadow:none!important;color:#1477c7}.state-card button{border:1rpx solid #b9dbe5!important;background:#fff!important;color:#1475c5!important;box-shadow:none!important}.loading{background:linear-gradient(100deg,#e6f1f5 30%,#f8fcfd 45%,#e6f1f5 60%)!important;background-size:220% 100%;animation:community-activity-detail-shimmer 1.2s ease-in-out infinite}.footer{border-top:1rpx solid #dce9ef!important;background:rgba(255,255,255,.95)!important;box-shadow:0 -10rpx 28rpx rgba(31,76,101,.08)}.footer button{border:1rpx solid #cfe1e9!important;box-shadow:none!important}.footer .primary{border:0!important;background:linear-gradient(135deg,#08a967,#0abca1)!important}.footer .danger{border:0!important;background:#fff0ed!important;color:#b9382d!important}.footer button[disabled]{opacity:.48;box-shadow:none!important}@keyframes community-activity-detail-shimmer{0%{background-position:100% 0}100%{background-position:-100% 0}}
/* ===== 新视觉（设计屏 43 act-detail） ===== */
.page{--green:#0BBF63;--green-deep:#08A152;--green-soft:#E7F9EF;--t1:#191B1F;--t2:#767C85;--t3:#AEB3BB;--line:#EDEFEF;--price:#FF2442;background:#F4F6F4!important;padding:0 0 30rpx;color:var(--t1)}
.subnav{display:flex;align-items:center;padding:max(calc(var(--status-bar-height,20px) + 8rpx), var(--tm-custom-header-top, 0px)) 20rpx 8rpx;background:#F4F6F4}
.subnav .back{width:64rpx;height:64rpx;display:flex;align-items:center;justify-content:center;font-size:44rpx;color:var(--t1);line-height:1}
.nav-title{flex:1;text-align:center;font-size:32rpx;font-weight:800}
.nav-action{width:64rpx;height:64rpx;display:flex;align-items:center;justify-content:center;font-size:36rpx;color:var(--t2)}
.act-hero{position:relative;height:420rpx;margin:12rpx 24rpx 0;border-radius:24rpx;overflow:hidden;background:#F2F4F3}
.hero-img{width:100%;height:100%;display:block}
.hero-img.fallback{display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:56rpx;font-weight:800}
.hero-mask{position:absolute;left:0;right:0;bottom:0;top:0;background:linear-gradient(180deg,rgba(0,0,0,.05) 30%,rgba(0,0,0,.55));padding:24rpx;display:flex;flex-direction:column;justify-content:flex-end}
.hero-cnt{position:absolute;top:24rpx;left:24rpx;z-index:2;height:44rpx;padding:0 18rpx;border-radius:22rpx;background:rgba(0,0,0,.38);color:#fff;font-size:20rpx;display:flex;align-items:center}
.hero-badges{display:flex;gap:12rpx;margin-bottom:14rpx}
.hero-badges .tag{font-size:20rpx;padding:4rpx 14rpx;border-radius:8rpx;background:rgba(255,255,255,.85);color:var(--t2)}
.hero-badges .tag-green{background:var(--green-soft);color:var(--green-deep)}
.hero-badges .tag-open{background:var(--green-soft);color:var(--green-deep)}
.hero-badges .tag-pending{background:#EAF2FE;color:#2F7DE1}
.hero-badges .tag-danger{background:#FDECEC;color:#D4380D}
.hero-badges .tag-muted{background:rgba(255,255,255,.85);color:var(--t3)}
.hero-title{color:#fff;font-size:34rpx;font-weight:800;line-height:1.4}
.card{background:#fff;border-radius:24rpx;margin:20rpx 24rpx 0;overflow:hidden}
.card.loading{margin:20rpx 24rpx 0;height:520rpx;background:linear-gradient(100deg,#F0F2F0 30%,#E8EBE8 45%,#F0F2F0 60%)!important;background-size:220% 100%;animation:community-activity-detail-shimmer 1.2s ease-in-out infinite}
.info-card{padding:2rpx 28rpx}
.info-row{display:flex;align-items:center;gap:14rpx;padding:24rpx 0;border-bottom:2rpx solid #F5F6F6;font-size:26rpx;color:#3A3D43}
.info-row:last-child{border-bottom:0}
.info-ic{color:var(--green);font-size:28rpx;width:36rpx;text-align:center}
.info-label{color:var(--t1)}
.sp{flex:1}
.v{color:var(--t2);font-size:23rpx;text-align:right}
.sec-title{display:flex;align-items:center;justify-content:space-between;padding:26rpx 28rpx 18rpx}
.sec-name{font-size:30rpx;font-weight:700;color:var(--t1);display:flex;align-items:center;gap:14rpx}
.sec-name::before{content:'';width:8rpx;height:28rpx;border-radius:4rpx;background:var(--green)}
.more{font-size:22rpx;color:var(--t3)}
.participant-list{display:flex;gap:28rpx;padding:0 28rpx 28rpx;overflow-x:auto}
.participant{flex:none;width:104rpx;text-align:center}
.participant-avatar{width:80rpx;height:80rpx;margin:0 auto;border-radius:24rpx;background:var(--green-soft);color:var(--green-deep);display:flex;align-items:center;justify-content:center;font-size:30rpx;font-weight:800}
.participant-name{display:block;margin-top:12rpx;font-size:23rpx;color:var(--t1);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.participant-role{font-size:18rpx;color:var(--green-deep)}
.participant-empty{color:var(--t3);font-size:24rpx;padding:0 28rpx 28rpx}
.desc{display:block;padding:0 28rpx 24rpx;font-size:27rpx;line-height:1.75;color:#3A3D43;white-space:pre-wrap}
.rule-note{margin:0 28rpx 28rpx;padding:22rpx;border-radius:16rpx;background:var(--green-soft)}
.rule-title{display:block;font-size:25rpx;font-weight:700;color:var(--green-deep)}
.rule-copy{display:block;margin-top:8rpx;font-size:22rpx;line-height:1.6;color:var(--green-deep);opacity:.85}
.image-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14rpx;padding:0 28rpx 28rpx}
.image-grid image{width:100%;height:230rpx;border-radius:16rpx}
.review-note{margin:20rpx 24rpx 0;padding:24rpx;border-radius:20rpx;background:#FFF4F1;border:2rpx solid #FADBD6}
.review-title{display:block;font-size:25rpx;font-weight:700;color:#B42318}
.review-copy{display:block;margin-top:8rpx;font-size:22rpx;color:#B42318}
.bottom-space{height:150rpx}
.action-bar{position:fixed;left:0;right:0;bottom:0;z-index:50;display:flex;align-items:center;gap:16rpx;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));background:#fff;border-top:2rpx solid var(--line)}
.action-bar button{height:84rpx;border-radius:42rpx;font-size:29rpx;font-weight:700;display:flex;align-items:center;justify-content:center;margin:0}
.action-bar button::after{border:0}
.ab-main{flex:1;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;box-shadow:0 8rpx 18rpx rgba(11,191,99,.25)}
.ab-ghost{width:240rpx;background:#fff;color:var(--t2);border:2rpx solid var(--line)}
.ab-danger{flex:1;background:#FFF0ED;color:#B4382D;border:2rpx solid #FAD2CB}
.action-bar button[disabled]{opacity:.5}
.state-card{margin:24rpx;background:#fff;border-radius:24rpx;padding:90rpx 48rpx;display:flex;flex-direction:column;align-items:center}
.state-card .state-icon{width:96rpx;height:96rpx;border-radius:28rpx;background:var(--green-soft)!important;color:var(--green-deep)!important;display:flex;align-items:center;justify-content:center;font-size:40rpx;font-weight:800;border:0;box-shadow:none}
.state-title{margin-top:28rpx;font-size:30rpx;font-weight:700;color:var(--t1)}
.state-copy{margin-top:12rpx;font-size:24rpx;color:var(--t3);text-align:center;line-height:1.6}
.state-btn{margin-top:32rpx;height:72rpx;line-height:72rpx;padding:0 48rpx;border-radius:36rpx;background:#fff!important;color:var(--green-deep)!important;font-size:26rpx;border:2rpx solid var(--green-soft)!important;box-shadow:none}
.state-btn::after{border:0}

.page{background:linear-gradient(#ccf3ff,#fff8e9 690rpx,#faf8f1);min-height:100vh}
.page .subnav{background:transparent;padding-top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px))}
.page .act-hero{height:490rpx;border-radius:36rpx;overflow:hidden}
.event-nav{display:flex;margin:24rpx;gap:16rpx}
.event-nav>view{flex:1;background:white;text-align:center;border-radius:24rpx;padding:22rpx 0;font-size:25rpx;font-weight:600;box-shadow:0 10rpx 24rpx #85591709}
.event-nav image{display:block;margin:0 auto 12rpx;width:86rpx;height:78rpx;border-radius:18rpx}
.page .ab-main,.confirm{background:linear-gradient(150deg,#04ca77,#00a34f);color:white;border-radius:70rpx;box-shadow:0 12rpx 24rpx #0089471a;font-weight:800}
.page.enrolling{padding:0}
.enrollment,.success{position:relative;padding:max(calc(40rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px)) 24rpx 64rpx;min-height:100vh;box-sizing:border-box;color:#12251e}
.flow-back{position:absolute;z-index:2;top:max(calc(34rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px));left:28rpx;width:72rpx;height:72rpx;line-height:64rpx;text-align:center;border-radius:50%;background:#ffffffde;font-size:58rpx}
.flow-title{text-align:center;font-size:38rpx;font-weight:bold;position:relative}
.signup-sky{position:absolute;top:0;right:0;width:70%;height:480rpx;mask-image:linear-gradient(90deg,transparent 12%,#000 85%)}
.event-heading{position:relative;color:#006933;line-height:1.24;font-weight:900;font-size:56rpx;word-break:break-all;text-shadow:0 2rpx 8rpx white;padding:100rpx 22rpx 84rpx}
.form,.ticket{position:relative;background:#fffefbf5;padding:10rpx 34rpx 48rpx;border-radius:38rpx;box-shadow:0 16rpx 42rpx #24572e0d}
.form-label{font-size:32rpx;font-weight:700;margin:38rpx 0 22rpx}
.choice,.person{padding:25rpx;border-radius:24rpx;background:#f6f6f4;border:2rpx solid #e5e5e2;font-size:30rpx;overflow-wrap:anywhere}
.choice{background:#edfff3;border-color:#08bb64;color:#006733}
.confirm{font-size:36rpx;margin-top:64rpx}
.success{background:#e6fcf0;text-align:center}
.success-art{display:block;width:100%;border-radius:36rpx}
.success-heading{font-size:68rpx;font-weight:900;color:#006b38;margin:20rpx auto}
.success-note{font-size:30rpx;overflow-wrap:anywhere}
.ticket{display:flex;gap:18rpx;margin-top:38rpx;padding:18rpx;align-items:center;background:linear-gradient(120deg,white,#fff8e7);text-align:left}
.ticket image{width:218rpx;height:250rpx;border-radius:24rpx}.ticket-main{flex:1;min-width:0;font-size:36rpx;color:#006532;font-weight:800;overflow-wrap:anywhere}
.ticket-main text{display:block;margin-top:18rpx;font-size:27rpx}
.confirm.secondary{margin-top:26rpx;background:white;color:#008e49;border:2rpx solid}

.form-label{display:flex;align-items:center;justify-content:space-between;gap:12rpx}
.quota{font-size:24rpx;font-weight:400;color:#637269}
.ticket image{flex:none;width:34%}
.ticket-main .ticket-detail{display:block;color:#43584d;font-size:25rpx;font-weight:500;line-height:1.5}
.ticket-main,.choice,.person,.success-note{word-break:break-word}
.confirm[disabled]{opacity:.6}
.enrollment,.success{padding-bottom:calc(48rpx + env(safe-area-inset-bottom))}
@media(max-height:700px){.event-heading{padding:60rpx 22rpx}.form-label{margin:24rpx 0 14rpx}.confirm{margin-top:34rpx}.success-art{max-height:36vh;object-fit:contain}}
.page:not(.enrolling){background:#fffaf1!important;color:#191b21!important;padding-bottom:calc(40rpx + env(safe-area-inset-bottom))}
.page .subnav.overlay{position:absolute;top:0;left:0;right:0;z-index:5;padding:max(calc(28rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px)) 28rpx 0}
.overlay .back,.overlay .nav-action{width:70rpx;height:70rpx;border-radius:50%;color:#111;background:#ffffffe8;font-size:54rpx;box-shadow:0 4rpx 12rpx #172c380d}
.overlay .nav-title{font-size:38rpx;color:#101817;text-shadow:0 1rpx 6rpx white}
.share-icon{border:4rpx solid;border-top:0;border-radius:6rpx;font-size:42rpx;width:29rpx;height:24rpx;line-height:0;text-align:center;margin-top:10rpx}
.festival{position:relative;height:740rpx}
.festival-art{display:block;width:100%;height:100%}
.festival-copy{position:absolute;top:39%;left:4%;width:60%;transform:rotate(-4deg)}
.festival-title{font-size:88rpx;line-height:1.18;color:#ed5206;letter-spacing:-3rpx;font-weight:1000;font-style:italic;-webkit-text-stroke:12rpx white;paint-order:stroke fill;text-shadow:0 9rpx 15rpx #a3441236;word-break:break-all}
.festival-title.long{font-size:64rpx;letter-spacing:0;text-wrap:balance}
.festival-title.extended{font-size:48rpx;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.festival-ribbon{display:inline-block;box-sizing:border-box;max-width:100%;white-space:nowrap;text-overflow:ellipsis;overflow:hidden;background:linear-gradient(#ffae36,#ff5c16);border:3rpx solid white;color:white;font-size:26rpx;font-weight:800;padding:11rpx 22rpx;margin-top:12rpx;border-radius:60rpx}
.announcement,.festival-info,.festival-nav>view{background:#fffefa;border:3rpx solid white;box-shadow:0 12rpx 34rpx #99581813}
.announcement{position:relative;display:flex;align-items:center;background:linear-gradient(120deg,#fffdf7,#fff0cc);margin:-32rpx 16rpx 0;padding:16rpx 18rpx 16rpx 10rpx;border-radius:44rpx;gap:10rpx}
.slice{position:relative;overflow:hidden;flex:none;mix-blend-mode:multiply}
.slice image{position:absolute;width:750rpx;height:1625rpx;max-width:none}
.horn{width:132rpx;height:116rpx}.horn image{left:-40rpx;top:-716rpx}
.announce-copy{flex:1;font-weight:900;color:#eb590a;font-size:41rpx;line-height:1.25;white-space:nowrap}
.announce-copy text{display:block;color:#5c3216;font-weight:500;font-size:24rpx;margin-top:4rpx}
.attendance{font-size:26rpx;font-weight:700;color:#462813;border-left:2rpx solid #eed6ac;padding:0 9rpx 0 24rpx;min-width:173rpx;text-align:center}
.attendance text{color:#00a458;font-size:33rpx}
.meter{height:19rpx;border:3rpx solid white;background:#e0d9c4;border-radius:32rpx;overflow:hidden;margin-top:9rpx}
.meter>view{height:100%;background:linear-gradient(90deg,#5edb44,#00bc60);border-radius:32rpx}
.festival-nav{display:flex;margin:30rpx 26rpx;gap:14rpx}
.festival-nav>view{flex:1;min-width:0;text-align:center;padding:14rpx 0 20rpx;border-radius:30rpx;font-size:27rpx;font-weight:700}
.festival-nav .slice{width:142rpx;height:116rpx;margin:0 auto 7rpx}
.festival-nav image{top:-894rpx}
.rules-art image{left:-39rpx}.tasks-art image{left:-214rpx}.shop-art image{left:-389rpx}.social-art image{left:-565rpx}
.festival-info{margin:0 26rpx;padding:26rpx 28rpx;position:relative;border-radius:36rpx;background:linear-gradient(110deg,#fffefa,#fff7e7)}
.info-heading{font-size:43rpx;font-weight:900;color:#472814;margin-bottom:20rpx}
.gift{position:absolute;right:8rpx;top:18rpx;width:215rpx;height:222rpx}.gift image{left:-492rpx;top:-1128rpx}
.fact{display:flex;align-items:center;gap:12rpx;margin-top:16rpx;font-size:25rpx;line-height:1.4}
.festival-info .fact{width:69%}
.fact text:last-child{flex:1;min-width:0;overflow-wrap:anywhere;font-weight:700}
.fact .fact-name{padding:5rpx 12rpx;background:#f2efea;border-radius:26rpx;font-size:23rpx;flex:none}
.calendar-icon,.pin-icon,.person-icon{box-sizing:border-box;width:29rpx;height:29rpx;border:3rpx solid #00b75f;border-radius:6rpx;flex:none;position:relative}
.calendar-icon:after{content:'';position:absolute;left:0;right:0;top:6rpx;border-top:3rpx solid #00b75f}
.pin-icon{border-radius:50% 50% 50% 0;transform:rotate(-45deg);width:26rpx;height:26rpx;margin:0 2rpx 6rpx}
.pin-icon:after{content:'';position:absolute;inset:6rpx;border-radius:50%;background:#00b75f}
.intro{margin-top:24rpx;font-size:26rpx;color:#593318;line-height:1.6;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.festival-action{padding:32rpx 34rpx 24rpx}
.festival-action button,.page .confirm{width:100%;border-radius:90rpx;line-height:96rpx;font-weight:800;font-size:36rpx}
.festival-action button[disabled]{opacity:.7}
.festival-action button:after,.page .confirm:after{border:none}
.page .enrollment{background:linear-gradient(#b2e9ff,#fcf9ec 550rpx);padding:0 0 50rpx}
.signup-scene{position:relative;padding:max(calc(40rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px)) 0 102rpx;background:linear-gradient(135deg,#a6eaff,#eefce5);overflow:hidden}
.signup-scene .signup-sky{width:63%;height:100%;mask-image:linear-gradient(90deg,transparent 17%,#000 77%)}
.leaf-corner{position:absolute;top:0;left:0;width:270rpx;height:240rpx;overflow:hidden;mask-image:radial-gradient(ellipse at top left,black 15%,transparent 75%)}
.leaf-corner image{width:740rpx;height:740rpx}
.signup-scene .event-heading{padding:100rpx 38rpx 14rpx;font-size:66rpx;font-style:italic;color:#006636;max-width:78%}
.school-pill{position:relative;display:inline-flex;align-items:center;gap:14rpx;margin-left:38rpx;background:#fffef5e8;border-radius:40rpx;padding:9rpx 22rpx;font-size:25rpx;color:#004d28;font-weight:700}
.cap-icon{width:25rpx;height:20rpx;background:#007441;transform:rotate(30deg) skew(-24deg);border-radius:3rpx}
.enrollment .form{margin:-46rpx 24rpx 0;padding:10rpx 32rpx 40rpx}
.form .form-label{justify-content:flex-start;gap:14rpx;margin:0 0 22rpx;padding-top:36rpx}
.form-label:not(:first-child){margin-top:36rpx;border-top:1px solid #f0eee6}
.form-label .quota{margin-left:auto}
.sessions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14rpx}
.slot,.form .person{display:flex;align-items:center;gap:12rpx;justify-content:center;min-height:90rpx;padding:10rpx;border:2rpx solid #e9e7e0;border-radius:20rpx;background:#faf9f6;font-size:25rpx;box-sizing:border-box;overflow-wrap:anywhere}
.slot.chosen{background:#effff4;border-color:#00bb69;color:#004b25;font-weight:bold}
.slot:only-child{grid-column:1/-1}
.checked{background:#00b963;color:white;width:32rpx;height:32rpx;line-height:32rpx;font-size:22rpx;text-align:center;flex:none;border-radius:50%}
.form .person{justify-content:flex-start;gap:24rpx;font-size:30rpx;padding:10rpx 22rpx}
.person image{width:78rpx;height:78rpx;border-radius:50%;flex:none}
.person-icon{border-radius:50% 50% 30% 30%;height:18rpx;margin-top:13rpx}
.person-icon:before{content:'';position:absolute;border:3rpx solid #00b75f;top:-20rpx;left:3rpx;border-radius:50%;width:11rpx;height:11rpx}
.page .success{padding:0 28rpx calc(60rpx + env(safe-area-inset-bottom));background:linear-gradient(#d9fae9,#edfff4 40%,#def9ed)}
.success .success-art{margin:0 -28rpx;width:calc(100% + 56rpx);border-radius:0;max-height:none}
.success .success-heading{margin:24rpx auto 12rpx;font-size:74rpx}
.success .ticket{margin-top:48rpx;padding:0 18rpx 0 0;gap:16rpx;overflow:hidden}
.success .ticket>image{height:308rpx;width:35%;mix-blend-mode:multiply}
.ticket-main .fact{color:#3e4642;font-weight:400;font-size:23rpx;gap:6rpx}
.ticket-main .fact text{font-size:24rpx;color:#00834a;margin:0;display:inline}
.ticket-main .fact>view{transform:scale(.8)}.ticket-main .fact .pin-icon{transform:rotate(-45deg) scale(.8)}
.success .confirm{margin-top:68rpx}.success .secondary{margin-top:28rpx;background:transparent}
.success .flow-back{top:max(calc(36rpx + env(safe-area-inset-top)), var(--tm-custom-header-top, 0px));left:26rpx}
.cap-icon:after{content:"";position:absolute;left:7rpx;bottom:-8rpx;width:22rpx;height:6rpx;background:#007441;border-radius:3rpx}
.success .ticket .ticket-main{padding:24rpx 0}
.ticket-main .fact{font-size:24rpx}
.ticket-main .fact text{font-size:25rpx;font-weight:800}
.form .confirm{margin-top:72rpx}
.signup-scene{padding-bottom:132rpx}
.enrollment .form{padding-bottom:52rpx}
.form .form-label{padding-top:46rpx}
.success .success-heading{line-height:1.2}
.success .ticket{margin-top:56rpx}
.success .secondary{border:2rpx solid #00b868}
.festival-action button{border:3rpx solid #fff}
.festival-action .ab-main{background:linear-gradient(150deg,#03cf73,#00a75a)}
.festival-copy .festival-title.long{font-size:62rpx;max-width:89%}
.festival-copy .festival-title.extended{font-size:46rpx}
@media(max-width:350px){.announce-copy{font-size:36rpx}.attendance{font-size:24rpx;min-width:155rpx}.ticket-main .fact{font-size:22rpx}}
/* #ifdef MP-WEIXIN */
.page .subnav.overlay{padding-top:max(calc(var(--status-bar-height) + 90rpx), var(--tm-custom-header-top, 0px))}
.flow-title{margin-top:var(--status-bar-height)}
/* #endif */
.overlay .share-icon{position:relative;width:26rpx;height:22rpx;box-sizing:content-box;border-width:3rpx}
.share-icon>view{position:absolute;width:4rpx;height:27rpx;background:#171c1b;left:11rpx;top:-13rpx;border-radius:3rpx}
.share-icon>view:before{content:"";position:absolute;width:11rpx;height:11rpx;left:-5rpx;top:0;border-left:3rpx solid;border-top:3rpx solid;transform:rotate(45deg)}
.info-heading{position:relative;width:fit-content}
.info-heading:after{content:"";position:absolute;left:48%;right:-8%;height:12rpx;bottom:-6rpx;border-top:6rpx solid #ace69c;border-radius:50%;transform:rotate(-5deg)}
.success .ticket-main .fact text{font-size:26rpx}
.success .ticket-main .fact{margin-top:22rpx}
.enrollment .form .slot{line-height:1.5}

.page.group-detail {padding:0 0 calc(170rpx + env(safe-area-inset-bottom));background:white!important}
.group-detail .green-top {min-height:calc(186rpx + env(safe-area-inset-top))}
.community-cover {display:block;position:relative;width:calc(100% - 32rpx);height:294rpx;margin:-8rpx 16rpx 0;border-radius:23rpx}
.art-cover {background:url('/static/community-ui/03.png') 50% 16.1% / 313% 525% no-repeat}
.art-cover.sport {background-position:2% 78%;background-size:328% 625%}
.event-summary {padding:0 30rpx}
.event-title,.event-fact {display:flex;align-items:center;gap:12rpx;padding:24rpx 0;border-bottom:1rpx solid #e5ede7;font-size:27rpx}
.event-title text:first-child {font-size:34rpx;font-weight:800;flex:1;overflow-wrap:anywhere}
.event-title text + text,.exit-name {background:#def9e5;padding:7rpx 14rpx;border-radius:18rpx;font-size:24rpx;color:#007036}
.event-fact text {width:220rpx;flex:none;font-weight:650;color:#0e6b3c}
.group-detail .card {margin:0 28rpx;padding:22rpx 0;border-bottom:1rpx solid #e5ede7;border-radius:0}
.group-detail .desc {display:block;padding:22rpx;border-radius:22rpx;background:#ebf8ed;line-height:1.65}
.group-detail .festival-action,.exit-buttons {display:flex;gap:16rpx}
.group-detail .festival-action {position:fixed;z-index:50;bottom:0;left:0;right:0;padding:16rpx 24rpx calc(18rpx + env(safe-area-inset-bottom));background:white}
.group-detail .festival-action button,.exit-buttons button {flex:1;width:auto;margin:0;padding:0 12rpx;border-radius:48rpx;color:white;background:linear-gradient(120deg,#2cbc72,#008044);font-size:29rpx;font-weight:750;line-height:86rpx;height:86rpx}
.group-detail .festival-action .ab-danger {background:white;color:#096e3c;border:2rpx solid #096e3c}
.exit-mask {position:fixed;inset:0;z-index:3000;background:#101f2980;display:flex;align-items:flex-end}
.exit-panel::before{content:"";align-self:center;width:78rpx;height:8rpx;border-radius:8rpx;background:#cfd3d8}
.exit-panel {max-height:90vh;overflow-y:auto;background:white;border-radius:44rpx 44rpx 0 0;width:100%;padding:24rpx 28rpx calc(40rpx + env(safe-area-inset-bottom));box-sizing:border-box;text-align:center;display:flex;flex-direction:column;gap:26rpx;font-size:29rpx}
.exit-art {background:url('/static/community-ui/03.png') 92% 66.5% / 560% 633% no-repeat;width:410rpx;height:240rpx;align-self:center}
.exit-title {font-size:44rpx;font-weight:850}
.exit-name {max-width:100%;box-sizing:border-box;overflow-wrap:anywhere;align-self:center;font-size:29rpx;padding:12rpx 38rpx}
.exit-buttons button:last-child {background:white;color:#e3242b;border:2rpx solid #e3242b}


.group-detail .event-title text:last-child{color:white;background:linear-gradient(#4bcb6c,#079543)}
.group-detail .event-fact{padding:19rpx 0;gap:10rpx;color:#171d1a;font-size:26rpx}
.group-detail .event-fact text{width:172rpx;color:#172119}
.group-detail .event-fact .ci,.group-detail .sec-name .ci,.group-detail .desc .ci{color:#07853a}
.group-detail .card .sec-name::before{display:none}
.group-detail .card .desc{color:#18281b;font-size:26rpx;padding:20rpx 24rpx}
.group-detail .participant-list{display:flex;align-items:center;gap:10rpx;overflow:auto}
.group-detail .participant-list .participant{flex:none;width:78rpx}
.group-detail .participant-list .participant-avatar{width:74rpx;height:74rpx;border-radius:50%;background:#e2f7e9;color:#087446}
.group-detail .participant-list .participant-name{font-size:19rpx;color:#42574b}
.organizer{flex:none;text-align:center;font-weight:700;font-size:25rpx;margin-left:auto}
.organizer text{display:block;background:#e4f9db;color:#106d3b;font-size:21rpx;border-radius:20rpx;padding:4rpx 14rpx}
.group-detail .details-card .rule-note{margin-top:18rpx}
.group-detail .festival-action .ab-main+.ab-main{background:white;color:#087d39;border:2rpx solid #07853a;box-shadow:none}


.group-detail .event-fact .count-summary text{color:#00943d;font-weight:800;width:auto}
.group-detail .event-fact>text{width:184rpx}
.roster,.faces{display:flex;align-items:center}
.faces{flex:1;min-width:0;gap:7rpx}
.face{flex:0 1 92rpx;aspect-ratio:1;display:flex;align-items:center;justify-content:center;border-radius:50%;color:#076746;background:linear-gradient(140deg,#e1f7ef,#b1e6da);font-size:28rpx;font-weight:700}
.face:nth-child(2n){background:linear-gradient(145deg,#e8f4ff,#bbd9fb);color:#205482}
.face:nth-child(3n){background:linear-gradient(145deg,#fff5ce,#ffe2be);color:#88520a}
.roster .organizer{flex:0 0 136rpx;max-width:136rpx;overflow-wrap:anywhere;border-left:1rpx solid #dde7e1;padding-left:16rpx;margin-left:18rpx;font-size:27rpx}
.roster .organizer text{width:fit-content;margin:6rpx auto 0}
.group-detail .details-card .desc{display:flex;gap:12rpx;align-items:flex-start;white-space:pre-wrap;overflow-wrap:anywhere;background:linear-gradient(120deg,#e4f6e6,#f7fcf4);padding:24rpx 18rpx}
.group-detail .desc .ci{margin:4rpx 0 0}

</style>
