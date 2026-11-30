import { Button, Card, Form, Input, Modal, Select, Space, Statistic, Table, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  getSaobeiAccounts,
  getSaobeiSplitPlans,
  markSaobeiSplitPlanManual,
  retrySaobeiSplitPlan,
  saveSaobeiAccount,
  updateSaobeiAccount,
  type SaobeiAccountRow,
  type SaobeiSplitPlan,
} from '../../api/admin'
import { PageHead } from '../../components/xq'

const statusLabels: Record<string, { label: string; color: string }> = {
  not_applicable: { label: '无需分账', color: 'default' },
  pending_freeze: { label: '待冻结', color: 'orange' },
  frozen: { label: '已冻结', color: 'blue' },
  settling: { label: '结算中', color: 'geekblue' },
  settled: { label: '已结算', color: 'green' },
  reversing: { label: '退回中', color: 'purple' },
  reversed: { label: '已退回', color: 'default' },
  degraded: { label: '已降级', color: 'gold' },
  manual: { label: '人工处理', color: 'red' },
  failed: { label: '失败', color: 'red' },
}

const roleLabels: Record<string, string> = {
  platform: '平台总户',
  store: '门店 / 商家',
  runner: '跑腿员',
  tutor: '课程导师',
  distributor: '分销员',
  agent: '校区代理',
}

export function SaobeiSplitsPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [tab, setTab] = useState<'plans' | 'accounts'>('plans')
  const [plans, setPlans] = useState<SaobeiSplitPlan[]>([])
  const [stats, setStats] = useState<Record<string, number>>({})
  const [loading, setLoading] = useState(false)
  const [status, setStatus] = useState<string | undefined>()
  const [businessType, setBusinessType] = useState<string | undefined>()
  const [keyword, setKeyword] = useState('')
  const [manualPlan, setManualPlan] = useState<SaobeiSplitPlan | null>(null)
  const [manualReason, setManualReason] = useState('')
  const [accounts, setAccounts] = useState<SaobeiAccountRow[]>([])
  const [accountModalOpen, setAccountModalOpen] = useState(false)
  const [editingAccount, setEditingAccount] = useState<SaobeiAccountRow | null>(null)
  const [accountForm] = Form.useForm()

  const loadPlans = useCallback(async () => {
    setLoading(true)
    try {
      const result = await getSaobeiSplitPlans({ status, business_type: businessType, keyword })
      setPlans(result.items)
      setStats(result.stats)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '分账计划加载失败。')
    } finally {
      setLoading(false)
    }
  }, [businessType, keyword, messageApi, status])

  const loadAccounts = useCallback(async () => {
    try {
      const result = await getSaobeiAccounts()
      setAccounts(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '收款账户加载失败。')
    }
  }, [messageApi])

  useEffect(() => {
    void loadPlans()
  }, [loadPlans])

  useEffect(() => {
    if (tab === 'accounts') void loadAccounts()
  }, [loadAccounts, tab])

  const retry = async (plan: SaobeiSplitPlan) => {
    try {
      await retrySaobeiSplitPlan(plan.id)
      messageApi.success('已提交重试。')
      await loadPlans()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '重试失败。')
    }
  }

  const submitManual = async () => {
    if (!manualPlan) return
    try {
      await markSaobeiSplitPlanManual(manualPlan.id, manualReason || '后台转人工处理')
      messageApi.success('已转人工处理。')
      setManualPlan(null)
      setManualReason('')
      await loadPlans()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '操作失败。')
    }
  }

  const openAccount = (account?: SaobeiAccountRow) => {
    setEditingAccount(account ?? null)
    accountForm.resetFields()
    if (account) accountForm.setFieldsValue(account)
    setAccountModalOpen(true)
  }

  const submitAccount = async () => {
    const values = await accountForm.validateFields()
    try {
      if (editingAccount) {
        await updateSaobeiAccount(editingAccount.id, values)
      } else {
        await saveSaobeiAccount(values)
      }
      messageApi.success('收款账户已保存。')
      setAccountModalOpen(false)
      await loadAccounts()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    }
  }

  return <div className="xq-page">
    {contextHolder}
    <PageHead
      title="扫呗分账"
      extra={<Typography.Text type="secondary">查看 CBK 分账计划、冻结与结算状态；维护平台/门店/个人的 CBK 收款账户。全部操作写入审计日志。</Typography.Text>}
    />
    <div className="xq-tabs">
      <div className={tab === 'plans' ? 'it on' : 'it'} onClick={() => setTab('plans')}>分账计划</div>
      <div className={tab === 'accounts' ? 'it on' : 'it'} onClick={() => setTab('accounts')}>收款账户</div>
    </div>

    {tab === 'plans' && <>
      <Space size="large" style={{ marginBottom: 16 }} wrap>
        <Statistic title="待冻结" value={stats.pending_freeze ?? 0} />
        <Statistic title="已冻结" value={stats.frozen ?? 0} />
        <Statistic title="已结算" value={stats.settled ?? 0} />
        <Statistic title="已降级" value={stats.degraded ?? 0} />
        <Statistic title="人工处理" value={stats.manual ?? 0} />
      </Space>
      <Card>
        <Space style={{ marginBottom: 16 }} wrap>
          <Select
            allowClear
            placeholder="全部状态"
            style={{ width: 160 }}
            value={status}
            onChange={setStatus}
            options={Object.entries(statusLabels).map(([value, item]) => ({ value, label: item.label }))}
          />
          <Select
            allowClear
            placeholder="全部业务"
            style={{ width: 180 }}
            value={businessType}
            onChange={setBusinessType}
            options={[
              { value: 'order', label: '商城 / 门店订单' },
              { value: 'express_pickup', label: '快递代取' },
              { value: 'course_enrollment', label: '课程报名' },
            ]}
          />
          <Input.Search placeholder="支付单号" allowClear style={{ width: 220 }} onSearch={setKeyword} />
          <Button onClick={() => void loadPlans()}>刷新</Button>
        </Space>
        <Table<SaobeiSplitPlan>
          rowKey="id"
          loading={loading}
          dataSource={plans}
          pagination={false}
          expandable={{
            expandedRowRender: (plan) => <Table
              rowKey="id"
              size="small"
              pagination={false}
              dataSource={plan.items}
              columns={[
                { title: '角色', dataIndex: 'role', render: (role: string) => roleLabels[role] ?? role },
                { title: '归属', render: (_, item) => `${item.owner_type}${item.owner_id ? ` #${item.owner_id}` : ''}` },
                { title: '金额', dataIndex: 'amount_cents', render: (value: number) => `¥${(value / 100).toFixed(2)}` },
                { title: '比例', dataIndex: 'ratio_bps', render: (value: number) => `${(value / 100).toFixed(2)}%` },
                { title: '状态', dataIndex: 'status' },
                { title: '备注', render: (_, item) => item.wallet_fallback ? <Tag color="gold">{item.fallback_reason ?? '平台代付'}</Tag> : '-' },
              ]}
            />,
          }}
          columns={[
            {
              title: '状态',
              dataIndex: 'status',
              render: (value: string) => {
                const meta = statusLabels[value] ?? { label: value, color: 'default' }
                return <Tag color={meta.color}>{meta.label}</Tag>
              },
            },
            {
              title: '业务',
              render: (_, plan) => `${({ order: '订单', express_pickup: '快递', course_enrollment: '课程' } as Record<string, string>)[plan.business_type] ?? plan.business_type} #${plan.business_id}`,
            },
            { title: '支付单', dataIndex: 'payment_id' },
            { title: '总额', dataIndex: 'total_cents', render: (value: number) => `¥${(value / 100).toFixed(2)}` },
            { title: '平台留存', dataIndex: 'platform_cents', render: (value: number) => `¥${(value / 100).toFixed(2)}` },
            { title: '重试', dataIndex: 'retry_count' },
            { title: '降级原因', dataIndex: 'degrade_reason', ellipsis: true },
            { title: '创建时间', dataIndex: 'created_at', render: (value: string | null) => value ? value.replace('T', ' ').slice(0, 19) : '-' },
            {
              title: '操作',
              render: (_, plan) => <Space>
                <Button size="small" onClick={() => void retry(plan)}>重试</Button>
                <Button size="small" danger onClick={() => setManualPlan(plan)}>转人工</Button>
              </Space>,
            },
          ]}
        />
      </Card>
    </>}

    {tab === 'accounts' && <Card extra={<Button type="primary" onClick={() => openAccount()}>新增账户</Button>}>
      <Table<SaobeiAccountRow>
        rowKey="id"
        dataSource={accounts}
        pagination={false}
        columns={[
          { title: '类型', dataIndex: 'owner_type', render: (value: string) => ({ platform: '平台总户', store: '门店', user: '个人' } as Record<string, string>)[value] ?? value },
          { title: '归属 ID', dataIndex: 'owner_id', render: (value: number | null) => value ?? '-' },
          { title: 'CBK 账户', dataIndex: 'cbk_account_no' },
          { title: '账户名', dataIndex: 'account_name' },
          { title: '通道', dataIndex: 'channel' },
          { title: '状态', dataIndex: 'status', render: (value: string) => <Tag color={value === 'active' ? 'green' : value === 'disabled' ? 'red' : 'orange'}>{value}</Tag> },
          { title: '操作', render: (_, account) => <Button size="small" onClick={() => openAccount(account)}>编辑</Button> },
        ]}
      />
    </Card>}

    <Modal open={!!manualPlan} title="转人工处理" onCancel={() => setManualPlan(null)} onOk={() => void submitManual()}>
      <Input.TextArea rows={3} placeholder="请填写转人工原因" value={manualReason} onChange={(event) => setManualReason(event.target.value)} />
    </Modal>

    <Modal open={accountModalOpen} title={editingAccount ? '编辑收款账户' : '新增收款账户'} onCancel={() => setAccountModalOpen(false)} onOk={() => void submitAccount()}>
      <Form form={accountForm} layout="vertical">
        <Form.Item label="归属类型" name="owner_type" rules={[{ required: true }]}>
          <Select options={[{ value: 'platform', label: '平台总户' }, { value: 'store', label: '门店' }, { value: 'user', label: '个人' }]} disabled={!!editingAccount} />
        </Form.Item>
        <Form.Item label="归属 ID（平台总户留空）" name="owner_id"><Input /></Form.Item>
        <Form.Item label="CBK 账户号" name="cbk_account_no" rules={[{ required: true }]}><Input disabled={!!editingAccount} /></Form.Item>
        <Form.Item label="账户名" name="account_name"><Input /></Form.Item>
        <Form.Item label="通道" name="channel">
          <Select allowClear options={[{ value: 'fuyou', label: '富友' }, { value: 'zhongxin', label: '中信' }, { value: 'pingan', label: '平安' }]} />
        </Form.Item>
        <Form.Item label="状态" name="status">
          <Select options={[{ value: 'active', label: '启用' }, { value: 'pending', label: '待验证' }, { value: 'disabled', label: '停用' }]} />
        </Form.Item>
        <Form.Item label="备注" name="remark"><Input /></Form.Item>
      </Form>
    </Modal>
  </div>
}
