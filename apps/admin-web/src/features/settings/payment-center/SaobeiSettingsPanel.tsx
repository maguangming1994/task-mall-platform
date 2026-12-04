import { Alert, Button, Card, Form, Input, InputNumber, Radio, Select, Space, Switch, Typography, message } from 'antd'
import { useEffect, useState } from 'react'
import {
  getSaobeiSettings,
  saveSaobeiSettings,
  testSaobeiSettings,
  type SaobeiSettingsSnapshot,
} from '../../../api/admin'
import { PaymentRecentFields, paymentRecentPayload, type PaymentRecentValues } from './RecentFields'

type SaobeiFormValues = PaymentRecentValues & {
  driver: 'local' | 'saobei'
  inst_no: string
  merchant_no: string
  terminal_id: string
  terminal_key?: string
  brand_no: string
  split_channel: string
  platform_account_no: string
  notify_url: string
  refund_notify_url: string
  mode: 'split' | 'normal'
  enabled: boolean
  timeout_seconds: number
  degrade_days: number
}

export function SaobeiSettingsPanel() {
  const [form] = Form.useForm<SaobeiFormValues>()
  const [snapshot, setSnapshot] = useState<SaobeiSettingsSnapshot | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = async () => {
    setLoading(true)
    try {
      const settings = await getSaobeiSettings()
      setSnapshot(settings)
      form.setFieldsValue({
        ...settings,
        terminal_key: undefined,
        reason: '',
        current_password: '',
        mfa_code: '',
      })
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '扫呗支付配置加载失败。')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const save = async () => {
    const values = await form.validateFields()
    setSaving(true)
    try {
      const { mode, reason, current_password, mfa_code, ...settings } = values
      const next = await saveSaobeiSettings({
        ...settings,
        split_enabled: mode === 'split',
        ...paymentRecentPayload({ reason, current_password, mfa_code }),
      })
      setSnapshot(next)
      form.setFieldsValue({ terminal_key: undefined, reason: '', current_password: '', mfa_code: '' })
      messageApi.success('扫呗支付配置已保存。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const test = async () => {
    setTesting(true)
    try {
      const next = await testSaobeiSettings()
      setSnapshot(next)
      messageApi.success('连通性测试通过。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '连通性测试失败。')
    } finally {
      setTesting(false)
    }
  }

  return <>
    {contextHolder}
    {snapshot && !snapshot.ready && <Alert
      type="warning"
      showIcon
      style={{ marginBottom: 16 }}
      message="扫呗支付尚未就绪"
      description="请补全机构号、商户号、终端号、终端密钥与支付回调地址；本地联调可临时使用 local 驱动。"
    />}
    {snapshot?.last_test_status && <Alert
      type={snapshot.last_test_status === 'ok' ? 'success' : 'error'}
      showIcon
      style={{ marginBottom: 16 }}
      message={`最近连通性测试：${snapshot.last_test_status === 'ok' ? '通过' : '失败'}`}
      description={snapshot.last_test_message || undefined}
    />}
    <Card title="支付参数" loading={loading}>
      <Form form={form} layout="vertical" style={{ maxWidth: 760 }}>
        <Form.Item label="驱动" name="driver" rules={[{ required: true }]}>
          <Select options={[{ value: 'saobei', label: '扫呗真实支付' }, { value: 'local', label: '本地模拟（仅开发）' }]} />
        </Form.Item>
        <Space size="large" wrap>
          <Form.Item label="机构号 inst_no" name="inst_no"><Input style={{ width: 220 }} /></Form.Item>
          <Form.Item label="商户号 merchant_no" name="merchant_no"><Input style={{ width: 220 }} /></Form.Item>
          <Form.Item label="终端号 terminal_id" name="terminal_id"><Input style={{ width: 220 }} /></Form.Item>
          <Form.Item label="品牌号 brand_no" name="brand_no"><Input style={{ width: 220 }} /></Form.Item>
        </Space>
        <Form.Item label="终端密钥 / access_token" name="terminal_key" extra={snapshot?.terminal_key.configured ? `已配置：${snapshot.terminal_key.masked ?? ''}；留空表示不修改。` : '尚未配置'}>
          <Input.Password placeholder="留空表示不修改" autoComplete="new-password" />
        </Form.Item>
        <Space size="large" wrap>
          <Form.Item label="分账通道" name="split_channel"><Input style={{ width: 220 }} placeholder="fuyou / zhongxin / pingan" /></Form.Item>
          <Form.Item label="平台 CBK 总户" name="platform_account_no"><Input style={{ width: 240 }} /></Form.Item>
          <Form.Item label="超时秒数" name="timeout_seconds"><InputNumber min={5} max={60} /></Form.Item>
          <Form.Item label="降级天数" name="degrade_days"><InputNumber min={1} max={180} /></Form.Item>
        </Space>
        <Form.Item label="支付回调地址" name="notify_url"><Input /></Form.Item>
        <Form.Item label="退款回调地址" name="refund_notify_url"><Input /></Form.Item>
        <Form.Item label="启用扫呗支付" name="enabled" valuePropName="checked"><Switch /></Form.Item>
        <Form.Item label="收款模式" name="mode" rules={[{ required: true }]}>
          <Radio.Group>
            <Space direction="vertical" size={8}>
              <div>
                <Radio value="normal">普通模式</Radio>
                <Typography.Text type="secondary">全额进平台商户，业务完成后走现有钱包结算。</Typography.Text>
              </div>
              <div>
                <Radio value="split">分账模式</Radio>
                <Typography.Text type="secondary">支付后冻结，业务完成再分账，需要平台 CBK 总户。</Typography.Text>
              </div>
            </Space>
          </Radio.Group>
        </Form.Item>
        <PaymentRecentFields />
        <Space>
          <Button type="primary" loading={saving} onClick={() => void save()}>保存配置</Button>
          <Button loading={testing} onClick={() => void test()}>连通性测试</Button>
          <Button onClick={() => void load()}>刷新</Button>
        </Space>
      </Form>
    </Card>
  </>
}
