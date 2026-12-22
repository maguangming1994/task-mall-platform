import { capturePath } from './comparison-captures.mjs'
import { createHash } from 'node:crypto'
import fs from 'node:fs'
import path from 'node:path'

const out = path.resolve(import.meta.dirname, '../reports/latest-design-comparison')
fs.mkdirSync(out, {recursive:true})
const root = '../../design/最新设计稿'
const groups = `ai AI实验室
实验室首页 生成记录 购买创作点 AI文案 AI图片 AI视频
@ai-lab/index @ai-lab/tasks @ai-lab/credits @ai-lab/copy @ai-lab/image @ai-lab/video
campus-ui 校园首页
首页 任务流 签到成功 发现 搜索 搜索结果 消息 任务消息 聊天 活动专题 报名 报名成功
index index index discover search search message notifications chat-detail community-activity-detail community-activity-detail community-activity-detail
community 社区
校园墙 动态详情 商品动态 发布帖子 发布检查 广告投放 校园组团 活动详情 退出活动
community community-detail community community-compose community-compose community-ad community-activities community-activity-detail community-activity-detail
life 校园生活
校园校历 活动详情 提醒设置 校园拼车 发布拼车 行程详情 骑手认证 审核中 认证通过 帮助与反馈 联系客服 意见反馈 会话列表 快捷回复 聊天详情
campus-calendar campus-calendar campus-calendar carpool carpool-publish carpool-detail rider-verification rider-verification rider-verification support support support chat chat-detail chat-detail
login 登录与协议
手机号登录 验证码 协议确认 协议与隐私 协议详情 授权管理
login login login legal legal-consent legal
mall 积分商城
商城首页 推荐 热卖榜 商品详情 选择规格 商品介绍 购物车 确认订单 支付结果 我的订单 虚拟交付 物流详情 售后服务 申请售后 售后进度 券包空状态 领券中心 我的券 收货地址 新增地址 隐私管理 售后加载 申请异常 首次领券
products products products product-detail product-detail product-detail cart checkout payment-result orders order-detail order-detail after-sales after-sale-apply after-sale-detail coupons coupon-center coupons addresses addresses addresses after-sales after-sale-apply coupon-center
market 二手市场
闲置市场 闲置详情 发布闲置 我发布的 闲置订单 订单详情
second-hand second-hand-detail second-hand-publish second-hand-my second-hand-orders second-hand-order-detail
meui 个人中心
我的 全部服务 消息中心 我的收藏 我的关注 账号安全 我的资产 资产明细 余额充值 提现 银行卡 实名认证 隐私与账号 个人数据副本 注销账号
account services notifications user-activity follows account-security assets assets-detail wallet-recharge withdraw bank-cards identity-verification privacy data-export account-cancel
parcel 快递代取
快递代取 发布代取 代取详情 跑腿未认证 我的跑腿 跑腿大厅
@express/index @express/create @express/detail @express/runner-hall @express/runner-center @express/runner-hall
promo 地推推广
地推中心 团队广场 我的地推团队 推广任务 我的推广位 地推收益
push-center push-teams push-my-team push-tasks push-positions push-earnings
study 学习中心
资料共享 资料详情 我的获取 投稿资料 我的投稿 提交需求 在线课程 课程详情 课程目录 课程包加载 课程包空状态 我的课程
material material-detail material-fetches material-post material-post material-request @course/index @course/detail @course/catalog @course/packages @course/packages @course/my
talent 达人中心
达人专区 未入驻 达人中心 基础资料 联系方式 平台账号 未申请 审核中 补充资料 资料与账号管理 编辑资料 添加平台账号 达人任务大厅 任务详情 我的任务
@talent/hub @talent/center @talent/center @talent/apply @talent/apply @talent/apply @talent/progress @talent/progress @talent/progress @talent/accounts @talent/accounts @talent/accounts @talent/tasks task-detail tasks
tasks 任务中心
任务大厅 筛选 我的任务 任务详情 任务规则 接单确认 任务提交 提交材料 提交成功 每日签到 签到成功 积分记录 幸运转盘 中奖结果 中奖记录
tasks tasks tasks task-detail task-detail task-detail task-claim task-claim task-claim check-in check-in check-in lottery lottery lottery
circle-ui 圈子
探索圈子 查询结果 发现圈子 圈子首页 圈子动态 发布动态 动态详情 评论互动 动态管理 圈内任务 学习打卡 打卡成功 圈内课程 课程详情 课程学习 圈内资料 资料详情 投喂资料 圈内考试 在线考试 考试结果 圈公告 公告已读 发布公告 圈成员 成员管理 成员操作 圈主工作台 圈子管理 邀请海报 消息中心 消息设置 我的圈子
pages/circles/index pages/circles/index pages/circles/index pages-circle/home/index pages-circle/posts/index pages-circle/compose/index pages-circle/post-detail/index pages-circle/post-detail/index pages-circle/posts/index pages-circle/tasks/index pages-circle/checkin/index pages-circle/checkin/index pages-circle/courses/index pages-circle/course-detail/index pages-circle/course-learn/index pages-circle/materials/index pages-circle/material-detail/index pages-circle/material-post/index pages-exam/index?from=circle pages-exam/index?from=circle pages-exam/index?from=circle pages-circle/announcements/index pages-circle/announcements/index pages-circle/mine/index?section=publish pages-circle/members/index pages-circle/mine/index?section=members pages-circle/mine/index?section=members pages-circle/mine/index pages-circle/settings/index pages-circle/invite/index pages/notifications/index?category=circle pages/notifications/index?category=circle pages-circle/mine/index`.split('\n')
// 画面序号从 1 开始。仅列入检查过的本地截图，避免把登录跳转或骨架屏当作业务页面。
const live = {
  ai:[2,3,4,5,6], 'campus-ui':[1,4,5,7], community:[1,7], life:[1,4,10,12],
  login:[1,4], mall:[1], market:[1], meui:[2], parcel:[1,2],
  study:[1,7,11,12], talent:[1,4,7,13], tasks:[1], 'circle-ui':[]
}
const archive = {
  'campus-ui': n => ['campus-review/'+(n-1), '历史对照 · 游客或组件示例'],
  community: n => ['community-review/cm0'+(n-1), '历史 H5 · 模拟接口'],
  mall: n => ['mall-review/'+n, n<=6?'历史 H5 · 本地接口':'历史 H5 · 模拟数据'],
  tasks: n => ['tasks-review/h5-'+n,'历史 H5 · 模拟数据'],
  study: n => ['study-review/live'+[0,8,6,5,11,4,1,9,3,10,2,7][n-1],'历史 H5 · 部分为空状态']
}
const hints = {
 ai:'使用本地测试用户查看创作额度、生成记录、套餐和表单。未购买或提交生成任务。',
 'campus-ui':'B10、B11 本轮 H5 模拟。任务消息按任务分类采集，签到与报名成功均由模拟接口触发。',
 community:'使用本地校园内容。已报名的活动详情与设计状态可能不同，未实际发帖或退出活动。',
 life:'右侧为新版 H5 模拟数据截图。拼车路线为示意图。卡片下方可查看改版前的登录实拍。',
 login:'右侧为新版 H5，验证码和协议数据使用本地模拟，未发送短信。开发调试提示仅在开发环境展示。旧版截图可从卡片下方查看。',
 mall:'登录后有订单、券和地址。无券、首次领券等特殊状态保留历史图。未下单、支付或提交售后。',
 market:'实拍为测试账号的闲置商品与订单，商品图片和订单状态取决于本地数据。',
 meui:'个人中心使用测试账户，包含资产、实名认证、数据副本及注销入口。未提交任何申请。',
 parcel:'新版 H5 采用模拟订单与跑腿资格。发布页为示例输入，未提交、支付或接单。详情从订单列表进入。前五个画面可查看上一版。',
 promo:'新版 H5 使用模拟团队、任务、推广位和收益数据。可切换推广位与交单记录，未实际领取、交单或提现。',
 study:'我的投稿已有审核通过记录，我的课程已有课程。加载状态保留历史图。',
 talent:'本组使用 H5 模拟数据。入驻分三步，驳回后可回填资料并重新验证联系方式。从达人专区进入我的任务默认只看达人任务，可切换至全部任务。',
 tasks:'新版 H5 使用模拟任务、积分及奖品数据。任务详情请从大厅进入，提交材料请从我的任务进入。提交、签到和抽奖仅在模拟接口验证。',
 'circle-ui':'33 屏均为本地登录实拍：圈主视角使用体验账号，第 33 屏「我的圈子」使用圈内普通成员账号。为截取打卡成功与在线考试状态，实际提交过一次学习打卡与培训考试答卷，其余页面只浏览未改动数据。'
}
const deepLinks = {
 'login-5':'?mode=read&focus=user_agreement','login-6':'?view=permissions',
 'talent-3':'?tab=exclusive','mall-3':'?view=ranking','mall-21':'?view=privacy','campus-ui-8':'?category=task',
 'study-5':'?tab=mine','tasks-12':'?view=points','tasks-15':'?view=records'
}
// 详情需要业务 ID，提供能选取本地数据的列表入口。
const entryPoints = {
 'task-detail':'tasks','task-claim':'tasks','product-detail':'products',
 'order-detail':'orders','after-sale-apply':'after-sales','after-sale-detail':'after-sales',
 'chat-detail':'chat','carpool-detail':'carpool','community-detail':'community',
 'community-activity-detail':'community-activities','second-hand-detail':'second-hand',
 'second-hand-order-detail':'second-hand-orders','material-detail':'material',
 'pages-express/detail':'pages-express/index','pages-course/detail':'pages-course/index'
}
const modules = []
const exists = file => fs.existsSync(path.resolve(out,file))
const pad = n => String(n).padStart(2,'0')
const registered = fs.readFileSync(path.resolve(out,'../../apps/user-app/src/pages.json'),'utf8')
for(let i=0;i<groups.length;i+=3){
 const [id,title]=groups[i].split(' '), labels=groups[i+1].split(' '), routes=groups[i+2].split(' ')
 const circleScreens=id==='circle-ui'
 const ext=circleScreens?/\.png$/i:/\.jpg$/i
 const files=fs.readdirSync(path.resolve(out,root,id)).filter(x=>ext.test(x)).sort((a,b)=>a.localeCompare(b,'zh',{numeric:true}))
 if(labels.length!==files.length*3 || routes.length!==labels.length) throw Error(id+' 设计数量变化，请更新映射')
 const items=labels.map((label,j)=>{
   const n=j+1, key=routes[j].replace('@','pages-')
   const route=key.startsWith('pages-')||key.startsWith('pages/')?key:'pages/'+key+'/index'
   if(!registered.includes('"'+route.split('/')[0]+'"') && !registered.includes('"'+route+'"')) throw Error(route)
   const suffix=deepLinks[id+'-'+n]||''
   let img='', type='gap', source='待补对应状态'
   if(live[id]?.includes(n)){
     img='live/'+route.replaceAll('/','-')+(id==='life'&&n===12?'-feedback':'')+'.png'
     type='guest';source='H5 · 游客'
   }else if(archive[id] && !(id==='study' && [3,5].includes(n))){
     const [file,tag]=archive[id](n)
     img='../../docs/'+file+'.png';type='old';source=tag
   }else if(id==='market'){
     img='../market-ui-compare/'+pad(n)+'-'+['market','detail','publish','my','orders','order-detail'][j]+'.png'
     type='old';source='历史双栏 · 点击放大'
   }
   if(id==='login' && [2,3].includes(n)){
     img='live/login-'+n+'.png';type='guest';source=n===2?'游客 · 示例输入':'游客 · 协议弹层'
   }
   if(id==='life' && [2,3].includes(n)){
     img='live/life-'+n+'.png';type='guest';source='H5 · 游客'
   }
   const guest=type==='guest'?img:''
   const signed='signed/'+id+'-'+n+'.png'
   if(exists(signed)){
     img=signed;type='signed';source='H5 · 已登录'
   }
   const mock='fixtures/'+id+'-'+n+'.png'
   if((!img || ['talent','life','login','parcel','promo','tasks'].includes(id)) && exists(mock)){
     img=mock;type='mock';source='H5 · 模拟状态'
   }
   if(id==='campus-ui'){
     const current='../'+(n<=6?'b10':'b11')+'/'+pad(n)+'.png'
     if(exists(current)){
       img=current;type='mock';source='H5 · 模拟状态'
     }
   }
   const baseline = img
   const batch = id==='campus-ui' && n>=8 && n<=12 ? '11'
     : id==='mall' && n<=6 ? '07' : id==='mall' && n===9 ? '08'
     : id==='community' && n===3 ? '06' : id==='meui' && n===3 ? '01'
     : id==='study' && n===10 ? '16' : id==='talent' && n===15 ? '17' : ''
   const fresh='../c14-b'+batch+'/'+pad(n)+(batch==='01'?'-notifications':'')+'.png'
   if(batch && exists(fresh) && exists(fresh+'.json')){
     img=fresh
     type='mock'
     source=['07','16'].includes(batch)?'H5 · 本地读取与模拟状态':'H5 · 模拟状态'
   }
   if(img && !exists(img)) throw Error('缺失截图 '+img)
   const design=root+'/'+id+'/'+files[Math.floor(j/3)]
   const entry = id==='talent' && n===14 ? 'pages-talent/tasks' : entryPoints[key]
   const target=entry?(entry.startsWith('pages-')?entry:'pages/'+entry+'/index'):route+suffix
   return {label,previous:baseline && baseline!==img ? baseline : ['campus-ui','life','login','parcel','promo','tasks'].includes(id) && exists(signed) && img!==signed ? signed : undefined,guest:guest!==img?guest:'',route:target,img,source,type,design,col:j%3,n}
 })
 modules.push({id,title,items,note:hints[id]})
}
// 卡密自动发货：设计稿为独立单屏图片，单独组装。
const cardKeyDesigns=['../../design/card-key/screens/01.png','../../design/card-key/screens/02.png','../../design/card-key/screens/03.png','../../design/card-key/screens/04.png']
const cardKeyLabels=['卡密专区','商品详情（卡密交付说明）','订单详情（卡密已发放）','多件交付 + 复制成功']
const cardKeyRoutes=['pages/card-key-zone/index','pages/products/index','pages/orders/index','pages/orders/index']
cardKeyDesigns.forEach(file=>{if(!fs.existsSync(path.resolve(out,file)))throw Error('缺少卡密设计图 '+file)})
modules.push({
 id:'card-key',title:'卡密发货',
 note:'使用本地演示商品（腾讯视频 VIP 月卡、百度网盘超级会员月卡）与测试账号钱包支付生成的真实订单截图。密码默认打码，点「显示」才明文；整条复制后出现成功提示。',
 items:cardKeyLabels.map((label,j)=>({
   label,route:cardKeyRoutes[j],img:'signed/card-key-'+(j+1)+'.png',source:'H5 · 已登录',type:'signed',
   design:cardKeyDesigns[j],col:0,full:true,n:j+1,
 }))
})
// —— 2026-12-22 新增三组：后台管理、门店与达人发布、本轮整改页面 ——
const shotExists = rel => Boolean(rel) && exists(rel)
function pushShots({id,title,note,items}) {
  modules.push({
    id, title, note,
    items: items.map((item, j) => {
      const has = shotExists(item.img)
      return {
        n: j + 1, col: 0, full: true,
        label: item.label, route: item.route,
        design: shotExists(item.design) ? item.design : '',
        img: has ? item.img : '',
        source: has ? item.source : '待补截图',
        type: has ? (item.type || 'mock') : 'gap',
        ...(item.rect ? { rect: item.rect, wide: true } : {}),
        ...(item.entry ? { entry: item.entry } : {}),
      }
    }),
  })
}

const adminScreens = [
  ['a01-login', '登录', 'login'],
  ['a02-dashboard', '工作台', '/workbench'],
  ['a03-task-audit', '任务审核', '/tasks/audit'],
  ['a04-sh-audit', '闲置审核', '/mall/second-hand'],
  ['a05-product', '商品管理', '/mall/products'],
  ['a06-order', '订单管理', '/orders'],
  ['a07-aftersale', '售后管理', '/after-sales'],
  ['a08-withdraw', '资产与提现复核', '/finance/withdrawals'],
  ['a09-user', '用户管理', '/users'],
  ['a10-community', '社区运营', '/community'],
  ['a11-support', '工单客服', '/support/tickets'],
  ['a12-operations', '功能灰度发布', '/operations/release-control'],
  ['a13-config', '配置中心', '/config'],
  ['a14-permissions', '角色权限', '/security/roles'],
  ['a15-task-list', '任务管理', '/tasks/list'],
  ['a16-task-template', '任务模板中心', '/tasks/templates'],
  ['a17-category', '商品分类', '/mall/categories'],
  ['a18-inventory', '库存管理', '/mall/inventory'],
  ['a19-points', '积分管理', '/finance/points'],
  ['a20-coupon', '优惠券', '/mall/coupons'],
  ['a21-reconcile', '扫呗分账', '/finance/saobei-splits'],
  ['a22-report', '数据看板', '/operations/data-board'],
  ['a23-notify', '消息通知', '/operations/notify'],
  ['a24-data', '数字大屏', '/operations/data-screen'],
  ['a25-campus', '学校与校园代理', '/security/campuses'],
  ['a26-auditlog', '操作日志', '/security/logs'],
  ['a27-material-audit', '资料审核', '/material/audit'],
  ['a28-material-category', '资料分类', '/material/categories'],
  ['a29-material-request', '求资料与举报', '/material/requests'],
  ['a30-pt-review', '申请与交单审核', '/push/reviews'],
  ['a31-pt-teams', '团队管理', '/push/teams'],
  ['a32-pt-members', '成员与等级', '/push/members'],
  ['a33-pt-rules', '等级佣金规则', '/push/rules'],
  ['a34-pt-teams-error', '团队加载异常态', '/push/teams'],
  ['a35-pt-task-config', '推广任务配置', '/push/tasks'],
  ['a36-pt-batches', '结算批次', '/push/settlements'],
  ['a37-pt-batches-empty', '结算批次空态', '/push/settlements'],
  ['a38-ci-a1', '校园隔离 A1', '/security/campuses'],
  ['a39-ci-a2', '校园隔离 A2', '/users'],
  ['a40-ci-a3', '校园隔离 A3', '/tasks/list'],
  ['a41-ci-a4', '校园隔离 A4', '/orders'],
  ['a42-poster', '海报模板管理', '/config/poster-templates'],
  ['a43-robot-forward', 'XP 机器人转发', '/robot'],
  ['a44-release-review', '发布复核', '/operations/release-control'],
  ['a45-account-menu', '账号菜单', 'account-menu'],
  ['a46-publish-options', '任务发布配置', '/tasks/publish-options', 'a16-task-template'],
  ['a47-talent-task-categories', '达人任务类目', '/talent/task-categories', 'a17-category'],
]
pushShots({
  id: 'admin-next', title: '后台管理（admin-next）',
  note: '设计稿取自 design/在线UI-1/admin-screens.html（1440×900 单屏）。实拍为 apps/admin-next 在隔离测试库（演示数据）下逐页截图，仅用于版式核对，不代表生产数据、权限或业务验收；部分设计态（异常、空态）与当前实现不完全一一对应。a46/a47 为任务模式补录：实现页为「任务发布配置」「达人任务类目」，设计稿沿用同类配置页（任务模板中心 / 商品分类）作参照。',
  items: adminScreens.map(([file, label, route, designFile]) => ({
    label, route,
    design: '../../design/在线UI-1/images/' + (designFile || file) + '.png',
    img: 'admin/' + file + '.png',
    source: '后台 · 隔离测试库',
    rect: '1440/900',
    entry: route === 'login' ? 'http://127.0.0.1:5176/admin-next/#/workbench' : 'http://127.0.0.1:5176/admin-next/#' + route,
  })),
})

const storeTalentScreens = [
  ['design-01', '校园门店', 'pages-store/index'],
  ['design-02', '门店主页', 'pages-store/store-home'],
  ['design-03', '我的店铺', 'pages-store/stores'],
  ['design-04', '申请开店', 'pages-store/apply'],
  ['design-05', '门店工作台', 'pages-store/workbench'],
  ['design-06', '达人任务发布身份', 'pages/talent-publisher/index'],
  ['design-07', '发布达人任务', 'pages/publisher/index'],
  ['design-08', '发布普通任务', 'pages/publisher/index'],
]
pushShots({
  id: 'store-talent', title: '门店与达人发布（新增设计）',
  note: '设计稿取自 design/最新设计稿/门店与达人发布.html 的 8 个画面（2026-12-19 稿）。实拍为用户端对应页面，取自本地构建 + 本地接口的测试账号：本地库没有门店数据，门店主页与工作台显示空态；发布任务相关两张为当前发布身份接口失败时的页面状态，不作为页面验收结论。',
  items: storeTalentScreens.map(([design, label, route], j) => ({
    label, route,
    design: 'store-talent/' + design + '.png',
    img: 'store-talent/actual-' + String(j + 1).padStart(2, '0') + '.png',
    source: 'H5 · 门店与达人发布',
  })),
})

const fixScreens = [
  ['01-not-found', '无效路由兜底', 'pages/not-exist/index', ''],
  ['02-follows-guest', '关注页游客态', 'pages/follows/index', ''],
  ['03-bank-cards', '银行卡管理', 'pages/bank-cards/index', '../../design/在线UI-1/images/53-bank-cards.png'],
  ['04-withdraw', '提现', 'pages/withdraw/index', '../../design/在线UI-1/images/36-withdraw.png'],
  ['05-orders', '我的订单', 'pages/orders/index', '../../design/在线UI-1/images/14-orders.png'],
  ['06-order-detail', '订单详情（取消入口）', 'pages/order-detail/index', '../../design/在线UI-1/images/55-order-detail.png'],
  ['07-community', '校园墙（悬浮发布）', 'pages/community/index', '../../design/在线UI-1/images/04-community.png'],
  ['08-community-compose', '发布帖子（先选图）', 'pages/community-compose/index', '../../design/在线UI-1/images/16-post-publish.png'],
  ['09-publisher', '发布任务（草稿与预算）', 'pages/publisher/index', '../../design/在线UI-1/images/09-task-publish.png'],
  ['10-task-claim', '任务接单确认', 'pages/task-claim/index', '../../design/在线UI-1/images/10-task-confirm.png'],
]
pushShots({
  id: 'fix1220', title: '本轮整改页面（2026-12-20）',
  note: '对应 2026-12-20 的 P2/P3 修复：范围含 404 兜底、关注页与个人主页游客态、银行卡报错与协议门禁、提现游客引导、订单取消入口、校园墙悬浮发布、发帖先选图、发布任务草稿与预算前置。实拍取自本地 H5 构建产物 + 本地接口的测试账号，不是线上数据；发布任务一页当前为发布身份接口失败态，仅记录页面表现。',
  items: fixScreens.map(([file, label, route, design]) => ({
    label, route, design,
    img: 'fix1220/' + file + '.png',
    source: 'H5 · 本地构建与测试账号',
  })),
})

const all=modules.flatMap(m=>m.items)
// Keep the previous report accessible when the controlled replay replaces a live view.
for(const {id,items} of modules) for(const x of items){
  let latest
  try { latest = capturePath(id,x.n) } catch { continue }
  if(!exists(latest+'.json')) continue
  x.referenceRoute = x.route
  x.reference = x.img
  x.referenceSource = x.source
  x.referenceType = x.type
  x.img = latest
  x.type = 'mock'
  if(latest.includes('/b25/')) x.source = 'H5 · 最新核查'
}
const photos=all.filter(x=>x.img)
if(new Set(photos.map(x=>x.img)).size!==photos.length)throw Error('重复截图')
const counts=['signed','guest','old','gap','mock'].map(k=>all.filter(x=>x.type===k).length)
// Capture facts must come from the collector, never from the report build date.
const snapshotDir = path.join(out,'archive')
fs.mkdirSync(snapshotDir,{recursive:true})
const ledger = path.join(out,'frames.json')
const prior = fs.existsSync(ledger) ? JSON.parse(fs.readFileSync(ledger,'utf8')) : {}
const frames = {}
const reviewsFile = path.join(out,'reviews.json')
const reviews = fs.existsSync(reviewsFile) ? JSON.parse(fs.readFileSync(reviewsFile,'utf8')) : {}
const dimensions = ['视觉','功能','后端联调','微信真机']
for(const {id,items} of modules) for(const x of items){
 const key = id+'-'+x.n
 const old = prior[key]
 const file = path.resolve(out,x.img)
 const bytes = x.img && fs.readFileSync(file)
 const hash = bytes && createHash('sha256').update(bytes).digest('hex')
 const snapshot = hash && 'archive/'+hash+path.extname(file)
 if(snapshot && !exists(snapshot)) fs.writeFileSync(path.join(out,snapshot),bytes)
 const meta = file+'.json'
 const info = hash && fs.existsSync(meta) ? JSON.parse(fs.readFileSync(meta,'utf8')) : {}
 const valid = hash && info.sha256===hash
 if(x.img.startsWith('../c12/')){
   if(!valid || !info.role || !info.revision || !Date.parse(info.capturedAt) ||
      !/^pages[\w/-]+(?:\?[\w=&%-]+)?$/.test(info.route)) throw Error('无效采集记录 '+key)
   x.source = 'H5 · '+info.source
 }
 if(valid && /^pages[\w/-]+(?:\?[\w=&%-]+)?$/.test(info.route)) x.route=info.route
 const previous = old?.snapshot && (old.snapshot!==snapshot || old.current!==x.img)
   ? old.snapshot : old?.previous || x.reference || x.previous
 x.previous = previous
 const facts = {
   design:x.design, col:x.col, current:x.img, snapshot, previous, hash,
   reference:x.reference, referenceSource:x.referenceSource, referenceRoute:x.referenceRoute,
   script:valid ? info.script : undefined,
   route:x.route, state:x.label, source:x.source, type:x.type,
   role:valid && info.role || ({guest:'游客',signed:'已登录，身份未记录'}[x.type] || '未记录'),
   capturedAt:valid && info.capturedAt || '未记录',
   revision:valid && info.revision || '未记录',
   modifiedAt:hash && fs.statSync(file).mtime.toISOString()
 }
 const record = reviews[key]
 const eligible = hash && ['signed','guest'].includes(x.type)
 facts.results = dimensions.map(name=>{
   const item = record?.hash===hash && record?.[name]
   if(!eligible) return name+' · 仅参考'
   if(!item?.evidence?.trim() || !['通过','未通过'].includes(item.status)) return name+' · 待验'
   return name+' · '+item.status+'（'+item.evidence+'）'
 })
 x.results = facts.results
 frames[key]=facts
 x.details = [facts.route, facts.role, facts.state, facts.script, '采集 '+facts.capturedAt, '版本 '+facts.revision,
  '文件修改 '+(facts.modifiedAt||'无'), previous?'有上一版':'上一版缺失'].join(' · ')
}
fs.writeFileSync(ledger,JSON.stringify(frames,null,2)+'\n')
const referenceCount=all.filter(x=>x.referenceType==='signed').length
const date=new Date().toLocaleString('zh-CN',{timeZone:'Asia/Shanghai',hour12:false})
const html=`<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>任务商城 · 全模块设计对比</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f2f6f5;color:#16352f;font:15px/1.6 system-ui,"Microsoft YaHei",sans-serif}
header{background:#103b34;color:white;padding:26px max(4vw,16px)}h1,h2,p{margin:0 0 8px}h1{font-size:26px}small{opacity:.78}header b{color:#9af2ce}
main{max-width:1280px;margin:auto;padding:18px}nav,aside{display:flex;gap:7px;flex-wrap:wrap}
button,select,a{font:inherit;color:#12654f;cursor:pointer;border:0;text-decoration:none}
button,select{padding:6px 13px;border-radius:8px;background:white}button.active{background:#08775a;color:white}
aside{margin:16px 0;align-items:center;color:#56746b}section{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,365px),1fr));gap:14px}
article{background:white;padding:14px;border-radius:14px;min-width:0}h3,footer{margin:0 0 9px;display:flex;justify-content:space-between;align-items:center;gap:6px;font-size:15px}
em{font:12px system-ui;background:#e3faf0;color:#00694b;padding:5px 8px;border-radius:6px}.mock{background:#f3eaff;color:#693399}.old{background:#edf1fe;color:#3f529e}.gap{background:#fff0de;color:#8d4a12}
.pair{display:grid;grid-template-columns:1fr 1fr;gap:8px}.cell{overflow:hidden;display:block;aspect-ratio:390/844;background:#f4f6f6;border-radius:6px}
img{display:block;width:100%;height:100%;object-fit:contain;object-position:top}.crop{width:300%;height:auto}.empty{display:grid;place-content:center;text-align:center;color:#73857f;padding:12px;font-size:13px}footer{flex-wrap:wrap;font-size:13px;margin:10px 0 0}a:hover{text-decoration:underline}#note{color:#516c65}#none{padding:30px}
.results{display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:13px;overflow-wrap:anywhere;margin-bottom:8px}.results span{background:#f2f6f5;padding:5px}details{overflow-wrap:anywhere}summary{cursor:pointer;color:#12654f}
</style>
<header><small>任务商城　/　用户端设计核对　·　生成于 ${date}</small>
<h1>全模块设计对比</h1>
<p>${modules.length} 个模块　${new Set(all.map(x=>x.design)).size} 张设计稿　${all.length} 个画面　｜　<b>${counts[0]} 本轮登录实拍</b>　${referenceCount} 原登录实拍　${counts[1]} 游客实拍　${counts[4]} 模拟状态　${counts[2]} 历史对照　${counts[3]} 待补</p>
<small>左侧为最新设计，右侧为 H5。点击图片查看原图。紫色为模拟业务数据，未改变账号权限。入口打开正常本地页面，不会复现模拟状态。截图数只反映证据覆盖，不能代表改造完成率。详情、弹窗需从相应入口进入。</small></header>
<main><nav></nav><aside><select aria-label="截图来源"><option value="">本轮全部</option><option value="ref-all">原对照全部</option><option value="ref-signed">原对照 · 登录实拍</option><option value="ref-old">原对照 · 历史图</option><option value="signed">登录实拍</option><option value="guest">仅游客实拍</option><option value="mock">模拟状态</option><option value="old">历史对照</option><option value="gap">仅看待补</option></select><span id="stat"></span>　<a target="_blank" href="http://127.0.0.1:5173/">用户端 ↗</a>　<a target="_blank" href="http://127.0.0.1:5174/">管理后台 ↗</a></aside>
<h2></h2><p id="note"></p><section></section></main>
<script>
const data=${JSON.stringify(modules).replaceAll('<','\\u003c')}, $=s=>document.querySelector(s)
function render(){
 const m=data.find(x=>x.id===location.hash.slice(1))||data[0]
 $('nav').innerHTML=data.map(x=>'<button class="'+(m===x?'active':'')+'" data-id="'+x.id+'">'+x.title+'</button>').join('')
 for(const option of $('select').options){
   if(option.value) option.hidden=!data.some(group=>group.items.some(x=>option.value==='ref-all'?x.reference:option.value.startsWith('ref-')?x.referenceType===option.value.slice(4):x.type===option.value))
 }
 const filter=$('select').value
 const originals=filter.startsWith('ref-')
 const list=m.items.filter(x=>originals?x.reference && (filter==='ref-all'||x.referenceType===filter.slice(4)):!filter||x.type===filter)
   .map(x=>originals?{...x,img:x.reference,source:x.referenceSource,type:x.referenceType,route:x.referenceRoute,
     reference:'',previous:x.img,details:'原对照入口 · '+x.referenceRoute+' · 采集信息未完整记录',
     results:['视觉','功能','后端联调','微信真机'].map(name=>name+' · 历史参考')}:x)
 $('#stat').textContent='当前 '+list.length+' / '+m.items.length+' 个画面 · 登录实拍 '+list.filter(x=>x.type==='signed').length+' 个 · 模拟 '+list.filter(x=>x.type==='mock').length+' 个'
 $('h2').textContent=m.title+' · '+m.id
 $('#note').textContent=!originals && m.items.some(x=>x.reference)?'本轮为 H5 模拟复拍。详情记录采集入口，弹窗和操作结果需按对应脚本复现。原对照说明 · '+m.note:m.note
 $('section').innerHTML=list.map(x=>{
 const cellStyle=x.rect?' style="aspect-ratio:'+x.rect+'"':''
 const photo=x.img?'<a class="cell" target="_blank" href="'+x.img+'"'+cellStyle+'><img alt="对照" src="'+x.img+'"></a>':'<div class="cell empty"'+cellStyle+'>'+x.source+'<br>暂无对应截图</div>'
 const designCell=x.design?'<a class="cell" target="_blank" href="'+x.design+'"'+cellStyle+'><img class="'+(x.full?'':'crop')+'" alt="最新设计"'+(x.full?'':' style="margin-left:-'+(100*x.col)+'%"')+' src="'+x.design+'"></a>':'<div class="cell empty"'+cellStyle+'>无对应设计稿</div>'
 const pairOpen=x.rect?'<div class="pair" style="grid-template-columns:1fr">':'<div class="pair">'
 return '<article><h3>'+String(x.n).padStart(2,'0')+'　'+x.label+'<em class="'+x.type+'">'+x.source+'</em></h3>'+pairOpen+designCell+photo+'</div><footer>'+(x.design?'<a target="_blank" href="'+x.design+'">设计原图 ↗</a>':'')+(x.previous?'<a target="_blank" href="'+x.previous+'">'+(originals?'本轮复拍':'上一版')+' ↗</a>':'')+(x.reference && x.reference!==x.previous?'<a target="_blank" href="'+x.reference+'">原对照（'+x.referenceSource+'）↗</a>':'')+(x.guest?'<a target="_blank" href="'+x.guest+'">游客图 ↗</a>':'')+'<a target="_blank" href="'+(x.entry||('http://127.0.0.1:5173/#/'+x.route))+'">本地入口 ↗</a></footer><div class="results">'+x.results.map(t=>'<span>'+t.replaceAll('&','&amp;').replaceAll('<','&lt;')+'</span>').join('')+'</div><details><summary>来源与入口</summary><small>'+x.details.replaceAll('&','&amp;').replaceAll('<','&lt;')+'</small></details></article>'
 }).join('')||'<div id="none">本模块没有符合此筛选的画面。</div>'
}
$('nav').onclick=e=>{if(e.target.dataset.id)location.hash=e.target.dataset.id}
$('select').onchange=render;window.onhashchange=render;render()
</script></html>`
fs.writeFileSync(path.join(out,'index.html'),html)
fs.writeFileSync(path.join(out,'README.md'),`# 全模块设计对比

设置 C12_SHOTS=1 后运行 scripts/check-b01.cjs 至 check-b24.cjs，按 scripts/comparison-captures.mjs 映射到 184 屏。截图来自隔离浏览器，部分页面读取本地接口。原对照、上版快照与本轮复拍分别留存。\n\n在 reviews.json 按屏幕键填写 hash 和视觉、功能、后端联调、微信真机四项，每项用 status（通过或未通过）和 evidence（对应证据路径）。模拟和历史来源始终仅参考。\n\nframes.json 逐屏留档，archive 按内容保留截图。采集时在图片旁写入同名附加 .json 文件，包含 sha256、role、capturedAt、revision，摘要匹配才采信。文件修改时间仅供复核。\n\n浏览器打开 index.html，可切换模块、按来源筛选。设计图主要来自 design/最新设计稿，逐张按左中右三个画面排列；卡密自动发货使用 design/card-key/screens 中的单屏设计图。报告依赖仓库中的原图和历史对照目录。

本地 H5 登录实拍 ${counts[0]} 个，仅游客实拍 ${counts[1]} 个，模拟状态 ${counts[4]} 个，历史对照 ${counts[2]} 个，待补 ${counts[3]} 个。历史截图可能包含模拟数据或组件示例。未经登录、订单或活动数据验证的状态不能视为已验收。

模拟状态图放入 fixtures，命名规则与 signed 相同。仅在隔离浏览器中使用演示数据渲染实际组件，不修改数据库或审批记录。模拟图不代表认证流程通过。\n\n更新时在本机启动 API 和 H5，按 390 × 844 视口核实目标页面，登录实拍经核对后放入 signed，按模块标识-画面序号.png 命名，例如 promo-1.png。游客实拍放进 live，按路由用短横线连接命名。仅把确认过的画面序号加入 scripts/build-latest-design-comparison.mjs 的 live 清单。设计图变化后核对画面顺序和路由。在仓库根目录运行 node scripts/build-latest-design-comparison.mjs 重建报告。重建本身不会启动服务或自动重拍。
`)
console.log({modules:modules.length,frames:all.length,counts})
