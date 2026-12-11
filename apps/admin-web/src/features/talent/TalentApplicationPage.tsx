import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Form, Input, Modal, Select, Table, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { getTalentMeta, listTalentApplications, reviewTalentApplication, type TalentApplicationRow, type TalentOption } from '../../api/talent'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'
import { OperationLogDrawer } from '../../components/OperationLogDrawer'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  pending: { tone: 'orange', label: '待审核' },
  approved: { tone: 'green', label: '已通过' },
  rejected: { tone: 'red', label: '已驳回' },
  withdrawn: { tone: 'gray', label: '已撤回' },
}

export function TalentApplicationPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('pending')
  const [platformCode, setPlatformCode] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<TalentApplicationRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [platforms, setPlatforms] = useState<TalentOption[]>([])
  const [detail, setDetail] = useState<TalentApplicationRow | null>(null)
  const [rejectTarget, setRejectTarget] = useState<TalentApplicationRow | null>(null)
  const [logTarget, setLogTarget] = useState<TalentApplicationRow | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [rejectForm] = Form.useForm<{ remark: string }>()

  useEffect(() => {
    getTalentMeta().then((result) => setPlatforms(result.platforms)).catch(() => setPlatforms([]))
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentApplications({
        status: status || undefined,
        platform_code: platformCode || undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('达人申请加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, platformCode, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const approve = (row: TalentApplicationRow) => {
    Modal.confirm({
      title: `通过「${row.nickname}」的达人入驻申请？`,
      content: '通过后将生成达人主档与平台账号，并立即授予达人身份。',
      okText: '确认通过',
      cancelText: '取消',
      onOk: async () => {
        try {
          await reviewTalentApplication(row.id, { decision: 'approve' })
          messageApi.success('已通过入驻申请。')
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
      await reviewTalentApplication(rejectTarget.id, { decision: 'reject', remark: values.remark.trim() })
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

  const columns: ColumnsType<TalentApplicationRow> = [
    {
      title: '达人 / 申请人',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.nickname}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.user?.nickname ?? '—'}</div>
        </div>
      ),
    },
    { title: '主营平台', width: 110, render: (_, r) => r.primary_platform_name ?? r.primary_platform_code },
    {
      title: '达人类型',
      render: (_, r) => r.talent_types.map((item) => item.name).join(' / ') || '—',
    },
    { title: '账号数', width: 90, render: (_, r) => r.accounts.length },
    {
      title: '粉丝合计',
      width: 110,
      render: (_, r) => r.accounts.reduce((sum, item) => sum + item.follower_count, 0).toLocaleString(),
    },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '提交时间', width: 170, render: (_, r) => fmtTime(r.created_at) },
    {
      title: '操作',
      width: 190,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => setDetail(r) },
          { label: '日志', onClick: () => setLogTarget(r) },
          r.status === 'pending' && { label: '通过', onClick: () => approve(r) },
          r.status === 'pending' && { label: '驳回', danger: true, onClick: () => { rejectForm.resetFields(); setRejectTarget(r) } },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="达人入驻审核" extra={<Button onClick={() => void load()}>刷新</Button>} />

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
          value={platformCode || undefined}
          onChange={(v) => { setPlatformCode(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部平台"
          style={{ minWidth: 140 }}
          options={platforms.map((item) => ({ value: item.code, label: item.name }))}
        />
        <Input.Search
          placeholder="达人昵称 / 用户昵称"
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

      <Modal title="达人入驻申请详情" open={!!detail} width={760} onCancel={() => setDetail(null)}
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
          <>
            <Descriptions
              column={2}
              size="small"
              bordered
              items={[
                { key: 'nickname', label: '达人昵称', children: detail.nickname },
                { key: 'user', label: '平台用户', children: detail.user?.nickname ?? '—' },
                { key: 'platform', label: '主营平台', children: detail.primary_platform_name ?? detail.primary_platform_code },
                { key: 'gender', label: '性别', children: detail.gender },
                { key: 'types', label: '达人类型', children: detail.talent_types.map((item) => item.name).join(' / ') || '—' },
                { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
                { key: 'wechat', label: '达人微信', children: detail.wechat || '—' },
                { key: 'phone', label: '手机号', children: (
                  <span>
                    {detail.phone || '—'}
                    {detail.phone_verified ? <Pill tone="green">已验证</Pill> : <Pill tone="orange">未验证</Pill>}
                  </span>
                ) },
                { key: 'intro', label: '个人简介', span: 2, children: detail.intro || '—' },
                {
                  key: 'materials',
                  label: '资质材料',
                  span: 2,
                  children: detail.materials.length === 0 ? '—' : detail.materials.map((item, index) => (
                    <div key={index} style={{ marginBottom: 4 }}>
                      {/^https?:\/\//.test(item)
                        ? <Typography.Link href={item} target="_blank">{item}</Typography.Link>
                        : item}
                    </div>
                  )),
                },
                ...(detail.review_remark ? [{ key: 'remark', label: '审核备注', span: 2, children: detail.review_remark }] : []),
                { key: 'created', label: '提交时间', children: fmtTime(detail.created_at) },
              ]}
            />

            <div style={{ marginTop: 16, fontWeight: 600 }}>平台账号</div>
            <Table
              rowKey={(row) => `${row.platform_code}-${row.account_id}`}
              size="small"
              style={{ marginTop: 8 }}
              pagination={false}
              dataSource={detail.accounts}
              columns={[
                { title: '平台', dataIndex: 'platform_name', width: 100 },
                { title: '达人 ID', dataIndex: 'account_id' },
                { title: '账号昵称', dataIndex: 'account_nickname' },
                { title: '粉丝', dataIndex: 'follower_count', width: 90 },
                { title: '点赞', dataIndex: 'like_count', width: 90 },
                { title: '收藏', dataIndex: 'collect_count', width: 90 },
                {
                  title: '主页',
                  width: 80,
                  render: (_, row) => row.homepage_url
                    ? <Typography.Link href={row.homepage_url} target="_blank">打开</Typography.Link>
                    : '—',
                },
              ]}
            />
          </>
        )}
      </Modal>

      <Modal
        title="驳回达人申请"
        open={!!rejectTarget}
        onCancel={() => setRejectTarget(null)}
        onOk={() => rejectForm.submit()}
        confirmLoading={submitting}
        okText="确认驳回"
        cancelText="取消"
      >
        <p style={{ color: '#6b7280', fontSize: 13 }}>申请人：{rejectTarget?.nickname}</p>
        <Form form={rejectForm} layout="vertical" onFinish={submitReject}>
          <Form.Item name="remark" label="驳回原因" rules={[{ required: true, message: '请填写驳回原因' }]}>
            <Input.TextArea rows={3} placeholder="将展示给申请人" />
          </Form.Item>
        </Form>
      </Modal>

      <OperationLogDrawer
        open={!!logTarget}
        onClose={() => setLogTarget(null)}
        subjectType="talent_application"
        subjectId={logTarget?.id}
        title="达人入驻审核日志"
      />
    </div>
  )
}