import { useCallback, useEffect, useState } from 'react'
import { Button, Col, Form, Input, InputNumber, Modal, Row, Space, Statistic, Switch, Table, Tag, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createTalentLevel,
  listTalentGrowthLogs,
  listTalentLevels,
  recalculateTalentLevels,
  updateTalentLevel,
  type TalentGrowthLogRow,
  type TalentLevelRow,
  type TalentLevelStats,
  type TalentLevelWeights,
} from '../../api/talent'
import { PageHead } from '../../components/xq'
import { useAdminAuth } from '../auth/AdminAuthContext'

interface LevelFormValues {
  code: string
  name: string
  min_growth_score: number
  sort: number
  enabled: boolean
  benefits: string
}

const defaultWeights: TalentLevelWeights = { task_score: 30, play_score_per_10k: 15, view_score_per_10k: 8 }

const levelText = (code: string | null | undefined) => (code ? `Lv.${code.replace(/^L/i, '')}` : '—')

const formatDate = (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')

export function TalentLevelPage() {
  const { admin } = useAdminAuth()
  const canManage = admin?.permissions.includes('talent.manage') ?? false
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<TalentLevelRow[]>([])
  const [stats, setStats] = useState<TalentLevelStats | null>(null)
  const [weights, setWeights] = useState<TalentLevelWeights>(defaultWeights)
  const [loading, setLoading] = useState(false)
  const [editing, setEditing] = useState<TalentLevelRow | null>(null)
  const [open, setOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [logsOpen, setLogsOpen] = useState(false)
  const [logsLoading, setLogsLoading] = useState(false)
  const [logs, setLogs] = useState<TalentGrowthLogRow[]>([])
  const [logsPage, setLogsPage] = useState(1)
  const [logsTotal, setLogsTotal] = useState(0)
  const [recalculating, setRecalculating] = useState(false)
  const [lastRecalc, setLastRecalc] = useState<string | null>(null)
  const [form] = Form.useForm<LevelFormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const data = await listTalentLevels()
      setItems(data.items)
      setStats(data.stats)
      setWeights(data.weights ?? defaultWeights)
    } catch {
      messageApi.error('等级规则加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openEditor = (row?: TalentLevelRow) => {
    if (!canManage) return messageApi.warning('当前账号仅可查看等级规则，编辑需 talent.manage 权限。')
    setEditing(row ?? null)
    form.setFieldsValue(row ? { ...row, benefits: row.benefits.join('\n') } : { code: '', name: '', min_growth_score: 0, sort: items.length + 1, enabled: true, benefits: '' })
    setOpen(true)
  }

  const submit = async () => {
    if (!canManage) return
    const values = await form.validateFields()
    const payload = { ...values, benefits: values.benefits.split('\n').map((item) => item.trim()).filter(Boolean) }
    setSubmitting(true)
    try {
      if (editing) await updateTalentLevel(editing.id, payload)
      else await createTalentLevel(payload)
      messageApi.success(editing ? '等级规则已更新' : '等级规则已创建')
      setOpen(false)
      await load()
    } catch {
      messageApi.error('保存失败，请确认已通过二次验证后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const loadLogs = async (page = 1) => {
    setLogsLoading(true)
    try {
      const data = await listTalentGrowthLogs({ page, page_size: 10 })
      setLogs(data.items)
      setLogsPage(page)
      setLogsTotal(data.pagination.total)
    } catch {
      messageApi.error('积分流水加载失败，请稍后重试。')
    } finally {
      setLogsLoading(false)
    }
  }

  const openLogs = () => {
    setLogsOpen(true)
    void loadLogs(1)
  }

  const recalculate = () => {
    if (!canManage) return messageApi.warning('立即重算需 talent.manage 权限。')
    Modal.confirm({
      title: '立即重算达人等级',
      content: '将按历史已通过任务重新计算全部达人的成长积分与等级，等级只升不降。常用于修改等级门槛后立即生效或上线后回填历史数据。',
      okText: '开始重算',
      cancelText: '取消',
      onOk: async () => {
        setRecalculating(true)
        try {
          const result = await recalculateTalentLevels()
          const notice = result.queued
            ? '重算任务已提交，稍后刷新查看结果'
            : `已重算 ${result.profile_count ?? 0} 位达人`
          setLastRecalc(`${notice}（${new Date().toLocaleString('zh-CN', { hour12: false })}）`)
          messageApi.success(notice)
          await load()
        } catch {
          messageApi.error('重算失败，请确认已通过二次验证后重试。')
        } finally {
          setRecalculating(false)
        }
      },
    })
  }

  const columns: ColumnsType<TalentLevelRow> = [
    { title: '等级', dataIndex: 'code', width: 90, render: (v: string) => <Tag color="purple">{v}</Tag> },
    { title: '名称', dataIndex: 'name' },
    { title: '成长积分门槛', dataIndex: 'min_growth_score', width: 140, render: (v: number) => `${v} 分` },
    { title: '接单 / 单', width: 100, render: () => `${weights.task_score} 分` },
    { title: '播放 / 万', width: 100, render: () => `${weights.play_score_per_10k} 分` },
    { title: '浏览 / 万', width: 100, render: () => `${weights.view_score_per_10k} 分` },
    { title: '权益', dataIndex: 'benefits', render: (v: string[]) => v.join(' / ') || '—' },
    { title: '排序', dataIndex: 'sort', width: 80 },
    { title: '状态', dataIndex: 'enabled', width: 90, render: (v: boolean) => (v ? <Tag color="green">启用</Tag> : <Tag>停用</Tag>) },
    { title: '操作', width: 100, render: (_, row) => canManage ? <Button size="small" onClick={() => openEditor(row)}>编辑</Button> : <span style={{ color: '#8c8c8c' }}>仅可查看</span> },
  ]

  const logColumns: ColumnsType<TalentGrowthLogRow> = [
    { title: '达人', dataIndex: 'talent_name', render: (value: string | null) => value || '—' },
    { title: '积分变动', dataIndex: 'score_delta', width: 100, render: (value: number) => <span style={{ color: value >= 0 ? '#16a34a' : '#dc2626' }}>{value >= 0 ? `+${value}` : value}</span> },
    {
      title: '等级变化',
      width: 130,
      render: (_, row) => row.level_code_before === row.level_code_after
        ? levelText(row.level_code_after)
        : `${levelText(row.level_code_before)} → ${levelText(row.level_code_after)}`,
    },
    { title: '说明', dataIndex: 'remark', render: (value: string | null) => value || '—' },
    { title: '时间', dataIndex: 'created_at', width: 170, render: (value: string | null) => formatDate(value) },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="达人等级规则"
        extra={(
          <Space>
            <Button onClick={() => void openLogs()}>查看积分流水</Button>
            {canManage && <Button loading={recalculating} onClick={recalculate}>立即重算</Button>}
            {canManage && <Button type="primary" onClick={() => openEditor()}>新增等级</Button>}
          </Space>
        )}
      />
      <p style={{ color: '#6b7280', fontSize: 13, marginTop: -8 }}>
        成长积分 = 接单次数 × 30 + 播放量(万) × 15 + 浏览量(万) × 8，达到门槛即升级且只升不降；每日 00:20 自动结算校准，也可手动立即重算。
      </p>
      {lastRecalc && (
        <div style={{ marginTop: -6, marginBottom: 12, color: '#16a34a', fontSize: 13 }}>
          最近一次重算：{lastRecalc}
        </div>
      )}

      <Row gutter={[16, 16]} style={{ marginBottom: 16 }}>
        <Col xs={12} md={6}>
          <div className="xq-card" style={{ padding: 16 }}>
            <Statistic title="达人总数" value={stats?.total ?? 0} suffix="人" />
          </div>
        </Col>
        <Col xs={12} md={6}>
          <div className="xq-card" style={{ padding: 16 }}>
            <Statistic title="Lv.4 及以上" value={stats?.level_4_plus ?? 0} suffix="人" />
          </div>
        </Col>
        <Col xs={12} md={6}>
          <div className="xq-card" style={{ padding: 16 }}>
            <Statistic title="本月升级" value={stats?.upgraded_this_month ?? 0} suffix="人" />
          </div>
        </Col>
        <Col xs={12} md={6}>
          <div className="xq-card" style={{ padding: 16 }}>
            <Statistic title="待处理申诉" value={stats?.pending_appeals ?? 0} suffix="条" />
          </div>
        </Col>
      </Row>

      <div className="xq-card xq-table">
        <Table rowKey="id" size="middle" loading={loading} columns={columns} dataSource={items} pagination={false} />
      </div>

      <Modal title={editing ? '编辑等级' : '新增等级'} open={open} onCancel={() => setOpen(false)} onOk={() => void submit()} confirmLoading={submitting} okText="保存" cancelText="取消">
        <Form form={form} layout="vertical">
          <Form.Item name="code" label="等级编码" extra="编码创建后不可修改" rules={[{ required: true, message: '请输入等级编码，如 L6' }]}>
            <Input placeholder="如 L6" maxLength={24} disabled={Boolean(editing)} />
          </Form.Item>
          <Form.Item name="name" label="等级名称" rules={[{ required: true, message: '请输入等级名称' }]}>
            <Input placeholder="如 明星达人" maxLength={40} />
          </Form.Item>
          <Form.Item name="min_growth_score" label="成长积分门槛" rules={[{ required: true }]}>
            <InputNumber min={0} max={100000000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="sort" label="排序">
            <InputNumber min={0} max={1000} style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="benefits" label="等级权益（每行一条）">
            <Input.TextArea rows={3} maxLength={1000} />
          </Form.Item>
          <Form.Item name="enabled" label="启用" valuePropName="checked">
            <Switch />
          </Form.Item>
        </Form>
      </Modal>

      <Modal title="成长积分流水" open={logsOpen} width={920} footer={null} onCancel={() => setLogsOpen(false)}>
        <Table
          rowKey="id"
          size="small"
          loading={logsLoading}
          columns={logColumns}
          dataSource={logs}
          pagination={{
            current: logsPage,
            pageSize: 10,
            total: logsTotal,
            onChange: (page) => void loadLogs(page),
            showTotal: (total) => `共 ${total} 条`,
          }}
        />
      </Modal>
    </div>
  )
}