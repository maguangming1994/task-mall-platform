import { ArrowLeftOutlined, CheckCircleOutlined, SaveOutlined } from '@ant-design/icons'
import { Alert, Button, Input, Space, Tag, Typography, message } from 'antd'
import { useState } from 'react'
import {
  setDecorationSchemeChannel,
  updateDecorationScheme,
  updateDecorationTemplate,
  type DecorationPageConfig,
  type DecorationScheme,
  type DecorationSection,
  type DecorationTemplate,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'
import { DecorationWorkbench } from './DecorationWorkbench'
import { createDecorationSection } from './sectionRegistry'

interface Props {
  scheme: DecorationScheme
  pageLabel: string
  onBack: () => void
  /** template 模式用于编辑装修模板库，不提供“设为生效”。 */
  mode?: 'scheme' | 'template'
  templateId?: string
  templateDescription?: string
  templateTags?: string[]
  templateAccent?: string
  onTemplateSaved?: (template: DecorationTemplate) => void
}

export function SchemeEditor({
  scheme,
  pageLabel,
  onBack,
  mode = 'scheme',
  templateId,
  templateDescription = '',
  templateTags = [],
  templateAccent = '',
  onTemplateSaved,
}: Props) {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [name, setName] = useState(scheme.name)
  const [reason, setReason] = useState('')
  const [page, setPage] = useState<DecorationPageConfig>(scheme.page)
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [activating, setActivating] = useState(false)
  const { runWrite, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '该操作会保存或启用页面方案，请输入当前管理员密码以继续。',
  )

  const updatePage = (patch: Partial<DecorationPageConfig>) => setPage((current) => ({ ...current, ...patch }))
  const updateSections = (sections: DecorationSection[]) => updatePage({ sections })

  const addSection = (type: string) => {
    const section = createDecorationSection(type)
    updateSections([...page.sections, section])
    setSelectedId(section.id)
  }

  /** 一键把「今日话题」首页模板放进当前方案：今日话题横幅 + 分类宫格 + 校园热榜。 */
  const applyTopicTemplate = () => {
    const existing = new Set(page.sections.map((section) => section.type))
    const additions = ['today_topic', 'category_grid', 'hot_list']
      .filter((type) => !existing.has(type))
      .map((type) => createDecorationSection(type))
    if (!additions.length) {
      messageApi.info('当前方案已包含今日话题模板区块。')
      return
    }
    updateSections([...additions, ...page.sections])
    setSelectedId(additions[0]?.id ?? null)
    messageApi.success('已套用今日话题模板，保存方案后生效。')
  }

  const save = async (): Promise<boolean> => {
    if (name.trim() === '') {
      messageApi.warning('请填写页面名称。')
      return false
    }
    setSaving(true)
    if (mode === 'template' && templateId) {
      const result = await runWrite(() => updateDecorationTemplate(templateId, {
        name: name.trim(),
        description: templateDescription,
        tags: templateTags,
        accent: templateAccent,
        page,
        reason: reason.trim() || undefined,
      }))
      setSaving(false)
      if (!result) return false
      messageApi.success('模板已保存，之后套用该模板的学校将使用最新内容。')
      onTemplateSaved?.(result.template)
      return true
    }
    const result = await runWrite(() => updateDecorationScheme(scheme.id, {
      name: name.trim(),
      page,
      reason: reason.trim() || undefined,
    }))
    setSaving(false)
    if (!result) return false
    messageApi.success('方案已保存。')
    return true
  }

  const activate = async () => {
    if (!await save()) return
    setActivating(true)
    const result = await runWrite(() => setDecorationSchemeChannel(scheme.id, 'h5', true))
    setActivating(false)
    if (!result) return
    messageApi.success(scheme.campus_id === null
      ? '已设为公众号生效，全站页面已更新。'
      : `已设为公众号生效，仅「${scheme.campus_name ?? '该校'}」页面已更新。`)
  }

  return <>
    {contextHolder}
    {verificationContext}
    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
      <Space wrap>
        <Button icon={<ArrowLeftOutlined />} onClick={onBack}>{mode === 'template' ? '返回模板库' : '返回列表'}</Button>
        <Tag color="blue">{pageLabel}</Tag>
        {mode === 'scheme'
          ? (scheme.campus_name ? <Tag color="green">{scheme.campus_name}</Tag> : <Tag>全站</Tag>)
          : <Tag color="purple">模板</Tag>}
        <Input value={name} onChange={(event) => setName(event.target.value)} maxLength={40} style={{ width: 240 }} placeholder="页面方案名称" />
      </Space>
      <Space wrap>
        {pageLabel === '首页' ? <Button onClick={applyTopicTemplate}>套用今日话题模板</Button> : null}
        <Input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={200} placeholder="修改说明（可留空）" style={{ width: 200 }} />
        <Button icon={<SaveOutlined />} loading={saving} onClick={() => void save()}>{mode === 'template' ? '保存模板' : '保存方案'}</Button>
        {mode === 'scheme'
          ? <Button type="primary" icon={<CheckCircleOutlined />} loading={activating} onClick={() => void activate()}>设为公众号生效</Button>
          : null}
      </Space>
    </div>

    <Alert
      showIcon
      type={mode === 'template' ? 'info' : (scheme.derived ? 'warning' : 'info')}
      style={{ marginBottom: 12 }}
      message={mode === 'template'
        ? '正在编辑平台模板：保存后只更新模板库，之后套用该模板的学校会使用最新内容；已经套用生成的页面方案不会被自动修改。'
        : (scheme.derived
          ? '该方案由当前线上配置自动派生；保存后会成为独立方案，修改不会影响线上页面，直到点击「设为公众号生效」。'
          : (scheme.campus_id === null
            ? '保存只更新方案，不会影响线上页面；点击「设为公众号生效」后才会替换全站该页面的装修。'
            : `保存只更新方案，不会影响线上页面；点击「设为公众号生效」后只替换「${scheme.campus_name ?? '该校'}」该页面的装修，其他学校继续使用全站配置。`))}
    />

    <DecorationWorkbench
      page={page}
      pageLabel={pageLabel}
      selectedId={selectedId}
      onSelect={setSelectedId}
      onChangeSections={updateSections}
      onChangePage={updatePage}
      onAdd={addSection}
      coverHint="用于方案列表展示，可留空。"
      backgroundHint="设置后作为页面背景；背景色会铺在背景图下方。"
      headerLeft={<Typography.Text strong style={{ fontSize: 12 }}>{name || '未命名方案'}</Typography.Text>}
    />
  </>
}
