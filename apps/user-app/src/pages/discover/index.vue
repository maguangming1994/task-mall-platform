<template>
  <view class="page" :style="topSafeAreaStyle">
    <view class="discovery">
      <image class="sky" src="/static/campus-v2/discover.jpg" mode="aspectFill" />
      <view class="actions"><view @click="go('/pages/message/index')"><image src="/static/mine/msg-system.svg" /></view><view @click="onSearch"><view class="glass" /></view></view>
      <view class="discover-title">发现</view>
      <CampusSelector :access-token="auth.accessToken" :account-campus="auth.user?.campus" @change="loadDecoration" />
    </view>
    <DecorationRenderer
      v-if="decoration.sections.length"
      :page="decoration"
      @navigate="onNavigate"
      @search="onSearch"
    />
    <view v-else class="fallback">
      <view v-if="modules.isEnabled('module_community')" class="feature" @click="go(activities[0] ? '/pages/community-activity-detail/index?id='+activities[0].id : '/pages/community-activities/index')">
        <image :src="featuredCover || '/static/campus-v2/event.jpg'" mode="aspectFill" />
        <view class="caption"><view class="feature-title">{{ activities[0]?.title || '校园活动' }}</view><text>查看活动 ›</text></view>
      </view>
      <view v-if="links.length" class="panel grid">
        <view v-for="item in links" :key="item.title" @click="go(item.path)"><image :src="item.icon" />{{ item.title }}</view>
      </view>
      <view v-if="topics.length" class="panel topic-panel">
        <view class="row" @click="go('/pages/community/index?feed=discover')">热门话题 <text>更多 ›</text></view>
        <view class="topic-list">
          <view v-for="item in topics" :key="item.id" class="topic" @click="go(item.url)">
            <view class="topic-name"><text>#</text>{{ item.label }}</view>
            <view class="topic-count"><view class="heat" />{{ item.summary }}</view>
          </view>
        </view>
      </view>
      <view v-if="modules.isEnabled('module_community')" class="panel nearby-panel">
        <view class="row" @click="go('/pages/community-activities/index')">附近活动 <text>更多 ›</text></view>
        <view v-if="featured" class="activity" @click="go('/pages/community-activity-detail/index?id='+featured.id)">
          <view class="date">{{ schedule.week }}<text>{{ schedule.day }}</text></view>
          <view class="activity-info">
            <view class="event-name"><text class="event-symbol">{{ eventSymbol }}</text><text class="event-title">{{ featured.title }}</text></view>
            <view class="event-meta"><image src="/static/icons/icon-location.svg" /><text class="place">{{ featured.location || '校内' }}</text><text>{{ schedule.time }}</text></view>
          </view>
          <text class="more">{{ featured.can_join ? '报名' : '详情' }}</text>
        </view>
        <view v-else class="activity-empty" @click="activityState==='failed' ? loadDecoration() : go('/pages/community-activities/index')">
          {{ activityState==='loading' ? '活动加载中…' : activityState==='failed' ? '活动加载失败，点击重试' : '当前学校暂无活动，去活动大厅看看 ›' }}
        </view>
      </view>
      <view v-if="links.length" class="panel picks-panel"><view class="row">精选推荐</view>
        <view class="picks"><view v-for="item in links.slice(0,2)" :key="item.title" @click="go(item.path)"><image :src="item.art" mode="aspectFill" /><text>{{ item.title }} ›</text></view></view>
      </view>
    </view>
    <AppTabBar current-target="discover" />
  </view>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import CampusSelector from '@/components/CampusSelector.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { formatDateTime } from '@/utils/dateTime'
import { loadCommunityHome, listCommunityActivityCategories, listCommunityPosts, type CommunityCategory, listCommunityActivities, getCurrentCommunityTopic, communityActivityImageUrl, type CommunityActivity } from '@/api/community'
const auth = useAuthStore()
const modules = useModulesStore()
const activities = ref<CommunityActivity[]>([])
const activityState = ref<'loading'|'ready'|'failed'>('loading')
type TopicCard = { id: string; label: string; summary: string; url: string }
const topics = ref<TopicCard[]>([])
const featured = computed(() => activities.value[0])
const eventSymbol = computed(() => {
  const icons: Record<string,string> = { study:'✎', sports:'⚽', movie:'▶', gaming:'✦', travel:'✈' }
  return icons[featured.value?.category_code] || '♫'
})
const schedule = computed(() => {
  const stamp = formatDateTime(featured.value?.starts_at, '')
  if (!stamp) return { week:'日期', day:'待定', time:'' }
  const [year,month,day] = stamp.slice(0,10).split('-').map(Number)
  const weekday = new Date(Date.UTC(year, month-1, day)).getUTCDay()
  return { week:'周' + '日一二三四五六'[weekday], day:stamp.slice(5,10).replace('-','.'), time:stamp.slice(11) }
})
const featuredCover = computed(() => {
  const first = activities.value[0]?.images?.[0]
  return first ? communityActivityImageUrl(first) : ''
})
const links = computed(() => ([
  ['跑腿代办','/pages/tasks/index?category=errand','module_tasks','express'],
  ['AI 实验室','/pages-ai-lab/index?scope=user&source=discover','module_ai_lab','music'],
  ['幸运大转盘','/pages/lottery/index','module_lottery','bag'],
  ['学习助力','/pages/material/index','module_material','music'],
  ['快递代取','/pages-express/index','module_express_pickup','express'],
  ['在线课程','/pages-course/index','module_course','music'],
  ['二手闲置','/pages/second-hand/index','module_second_hand','bag'],
  ['技能服务','/pages/tasks/index?category=skill','module_tasks','express'],
] as const).map(([title,path,code,art],i)=>({ title,path,code,art:'/static/campus-v2/'+art+'.jpg',icon:'/static/campus-v2/icon'+i+'.jpg' }))
.filter(item=>['module_ai_lab','module_material'].includes(item.code) ? modules.isLaunched(item.code) : modules.isEnabled(item.code)))
function go(url:string){
  if(url.startsWith('/pages/tasks/index?category=')){
    uni.setStorageSync('task_mall_hall_category',url.split('category=')[1])
    url='/pages/tasks/index'
  }
  uni.navigateTo({url})
}
let version = 0
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import AppTabBar from '@/components/AppTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, fetchPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import { openDecorationLink } from '@/utils/decorationLink'

const topSafeAreaStyle = createTopSafeAreaStyle()
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())

async function loadDecoration() {
  const current = ++version
  const config = await fetchPageDecoration().catch(() => null)
  if (version !== current) return
  decoration.value = config?.pages.discover || emptyDecorationPage()
  activityState.value = 'loading'
  activities.value = []
  topics.value = []
  if (decoration.value.sections.length || !modules.isEnabled('module_community')) return
  const token = auth.accessToken || undefined
  const [nearby, popular, community, categories] = await Promise.all([
    listCommunityActivities({page_size: 1},token).catch(()=>null),
    getCurrentCommunityTopic().catch(()=>null),
    loadCommunityHome().catch(()=>null),
    listCommunityActivityCategories().catch(()=>null)
  ])
  if(current !== version) return
  activities.value = nearby?.items || []
  activityState.value = nearby ? 'ready' : 'failed'
  const cards: TopicCard[] = []
  const active = popular?.topic
  const communityUrl = '/pages/community/index?feed=discover'
  if (active) cards.push({
    id:'current-'+active.id, label:active.title.replace(/^#/, ''),
    summary:active.participant_count+' 人参与',
    url:communityUrl+(active.category_code ? '&category='+encodeURIComponent(active.category_code) : '')
  })
  const counts: Promise<void>[] = []
  for (const item of community?.hot_topics || []) {
    if (!item.enabled || cards.length >= 3) continue
    const label = item.label.replace(/^#\s*/, '')
    if (!label || cards.some(card => card.label === label)) continue
    const target = item.target === 'sport' ? 'sports' : item.target
    const category = categories?.items.find(c => c.code === target)
    const card = { id:item.id, label, summary:'查看话题', url:communityUrl }
    if (category || ['study','sports','movie','dining','carpool','group_buy','gaming','travel','other'].includes(target)) {
      card.url = '/pages/community-activities/index?category='+encodeURIComponent(target)
      card.summary = category?.count ? category.count+' 场活动' : '查看活动'
    } else if (['question','experience','guide','showcase'].includes(target)) {
      card.url += '&category='+target
      counts.push(listCommunityPosts(1,1,target as CommunityCategory['code'],token,'discover')
        .then(res => { card.summary = res.pagination.total+' 篇讨论' }).catch(()=>{}))
    } else if (target.startsWith('/pages/')) card.url = target
    cards.push(card)
  }
  if (!cards.length && !community) {
    for (const c of (categories?.items || []).filter(c => c.count).slice(0,3)) {
      cards.push({ id:c.code,label:c.label,summary:c.count+' 场活动',url:'/pages/community-activities/index?category='+c.code })
    }
  }
  topics.value = cards.map(card => ({...card}))
  await Promise.all(counts)
  if (current === version) topics.value = cards
}

onShow(() => { void loadDecoration() })
onPullDownRefresh(async () => {
  try { await loadDecoration() } finally { uni.stopPullDownRefresh() }
})

function onNavigate(link: string) { openDecorationLink(link) }
function onSearch() { uni.navigateTo({ url: '/pages/search/index' }) }
</script>

<style scoped>
.page{min-height:100vh;padding:var(--tm-custom-header-top,24rpx) 0 160rpx;background:linear-gradient(#b8f0ff,#fff9ee 560rpx,#faf7ef);color:#12261e}
.discovery{position:relative;height:194rpx;padding:22rpx 42rpx 0;box-sizing:border-box}
.sky{position:absolute;right:0;top:0;width:100%;height:108%;pointer-events:none;mask-image:linear-gradient(90deg,transparent,#000 42%,#000 57%,transparent 66%)}
.actions,.row,.activity,.picks{display:flex;align-items:center;gap:18rpx}
.actions{position:absolute;right:32rpx;top:42rpx;z-index:2}
.actions>view{display:flex;align-items:center;justify-content:center;width:70rpx;height:70rpx;background:white;border-radius:50%}
.actions image{width:42rpx;height:42rpx}
.glass{width:24rpx;height:24rpx;border:4rpx solid;border-radius:50%;position:relative}
.glass:after{content:'';position:absolute;width:16rpx;height:4rpx;background:#132920;bottom:-6rpx;right:-11rpx;transform:rotate(45deg)}
.discover-title{width:fit-content;pointer-events:none;font-size:52rpx;font-weight:900;position:relative}
.fallback{padding:0 22rpx}
.panel,.feature,.picks>view{background:white;border-radius:30rpx;box-shadow:0 10rpx 34rpx #7255270b;overflow:hidden}
.panel{margin-top:15rpx;padding:20rpx}
.feature,.picks>view{position:relative;height:268rpx;flex:1}
.feature image,.picks image{width:100%;height:100%}
.caption,.picks text{position:absolute;bottom:0;left:0;right:0;padding:54rpx 22rpx 20rpx;color:white;font-weight:800;font-size:32rpx;background:linear-gradient(transparent,#093421c9)}
.caption text,.more{flex-shrink:0;border-radius:48rpx;padding:10rpx 24rpx;color:white;background:#00b85c;font-size:24rpx}
.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14rpx 0;text-align:center;font-size:23rpx}
.grid image{width:84rpx;height:74rpx;display:block;margin:0 auto 8rpx;border-radius:24rpx}
.row{justify-content:space-between;font-weight:800;font-size:30rpx;margin-bottom:18rpx}
.row text{font-size:23rpx;font-weight:400;color:#69737e}
.caption{display:flex;align-items:center;justify-content:space-between;gap:14rpx}
.feature-title,.event-title,.place,.topic-name{min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.topic-panel,.nearby-panel{padding:18rpx 20rpx 16rpx}
.topic-panel .row,.nearby-panel .row{margin:0 6rpx 14rpx;color:#111923;font-size:30rpx}
.topic-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12rpx}
.topic{border-radius:28rpx;background:linear-gradient(125deg,#edf9ea,#f6f8ee);text-align:center;padding:10rpx 6rpx}
.topic-name{font-size:24rpx;font-weight:700;color:#132b25;line-height:1.4}
.topic-name text{color:#009e48;margin-right:7rpx;font-weight:900}
.topic-count{display:flex;align-items:center;justify-content:center;gap:7rpx;color:#586560;font-size:20rpx;line-height:1.5}
.heat{width:14rpx;height:18rpx;background:linear-gradient(135deg,#ff4800,#ffab17);border-radius:80% 5% 65% 50%;transform:rotate(26deg)}
.activity{gap:20rpx;padding:2rpx 4rpx 6rpx}
.date{flex:none;display:flex;align-items:center;justify-content:center;flex-direction:column;background:#e6f9ec;border-radius:20rpx;color:#00873c;font-size:23rpx;font-weight:700;width:110rpx;height:94rpx}
.date text{font-size:29rpx;line-height:1.3}
.activity-info{flex:1;min-width:0}
.event-name,.event-meta{display:flex;align-items:center;gap:10rpx}
.event-name{font-weight:700;font-size:26rpx;color:#111923}
.event-symbol{color:#ff637c;font-size:34rpx;line-height:1;flex:none}
.event-meta{margin-top:7rpx;font-size:21rpx;color:#677282;white-space:nowrap}
.event-meta image{width:23rpx;height:23rpx;opacity:.55;flex:none}
.event-meta text:last-child{flex:none}
.activity .more{padding:12rpx 30rpx;font-size:26rpx;font-weight:700;background:linear-gradient(140deg,#32d674,#00aa51);box-shadow:0 6rpx 16rpx #00aa5033}
.actions>view{box-shadow:0 4rpx 16rpx #20473310}
.activity-empty{padding:24rpx 0;text-align:center;font-size:24rpx;color:#64766c;background:#f3f9f3;border-radius:20rpx}
.picks-panel{background:transparent;box-shadow:none;padding:4rpx 0 24rpx}
.picks-panel .row{margin:0 6rpx 12rpx}
.picks>view{height:211rpx;border-radius:22rpx}
.picks text{font-size:26rpx;padding:52rpx 18rpx 16rpx}
.page{padding-bottom:calc(192rpx + env(safe-area-inset-bottom))}
</style>
