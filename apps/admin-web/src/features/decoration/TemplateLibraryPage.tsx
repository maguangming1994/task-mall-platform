import { CheckCircleOutlined, EditOutlined, EyeOutlined, ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Col, Form, Input, Modal, Row, Segmented, Select, Space, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  ApiError,
  applyDecorationTemplate,
  listDecorationCampuses,
  listDecorationTemplates,
  type DecorationPageKey,
  type DecorationScheme,
  type DecorationTemplate,
} from '../../api/admin'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'
import { DecorationPreview } from './DecorationPreview'
import { SchemeEditor } from './SchemeEditor'

type PageFilter = 'all' | DecorationPageKey

function errorMessage(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

export function TemplateLibraryPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  const [templates, setTemplates] = useState<DecorationTemplate[]>([])
  const [pageTypes, setPageTypes] = useState<Array<{ key: DecorationPageKey; label: string }>>([])
  const [filter, setFilter] = useState<PageFilter>('all')
  const [loading, setLoading] = useState(true)
  const [selected, setSelected] = useState<DecorationTemplate | null>(null)
  const [previewing, setPreviewing] = useState<DecorationTemplate | null>(null)
  const [editing, setEditing] = useState<DecorationTemplate | null>(null)
  const [applying, setApplying] = useState(false)
  const [created, setCreated] = useState<DecorationScheme | null>(null)
  const [campusOptions, setCampusOptions] = useState<Array<{ value: number; label: string }>>([])
  const [campusLoading, setCampusLoading] = useState(false)
  const campusSearchTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [form] = Form.useForm<{ name: string; campus_id?: number | null }>()
  const { runWrite, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '套用模板会创建一个新的页面方案，请输入当前管理员密码以继续。',
  )

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listDecorationTemplates()
      setTemplates(result.items)
      setPageTypes(result.page_types)
    } catch (error) {
      messageApi.error(errorMessage(error, '装修模板加载失败。'))
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const loadCampuses = useCallback(async (keyword = '') => {
    setCampusLoading(true)
    try {
      const result = await listDecorationCampuses({ keyword, limit: 30 })
      setCampusOptions((current) => {
        const merged = new Map(current.map((item) => [item.value, item]))
        result.items.forEach((item) => merged.set(item.id, { value: item.id, label: item.name }))
        return Array.from(merged.values())
      })
    } catch {
      // 学校列表失败不阻断套用模板，仍可选择全站。
    } finally {
      setCampusLoading(false)
    }
  }, [])

  const handleCampusSearch = useCallback((keyword: string) => {
    if (campusSearchTimer.current) window.clearTimeout(campusSearchTimer.current)
    campusSearchTimer.current = window.setTimeout(() => { void loadCampuses(keyword) }, 300)
  }, [loadCampuses])

  useEffect(() => () => {
    if (campusSearchTimer.current) window.clearTimeout(campusSearchTimer.current)
  }, [])

  const filtered = useMemo(
    () => (filter === 'all' ? templates : templates.filter((item) => item.page_key === filter)),
    [filter, templates],
  )

  const openApply = (template: DecorationTemplate) => {
    form.setFieldsValue({ name: template.name, campus_id: null })
    setSelected(template)
    void loadCampuses('')
  }

  const submitApply = async () => {
    if (!selected) return
    const values = await form.validateFields()
    setApplying(true)
    const result = await runWrite(() => applyDecorationTemplate(selected.id, {
      name: values.name.trim(),
      campus_id: values.campus_id ?? null,
    }))
    setApplying(false)
    if (!result) return
    setSelected(null)
    setCreated(result.scheme)
    messageApi.success('模板已套用为页面方案，可继续调整内容。')
  }

  if (editing) {
    const editingScheme: DecorationScheme = {
      id: editing.id,
      name: editing.name,
      page_key: editing.page_key,
      campus_id: null,
      campus_name: null,
      page: editing.page,
      created_at: '',
      updated_at: '',
      derived: false,
      mini_path: '',
    }

    return <>
      {contextHolder}
      <SchemeEditor
        scheme={editingScheme}
        pageLabel={editing.page_label}
        mode="template"
        templateId={editing.id}
        templateDescription={editing.description}
        templateTags={editing.tags}
        templateAccent={editing.accent}
        onTemplateSaved={() => { setEditing(null); void load() }}
        onBack={() => setEditing(null)}
      />
    </>
  }

  if (created) {
    return <>
      {contextHolder}
      <SchemeEditor
        scheme={created}
        pageLabel={pageTypes.find((item) => item.key === created.page_key)?.label ?? created.page_key}
        onBack={() => { setCreated(null); void load() }}
      />
    </>
  }

  return <>
    {contextHolder}
    {verificationContext}
    <Alert
      showIcon
      type="info"
      style={{ marginBottom: 12 }}
      message="模板库由平台统一维护，学校和代理可直接套用为独立页面方案。套用后会生成新方案，可继续修改，不影响其他学校。"
    />
    <Card
      bordered={false}
      title={<Space><Typography.Text strong>装修模板</Typography.Text><Tag>{templates.length} 套</Tag></Space>}
      extra={<Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>}
      loading={loading}
    >
      <Segmented
        style={{ marginBottom: 16 }}
        value={filter}
        onChange={(value) => setFilter(value as PageFilter)}
        options={[
          { label: '全部', value: 'all' },
          ...pageTypes.map((item) => ({ label: item.label, value: item.key })),
        ]}
      />
      <Row gutter={[16, 16]}>
        {filtered.map((template) => (
          <Col key={template.id} xs={24} md={12} xl={8}>
            <Card
              hoverable
              size="small"
              title={<Space size={6}><span style={{ width: 8, height: 8, borderRadius: 4, background: template.accent, display: 'inline-block' }} />{template.name}</Space>}
              extra={<Tag>{template.page_label}</Tag>}
              actions={[
                <Button key="preview" size="small" icon={<EyeOutlined />} onClick={() => setPreviewing(template)}>预览</Button>,
                <Button key="edit" size="small" icon={<EditOutlined />} onClick={() => setEditing(template)}>编辑</Button>,
                <Button key="apply" size="small" type="primary" icon={<CheckCircleOutlined />} onClick={() => openApply(template)}>使用</Button>,
              ]}
            >
              <div style={{ height: 260, overflow: 'hidden', borderRadius: 12, border: '1px solid #EEF1F5', background: '#F7F9FC', padding: 10 }}>
                <div style={{ width: 300, margin: '0 auto', background: '#fff', borderRadius: 10, overflow: 'hidden', boxShadow: '0 6px 20px rgba(20,35,60,.08)' }}>
                  <DecorationPreview page={template.page} />
                </div>
              </div>
              <Typography.Paragraph type="secondary" ellipsis={{ rows: 2 }} style={{ margin: '10px 0 0', minHeight: 40 }}>
                {template.description}
              </Typography.Paragraph>
              <Space size={[4, 4]} wrap>
                {template.tags.map((tag) => <Tag key={tag}>{tag}</Tag>)}
              </Space>
            </Card>
          </Col>
        ))}
      </Row>
    </Card>

    <Modal
      title={previewing ? `模板预览：${previewing.name}` : '模板预览'}
      open={previewing !== null}
      footer={null}
      width={420}
      onCancel={() => setPreviewing(null)}
    >
      {previewing ? (
        <div style={{ height: '70vh', overflow: 'auto', background: '#F7F9FC', borderRadius: 12, padding: 12 }}>
          <div style={{ width: 340, margin: '0 auto', background: '#fff', borderRadius: 16, overflow: 'hidden', boxShadow: '0 8px 24px rgba(20,35,60,.1)' }}>
            <DecorationPreview page={previewing.page} />
          </div>
        </div>
      ) : null}
    </Modal>

    <Modal
      title={selected ? `使用模板：${selected.name}` : '使用模板'}
      open={selected !== null}
      confirmLoading={applying}
      onOk={() => void submitApply()}
      onCancel={() => setSelected(null)}
      destroyOnHidden
    >
      <Form form={form} layout="vertical">
        <Form.Item name="name" label="方案名称" rules={[{ required: true, message: '请填写方案名称。' }, { max: 40, message: '不能超过 40 个字符。' }]}>
          <Input maxLength={40} placeholder="如：2026 春季校园首页" />
        </Form.Item>
        <Form.Item
          name="campus_id"
          label="所属区域"
          extra="留空为全站方案；选择学校后只对该校生效，其他学校继续使用全站装修。"
        >
          <Select
            allowClear
            showSearch
            filterOption={false}
            loading={campusLoading}
            placeholder="全站（不限学校）"
            options={campusOptions}
            onSearch={handleCampusSearch}
            notFoundContent={campusLoading ? '加载中…' : '输入学校名称或编码搜索'}
          />
        </Form.Item>
      </Form>
    </Modal>
  </>
}
