import { DeleteOutlined, EditOutlined, FileTextOutlined, PlusOutlined, TeamOutlined } from '@ant-design/icons'
import { Button, Card, Col, Form, Input, InputNumber, Modal, Popconfirm, Row, Select, Space, Switch, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { listCommunityPosts, listDecorationCampuses, type ManagedCommunityPost } from '../../api/admin'
import {
  createCircle,
  deleteCircle,
  highlightCirclePost,
  listCircleMembers,
  listCircles,
  updateCircle,
  updateCircleMemberRole,
  type CircleInput,
  type CircleMemberRow,
  type CircleRow,
} from '../../api/campusServices'

interface CampusOption { id: number; name: string }

interface FormValues {
  campus_id?: number | null
  name: string
  description?: string
  cover_url?: string
  category: string
  is_published: boolean
  sort_order?: number
}

const categoryOptions = [
  { value: 'general', label: '综合' },
  { value: 'study', label: '学习' },
  { value: 'sports', label: '运动' },
  { value: 'music', label: '音乐' },
  { value: 'tech', label: '科技' },
  { value: 'life', label: '生活' },
]

function categoryLabel(value: string) {
  return categoryOptions.find((item) => item.value === value)?.label ?? value
}

/** 把置顶/精华接口返回值合并进列表行，保持有效期与排序同步。 */
function highlightFields(result: { is_pinned: boolean; is_featured: boolean; circle_pinned_until: string | null; circle_featured_until: string | null; circle_pin_order: number }) {
  return {
    is_pinned: result.is_pinned,
    is_featured: result.is_featured,
    circle_pinned_until: result.circle_pinned_until,
    circle_featured_until: result.circle_featured_until,
    circle_pin_order: result.circle_pin_order,
  }
}

function validityLabel(value?: string | null) {
  return value ? value.slice(0, 16).replace('T', ' ') : '长期'
}

export function CircleManagementPage() {
  const [items, setItems] = useState<CircleRow[]>([])
  const [campuses, setCampuses] = useState<CampusOption[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [campusId, setCampusId] = useState<number | undefined>()
  const [editing, setEditing] = useState<CircleRow | null>(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [membersOpen, setMembersOpen] = useState(false)
  const [members, setMembers] = useState<CircleMemberRow[]>([])
  const [membersLoading, setMembersLoading] = useState(false)
  const [membersTitle, setMembersTitle] = useState('')
  const [membersCircleId, setMembersCircleId] = useState('')
  const [postsOpen, setPostsOpen] = useState(false)
  const [posts, setPosts] = useState<ManagedCommunityPost[]>([])
  const [postsLoading, setPostsLoading] = useState(false)
  const [postsTitle, setPostsTitle] = useState('')
  const [postsCircleId, setPostsCircleId] = useState('')
  const [form] = Form.useForm<FormValues>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCircles({ keyword: keyword.trim() || undefined, campus_id: campusId })
      setItems(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '圈子列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, campusId, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listDecorationCampuses({ limit: 200 }).then((result) => setCampuses(result.items)).catch(() => setCampuses([]))
  }, [])

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ campus_id: null, name: '', description: '', cover_url: '', category: 'general', is_published: true, sort_order: 0 })
    setModalOpen(true)
  }

  const openEdit = (row: CircleRow) => {
    setEditing(row)
    form.setFieldsValue({
      campus_id: row.campus_id,
      name: row.name,
      description: row.description ?? '',
      cover_url: row.cover_url ?? '',
      category: row.category,
      is_published: row.is_published,
      sort_order: row.sort_order,
    })
    setModalOpen(true)
  }

  const submit = async () => {
    const values = await form.validateFields()
    const payload: CircleInput = {
      ...values,
      campus_id: values.campus_id ?? null,
      description: values.description?.trim() ? values.description.trim() : null,
      cover_url: values.cover_url?.trim() ? values.cover_url.trim() : null,
    }
    setSaving(true)
    try {
      if (editing) {
        await updateCircle(editing.id, payload)
        messageApi.success('圈子已更新')
      } else {
        await createCircle(payload)
        messageApi.success('圈子已创建')
      }
      setModalOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const remove = async (row: CircleRow) => {
    try {
      await deleteCircle(row.id)
      messageApi.success('圈子已删除')
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '删除失败。')
    }
  }

  const openMembers = async (row: CircleRow) => {
    setMembersTitle(`${row.name} · 成员`)
    setMembersCircleId(row.id)
    setMembersOpen(true)
    setMembersLoading(true)
    try {
      const result = await listCircleMembers(row.id)
      setMembers(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '成员加载失败。')
    } finally {
      setMembersLoading(false)
    }
  }

  const openPosts = async (row: CircleRow) => {
    setPostsTitle(`${row.name} · 动态`)
    setPostsCircleId(row.id)
    setPostsOpen(true)
    setPostsLoading(true)
    try {
      const result = await listCommunityPosts({ circle_id: row.id, page_size: 50 })
      setPosts(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '动态加载失败。')
    } finally {
      setPostsLoading(false)
    }
  }

  const changeMemberRole = async (row: CircleMemberRow, role: 'owner' | 'member') => {
    if (!membersCircleId || !row.user_id) return
    setMembersLoading(true)
    try {
      await updateCircleMemberRole(membersCircleId, row.user_id, role)
      const result = await listCircleMembers(membersCircleId)
      setMembers(result.items)
      messageApi.success(role === 'owner' ? '已设为圈主。' : '已取消圈主。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '角色更新失败。')
    } finally {
      setMembersLoading(false)
    }
  }

  const toggleHighlight = async (row: ManagedCommunityPost, field: 'pinned' | 'featured') => {
    if (!postsCircleId) return
    try {
      const result = await highlightCirclePost(
        postsCircleId,
        row.id,
        field === 'pinned' ? { pinned: !row.is_pinned } : { featured: !row.is_featured },
      )
      setPosts((current) => current.map((item) => (
        item.id === row.id ? { ...item, ...highlightFields(result) } : item
      )))
      messageApi.success(field === 'pinned' ? (result.is_pinned ? '已置顶。' : '已取消置顶。') : (result.is_featured ? '已设为精华。' : '已取消精华。'))
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '动态标记更新失败。')
    }
  }

  const changePinOrder = async (row: ManagedCommunityPost, value: number | null) => {
    if (!postsCircleId || value === null) return
    try {
      const result = await highlightCirclePost(postsCircleId, row.id, { pin_order: value })
      setPosts((current) => current.map((item) => (
        item.id === row.id ? { ...item, ...highlightFields(result) } : item
      )))
      messageApi.success('置顶排序已更新。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '置顶排序更新失败。')
    }
  }

  return (
    <Card>
      {contextHolder}
      <Space direction="vertical" size="large" style={{ width: '100%' }}>
        <Space wrap>
          <Typography.Title level={4} style={{ margin: 0 }}>校园圈子管理</Typography.Title>
          <Input.Search allowClear placeholder="搜索圈子名称" style={{ width: 220 }} value={keyword} onChange={(e) => setKeyword(e.target.value)} onSearch={() => void load()} />
          <Select
            allowClear
            showSearch
            optionFilterProp="label"
            placeholder="全部校区"
            style={{ width: 200 }}
            value={campusId}
            onChange={(value) => setCampusId(value)}
            options={campuses.map((campus) => ({ value: campus.id, label: campus.name }))}
          />
          <Button icon={<PlusOutlined />} type="primary" onClick={openCreate}>新增圈子</Button>
        </Space>

        <Table
          rowKey="id"
          loading={loading}
          dataSource={items}
          pagination={{ pageSize: 20, showSizeChanger: false }}
          columns={[
            {
              title: '圈子', width: 280,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text strong>{row.name}</Typography.Text>
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.description || '暂无简介'}</Typography.Text>
                </Space>
              ),
            },
            {
              title: '分类', dataIndex: 'category', width: 100,
              render: (value: string) => <Tag>{categoryLabel(value)}</Tag>,
            },
            {
              title: '成员数', dataIndex: 'member_count', width: 100,
              render: (value: number) => `${value} 人`,
            },
            {
              title: '动态数', dataIndex: 'post_count', width: 100,
              render: (value?: number) => `${value ?? 0} 条`,
            },
            {
              title: '校区', dataIndex: 'campus_id', width: 160,
              render: (value: number | null) => (value === null ? '全校通用' : campuses.find((campus) => campus.id === value)?.name ?? `#${value}`),
            },
            {
              title: '状态', dataIndex: 'is_published', width: 100,
              render: (value: boolean) => <Tag color={value ? 'green' : 'default'}>{value ? '展示中' : '已隐藏'}</Tag>,
            },
            { title: '排序', dataIndex: 'sort_order', width: 80 },
            {
              title: '操作', width: 310, fixed: 'right',
              render: (_: unknown, row) => (
                <Space>
                  <Button size="small" icon={<TeamOutlined />} onClick={() => void openMembers(row)}>成员</Button>
                  <Button size="small" icon={<FileTextOutlined />} onClick={() => void openPosts(row)}>动态</Button>
                  <Button size="small" icon={<EditOutlined />} onClick={() => openEdit(row)}>编辑</Button>
                  <Popconfirm title="删除后圈子与成员关系将一并清除，确认删除？" onConfirm={() => void remove(row)}>
                    <Button size="small" danger icon={<DeleteOutlined />} />
                  </Popconfirm>
                </Space>
              ),
            },
          ]}
        />
      </Space>

      <Modal
        open={modalOpen}
        title={editing ? '编辑圈子' : '新增圈子'}
        onCancel={() => setModalOpen(false)}
        onOk={() => void submit()}
        confirmLoading={saving}
        destroyOnClose
        width={560}
      >
        <Form form={form} layout="vertical">
          <Form.Item name="name" label="圈子名称" rules={[{ required: true, message: '请输入圈子名称' }]}>
            <Input maxLength={60} placeholder="例如：考研自习圈" />
          </Form.Item>
          <Form.Item name="description" label="简介">
            <Input.TextArea rows={3} maxLength={1000} placeholder="介绍圈子主题与加入须知" />
          </Form.Item>
          <Row gutter={12}>
            <Col span={10}>
              <Form.Item name="campus_id" label="所属校区">
                <Select allowClear placeholder="留空为全校通用" style={{ width: '100%' }} options={campuses.map((campus) => ({ value: campus.id, label: campus.name }))} />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item name="category" label="分类">
                <Select options={categoryOptions} style={{ width: '100%' }} />
              </Form.Item>
            </Col>
            <Col span={6}>
              <Form.Item name="sort_order" label="排序">
                <InputNumber min={0} max={9999} style={{ width: '100%' }} />
              </Form.Item>
            </Col>
          </Row>
          <Form.Item name="cover_url" label="封面图地址">
            <Input placeholder="https://..." maxLength={255} />
          </Form.Item>
          <Form.Item name="is_published" label="展示中" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>

      <Modal open={membersOpen} title={membersTitle} footer={null} onCancel={() => setMembersOpen(false)} width={640}>
        <Table
          rowKey={(row) => `${row.user_id}-${row.joined_at}`}
          loading={membersLoading}
          dataSource={members}
          pagination={{ pageSize: 10, showSizeChanger: false }}
          columns={[
            { title: '成员', dataIndex: 'nickname', render: (value: string | null) => value || '同学' },
            {
              title: '角色', dataIndex: 'role', width: 110,
              render: (value: string) => <Tag color={value === 'owner' ? 'gold' : 'default'}>{value === 'owner' ? '圈主' : '成员'}</Tag>,
            },
            {
              title: '状态', dataIndex: 'status', width: 100,
              render: (value: string) => (value === 'active' ? '在圈' : '已退出'),
            },
            { title: '加入时间', dataIndex: 'joined_at', width: 170 },
            {
              title: '操作', width: 120,
              render: (_: unknown, row: CircleMemberRow) => (
                row.status === 'active' && row.user_id ? (
                  <Button size="small" onClick={() => void changeMemberRole(row, row.role === 'owner' ? 'member' : 'owner')}>
                    {row.role === 'owner' ? '取消圈主' : '设为圈主'}
                  </Button>
                ) : '—'
              ),
            },
          ]}
        />
      </Modal>

      <Modal open={postsOpen} title={postsTitle} footer={null} onCancel={() => setPostsOpen(false)} width={860}>
        <Table
          rowKey="id"
          loading={postsLoading}
          dataSource={posts}
          pagination={{ pageSize: 10, showSizeChanger: false }}
          locale={{ emptyText: '该圈子还没有动态' }}
          scroll={{ x: 1180 }}
          columns={[
            {
              title: '动态', width: 320,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text strong>{row.title}</Typography.Text>
                  <Typography.Text type="secondary" style={{ fontSize: 12 }} ellipsis>{row.content}</Typography.Text>
                </Space>
              ),
            },
            { title: '作者', width: 120, render: (_: unknown, row) => row.author.nickname },
            {
              title: '置顶', width: 76,
              render: (_: unknown, row) => (
                <Switch size="small" checked={!!row.is_pinned} onChange={() => void toggleHighlight(row, 'pinned')} />
              ),
            },
            {
              title: '置顶排序', width: 110,
              render: (_: unknown, row) => (
                <InputNumber
                  size="small"
                  min={0}
                  max={9999}
                  style={{ width: 86 }}
                  disabled={!row.is_pinned}
                  value={row.circle_pin_order ?? 0}
                  onChange={(value) => void changePinOrder(row, value)}
                />
              ),
            },
            {
              title: '精华', width: 76,
              render: (_: unknown, row) => (
                <Switch size="small" checked={!!row.is_featured} onChange={() => void toggleHighlight(row, 'featured')} />
              ),
            },
            {
              title: '有效期', width: 190,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  {row.is_pinned && <Typography.Text style={{ fontSize: 12 }}>置顶至 {validityLabel(row.circle_pinned_until)}</Typography.Text>}
                  {row.is_featured && <Typography.Text style={{ fontSize: 12 }}>精华至 {validityLabel(row.circle_featured_until)}</Typography.Text>}
                  {!row.is_pinned && !row.is_featured && <Typography.Text type="secondary" style={{ fontSize: 12 }}>—</Typography.Text>}
                </Space>
              ),
            },
            {
              title: '状态', width: 110,
              render: (_: unknown, row) => (
                <Tag color={row.audit_status === 'published' ? 'green' : row.audit_status === 'pending_review' ? 'gold' : 'default'}>
                  {row.audit_status === 'published' ? '已发布' : row.audit_status === 'pending_review' ? '待审核' : row.audit_status === 'rejected' ? '已驳回' : row.audit_status === 'hidden' ? '已隐藏' : '已删除'}
                </Tag>
              ),
            },
            { title: '发布时间', width: 170, render: (_: unknown, row) => row.published_at ?? row.created_at },
          ]}
        />
      </Modal>
    </Card>
  )
}