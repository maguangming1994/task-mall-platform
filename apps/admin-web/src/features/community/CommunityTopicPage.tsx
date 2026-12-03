import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Form, Input, InputNumber, Modal, Select, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  createCommunityTopic,
  deleteCommunityTopic,
  listCommunityTopics,
  listDecorationCampuses,
  updateCommunityTopic,
  type CommunityTopic,
  type CommunityTopicInput,
  type CommunityTopicStatus,
} from '../../api/admin'
import { MediaGalleryInput, type GalleryImageValue } from '../../components/MediaGalleryInput'

interface TopicFormValues {
  title: string
  cover_url?: string
  avatars?: string[]
  tag_text?: string
  subtitle?: string
  category_code?: string
  participant_base?: number
  status: CommunityTopicStatus
  sort_order?: number
  campus_id?: number | null
  starts_at?: string
  ends_at?: string
}

const statusMeta: Record<CommunityTopicStatus, { label: string; color: string }> = {
  draft: { label: '草稿', color: 'default' },
  active: { label: '启用中', color: 'success' },
  ended: { label: '已结束', color: 'warning' },
}

const categoryOptions = [
  { value: '', label: '不限定分类' },
  { value: 'experience', label: '经验分享' },
  { value: 'guide', label: '实用攻略' },
  { value: 'question', label: '互助问答' },
  { value: 'showcase', label: '成果展示' },
]

function compactError(error: unknown, fallback: string) {
  return error instanceof Error ? error.message : fallback
}

function imageValue(url?: string | null): GalleryImageValue[] {
  return url ? [{ url, alt: '话题背景图', sort_order: 0 }] : []
}

function TopicCoverInput({ value = '', onChange }: { value?: string; onChange?: (value: string) => void }) {
  return <MediaGalleryInput
    value={imageValue(value)}
    onChange={(items) => onChange?.(items[0]?.url ?? '')}
    max={1}
    primaryLabel="话题背景图"
    helperText="建议使用横版校园照片；留空时前台显示深色底。"
  />
}

function TopicAvatarsInput({ value = [], onChange }: { value?: string[]; onChange?: (value: string[]) => void }) {
  return <MediaGalleryInput
    value={value.map((url, index) => ({ url, alt: `头像 ${index + 1}`, sort_order: index }))}
    onChange={(items) => onChange?.(items.map((item) => item.url))}
    max={3}
    primaryLabel="头像 1"
    itemLabel="头像"
    helperText="最多 3 张；话题有真实参与者时，前台优先显示参与者头像。"
  />
}

export function CommunityTopicPage() {
  const [items, setItems] = useState<CommunityTopic[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [status, setStatus] = useState<string>('')
  const [campuses, setCampuses] = useState<Array<{ id: number; name: string }>>([])
  const [editing, setEditing] = useState<CommunityTopic | null>(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<TopicFormValues>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCommunityTopics({ keyword: keyword.trim() || undefined, status: status || undefined })
      setItems(result.items)
    } catch (error) {
      messageApi.error(compactError(error, '话题列表加载失败，请稍后重试。'))
    } finally {
      setLoading(false)
    }
  }, [keyword, status, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listDecorationCampuses({ limit: 200 }).then((result) => setCampuses(result.items)).catch(() => setCampuses([]))
  }, [])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ title: '', cover_url: '', avatars: [], tag_text: '今日话题', subtitle: '', category_code: '', participant_base: 0, status: 'active', sort_order: 0, campus_id: null, starts_at: '', ends_at: '' })
    setModalOpen(true)
  }

  const openEdit = (topic: CommunityTopic) => {
    setEditing(topic)
    form.setFieldsValue({
      title: topic.title,
      cover_url: topic.cover_url ?? '',
      avatars: topic.avatars ?? [],
      tag_text: topic.tag_text,
      subtitle: topic.subtitle ?? '',
      category_code: topic.category_code ?? '',
      participant_base: topic.participant_base,
      status: topic.status,
      sort_order: topic.sort_order,
      campus_id: topic.campus_id,
      starts_at: topic.starts_at ? topic.starts_at.slice(0, 16).replace('T', ' ') : '',
      ends_at: topic.ends_at ? topic.ends_at.slice(0, 16).replace('T', ' ') : '',
    })
    setModalOpen(true)
  }

  const submit = async () => {
    const values = await form.validateFields()
    const payload: CommunityTopicInput = {
      title: values.title.trim(),
      cover_url: values.cover_url || null,
      avatars: (values.avatars ?? []).filter((url) => url.trim() !== ''),
      tag_text: values.tag_text?.trim() || null,
      subtitle: values.subtitle?.trim() || null,
      category_code: values.category_code || null,
      participant_base: values.participant_base ?? 0,
      status: values.status,
      sort_order: values.sort_order ?? 0,
      campus_id: values.campus_id ?? null,
    }
    const startsAt = values.starts_at?.trim()
    const endsAt = values.ends_at?.trim()
    if (startsAt && endsAt) {
      const startTime = Date.parse(startsAt.replace(' ', 'T'))
      const endTime = Date.parse(endsAt.replace(' ', 'T'))
      if (Number.isFinite(startTime) && Number.isFinite(endTime) && endTime < startTime) {
        messageApi.warning('结束时间不能早于开始时间。')
        return
      }
    }
    if (startsAt) payload.starts_at = startsAt
    if (endsAt) payload.ends_at = endsAt

    setSaving(true)
    try {
      if (editing) {
        await updateCommunityTopic(editing.id, payload)
        messageApi.success('话题已更新。')
      } else {
        await createCommunityTopic(payload)
        messageApi.success('话题已创建。')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(compactError(error, '话题保存失败，请稍后重试。'))
    } finally {
      setSaving(false)
    }
  }

  const remove = (topic: CommunityTopic) => {
    Modal.confirm({
      title: '删除话题',
      content: `确认删除「${topic.title}」？已关联的帖子不会删除，只会解除话题关联。`,
      okButtonProps: { danger: true },
      onOk: async () => {
        try {
          await deleteCommunityTopic(topic.id)
          messageApi.success('话题已删除。')
          await load()
        } catch (error) {
          messageApi.error(compactError(error, '删除失败，请稍后重试。'))
        }
      },
    })
  }

  return <>
    {contextHolder}
    <Space direction="vertical" size="middle" style={{ width: '100%' }}>
      <Alert
        showIcon
        type="info"
        message="今日话题用于首页装修的「今日话题」区块"
        description="状态为「启用中」且当前时间在起止范围内的话题会被前台读取；同一时间有多条时，校区专属话题优先，其次按排序值倒序。"
      />
      <Card
        title="话题列表"
        extra={<Button type="primary" icon={<PlusOutlined />} onClick={openCreate}>新建话题</Button>}
      >
        <Space wrap style={{ marginBottom: 12 }}>
          <Input.Search
            allowClear
            placeholder="搜索话题标题"
            style={{ width: 240 }}
            value={keyword}
            onChange={(event) => setKeyword(event.target.value)}
            onSearch={() => void load()}
          />
          <Select
            style={{ width: 140 }}
            value={status}
            options={[{ value: '', label: '全部状态' }, { value: 'draft', label: '草稿' }, { value: 'active', label: '启用中' }, { value: 'ended', label: '已结束' }]}
            onChange={(value) => setStatus(value)}
          />
          <Button onClick={() => void load()}>刷新</Button>
        </Space>
        <Table<CommunityTopic>
          rowKey="id"
          loading={loading}
          dataSource={items}
          pagination={false}
          columns={[
            { title: '话题', dataIndex: 'title', render: (value: string, record) => <div>
              <Typography.Text strong>{value}</Typography.Text>
              <div><Typography.Text type="secondary">{record.tag_text}{record.subtitle ? ` · ${record.subtitle}` : ''}</Typography.Text></div>
            </div> },
            { title: '校区', dataIndex: 'campus_name', width: 140, render: (value: string | null) => value || <Tag>全站</Tag> },
            { title: '状态', dataIndex: 'status', width: 100, render: (value: CommunityTopicStatus) => <Tag color={statusMeta[value]?.color}>{statusMeta[value]?.label ?? value}</Tag> },
            { title: '参与人数', dataIndex: 'participant_count', width: 110, render: (value: number) => value.toLocaleString() },
            { title: '排序', dataIndex: 'sort_order', width: 80 },
            { title: '起止时间', width: 200, render: (_, record) => <Typography.Text type="secondary" style={{ fontSize: 12 }}>
              {record.starts_at ? record.starts_at.slice(0, 16).replace('T', ' ') : '立即'}{' ~ '}{record.ends_at ? record.ends_at.slice(0, 16).replace('T', ' ') : '长期'}
            </Typography.Text> },
            { title: '操作', width: 150, render: (_, record) => <Space>
              <Button size="small" icon={<EditOutlined />} onClick={() => openEdit(record)}>编辑</Button>
              <Button size="small" danger icon={<DeleteOutlined />} onClick={() => remove(record)}>删除</Button>
            </Space> },
          ]}
        />
      </Card>
    </Space>

    <Modal
      title={editing ? '编辑话题' : '新建话题'}
      open={modalOpen}
      width={640}
      confirmLoading={saving}
      onOk={() => void submit()}
      onCancel={() => setModalOpen(false)}
      destroyOnClose
    >
      <Form form={form} layout="vertical">
        <Form.Item name="title" label="话题标题" rules={[{ required: true, message: '请填写话题标题' }]}>
          <Input.TextArea rows={2} maxLength={120} showCount placeholder="如：期末周的图书馆，你常坐哪一层？" />
        </Form.Item>
        <Form.Item name="cover_url" label="话题背景图">
          <TopicCoverInput />
        </Form.Item>
        <Form.Item name="avatars" label="参与者头像（最多 3 张）">
          <TopicAvatarsInput />
        </Form.Item>
        <Space style={{ width: '100%' }} size="middle">
          <Form.Item name="tag_text" label="左上角标签" style={{ minWidth: 180 }}>
            <Input maxLength={16} placeholder="今日话题" />
          </Form.Item>
          <Form.Item name="subtitle" label="参与者说明" style={{ minWidth: 260 }}>
            <Input maxLength={120} placeholder="如：校园日常 · 逛学校" />
          </Form.Item>
        </Space>
        <Space style={{ width: '100%' }} size="middle">
          <Form.Item name="status" label="状态" rules={[{ required: true }]} style={{ minWidth: 140 }}>
            <Select options={[{ value: 'draft', label: '草稿' }, { value: 'active', label: '启用中' }, { value: 'ended', label: '已结束' }]} />
          </Form.Item>
          <Form.Item name="campus_id" label="生效校区" style={{ minWidth: 220 }}>
            <Select allowClear placeholder="全站生效" options={campuses.map((campus) => ({ value: campus.id, label: campus.name }))} showSearch optionFilterProp="label" />
          </Form.Item>
          <Form.Item name="sort_order" label="排序（越大越优先）" style={{ minWidth: 160 }}>
            <InputNumber min={0} max={9999} style={{ width: '100%' }} />
          </Form.Item>
        </Space>
        <Space style={{ width: '100%' }} size="middle">
          <Form.Item name="category_code" label="关联分类" style={{ minWidth: 180 }}>
            <Select options={categoryOptions} />
          </Form.Item>
          <Form.Item name="participant_base" label="基础参与人数" style={{ minWidth: 160 }}>
            <InputNumber min={0} max={100000000} style={{ width: '100%' }} />
          </Form.Item>
        </Space>
        <Space style={{ width: '100%' }} size="middle">
          <Form.Item name="starts_at" label="开始时间" style={{ minWidth: 220 }}>
            <Input placeholder="2026-12-02 09:00（留空立即生效）" />
          </Form.Item>
          <Form.Item name="ends_at" label="结束时间" style={{ minWidth: 220 }}>
            <Input placeholder="2026-12-09 23:59（留空长期生效）" />
          </Form.Item>
        </Space>
      </Form>
    </Modal>
  </>
}