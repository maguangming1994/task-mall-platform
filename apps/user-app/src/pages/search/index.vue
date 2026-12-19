<template>
  <view :style="navAreaStyle" class="page" :class="{landing: !searched}">
    <view v-if="!searched" class="search-scene">
      <view class="school-art"><image src="/static/campus-v2/signup.jpg" mode="scaleToFill" /></view><view class="skyline"><image src="/static/campus-v2/search.jpg" mode="scaleToFill" /></view>
      <view class="branches"><image src="/static/campus-v2/task.jpg" mode="scaleToFill" /></view>
      <view class="scene-back" @click="goBack">‹</view>
      <view class="scene-title">搜索</view>
      <text>搜任务 / 搜商品 / 搜闲置</text>
    </view>
    <view class="head">
      <view v-if="searched" class="back" @click="goBack"><text class="back-ic">‹</text></view>
      <view class="search-box" @click="focusSearch">
        <view class="search-ic" />
        <input
          v-model.trim="keyword"
          class="search-input"
          placeholder="搜任务 / 搜商品 / 搜闲置"
          confirm-type="search"
          :focus="searchFocused"
          @blur="searchFocused = false"
          @confirm="doSearch"
        />
        <text v-if="keyword" class="search-clear" @click="clearKeyword">×</text>
      </view>
      <text class="search-btn" @click="doSearch">搜索</text>
    </view>

    <scroll-view scroll-x class="tab-scroll" :show-scrollbar="false">
      <view class="tabs">
        <view v-for="t in tabs" :key="t.value" :class="['tab', { on: tab === t.value }]" @click="tab = t.value">{{ t.label }}</view>
        <view v-if="searched" class="filter-toggle" :class="{current:filterMode!==0}" @click="filterOpen=!filterOpen"><view class="funnel" />{{ filterLabels[filterMode] }}</view>
      </view>
    </scroll-view>
    <view v-if="searched && filterOpen" class="filter-options">
      <text v-for="(label,i) in filterLabels" :key="label" :class="{current:i===filterMode}" @click="filterMode=i;filterOpen=false">{{ i===0 ? '全部结果' : label }}</text>
    </view>

    <!-- 未搜索：历史 + 热门 -->
    <template v-if="!searched">
      <view v-if="history.length" class="card">
        <view class="sec-title">
          <text class="sec-h">搜索历史</text>
          <text class="sec-clear" @click="clearHistory">清空</text>
        </view>
        <view class="kw-wrap">
          <text v-for="h in history" :key="h" class="kw" @click="applyKeyword(h)">{{ h }}</text>
        </view>
      </view>
      <view class="card">
        <view class="sec-title"><text class="sec-h"><text class="flame" />热门搜索</text></view>
        <view class="kw-wrap">
          <text v-for="(h, i) in hotKeywords" :key="h" class="kw hot" @click="applyKeyword(h)">
            <text v-if="i < 3" class="kw-rank">{{ i + 1 }}</text>{{ h }}
          </text>
        </view>
      </view>
      <view class="card">
        <view class="sec-title"><text class="sec-h">为你推荐</text></view>
        <view class="suggestions">
          <view v-for="entry in suggestions" :key="entry.image" class="suggest" @click="visit(entry.path)">
            <image :src="'/static/campus-v2/'+entry.image+'.jpg'" mode="aspectFill" />
            <view>{{ entry.name }}</view><view class="suggest-copy">{{ entry.copy }}</view><text>{{ entry.action }} ›</text>
          </view>
        </view>
      </view>
    </template>

    <!-- 搜索结果 -->
    <template v-else>
      <view class="sorts">
        <text :class="{current:sortBy==='default'}" @click="sortResults('default')">综合排序</text>
        <text :class="{current:sortBy==='price'}" @click="sortResults('price')">价格 {{ sortBy==='price' && ascending ? '↑' : '↓' }}</text>
        <text :class="{current:sortBy==='points'}" @click="sortResults('points')">积分 {{ sortBy==='points' && ascending ? '↑' : '↓' }}</text>
        <text :class="{current:sortBy==='latest'}" @click="sortResults('latest')">最新发布</text>
      </view>
      <view v-if="!loading && tab === 'all' && failedTabs.length && !searchFailed" class="card retry-search" @click="doSearch">部分分类加载失败，点击重试</view>
      <view v-if="loading" class="card">
        <view v-for="i in 3" :key="i" class="r-item">
          <view class="r-cover tm-skeleton" />
          <view class="r-main"><view class="skel-line tm-skeleton" /><view class="skel-line short tm-skeleton" /></view>
        </view>
      </view>
      <view v-else-if="searchFailed" class="card retry-search" @click="doSearch">搜索暂时不可用，点击重试</view>
      <view v-else-if="filteredResults.length" class="result-list">
        <view v-for="r in filteredResults" :key="r.kind + r.id" class="r-item" @click="openResult(r)">
          <view class="result-art">
            <image v-if="r.cover" class="r-cover" :src="r.cover" mode="aspectFill" />
            <image v-else class="r-cover placeholder" :src="r.kind === 'task' ? '/static/campus-v2/msg1.jpg' : '/static/campus-v2/msg2.jpg'" mode="aspectFit" />
            <text class="tag" :class="r.tagClass">{{ r.tagLabel }}</text>
          </view>
          <view class="r-main">
            <view class="r-title">
              <text class="r-title-text">{{ r.title }}</text>
              <view v-if="r.kind!=='task'" class="favorite" :class="{saved:r.saved}" role="button" :aria-label="r.saved?'取消收藏':'收藏'" @click.stop="toggleSaved(r)">{{ r.saved ? '♥' : '♡' }}</view>
            </view>
            <text class="r-price">{{ r.priceText }}</text>
            <view class="result-foot"><text class="r-meta">{{ r.meta }}</text><text v-if="r.date && r.date.length >= 10" class="r-date">{{ r.date.slice(5,10) }}</text></view>
          </view>
        </view>
      </view>
      <view v-else-if="filterMode" class="empty">
        <text class="empty-title">没有符合筛选条件的结果</text>
        <button class="empty-btn" @click="filterMode=0;filterOpen=false">清除筛选</button>
      </view>
      <view v-else class="empty">
        <text class="empty-title">没有找到「{{ searchedKeyword }}」相关内容</text>
        <text class="empty-copy">换个关键词试试，或去任务大厅逛逛</text>
        <button class="empty-btn" @click="goTasks">去看任务</button>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { computed, ref } from 'vue'
import { favoriteProduct, unfavoriteProduct, favoriteSecondHandItem, unfavoriteSecondHandItem, listFavoriteProducts } from '@/api/activity'
import { navigateToLogin } from '@/utils/authRedirect'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { useAuthStore } from '@/stores/auth'
import { listHallTasks, type HallTask } from '@/api/tasks'
import { taskRewardSummary } from '@/utils/taskReward'
import { listProducts, type MallProduct } from '@/api/products'
import { listSecondHandItems, type SecondHandItem } from '@/api/second-hand'
import { resolveApiAssetUrl } from '@/api/http'

const auth = useAuthStore()

type TabValue = 'all' | 'task' | 'product' | 'sh'
const tabs: Array<{ value: TabValue; label: string }> = [
  { value: 'all', label: '综合' },
  { value: 'task', label: '任务' },
  { value: 'product', label: '商品' },
  { value: 'sh', label: '闲置' },
]

interface SearchResult {
  kind: 'task' | 'product' | 'sh'
  id: string
  title: string
  cover: string
  meta: string
  date?: string | null
  cash?: number
  points?: number
  priceText: string
  saved?: boolean
  tagLabel: string
  tagClass: string
}

const suggestions = [
  { image:'music', name:'校园活动', copy:'发现新活动', action:'去看看', path:'/pages/community-activities/index' },
  { image:'express', name:'快递代取', copy:'省时省心', action:'去下单', path:'/pages-express/index' },
  { image:'bag', name:'校园商城', copy:'精选好物', action:'去逛逛', path:'/pages/products/index' },
]
function visit(url: string) { uni.navigateTo({url}) }
const sortBy = ref<'default' | 'price' | 'points' | 'latest'>('default')
const ascending = ref(true)
function sortResults(key: typeof sortBy.value) {
  ascending.value = sortBy.value === key ? !ascending.value : key === 'price'
  sortBy.value = key
}
const keyword = ref('')
const searchFocused = ref(true)

function focusSearch() {
  searchFocused.value = true
}
const searchedKeyword = ref('')
const tab = ref<TabValue>('all')
const searched = ref(false)
const loading = ref(false)
const history = ref<string[]>([])
const hotKeywords = ['取快递', '键盘', '帆布包', '答疑', '台灯', '毕业照']

const tasks = ref<HallTask[]>([])
const products = ref<MallProduct[]>([])
const shItems = ref<SecondHandItem[]>([])

const HISTORY_KEY = 'search_history'

onLoad((query) => {
  try {
    history.value = uni.getStorageSync(HISTORY_KEY) || []
  } catch { history.value = [] }
  if (query?.keyword) {
    keyword.value = decodeURIComponent(query.keyword)
    doSearch()
  }
})

const filterOpen = ref(false)
const filterMode = ref(0)
const filterLabels = ['筛选', '现金', '积分']

const filteredResults = computed<SearchResult[]>(() => {
  if (!searched.value) return []
  let list: SearchResult[] = []
  if (tab.value === 'all' || tab.value === 'task') {
    for (const t of tasks.value) {
      const pts = t.rewards?.find((r) => r.type === 'points')?.points
      list.push({
        kind: 'task',
        date: t.published_at, id: t.id,
        title: t.title,
        cover: t.cover_image_url || '',
        meta: `${t.publisher?.display_name || '校园任务官'} · 剩余 ${t.remaining_reward_slots} 名额`,
        points: pts || undefined,
        priceText: taskRewardSummary(t.rewards),
        tagLabel: '任务',
        tagClass: 'tag-green',
      })
    }
  }
  if (tab.value === 'all' || tab.value === 'product') {
    for (const p of products.value) {
      const options = p.skus?.[0]?.purchase_options?.filter(o => o.enabled) || []
      const opt = options.find(o => filterMode.value === 1 ? o.purchase_mode !== 'points'
        : filterMode.value === 2 ? o.purchase_mode !== 'cash' : true)
      const cash = opt && opt.purchase_mode !== 'points' ? opt.cash_amount / 100 : undefined
      const points = opt && opt.purchase_mode !== 'cash' ? opt.points : undefined
      const priceText = [
        cash !== undefined ? '¥' + cash.toFixed(2) : '',
        points !== undefined ? points.toLocaleString() + ' 积分' : '',
      ].filter(Boolean).join(' + ') || '—'
      list.push({
        kind: 'product',
        date: 'created_at' in p ? String(p.created_at) : null, id: p.id,
        title: p.name,
        cover: p.cover_file_id ? resolveApiAssetUrl(p.cover_file_id) : '',
        meta: `${p.category?.name || '商城'} · 库存 ${p.skus?.[0]?.stock ?? 0}`,
        cash, points, priceText,
        saved: p.favorited_by_me,
        tagLabel: '商品',
        tagClass: 'tag-blue',
      })
    }
  }
  if (tab.value === 'all' || tab.value === 'sh') {
    for (const s of shItems.value) {
      list.push({
        kind: 'sh',
        date: s.created_at, id: s.id,
        title: s.title,
        cover: s.cover ? resolveApiAssetUrl(s.cover) : '',
        meta: `${s.seller?.nickname || '同学'} · ${s.location || '校内'}`,
        cash: Number(s.price),
        priceText: `¥${s.price}`,
        saved: s.favorited_by_me,
        tagLabel: '二手闲置',
        tagClass: 'tag-orange',
      })
    }
  }
  if (filterMode.value === 1) list = list.filter(row => row.cash !== undefined)
  if (filterMode.value === 2) list = list.filter(row => row.points !== undefined)
  if (sortBy.value === 'default') return list
  const metric = (row: SearchResult) => {
    if (sortBy.value === 'latest') return Date.parse(row.date || '')
    return (sortBy.value === 'price' ? row.cash : row.points) ?? NaN
  }
  return list.sort((a,b) => {
    const x = metric(a), y = metric(b)
    if (isNaN(x) || isNaN(y)) return Number(isNaN(x)) - Number(isNaN(y))
    return sortBy.value !== 'latest' && ascending.value ? x-y : y-x
  })
})

const saving = new Set<string>()
async function toggleSaved(row: SearchResult) {
  const token = auth.accessToken
  if (!token) return navigateToLogin()
  const key = row.kind + row.id
  if (saving.has(key) || row.kind === 'task') return
  const source = row.kind === 'sh' ? shItems.value.find(x => x.id === row.id) : products.value.find(x => x.id === row.id)
  if (!source) return
  saving.add(key)
  try {
    const change = row.kind === 'sh'
      ? (source.favorited_by_me ? unfavoriteSecondHandItem : favoriteSecondHandItem)
      : (source.favorited_by_me ? unfavoriteProduct : favoriteProduct)
    const result = await change(token, row.id)
    source.favorited_by_me = result.favorited
    uni.showToast({title:result.favorited ? '已收藏' : '已取消收藏',icon:'none'})
  } catch { uni.showToast({title:'收藏操作失败，请重试',icon:'none'}) }
  finally { saving.delete(key) }
}

async function syncProductFavorites(version: number) {
  const token = auth.accessToken
  if (!token || !products.value.length) return
  const pending = products.value.filter(p => p.favorited_by_me === undefined)
  const remaining = new Set(pending.map(p => p.id))
  for (let page = 1; remaining.size; page++) {
    const data = await listFavoriteProducts(token,page,50).catch(()=>null)
    if (!data || version !== searchVersion || token !== auth.accessToken) return
    for (const item of data.items) remaining.delete(item.id)
    if (!data.items.length || page * data.pagination.page_size >= data.pagination.total) break
  }
  for (const product of pending) {
    if (product.favorited_by_me === undefined && !saving.has('product'+product.id)) product.favorited_by_me = !remaining.has(product.id)
  }
}
let searchVersion = 0
onShow(() => {
  if (searched.value && !loading.value && searchedKeyword.value === keyword.value) void doSearch()
})
const failedTabs = ref<TabValue[]>([])
const searchFailed = computed(() => tab.value === 'all'
  ? failedTabs.value.length === 3
  : failedTabs.value.includes(tab.value))

async function doSearch() {
  const kw = keyword.value.trim()
  if (!kw) return
  const version = ++searchVersion
  filterOpen.value = false
  if (searchedKeyword.value !== kw) filterMode.value = 0
  searchedKeyword.value = kw
  searched.value = true
  if (history.value[0] !== kw) saveHistory(kw)
  loading.value = true
  failedTabs.value = []
  const [hall, shop, idle] = await Promise.allSettled([
    listHallTasks({ keyword: kw }, auth.accessToken),
    listProducts(undefined, kw),
    listSecondHandItems(auth.accessToken || undefined, { keyword: kw, page_size: 50 }),
  ])
  if (version !== searchVersion) return
  tasks.value = hall.status === 'fulfilled' ? hall.value.items : []
  products.value = shop.status === 'fulfilled' ? shop.value.items : []
  shItems.value = idle.status === 'fulfilled' ? idle.value.items : []
  void syncProductFavorites(version)
  if (hall.status === 'rejected') failedTabs.value.push('task')
  if (shop.status === 'rejected') failedTabs.value.push('product')
  if (idle.status === 'rejected') failedTabs.value.push('sh')
  loading.value = false
}
function saveHistory(kw: string) {
  const list = [kw, ...history.value.filter((h) => h !== kw)].slice(0, 10)
  history.value = list
  try { uni.setStorageSync(HISTORY_KEY, list) } catch { /* noop */ }
}

function clearHistory() {
  history.value = []
  try { uni.removeStorageSync(HISTORY_KEY) } catch { /* noop */ }
}

function applyKeyword(kw: string) {
  keyword.value = kw
  doSearch()
}

function clearKeyword() {
  ++searchVersion
  loading.value = false
  keyword.value = ''
  filterMode.value = 0
  filterOpen.value = false
  searched.value = false
}

function openResult(r: SearchResult) {
  if (r.kind === 'task') uni.navigateTo({ url: `/pages/task-detail/index?id=${r.id}` })
  else if (r.kind === 'product') uni.navigateTo({ url: `/pages/product-detail/index?id=${encodeURIComponent(r.id)}` })
  else uni.navigateTo({ url: `/pages/second-hand-detail/index?id=${r.id}` })
}

function goTasks() { uni.reLaunch({ url: '/pages/tasks/index' }) }
function goBack() {
  if (searched.value) { clearKeyword(); searched.value = false; return }
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({url:'/pages/index/index'})
}
</script>

<style scoped>
.page{min-height:100vh;background:#F4F6F4;padding-bottom:40rpx}
.head{display:flex;align-items:center;gap:16rpx;padding:20rpx 24rpx;background:#fff;position:sticky;top:0;z-index:10}
.back{width:56rpx;height:56rpx;display:flex;align-items:center;justify-content:center}
.back-ic{font-size:48rpx;color:#191B1F;line-height:1}
.search-box{flex:1;height:68rpx;border-radius:34rpx;background:#F4F6F4;display:flex;align-items:center;gap:10rpx;padding:0 24rpx}
.search-ic{width:23rpx;height:23rpx;border:2rpx solid #87959c;border-radius:50%;position:relative;flex:none;margin-right:8rpx}
.search-ic:after{content:"";position:absolute;background:#87959c;width:12rpx;height:2rpx;bottom:-4rpx;right:-8rpx;transform:rotate(45deg)}
.search-input{flex:1;font-size:26rpx;color:#191B1F}
.search-clear{font-size:36rpx;color:#AEB3BB;padding:0 8rpx}
.search-btn{font-size:28rpx;color:#08A152;font-weight:600}
.tab-scroll{background:#fff;border-bottom:1rpx solid #EDEFEF}
.tabs{display:flex;gap:12rpx;padding:16rpx 24rpx}
.tab{padding:10rpx 28rpx;border-radius:28rpx;background:#F4F6F4;font-size:26rpx;color:#767C85;white-space:nowrap}
.tab.on{background:#E7F9EF;color:#08A152;font-weight:600}
.card{background:#fff;border-radius:24rpx;margin:20rpx 24rpx 0;padding:24rpx}
.sec-title{display:flex;align-items:center;justify-content:space-between;margin-bottom:16rpx}
.sec-h{font-size:28rpx;font-weight:700;color:#191B1F}
.sec-clear{font-size:24rpx;color:#AEB3BB}
.kw-wrap{display:flex;flex-wrap:wrap;gap:16rpx}
.kw{padding:12rpx 24rpx;border-radius:28rpx;background:#F4F6F4;font-size:24rpx;color:#191B1F}
.kw.hot{background:#FFF8F2}
.kw-rank{color:#F2620A;font-weight:800;margin-right:6rpx}
.result-count{padding:20rpx 24rpx 0;font-size:24rpx;color:#AEB3BB}
.r-item{display:flex;align-items:center;gap:20rpx;padding:20rpx 0;border-bottom:1rpx solid #F5F6F6}
.r-item:last-child{border-bottom:0}
.r-cover{width:112rpx;height:112rpx;border-radius:16rpx;flex:none;background:#F4F6F4}
.r-cover.placeholder{display:flex;align-items:center;justify-content:center;font-size:36rpx;color:#AEB3BB}
.r-main{flex:1;min-width:0}
.r-title{display:flex;align-items:center;gap:8rpx}
.r-title-text{font-size:26rpx;font-weight:600;color:#191B1F;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:360rpx}
.tag{font-size:20rpx;padding:4rpx 12rpx;border-radius:8rpx;flex:none}
.tag-green{background:#E7F9EF;color:#08A152}
.tag-blue{background:#EAF2FF;color:#3B82F6}
.tag-orange{background:#FFF2E5;color:#F2620A}
.r-meta{font-size:22rpx;color:#AEB3BB;margin-top:8rpx;display:block}
.r-price{font-size:30rpx;font-weight:800;color:#F2620A;flex:none}
.r-price.points{color:#08A152}
.empty{display:flex;flex-direction:column;align-items:center;padding:120rpx 48rpx;gap:16rpx}
.empty-title{font-size:28rpx;font-weight:600;color:#191B1F}
.empty-copy{font-size:24rpx;color:#AEB3BB}
.empty-btn{margin-top:16rpx;padding:0 48rpx;height:72rpx;line-height:72rpx;border-radius:36rpx;background:linear-gradient(135deg,#12D978,#08A152);color:#fff;font-size:26rpx;font-weight:600}
.skel-line{height:28rpx;border-radius:8rpx;margin:10rpx 0}
.skel-line.short{width:60%}
.tm-skeleton{background:linear-gradient(90deg,#F0F2F0 25%,#E8EBE8 50%,#F0F2F0 75%);background-size:400% 100%;animation:sk 1.2s ease infinite}
@keyframes sk{0%{background-position:100% 0}100%{background-position:-100% 0}}

.page{background:linear-gradient(160deg,#c8f5eb,transparent 300rpx),#faf7f1;padding-top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px))}
.search-scene{height:380rpx;position:relative;text-align:center;color:#063f32;background:linear-gradient(#aeeff1,#e1fafa 52%,#fdfde6 78%,#d7f7e9);font-size:28rpx;overflow:hidden}
.skyline,.branches{position:absolute;overflow:hidden;pointer-events:none}
.school-art{position:absolute;top:116rpx;right:0;width:172rpx;height:176rpx;overflow:hidden;mask-image:linear-gradient(110deg,transparent 22%,#000 65%)}
.school-art image{width:208rpx;height:250rpx}
.skyline{top:219rpx;left:0;width:100%;height:75rpx;mask-image:linear-gradient(transparent,#000 50%)}
.skyline image{width:100%;height:150rpx}
.branches{right:0;top:0;width:290rpx;height:142rpx;transform:scaleX(-1);mask-image:radial-gradient(ellipse at top left,#000 12%,transparent 73%)}
.branches image{width:800rpx;height:342rpx}
.scene-title{position:relative;font-weight:900;font-size:58rpx;padding:98rpx 0 5rpx;line-height:1.3}
.search-scene>text{position:relative}
.scene-back{position:absolute;left:20rpx;top:54rpx;font-size:64rpx;width:72rpx;color:#122820}
.head{background:#e1faf3;padding:28rpx 24rpx;top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px))}
.search-box{background:#fff;min-width:0}
.landing .head{margin:-86rpx 30rpx 16rpx;padding:7rpx;background:white;border:3rpx solid #0aba61;border-radius:58rpx;box-shadow:0 12rpx 42rpx #0a985720;position:relative}
.landing .search-btn,.suggest text,.tab.on{background:linear-gradient(135deg,#32db72,#00a950);border-radius:60rpx;color:white}
.landing .search-btn{padding:14rpx 32rpx}
.tab-scroll{background:transparent;border:0}
.tabs{gap:18rpx;padding:20rpx 32rpx}
.tab{background:#ffffffc9;padding:12rpx 28rpx;border-radius:60rpx}
.card,.r-item{margin:22rpx 24rpx;background:#fff;border-radius:30rpx;padding:26rpx;box-shadow:0 12rpx 34rpx #6045120b}
.kw.hot{background:#fff6ee;color:#212822}
.suggestions,.sorts{display:flex;justify-content:space-between;gap:12rpx}
.suggest{flex:1;min-width:0;text-align:center;border-radius:26rpx;background:#eff9ee;overflow:hidden;font-size:26rpx;font-weight:700;padding-bottom:24rpx}
.suggest:first-child{background:#fff1ed}.suggest:nth-child(2){background:#fff9ef}
.suggest image{width:100%;height:218rpx;margin-bottom:16rpx}
.suggest text{display:inline-block;margin-top:18rpx;font-size:23rpx;padding:10rpx 24rpx}
.sorts{margin:0 28rpx;padding:22rpx 4rpx;border-block:1px solid #0001;font-size:24rpx}
.current{color:#009d4d;font-weight:700}
.result-list .r-item{align-items:stretch;padding:16rpx;margin:14rpx 22rpx;gap:20rpx}
.result-art{position:relative;flex:none;width:230rpx}
.result-list .r-cover{display:flex;width:230rpx;height:230rpx;border-radius:22rpx;align-items:center;justify-content:center}
.result-art .tag{position:absolute;top:0;left:0;border-radius:20rpx 0 18rpx 0;color:white;background:#07b960;padding:6rpx 16rpx;font-size:22rpx}
.result-art .tag-orange{background:#ff7927}
.result-list .r-main{display:flex;flex-direction:column;padding:5rpx 2rpx;gap:10rpx}
.r-title-text{font-size:28rpx;white-space:normal;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow-wrap:anywhere;max-width:100%}
.result-foot{display:flex;align-items:center;gap:10rpx;color:#78838a;font-size:21rpx}
.r-meta{flex:1;margin:0;color:inherit;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.result-list .r-price{margin-top:auto;font-weight:800;font-size:34rpx;color:#00a34d}
.page:not(.landing) .tabs{align-items:center;justify-content:space-between;gap:0}
.page:not(.landing) .tab{background:none;padding:12rpx 8rpx;color:#49555a;font-size:28rpx}
.page:not(.landing) .tab.on{color:#008749;border-radius:0;box-shadow:inset 0 -4rpx #00bd64}
.filter-toggle,.filter-options{display:flex;align-items:center;gap:12rpx;font-size:26rpx}
.filter-options{background:white;justify-content:space-around;padding:22rpx;margin:0 24rpx;border-radius:22rpx}
.funnel{width:26rpx;height:26rpx;background:currentColor;clip-path:polygon(0 0,100% 0,60% 53%,60% 85%,40% 100%,40% 53%)}
.landing{background:linear-gradient(#c7f9ec 330rpx,#faf7f1 610rpx)}
.landing .head{margin:-94rpx 36rpx 18rpx}
.landing .card{margin:22rpx 30rpx;padding:24rpx;border:0;background:#ffffffea}
.landing .kw{padding:12rpx 18rpx;max-width:100%;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;box-sizing:border-box}
.landing .kw-wrap{gap:14rpx 10rpx}
.landing .kw.hot{padding:12rpx 15rpx}
.result-list .r-price{overflow-wrap:anywhere}
.flame{display:inline-block;width:21rpx;height:28rpx;border-radius:75% 8% 70% 65%;transform:rotate(25deg);background:linear-gradient(135deg,#ff4a00,#ffb20c);margin-right:14rpx;vertical-align:middle}
.suggest-copy{font-weight:400;margin-top:3rpx;font-size:23rpx}
.suggest text{margin-top:14rpx;padding:10rpx 22rpx}
.suggest image{height:224rpx;margin-bottom:8rpx}
.empty-title{overflow-wrap:anywhere;max-width:100%}
.retry-search{text-align:center;color:#087945;font-size:26rpx;padding:28rpx}
.r-title{align-items:flex-start;justify-content:space-between}
.favorite{font-size:42rpx;color:#718087;line-height:1.1;padding:8rpx 12rpx 20rpx;margin:-8rpx -10rpx -14rpx 0;flex:none}
.favorite.saved{color:#f05263}
.sec-clear{color:#6b7880}
.kw.hot .kw-rank{color:#f26312}
.result-list .r-cover.placeholder{background:#fff8ee;box-sizing:border-box;padding:24rpx}
</style>
