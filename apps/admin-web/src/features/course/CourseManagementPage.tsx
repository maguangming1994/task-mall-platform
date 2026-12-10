import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Input, Modal, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { changeCourseStatus, listManagedCourses, type ManagedCourse, type ManagedCourseSummary } from '../../api/course'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { Links, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const priceText = (course: ManagedCourse) => {
  if (course.sale_type === 'free') return '免费'
  if (course.sale_type === 'points') return `${course.points_price} 积分`
  return `¥${(course.price_cents / 100).toFixed(2)}`
}

const statusPills: Record<string, { tone: PillTone; label: string }> = {
  draft: { tone: 'gray', label: '草稿' },
  pending: { tone: 'orange', label: '待审核' },
  published: { tone: 'green', label: '已发布' },
  rejected: { tone: 'red', label: '已驳回' },
  suspended: { tone: 'gray', label: '已下架' },
  archived: { tone: 'gray', label: '已归档' },
}

const emptyCourseSummary: ManagedCourseSummary = { total: 0, tab_counts: {}, pending_review: 0 }

const courseStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  { key: 'draft', label: '草稿' },
  { key: 'pending', label: '待审核' },
  { key: 'published', label: '已发布' },
  { key: 'rejected', label: '已驳回' },
  { key: 'suspended', label: '已下架' },
]

export function CourseManagementPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('')
  const [type, setType] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<ManagedCourse[]>([])
  const [total, setTotal] = useState(0)
  const [summary, setSummary] = useState<ManagedCourseSummary>(emptyCourseSummary)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<ManagedCourse | null>(null)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listManagedCourses({
        status: status || undefined,
        type: type || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setSummary(result.summary)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('课程数据加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, type, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const toggleStatus = (course: ManagedCourse) => {
    const next = course.status === 'published' ? 'suspended' : 'published'
    Modal.confirm({
      title: next === 'suspended' ? `下架「${course.title}」？` : `重新上架「${course.title}」？`,
      content: next === 'suspended' ? '下架后学员将无法继续报名，已报名学员仍可学习。' : '重新上架后课程将回到课程广场。',
      okText: next === 'suspended' ? '确认下架' : '确认上架',
      okButtonProps: { danger: next === 'suspended' },
      cancelText: '取消',
      onOk: async () => {
        try {
          await changeCourseStatus(course.id, next)
          messageApi.success(next === 'suspended' ? '已下架。' : '已重新上架。')
          await load()
        } catch {
          messageApi.error('操作失败，请稍后重试。')
        }
      },
    })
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
    { title: '类型', width: 100, render: (_, r) => (r.type === 'column' ? '图文专栏' : '录播课') },
    { title: '售价', width: 110, render: (_, r) => priceText(r) },
    { title: '可见范围', width: 110, render: (_, r) => (r.visible_scope === 'all' ? '跨校区' : '本校') },
    { title: '导师', width: 130, render: (_, r) => r.tutor?.name ?? '—' },
    { title: '学员', width: 80, render: (_, r) => r.student_count },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '更新时间', width: 170, render: (_, r) => fmtTime(r.updated_at) },
    {
      title: '操作',
      width: 180,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => setDetail(r) },
          r.status === 'published' && { label: '下架', danger: true, onClick: () => toggleStatus(r) },
          r.status === 'suspended' && { label: '重新上架', onClick: () => toggleStatus(r) },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="课程管理"
        extra={<Button onClick={() => void load()}>刷新</Button>}
        loading={loading}
        stats={[
          { title: '课程总数', value: summary.total, delta: '当前筛选范围' },
          { title: '待审核', value: summary.tab_counts.pending ?? 0, delta: '待审核' },
          { title: '已发布', value: summary.tab_counts.published ?? 0, delta: '已上架', valueColor: 'var(--xq-green-deep)' },
          { title: '本页课程', value: items.length, delta: `第 ${page} 页` },
        ]}
        tabs={courseStatusTabs}
        activeTab={status || 'all'}
        tabCounts={summary.tab_counts}
        onTabChange={(key) => { setStatus(key === 'all' ? '' : key); setPage(1) }}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={type || undefined}
          onChange={(v) => { setType(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部形态"
          style={{ minWidth: 130 }}
          options={[
            { value: 'video', label: '录播课' },
            { value: 'column', label: '图文专栏' },
          ]}
        />
        <Input.Search
          placeholder="课程名称 / 导师"
          value={keyword}
          onChange={(e) => setKeyword(e.target.value)}
          onSearch={() => { flushKeyword(); setPage(1) }}
          style={{ maxWidth: 240 }}
          allowClear
        />
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          pagination={{ current: page, pageSize: 10, total, onChange: setPage, showTotal: (t) => `共 ${t} 条` }}
        />
      </div>

      <Modal title="课程详情" open={!!detail} footer={null} width={720} onCancel={() => setDetail(null)}>
        {detail && (
          <Descriptions
            column={1}
            size="small"
            bordered
            items={[
              { key: 'title', label: '课程名称', children: detail.title },
              { key: 'subtitle', label: '副标题', children: detail.subtitle || '—' },
              { key: 'type', label: '课程形态', children: detail.type === 'column' ? '图文专栏' : '录播课' },
              { key: 'sale', label: '售卖方式', children: priceText(detail) },
              { key: 'scope', label: '可见范围', children: detail.visible_scope === 'all' ? '允许跨校区售卖' : '仅本校' },
              { key: 'category', label: '分类', children: detail.category?.name ?? '未分类' },
              { key: 'tutor', label: '导师', children: detail.tutor?.name ?? '—' },
              { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
              ...(detail.reject_reason ? [{ key: 'reason', label: '驳回原因', children: detail.reject_reason }] : []),
              { key: 'intro', label: '课程介绍', children: <span dangerouslySetInnerHTML={{ __html: detail.intro || '—' }} /> },
              { key: 'count', label: '学员 / 课时', children: `${detail.student_count} / ${detail.lesson_count}` },
              { key: 'time', label: '更新时间', children: fmtTime(detail.updated_at) },
            ]}
          />
        )}
      </Modal>
    </div>
  )
}
