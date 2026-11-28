import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Form, Input, Modal, Select, Table, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { listCourseApplications, reviewCourseApplication, type CourseApplicationRow } from '../../api/course'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const roleLabel: Record<string, string> = { tutor: '导师', class_teacher: '班主任' }
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  pending: { tone: 'orange', label: '待审核' },
  approved: { tone: 'green', label: '已通过' },
  rejected: { tone: 'red', label: '已驳回' },
}

export function CourseApplicationPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [role, setRole] = useState('')
  const [status, setStatus] = useState('pending')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<CourseApplicationRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<CourseApplicationRow | null>(null)
  const [rejectTarget, setRejectTarget] = useState<CourseApplicationRow | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [rejectForm] = Form.useForm<{ remark: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCourseApplications({
        role: role || undefined,
        status: status || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('认证申请加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [role, status, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const approve = (row: CourseApplicationRow) => {
    Modal.confirm({
      title: `通过「${row.real_name}」的${roleLabel[row.role]}认证？`,
      content: '通过后有效期为 1 年，导师将自动开通建课权限。',
      okText: '确认通过',
      cancelText: '取消',
      onOk: async () => {
        try {
          await reviewCourseApplication(row.id, { decision: 'approve' })
          messageApi.success('已通过认证。')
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
      await reviewCourseApplication(rejectTarget.id, { decision: 'reject', remark: values.remark.trim() })
      messageApi.success('已驳回该申请。')
      setRejectTarget(null)
      setDetail(null)
      await load()
    } catch {
      messageApi.error('驳回失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const columns: ColumnsType<CourseApplicationRow> = [
    {
      title: '申请人',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.real_name}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.user?.nickname ?? '—'}</div>
        </div>
      ),
    },
    { title: '申请身份', width: 100, render: (_, r) => roleLabel[r.role] ?? r.role },
    { title: '身份类型', width: 120, dataIndex: 'identity_type' },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '提交时间', width: 170, render: (_, r) => fmtTime(r.created_at) },
    { title: '有效期至', width: 170, render: (_, r) => fmtTime(r.expires_at) },
    {
      title: '操作',
      width: 190,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => setDetail(r) },
          r.status === 'pending' && { label: '通过', onClick: () => approve(r) },
          r.status === 'pending' && { label: '驳回', danger: true, onClick: () => { rejectForm.resetFields(); setRejectTarget(r) } },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="认证审核" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || undefined}
          onChange={(v) => { setStatus(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部状态"
          style={{ minWidth: 130 }}
          options={[
            { value: 'pending', label: '待审核' },
            { value: 'approved', label: '已通过' },
            { value: 'rejected', label: '已驳回' },
          ]}
        />
        <Select
          value={role || undefined}
          onChange={(v) => { setRole(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部身份"
          style={{ minWidth: 130 }}
          options={[
            { value: 'tutor', label: '导师' },
            { value: 'class_teacher', label: '班主任' },
          ]}
        />
        <Input.Search
          placeholder="姓名 / 昵称"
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

      <Modal title="认证申请详情" open={!!detail} width={620} onCancel={() => setDetail(null)}
        footer={detail ? (
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            {detail.status === 'pending' && (
              <>
                <Button danger onClick={() => { rejectForm.resetFields(); setRejectTarget(detail) }}>驳回</Button>
                <Button type="primary" onClick={() => approve(detail)}>通过</Button>
              </>
            )}
            <Button onClick={() => setDetail(null)}>关闭</Button>
          </div>
        ) : null}
      >
        {detail && (
          <Descriptions
            column={1}
            size="small"
            bordered
            items={[
              { key: 'name', label: '真实姓名', children: detail.real_name },
              { key: 'user', label: '用户', children: detail.user?.nickname ?? '—' },
              { key: 'role', label: '申请身份', children: roleLabel[detail.role] ?? detail.role },
              { key: 'identity', label: '身份类型', children: detail.identity_type },
              {
                key: 'materials',
                label: '资质材料',
                children: (
                  <div>
                    {detail.materials.length === 0 && '—'}
                    {detail.materials.map((item, index) => (
                      <div key={index} style={{ marginBottom: 4 }}>
                        {/^https?:\/\//.test(item)
                          ? <Typography.Link href={item} target="_blank">{item}</Typography.Link>
                          : item}
                      </div>
                    ))}
                  </div>
                ),
              },
              { key: 'intro', label: '简介 / 计划', children: detail.intro || '—' },
              { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
              ...(detail.review_remark ? [{ key: 'remark', label: '审核备注', children: detail.review_remark }] : []),
              { key: 'created', label: '提交时间', children: fmtTime(detail.created_at) },
              { key: 'expires', label: '有效期至', children: fmtTime(detail.expires_at) },
            ]}
          />
        )}
      </Modal>

      <Modal
        title="驳回认证申请"
        open={!!rejectTarget}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        confirmLoading={submitting}
        okText="确认驳回"
        cancelText="取消"
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>申请人：{rejectTarget?.real_name}</p>
        <Form form={rejectForm} layout="vertical" onFinish={submitReject}>
          <Form.Item name="remark" label="驳回原因" rules={[{ required: true, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} placeholder="将展示给申请人" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
