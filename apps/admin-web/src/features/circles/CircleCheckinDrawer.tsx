import { ReloadOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Col, DatePicker, Descriptions, Drawer, Form, Input, Row, Select, Space, Statistic, Table, Tag, Typography } from 'antd'
import type { Dayjs } from 'dayjs'
import { useEffect, useState } from 'react'
import { listCircleCheckins, type CircleCheckinQuery, type CircleCheckinReport, type CircleRow } from '../../api/campusServices'

type Filters = Pick<CircleCheckinQuery, 'keyword' | 'sync' | 'reward'> & { dates?: [Dayjs, Dayjs] }
const initial = { page: 1, page_size: 20 }
const postLabels: Record<string, string> = {
  published: '已发布', pending: '待审核', pending_review: '待审核', rejected: '已驳回',
  removed: '已移除', hidden: '已隐藏', deleted: '已删除',
}

export function CircleCheckinDrawer({ circle, onClose }: { circle: CircleRow; onClose: () => void }) {
  const [form] = Form.useForm<Filters>()
  const [params, setParams] = useState<CircleCheckinQuery>(initial)
  const [report, setReport] = useState<CircleCheckinReport>()
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let stale = false
    setLoading(true)
    setError('')
    setReport(undefined)
    listCircleCheckins(circle.id, params).then(data => {
      if (!stale) setReport(data)
    }).catch((reason: unknown) => {
      if (!stale) setError(reason instanceof Error ? reason.message : '打卡记录加载失败')
    }).finally(() => {
      if (!stale) setLoading(false)
    })
    return () => { stale = true }
  }, [circle.id, params])

  function search({ dates, keyword, sync, reward }: Filters) {
    setParams({
      page: 1, page_size: params.page_size, keyword: keyword?.trim() || undefined, sync, reward,
      start_date: dates?.[0].format('YYYY-MM-DD'), end_date: dates?.[1].format('YYYY-MM-DD'),
    })
  }

  const cards = [
    ['打卡人次', report?.pagination.total], ['参与人数', report?.stats.participants],
    ['关联动态', report?.stats.synced], ['已发积分', report?.stats.points],
  ] as const

  return <Drawer open title={circle.name + ' · 学习打卡'} onClose={onClose} width="min(1080px, 100vw)"
    extra={<Button icon={<ReloadOutlined />} loading={loading} onClick={() => setParams({ ...params })}>刷新</Button>}>
    <Space direction="vertical" size="large" style={{ width: '100%' }}>
      <Form form={form} layout="inline" onFinish={search} style={{ gap: 10 }}>
        <Form.Item name="keyword"><Input allowClear maxLength={60} placeholder="成员昵称或用户编号" /></Form.Item>
        <Form.Item name="dates"><DatePicker.RangePicker placeholder={['开始日期', '结束日期']} allowClear style={{ width: 260 }} /></Form.Item>
        <Form.Item name="sync"><Select allowClear placeholder="动态关联" style={{ width: 120 }}
          options={[{ value: 'synced', label: '已关联' }, { value: 'private', label: '未关联' }]} /></Form.Item>
        <Form.Item name="reward"><Select allowClear placeholder="积分发放" style={{ width: 120 }}
          options={[{ value: 'granted', label: '已发放' }, { value: 'none', label: '未发放' }]} /></Form.Item>
        <Space>
          <Button htmlType="submit" type="primary">查询</Button>
          <Button onClick={() => { form.resetFields(); setParams({ ...initial }) }}>重置</Button>
        </Space>
      </Form>
      {error ? <Alert showIcon type="error" message="打卡记录加载失败" description={error}
        action={<Button onClick={() => setParams({ ...params })}>重试</Button>} /> : <>
        <Row gutter={[12, 12]}>
          {cards.map(([title, count]) => <Col xs={12} md={6} key={title}>
            <Card size="small"><Statistic title={title} value={count ?? '—'} /></Card>
          </Col>)}
        </Row>
        <Typography.Text type="secondary">
          统计覆盖所有符合筛选条件的记录。{report && (report.reward_points > 0
            ? '当前每人每天跨圈最多领取一次，共 ' + report.reward_points + ' 积分。'
            : '当前已关闭学习打卡奖励。')} 奖励可在配置中心的「各来源积分奖励数量」中调整。
        </Typography.Text>
        <Table rowKey="id" size="middle" loading={loading} dataSource={report?.items ?? []}
          scroll={{ x: 780 }} locale={{ emptyText: '暂无符合条件的打卡记录' }}
          pagination={{ current: params.page, pageSize: params.page_size, total: report?.pagination.total ?? 0,
            showSizeChanger: true, pageSizeOptions: [10, 20, 50, 100],
            onChange: (page, size) => setParams({ ...params, page: size === params.page_size ? page : 1, page_size: size }) }}
          expandable={{ expandedRowRender: row => <Descriptions size="small" column={1}>
            <Descriptions.Item label="打卡编号">{row.id}</Descriptions.Item>
            <Descriptions.Item label="提交时间">{row.created_at}</Descriptions.Item>
            {row.post_id && <Descriptions.Item label="关联动态编号">{row.post_id}</Descriptions.Item>}
            <Descriptions.Item label="学习内容"><span style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
              {row.content ?? '仅展示已公开的圈子动态内容'}
            </span></Descriptions.Item>
          </Descriptions> }}
          columns={[
            { title: '打卡日期', dataIndex: 'checkin_date', width: 128 },
            { title: '成员', width: 190, render: (_, row) => <div>{row.nickname}
              {row.user_id && <div><Typography.Text type="secondary" title={row.user_id} copyable={{ text: row.user_id }} style={{ fontSize: 12 }}>{row.user_id.slice(0, 6)}…{row.user_id.slice(-6)}</Typography.Text></div>}</div> },
            { title: '学习内容', ellipsis: true, render: (_, row) => row.content ?? <Typography.Text type="secondary">未公开</Typography.Text> },
            { title: '圈子动态', width: 112, render: (_, row) => row.post_id
              ? <Tag color={row.post_status === 'published' ? 'green' : 'blue'}>{postLabels[row.post_status ?? ''] ?? '已关联'}</Tag>
              : <Tag>未关联</Tag> },
            { title: '实发积分', align: 'right', width: 98, render: (_, row) => row.reward_points ? '+' + row.reward_points : '0' },
          ]} />
      </>}
    </Space>
  </Drawer>
}
