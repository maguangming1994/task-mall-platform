import {
  Alert, Button, Card, ColorPicker, Form, Input, message, Popconfirm, Select, Space, Switch,
  Tag, Typography, Row, Col, Divider,
} from 'antd'
import type { Color } from 'antd/es/color-picker'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError, listSettingVersions, listSettings, publishSetting, saveSettingDraft,
  type SettingVersion, type SettingValue,
} from '../../api/admin'

type NavTarget = 'home' | 'tasks' | 'products' | 'community' | 'discover' | 'message' | 'account'

interface BottomNavItem {
  id: string
  label: string
  target: NavTarget
  enabled: boolean
  icon_url: string
  active_icon_url: string
}

interface BottomNavStyle {
  background_color: string
  text_color: string
  active_color: string
  border_color: string
}

interface BottomNavConfig {
  items: BottomNavItem[]
  style: BottomNavStyle
}

const ALLOWED_TARGETS: NavTarget[] = ['home', 'tasks', 'products', 'community', 'discover', 'message', 'account']
const DEFAULT_TARGETS: NavTarget[] = ['home', 'tasks', 'products', 'community', 'account']
const TARGET_LABEL: Record<NavTarget, string> = {
  home: '首页', tasks: '任务', products: '积分', community: '圈子', discover: '发现', message: '消息', account: '我的',
}
const TARGET_ICON: Record<NavTarget, string> = {
  home: '🏠', tasks: '📋', products: '🎁', community: '💬', discover: '🧭', message: '✉️', account: '👤',
}

const SETTING_KEY = 'navigation.bottom_tabs'

const defaultConfig: BottomNavConfig = {
  items: DEFAULT_TARGETS.map(t => ({
    id: t, label: TARGET_LABEL[t], target: t, enabled: true, icon_url: '', active_icon_url: '',
  })),
  style: { background_color: '#FFFFFF', text_color: '#7A859B', active_color: '#12A66A', border_color: '#E7EBF2' },
}

/** 蓝狐导航预设：对齐首页设计稿的蓝色主题与内置图标，套用后可继续微调再发布。 */
const bluefoxPreset: BottomNavConfig = {
  items: [
    { id: 'community', label: '圈子', target: 'community', enabled: true, icon_url: '/static/icons/tabbar-community.svg', active_icon_url: '/static/icons/tabbar-community-active.svg' },
    { id: 'discover', label: '发现', target: 'discover', enabled: true, icon_url: '/static/icons/tabbar-discover.svg', active_icon_url: '/static/icons/tabbar-discover-active.svg' },
    { id: 'home', label: '首页', target: 'home', enabled: true, icon_url: '/static/icons/tabbar-home.svg', active_icon_url: '/static/icons/tabbar-home-active.svg' },
    { id: 'message', label: '消息', target: 'message', enabled: true, icon_url: '/static/icons/tabbar-message.svg', active_icon_url: '/static/icons/tabbar-message-active.svg' },
    { id: 'account', label: '我的', target: 'account', enabled: true, icon_url: '/static/icons/tabbar-account.svg', active_icon_url: '/static/icons/tabbar-account-active.svg' },
  ],
  style: { background_color: '#FFFFFF', text_color: '#5D7CA3', active_color: '#1E5AFF', border_color: '#E7EBF2' },
}

type DraftState = { value: BottomNavConfig; reason: string; lock_version: number } | null

export function BottomNavPage() {
  const [loading, setLoading] = useState(true)
  const [current, setCurrent] = useState<BottomNavConfig>(defaultConfig)
  const [draft, setDraft] = useState<DraftState>(null)
  const [publishedVersion, setPublishedVersion] = useState<number | null>(null)
  const [versions, setVersions] = useState<SettingVersion[]>([])
  const [saving, setSaving] = useState(false)
  const [publishing, setPublishing] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const { items } = await listSettings('navigation')
      const setting = items.find(s => s.key === SETTING_KEY)
      if (setting) {
        const value = (setting.current_value as unknown as BottomNavConfig) || defaultConfig
        const sourceItems = Array.isArray(value.items) && value.items.length ? value.items : defaultConfig.items
        const normalized: BottomNavConfig = {
          items: sourceItems.map((item: BottomNavItem) => ({
            ...item,
            id: item.id || item.target,
            enabled: item.enabled !== false,
            label: item.label || TARGET_LABEL[item.target],
          })),
          style: value.style ?? defaultConfig.style,
        }
        setCurrent(normalized)
        setPublishedVersion(setting.current_version)
        if (setting.draft) {
          setDraft({
            value: (setting.draft.value as unknown as BottomNavConfig) || normalized,
            reason: setting.draft.reason,
            lock_version: setting.draft.lock_version,
          })
        } else {
          setDraft(null)
        }
      }
      const versionsRes = await listSettingVersions(SETTING_KEY)
      setVersions(versionsRes.items)
    } catch (e) {
      message.error('加载底部导航配置失败')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { void load() }, [load])

  const displayConfig = draft?.value ?? current
  const dirty = draft !== null

  async function handleSaveDraft() {
    if (!draft) return
    setSaving(true)
    try {
      const next = await saveSettingDraft(SETTING_KEY, draft.value as unknown as SettingValue, draft.reason || '更新底部导航', draft.lock_version)
      setDraft({ value: next.value as unknown as BottomNavConfig, reason: next.reason, lock_version: next.lock_version })
      message.success('草稿已保存')
    } catch (e) {
      if (e instanceof ApiError && e.code === 'SETTING_DRAFT_CONFLICT') {
        message.warning('草稿已被他人修改，请刷新后重试')
      } else {
        message.error('保存失败')
      }
    } finally {
      setSaving(false)
    }
  }

  async function handlePublish() {
    setPublishing(true)
    try {
      // 先保存当前编辑为草稿，避免“发布旧草稿”或首发布 409。
      const saved = await saveSettingDraft(
        SETTING_KEY,
        displayConfig as unknown as SettingValue,
        draft?.reason || '更新底部导航',
        draft?.lock_version,
      )
      setDraft({ value: saved.value as unknown as BottomNavConfig, reason: saved.reason, lock_version: saved.lock_version })
      const ver = await publishSetting(SETTING_KEY)
      setPublishedVersion(ver.version)
      setCurrent(displayConfig)
      setDraft(null)
      message.success(`已发布 v${ver.version}`)
      await load()
    } catch {
      message.error('发布失败')
    } finally {
      setPublishing(false)
    }
  }

  function applyBluefoxPreset() {
    setDraft({ value: bluefoxPreset, reason: '套用蓝狐导航', lock_version: draft?.lock_version ?? 0 })
  }

  function updateItem(index: number, patch: Partial<BottomNavItem>) {
    const items = displayConfig.items.map((it, i) => i === index ? { ...it, ...patch } : it)
    setDraft({
      value: { ...displayConfig, items },
      reason: draft?.reason ?? '更新底部导航',
      lock_version: draft?.lock_version ?? 0,
    })
  }

  function updateStyle(patch: Partial<BottomNavStyle>) {
    setDraft({
      value: { ...displayConfig, style: { ...displayConfig.style, ...patch } },
      reason: draft?.reason ?? '更新底部导航',
      lock_version: draft?.lock_version ?? 0,
    })
  }

  const itemsEditing = displayConfig.items

  if (loading) return <Alert type="info" message="加载中..." showIcon />

  return (
    <div style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
      {/* 左：编辑区 */}
      <div style={{ flex: 1, minWidth: 0 }}>
        {dirty && (
          <Alert
            type="warning"
            showIcon
            message="存在未发布的草稿"
            description={'修改已保存为草稿，点击"保存草稿"保留，或"发布"生效到线上。'}
            style={{ marginBottom: 16 }}
            action={
              <Space>
                <Button size="small" loading={saving} onClick={handleSaveDraft}>保存草稿</Button>
                <Popconfirm title="确认发布到线上？" description="发布后 H5 端立即可见新的底部导航。" onConfirm={handlePublish}>
                  <Button size="small" type="primary" loading={publishing}>发布</Button>
                </Popconfirm>
              </Space>
            }
          />
        )}

        <Alert
          type="info"
          showIcon
          message="蓝狐导航"
          description="按首页设计稿的蓝色主题与内置图标生成一套底部导航，套用后可继续微调，再点击发布生效。"
          action={<Button size="small" onClick={applyBluefoxPreset}>套用</Button>}
          style={{ marginBottom: 16 }}
        />

        {/* 标签页列表 */}
        <Card
          title="导航项（最多 5 项，固定目标）"
          size="small"
          extra={
            <span>
              已启用 <Tag color="green">{itemsEditing.filter(i => i.enabled).length}</Tag> / 5 项
              {publishedVersion !== null && <Tag style={{ marginLeft: 8 }}>线上 v{publishedVersion}</Tag>}
            </span>
          }
          style={{ marginBottom: 16 }}
        >
          <Form layout="vertical" size="small">
            {itemsEditing.map((item, index) => (
              <div key={item.id} style={{
                display: 'flex', gap: 12, padding: '8px 0',
                borderBottom: index < itemsEditing.length - 1 ? '1px dashed #eee' : 'none',
                alignItems: 'flex-end',
              }}>
                <div style={{ width: 40, textAlign: 'center', fontSize: 24, lineHeight: '32px' }}>
                  {TARGET_ICON[item.target]}
                </div>
                <div style={{ flex: '0 0 120px' }}>
                  <Form.Item label="目标" style={{ marginBottom: 4 }}>
                    <Select
                      value={item.target}
                      disabled
                      options={ALLOWED_TARGETS.map(t => ({ value: t, label: TARGET_LABEL[t] }))}
                    />
                  </Form.Item>
                </div>
                <div style={{ flex: '1 1 180px' }}>
                  <Form.Item label="显示文字" style={{ marginBottom: 4 }}>
                    <Input
                      value={item.label}
                      maxLength={6}
                      onChange={e => updateItem(index, { label: e.target.value })}
                    />
                  </Form.Item>
                </div>
                <div style={{ flex: '0 0 80px' }}>
                  <Form.Item label="启用" style={{ marginBottom: 4 }}>
                    <Switch checked={item.enabled} onChange={v => updateItem(index, { enabled: v })} />
                  </Form.Item>
                </div>
                {item.target === 'products' && (
                  <Tag color="gold" style={{ marginBottom: 22 }}>中间凸起</Tag>
                )}
              </div>
            ))}
          </Form>
        </Card>

        {/* 样式 */}
        <Card title="外观样式" size="small" style={{ marginBottom: 16 }}>
          <Row gutter={16}>
            <Col span={6}>
              <div style={{ marginBottom: 8 }}>背景色</div>
              <ColorPicker
                showText
                value={displayConfig.style.background_color}
                onChange={(c: Color) => updateStyle({ background_color: c.toHexString() })}
              />
            </Col>
            <Col span={6}>
              <div style={{ marginBottom: 8 }}>文字色（未激活）</div>
              <ColorPicker
                showText
                value={displayConfig.style.text_color}
                onChange={(c: Color) => updateStyle({ text_color: c.toHexString() })}
              />
            </Col>
            <Col span={6}>
              <div style={{ marginBottom: 8 }}>高亮色（激活）</div>
              <ColorPicker
                showText
                value={displayConfig.style.active_color}
                onChange={(c: Color) => updateStyle({ active_color: c.toHexString() })}
              />
            </Col>
            <Col span={6}>
              <div style={{ marginBottom: 8 }}>顶部分割线</div>
              <ColorPicker
                showText
                value={displayConfig.style.border_color}
                onChange={(c: Color) => updateStyle({ border_color: c.toHexString() })}
              />
            </Col>
          </Row>
          <Divider style={{ margin: '16px 0' }} />
          <Typography.Text type="secondary" style={{ fontSize: 12 }}>
            图标说明：远程 <code>icon_url</code>/<code>active_icon_url</code> 支持 CDN 图片链接；为空时使用内置 SVG 占位。
            中间"积分"项在 H5 端会自动渲染为凸起绿色渐变圆形按钮（由前端硬编码）。
          </Typography.Text>
        </Card>

        {/* 版本历史 */}
        {versions.length > 0 && (
          <Card title="发布历史" size="small">
            <Space direction="vertical" style={{ width: '100%' }}>
              {versions.slice(0, 5).map(v => (
                <div key={v.version} style={{ display: 'flex', justifyContent: 'space-between', fontSize: 13 }}>
                  <span>
                    <Tag color={v.source === 'rollback' ? 'orange' : 'blue'}>v{v.version}</Tag>
                    <Typography.Text type="secondary">{v.reason}</Typography.Text>
                  </span>
                  <Typography.Text type="secondary">{new Date(v.published_at).toLocaleString()}</Typography.Text>
                </div>
              ))}
            </Space>
          </Card>
        )}
      </div>

      {/* 右：手机预览 */}
      <PhonePreview config={displayConfig} />
    </div>
  )
}

function PhonePreview({ config }: { config: BottomNavConfig }) {
  const enabledItems = config.items.filter(i => i.enabled)
  const style = config.style
  // 与 H5 端一致：按“可见项”计算中间凸起位置，停用某项后不会错位。
  const featuredIndex = enabledItems.findIndex(i => i.target === 'products')

  return (
    <div style={{ width: 300, position: 'sticky', top: 24 }}>
      <div style={{
        background: '#fff',
        border: '1px solid #e8e8e8',
        borderRadius: 20,
        padding: 12,
        boxShadow: '0 4px 20px rgba(0,0,0,.06)',
      }}>
        <div style={{
          height: 480, background: '#f4f6f4', borderRadius: 12, marginBottom: 12,
          display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#aaa', fontSize: 12,
        }}>
          H5 首页内容区
        </div>
        <div style={{
          display: 'flex', alignItems: 'flex-start',
          height: 68, padding: '6px 4px 0', borderTop: `1px solid ${style.border_color}`,
          background: style.background_color,
          borderRadius: 8,
        }}>
          {enabledItems.map((item, index) => {
            const isFeatured = index === featuredIndex
            return (
              <div key={item.id} style={{
                flex: 1, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 2,
                paddingTop: isFeatured ? 0 : 4, position: 'relative',
              }}>
                <div style={isFeatured ? {
                  width: 44, height: 44, marginTop: -22,
                  borderRadius: '50%', background: 'linear-gradient(135deg,#12D978,#08A152)',
                  border: '3px solid #fff', display: 'flex', alignItems: 'center', justifyContent: 'center',
                  fontSize: 20, boxShadow: '0 6px 14px rgba(11,191,99,.35)',
                } : {
                  width: 28, height: 28, borderRadius: 8,
                  background: style.text_color + '22', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 14,
                }}>
                  {TARGET_ICON[item.target]}
                </div>
                <span style={{ fontSize: 11, color: isFeatured ? style.active_color : style.text_color, fontWeight: isFeatured ? 600 : 400 }}>
                  {item.label}
                </span>
              </div>
            )
          })}
        </div>
      </div>
      <Typography.Text type="secondary" style={{ fontSize: 11, display: 'block', textAlign: 'center', marginTop: 8 }}>
        实时预览 · 与 H5 端一致
      </Typography.Text>
    </div>
  )
}
