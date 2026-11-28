import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Drawer, Form, Input, Modal, Space, Table, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { getManagedCourse, listManagedCourses, reviewManagedCourse, type ManagedCourse } from '../../api/course'
import { Links, PageHead } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const priceText = (course: ManagedCourse) => {
  if (course.sale_type === 'free') return '免费'
  if (course.sale_type === 'points') return `${course.points_price} 积分`
  return `¥${(course.price_cents / 100).toFixed(2)}`
}

export function CourseReviewPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<ManagedCourse[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<ManagedCourse | null>(null)
  const [rejectTarget, setRejectTarget] = useState<ManagedCourse | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [rejectForm] = Form.useForm<{ remark: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listManagedCourses({ status: 'pending', page, page_size: 10 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('待审课程加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [page, messageApi])

  useEffect(() => { void load() }, [load])

  const openDetail = async (course: ManagedCourse) => {
    try {
      const full = await getManagedCourse(course.id)
      setDetail(full)
    } catch {
      messageApi.error('课程详情加载失败。')
    }
  }

  const approve = (course: ManagedCourse) => {
    Modal.confirm({
      title: `通过「${course.title}」？`,
      content: '通过后课程将立即上架，学员可在课程广场看到并报名。',
      okText: '确认通过',
      cancelText: '取消',
      onOk: async () => {
        try {
          await reviewManagedCourse(course.id, { decision: 'approve' })
          messageApi.success('已通过审核。')
          setDetail(null)
          await load()
        } catch {
          messageApi.error('操作失败，请稍后重试。')
        }
      },
    })
  }

  const submitReject = async (values: { remark: string }) => {
    if (!rejectTarget) return
    setSubmitting(true)
    try {
      await reviewManagedCourse(rejectTarget.id, { decision: 'reject', remark: values.remark.trim() })
      messageApi.success('已驳回，导师可修改后重新提交。')
      setRejectTarget(null)
      setDetail(null)
      await load()
    } catch {
      messageApi.error('驳回失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<ManagedCourse> = [
    {
      title: '课程',
      dataIndex: 'title',
      render: (_, row) => (
        <div>
          <div style={{ fontWeight: 600 }}>{row.title}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{row.subtitle || '—'}</div>
        </div>
      ),
    },
    { title: '导师', width: 130, render: (_, r) => r.tutor?.name ?? '—' },
    { title: '形态', width: 100, render: (_, r) => (r.type === 'column' ? '图文专栏' : '录播课') },
    { title: '售价', width: 110, render: (_, r) => priceText(r) },
    { title: '可见范围', width: 110, render: (_, r) => (r.visible_scope === 'all' ? '跨校区' : '本校') },
    { title: '课时', width: 80, render: (_, r) => r.lesson_count },
    { title: '提交时间', width: 170, render: (_, r) => fmtTime(r.updated_at) },
    {
      title: '操作',
      width: 190,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => void openDetail(r) },
          { label: '通过', onClick: () => approve(r) },
          { label: '驳回', danger: true, onClick: () => { rejectForm.resetFields(); setRejectTarget(r) } },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="课程审核" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          pagination={{ current: page, pageSize: 10, total, onChange: setPage, showTotal: (t) => `待审核 ${t} 门课程` }}
        />
      </div>

      <Drawer title="课程审核详情" open={!!detail} width={640} onClose={() => setDetail(null)}
        extra={detail && (
          <Space>
            <Button danger onClick={() => { rejectForm.resetFields(); setRejectTarget(detail) }}>驳回</Button>
            <Button type="primary" onClick={() => approve(detail)}>通过</Button>
          </Space>
        )}
      >
        {detail && (
          <>
            <Descriptions
              column={1}
              size="small"
              bordered
              items={[
                { key: 'title', label: '课程名称', children: detail.title },
                { key: 'subtitle', label: '副标题', children: detail.subtitle || '—' },
                { key: 'tutor', label: '导师', children: detail.tutor?.name ?? '—' },
                { key: 'type', label: '形态', children: detail.type === 'column' ? '图文专栏' : '录播课' },
                { key: 'sale', label: '价格', children: priceText(detail) },
                { key: 'scope', label: '可见范围', children: detail.visible_scope === 'all' ? '允许跨校区售卖' : '仅本校' },
                { key: 'category', label: '分类', children: detail.category?.name ?? '未分类' },
                { key: 'intro', label: '课程介绍', children: <span dangerouslySetInnerHTML={{ __html: detail.intro || '—' }} /> },
              ]}
            />
            <h4 style={{ margin: '20px 0 10px' }}>课程大纲</h4>
            {(detail.chapters ?? []).map((chapter) => (
              <div key={chapter.id} style={{ marginBottom: 14 }}>
                <div style={{ fontWeight: 600, marginBottom: 6 }}>{chapter.title}</div>
                {chapter.lessons.map((lesson) => (
                  <div key={lesson.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 0', borderBottom: '1px solid #f0f0f0' }}>
                    <Tag color={lesson.type === 'video' ? 'blue' : lesson.type === 'quiz' ? 'purple' : 'green'}>
                      {lesson.type === 'video' ? '视频' : lesson.type === 'quiz' ? '测验' : '图文'}
                    </Tag>
                    <span style={{ flex: 1 }}>{lesson.title}</span>
                    {lesson.is_trial && <Tag color="gold">试看</Tag>}
                  </div>
                ))}
              </div>
            ))}
          </>
        )}
      </Drawer>

      <Modal
        title="驳回课程"
        open={!!rejectTarget}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        confirmLoading={submitting}
        okText="确认驳回"
        cancelText="取消"
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>课程：{rejectTarget?.title}</p>
        <Form form={rejectForm} layout="vertical" onFinish={submitReject}>
          <Form.Item name="remark" label="驳回原因" rules={[{ required: true, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} placeholder="将展示给导师" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
