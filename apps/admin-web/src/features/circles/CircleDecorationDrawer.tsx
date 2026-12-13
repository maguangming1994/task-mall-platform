import { Alert, Button, Drawer, Popconfirm, Space, Switch, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  getCircleDecoration,
  resetCircleDecoration,
  saveCircleDecoration,
  type CircleDecorationPageKey,
  type CircleRow,
} from '../../api/campusServices'
import type { DecorationPageConfig, DecorationSection } from '../../api/admin'
import { DecorationWorkbench } from '../decoration/DecorationWorkbench'
import { createDecorationSection } from '../decoration/sectionRegistry'

const CIRCLE_TABS: Array<{ key: CircleDecorationPageKey; label: string; hint: string }> = [
  { key: 'home', label: '圈首页', hint: '圈子第一屏，公告与统计仍由圈子壳头部展示。' },
  { key: 'posts', label: '动态', hint: '启用 DIY 后替换默认动态列表；未启用时保持默认列表。' },
  { key: 'tasks', label: '任务', hint: '可放置任务列表、公告、图片等区块。' },
  { key: 'courses', label: '课程', hint: '可放置课程入口、图文推荐等区块。' },
  { key: 'mine', label: '我的', hint: 'DIY 内容下方仍保留返回校园版与退出圈子入口。' },
]

/** 圈子场景可用的组件：去掉依赖校区交易与校园主视觉的组件。 */
const CIRCLE_ALLOWED_TYPES = [
  'banner', 'announcement', 'quick_grid', 'image_banner', 'image_text',
  'post_list', 'task_list', 'rich_text', 'spacer', 'nav_bar', 'search_box',
  'page_title', 'list_nav', 'tag_group', 'image_group', 'button_group', 'divider',
  'activity_group', 'member_card', 'qr_code', 'video', 'tab_nav', 'ad_banner',
  'image_showcase', 'notice_bar', 'hot_tags', 'title_bar', 'tile_ad', 'popup',
  'today_topic', 'category_grid', 'hot_list', 'identity_card', 'service_grid',
  'stat_grid', 'join_progress', 'badge_group', 'invite_banner', 'point_card',
]

const EMPTY_PAGE: Omit<DecorationPageConfig, 'sections'> = {
  name: '',
  title: '',
  description: '',
  cover_url: '',
  background_color: '',
  background_url: '',
  style_version: 'v1',
}

type PagesState = Record<CircleDecorationPageKey, DecorationPageConfig>
type EnabledState = Record<CircleDecorationPageKey, boolean>

function emptyPages(): PagesState {
  return CIRCLE_TABS.reduce((result, tab) => {
    result[tab.key] = { ...EMPTY_PAGE, sections: [] }
    return result
  }, {} as PagesState)
}

function emptyEnabled(): EnabledState {
  return CIRCLE_TABS.reduce((result, tab) => {
    result[tab.key] = false
    return result
  }, {} as EnabledState)
}

interface Props {
  open: boolean
  circle: CircleRow | null
  onClose: () => void
}

/**
 * 圈子装修抽屉：复用平台装修工作台，按圈子独立保存圈首页与 4 个一级页面。
 */
export function CircleDecorationDrawer({ open, circle, onClose }: Props) {
  const [messageApi, contextHolder] = message.useMessage()
  const [pages, setPages] = useState<PagesState>(emptyPages)
  const [enabled, setEnabled] = useState<EnabledState>(emptyEnabled)
  const [activeKey, setActiveKey] = useState<CircleDecorationPageKey>('home')
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)

  const load = useCallback(async (circleId: string) => {
    setLoading(true)
    try {
      const data = await getCircleDecoration(circleId)
      const nextPages = emptyPages()
      CIRCLE_TABS.forEach((tab) => {
        const page = data.pages[tab.key]
        nextPages[tab.key] = {
          ...EMPTY_PAGE,
          ...(page ?? {}),
          sections: page?.sections ?? [],
        }
      })
      setPages(nextPages)
      setEnabled({ ...emptyEnabled(), ...data.enabled })
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '圈子装修加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => {
    if (!open || !circle) return
    setActiveKey('home')
    setSelectedId(null)
    void load(circle.id)
  }, [open, circle, load])

  const activeConfig = pages[activeKey]

  const updatePage = (patch: Partial<DecorationPageConfig>) => {
    setPages((current) => ({ ...current, [activeKey]: { ...current[activeKey], ...patch } }))
  }

  const updateSections = (sections: DecorationSection[]) => updatePage({ sections })

  const addSection = (type: string) => {
    const section = createDecorationSection(type)
    updateSections([...activeConfig.sections, section])
    setSelectedId(section.id)
  }

  const save = async () => {
    if (!circle) return
    setSaving(true)
    try {
      const data = await saveCircleDecoration(circle.id, { pages, enabled })
      setEnabled({ ...emptyEnabled(), ...data.enabled })
      messageApi.success('圈子装修已保存，用户端刷新后生效。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const reset = async () => {
    if (!circle) return
    setSaving(true)
    try {
      await resetCircleDecoration(circle.id)
      setPages(emptyPages())
      setEnabled(emptyEnabled())
      setSelectedId(null)
      messageApi.success('已恢复圈子默认布局。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '重置失败。')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Drawer
      open={open}
      width="min(1380px, 96vw)"
      title={circle ? `${circle.name} · 圈子装修` : '圈子装修'}
      onClose={onClose}
      destroyOnClose
      styles={{ body: { padding: 12, background: '#F7F9FC' } }}
    >
      {contextHolder}
      <Space direction="vertical" size="middle" style={{ width: '100%' }}>
        <Alert
          showIcon
          type="info"
          message="启用后用户端立即使用 DIY 页面；未启用的页面继续使用圈子默认布局。动态列表与任务列表组件自动读取当前圈子内容，不会串到校区数据。保存会同时发布，请确认内容无误。"
        />
        <Space wrap style={{ justifyContent: 'space-between', width: '100%' }}>
          <Space wrap>
            <Switch
              checked={enabled[activeKey]}
              onChange={(checked) => setEnabled((current) => ({ ...current, [activeKey]: checked }))}
              checkedChildren="已启用"
              unCheckedChildren="未启用"
            />
            <Typography.Text type="secondary">
              {CIRCLE_TABS.find((tab) => tab.key === activeKey)?.hint}
            </Typography.Text>
          </Space>
          <Space>
            <Popconfirm title="恢复默认布局会删除该圈子全部 DIY 内容，确认继续？" onConfirm={() => void reset()}>
              <Button danger loading={saving}>恢复默认</Button>
            </Popconfirm>
            <Button type="primary" loading={saving} onClick={() => void save()}>保存并生效</Button>
          </Space>
        </Space>

        <DecorationWorkbench
          page={activeConfig}
          pageLabel={CIRCLE_TABS.find((tab) => tab.key === activeKey)?.label ?? '页面'}
          pageHint="仅对当前圈子生效"
          selectedId={selectedId}
          onSelect={setSelectedId}
          onChangeSections={updateSections}
          onChangePage={updatePage}
          onAdd={addSection}
          coverHint="用于后台列表展示，可留空。"
          backgroundHint="圈子页面背景，建议使用浅色或与圈子封面一致的配色。"
          allowedTypes={CIRCLE_ALLOWED_TYPES}
          headerLeft={
            <div style={{ display: 'flex', gap: 4 }}>
              {CIRCLE_TABS.map((tab) => {
                const active = tab.key === activeKey
                return (
                  <button
                    key={tab.key}
                    type="button"
                    onClick={() => { setActiveKey(tab.key); setSelectedId(null) }}
                    style={{
                      height: 28,
                      padding: '0 12px',
                      borderRadius: 7,
                      fontSize: 12,
                      cursor: 'pointer',
                      border: `1px solid ${active ? '#2F67DF' : '#E6EAF2'}`,
                      background: active ? '#2F67DF' : '#fff',
                      color: active ? '#fff' : '#4A5670',
                      fontWeight: active ? 600 : 400,
                    }}
                  >
                    {tab.label}
                    {enabled[tab.key] ? ' · 已启用' : ''}
                  </button>
                )
              })}
            </div>
          }
        />
        {loading && <Typography.Text type="secondary">正在加载圈子装修…</Typography.Text>}
      </Space>
    </Drawer>
  )
}
