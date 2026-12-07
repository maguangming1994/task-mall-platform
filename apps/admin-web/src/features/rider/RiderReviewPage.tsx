import { CheckCircleOutlined, CloseCircleOutlined, ReloadOutlined } from '@ant-design/icons'
import { Button, Card, Input, Modal, Popconfirm, Select, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { adminRequestBlob, listDecorationCampuses } from '../../api/admin'
import {
  listRiderApplications,
  reviewRiderApplication,
  type RiderApplicationRow,
  type RiderStatus,
} from '../../api/campusServices'

interface CampusOption { id: number; name: string }

const statusMeta: Record<RiderStatus, { label: string; color: string }> = {
  pending: { label: '待审核', color: 'orange' },
  approved: { label: '已通过', color: 'green' },
  rejected: { label: '已驳回', color: 'red' },
}

export function RiderReviewPage() {
  const [items, setItems] = useState<RiderApplicationRow[]>([])
  const [counts, setCounts] = useState<Record<RiderStatus, number>>({ pending: 0, approved: 0, rejected: 0 })
  const [campuses, setCampuses] = useState<CampusOption[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [status, setStatus] = useState<RiderStatus | ''>('pending')
  const [campusId, setCampusId] = useState<number | undefined>()
  const [rejecting, setRejecting] = useState<RiderApplicationRow | null>(null)
  const [rejectNote, setRejectNote] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listRiderApplications({
        keyword: keyword.trim() || undefined,
        status: status || undefined,
        campus_id: campusId,
      })
      setItems(result.items)
      setCounts(result.counts)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '骑手申请加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, status, campusId, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listDecorationCampuses({ limit: 200 }).then((result) => setCampuses(result.items)).catch(() => setCampuses([]))
  }, [])

  const openFile = async (row: RiderApplicationRow, side: 'front' | 'back' | 'student') => {
    try {
      const blob = await adminRequestBlob(`/admin/rider-applications/${encodeURIComponent(row.id)}/files/${side}`)
      const url = URL.createObjectURL(blob)
      window.open(url, '_blank', 'noopener,noreferrer')
      window.setTimeout(() => URL.revokeObjectURL(url), 60_000)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '证件材料加载失败。')
    }
  }

  const approve = async (row: RiderApplicationRow) => {
    try {
      await reviewRiderApplication(row.id, 'approve', '资料齐全，审核通过。')
      messageApi.success('已通过骑手认证')
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '审核失败。')
    }
  }

  const submitReject = async () => {
    if (rejecting === null) return
    if (!rejectNote.trim()) {
      messageApi.warning('驳回时必须填写原因')
      return
    }
    setSubmitting(true)
    try {
      await reviewRiderApplication(rejecting.id, 'reject', rejectNote.trim())
      messageApi.success('已驳回申请')
      setRejecting(null)
      setRejectNote('')
      await load()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '审核失败。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <Card>
      {contextHolder}
      <Space direction="vertical" size="large" style={{ width: '100%' }}>
        <Space wrap>
          <Typography.Title level={4} style={{ margin: 0 }}>校园骑手认证</Typography.Title>
          <Tag color="orange">待审核 {counts.pending}</Tag>
          <Tag color="green">已通过 {counts.approved}</Tag>
          <Tag color="red">已驳回 {counts.rejected}</Tag>
          <Input.Search allowClear placeholder="搜索姓名 / 学号 / 手机号" style={{ width: 240 }} value={keyword} onChange={(e) => setKeyword(e.target.value)} onSearch={() => void load()} />
          <Select
            allowClear
            placeholder="全部状态"
            style={{ width: 140 }}
            value={status || undefined}
            onChange={(value) => setStatus((value ?? '') as RiderStatus | '')}
            options={Object.entries(statusMeta).map(([value, meta]) => ({ value, label: meta.label }))}
          />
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
          <Button icon={<ReloadOutlined />} onClick={() => void load()}>刷新</Button>
        </Space>

        <Table
          rowKey="id"
          loading={loading}
          dataSource={items}
          pagination={{ pageSize: 20, showSizeChanger: false }}
          scroll={{ x: 1200 }}
          columns={[
            {
              title: '申请人', width: 160,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text strong>{row.user?.nickname || '同学'}</Typography.Text>
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.campus?.name || '未绑定校区'}</Typography.Text>
                </Space>
              ),
            },
            {
              title: '实名信息', width: 180,
              render: (_: unknown, row) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text>{row.real_name}</Typography.Text>
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>学号 {row.student_no}</Typography.Text>
                </Space>
              ),
            },
            { title: '手机号', dataIndex: 'phone', width: 130 },
            { title: '证件号', dataIndex: 'id_card_no', width: 190 },
            {
              title: '证件材料', width: 240,
              render: (_: unknown, row) => (
                <Space size="small" wrap>
                  <Button size="small" onClick={() => void openFile(row, 'front')}>身份证正面</Button>
                  <Button size="small" onClick={() => void openFile(row, 'back')}>身份证反面</Button>
                  {row.student_card_url ? <Button size="small" onClick={() => void openFile(row, 'student')}>学生证</Button> : null}
                </Space>
              ),
            },
            {
              title: '状态', dataIndex: 'status', width: 100,
              render: (value: RiderStatus) => <Tag color={statusMeta[value]?.color}>{statusMeta[value]?.label ?? value}</Tag>,
            },
            {
              title: '审核说明', dataIndex: 'review_note', width: 200, ellipsis: true,
              render: (value: string | null) => value || '-',
            },
            { title: '提交时间', dataIndex: 'created_at', width: 170 },
            {
              title: '操作', width: 170, fixed: 'right',
              render: (_: unknown, row) => (
                row.status === 'pending' ? (
                  <Space>
                    <Popconfirm title="确认通过该骑手认证？" onConfirm={() => void approve(row)}>
                      <Button size="small" type="primary" icon={<CheckCircleOutlined />}>通过</Button>
                    </Popconfirm>
                    <Button size="small" danger icon={<CloseCircleOutlined />} onClick={() => { setRejecting(row); setRejectNote('') }}>驳回</Button>
                  </Space>
                ) : <Typography.Text type="secondary">-</Typography.Text>
              ),
            },
          ]}
        />
      </Space>

      <Modal
        open={rejecting !== null}
        title={`驳回骑手认证 · ${rejecting?.real_name ?? ''}`}
        onCancel={() => setRejecting(null)}
        onOk={() => void submitReject()}
        confirmLoading={submitting}
        okText="确认驳回"
        okButtonProps={{ danger: true }}
      >
        <Input.TextArea
          rows={4}
          maxLength={255}
          value={rejectNote}
          onChange={(e) => setRejectNote(e.target.value)}
          placeholder="请填写驳回原因，用户会在申请页看到该说明。"
        />
      </Modal>
    </Card>
  )
}