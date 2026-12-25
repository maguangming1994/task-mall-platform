import { BellOutlined, DashboardOutlined, DeleteOutlined, EditOutlined, FileTextOutlined, LayoutOutlined, PlusOutlined, TeamOutlined } from '@ant-design/icons'
import { Button, Card, Col, Descriptions, Drawer, Form, Input, InputNumber, Modal, Popconfirm, Row, Select, Space, Statistic, Switch, Table, Tag, Tooltip, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { listCommunityPosts, listDecorationCampuses, type ManagedCommunityPost } from '../../api/admin'
import {
  createCircle,
  deleteCircle,
  getCircleWorkbench,
  highlightCirclePost,
  listCircleAnnouncementReads,
  listCircleMembers,
  listCircles,
  removeCircleMember,
  muteCircleMemberAsAdmin,
  remindCircleAnnouncement,
  updateCircle,
  updateCircleMemberRole,
  type CircleAnnouncementReadsResult,
  type CircleInput,
  type CircleMemberRole,
  type CircleMemberRow,
  type CircleMemberStats,
  type CircleRow,
  type CircleWorkbenchResult,
} from '../../api/campusServices'
import { CircleCheckinDrawer } from './CircleCheckinDrawer'
import { CircleDecorationDrawer } from './CircleDecorationDrawer'

interface CampusOption { id: number; name: string }

interface FormValues {
  campus_id?: number | null
  access_mode: 'campus' | 'code' | 'review'
  join_code?: string
  code_expires_at?: string
  code_max_uses?: number | null
  name: string
  description?: string
  announcement?: string
  cover_url?: string
  category: string
  is_published: boolean
  sort_order?: number
}

interface MemberFilters {
  keyword?: string
  role?: CircleMemberRole
  status?: 'active' | 'quit'
  joined_via?: 'browse' | 'code' | 'invite'
  muted?: '0' | '1'
  sort?: 'role' | 'joined_desc' | 'joined_asc' | 'active_desc'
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

function roleLabel(role: CircleMemberRole) {
  if (role === 'owner') return '已设为圈主。'
  if (role === 'admin') return '已设为圈管理员。'
  return '已设为普通成员。'
}

function roleTag(role: CircleMemberRole) {
  if (role === 'owner') return <Tag color="gold">圈主</Tag>
  if (role === 'admin') return <Tag color="blue">管理员</Tag>
  return <Tag>成员</Tag>
}

function sourceLabel(value?: string | null) {
  if (value === 'code') return '口令'
  if (value === 'invite') return '邀请'
  return '浏览'
}

/** 成员发言状态：禁言中展示到期时间，到期自动恢复 */
function muteTag(row: CircleMemberRow) {
  if (!row.muted_until) return <Tag>正常</Tag>
  return (
    <Tooltip title={row.mute_reason ? `禁言原因：${row.mute_reason}` : '圈主或管理员禁言中，到期自动解除'}>
      <Tag color="volcano">禁言至 {validityLabel(row.muted_until)}</Tag>
    </Tooltip>
  )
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
  const [memberFilters, setMemberFilters] = useState<MemberFilters>({})
  const [memberDraft, setMemberDraft] = useState<MemberFilters>({})
  const [memberPage, setMemberPage] = useState(1)
  const [memberPageSize] = useState(20)
  const [memberTotal, setMemberTotal] = useState(0)
  const [memberStats, setMemberStats] = useState<CircleMemberStats | null>(null)
  const [memberRefreshKey, setMemberRefreshKey] = useState(0)
  const [muteTarget, setMuteTarget] = useState<CircleMemberRow | null>(null)
  const [announcementCircle, setAnnouncementCircle] = useState<CircleRow | null>(null)
  const [announcementReads, setAnnouncementReads] = useState<CircleAnnouncementReadsResult | null>(null)
  const [announcementLoading, setAnnouncementLoading] = useState(false)
  const [announcementPage, setAnnouncementPage] = useState(1)
  const [reminding, setReminding] = useState(false)
  const [muteHours, setMuteHours] = useState(24)
  const [muteReason, setMuteReason] = useState('')
  const [muting, setMuting] = useState(false)
  const [postsOpen, setPostsOpen] = useState(false)
  const [posts, setPosts] = useState<ManagedCommunityPost[]>([])
  const [postsLoading, setPostsLoading] = useState(false)
  const [postsTitle, setPostsTitle] = useState('')
  const [postsCircleId, setPostsCircleId] = useState('')
  const [checkinCircle, setCheckinCircle] = useState<CircleRow | null>(null)
  const [workbenchOpen, setWorkbenchOpen] = useState(false)
  const [workbench, setWorkbench] = useState<CircleWorkbenchResult | null>(null)
  const [workbenchLoading, setWorkbenchLoading] = useState(false)
  const [decorOpen, setDecorOpen] = useState(false)
  const [decorCircle, setDecorCircle] = useState<CircleRow | null>(null)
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

  // 后台用户列表：筛选、排序、分页统一走服务端，避免大圈子一次性拉全量
  useEffect(() => {
    if (!membersOpen || !membersCircleId) return
    let cancelled = false
    setMembersLoading(true)
    void listCircleMembers(membersCircleId, {
      ...memberFilters,
      page: memberPage,
      page_size: memberPageSize,
    }).then((result) => {
      if (cancelled) return
      setMembers(result.items)
      setMemberTotal(result.pagination.total)
      setMemberStats(result.stats)
    }).catch((error) => {
      if (!cancelled) messageApi.error(error instanceof Error ? error.message : '成员加载失败。')
    }).finally(() => {
      if (!cancelled) setMembersLoading(false)
    })
    return () => { cancelled = true }
  }, [membersOpen, membersCircleId, memberFilters, memberPage, memberPageSize, memberRefreshKey, messageApi])

  // 公告未读明细：打开弹层后按页拉取未读成员
  useEffect(() => {
    if (!announcementCircle) return
    let cancelled = false
    setAnnouncementLoading(true)
    void listCircleAnnouncementReads(announcementCircle.id, { page: announcementPage, page_size: 10 })
      .then((result) => { if (!cancelled) setAnnouncementReads(result) })
      .catch((error) => { if (!cancelled) messageApi.error(error instanceof Error ? error.message : '公告未读明细加载失败。') })
      .finally(() => { if (!cancelled) setAnnouncementLoading(false) })
    return () => { cancelled = true }
  }, [announcementCircle, announcementPage, messageApi])

  const openAnnouncementReads = (row: CircleRow) => {
    setAnnouncementCircle(row)
    setAnnouncementReads(null)
    setAnnouncementPage(1)
  }

  const remindUnread = async () => {
    if (!announcementCircle) return
    setReminding(true)
    try {
      const result = await remindCircleAnnouncement(announcementCircle.id)
      messageApi.success(result.notified_count > 0 ? `已提醒 ${result.notified_count} 位未读成员` : '没有需要提醒的未读成员')
      const refreshed = await listCircleAnnouncementReads(announcementCircle.id, { page: 1, page_size: 10 })
      setAnnouncementPage(1)
      setAnnouncementReads(refreshed)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '提醒失败。')
    } finally {
      setReminding(false)
    }
  }

  const openCreate = () => {
    setEditing(null)
    form.setFieldsValue({ campus_id: null, access_mode: 'campus', join_code: '', code_expires_at: '', code_max_uses: null, name: '', description: '', announcement: '', cover_url: '', category: 'general', is_published: true, sort_order: 0 })
    setModalOpen(true)
  }

  const openEdit = (row: CircleRow) => {
    setEditing(row)
    form.setFieldsValue({
      campus_id: row.campus_id,
      access_mode: row.access_mode ?? 'campus',
      join_code: row.join_code ?? '',
      code_expires_at: row.code_expires_at ?? '',
      code_max_uses: row.code_max_uses ?? null,
      name: row.name,
      description: row.description ?? '',
      announcement: row.announcement ?? '',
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
      access_mode: values.access_mode ?? 'campus',
      join_code: values.join_code?.trim() ? values.join_code.trim().toUpperCase() : null,
      code_expires_at: values.code_expires_at?.trim() ? values.code_expires_at.trim() : null,
      code_max_uses: values.code_max_uses ?? null,
      description: values.description?.trim() ? values.description.trim() : null,
      announcement: values.announcement?.trim() ? values.announcement.trim() : null,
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

  const openMembers = (row: CircleRow) => {
    setMembersTitle(`${row.name} · 用户列表`)
    setMembersCircleId(row.id)
    setMemberFilters({})
    setMemberDraft({})
    setMemberPage(1)
    setMemberTotal(0)
    setMemberStats(null)
    setMembersOpen(true)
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

  const openWorkbench = async (row: CircleRow) => {
    setWorkbenchOpen(true)
    setWorkbenchLoading(true)
    try {
      setWorkbench(await getCircleWorkbench(row.id))
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '圈子工作台加载失败。')
      setWorkbenchOpen(false)
    } finally {
      setWorkbenchLoading(false)
    }
  }

  const changeMemberRole = async (row: CircleMemberRow, role: CircleMemberRole) => {
    if (!membersCircleId || !row.user_id) return
    setMembersLoading(true)
    try {
      await updateCircleMemberRole(membersCircleId, row.user_id, role)
      messageApi.success(roleLabel(role))
      setMemberRefreshKey((key) => key + 1)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '角色更新失败。')
    } finally {
      setMembersLoading(false)
    }
  }

  const kickMember = async (row: CircleMemberRow) => {
    if (!membersCircleId || !row.user_id) return
    setMembersLoading(true)
    try {
      await removeCircleMember(membersCircleId, row.user_id)
      messageApi.success('已移出圈子。')
      setMemberRefreshKey((key) => key + 1)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '移出失败。')
    } finally {
      setMembersLoading(false)
    }
  }

  const openMute = (row: CircleMemberRow) => {
    setMuteTarget(row)
    setMuteHours(24)
    setMuteReason('')
  }

  const submitMute = async () => {
    if (!membersCircleId || !muteTarget?.user_id) return
    setMuting(true)
    try {
      await muteCircleMemberAsAdmin(membersCircleId, muteTarget.user_id, {
        hours: muteHours,
        reason: muteReason.trim() || null,
      })
      messageApi.success('已禁言该成员。')
      setMuteTarget(null)
      setMemberRefreshKey((key) => key + 1)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '禁言失败。')
    } finally {
      setMuting(false)
    }
  }

  const unmuteMember = async (row: CircleMemberRow) => {
    if (!membersCircleId || !row.user_id) return
    setMembersLoading(true)
    try {
      await muteCircleMemberAsAdmin(membersCircleId, row.user_id, { unmute: true })
      messageApi.success('已解除禁言。')
      setMemberRefreshKey((key) => key + 1)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '解除禁言失败。')
    } finally {
      setMembersLoading(false)
    }
  }

  const changeWorkbenchRole = async (row: CircleMemberRow, role: CircleMemberRole) => {
    if (!workbench || !row.user_id) return
    setWorkbenchLoading(true)
    try {
      await updateCircleMemberRole(workbench.circle.id, row.user_id, role)
      setWorkbench(await getCircleWorkbench(workbench.circle.id))
      messageApi.success(roleLabel(role))
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '角色更新失败。')
    } finally {
      setWorkbenchLoading(false)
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

        <div style={{display:'grid',gridTemplateColumns:'repeat(auto-fit,minmax(135px,1fr))',gap:14,marginBottom:18}}>
          {[['当前圈子',items.length],['成员人次',items.reduce((total,row)=>total+Number(row.member_count||0),0)],['需审核入圈',items.filter(row=>row.access_mode==='review').length],['口令入圈',items.filter(row=>row.access_mode==='code').length]].map(([label,value])=>
            <div key={label} style={{background:'#f3faf6',borderRadius:12,padding:16}}>{label}<strong style={{display:'block',fontSize:24,color:'#087748'}}>{value}</strong></div>)}
        </div>
        <Table
          rowKey="id"
          loading={loading}
          dataSource={items}
          scroll={{ x: 1500 }}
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
              title: '校区', dataIndex: 'campus_id', width: 150,
              render: (value: number | null, row) => (row.access_mode === 'code' ? '口令圈（不限校区）' : (value === null ? '全校通用' : campuses.find((campus) => campus.id === value)?.name ?? `#${value}`)),
            },
            {
              title: '入圈口令', width: 180,
              render: (_: unknown, row) => (
                row.join_code ? (
                  <Space direction="vertical" size={0}>
                    <Typography.Text code>{row.join_code}</Typography.Text>
                    <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                      {row.code_usable ? `可用 · 已用 ${row.code_used_count}${row.code_max_uses ? `/${row.code_max_uses}` : ''}` : '已失效'}
                      {row.code_expires_at ? ` · ${validityLabel(row.code_expires_at)}` : ''}
                    </Typography.Text>
                  </Space>
                ) : <Typography.Text type="secondary">未开启</Typography.Text>
              ),
            },
            {
              title: '状态', dataIndex: 'is_published', width: 100,
              render: (value: boolean) => <Tag color={value ? 'green' : 'default'}>{value ? '展示中' : '已隐藏'}</Tag>,
            },
            { title: '排序', dataIndex: 'sort_order', width: 80 },
            {
              title: '操作', width: 595, fixed: 'right',
              render: (_: unknown, row) => (
                <Space>
                  <Button size="small" icon={<DashboardOutlined />} onClick={() => void openWorkbench(row)}>工作台</Button>
                  <Button size="small" onClick={() => setCheckinCircle(row)}>学习打卡</Button>
                  <Button size="small" icon={<TeamOutlined />} onClick={() => void openMembers(row)}>成员</Button>
                  <Button size="small" icon={<BellOutlined />} disabled={!row.announcement} onClick={() => openAnnouncementReads(row)}>公告</Button>
                  <Button size="small" icon={<LayoutOutlined />} onClick={() => { setDecorCircle(row); setDecorOpen(true) }}>装修</Button>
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
          <Form.Item name="announcement" label="圈公告" tooltip="展示在圈子首页顶部，留空则不显示">
            <Input.TextArea rows={2} maxLength={500} showCount placeholder="例如：本周六晚 8 点线上自习室，口令不变" />
          </Form.Item>
          <Row gutter={12}>
            <Col span={8}>
              <Form.Item name="access_mode" label="准入方式" tooltip="口令圈不按校区限制，凭口令入圈">
                <Select
                  options={[
                    { value: 'campus', label: '按校区展示' }, { value: 'review', label: '圈主审核（须已有圈主）', disabled: !editing },
                    { value: 'code', label: '口令入圈' },
                  ]}
                />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item name="join_code" label="入圈口令" tooltip="一圈一口令，全局唯一；口令圈必填">
                <Input maxLength={32} placeholder="例如 XIAOYUAN2026" />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item name="code_max_uses" label="口令使用上限" tooltip="留空表示不限次数">
                <InputNumber min={1} max={1000000} style={{ width: '100%' }} placeholder="不限" />
              </Form.Item>
            </Col>
          </Row>
          <Form.Item name="code_expires_at" label="口令有效期至" tooltip="留空表示长期有效，格式 2026-12-31 23:59:59">
            <Input placeholder="2026-12-31 23:59:59" />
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

      <Drawer open={membersOpen} title={membersTitle} width={900} onClose={() => setMembersOpen(false)}>
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          {memberStats && (
            <Space wrap size={[8, 8]}>
              <Tag color="green">在圈 {memberStats.active}</Tag>
              <Tag>已退出 {memberStats.quit}</Tag>
              <Tag color="gold">圈主 {memberStats.owners}</Tag>
              <Tag color="blue">管理员 {memberStats.admins}</Tag>
              <Tag>普通成员 {memberStats.members}</Tag>
              <Tag color="purple">口令入圈 {memberStats.via_code}</Tag>
              <Tag>浏览加入 {memberStats.via_browse}</Tag>
              {typeof memberStats.muted === 'number' && memberStats.muted > 0 && (
                <Tag color="volcano">禁言中 {memberStats.muted}</Tag>
              )}
            </Space>
          )}

          <Space wrap>
            <Input
              allowClear
              placeholder="搜索昵称"
              style={{ width: 180 }}
              value={memberDraft.keyword}
              onChange={(event) => setMemberDraft({ ...memberDraft, keyword: event.target.value })}
              onPressEnter={() => { setMemberPage(1); setMemberFilters({ ...memberDraft }) }}
            />
            <Select
              allowClear
              placeholder="角色"
              style={{ width: 110 }}
              value={memberDraft.role}
              onChange={(value?: CircleMemberRole) => setMemberDraft({ ...memberDraft, role: value })}
              options={[
                { value: 'owner', label: '圈主' },
                { value: 'admin', label: '管理员' },
                { value: 'member', label: '成员' },
              ]}
            />
            <Select
              allowClear
              placeholder="状态"
              style={{ width: 110 }}
              value={memberDraft.status}
              onChange={(value?: 'active' | 'quit') => setMemberDraft({ ...memberDraft, status: value })}
              options={[
                { value: 'active', label: '在圈' },
                { value: 'quit', label: '已退出' },
              ]}
            />
            <Select
              allowClear
              placeholder="来源"
              style={{ width: 110 }}
              value={memberDraft.joined_via}
              onChange={(value?: 'browse' | 'code' | 'invite') => setMemberDraft({ ...memberDraft, joined_via: value })}
              options={[
                { value: 'code', label: '口令入圈' },
                { value: 'browse', label: '浏览加入' },
                { value: 'invite', label: '后台邀请' },
              ]}
            />
            <Select
              allowClear
              placeholder="发言状态"
              style={{ width: 120 }}
              value={memberDraft.muted}
              onChange={(value?: '0' | '1') => setMemberDraft({ ...memberDraft, muted: value })}
              options={[
                { value: '1', label: '禁言中' },
                { value: '0', label: '未禁言' },
              ]}
            />
            <Select
              style={{ width: 130 }}
              value={memberDraft.sort ?? 'role'}
              onChange={(value: MemberFilters['sort']) => setMemberDraft({ ...memberDraft, sort: value })}
              options={[
                { value: 'role', label: '按角色' },
                { value: 'active_desc', label: '最近活跃' },
                { value: 'joined_desc', label: '最新加入' },
                { value: 'joined_asc', label: '最早加入' },
              ]}
            />
            <Button type="primary" onClick={() => { setMemberPage(1); setMemberFilters({ ...memberDraft }) }}>查询</Button>
            <Button onClick={() => { setMemberDraft({}); setMemberFilters({}); setMemberPage(1) }}>重置</Button>
          </Space>

          <Table
            rowKey={(row) => row.user_id ?? `${row.nickname}-${row.joined_at}`}
            loading={membersLoading}
            dataSource={members}
            scroll={{ x: 1120 }}
            pagination={{
              current: memberPage,
              pageSize: memberPageSize,
              total: memberTotal,
              showSizeChanger: false,
              onChange: (page) => setMemberPage(page),
            }}
            columns={[
              { title: '成员', dataIndex: 'nickname', render: (value: string | null) => value || '同学' },
              { title: '角色', dataIndex: 'role', width: 100, render: (value: CircleMemberRole) => roleTag(value) },
              { title: '来源', dataIndex: 'joined_via', width: 90, render: (value?: string) => sourceLabel(value) },
              {
                title: '状态', dataIndex: 'status', width: 90,
                render: (value: string) => <Tag color={value === 'active' ? 'green' : 'default'}>{value === 'active' ? '在圈' : '已退出'}</Tag>,
              },
              { title: '发言', dataIndex: 'muted_until', width: 150, render: (_: unknown, row: CircleMemberRow) => muteTag(row) },
              { title: '加入时间', dataIndex: 'joined_at', width: 150, render: (value?: string | null) => value || '—' },
              { title: '最近活跃', dataIndex: 'last_active_at', width: 150, render: (value?: string | null) => value || '—' },
              {
                title: '操作', width: 300,
                render: (_: unknown, row: CircleMemberRow) => (
                  row.status === 'active' && row.user_id ? (
                    <Space>
                      <Select
                        size="small"
                        style={{ width: 110 }}
                        value={row.role}
                        onChange={(role: CircleMemberRole) => void changeMemberRole(row, role)}
                        options={[
                          { value: 'owner', label: '圈主' },
                          { value: 'admin', label: '管理员' },
                          { value: 'member', label: '成员' },
                        ]}
                      />
                      {row.role !== 'owner' && (
                        row.muted_until ? (
                          <Popconfirm title="解除后该成员可立即发言，确认解禁？" onConfirm={() => void unmuteMember(row)}>
                            <Button size="small">解禁</Button>
                          </Popconfirm>
                        ) : (
                          <Button size="small" onClick={() => openMute(row)}>禁言</Button>
                        )
                      )}
                      {row.role !== 'owner' && (
                        <Popconfirm title="移出后该用户需重新入圈，确认移出？" onConfirm={() => void kickMember(row)}>
                          <Button size="small" danger>移出</Button>
                        </Popconfirm>
                      )}
                    </Space>
                  ) : '—'
                ),
              },
            ]}
          />
        </Space>
      </Drawer>

      <Modal
        open={Boolean(announcementCircle)}
        title={`${announcementCircle?.name ?? ''} · 公告未读明细`}
        footer={null}
        width={760}
        onCancel={() => setAnnouncementCircle(null)}
        destroyOnClose
      >
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Typography.Paragraph type="secondary" style={{ marginBottom: 0 }} ellipsis={{ rows: 3 }}>
            {announcementReads?.announcement || '当前圈子暂无公告'}
          </Typography.Paragraph>
          <Space wrap>
            <Tag color="blue">在圈成员 {announcementReads?.total ?? 0}</Tag>
            <Tag color="green">已读 {announcementReads?.read_count ?? 0}</Tag>
            <Tag color={(announcementReads?.unread_count ?? 0) > 0 ? 'red' : 'default'}>未读 {announcementReads?.unread_count ?? 0}</Tag>
            <Button
              size="small"
              type="primary"
              icon={<BellOutlined />}
              loading={reminding}
              disabled={!announcementReads?.unread_count}
              onClick={() => void remindUnread()}
            >
              一键提醒未读成员
            </Button>
          </Space>
          <Table
            rowKey={(row) => row.user_id ?? row.nickname}
            size="small"
            loading={announcementLoading}
            dataSource={announcementReads?.items ?? []}
            pagination={{
              current: announcementPage,
              pageSize: 10,
              total: announcementReads?.pagination.total ?? 0,
              showSizeChanger: false,
              onChange: (page) => setAnnouncementPage(page),
            }}
            locale={{ emptyText: announcementReads?.has_announcement ? '所有成员都已读完公告' : '当前圈子暂无公告' }}
            columns={[
              { title: '成员', dataIndex: 'nickname', render: (value: string) => value || '同学' },
              { title: '用户 ID', dataIndex: 'user_id', width: 190, render: (value: string | null) => value ?? '—' },
              {
                title: '最近活跃', dataIndex: 'last_active_at', width: 160,
                render: (value: string | null) => (value ? value.slice(0, 16).replace('T', ' ') : '—'),
              },
            ]}
          />
        </Space>
      </Modal>

      <Modal
        open={Boolean(muteTarget)}
        title={`禁言 ${muteTarget?.nickname || '成员'}`}
        okText="确认禁言"
        cancelText="取消"
        confirmLoading={muting}
        onOk={() => void submitMute()}
        onCancel={() => setMuteTarget(null)}
        destroyOnClose
      >
        <Space direction="vertical" size={14} style={{ width: '100%' }}>
          <div>
            <Typography.Text>禁言时长</Typography.Text>
            <Select
              style={{ width: '100%', marginTop: 6 }}
              value={muteHours}
              onChange={(value: number) => setMuteHours(value)}
              options={[
                { value: 24, label: '1 天' },
                { value: 168, label: '7 天' },
                { value: 720, label: '30 天' },
              ]}
            />
          </div>
          <div>
            <Typography.Text>禁言原因（圈主台与审计记录可见）</Typography.Text>
            <Input
              style={{ marginTop: 6 }}
              value={muteReason}
              maxLength={120}
              placeholder="如：刷屏、广告、违规内容"
              onChange={(event) => setMuteReason(event.target.value)}
            />
          </div>
        </Space>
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

      <Modal
        open={workbenchOpen}
        title={workbench ? `${workbench.circle.name} · 圈子工作台` : '圈子工作台'}
        footer={null}
        onCancel={() => setWorkbenchOpen(false)}
        width={860}
        loading={workbenchLoading && !workbench}
      >
        {workbench && (
          <Space direction="vertical" size="middle" style={{ width: '100%' }}>
            <Row gutter={12}>
              <Col span={6}><Statistic title="在圈成员" value={workbench.stats.active_members} /></Col>
              <Col span={6}><Statistic title="近 7 天新增" value={workbench.stats.new_members_7d} /></Col>
              <Col span={6}><Statistic title="口令入圈" value={workbench.stats.code_entry_members} /></Col>
              <Col span={6}><Statistic title="圈内任务" value={workbench.stats.task_count} /></Col>
            </Row>
            <Descriptions size="small" column={2} bordered>
              <Descriptions.Item label="准入方式">{workbench.circle.access_mode === 'code' ? '口令入圈' : workbench.circle.access_mode === 'review' ? '圈主审核' : '按校区展示'}</Descriptions.Item>
              <Descriptions.Item label="入圈口令">{workbench.circle.join_code || '未设置'}</Descriptions.Item>
              <Descriptions.Item label="口令有效期">{workbench.circle.code_expires_at ? validityLabel(workbench.circle.code_expires_at) : '长期'}</Descriptions.Item>
              <Descriptions.Item label="已用 / 上限">
                {workbench.circle.code_used_count}{workbench.circle.code_max_uses ? ` / ${workbench.circle.code_max_uses}` : ' / 不限'}
              </Descriptions.Item>
              <Descriptions.Item label="圈内动态">{workbench.stats.post_count} 条</Descriptions.Item>
              <Descriptions.Item label="已退出成员">{workbench.stats.quit_members} 人</Descriptions.Item>
            </Descriptions>
            <Button onClick={() => { setWorkbenchOpen(false); openMembers(workbench.circle) }}>打开用户列表</Button>
            <Table
              rowKey={(row) => `${row.user_id}-${row.joined_at}`}
              size="small"
              loading={workbenchLoading}
              dataSource={workbench.members}
              pagination={{ pageSize: 10, showSizeChanger: false }}
              columns={[
                { title: '成员', dataIndex: 'nickname', render: (value: string | null) => value || '同学' },
                { title: '角色', dataIndex: 'role', width: 110, render: (value: CircleMemberRole) => roleTag(value) },
                { title: '来源', dataIndex: 'joined_via', width: 80, render: (value?: string) => sourceLabel(value) },
                { title: '发言', dataIndex: 'muted_until', width: 150, render: (_: unknown, row: CircleMemberRow) => muteTag(row) },
                { title: '加入时间', dataIndex: 'joined_at', width: 160 },
                { title: '最近活跃', dataIndex: 'last_active_at', width: 160, render: (value?: string | null) => value || '—' },
                {
                  title: '调整角色', width: 150,
                  render: (_: unknown, row: CircleMemberRow) => (
                    row.status === 'active' && row.user_id ? (
                      <Select
                        size="small"
                        style={{ width: 120 }}
                        value={row.role}
                        onChange={(role: CircleMemberRole) => void changeWorkbenchRole(row, role)}
                        options={[
                          { value: 'owner', label: '圈主' },
                          { value: 'admin', label: '管理员' },
                          { value: 'member', label: '成员' },
                        ]}
                      />
                    ) : '—'
                  ),
                },
              ]}
            />
          </Space>
        )}
      </Modal>

      {checkinCircle && <CircleCheckinDrawer key={checkinCircle.id} circle={checkinCircle} onClose={() => setCheckinCircle(null)} />}
      <CircleDecorationDrawer open={decorOpen} circle={decorCircle} onClose={() => setDecorOpen(false)} />
    </Card>
  )
}