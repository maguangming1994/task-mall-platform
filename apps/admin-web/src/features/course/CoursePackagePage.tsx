import { useCallback, useEffect, useRef, useState } from 'react'
import { Button, Checkbox, Descriptions, Input, Modal, Radio, Select, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import {
  changeCoursePackageStatus,
  createManagedCoursePackage,
  getManagedCoursePackage,
  listCourseCategories,
  listCoursePackageEnrollments,
  listManagedCoursePackages,
  listManagedCourses,
  refundCoursePackageEnrollment,
  updateManagedCoursePackage,
  type CourseAccessType,
  type CourseCategoryRow,
  type CoursePackageEnrollmentRow,
  type CoursePackageInput,
  type ManagedCoursePackage,
  type ManagedCoursePackageSummary,
} from '../../api/course'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { Links, Pill, type PillTone } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useRobotRecentVerification } from '../robot/useRobotRecentVerification'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const priceText = (item: ManagedCoursePackage) => {
  if (item.access_type === 'permission') return '权限准入'
  if (item.sale_type === 'free') return '免费'
  if (item.sale_type === 'points') return `${item.points_price} 积分`
  return `¥${(item.price_cents / 100).toFixed(2)}`
}

const accessTypeOptions: Array<{ value: CourseAccessType; label: string }> = [
  { value: 'free', label: '免费课程包' },
  { value: 'paid', label: '收费课程包' },
  { value: 'permission', label: '权限课程包' },
]

const accessRuleOptions = [
  { value: 'real_name_verified', label: '已完成实名认证' },
  { value: 'tutor', label: '已通过导师认证' },
  { value: 'class_teacher', label: '已通过班主任认证' },
]

const statusPills: Record<string, { tone: PillTone; label: string }> = {
  draft: { tone: 'gray', label: '草稿' },
  published: { tone: 'green', label: '已发布' },
  suspended: { tone: 'gray', label: '已下架' },
}

const sourceLabels: Record<string, string> = { free: '免费', points: '积分', cash: '付费', permission: '权限' }

const enrollmentStatusPills: Record<string, { tone: PillTone; label: string }> = {
  active: { tone: 'green', label: '已报名' },
  pending_payment: { tone: 'orange', label: '待支付' },
  cancelled: { tone: 'gray', label: '已取消' },
}

const packageStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  { key: 'draft', label: '草稿' },
  { key: 'published', label: '已发布' },
  { key: 'suspended', label: '已下架' },
]

const emptySummary: ManagedCoursePackageSummary = { total: 0, tab_counts: {} }

interface PackageFormState {
  title: string
  subtitle: string
  cover: string
  intro: string
  category_id: string
  visible_scope: 'campus' | 'all'
  access_type: CourseAccessType
  access_rules: string[]
  sale_type: 'points' | 'cash'
  priceYuan: string
  points: string
  course_ids: string[]
}

const emptyForm: PackageFormState = {
  title: '',
  subtitle: '',
  cover: '',
  intro: '',
  category_id: '',
  visible_scope: 'campus',
  access_type: 'free',
  access_rules: [],
  sale_type: 'cash',
  priceYuan: '0',
  points: '0',
  course_ids: [],
}

export function CoursePackagePage() {
  const [messageApi, contextHolder] = message.useMessage()
  const { admin } = useAdminAuth()
  // 退款涉及资金，仅售后审核或财务权限可操作。
  const canRefund = (admin?.permissions?.includes('after_sale.review') || admin?.permissions?.includes('finance.manage')) ?? false
  const { ensureVerified, verificationContext } = useRobotRecentVerification(
    admin?.requires_mfa ?? false,
    '课程包退款会原路退回资金，请输入当前管理员密码完成二次验证。',
  )
  const [status, setStatus] = useState('')
  const [accessFilter, setAccessFilter] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<ManagedCoursePackage[]>([])
  const [total, setTotal] = useState(0)
  const [summary, setSummary] = useState<ManagedCoursePackageSummary>(emptySummary)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<ManagedCoursePackage | null>(null)
  const [editing, setEditing] = useState<ManagedCoursePackage | null>(null)
  const [formOpen, setFormOpen] = useState(false)
  const [saving, setSaving] = useState(false)
  const [form, setForm] = useState<PackageFormState>(emptyForm)
  const [categories, setCategories] = useState<CourseCategoryRow[]>([])
  const [courseOptions, setCourseOptions] = useState<Array<{ value: string; label: string }>>([])
  const [studentsFor, setStudentsFor] = useState<ManagedCoursePackage | null>(null)
  const [students, setStudents] = useState<CoursePackageEnrollmentRow[]>([])
  const [studentsSummary, setStudentsSummary] = useState<ManagedCoursePackageSummary>(emptySummary)
  const [studentsStatus, setStudentsStatus] = useState('')
  const [studentsKeyword, setStudentsKeyword] = useState('')
  const [studentsPage, setStudentsPage] = useState(1)
  const [studentsTotal, setStudentsTotal] = useState(0)
  const [studentsLoading, setStudentsLoading] = useState(false)
  const [refundTarget, setRefundTarget] = useState<CoursePackageEnrollmentRow | null>(null)
  const [refundReason, setRefundReason] = useState('')
  const [refundSaving, setRefundSaving] = useState(false)
  const courseSearchTimer = useRef<number | undefined>(undefined)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listManagedCoursePackages({
        status: status || undefined,
        access_type: accessFilter || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setSummary(result.summary)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('课程包数据加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, accessFilter, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const loadCourseOptions = useCallback(async (keyword: string) => {
    try {
      const result = await listManagedCourses({ status: 'published', keyword: keyword || undefined, page_size: 50 })
      setCourseOptions((prev) => {
        const map = new Map(prev.map((item) => [item.value, item]))
        result.items.forEach((course) => map.set(course.id, { value: course.id, label: course.title }))
        return Array.from(map.values())
      })
    } catch {
      // 下拉数据加载失败不阻塞表单。
    }
  }, [])

  const handleCourseSearch = (keyword: string) => {
    window.clearTimeout(courseSearchTimer.current)
    courseSearchTimer.current = window.setTimeout(() => void loadCourseOptions(keyword.trim()), 300)
  }

  const loadStudents = useCallback(async () => {
    if (!studentsFor) return
    setStudentsLoading(true)
    try {
      const result = await listCoursePackageEnrollments(studentsFor.id, {
        status: studentsStatus || undefined,
        keyword: studentsKeyword.trim() || undefined,
        page: studentsPage,
        page_size: 10,
      })
      setStudents(result.items)
      setStudentsSummary(result.summary)
      setStudentsTotal(result.pagination.total)
    } catch {
      messageApi.error('报名学员加载失败，请稍后重试。')
    } finally {
      setStudentsLoading(false)
    }
  }, [studentsFor, studentsStatus, studentsKeyword, studentsPage, messageApi])

  useEffect(() => { void loadStudents() }, [loadStudents])

  const openStudents = (item: ManagedCoursePackage) => {
    setStudentsFor(item)
    setStudentsStatus('')
    setStudentsKeyword('')
    setStudentsPage(1)
  }

  const openRefund = async (row: CoursePackageEnrollmentRow) => {
    // 点击退款前先完成真实的近期验证，未通过则不进入退款表单。
    const verified = await ensureVerified()
    if (!verified) {
      messageApi.warning('未完成身份核验，已取消退款操作。')
      return
    }
    setRefundTarget(row)
    setRefundReason('')
  }

  const submitRefund = async () => {
    if (!refundTarget) return
    const reason = refundReason.trim()
    if (reason.length < 2) {
      messageApi.warning('请填写退款原因（至少 2 个字）。')
      return
    }
    setRefundSaving(true)
    try {
      await refundCoursePackageEnrollment(refundTarget.id, { reason })
      messageApi.success('已退款并取消该报名。')
      setRefundTarget(null)
      await load()
      await loadStudents()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '退款失败，请稍后重试。')
    } finally {
      setRefundSaving(false)
    }
  }

  useEffect(() => {
    void (async () => {
      try {
        setCategories((await listCourseCategories()).items)
      } catch {
        // 分类加载失败不阻塞列表。
      }
    })()
    void loadCourseOptions('')
  }, [loadCourseOptions])

  const openDetail = async (item: ManagedCoursePackage) => {
    setDetail(item)
    try {
      const result = await getManagedCoursePackage(item.id)
      setDetail(result)
    } catch {
      // 详情接口失败时保留列表数据，至少可查看基础信息。
    }
  }

  const openCreate = () => {
    setEditing(null)
    setForm(emptyForm)
    setFormOpen(true)
  }

  const openEdit = async (item: ManagedCoursePackage) => {
    try {
      const result = await getManagedCoursePackage(item.id)
      setCourseOptions((prev) => {
        const map = new Map(prev.map((option) => [option.value, option]))
        ;(result.courses ?? []).forEach((course) => map.set(course.id, { value: course.id, label: course.title }))
        return Array.from(map.values())
      })
      setEditing(result)
      setForm({
        title: result.title,
        subtitle: result.subtitle ?? '',
        cover: result.cover ?? '',
        intro: result.intro ?? '',
        category_id: result.category?.id ?? '',
        visible_scope: result.visible_scope,
        access_type: result.access_type,
        access_rules: result.access_rules ?? [],
        sale_type: result.sale_type === 'points' ? 'points' : 'cash',
        priceYuan: (result.price_cents / 100).toFixed(2),
        points: String(result.points_price ?? 0),
        course_ids: result.courses?.map((course) => course.id) ?? [],
      })
      setFormOpen(true)
    } catch {
      messageApi.error('课程包详情加载失败。')
    }
  }

  const save = async () => {
    if (!form.title.trim()) {
      messageApi.warning('请填写课程包名称。')
      return
    }
    if (!form.course_ids.length) {
      messageApi.warning('请至少选择一门课程。')
      return
    }
    const payload: CoursePackageInput = {
      title: form.title.trim(),
      subtitle: form.subtitle || null,
      cover: form.cover || null,
      intro: form.intro || null,
      category_id: form.category_id || null,
      visible_scope: form.visible_scope,
      access_type: form.access_type,
      access_rules: form.access_type === 'permission' ? form.access_rules : [],
      course_ids: form.course_ids,
      ...(form.access_type === 'paid'
        ? {
            sale_type: form.sale_type,
            price_cents: form.sale_type === 'cash' ? Math.round(Number(form.priceYuan || 0) * 100) : 0,
            points_price: form.sale_type === 'points' ? Math.max(0, Math.floor(Number(form.points || 0))) : 0,
          }
        : {}),
    }

    setSaving(true)
    try {
      if (editing) {
        await updateManagedCoursePackage(editing.id, payload)
        messageApi.success('课程包已更新。')
      } else {
        await createManagedCoursePackage(payload)
        messageApi.success('课程包已创建，可在列表中上架。')
      }
      setFormOpen(false)
      setEditing(null)
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败，请稍后重试。')
    } finally {
      setSaving(false)
    }
  }

  const toggleStatus = (item: ManagedCoursePackage) => {
    const next = item.status === 'published' ? 'suspended' : 'published'
    Modal.confirm({
      title: next === 'suspended' ? `下架「${item.title}」？` : `上架「${item.title}」？`,
      content: next === 'suspended' ? '下架后学员将无法报名该课程包。' : '上架后课程包将出现在课程广场与课程目录。',
      okText: next === 'suspended' ? '确认下架' : '确认上架',
      okButtonProps: { danger: next === 'suspended' },
      cancelText: '取消',
      onOk: async () => {
        try {
          await changeCoursePackageStatus(item.id, next)
          messageApi.success(next === 'suspended' ? '已下架。' : '已上架。')
          await load()
        } catch {
          messageApi.error('操作失败，请稍后重试。')
        }
      },
    })
  }

  const columns: ColumnsType<ManagedCoursePackage> = [
    {
      title: '课程包',
      dataIndex: 'title',
      render: (_, row) => (
        <div>
          <div style={{ fontWeight: 600 }}>{row.title}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{row.subtitle || '—'}</div>
        </div>
      ),
    },
    { title: '课程数', width: 90, render: (_, row) => `${row.course_count} 门` },
    { title: '课程类型', width: 110, render: (_, row) => row.access_label || '免费课程包' },
    { title: '售价', width: 110, render: (_, row) => priceText(row) },
    { title: '可见范围', width: 100, render: (_, row) => (row.visible_scope === 'all' ? '跨校区' : '本校') },
    { title: '学员', width: 80, render: (_, row) => row.student_count },
    {
      title: '状态',
      width: 100,
      render: (_, row) => {
        const pill = statusPills[row.status] ?? { tone: 'gray' as PillTone, label: row.status }
        return <Pill tone={pill.tone}>{pill.label}</Pill>
      },
    },
    { title: '更新时间', width: 170, render: (_, row) => fmtTime(row.updated_at) },
    {
      title: '操作',
      width: 200,
      render: (_, row) => (
        <Links items={[
          { label: '查看', onClick: () => void openDetail(row) },
          { label: '学员', onClick: () => openStudents(row) },
          { label: '编辑', onClick: () => void openEdit(row) },
          row.status === 'published' && { label: '下架', danger: true, onClick: () => toggleStatus(row) },
          row.status !== 'published' && { label: '上架', onClick: () => toggleStatus(row) },
        ]} />
      ),
    },
  ]

  const studentColumns: ColumnsType<CoursePackageEnrollmentRow> = [
    {
      title: '学员',
      render: (_, row) => (
        <div>
          <div>{row.user?.nickname ?? '—'}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{row.user?.phone ?? '—'}</div>
        </div>
      ),
    },
    { title: '来源', width: 90, render: (_, row) => sourceLabels[row.source] ?? row.source },
    { title: '支付方式', width: 100, render: (_, row) => row.payment_method ?? '—' },
    {
      title: '实付',
      width: 100,
      render: (_, row) => (row.paid_amount_cents > 0 ? `¥${(row.paid_amount_cents / 100).toFixed(2)}` : '—'),
    },
    {
      title: '状态',
      width: 90,
      render: (_, row) => {
        const pill = enrollmentStatusPills[row.status] ?? { tone: 'gray' as PillTone, label: row.status }
        return <Pill tone={pill.tone}>{pill.label}</Pill>
      },
    },
    { title: '报名时间', width: 170, render: (_, row) => fmtTime(row.created_at) },
    {
      title: '操作',
      width: 100,
      render: (_, row) => (
        canRefund && row.status === 'active' && row.source === 'cash'
          ? <Links items={[{ label: '退款', danger: true, onClick: () => void openRefund(row) }]} />
          : <span style={{ color: '#bfbfbf' }}>—</span>
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      {verificationContext}
      <ListPageHeader
        title="课程包管理"
        extra={<>
          <Button onClick={() => void load()}>刷新</Button>
          <Button type="primary" onClick={openCreate}>新建课程包</Button>
        </>}
        loading={loading}
        stats={[
          { title: '课程包总数', value: summary.total, delta: '当前筛选范围' },
          { title: '草稿', value: summary.tab_counts.draft ?? 0, delta: '待上架' },
          { title: '已发布', value: summary.tab_counts.published ?? 0, delta: '售卖中', valueColor: 'var(--xq-green-deep)' },
          { title: '本页课程包', value: items.length, delta: `第 ${page} 页` },
        ]}
        tabs={packageStatusTabs}
        activeTab={status || 'all'}
        tabCounts={summary.tab_counts}
        onTabChange={(key) => { setStatus(key === 'all' ? '' : key); setPage(1) }}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={accessFilter || undefined}
          onChange={(v) => { setAccessFilter(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部课程类型"
          style={{ minWidth: 150 }}
          options={accessTypeOptions}
        />
        <Input.Search
          placeholder="课程包名称"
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

      <Modal title="课程包详情" open={!!detail} footer={null} width={760} onCancel={() => setDetail(null)}>
        {detail && (
          <>
            <Descriptions
              column={1}
              size="small"
              bordered
              items={[
                { key: 'title', label: '课程包名称', children: detail.title },
                { key: 'subtitle', label: '副标题', children: detail.subtitle || '—' },
                { key: 'access', label: '课程类型', children: detail.access_label || '免费课程包' },
                ...(detail.access_type === 'permission'
                  ? [{ key: 'rules', label: '准入条件', children: detail.access_rule_labels?.join('、') || '未配置' }]
                  : []),
                { key: 'sale', label: '售卖方式', children: priceText(detail) },
                { key: 'scope', label: '可见范围', children: detail.visible_scope === 'all' ? '允许跨校区' : '仅本校' },
                { key: 'category', label: '分类', children: detail.category?.name ?? '未分类' },
                { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
                { key: 'intro', label: '课程包介绍', children: <span dangerouslySetInnerHTML={{ __html: detail.intro || '—' }} /> },
                { key: 'count', label: '课程数 / 学员', children: `${detail.course_count} 门 / ${detail.student_count} 人` },
                { key: 'time', label: '更新时间', children: fmtTime(detail.updated_at) },
              ]}
            />
            <div style={{ marginTop: 16 }}>
              <div style={{ fontWeight: 600, marginBottom: 8 }}>包内课程（{detail.courses?.length ?? 0}）</div>
              {(detail.courses ?? []).length === 0 && <div style={{ color: '#8c8c8c', fontSize: 13 }}>暂无课程</div>}
              {(detail.courses ?? []).map((course) => (
                <div
                  key={course.id}
                  style={{ display: 'flex', justifyContent: 'space-between', gap: 12, padding: '8px 0', borderBottom: '1px solid #f0f0f0', fontSize: 13 }}
                >
                  <span>{course.title}</span>
                  <span style={{ color: '#8c8c8c', whiteSpace: 'nowrap' }}>
                    {course.access_label} · {course.lesson_count} 课时 · {course.status === 'published' ? '已发布' : course.status === 'draft' ? '草稿' : course.status}
                  </span>
                </div>
              ))}
            </div>
          </>
        )}
      </Modal>

      <Modal
        title={`报名学员 · ${studentsFor?.title ?? ''}`}
        open={!!studentsFor}
        footer={null}
        width={860}
        onCancel={() => setStudentsFor(null)}
      >
        <div style={{ display: 'flex', gap: 12, marginBottom: 12, alignItems: 'center' }}>
          <Select
            value={studentsStatus || undefined}
            onChange={(v) => { setStudentsStatus(v ?? ''); setStudentsPage(1) }}
            allowClear
            placeholder="全部状态"
            style={{ minWidth: 140 }}
            options={[
              { value: 'active', label: '已报名' },
              { value: 'pending_payment', label: '待支付' },
              { value: 'cancelled', label: '已取消' },
            ]}
          />
          <Input.Search
            key={studentsFor?.id}
            placeholder="学员昵称 / 手机号"
            onSearch={(value) => { setStudentsKeyword(value); setStudentsPage(1) }}
            style={{ maxWidth: 240 }}
            allowClear
          />
          <span style={{ marginLeft: 'auto', color: '#8c8c8c', fontSize: 13 }}>
            共 {studentsTotal} 人（已报名 {studentsSummary.tab_counts.active ?? 0}）
          </span>
        </div>
        <Table
          rowKey="id"
          size="small"
          loading={studentsLoading}
          columns={studentColumns}
          dataSource={students}
          pagination={{
            current: studentsPage,
            pageSize: 10,
            total: studentsTotal,
            onChange: setStudentsPage,
            showTotal: (t) => `共 ${t} 条`,
          }}
        />
      </Modal>

      <Modal
        title="课程包报名退款"
        open={!!refundTarget}
        okText="确认退款"
        cancelText="取消"
        okButtonProps={{ danger: true }}
        confirmLoading={refundSaving}
        onCancel={() => { if (!refundSaving) setRefundTarget(null) }}
        onOk={() => void submitRefund()}
        width={520}
      >
        {refundTarget && (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <Descriptions
              column={1}
              size="small"
              bordered
              items={[
                { key: 'user', label: '学员', children: `${refundTarget.user?.nickname ?? '—'}（${refundTarget.user?.phone ?? '—'}）` },
                {
                  key: 'amount',
                  label: '实付金额',
                  children: refundTarget.paid_amount_cents > 0 ? `¥${(refundTarget.paid_amount_cents / 100).toFixed(2)}` : '—',
                },
                { key: 'method', label: '支付方式', children: refundTarget.payment_method ?? '—' },
              ]}
            />
            <Input.TextArea
              rows={3}
              maxLength={200}
              showCount
              placeholder="请填写退款原因（至少 2 个字，会记入审计日志）"
              value={refundReason}
              onChange={(e) => setRefundReason(e.target.value)}
            />
            <div style={{ color: '#fa8c16', fontSize: 13 }}>
              退款成功后该报名立即取消并关闭包内全部课程；钱包支付原路退回余额，微信/扫呗支付提交渠道原路退款。
              渠道退款失败时系统会保留退款单并自动重试。
            </div>
          </div>
        )}
      </Modal>

      <Modal
        title={editing ? `编辑「${editing.title}」` : '新建课程包'}
        open={formOpen}
        okText="保存"
        cancelText="取消"
        confirmLoading={saving}
        onCancel={() => { setFormOpen(false); setEditing(null) }}
        onOk={() => void save()}
        width={680}
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <Input addonBefore="课程包名称" value={form.title} onChange={(e) => setForm((prev) => ({ ...prev, title: e.target.value }))} />
          <Input addonBefore="副标题" value={form.subtitle} onChange={(e) => setForm((prev) => ({ ...prev, subtitle: e.target.value }))} />
          <Input addonBefore="封面地址" value={form.cover} onChange={(e) => setForm((prev) => ({ ...prev, cover: e.target.value }))} />
          <Input.TextArea rows={3} placeholder="课程包介绍" value={form.intro} onChange={(e) => setForm((prev) => ({ ...prev, intro: e.target.value }))} />
          <Select
            value={form.category_id || undefined}
            onChange={(v) => setForm((prev) => ({ ...prev, category_id: v ?? '' }))}
            allowClear
            placeholder="课程分类"
            options={categories.map((category) => ({ value: category.id, label: category.name }))}
          />
          <div>
            <div style={{ marginBottom: 8, color: '#5B6B80' }}>可见范围</div>
            <Radio.Group
              value={form.visible_scope}
              onChange={(e) => setForm((prev) => ({ ...prev, visible_scope: e.target.value as 'campus' | 'all' }))}
              options={[{ value: 'campus', label: '仅本校' }, { value: 'all', label: '允许跨校区' }]}
              optionType="button"
            />
            <div style={{ marginTop: 6, fontSize: 12, color: '#8c8c8c' }}>
              平台账号未绑定校区时请选择「允许跨校区」，否则课程包会对所有校区不可见。
            </div>
          </div>
          <Select
            mode="multiple"
            value={form.course_ids}
            onChange={(values) => setForm((prev) => ({ ...prev, course_ids: values }))}
            placeholder="搜索并选择包内课程（仅已发布课程）"
            showSearch
            filterOption={false}
            onSearch={handleCourseSearch}
            notFoundContent="输入关键词搜索课程"
            options={courseOptions}
            maxTagCount="responsive"
          />
          <div>
            <div style={{ marginBottom: 8, color: '#5B6B80' }}>课程类型</div>
            <Radio.Group
              value={form.access_type}
              onChange={(e) => setForm((prev) => ({ ...prev, access_type: e.target.value as CourseAccessType }))}
              options={accessTypeOptions}
              optionType="button"
            />
          </div>

          {form.access_type === 'paid' && (
            <>
              <div>
                <div style={{ marginBottom: 8, color: '#5B6B80' }}>收费方式</div>
                <Radio.Group
                  value={form.sale_type}
                  onChange={(e) => setForm((prev) => ({ ...prev, sale_type: e.target.value as 'points' | 'cash' }))}
                  options={[{ value: 'cash', label: '现金' }, { value: 'points', label: '积分' }]}
                  optionType="button"
                />
              </div>
              {form.sale_type === 'cash' ? (
                <Input addonBefore="现金价格（元）" value={form.priceYuan} onChange={(e) => setForm((prev) => ({ ...prev, priceYuan: e.target.value }))} />
              ) : (
                <Input addonBefore="积分价格" value={form.points} onChange={(e) => setForm((prev) => ({ ...prev, points: e.target.value }))} />
              )}
            </>
          )}

          {form.access_type === 'permission' && (
            <div>
              <div style={{ marginBottom: 8, color: '#5B6B80' }}>准入条件（满足任意一项即可报名）</div>
              <Checkbox.Group
                value={form.access_rules}
                options={accessRuleOptions}
                onChange={(values) => setForm((prev) => ({ ...prev, access_rules: values as string[] }))}
              />
            </div>
          )}

          <div style={{ fontSize: 12, color: '#8c8c8c' }}>
            课程包由多门已发布课程组成；报名成功后自动解锁包内全部课程。
          </div>
        </div>
      </Modal>
    </div>
  )
}