import {
  CheckOutlined,
  CloseOutlined,
  PlusOutlined,
  StopOutlined,
} from '@ant-design/icons'
import { Alert, Button, Card, Form, Input, Modal, Select, Space, Table, Tabs, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useRef, useState } from 'react'
import {
  ApiError,
  closeCommunityActivity,
  createCommunityPostAsAdmin,
  listCommunityActivities,
  listCommunityAppeals,
  listCommunityPosts,
  listCommunityReports,
  listPendingCommunityComments,
  moderateCommunityContent,
  removeCommunityActivityParticipant,
  reviewCommunityActivity,
  reviewCommunityAppeal,
  reviewCommunityComment,
  reviewCommunityPost,
  searchCommunityPostAuthors,
  type CommunityPostAuthorOption,
  type CommunityPostCategory,
  type ManagedCommunityActivity,
  type ManagedCommunityActivityParticipant,
  type ManagedCommunityComment,
  type ManagedCommunityPost,
  type ManagedContentAppeal,
  type ManagedContentReport,
} from '../../api/admin'
import { listCircles, type CircleRow } from '../../api/campusServices'

type ActivityReviewDecision = 'approve' | 'reject'

interface ActivityReviewForm {
  note: string
  reason_code?: string
}

interface ActivityCloseForm {
  reason: string
}

interface ParticipantRemoveForm {
  reason: string
}

interface AdminPostForm {
  author_id: string
  title: string
  category_code: CommunityPostCategory
  content: string
  location_name?: string
  admin_note?: string
}

const postCategoryOptions: Array<{ value: CommunityPostCategory; label: string }> = [
  { value: 'experience', label: '经验分享' },
  { value: 'guide', label: '实用攻略' },
  { value: 'question', label: '互助问答' },
  { value: 'showcase', label: '成果展示' },
]

const activityStatusMeta: Record<string, { label: string; color: string }> = {
  pending_review: { label: '待审核', color: 'gold' },
  approved: { label: '已通过', color: 'success' },
  rejected: { label: '已驳回', color: 'error' },
  closed: { label: '已关闭', color: 'default' },
}

const contentStatusMeta: Record<string, { label: string; color: string }> = {
  pending_review: { label: '待审核', color: 'gold' },
  published: { label: '已发布', color: 'success' },
  approved: { label: '已通过', color: 'success' },
  rejected: { label: '已驳回', color: 'error' },
  hidden: { label: '已隐藏', color: 'default' },
  resolved: { label: '已处理', color: 'success' },
  pending: { label: '待处理', color: 'gold' },
}

function formatDate(value?: string | null) {
  return value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'
}

function statusTag(value: string) {
  const meta = activityStatusMeta[value] ?? contentStatusMeta[value] ?? { label: value || '未知状态', color: 'default' }
  return <Tag color={meta.color}>{meta.label}</Tag>
}

function compactError(error: unknown, fallback: string) {
  return error instanceof ApiError || error instanceof Error ? error.message : fallback
}

export function CommunityManagementPage() {
  const [posts, setPosts] = useState<ManagedCommunityPost[]>([])
  const [postsCircleFilter, setPostsCircleFilter] = useState<string | undefined>()
  const [circleOptions, setCircleOptions] = useState<CircleRow[]>([])
  const [comments, setComments] = useState<ManagedCommunityComment[]>([])
  const [reports, setReports] = useState<ManagedContentReport[]>([])
  const [appeals, setAppeals] = useState<ManagedContentAppeal[]>([])
  const [activities, setActivities] = useState<ManagedCommunityActivity[]>([])
  const [loading, setLoading] = useState(false)
  const [busy, setBusy] = useState('')
  const [activityReview, setActivityReview] = useState<{ activity: ManagedCommunityActivity; decision: ActivityReviewDecision } | null>(null)
  // 关闭动画期间 activityReview 已置空，保留最近一次决策，避免“通过”弹窗闪成驳回样式。
  const [activityReviewDecision, setActivityReviewDecision] = useState<ActivityReviewDecision>('approve')
  const [activityClosing, setActivityClosing] = useState<ManagedCommunityActivity | null>(null)
  const [activityParticipants, setActivityParticipants] = useState<ManagedCommunityActivity | null>(null)
  const [participantRemoving, setParticipantRemoving] = useState<{ activity: ManagedCommunityActivity; participant: ManagedCommunityActivityParticipant } | null>(null)
  const [adminPostOpen, setAdminPostOpen] = useState(false)
  const [adminPostSaving, setAdminPostSaving] = useState(false)
  const [authorOptions, setAuthorOptions] = useState<CommunityPostAuthorOption[]>([])
  const [authorLoading, setAuthorLoading] = useState(false)
  const authorSearchTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [reviewForm] = Form.useForm<ActivityReviewForm>()
  const [closeForm] = Form.useForm<ActivityCloseForm>()
  const [participantForm] = Form.useForm<ParticipantRemoveForm>()
  const [adminPostForm] = Form.useForm<AdminPostForm>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    const [postsResult, commentsResult, reportsResult, appealsResult, activitiesResult] = await Promise.allSettled([
      listCommunityPosts({ audit_status: 'pending_review', page_size: 50, circle_id: postsCircleFilter }),
      listPendingCommunityComments(),
      listCommunityReports(),
      listCommunityAppeals(),
      listCommunityActivities(),
    ])
    const failures = [postsResult, commentsResult, reportsResult, appealsResult, activitiesResult].filter((result) => result.status === 'rejected')
    if (postsResult.status === 'fulfilled') setPosts(postsResult.value.items)
    if (commentsResult.status === 'fulfilled') setComments(commentsResult.value.items)
    if (reportsResult.status === 'fulfilled') setReports(reportsResult.value.items)
    if (appealsResult.status === 'fulfilled') setAppeals(appealsResult.value.items)
    if (activitiesResult.status === 'fulfilled') setActivities(activitiesResult.value.items)
    if (failures.length) messageApi.error('部分社区运营数据加载失败，请刷新后重试。')
    setLoading(false)
  }, [messageApi, postsCircleFilter])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listCircles().then((result) => setCircleOptions(result.items)).catch(() => setCircleOptions([]))
  }, [])

  const act = async (key: string, action: () => Promise<unknown>, success: string) => {
    setBusy(key)
    try {
      await action()
      messageApi.success(success)
      await load()
      return true
    } catch (error) {
      messageApi.error(compactError(error, '操作失败，请稍后重试。'))
      return false
    } finally {
      setBusy('')
    }
  }

  const openContentAudit = (type: 'post' | 'comment') => {
    window.location.hash = type === 'post' ? '#/content-audit/posts' : '#/content-audit/comments'
  }

  const contentReviewActions = (id: string, type: 'post' | 'comment') => <Space wrap>
    <Button size="small" type="primary" icon={<CheckOutlined />} loading={busy === `${type}-${id}`} onClick={() => void act(`${type}-${id}`, () => type === 'post' ? reviewCommunityPost(id, 'approve', '内容符合校园社区规则，准予发布。') : reviewCommunityComment(id, 'approve', '评论符合校园社区规则，准予发布。'), '内容已审核通过。')}>一键通过</Button>
    <Button size="small" onClick={() => openContentAudit(type)}>去审核</Button>
  </Space>

  const authorSearch = (keyword: string) => {
    if (authorSearchTimer.current) clearTimeout(authorSearchTimer.current)
    authorSearchTimer.current = setTimeout(async () => {
      setAuthorLoading(true)
      try {
        const result = await searchCommunityPostAuthors(keyword.trim())
        setAuthorOptions(result.items)
      } catch {
        setAuthorOptions([])
      } finally {
        setAuthorLoading(false)
      }
    }, 350)
  }

  const openAdminPost = () => {
    setAdminPostOpen(true)
    void searchCommunityPostAuthors('').then((result) => setAuthorOptions(result.items)).catch(() => setAuthorOptions([]))
  }

  const submitAdminPost = async (values: AdminPostForm) => {
    setAdminPostSaving(true)
    try {
      const post = await createCommunityPostAsAdmin({
        authorId: values.author_id,
        title: values.title.trim(),
        content: values.content.trim(),
        categoryCode: values.category_code,
        locationName: values.location_name?.trim(),
        adminNote: values.admin_note?.trim(),
      })
      messageApi.success(`帖子已发布，帖子 ID：${post.id}`)
      setAdminPostOpen(false)
      await load()
    } catch (error) {
      messageApi.error(compactError(error, '后台发帖失败，请稍后重试。'))
    } finally {
      setAdminPostSaving(false)
    }
  }

  const submitActivityReview = async (values: ActivityReviewForm) => {
    if (!activityReview) return
    const { activity, decision } = activityReview
    const success = await act(`activity-${activity.id}`, () => reviewCommunityActivity(activity.id, decision, values.note.trim(), values.reason_code?.trim()), decision === 'approve' ? '组团活动已通过审核。' : '组团活动已驳回。')
    if (success) {
      setActivityReview(null)
      reviewForm.resetFields()
    }
  }

  const submitActivityClose = async (values: ActivityCloseForm) => {
    if (!activityClosing) return
    const success = await act(`activity-${activityClosing.id}`, () => closeCommunityActivity(activityClosing.id, values.reason.trim()), '组团活动已关闭，已记录运营原因。')
    if (success) {
      setActivityClosing(null)
      closeForm.resetFields()
    }
  }

  const submitParticipantRemove = async (values: ParticipantRemoveForm) => {
    if (!participantRemoving?.participant.participant_id) return
    const { activity, participant } = participantRemoving
    const success = await act(`participant-${participant.participant_id}`, () => removeCommunityActivityParticipant(activity.id, participant.participant_id as number, values.reason.trim()), '参与人已移出活动，并已收到原因通知。')
    if (success) {
      setParticipantRemoving(null)
      setActivityParticipants(null)
      participantForm.resetFields()
    }
  }

  return <>
    {contextHolder}
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">CAMPUS COMMUNITY</Typography.Text>
        <Typography.Title level={2}>校园社区运营</Typography.Title>
        <Typography.Paragraph type="secondary">待审内容可一键通过或跳转「内容审核」处理；举报申诉闭环治理，并管理校园组团。</Typography.Paragraph>
      </div>
      <Space wrap><Tag color="magenta">校园项目</Tag><Tag color="gold">内容治理</Tag></Space>
    </div>

    <Card bordered={false}>
      <Tabs items={[
        {
          key: 'posts',
          label: `待审帖子 (${posts.length})`,
          children: <>
            <Space wrap style={{ marginBottom: 12 }}>
              <Button type="primary" icon={<PlusOutlined />} onClick={openAdminPost}>新增帖子</Button>
              <Select
                allowClear
                showSearch
                optionFilterProp="label"
                placeholder="按圈子筛选"
                style={{ width: 200 }}
                value={postsCircleFilter}
                onChange={(value) => setPostsCircleFilter(value)}
                options={circleOptions.map((circle) => ({ value: circle.id, label: circle.name }))}
              />
              <Typography.Text type="secondary">此处只做待审内容的快速处理：可一键通过；驳回、删除与详情统一到「内容审核」处理。</Typography.Text>
            </Space>
            <Table rowKey="id" loading={loading} dataSource={posts} pagination={false} scroll={{ x: 1200 }} locale={{ emptyText: '当前没有待审核的帖子' }} columns={[
              { title: '帖子 ID', width: 200, dataIndex: 'id', render: (value: string) => <Typography.Text copyable={{ text: value }}>{value}</Typography.Text> },
              { title: '学校', width: 140, render: (_: unknown, row: ManagedCommunityPost) => row.campus_name ?? '—' },
              { title: '圈子', width: 180, render: (_: unknown, row: ManagedCommunityPost) => row.circles?.length ? row.circles.map((item) => item.name).join('、') : (row.circle?.name ?? '—') },
              { title: '作者', width: 140, render: (_: unknown, row: ManagedCommunityPost) => row.author.nickname },
              { title: '标题', width: 190, dataIndex: 'title' },
              { title: '正文', dataIndex: 'content', ellipsis: true },
              { title: '互动', width: 110, render: (_: unknown, row: ManagedCommunityPost) => `${row.comment_count} 条评论` },
              { title: '版本', width: 90, render: (_: unknown, row: ManagedCommunityPost) => `v${row.current_version_no}` },
              { title: '创建时间', width: 180, dataIndex: 'created_at', render: formatDate },
              { title: '操作', width: 180, fixed: 'right', render: (_: unknown, row: ManagedCommunityPost) => contentReviewActions(row.id, 'post') },
            ]} />
          </>,
        },
        {
          key: 'comments',
          label: `待审评论 (${comments.length})`,
          children: <>
            <Space wrap style={{ marginBottom: 12 }}>
              <Typography.Text type="secondary">此处只做待审评论的快速处理：可一键通过；驳回、删除与详情统一到「内容审核」处理。</Typography.Text>
            </Space>
            <Table rowKey="id" loading={loading} dataSource={comments} pagination={false} scroll={{ x: 900 }} locale={{ emptyText: '当前没有待审核的评论' }} columns={[
              { title: '学校', width: 140, render: (_: unknown, row: ManagedCommunityComment) => row.campus_name ?? '—' },
              { title: '作者', width: 150, render: (_: unknown, row: ManagedCommunityComment) => row.author.nickname },
              { title: '评论内容', dataIndex: 'content', ellipsis: true },
              { title: '状态', width: 110, render: (_: unknown, row: ManagedCommunityComment) => statusTag(row.status) },
              { title: '创建时间', width: 180, dataIndex: 'created_at', render: formatDate },
              { title: '操作', width: 180, fixed: 'right', render: (_: unknown, row: ManagedCommunityComment) => contentReviewActions(row.id, 'comment') },
            ]} />
          </>,
        },
        {
          key: 'activities',
          label: `组团活动管理 (${activities.length})`,
          children: <>
            <Alert showIcon type="info" message="活动全状态运营" description="这里同时展示待审核、报名中、已驳回和已关闭活动；可查看参与名单、处理异常参与人，所有移出操作均需填写原因并写入审计。" style={{ marginBottom: 16 }} />
            <Table rowKey="id" loading={loading} dataSource={activities} pagination={{ pageSize: 20, showSizeChanger: true }} scroll={{ x: 1260 }} locale={{ emptyText: '当前没有校园组团活动' }} columns={[
              { title: '活动', width: 240, render: (_: unknown, row: ManagedCommunityActivity) => <Space direction="vertical" size={2}><strong>{row.title}</strong><Typography.Text type="secondary">{row.category_label} · {row.creator.nickname}</Typography.Text></Space> },
              { title: '时间与地点', width: 240, render: (_: unknown, row: ManagedCommunityActivity) => <Space direction="vertical" size={2}><span>{formatDate(row.starts_at)}</span><Typography.Text type="secondary">{row.location}</Typography.Text></Space> },
              { title: '人数', width: 120, render: (_: unknown, row: ManagedCommunityActivity) => <Space direction="vertical" size={2}><span>{row.participant_count} / {row.participant_limit} 人</span><Typography.Text type="secondary">余 {row.remaining_slots} 位</Typography.Text></Space> },
              { title: '活动说明', width: 260, dataIndex: 'details', ellipsis: true },
              { title: '状态', width: 110, render: (_: unknown, row: ManagedCommunityActivity) => statusTag(row.status) },
              { title: '审核意见', width: 220, render: (_: unknown, row: ManagedCommunityActivity) => row.review_note ? <Typography.Text ellipsis={{ tooltip: row.review_note }}>{row.review_note}</Typography.Text> : '—' },
              { title: '操作', width: 300, fixed: 'right', render: (_: unknown, row: ManagedCommunityActivity) => <Space wrap><Button size="small" onClick={() => setActivityParticipants(row)}>参与名单</Button>{row.status === 'pending_review' && <><Button size="small" type="primary" icon={<CheckOutlined />} loading={busy === `activity-${row.id}`} onClick={() => { reviewForm.setFieldsValue({ note: '活动内容符合校园社区规则，可公开展示。', reason_code: '' }); setActivityReviewDecision('approve'); setActivityReview({ activity: row, decision: 'approve' }) }}>通过</Button><Button size="small" danger icon={<CloseOutlined />} loading={busy === `activity-${row.id}`} onClick={() => { reviewForm.setFieldsValue({ note: '', reason_code: 'activity_not_compliant' }); setActivityReviewDecision('reject'); setActivityReview({ activity: row, decision: 'reject' }) }}>驳回</Button></>}{row.status === 'approved' && <Button size="small" danger icon={<StopOutlined />} loading={busy === `activity-${row.id}`} onClick={() => { closeForm.setFieldsValue({ reason: '' }); setActivityClosing(row) }}>关闭活动</Button>}</Space> },
            ]} />
          </>,
        },
        {
          key: 'reports',
          label: `举报 (${reports.length})`,
          children: <Table rowKey="id" loading={loading} dataSource={reports} pagination={false} scroll={{ x: 960 }} locale={{ emptyText: '当前没有待处理举报' }} columns={[
            { title: '内容类型', width: 120, render: (_: unknown, row: ManagedContentReport) => row.content_type === 'post' ? '帖子' : '评论' },
            { title: '举报原因', width: 170, dataIndex: 'reason_code' },
            { title: '补充说明', dataIndex: 'description', ellipsis: true },
            { title: '状态', width: 110, render: (_: unknown, row: ManagedContentReport) => statusTag(row.status) },
            { title: '创建时间', width: 180, dataIndex: 'created_at', render: formatDate },
            { title: '操作', width: 290, fixed: 'right', render: (_: unknown, row: ManagedContentReport) => <Space wrap><Button size="small" onClick={() => void act(`report-${row.id}`, () => moderateCommunityContent(row.content_type, row.content_id, 'warning'), '已向内容作者发出警告。')}>警告</Button><Button size="small" danger onClick={() => void act(`report-${row.id}`, () => moderateCommunityContent(row.content_type, row.content_id, 'hide', ['mute']), '内容已隐藏并限制互动。')}>隐藏并限制</Button><Button size="small" danger type="primary" onClick={() => void act(`report-${row.id}`, () => moderateCommunityContent(row.content_type, row.content_id, 'delete', ['post', 'comment']), '内容已删除并记录治理处置。')}>删除并限制</Button></Space> },
          ]} />,
        },
        {
          key: 'appeals',
          label: `申诉 (${appeals.length})`,
          children: <Table rowKey="id" loading={loading} dataSource={appeals} pagination={false} scroll={{ x: 820 }} locale={{ emptyText: '当前没有待处理申诉' }} columns={[
            { title: '申诉理由', dataIndex: 'reason', ellipsis: true },
            { title: '申诉状态', width: 130, render: (_: unknown, row: ManagedContentAppeal) => statusTag(row.status) },
            { title: '复核意见', width: 250, dataIndex: 'review_note', ellipsis: true },
            { title: '提交时间', width: 180, dataIndex: 'created_at', render: formatDate },
            { title: '操作', width: 220, fixed: 'right', render: (_: unknown, row: ManagedContentAppeal) => <Space><Button size="small" type="primary" onClick={() => void act(`appeal-${row.id}`, () => reviewCommunityAppeal(row.id, 'approve'), '已撤销原社区处置。')}>撤销原处置</Button><Button size="small" danger onClick={() => void act(`appeal-${row.id}`, () => reviewCommunityAppeal(row.id, 'reject'), '已维持原社区处置。')}>维持处置</Button></Space> },
          ]} />,
        },
      ]} />
    </Card>

    <Modal
      title={activityReviewDecision === 'approve' ? `通过活动：${activityReview?.activity.title ?? ''}` : `驳回活动：${activityReview?.activity.title ?? ''}`}
      open={activityReview !== null}
      onCancel={() => { setActivityReview(null); reviewForm.resetFields() }}
      onOk={() => reviewForm.submit()}
      okText={activityReviewDecision === 'approve' ? '确认通过' : '确认驳回'}
      okButtonProps={{ danger: activityReviewDecision === 'reject' }}
      confirmLoading={Boolean(activityReview && busy === `activity-${activityReview.activity.id}`)}
      cancelText="取消"
      destroyOnHidden
    >
      <Form form={reviewForm} layout="vertical" onFinish={submitActivityReview}>
        <Alert showIcon type={activityReviewDecision === 'approve' ? 'info' : 'warning'} message={activityReviewDecision === 'approve' ? '通过后，活动将在校园组团频道公开展示并允许符合条件的用户报名。' : '驳回原因会反馈给发起人。请写清需修改或不符合规则的具体点。'} style={{ marginBottom: 16 }} />
        {activityReviewDecision === 'reject' && <Form.Item name="reason_code" label="原因分类" rules={[{ required: true, message: '请选择驳回原因分类' }]}><Select options={[{ value: 'activity_not_compliant', label: '不符合社区规则' }, { value: 'unsafe_activity', label: '存在安全风险' }, { value: 'insufficient_information', label: '活动信息不完整' }, { value: 'other', label: '其他原因' }]} /></Form.Item>}
        <Form.Item name="note" label="审核说明" rules={[{ required: true, min: 5, message: '请填写至少 5 个字的审核说明' }]}><Input.TextArea rows={4} maxLength={500} showCount placeholder="说明审核结论或需修改的内容" /></Form.Item>
      </Form>
    </Modal>

    <Modal
      title={`关闭活动：${activityClosing?.title ?? ''}`}
      open={activityClosing !== null}
      onCancel={() => { setActivityClosing(null); closeForm.resetFields() }}
      onOk={() => closeForm.submit()}
      okText="确认关闭"
      okButtonProps={{ danger: true }}
      confirmLoading={Boolean(activityClosing && busy === `activity-${activityClosing.id}`)}
      cancelText="取消"
      destroyOnHidden
    >
      <Form form={closeForm} layout="vertical" onFinish={submitActivityClose}>
        <Alert showIcon type="warning" message="关闭后将停止新的报名。该操作会记录至审计日志，并向已报名用户展示关闭原因。" style={{ marginBottom: 16 }} />
        <Form.Item name="reason" label="关闭原因" rules={[{ required: true, min: 5, message: '请填写至少 5 个字的关闭原因' }]}><Input.TextArea rows={4} maxLength={500} showCount placeholder="例如：场地临时不可用，活动改期后将重新发布" /></Form.Item>
      </Form>
    </Modal>

    <Modal
      title={`参与名单：${activityParticipants?.title ?? ''}`}
      open={activityParticipants !== null}
      onCancel={() => setActivityParticipants(null)}
      footer={<Button onClick={() => setActivityParticipants(null)}>关闭</Button>}
      width={760}
      destroyOnHidden
    >
      <Alert showIcon type="info" message={`当前人数 ${activityParticipants?.participant_count ?? 0} / ${activityParticipants?.participant_limit ?? 0}`} description="发起人始终计入活动人数；普通参与人可在异常、骚扰或违反活动规则时由运营移出。" style={{ marginBottom: 16 }} />
      <Table rowKey={(row: ManagedCommunityActivityParticipant) => `${row.role}-${row.participant_id ?? row.user_id}`} dataSource={activityParticipants?.participants ?? []} pagination={false} locale={{ emptyText: '暂无参与记录' }} columns={[
        { title: '同学', render: (_: unknown, row: ManagedCommunityActivityParticipant) => <Space direction="vertical" size={1}><strong>{row.nickname}</strong><Typography.Text type="secondary">{row.role === 'creator' ? '活动发起人' : '参与人'}</Typography.Text></Space> },
        { title: '状态', width: 110, render: (_: unknown, row: ManagedCommunityActivityParticipant) => <Tag color={row.status === 'joined' ? 'success' : row.status === 'removed' ? 'error' : 'default'}>{row.status === 'joined' ? '参与中' : row.status === 'removed' ? '已被移出' : '已退出'}</Tag> },
        { title: '加入时间', width: 180, dataIndex: 'joined_at', render: formatDate },
        { title: '操作', width: 110, render: (_: unknown, row: ManagedCommunityActivityParticipant) => row.role === 'participant' && row.status === 'joined' && activityParticipants ? <Button size="small" danger loading={busy === `participant-${row.participant_id}`} onClick={() => { participantForm.setFieldsValue({ reason: '' }); setParticipantRemoving({ activity: activityParticipants, participant: row }) }}>移出活动</Button> : '—' },
      ]} />
    </Modal>

    <Modal
      title={`移出参与人：${participantRemoving?.participant.nickname ?? ''}`}
      open={participantRemoving !== null}
      onCancel={() => { setParticipantRemoving(null); participantForm.resetFields() }}
      onOk={() => participantForm.submit()}
      okText="确认移出"
      okButtonProps={{ danger: true }}
      confirmLoading={Boolean(participantRemoving && busy === `participant-${participantRemoving.participant.participant_id}`)}
      cancelText="取消"
      destroyOnHidden
    >
      <Form form={participantForm} layout="vertical" onFinish={submitParticipantRemove}>
        <Alert showIcon type="warning" message="该同学将无法自行重新加入本活动" description="移出原因会通过站内消息发送给用户，并记录在后台审计日志中。" style={{ marginBottom: 16 }} />
        <Form.Item name="reason" label="移出原因" rules={[{ required: true, min: 5, message: '请填写至少 5 个字的移出原因' }]}><Input.TextArea rows={4} maxLength={500} showCount placeholder="例如：多次发布无关广告，已影响活动正常组织" /></Form.Item>
      </Form>
    </Modal>

    <Modal
      title="新增帖子（后台代发）"
      open={adminPostOpen}
      onCancel={() => setAdminPostOpen(false)}
      onOk={() => adminPostForm.submit()}
      okText="直接发布"
      confirmLoading={adminPostSaving}
      cancelText="取消"
      width={720}
      destroyOnHidden
    >
      <Form form={adminPostForm} layout="vertical" onFinish={submitAdminPost} initialValues={{ category_code: 'experience' }}>
        <Alert showIcon type="info" message="帖子会以所选作者身份直接发布" description="内容仍会经过内容安全检测，命中拦截会拒绝发布；发布记录写入后台审计。" style={{ marginBottom: 16 }} />
        <Form.Item name="author_id" label="发布作者" rules={[{ required: true, message: '请选择帖子作者' }]}>
          <Select
            showSearch
            allowClear
            filterOption={false}
            loading={authorLoading}
            onSearch={authorSearch}
            placeholder="输入昵称或用户 ID 搜索当前校区用户"
            notFoundContent={authorLoading ? '搜索中…' : '没有匹配的可用用户'}
            options={authorOptions.map((author) => ({ value: author.id, label: `${author.nickname}（${author.id}）` }))}
          />
        </Form.Item>
        <Form.Item name="title" label="标题" rules={[{ required: true, min: 4, max: 200, message: '标题需 4-200 个字' }]}><Input maxLength={200} showCount placeholder="例如：期末自习预约攻略合集" /></Form.Item>
        <Form.Item name="category_code" label="分类" rules={[{ required: true, message: '请选择帖子分类' }]}><Select options={postCategoryOptions} /></Form.Item>
        <Form.Item name="content" label="正文" rules={[{ required: true, min: 10, max: 20000, message: '正文需 10-20000 个字' }]}><Input.TextArea rows={8} maxLength={20000} showCount placeholder="填写帖子正文内容" /></Form.Item>
        <Form.Item name="location_name" label="地点（可选）"><Input maxLength={100} placeholder="例如：图书馆三楼自习区" /></Form.Item>
        <Form.Item name="admin_note" label="发帖说明（可选）" extra="会写入后台审计，不展示给用户。"><Input.TextArea rows={2} maxLength={500} showCount placeholder="例如：官方迎新公告，按运营计划发布。" /></Form.Item>
      </Form>
    </Modal>
  </>
}
