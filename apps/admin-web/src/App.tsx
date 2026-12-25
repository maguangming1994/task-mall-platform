import {
  BellOutlined,
  CloseOutlined,
  DownOutlined,
  KeyOutlined,
  LogoutOutlined,
  MenuFoldOutlined,
  MenuOutlined,
  MenuUnfoldOutlined,
  StarFilled,
  StarOutlined,
} from '@ant-design/icons'
import {
  Alert,
  Avatar,
  Badge,
  Breadcrumb,
  Button,
  Checkbox,
  ConfigProvider,
  Drawer,
  Dropdown,
  Form,
  Input,
  Layout,
  Menu,
  Modal,
  Result,
  Select,
  Skeleton,
  Tooltip,
  message,
} from 'antd'
import type { MenuProps } from 'antd'
import { lazy, memo, Suspense, useCallback, useEffect, useMemo, useState, type ComponentType } from 'react'
import { ApiError, changeAdminPassword, createAdminPageFavorite, deleteAdminPageFavorite, getAdminCampusScope, getRememberedAdminAccount, listAdminPageFavorites, setAdminCampusScope, type AdminMfaChallenge } from './api/admin'
import { useAdminAuth } from './features/auth/AdminAuthContext'
import { AdminAuthProvider } from './features/auth/AdminAuthProvider'
import { RecentVerificationGate } from './features/auth/RecentVerificationGate'
import { rememberBrowserPassword } from './features/auth/browserPassword'
import { FavoritesContext } from './features/favorites/FavoritesContext'
import { findRoute, navigate, preloadPage, SIDEBAR_SECTIONS, sidebarGroups, useHashPath, visibleGroups, type AdminPageDef } from './routes'
import antdZhCN from './locale/antdZhCN'
import './App.css'
import './styles/xq.css'

const roleNames: Record<string, string> = {
  super_admin: '超级管理员',
  platform_admin: '平台管理员',
  operations_admin: '运营管理员',
  campus_agent: '学校代理',
  region_agent: '省市区经销商',
  task_reviewer: '任务审核员',
  push_operator: '地推运营',
  region_push_operator: '区域地推运营',
  campus_push_operator: '本校地推运营',
  community_reviewer: '社区审核员',
  customer_service: '客服人员',
  warehouse: '仓储人员',
  finance: '财务人员',
  auditor: '审计人员',
  store_manager: '店长',
}

function LoginPage() {
  const { login, verifyMfa } = useAdminAuth()
  const rememberedAccount = getRememberedAdminAccount()
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [challenge, setChallenge] = useState<AdminMfaChallenge | null>(null)
  const [rememberLogin, setRememberLogin] = useState(true)

  const submit = async (values: { account: string; password: string; code?: string; remember?: boolean }) => {
    setSubmitting(true)
    setError(null)
    try {
      if (challenge) {
        await verifyMfa(challenge, values.code ?? '', rememberLogin)
      } else {
        const remember = values.remember ?? true
        setRememberLogin(remember)
        const challengeResult = await login(values.account, values.password, remember)
        if (!challengeResult) void rememberBrowserPassword(values.account, values.password)
        setChallenge(challengeResult)
      }
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : '登录失败，请检查网络后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <main className="xq-login">
      <aside className="xq-login-aside">
        <div className="xq-login-eyebrow">校圈 · 校园任务商城</div>
        <h1 className="xq-login-title">运营管理平台</h1>
        <p className="xq-login-desc">
          面向校园微信小程序与多端 H5 的统一运营后台。任务、组团、社区内容和关键资产操作均进入审计记录，保障平台安全合规运营。
        </p>
        <div className="xq-login-chips">
          <span>最小权限</span><span>全程审计</span><span>双因素认证</span>
        </div>
      </aside>
      <section className="xq-login-main">
        <div className="xq-login-form">
          <h2>{challenge ? '完成二次验证' : '登录管理后台'}</h2>
          <p className="sub">{challenge ? '输入验证器动态码或一次性恢复码' : '请输入管理员账号和密码'}</p>
          {error && <Alert showIcon type="error" title={error} className="xq-login-alert" />}
          <Form name="admin-login" autoComplete="on" layout="vertical" requiredMark={false} initialValues={{ account: rememberedAccount, remember: true }} onFinish={submit} size="large">
            {!challenge && <Form.Item label="管理员账号" name="account" rules={[{ required: true, message: '请输入管理员账号' }]}>
              <Input autoComplete="username" placeholder="请输入账号" />
            </Form.Item>}
            {!challenge && <Form.Item label="密码" name="password" rules={[{ required: true, message: '请输入密码' }]}>
              <Input.Password autoComplete="current-password" placeholder="请输入密码" />
            </Form.Item>}
            {challenge && <Form.Item label="验证码或恢复码" name="code" rules={[{ required: true, message: '请输入验证码或恢复码' }]}>
              <Input autoComplete="one-time-code" placeholder="6 位动态码" />
            </Form.Item>}
            <Button block type="primary" htmlType="submit" loading={submitting}>{challenge ? '验证并登录' : '登 录'}</Button>
            {!challenge && (
              <div className="xq-login-foot">
                <Form.Item name="remember" valuePropName="checked" noStyle>
                  <Checkbox>30 天内免登录</Checkbox>
                </Form.Item>
                <a href="#forgot" onClick={(e) => e.preventDefault()}>忘记密码？</a>
              </div>
            )}
            {!challenge && (
              <p style={{ marginTop: 8, marginBottom: 0, color: '#8c8c8c', fontSize: 12 }}>
                登录成功后浏览器会提示保存密码；勾选「30 天内免登录」可避免重复登录。
              </p>
            )}
            {challenge && <Button block type="link" onClick={() => { setChallenge(null); setError(null) }}>返回账号登录</Button>}
          </Form>
          <p className="xq-login-help">
            首位管理员由运维人员通过 <code>php artisan admin:create</code> 安全创建，不提供通用默认密码。
          </p>
          <p style={{ marginTop: 4, marginBottom: 0, color: '#15803d', fontSize: 12 }}>
            门店店长请使用手机号登录，初始密码 123456；首次登录必须先修改密码。
          </p>
          <p style={{ marginTop: 4, marginBottom: 0, color: '#15803d', fontSize: 12 }}>
            导师建课请进入 <a href="#/tutor/login">导师工作台</a>，使用已认证手机号接收验证码登录。
          </p>
        </div>
      </section>
    </main>
  )
}

/** 店长PC账号首次登录：必须修改默认密码后才能进入工作台。 */
function ForcePasswordChangePage() {
  const { admin, refresh, logout } = useAdminAuth()
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const submit = async (values: { current_password: string; new_password: string; new_password_confirmation: string }) => {
    setSubmitting(true)
    setError(null)
    try {
      await changeAdminPassword(values)
      await refresh()
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : '密码修改失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#f3f6f4', padding: 24 }}>
      <div style={{ width: '100%', maxWidth: 460, background: '#fff', borderRadius: 12, padding: 32, boxShadow: '0 20px 45px rgba(15, 23, 42, 0.08)' }}>
        <h2 style={{ marginTop: 0, marginBottom: 8 }}>首次登录请修改密码</h2>
        <p style={{ color: '#6b7280', marginTop: 0 }}>
          账号 <strong>{admin?.account}</strong> 正在使用初始密码，修改成功后才能进入店长工作台。
        </p>
        <Alert
          type="info"
          showIcon
          message="新密码至少 12 位，必须同时包含字母和数字；修改后其他设备将退出登录。"
          style={{ marginBottom: 16 }}
        />
        {error && <Alert type="error" showIcon message={error} style={{ marginBottom: 16 }} />}
        <Form layout="vertical" requiredMark={false} onFinish={submit}>
          <Form.Item name="current_password" label="当前密码（初始密码 123456）" rules={[{ required: true, message: '请输入当前密码' }]}>
            <Input.Password autoComplete="current-password" />
          </Form.Item>
          <Form.Item
            name="new_password"
            label="新密码"
            rules={[
              { required: true, min: 12, message: '请输入至少 12 位的新密码' },
              { pattern: /^(?=.*[A-Za-z])(?=.*\d).+$/, message: '新密码必须同时包含字母和数字' },
            ]}
          >
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          <Form.Item
            name="new_password_confirmation"
            label="确认新密码"
            dependencies={['new_password']}
            rules={[
              { required: true, message: '请再次输入新密码' },
              ({ getFieldValue }) => ({
                validator: (_, value) => !value || getFieldValue('new_password') === value
                  ? Promise.resolve()
                  : Promise.reject(new Error('两次输入的新密码不一致')),
              }),
            ]}
          >
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          <Button block type="primary" htmlType="submit" loading={submitting}>保存新密码并进入工作台</Button>
          <Button block type="link" onClick={() => void logout()}>退出登录</Button>
        </Form>
      </div>
    </div>
  )
}

const SIDEBAR_COLLAPSED_KEY = 'xq-admin-sidebar-collapsed'
const FAVORITES_KEY_PREFIX = 'xq-admin-favorites'
const OPEN_TABS_KEY_PREFIX = 'xq-admin-open-tabs'

/** 读取本地保存的页面路径列表；数据损坏或隐私模式不可用时返回空数组。 */
function readStoredPaths(key: string): string[] {
  try {
    const raw = window.localStorage.getItem(key)
    if (!raw) return []
    const parsed: unknown = JSON.parse(raw)
    return Array.isArray(parsed) ? parsed.filter((item): item is string => typeof item === 'string') : []
  } catch {
    return []
  }
}

/** 收藏接口失败时给出可定位原因的提示，避免笼统的“收藏失败”。 */
function favoriteFailText(error: unknown): string {
  if (!(error instanceof ApiError)) return '收藏操作失败，请稍后重试。'
  switch (error.status) {
    case 401:
      return '登录已过期，请重新登录后再收藏。'
    case 403:
      return '没有权限执行该操作。'
    case 404:
      return '页面不存在，无法收藏。'
    case 422:
      return error.message
    default:
      return '收藏操作失败，请稍后重试。'
  }
}

/** 导师工作台按需加载：避免把建课编辑器的组件与样式带进后台首屏 */
const TutorApp = lazy(() => import('./features/tutor/TutorApp').then((module) => ({ default: module.TutorApp })))

/** 标签页保活上限：只保留最近打开的 5 个页面，更早的回收内存，返回时重新加载 */
const MAX_ALIVE_PANES = 5

/** 顶部标签数量上限：超出时自动关闭最早打开的非当前标签 */
const MAX_OPEN_TABS = 8

/** 标签页内容单独 memo：切换路由时只渲染当前页，避免已打开的历史页重复渲染 */
const PagePane = memo(function PagePane({ Component, hidden }: { Component: ComponentType; hidden: boolean }) {
  return (
    <div className="xq-page-pane" style={{ display: hidden ? 'none' : undefined }}>
      <Suspense fallback={<Skeleton active paragraph={{ rows: 6 }} />}>
        <Component />
      </Suspense>
    </div>
  )
})

/** 侧栏菜单独立成组件：展开/收起只重渲染菜单本身，不再带动整页与所有标签页渲染 */
const SidebarMenu = memo(function SidebarMenu({
  items,
  selectedKey,
  collapsed,
  activeGroupKey,
  onSelect,
}: {
  items: MenuProps['items']
  selectedKey?: string
  collapsed: boolean
  activeGroupKey?: string
  onSelect: (key: string) => void
}) {
  const [openKeys, setOpenKeys] = useState<string[]>(() => (activeGroupKey ? [activeGroupKey] : []))

  useEffect(() => {
    if (activeGroupKey) setOpenKeys([activeGroupKey])
  }, [activeGroupKey])

  return (
    <Menu
      theme="dark"
      mode="inline"
      inlineCollapsed={collapsed}
      selectedKeys={selectedKey ? [selectedKey] : []}
      openKeys={collapsed ? undefined : openKeys}
      onOpenChange={(keys) => setOpenKeys(keys as string[])}
      items={items}
      onClick={({ key }) => onSelect(String(key))}
    />
  )
})

function AdminShell() {
  const { admin, navigation, logout } = useAdminAuth()
  const path = useHashPath()
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return window.localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === '1'
    } catch {
      return false
    }
  })
  const [passwordOpen, setPasswordOpen] = useState(false)
  const [passwordSubmitting, setPasswordSubmitting] = useState(false)
  const [campusScope, setCampusScopeState] = useState<string | null>(() => getAdminCampusScope())
  const [passwordForm] = Form.useForm()
  const [messageApi, contextHolder] = message.useMessage()
  const [isMobile, setIsMobile] = useState(() => typeof window !== 'undefined' ? window.matchMedia('(max-width: 768px)').matches : false)
  const [mobileNavOpen, setMobileNavOpen] = useState(false)
  const [releaseVersion, setReleaseVersion] = useState('')

  const groups = useMemo(() => visibleGroups(navigation, admin?.permissions ?? []), [navigation, admin])
  const routePath = path.split('?')[0]
  const route = findRoute(routePath, groups) ?? findRoute('/workbench', groups) ?? (groups[0] ? { group: groups[0], page: groups[0].pages[0] } : null)
  const routePagePath = route?.page.path
  const usesCampusScope = Boolean((admin?.roles.includes('campus_agent') || admin?.roles.includes('region_agent')) && !admin.roles.includes('super_admin'))
  const storageScope = admin?.id ?? 'guest'
  const favoritesKey = `${FAVORITES_KEY_PREFIX}:${storageScope}`
  const tabsKey = `${OPEN_TABS_KEY_PREFIX}:${storageScope}`
  const [favoritePaths, setFavoritePaths] = useState<string[]>(() => readStoredPaths(favoritesKey))
  const [favoriteSyncing, setFavoriteSyncing] = useState(false)
  const [openPaths, setOpenPaths] = useState<string[]>(() => {
    const initial = routePagePath ?? '/workbench'
    const allowed = new Set(groups.flatMap((group) => group.pages.map((page) => page.path)))
    const stored = readStoredPaths(tabsKey).filter((item) => allowed.has(item))
    const merged = stored.includes(initial) ? stored : [...stored, initial]
    if (merged.length <= MAX_OPEN_TABS) return merged
    const others = merged.filter((item) => item !== initial)
    return [...others.slice(-(MAX_OPEN_TABS - 1)), initial]
  })
  const [mountedPaths, setMountedPaths] = useState<string[]>(() => [routePagePath ?? '/workbench'])
  const isFavorite = Boolean(routePagePath && favoritePaths.includes(routePagePath))
  const panePaths = routePagePath && !openPaths.includes(routePagePath) ? [...openPaths, routePagePath] : openPaths
  const favoritePages = useMemo(
    () => favoritePaths
      .map((item) => findRoute(item, groups)?.page)
      .filter((page): page is AdminPageDef => Boolean(page)),
    [favoritePaths, groups],
  )

  const activeGroupKey = useMemo(() => {
    if (!route) return undefined
    const section = SIDEBAR_SECTIONS.find((item) => item.paths.includes(route.page.path))
    return section?.key ?? route.group.key
  }, [route?.page.path]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!routePagePath) return
    if (!openPaths.includes(routePagePath)) {
      const next = [...openPaths, routePagePath]
      const overflow = next.length - MAX_OPEN_TABS
      // 超出上限时关闭最早打开的非当前标签
      const dropped = overflow > 0 ? next.slice(0, overflow) : []
      setOpenPaths(dropped.length ? next.filter((item) => !dropped.includes(item)) : next)
      if (dropped.length) setMountedPaths((prev) => prev.filter((item) => !dropped.includes(item)))
    }
    setMountedPaths((prev) => {
      if (prev[prev.length - 1] === routePagePath && prev.length <= MAX_ALIVE_PANES) return prev
      const next = prev.filter((item) => item !== routePagePath)
      next.push(routePagePath)
      return next.slice(-MAX_ALIVE_PANES)
    })
  }, [routePagePath]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    try {
      window.localStorage.setItem(tabsKey, JSON.stringify(openPaths))
    } catch {
      // 隐私模式下 localStorage 不可用时仅在当前会话生效
    }
  }, [openPaths, tabsKey])

  useEffect(() => {
    try {
      window.localStorage.setItem(favoritesKey, JSON.stringify(favoritePaths))
    } catch {
      // 同上：存储失败不影响当前会话使用
    }
  }, [favoritePaths, favoritesKey])

  // 登录后从服务端拉取收藏；后端为准，本地仅作离线兜底。
  // 同时把本地已有但后端缺失的收藏补传，实现历史 localStorage 数据迁移。
  useEffect(() => {
    if (!admin?.id) return
    let cancelled = false
    listAdminPageFavorites()
      .then(async (items) => {
        if (cancelled) return
        const serverPaths = items.map((item) => item.page_path)
        const serverSet = new Set(serverPaths)
        const localMissing = readStoredPaths(favoritesKey).filter(
          (path) => !serverSet.has(path) && findRoute(path, groups),
        )
        for (const path of localMissing) {
          try {
            const page = findRoute(path, groups)?.page
            await createAdminPageFavorite({ page_path: path, page_title: page?.title })
          } catch {
            // 单条迁移失败不影响其余收藏同步
          }
        }
        if (cancelled) return
        setFavoritePaths(Array.from(new Set([...serverPaths, ...localMissing])))
      })
      .catch(() => {
        // 拉取失败时保留 localStorage 中的本地收藏，不打断使用
      })
    return () => {
      cancelled = true
    }
  }, [admin?.id, favoritesKey, groups]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const mql = window.matchMedia('(max-width: 768px)')
    const onChange = (event: MediaQueryListEvent) => {
      setIsMobile(event.matches)
      if (!event.matches) setMobileNavOpen(false)
    }
    mql.addEventListener('change', onChange)
    return () => mql.removeEventListener('change', onChange)
  }, [])

  useEffect(() => {
    if (routePath === '/config/saobei') {
      navigate('/config/payment?tab=saobei')
      return
    }
    if (routePagePath && routePath !== routePagePath) navigate(routePagePath)
  }, [routePagePath, routePath])

  useEffect(() => {
    if (!usesCampusScope || !admin?.campuses.length) {
      setCampusScopeState(null)
      setAdminCampusScope(null)
      return
    }
    const stored = getAdminCampusScope()
    const next = admin.campuses.some((campus) => campus.id === stored)
      ? stored
      : (admin.campuses.find((campus) => campus.is_primary)?.id ?? admin.campuses[0].id)
    setCampusScopeState(next)
    setAdminCampusScope(next)
  }, [admin, usesCampusScope])

  useEffect(() => {
    let active = true
    fetch('/api/v1/system/version')
      .then((response) => (response.ok ? response.json() : null))
      .then((data) => {
        if (active && data && typeof data.release === 'string') {
          setReleaseVersion(data.release)
        }
      })
      .catch(() => {})
    return () => {
      active = false
    }
  }, [])

  const signOut = async () => {
    try {
      await logout()
    } catch {
      messageApi.error('退出请求未完成，本地会话已清理。')
    }
  }

  const submitPasswordChange = async (values: { current_password: string; new_password: string; new_password_confirmation: string; mfa_code?: string }) => {
    setPasswordSubmitting(true)
    try {
      await changeAdminPassword(values)
      messageApi.success('密码修改成功，其他设备上的登录已退出。')
      setPasswordOpen(false)
      passwordForm.resetFields()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '修改密码失败，请稍后重试。')
    } finally {
      setPasswordSubmitting(false)
    }
  }

  const goTo = useCallback((key: string) => {
    navigate(key)
    if (isMobile) setMobileNavOpen(false)
  }, [isMobile])

  const toggleFavoritePath = useCallback((targetPath: string, title?: string | null) => {
    if (favoriteSyncing) return
    const favorited = favoritePaths.includes(targetPath)
    const previousPaths = favoritePaths
    const nextPaths = favorited
      ? favoritePaths.filter((item) => item !== targetPath)
      : [...favoritePaths, targetPath]

    // 乐观更新本地状态与 localStorage，保证离线/弱网下也有即时反馈。
    setFavoritePaths(nextPaths)
    setFavoriteSyncing(true)

    const request = favorited
      ? deleteAdminPageFavorite(targetPath)
      : createAdminPageFavorite({ page_path: targetPath, page_title: title ?? findRoute(targetPath, groups)?.page.title ?? null })

    request
      .then(() => {
        messageApi.success(favorited ? '已取消收藏' : '已收藏，可在左侧「我的收藏」查看')
      })
      .catch((error) => {
        // 服务端失败则回滚本地状态，并提示可定位的具体原因。
        setFavoritePaths(previousPaths)
        messageApi.error(favoriteFailText(error))
      })
      .finally(() => setFavoriteSyncing(false))
  }, [favoritePaths, favoriteSyncing, groups, messageApi])

  const toggleFavorite = () => {
    if (routePagePath) toggleFavoritePath(routePagePath, route?.page.title)
  }

  const favoritesValue = useMemo(() => ({
    favoritePaths,
    favoriteSyncing,
    toggleFavorite: toggleFavoritePath,
  }), [favoritePaths, favoriteSyncing, toggleFavoritePath])

  const closeTab = (target: string) => {
    const index = openPaths.indexOf(target)
    if (index < 0) return
    const next = openPaths.filter((item) => item !== target)
    setOpenPaths(next)
    setMountedPaths((prev) => prev.filter((item) => item !== target))
    if (routePagePath === target) navigate(next[Math.min(index, next.length - 1)] ?? '/workbench')
  }

  const menuItems = useMemo<MenuProps['items']>(() => {
    const renderPageLabel = (page: AdminPageDef) => {
      const favorited = favoritePaths.includes(page.path)
      return (
        <span className="xq-menu-label" onMouseEnter={() => preloadPage(page.path)}>
          <span className="xq-menu-title">{page.title}</span>
          <button
            type="button"
            className={favorited ? 'xq-menu-fav is-active' : 'xq-menu-fav'}
            aria-label={favorited ? `取消收藏${page.title}` : `收藏${page.title}`}
            title={favorited ? '取消收藏' : '收藏'}
            disabled={favoriteSyncing}
            onClick={(event) => {
              event.stopPropagation()
              toggleFavoritePath(page.path, page.title)
            }}
          >
            {favorited ? <StarFilled /> : <StarOutlined />}
          </button>
        </span>
      )
    }

    return [
      {
        key: '/favorites',
        icon: <StarOutlined />,
        label: favoritePages.length ? `我的收藏 · ${favoritePages.length}` : '我的收藏',
      },
      ...sidebarGroups(groups).map((group) => group.pages.length === 1
        ? { key: group.pages[0].path, icon: group.icon, label: renderPageLabel(group.pages[0]) }
        : { key: group.key, icon: group.icon, label: group.label, children: group.pages.map((page) => ({ key: page.path, label: renderPageLabel(page) })) }),
    ]
  }, [groups, favoritePaths, favoriteSyncing, favoritePages, toggleFavoritePath])

  const toggleCollapsed = () => {
    setCollapsed((value) => {
      const next = !value
      try {
        window.localStorage.setItem(SIDEBAR_COLLAPSED_KEY, next ? '1' : '0')
      } catch {
        // 隐私模式下 localStorage 不可用时仅本次生效
      }
      return next
    })
  }

  return (
    <Layout className="xq-layout">
      {contextHolder}
      {!isMobile && (
        <Layout.Sider width={216} collapsedWidth={72} collapsed={collapsed} className="xq-sider">
          <div className="xq-sider-brand" title={collapsed ? '校圈 Admin' : undefined}>
            <span className="logo">校</span>{!collapsed && <span>校圈 Admin</span>}
          </div>
          <SidebarMenu
            items={menuItems}
            selectedKey={route?.page.path}
            collapsed={collapsed}
            activeGroupKey={activeGroupKey}
            onSelect={goTo}
          />
          <div className="xq-sider-foot">
            {collapsed
              ? `v${releaseVersion ? releaseVersion.slice(0, 7) : '版本未知'}`
              : `校圈 Admin · v${releaseVersion ? releaseVersion.slice(0, 7) : '版本未知'}`}
          </div>
        </Layout.Sider>
      )}
      <Drawer
        open={mobileNavOpen}
        onClose={() => setMobileNavOpen(false)}
        placement="left"
        width={260}
        closable={false}
        className="xq-mobile-drawer"
      >
        <div className="xq-sider-brand"><span className="logo">校</span><span>校圈 Admin</span></div>
        <SidebarMenu
          items={menuItems}
          selectedKey={route?.page.path}
          collapsed={false}
          activeGroupKey={activeGroupKey}
          onSelect={goTo}
        />
        <div className="xq-mobile-drawer-footer">
          <div className="xq-mobile-drawer-user">
            <Avatar size={32}>{admin?.display_name.slice(0, 1)}</Avatar>
            <span>
              <strong>{admin?.display_name}</strong>
              <small>{admin?.roles.map((role) => roleNames[role] ?? role).join('、')}</small>
            </span>
          </div>
          <div className="xq-mobile-drawer-actions">
            <Button type="text" icon={<KeyOutlined />} onClick={() => { setMobileNavOpen(false); setPasswordOpen(true) }}>修改密码</Button>
            <Button type="text" danger icon={<LogoutOutlined />} onClick={signOut}>退出登录</Button>
          </div>
        </div>
      </Drawer>
      <Layout>
        <Layout.Header className="xq-header">
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, minWidth: 0 }}>
            {isMobile ? (
              <Button type="text" className="xq-mobile-menu-btn" icon={<MenuOutlined />} onClick={() => setMobileNavOpen(true)} />
            ) : (
              <Tooltip title={collapsed ? '展开侧边栏' : '收起侧边栏'} placement="bottomLeft">
                <Button
                  type="text"
                  aria-label={collapsed ? '展开侧边栏' : '收起侧边栏'}
                  icon={collapsed ? <MenuUnfoldOutlined /> : <MenuFoldOutlined />}
                  onClick={toggleCollapsed}
                />
              </Tooltip>
            )}
            <Breadcrumb items={[
              { title: '首页' },
              ...(route?.group.key === 'workbench' || route?.group.key === 'apps'
                ? [{ title: route?.page.title ?? '' }]
                : [{ title: route?.group.label ?? '' }, { title: route?.page.title ?? '' }]),
            ]} />
            <Tooltip title={isFavorite ? '取消收藏该页面' : '收藏该页面'}>
              <Button
                type="text"
                className={isFavorite ? 'xq-fav-btn is-active' : 'xq-fav-btn'}
                aria-label={isFavorite ? '取消收藏该页面' : '收藏该页面'}
                loading={favoriteSyncing}
                disabled={!routePagePath}
                icon={isFavorite ? <StarFilled /> : <StarOutlined />}
                onClick={toggleFavorite}
              >
                <span className="xq-fav-label">{isFavorite ? '已收藏' : '收藏'}</span>
              </Button>
            </Tooltip>
          </div>
          <div className="xq-header-right">
            {usesCampusScope && admin?.campuses.length ? (
              <Select
                aria-label="切换当前运营学校"
                value={campusScope ?? undefined}
                onChange={(v) => { setAdminCampusScope(v); setCampusScopeState(v) }}
                options={admin.campuses.map((campus) => ({ value: campus.id, label: `${campus.name}${campus.is_primary ? ' · 主负责' : ''}` }))}
                popupMatchSelectWidth={260}
              />
            ) : null}
            <Badge dot color="#f59e0b"><span className="xq-header-bell"><BellOutlined /></span></Badge>
            <Button type="text" className="xq-header-action-desktop" icon={<KeyOutlined />} onClick={() => setPasswordOpen(true)}>修改密码</Button>
            <Button type="text" danger className="xq-header-action-desktop" icon={<LogoutOutlined />} onClick={signOut}>退出登录</Button>
            <Dropdown
              trigger={['click']}
              placement="bottomRight"
              menu={{
                items: [
                  { key: 'password', icon: <KeyOutlined />, label: '修改密码' },
                  { type: 'divider' },
                  { key: 'logout', icon: <LogoutOutlined />, danger: true, label: '退出登录' },
                ],
                onClick: ({ key }) => {
                  if (key === 'password') setPasswordOpen(true)
                  if (key === 'logout') signOut()
                },
              }}
            >
              <div className="xq-header-user">
                <Avatar size={32}>{admin?.display_name.slice(0, 1)}</Avatar>
                <span><strong style={{ fontSize: 13 }}>{admin?.display_name}</strong><small>{admin?.roles.map((role) => roleNames[role] ?? role).join('、')}</small></span>
                <DownOutlined style={{ fontSize: 10, color: '#9ca3af' }} />
              </div>
            </Dropdown>
          </div>
        </Layout.Header>
        {route && panePaths.length > 0 && (
          <div className="xq-tabbar" role="tablist" aria-label="已打开页面">
            {panePaths.map((item) => {
              const info = findRoute(item, groups)
              if (!info) return null
              const active = item === routePagePath
              return (
                <div key={item} className={active ? 'xq-tab is-active' : 'xq-tab'}>
                  <button
                    type="button"
                    role="tab"
                    aria-selected={active}
                    className="xq-tab-label"
                    title={`${info.group.label} / ${info.page.title}`}
                    onMouseEnter={() => preloadPage(item)}
                    onClick={() => goTo(item)}
                  >
                    {info.page.title}
                  </button>
                  {panePaths.length > 1 && (
                    <button
                      type="button"
                      className="xq-tab-close"
                      aria-label={`关闭${info.page.title}`}
                      onClick={() => closeTab(item)}
                    >
                      <CloseOutlined />
                    </button>
                  )}
                </div>
              )
            })}
          </div>
        )}
        <Layout.Content className="xq-content">
          <FavoritesContext.Provider value={favoritesValue}>
            {panePaths.map((item) => {
              const info = findRoute(item, groups)
              const mounted = mountedPaths.includes(item) || item === routePagePath
              if (!info || !mounted) return null
              return (
                <PagePane
                  key={`${item}:${campusScope ?? 'global'}`}
                  Component={info.page.element}
                  hidden={item !== routePagePath}
                />
              )
            })}
            {!route && <Result status="404" title="页面不存在或未授权" />}
          </FavoritesContext.Provider>
        </Layout.Content>
      </Layout>
      <Modal
        title="修改登录密码"
        open={passwordOpen}
        onCancel={() => { setPasswordOpen(false); passwordForm.resetFields() }}
        onOk={() => passwordForm.submit()}
        okText="确认修改"
        cancelText="取消"
        confirmLoading={passwordSubmitting}
        destroyOnHidden
      >
        <Alert type="info" showIcon title="新密码至少 12 位，必须同时包含字母和数字；修改后其他设备将退出登录。" style={{ marginBottom: 16 }} />
        <Form form={passwordForm} layout="vertical" onFinish={submitPasswordChange}>
          <Form.Item name="current_password" label="当前密码" rules={[{ required: true, message: '请输入当前密码' }]}>
            <Input.Password autoComplete="current-password" />
          </Form.Item>
          <Form.Item name="new_password" label="新密码" rules={[{ required: true, min: 12, message: '请输入至少 12 位的新密码' }, { pattern: /^(?=.*[A-Za-z])(?=.*\d).+$/, message: '新密码必须同时包含字母和数字' }]}>
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          <Form.Item name="new_password_confirmation" label="确认新密码" dependencies={['new_password']} rules={[{ required: true, message: '请再次输入新密码' }, ({ getFieldValue }) => ({ validator: (_, value) => !value || getFieldValue('new_password') === value ? Promise.resolve() : Promise.reject(new Error('两次输入的新密码不一致')) })]}>
            <Input.Password autoComplete="new-password" />
          </Form.Item>
          {admin?.requires_mfa && <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true, message: '请输入动态验证码或恢复码' }]}>
            <Input autoComplete="one-time-code" inputMode="numeric" />
          </Form.Item>}
        </Form>
      </Modal>
    </Layout>
  )
}

function AppContent() {
  const path = useHashPath()
  const { admin, loading } = useAdminAuth()
  if (path === '/tutor' || path.startsWith('/tutor/')) {
    return (
      <Suspense fallback={<div style={{ padding: 48 }}><Skeleton active paragraph={{ rows: 6 }} /></div>}>
        <TutorApp />
      </Suspense>
    )
  }
  if (loading) return <div className="app-loading"><Skeleton active paragraph={{ rows: 4 }} /></div>
  if (admin?.must_change_password) return <ForcePasswordChangePage />
  return admin ? <><RecentVerificationGate /><AdminShell /></> : <LoginPage />
}

function App() {
  return (
    <ConfigProvider locale={antdZhCN} pagination={{ showSizeChanger: true, totalBoundaryShowSizeChanger: 0 }} theme={{ token: { colorPrimary: '#22c55e', colorInfo: '#22c55e', colorSuccess: '#16a34a', colorWarning: '#d97706', colorError: '#dc2626', colorText: '#1f2937', colorTextSecondary: '#6b7280', colorBgLayout: '#f3f6f4', colorBgContainer: '#ffffff', colorBorder: '#d8ded9', colorBorderSecondary: '#eef1ef', borderRadius: 8, borderRadiusLG: 12, controlHeight: 36, fontFamily: 'Inter, "PingFang SC", "Microsoft YaHei", sans-serif' }, components: { Menu: { darkItemBg: 'transparent', darkSubMenuItemBg: 'transparent', darkItemSelectedBg: '#15803d', darkItemSelectedColor: '#ffffff', darkItemHoverBg: '#10492f', darkItemColor: '#9fc3b2' }, Table: { headerBg: 'transparent', headerColor: '#6b7280' } } }}>
      <AdminAuthProvider><AppContent /></AdminAuthProvider>
    </ConfigProvider>
  )
}

export default App
