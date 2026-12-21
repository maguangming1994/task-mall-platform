<script setup lang="ts">
import { onLaunch, onShow, onHide, onPageNotFound } from "@dcloudio/uni-app";
import { useModulesStore } from '@/stores/modules'
import { useIconConfigStore } from '@/stores/icons'
import { useCampusProfileStore } from '@/stores/campusProfile'
import { useAuthStore } from '@/stores/auth'
import { capturePendingH5Code, requestWechatLoginCode } from '@/platform/auth'
import { loadClientCapabilities } from '@/platform/capabilities'
import { clientPlatform } from '@/platform/runtime'
import { CAMPUS_REQUIRED_EVENT, showCampusRequiredModal } from '@/utils/campusGate'
import { ensureCampusBinding } from '@/utils/campusBindingGuard'

const oauthAttemptKey = 'task_mall_oauth_attempted_at'

/** 公众号内首次进入且未登录时自动发起授权，10 分钟内不重复打扰。 */
function shouldAutoAuthorize(): boolean {
  const last = Number(uni.getStorageSync(oauthAttemptKey) || 0)
  if (last && Date.now() - last < 10 * 60 * 1000) return false
  uni.setStorageSync(oauthAttemptKey, Date.now())

  return true
}

/** 分享/短链直接落到内容详情页时先按游客浏览，登录只在评论、点赞等互动时触发。 */
function launchedFromSharedDetail(): boolean {
  let path = ''
  try {
    path = String(uni.getLaunchOptionsSync?.().path || '')
  } catch {
    // 部分运行时不支持同步获取启动参数，回退到 H5 地址判断。
  }
  // #ifdef H5
  if (!path) path = window.location.hash.replace(/^#\/?/, '').split('?')[0]
  // #endif

  return /^pages\/community-detail\/index$/.test(path.replace(/^\//, '').split('?')[0])
}

async function autoAuthorizeWechat(): Promise<void> {
  try {
    const capabilities = await loadClientCapabilities()
    await requestWechatLoginCode(capabilities.wechat_official_account_app_id)
  } catch (error) {
    // 授权域名或接口未就绪时保留手动登录入口，同时把原因暴露出来便于排查。
    console.warn('[wechat-oauth] 自动授权失败，保留手动登录入口。', error)
    const message = error instanceof Error ? error.message : '授权未完成，请手动点击快捷登录'
    uni.showToast({ title: message, icon: 'none', duration: 5000 })
  }
}

function handleCampusRequired(code?: string) {
  // 写接口被校区门禁拦截：刷新账号校区状态并统一提示（可取消继续浏览）
  void useCampusProfileStore().load(true)
  showCampusRequiredModal(code)
}

/** 无效路由兜底：小程序 / App 走 onPageNotFound，H5 直链无匹配页面时页面栈为空。 */
function goNotFound() {
  uni.reLaunch({ url: '/pages/not-found/index' })
}

let notFoundRedirected = false
function guardMissingRoute() {
  if (notFoundRedirected) return
  // #ifdef H5
  const hash = window.location.hash || ''
  if (!hash.startsWith('#/pages/') || hash.startsWith('#/pages/not-found/')) return
  setTimeout(() => {
    if (notFoundRedirected || getCurrentPages().length > 0) return
    notFoundRedirected = true
    goNotFound()
  }, 1000)
  // #endif
}

onPageNotFound(() => {
  if (notFoundRedirected) return
  notFoundRedirected = true
  goNotFound()
})

/** 分享链接 / 二维码携带的圈子口令：?circle_code=xxx */
function launchedCircleCode(): string {
  try {
    const options = uni.getLaunchOptionsSync?.() as { query?: Record<string, unknown> } | undefined
    const fromQuery = options?.query?.circle_code
    if (typeof fromQuery === 'string' && fromQuery.trim()) return fromQuery.trim()
  } catch {
    // 部分运行时无法同步读取启动参数，回退到 H5 地址解析
  }
  // #ifdef H5
  const match = window.location.hash.match(/[?&]circle_code=([^&]+)/)
  if (match) return decodeURIComponent(match[1])
  // #endif
  return ''
}

onLaunch(() => {
  console.info("Task Mall launched");
  // 口令入圈：不进入选校流程，直接落到圈子壳入口页
  const circleCode = launchedCircleCode()
  if (circleCode) {
    setTimeout(() => {
      void uni.reLaunch({ url: `/pages-circle/join/index?code=${encodeURIComponent(circleCode)}` })
    }, 0)
  }
  const auth = useAuthStore()
  if (!auth.accessToken && clientPlatform === 'h5-wechat') {
    if (capturePendingH5Code()) {
      // 授权回跳：先暂存 code，引导到登录页完成换取
      setTimeout(() => { void uni.reLaunch({ url: '/pages/login/index' }) }, 0)
    } else if (!launchedFromSharedDetail() && shouldAutoAuthorize()) {
      // 公众号内未登录：除分享详情页外，自动弹出「获取昵称头像」授权
      setTimeout(() => { void autoAuthorizeWechat() }, 600)
    }
  }
  const modules = useModulesStore()
  modules.hydrate()
  void modules.load(true)
  const icons = useIconConfigStore()
  icons.hydrate()
  void icons.load(true)
  // 账号校区状态：绑校门禁 / 换校冷却 / 严格隔离
  const campusProfile = useCampusProfileStore()
  void campusProfile.load(true)
  // 写接口 403 CAMPUS_NOT_BOUND / CAMPUS_PROFILE_INCOMPLETE 统一提示（可取消继续浏览）
  uni.$on(CAMPUS_REQUIRED_EVENT, handleCampusRequired)
});
onShow(() => {
  // 登录用户未绑校 / 档案不完整时强制进入三步绑校向导
  void ensureCampusBinding()
  guardMissingRoute()
});
onHide(() => {
  // Sensitive drafts are persisted by their owning pages before backgrounding.
});
</script>
<style>
page {
  /* V09: one soft campus system. Keep legacy names as semantic aliases only. */
  --tm-brand-900: #10213a;
  --tm-brand-700: #2455c3;
  --tm-brand-600: #2f67df;
  --tm-brand-500: #6e95e9;
  --tm-brand-100: #eaf1ff;
  --tm-brand-50: #f3f7ff;
  --tm-growth-700: #0f8a61;
  --tm-growth-600: #12a66a;
  --tm-growth-100: #e4f8ef;
  /* 青柠色阶：绿色主题模块（圈子等）复用的基础色 */
  --tm-pine-900: #12251b;
  --tm-pine-800: #0b7a4d;
  --tm-pine-700: #4e6357;
  --tm-pine-600: #12a66a;
  --tm-pine-500: #4fca8f;
  --tm-pine-400: #8ca095;
  --tm-pine-200: #c3d2c9;
  --tm-pine-100: #e4f8ef;
  --tm-pine-50: #f4f8f2;
  --tm-pine-line: #e7eee8;
  --tm-pine-soft: #f6faf5;
  --tm-announce-700: #9a6a0e;
  --tm-announce-600: #f2b233;
  --tm-announce-50: #fff8df;
  --tm-coral-600: #f26b4e;
  --tm-campus-yellow: #ffdb4d;
  --tm-campus-yellow-soft: #fff5bf;
  --tm-campus-lime: #76c968;
  --tm-campus-lime-soft: #e8f7df;
  --tm-campus-coral: #e45d63;
  --tm-campus-coral-soft: #fff0ef;
  --tm-campus-cyan: #1aaabd;
  --tm-campus-cyan-soft: #dcf7fa;
  --tm-campus-purple: #7957c8;
  --tm-campus-purple-soft: #f0eaff;
  --tm-reward-600: #e56a16;
  --tm-reward-100: #fff0df;
  --tm-ink-900: #10213a;
  --tm-ink-700: #42526a;
  --tm-ink-500: #748099;
  --tm-line: #ede6d6;
  --tm-surface: #ffffff;
  --tm-surface-soft: #fbf8f1;
  --tm-canvas: #faf7ef;
  --tm-success: #15966a;
  --tm-warning: #b77b12;
  --tm-danger: #d14343;
  --tm-info: #2475ca;
  --tm-radius-sm: 16rpx;
  --tm-radius-md: 24rpx;
  --tm-radius-lg: 36rpx;
  --tm-shadow-sm: 0 8rpx 22rpx rgba(120, 90, 30, .06);
  --tm-shadow-card: 0 14rpx 38rpx rgba(120, 90, 30, .08);
  --tm-shadow-float: 0 24rpx 64rpx rgba(120, 90, 30, .14);
  --tm-motion-fast: 160ms;
  --tm-motion-base: 260ms;
  --tm-ease: cubic-bezier(.2, .75, .25, 1);
  --tm-space-page: 28rpx;
  --tm-border-strong: 1rpx solid rgba(80, 60, 20, .12);
  --tm-shadow-pop: 0 16rpx 42rpx rgba(120, 90, 30, .10);
  --tm-z-sticky: 20;
  --tm-z-bottom-action: 900;
  --tm-z-bottom-nav: 950;
  --tm-z-float: 980;
  --tm-z-overlay: 1200;
  --tm-bottom-clearance: 0rpx;
  /* 主题语义层：页面只消费 --tm-theme-*，模块用 .xxx-theme 覆盖 */
  --tm-theme-brand: var(--tm-brand-600);
  --tm-theme-brand-deep: var(--tm-brand-700);
  --tm-theme-brand-soft: var(--tm-brand-100);
  --tm-theme-canvas: var(--tm-canvas);
  --tm-theme-surface: var(--tm-surface);
  --tm-theme-ink: var(--tm-ink-900);
  --tm-theme-ink-2: var(--tm-ink-700);
  --tm-theme-ink-3: var(--tm-ink-500);
  --tm-theme-line: var(--tm-line);
  --tm-theme-soft: var(--tm-surface-soft);
  --tm-theme-accent: var(--tm-campus-yellow);
  --tm-theme-coral: var(--tm-campus-coral);
  --tm-theme-shadow: var(--tm-shadow-sm);
  --tm-theme-radius: var(--tm-radius-lg);
  background:
    radial-gradient(circle at 12% 5%, rgba(255, 219, 77, .20) 0 88rpx, transparent 90rpx),
    radial-gradient(circle at 92% 18%, rgba(166, 216, 92, .10) 0 120rpx, transparent 122rpx),
    linear-gradient(180deg, #fffef9 0%, var(--tm-canvas) 48%, #f7f2e6 100%);
  color: var(--tm-ink-900);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
  /* Typography uses physical CSS pixels so phone width changes do not resize text. */
  font-size: 14px;
  -webkit-font-smoothing: antialiased;
}

button {
  font-family: inherit;
}

button::after {
  border: 0;
}

/* 圈子主题：把全局语义 token 指向青柠色阶，页面无需再声明局部颜色 */
.circle-theme {
  --tm-theme-brand: var(--tm-pine-600);
  --tm-theme-brand-deep: var(--tm-pine-800);
  --tm-theme-brand-soft: var(--tm-pine-100);
  --tm-theme-canvas: var(--tm-pine-50);
  --tm-theme-surface: var(--tm-surface);
  --tm-theme-ink: var(--tm-pine-900);
  --tm-theme-ink-2: var(--tm-pine-700);
  --tm-theme-ink-3: var(--tm-pine-400);
  --tm-theme-line: var(--tm-pine-line);
  --tm-theme-soft: var(--tm-pine-soft);
  --tm-theme-accent: var(--tm-announce-600);
  --tm-theme-coral: var(--tm-coral-600);
  --tm-theme-shadow: 0 10rpx 26rpx rgba(23, 72, 48, .06);
  background: var(--tm-theme-canvas);
}

/* 任务主题：与圈子共用青柠绿基础色阶，奖励色单独保留暖橙 */
.task-theme {
  --tm-theme-brand: var(--tm-pine-600);
  --tm-theme-brand-deep: var(--tm-pine-800);
  --tm-theme-brand-soft: var(--tm-pine-100);
  --tm-theme-canvas: var(--tm-pine-50);
  --tm-theme-surface: var(--tm-surface);
  --tm-theme-ink: var(--tm-pine-900);
  --tm-theme-ink-2: var(--tm-pine-700);
  --tm-theme-ink-3: var(--tm-pine-400);
  --tm-theme-line: var(--tm-pine-line);
  --tm-theme-soft: var(--tm-pine-soft);
  --tm-theme-accent: var(--tm-campus-lime);
  --tm-theme-coral: var(--tm-coral-600);
  --tm-theme-shadow: 0 10rpx 26rpx rgba(23, 72, 48, .06);
  background: var(--tm-theme-canvas);
}

button,
.tm-card,
.tm-card-strong,
.tm-primary-button,
.tm-secondary-button,
.tabbar-item {
  transition: transform var(--tm-motion-fast) var(--tm-ease), box-shadow var(--tm-motion-base) var(--tm-ease), border-color var(--tm-motion-fast) ease, background-color var(--tm-motion-fast) ease, opacity var(--tm-motion-fast) ease;
}

button:active,
.tm-card:active,
.tm-card-strong:active,
.tm-primary-button:active,
.tm-secondary-button:active,
.tabbar-item:active {
  transform: scale(.975);
}

.tm-page-shell,
.tm-campus-page {
  animation: tm-page-enter 380ms var(--tm-ease) both;
}

.tm-skeleton {
  position: relative;
  overflow: hidden;
  background: #edf0f5;
}

.tm-skeleton::after {
  content: '';
  position: absolute;
  inset: 0;
  transform: translateX(-100%);
  background: linear-gradient(90deg, transparent, rgba(255,255,255,.72), transparent);
  animation: tm-shimmer 1.35s ease-in-out infinite;
}

@keyframes tm-page-enter {
  from { opacity: 0; transform: translateY(12rpx); }
  to { opacity: 1; transform: translateY(0); }
}

@keyframes tm-shimmer {
  to { transform: translateX(100%); }
}

@media (hover: hover) {
  .tm-card:hover,
  .tm-card-strong:hover,
  .tm-primary-button:hover,
  .tm-secondary-button:hover {
    transform: translateY(-3rpx);
    box-shadow: var(--tm-shadow-card);
  }
}

@media (prefers-reduced-motion: reduce) {
  .tm-page-shell,
  .tm-campus-page,
  .tm-skeleton::after { animation: none; }

  button,
  .tm-card,
  .tm-card-strong,
  .tm-primary-button,
  .tm-secondary-button,
  .tabbar-item { transition: none; }
}

text,
view {
  box-sizing: border-box;
}

.rich-content { display: block; overflow-wrap: anywhere; line-height: 1.75; }

.tm-page-shell {
  min-height: 100vh;
  padding: 24rpx 28rpx 64rpx;
  background: var(--tm-canvas);
  box-sizing: border-box;
}

.tm-panel {
  border: 1rpx solid rgba(7, 26, 51, .08);
  border-radius: var(--tm-radius-lg);
  background: rgba(255, 255, 255, .96);
  box-shadow: var(--tm-shadow-card);
}

.tm-campus-grid {
  background-image: linear-gradient(rgba(7,26,51,.035) 1rpx, transparent 1rpx), linear-gradient(90deg, rgba(7,26,51,.035) 1rpx, transparent 1rpx);
  background-size: 34rpx 34rpx;
}

.tm-section-kicker {
  display: inline-flex;
  align-items: center;
  min-height: 34rpx;
  padding: 0 12rpx;
  border: 1rpx solid rgba(7,26,51,.10);
  border-radius: 999rpx;
  background: var(--tm-campus-yellow);
  color: var(--tm-ink-900);
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
}

.tm-card-strong {
  border: var(--tm-border-strong);
  border-radius: 30rpx;
  background: #fff;
  box-shadow: var(--tm-shadow-pop);
}

.tm-primary-button {
  height: 88rpx;
  border-radius: 18rpx;
  background: var(--tm-brand-600);
  box-shadow: 0 12rpx 28rpx rgba(23,105,255,.22);
  color: #fff;
  font-size: 17px;
  font-weight: 800;
  line-height: 88rpx;
}

.tm-secondary-button {
  height: 88rpx;
  border: 1rpx solid var(--tm-line);
  border-radius: 18rpx;
  background: #fff;
  color: var(--tm-ink-900);
  font-size: 17px;
  font-weight: 800;
  line-height: 86rpx;
}

.tm-money { color: var(--tm-reward-600); font-weight: 850; }

/* H5 内置 modal/toast 默认 z-index 为 999，需高于自定义遮罩层（选校半屏为 1300），否则弹窗会被遮挡 */
uni-modal,
uni-toast,
.uni-modal,
.uni-sample-toast {
  z-index: 2000;
}

@media screen and (min-width: 768px) {
  .tm-page-shell { width: 750rpx; margin: 0 auto; }
}
</style>
<style src="./styles/campus-flow-v3.css"></style>
<style src="./styles/mine.css"></style>
<style src="./styles/ai-lab.css"></style>
