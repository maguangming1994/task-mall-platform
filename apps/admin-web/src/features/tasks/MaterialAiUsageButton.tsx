import { Button, Modal, Space, Table, Tag, Typography, message } from 'antd'
import { useState } from 'react'
import { ApiError, getMaterialAiUsage, type MaterialAiUsage } from '../../api/admin'

/** 素材包 AI 用量：按任务统计 token、费用与调用次数。 */
export function MaterialAiUsageButton() {
  const [open, setOpen] = useState(false)
  const [usage, setUsage] = useState<MaterialAiUsage | null>(null)
  const [loading, setLoading] = useState(false)

  const load = async () => {
    setOpen(true)
    setLoading(true)
    try {
      setUsage(await getMaterialAiUsage())
    } catch (error) {
      message.error(error instanceof ApiError ? error.message : 'AI 用量加载失败。')
    } finally {
      setLoading(false)
    }
  }

  return <>
    <Button onClick={() => void load()}>AI 用量</Button>
    <Modal open={open} title="素材包 AI token 用量（按任务）" width={960} footer={<Button onClick={() => setOpen(false)}>关闭</Button>} onCancel={() => setOpen(false)}>
      <Space wrap style={{ marginBottom: 12 }}>
        <Tag color="blue">总调用 {usage?.totals.calls ?? 0} 次</Tag>
        <Tag>输入 {usage?.totals.prompt_tokens ?? 0} tokens</Tag>
        <Tag>输出 {usage?.totals.completion_tokens ?? 0} tokens</Tag>
        <Tag color="purple">合计 {usage?.totals.total_tokens ?? 0} tokens</Tag>
        <Tag color="orange">估算费用 ¥{usage?.totals.cost_yuan ?? 0}</Tag>
      </Space>
      <Table
        rowKey="job_id" size="small" loading={loading} dataSource={usage?.items ?? []}
        pagination={{ pageSize: 10 }}
        locale={{ emptyText: '还没有 AI 分类调用记录。' }}
        columns={[
          { title: '素材分析任务', dataIndex: 'job_name', render: (v: string, row) => <Space direction="vertical" size={0}><Typography.Text>{v}</Typography.Text><Typography.Text type="secondary" style={{ fontSize: 12 }}>{row.job_id}</Typography.Text></Space> },
          { title: '图片数', dataIndex: 'image_count', width: 80 },
          { title: '调用次数', dataIndex: 'calls', width: 90 },
          { title: '输入 tokens', dataIndex: 'prompt_tokens', width: 110 },
          { title: '输出 tokens', dataIndex: 'completion_tokens', width: 110 },
          { title: '总 tokens', dataIndex: 'total_tokens', width: 100, render: (v: number) => <Typography.Text strong>{v}</Typography.Text> },
          { title: '平均耗时', dataIndex: 'avg_latency_ms', width: 100, render: (v: number) => `${(v / 1000).toFixed(1)}s` },
          { title: '费用(元)', dataIndex: 'cost_yuan', width: 90 },
          { title: '最近调用', dataIndex: 'last_at', width: 170, render: (v: string | null) => v ? new Date(v).toLocaleString() : '-' },
        ]}
      />
      <Typography.Text type="secondary" style={{ fontSize: 12 }}>
        统计来源：AI 调用日志（场景 material_classify），按素材分析任务聚合；费用按模型单价估算，仅供核算参考。
      </Typography.Text>
    </Modal>
  </>
}
