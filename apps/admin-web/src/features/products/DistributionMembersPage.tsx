import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Drawer, Form, Input, Select, Space, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import {
  getAdminDistributionDistributor,
  listAdminDistributionDistributors,
  listAdminDistributionLevels,
  updateAdminDistributionDistributor,
  type AdminDistributionDistributor,
  type AdminDistributionDistributorDetail,
  type AdminDistributionLevel,
} from '../../api/admin'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const fmtYuan = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  active: { tone: 'green', label: '生效中' },
  disabled: { tone: 'red', label: '已停用' },
  expired: { tone: 'gray', label: '已过期' },
}

export function DistributionMembersPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('')
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<AdminDistributionDistributor[]>([])
  const [levels, setLevels] = useState<AdminDistributionLevel[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [detail, setDetail] = useState<AdminDistributionDistributorDetail | null>(null)
  const [saving, setSaving] = useState(false)
  const [form] = Form.useForm<{ level_code?: string; parent_user_id?: string; status?: 'active' | 'disabled'; reason: string }>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminDistributionDistributors({
        status: status ? (status as 'active' | 'disabled' | 'expired') : undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('分销员列表加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listAdminDistributionLevels().then((r) => setLevels(r.items)).catch(() => setLevels([]))
  }, [])

  const openDetail = async (row: AdminDistributionDistributor) => {
    try {
      const result = await getAdminDistributionDistributor(row.id)
      setDetail(result)
      form.setFieldsValue({
        level_code: result.level_code,
        parent_user_id: result.parent_user_id ?? undefined,
        status: result.status === 'disabled' ? 'disabled' : 'active',
        reason: '',
      })
    } catch {
      messageApi.error('分销员详情加载失败。')
    }
  }

  const save = async (values: { level_code?: string; parent_user_id?: string; status?: 'active' | 'disabled'; reason: string }) => {
    if (!detail) return
    setSaving(true)
    try {
      await updateAdminDistributionDistributor(detail.id, {
        level_code: values.level_code || undefined,
        parent_user_id: values.parent_user_id ? values.parent_user_id.trim() : null,
        status: values.status,
        reason: values.reason.trim(),
      })
      messageApi.success('分销员已更新。')
      await openDetail(detail)
      await load()
    } catch {
      messageApi.error('更新失败，请检查上级用户 ID 与等级后重试。')
    } finally {
      setSaving(false)
    }
  }

  const columns: ColumnsType<AdminDistributionDistributor> = [
    {
      title: '分销员',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.user?.nickname ?? '—'}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.user?.id ?? '—'}</div>
        </div>
      ),
    },
    { title: '等级', width: 90, dataIndex: 'level_code' },
    { title: '邀请码', width: 110, dataIndex: 'invite_code' },
    { title: '累计佣金', width: 120, render: (_, r) => fmtYuan(r.total_commission_amount) },
    { title: '成交单数', width: 100, dataIndex: 'total_order_count' },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '有效期至', width: 170, render: (_, r) => (r.expires_at ? fmtTime(r.expires_at) : '永久') },
    {
      title: '操作',
      width: 100,
      render: (_, r) => <Links items={[{ label: '查看', onClick: () => void openDetail(r) }]} />,
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="分销员管理" extra={<Button onClick={() => void load()}>刷新</Button>} />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || undefined}
          onChange={(v) => { setStatus(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部状态"
          style={{ minWidth: 130 }}
          options={[
            { value: 'active', label: '生效中' },
            { value: 'disabled', label: '已停用' },
            { value: 'expired', label: '已过期' },
          ]}
        />
        <Input.Search
          placeholder="昵称 / 用户 ID / 邀请码"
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

      <Drawer title="分销员详情" width={640} open={!!detail} onClose={() => setDetail(null)}>
        {detail && (
          <Space direction="vertical" size={16} style={{ width: '100%' }}>
            <Descriptions
              column={2}
              size="small"
              bordered
              items={[
                { key: 'user', label: '昵称', children: detail.user?.nickname ?? '—' },
                { key: 'uid', label: '用户 ID', children: detail.user?.id ?? '—' },
                { key: 'level', label: '等级', children: detail.level_code },
                { key: 'invite', label: '邀请码', children: detail.invite_code },
                { key: 'parent', label: '上级用户 ID', children: detail.parent_user_id ?? '无' },
                { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
                { key: 'total', label: '累计佣金', children: fmtYuan(detail.total_commission_amount) },
                { key: 'orders', label: '成交单数', children: detail.total_order_count },
              ]}
            />

            <Form form={form} layout="vertical" onFinish={save}>
              <Form.Item name="level_code" label="分销等级">
                <Select
                  allowClear
                  placeholder="不修改"
                  options={levels.map((level) => ({ value: level.code, label: `${level.name}（系数 ${level.coefficient}）` }))}
                />
              </Form.Item>
              <Form.Item name="parent_user_id" label="上级用户 ID" extra="留空并保存表示解除上级绑定">
                <Input placeholder="填写上级的用户 public_id" allowClear />
              </Form.Item>
              <Form.Item name="status" label="状态">
                <Select
                  options={[
                    { value: 'active', label: '生效中' },
                    { value: 'disabled', label: '已停用' },
                  ]}
                />
              </Form.Item>
              <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的操作原因' }]}>
                <Input.TextArea rows={2} placeholder="写入审计日志" />
              </Form.Item>
              <Button type="primary" htmlType="submit" loading={saving}>保存调整</Button>
            </Form>

            <div>
              <h4 style={{ marginBottom: 8 }}>直属下级（{detail.downline.length}）</h4>
              <Table
                rowKey="id"
                size="small"
                pagination={false}
                dataSource={detail.downline}
                columns={[
                  { title: '昵称', render: (_: unknown, r: AdminDistributionDistributor) => r.user?.nickname ?? '—' },
                  { title: '等级', dataIndex: 'level_code', width: 90 },
                  { title: '累计佣金', width: 120, render: (_: unknown, r: AdminDistributionDistributor) => fmtYuan(r.total_commission_amount) },
                  { title: '状态', width: 100, render: (_: unknown, r: AdminDistributionDistributor) => statusPills[r.status]?.label ?? r.status },
                ]}
              />
            </div>
          </Space>
        )}
      </Drawer>
    </div>
  )
}
