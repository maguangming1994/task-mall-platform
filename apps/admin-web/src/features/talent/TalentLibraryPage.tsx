import { useCallback, useEffect, useState } from 'react'
import { Button, Descriptions, Input, InputNumber, Modal, Select, Table, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { downloadTalentProfilesCsv, getTalentMeta, getTalentReport, listTalentProfiles, updateTalentProfileStatus, type TalentOption, type TalentProfileRow, type TalentReport } from '../../api/talent'
import { Links, PageHead, Pill, type PillTone } from '../../components/xq'

const fmtTime = (v?: string | null) => (v ? new Date(v).toLocaleString('zh-CN', { hour12: false }) : '—')
const statusPills: Record<string, { tone: PillTone; label: string }> = {
  active: { tone: 'green', label: '正常' },
  suspended: { tone: 'red', label: '已停用' },
}

export function TalentLibraryPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [status, setStatus] = useState('')
  const [platformCode, setPlatformCode] = useState('')
  const [typeCode, setTypeCode] = useState('')
  const [minFollowers, setMinFollowers] = useState<number | null>(null)
  const [keyword, setKeyword] = useState('')
  const [debouncedKeyword, flushKeyword] = useDebouncedValue(keyword, 400)
  const [items, setItems] = useState<TalentProfileRow[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [platforms, setPlatforms] = useState<TalentOption[]>([])
  const [types, setTypes] = useState<TalentOption[]>([])
  const [detail, setDetail] = useState<TalentProfileRow | null>(null)
  const [report, setReport] = useState<TalentReport | null>(null)
  const [exporting, setExporting] = useState(false)

  const loadReport = useCallback(async () => {
    try {
      setReport(await getTalentReport())
    } catch {
      setReport(null)
    }
  }, [])

  useEffect(() => { void loadReport() }, [loadReport])

  const exportCsv = async () => {
    setExporting(true)
    try {
      await downloadTalentProfilesCsv({
        status: status || undefined,
        platform_code: platformCode || undefined,
        type_code: typeCode || undefined,
        min_followers: minFollowers ?? undefined,
        keyword: debouncedKeyword.trim() || undefined,
      })
      messageApi.success('导出已开始下载。')
    } catch {
      messageApi.error('导出失败，请稍后重试。')
    } finally {
      setExporting(false)
    }
  }

  useEffect(() => {
    getTalentMeta()
      .then((result) => { setPlatforms(result.platforms); setTypes(result.types) })
      .catch(() => { setPlatforms([]); setTypes([]) })
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTalentProfiles({
        status: status || undefined,
        platform_code: platformCode || undefined,
        type_code: typeCode || undefined,
        min_followers: minFollowers ?? undefined,
        keyword: debouncedKeyword.trim() || undefined,
        page,
        page_size: 10,
      })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch {
      messageApi.error('达人库加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [status, platformCode, typeCode, minFollowers, debouncedKeyword, page, messageApi])

  useEffect(() => { void load() }, [load])

  const changeStatus = (row: TalentProfileRow, next: 'active' | 'suspended') => {
    Modal.confirm({
      title: next === 'suspended' ? `停用达人「${row.display_name}」？` : `恢复达人「${row.display_name}」？`,
      content: next === 'suspended' ? '停用后达人标识不再展示，达人专属任务不可见也不可领取，且不可再创建结算。' : '恢复后达人标识与达人专属任务资格同步还原，可继续参与合作结算。',
      okText: next === 'suspended' ? '确认停用' : '确认恢复',
      cancelText: '取消',
      okButtonProps: next === 'suspended' ? { danger: true } : undefined,
      onOk: async () => {
        try {
          await updateTalentProfileStatus(row.id, next)
          messageApi.success(next === 'suspended' ? '已停用。' : '已恢复。')
          setDetail(null)
          await Promise.all([load(), loadReport()])
        } catch {
          messageApi.error('操作失败，请稍后重试。')
        }
      },
    })
  }

  const columns: ColumnsType<TalentProfileRow> = [
    {
      title: '达人',
      render: (_, r) => (
        <div>
          <div style={{ fontWeight: 600 }}>{r.display_name}</div>
          <div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.user?.nickname ?? '未绑定平台用户'}</div>
        </div>
      ),
    },
    { title: '主营平台', width: 110, render: (_, r) => r.primary_platform_name ?? r.primary_platform_code },
    { title: '类型', render: (_, r) => r.types.map((item) => item.name).join(' / ') || '—' },
    {
      title: '等级',
      width: 130,
      render: (_, r) => r.level_code
        ? <div><div style={{ fontWeight: 600 }}>{r.level_code.replace('L', 'Lv.')} {r.level_name ?? ''}</div><div style={{ color: '#8c8c8c', fontSize: 12 }}>{r.growth_score ?? 0} 成长分</div></div>
        : '—',
    },
    { title: '账号数', width: 90, render: (_, r) => r.accounts.length },
    { title: '粉丝合计', width: 110, render: (_, r) => r.follower_count.toLocaleString() },
    {
      title: '状态',
      width: 100,
      render: (_, r) => {
        const p = statusPills[r.status] ?? { tone: 'gray' as PillTone, label: r.status }
        return <Pill tone={p.tone}>{p.label}</Pill>
      },
    },
    { title: '入驻时间', width: 170, render: (_, r) => fmtTime(r.approved_at ?? r.created_at) },
    {
      title: '操作',
      width: 170,
      render: (_, r) => (
        <Links items={[
          { label: '查看', onClick: () => setDetail(r) },
          r.status === 'active'
            ? { label: '停用', danger: true, onClick: () => changeStatus(r, 'suspended') }
            : { label: '恢复', onClick: () => changeStatus(r, 'active') },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead title="达人库" extra={<div style={{ display: 'flex', gap: 8 }}>
        <Button onClick={() => void load()}>刷新</Button>
        <Button loading={exporting} onClick={() => void exportCsv()}>导出 CSV</Button>
      </div>} />

      {report && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 16 }}>
          {[
            { label: '达人总数', value: report.total_profiles.toLocaleString() },
            { label: '正常达人', value: report.active_profiles.toLocaleString() },
            { label: '本月新增', value: report.new_this_month.toLocaleString() },
            { label: '粉丝总量', value: report.total_followers.toLocaleString() },
            { label: '待审核申请', value: report.pending_applications.toLocaleString() },
            { label: '待处理结算', value: report.pending_settlements.toLocaleString() },
            { label: '累计已结算', value: `¥${(report.credited_amount_cents / 100).toFixed(2)}` },
          ].map((item) => (
            <div key={item.label} className="xq-card" style={{ padding: '14px 16px' }}>
              <div style={{ fontSize: 12, color: '#8c8c8c' }}>{item.label}</div>
              <div style={{ marginTop: 6, fontSize: 22, fontWeight: 700 }}>{item.value}</div>
            </div>
          ))}
        </div>
      )}

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={status || undefined}
          onChange={(v) => { setStatus(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部状态"
          style={{ minWidth: 120 }}
          options={[
            { value: 'active', label: '正常' },
            { value: 'suspended', label: '已停用' },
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
        <Select
          value={typeCode || undefined}
          onChange={(v) => { setTypeCode(v ?? ''); setPage(1) }}
          allowClear
          placeholder="全部类型"
          style={{ minWidth: 140 }}
          options={types.map((item) => ({ value: item.code, label: item.name }))}
        />
        <InputNumber
          min={0}
          value={minFollowers ?? undefined}
          onChange={(v) => { setMinFollowers(typeof v === 'number' ? v : null); setPage(1) }}
          placeholder="最低粉丝"
          style={{ width: 130 }}
        />
        <Input.Search
          placeholder="达人 / 用户 / 账号 ID"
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

      <Modal title="达人详情" open={!!detail} width={760} onCancel={() => setDetail(null)}
        footer={detail ? (
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            {detail.status === 'active'
              ? <Button danger onClick={() => changeStatus(detail, 'suspended')}>停用达人</Button>
              : <Button type="primary" onClick={() => changeStatus(detail, 'active')}>恢复达人</Button>}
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
                { key: 'name', label: '达人昵称', children: detail.display_name },
                { key: 'user', label: '平台用户', children: detail.user?.nickname ?? '—' },
                { key: 'platform', label: '主营平台', children: detail.primary_platform_name ?? detail.primary_platform_code },
                { key: 'status', label: '状态', children: statusPills[detail.status]?.label ?? detail.status },
                { key: 'types', label: '达人类型', children: detail.types.map((item) => item.name).join(' / ') || '—' },
                { key: 'level', label: '成长等级', children: detail.level_code ? `${detail.level_code.replace('L', 'Lv.')} ${detail.level_name ?? ''} · ${detail.growth_score ?? 0} 分` : '—' },
                { key: 'growth', label: '接单 / 累计播放 / 累计浏览', children: `${detail.accepted_task_count ?? 0} / ${(detail.total_play_count ?? 0).toLocaleString()} / ${(detail.total_view_count ?? 0).toLocaleString()}` },
                { key: 'followers', label: '粉丝 / 点赞 / 收藏', children: `${detail.follower_count} / ${detail.like_count} / ${detail.collect_count}` },
                { key: 'wechat', label: '达人微信', children: detail.wechat || '—' },
                { key: 'phone', label: '手机号', children: detail.phone || '—' },
                { key: 'intro', label: '个人简介', span: 2, children: detail.intro || '—' },
                { key: 'approved', label: '入驻时间', children: fmtTime(detail.approved_at) },
              ]}
            />

            <div style={{ marginTop: 16, fontWeight: 600 }}>平台账号</div>
            <Table
              rowKey="id"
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
    </div>
  )
}