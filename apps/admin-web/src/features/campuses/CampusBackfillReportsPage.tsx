import { ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  listCampusBackfillReports,
  type CampusBackfillReport,
} from '../../api/admin'
import { PageHead, Pill, StatCard } from '../../components/xq'

interface BackfillRow {
  key: string
  category: string
  pending: number
  method: string
  status: '可执行' | '待复核'
}

function reportRows(report: CampusBackfillReport): BackfillRow[] {
  const rows: BackfillRow[] = []
  if (report.users && !report.users.error) {
    rows.push(
      { key: 'users-inferred', category: '用户 → 历史推断', pending: report.users.inferred ?? 0, method: '取最近订单 / 地址 / 发布内容所属校区', status: '可执行' },
      { key: 'users-default', category: '用户 → 兜底默认校', pending: report.users.to_default ?? 0, method: '挂 default-campus 并标记', status: '可执行' },
    )
  }
  if (report.ugc) {
    rows.push(
      { key: 'ugc-posts', category: '社区帖子 NULL', pending: report.ugc.posts_null, method: '继承作者校区', status: '可执行' },
      { key: 'ugc-items', category: '闲置物品 NULL', pending: report.ugc.items_null, method: '继承作者校区', status: '可执行' },
      { key: 'ugc-activities', category: '社区活动 NULL', pending: report.ugc.activities_null, method: '继承作者校区', status: '可执行' },
      { key: 'ugc-conflicts', category: 'UGC 归属冲突', pending: report.ugc.conflicts, method: '不改数据 · 人工复核', status: '待复核' },
    )
  }
  if (report.tasks) {
    rows.push({
      key: 'tasks',
      category: 'NULL 任务',
      pending: report.tasks.total_null,
      method: `投放 ${report.tasks.platform_wide} / 回填 ${report.tasks.campus_backfill} / 下线 ${report.tasks.to_draft}`,
      status: '可执行',
    })
  }
  if (report.redundant) {
    rows.push(
      { key: 'orders', category: '闲置订单冗余校区', pending: report.redundant.second_hand_orders, method: '继承商品校区', status: '可执行' },
      { key: 'conversations', category: '会话冗余校区', pending: report.redundant.chat_conversations, method: '继承商品校区', status: '可执行' },
    )
  }
  return rows
}

export function CampusBackfillReportsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [loading, setLoading] = useState(false)
  const [reports, setReports] = useState<CampusBackfillReport[]>([])
  const [selected, setSelected] = useState<CampusBackfillReport | null>(null)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCampusBackfillReports()
      setReports(result.items)
      setSelected((current) => result.items.find((item) => item.batch === current?.batch) ?? result.items[0] ?? null)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '回填报告加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const exportReport = () => {
    if (!selected) return
    const blob = new Blob([JSON.stringify(selected, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `campus-backfill-${selected.batch}.json`
    link.click()
    URL.revokeObjectURL(url)
  }

  const ugcPending = selected?.ugc
    ? selected.ugc.posts_null + selected.ugc.items_null + selected.ugc.activities_null
    : null
  const rows = selected ? reportRows(selected) : []

  return (
    <>
      {contextHolder}
      <PageHead title="校区归属回填" extra={<Button icon={<ReloadOutlined />} loading={loading} onClick={() => void load()}>刷新报告</Button>} />
      <Alert
        showIcon
        type="info"
        style={{ marginBottom: 16 }}
        message="回填报告由服务器执行 php artisan campus:backfill 后生成；页面只读展示最近批次与校验结果，不会直接修改数据。"
      />
      <Card bordered={false} title="报告批次" styles={{ body: { paddingTop: 8 } }}>
        <Table
          rowKey="batch"
          size="small"
          loading={loading}
          dataSource={reports}
          pagination={false}
          locale={{ emptyText: '暂无回填报告，请先在服务器执行 campus:backfill 命令。' }}
          onRow={(item) => ({ onClick: () => setSelected(item), style: { cursor: 'pointer' } })}
          rowClassName={(item) => item.batch === selected?.batch ? 'ant-table-row-selected' : ''}
          columns={[
            { title: '批次', dataIndex: 'batch', render: (value: string, item: CampusBackfillReport) => <Space><strong>{value}</strong>{item.batch === selected?.batch && <Tag color="blue">当前查看</Tag>}</Space> },
            { title: '模式', dataIndex: 'dry_run', width: 100, render: (value: boolean) => value ? <Tag color="gold">DRY-RUN</Tag> : <Tag color="green">正式执行</Tag> },
            { title: '生成时间', dataIndex: 'generated_at', width: 190, render: (value: string) => new Date(value).toLocaleString() },
            { title: '无校用户', width: 100, render: (_: unknown, item: CampusBackfillReport) => item.users?.total_null ?? '—' },
            { title: '无归属 UGC', width: 110, render: (_: unknown, item: CampusBackfillReport) => item.ugc ? item.ugc.posts_null + item.ugc.items_null + item.ugc.activities_null : '—' },
            { title: '待处理任务', width: 110, render: (_: unknown, item: CampusBackfillReport) => item.tasks?.total_null ?? '—' },
            { title: '校验', dataIndex: 'validation', width: 110, render: (value: CampusBackfillReport['validation']) => value.passed ? <Tag color="green">全部通过</Tag> : <Tag color="red">{value.failures.length} 项未清零</Tag> },
            { title: '操作', width: 90, render: (_: unknown, item: CampusBackfillReport) => <Button type="link" onClick={() => setSelected(item)}>查看</Button> },
          ]}
        />
      </Card>

      {selected && (
        <>
          <div style={{ display: 'flex', gap: 12, marginTop: 16, flexWrap: 'wrap' }}>
            <StatCard title="无校用户" value={selected.users?.total_null ?? 0} valueColor="#f97316" delta={selected.users?.error ? `异常：${selected.users.error}` : `推断 ${selected.users?.inferred ?? 0} / 兜底 ${selected.users?.to_default ?? 0}`} />
            <StatCard title="无归属 UGC" value={ugcPending ?? 0} valueColor="#2563eb" delta={selected.ugc ? `帖 ${selected.ugc.posts_null} / 闲置 ${selected.ugc.items_null} / 活动 ${selected.ugc.activities_null}` : ' '} />
            <StatCard title="待处理任务" value={selected.tasks?.total_null ?? 0} valueColor="#16a34a" delta={selected.tasks ? `投放 ${selected.tasks.platform_wide} / 回填 ${selected.tasks.campus_backfill} / 下线 ${selected.tasks.to_draft}` : ' '} />
            <StatCard title="归属冲突" value={selected.ugc?.conflicts ?? 0} valueColor="#dc2626" delta="待人工复核" />
          </div>

          <Card
            bordered={false}
            style={{ marginTop: 16 }}
            title={<Space>处理明细<Pill tone={selected.dry_run ? 'orange' : 'green'}>{selected.dry_run ? '仅预览不写入' : '已写入'}</Pill></Space>}
            extra={<Button onClick={exportReport}>导出报告 JSON</Button>}
          >
            <Table
              rowKey="key"
              size="small"
              pagination={false}
              dataSource={rows}
              locale={{ emptyText: '本批次没有可展示的处理项。' }}
              columns={[
                { title: '类别', dataIndex: 'category', width: 200 },
                { title: '待处理', dataIndex: 'pending', width: 100 },
                { title: '处理方式', dataIndex: 'method' },
                { title: '状态', dataIndex: 'status', width: 110, render: (value: BackfillRow['status']) => value === '待复核' ? <Tag color="orange">待复核</Tag> : <Tag color="green">可执行</Tag> },
              ]}
            />
            <div style={{ marginTop: 12 }}>
              {selected.validation.passed ? (
                <Alert showIcon type="success" message="校验全部通过：无校用户、UGC、任务与冗余字段均已清零。" />
              ) : (
                <Alert showIcon type="error" message="校验未清零，暂不能将学校切换为严格隔离模式。" description={<ul style={{ margin: '8px 0 0', paddingLeft: 18 }}>{selected.validation.failures.map((failure) => <li key={failure}>{failure}</li>)}</ul>} />
              )}
            </div>
            <Alert
              showIcon
              type="info"
              style={{ marginTop: 12 }}
              message={selected.rollback_available ? `已生成回滚映射：storage/app/private/backfill/${selected.batch}-rollback.json` : '本批次没有回滚映射（dry-run 或没有实际变更）。'}
            />
          </Card>

          <Card bordered={false} style={{ marginTop: 16 }} title="命令预览">
            <Typography.Paragraph type="secondary" style={{ marginBottom: 8 }}>批次 {selected.batch} · 生成于 {new Date(selected.generated_at).toLocaleString()}{selected.only ? ` · 仅执行 ${selected.only}` : ''}</Typography.Paragraph>
            <pre style={{ margin: 0, padding: 12, background: '#0f172a', color: '#e2e8f0', borderRadius: 8, fontSize: 12, overflowX: 'auto' }}>
{`$ php artisan campus:backfill --dry-run
# 推断规则：最近订单 / 地址 / 发布内容所属校区
users:  ${selected.users?.total_null ?? 0} null → ${selected.users?.inferred ?? 0} inferred / ${selected.users?.to_default ?? 0} default
ugc:    ${ugcPending ?? 0} null → inherit author
tasks:  ${selected.tasks?.total_null ?? 0} null → ${selected.tasks?.platform_wide ?? 0} platform / ${selected.tasks?.campus_backfill ?? 0} backfill / ${selected.tasks?.to_draft ?? 0} draft
# 校验：全部 SQL 须为 0，未清零前不得切换严格隔离`}
            </pre>
          </Card>
        </>
      )}
    </>
  )
}
