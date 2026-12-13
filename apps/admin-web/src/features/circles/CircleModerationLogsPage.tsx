import { Card, Input, Select, Space, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  listCircleModerationLogs,
  listCircles,
  type CircleModerationLogRow,
  type CircleRow,
} from '../../api/campusServices'

const actionOptions = [
  { value: 'pin', label: '置顶' },
  { value: 'unpin', label: '取消置顶' },
  { value: 'feature', label: '设为精华' },
  { value: 'unfeature', label: '取消精华' },
  { value: 'pin_order', label: '调整置顶排序' },
  { value: 'owner_assigned', label: '设置圈主' },
  { value: 'owner_removed', label: '取消圈主' },
  { value: 'owner_transferred', label: '转让圈主' },
  { value: 'announcement_updated', label: '更新公告' },
  { value: 'announcement_reminded', label: '提醒未读成员' },
  { value: 'settings_updated', label: '更新圈子设置' },
  { value: 'member_role_updated', label: '调整成员角色' },
  { value: 'member_removed', label: '移出成员' },
  { value: 'member_removed_batch', label: '批量移出成员' },
  { value: 'member_muted', label: '禁言成员' },
  { value: 'member_unmuted', label: '解除禁言' },
]

const actorOptions = [
  { value: 'user', label: '圈主' },
  { value: 'admin', label: '管理员' },
  { value: 'system', label: '系统' },
]

const actorLabel: Record<string, string> = { user: '圈主', admin: '管理员', system: '系统' }
const roleLabel: Record<string, string> = { owner: '圈主', admin: '管理员', member: '普通成员' }

function formatTime(value: string | null) {
  return value ? value.replace('T', ' ').slice(0, 19) : '—'
}

/** 把 metadata 的前后快照或治理字段压缩成一行可读描述。 */
function describe(log: CircleModerationLogRow) {
  const before = log.metadata?.before as Record<string, unknown> | undefined
  const after = log.metadata?.after as Record<string, unknown> | undefined
  if (!before || !after) {
    const meta = log.metadata ?? {}
    const parts: string[] = []
    if (meta.target_user_id) parts.push(`目标用户：${String(meta.target_user_id)}`)
    if (Array.isArray(meta.target_user_ids)) parts.push(`目标用户：${meta.target_user_ids.length} 人`)
    if (meta.muted_until) parts.push(`禁言至 ${String(meta.muted_until).slice(0, 16)}`)
    if (meta.reason) parts.push(`原因：${String(meta.reason)}`)
    if (typeof meta.notified_count === 'number') parts.push(`已提醒 ${meta.notified_count} 人`)
    if (typeof meta.removed_count === 'number') parts.push(`移出 ${meta.removed_count} 人`)
    if (meta.role) parts.push(`角色：${roleLabel[String(meta.role)] ?? String(meta.role)}`)
    if (Array.isArray(meta.fields)) parts.push(`变更字段：${meta.fields.join('、')}`)
    return parts.length ? parts.join('；') : '—'
  }
  const parts: string[] = []
  if (before.pinned !== after.pinned) parts.push(`置顶：${before.pinned ? '是' : '否'} → ${after.pinned ? '是' : '否'}`)
  if (before.featured !== after.featured) parts.push(`精华：${before.featured ? '是' : '否'} → ${after.featured ? '是' : '否'}`)
  if (before.pin_order !== after.pin_order) parts.push(`排序：${String(before.pin_order ?? 0)} → ${String(after.pin_order ?? 0)}`)
  if (after.pinned_until) parts.push(`置顶至 ${String(after.pinned_until).slice(0, 16)}`)
  if (after.featured_until) parts.push(`精华至 ${String(after.featured_until).slice(0, 16)}`)
  return parts.length ? parts.join('；') : '—'
}

export function CircleModerationLogsPage() {
  const [items, setItems] = useState<CircleModerationLogRow[]>([])
  const [circles, setCircles] = useState<CircleRow[]>([])
  const [loading, setLoading] = useState(false)
  const [circleId, setCircleId] = useState<string | undefined>()
  const [action, setAction] = useState<string | undefined>()
  const [actorType, setActorType] = useState<string | undefined>()
  const [keyword, setKeyword] = useState('')
  const [page, setPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listCircleModerationLogs({ circle_id: circleId, action, actor_type: actorType, page, page_size: 20 })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '圈子操作日志加载失败。')
    } finally {
      setLoading(false)
    }
  }, [circleId, action, actorType, page, messageApi])

  useEffect(() => { void load() }, [load])
  useEffect(() => {
    void listCircles().then((result) => setCircles(result.items)).catch(() => setCircles([]))
  }, [])

  const filtered = keyword.trim()
    ? items.filter((item) => `${item.post_title ?? ''}${item.circle_name ?? ''}${item.actor_name ?? ''}`.includes(keyword.trim()))
    : items

  return (
    <Card>
      {contextHolder}
      <Space direction="vertical" size="large" style={{ width: '100%' }}>
        <Space wrap>
          <Typography.Title level={4} style={{ margin: 0 }}>圈子操作日志</Typography.Title>
          <Typography.Text type="secondary">记录圈主与管理员对圈子动态的置顶、精华、排序，以及公告、成员治理与圈主变更操作。</Typography.Text>
        </Space>
        <Space wrap>
          <Select
            allowClear
            showSearch
            optionFilterProp="label"
            placeholder="全部圈子"
            style={{ width: 220 }}
            value={circleId}
            onChange={(value) => { setPage(1); setCircleId(value) }}
            options={circles.map((circle) => ({ value: circle.id, label: circle.name }))}
          />
          <Select
            allowClear
            placeholder="全部动作"
            style={{ width: 170 }}
            value={action}
            onChange={(value) => { setPage(1); setAction(value) }}
            options={actionOptions}
          />
          <Select
            allowClear
            placeholder="全部操作人类型"
            style={{ width: 170 }}
            value={actorType}
            onChange={(value) => { setPage(1); setActorType(value) }}
            options={actorOptions}
          />
          <Input.Search allowClear placeholder="搜索帖子/圈子/操作人" style={{ width: 240 }} value={keyword} onChange={(event) => setKeyword(event.target.value)} />
        </Space>

        <Table
          rowKey="id"
          loading={loading}
          dataSource={filtered}
          scroll={{ x: 1080 }}
          pagination={{
            current: page,
            pageSize: 20,
            total: keyword.trim() ? filtered.length : total,
            showSizeChanger: false,
            onChange: (next) => setPage(next),
          }}
          locale={{ emptyText: '暂无圈子操作日志' }}
          columns={[
            { title: '时间', dataIndex: 'created_at', width: 190, render: formatTime },
            { title: '圈子', dataIndex: 'circle_name', width: 140, render: (value: string | null) => value || '—' },
            {
              title: '帖子', width: 280,
              render: (_: unknown, row: CircleModerationLogRow) => (
                <Space direction="vertical" size={0}>
                  <Typography.Text>{row.post_title || '（圈子操作）'}</Typography.Text>
                  {row.post_id && <Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.post_id}</Typography.Text>}
                </Space>
              ),
            },
            {
              title: '操作人', width: 180,
              render: (_: unknown, row: CircleModerationLogRow) => (
                <Space size={6}>
                  <Tag color={row.actor_type === 'admin' ? 'blue' : row.actor_type === 'system' ? 'default' : 'green'}>
                    {actorLabel[row.actor_type] ?? row.actor_type}
                  </Tag>
                  <span>{row.actor_name || '—'}</span>
                </Space>
              ),
            },
            { title: '动作', dataIndex: 'action_label', width: 130, render: (value: string) => <Tag color="magenta">{value}</Tag> },
            { title: '变更详情', render: (_: unknown, row: CircleModerationLogRow) => describe(row) },
          ]}
        />
      </Space>
    </Card>
  )
}