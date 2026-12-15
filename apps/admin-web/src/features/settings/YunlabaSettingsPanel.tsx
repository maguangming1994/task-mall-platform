import { Alert, Button, Checkbox, Form, Input, InputNumber, Space, Switch, Tag, Typography, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  getYunlabaSettings,
  saveYunlabaSettings,
  verifyAdminRecent,
  type YunlabaSettings,
} from '../../api/admin'
import { SecretRevealButton } from './SecretRevealButton'

type FormValues = {
  enabled: boolean
  source: string
  app_id: string
  app_secret?: string
  clear_secret: boolean
  base_url: string
  timeout_seconds: number
  retry_limit: number
  reason: string
  current_password: string
  mfa_code?: string
}

const defaults: FormValues = {
  enabled: false,
  source: '',
  app_id: '',
  app_secret: '',
  clear_secret: false,
  base_url: 'https://pao.ylb.io',
  timeout_seconds: 15,
  retry_limit: 8,
  reason: '',
  current_password: '',
  mfa_code: '',
}

export function YunlabaSettingsPanel() {
  const [form] = Form.useForm<FormValues>()
  const [settings, setSettings] = useState<YunlabaSettings | null>(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const value = await getYunlabaSettings()
      setSettings(value)
      form.setFieldsValue({
        ...defaults,
        enabled: value.enabled,
        source: value.source,
        app_id: value.app_id,
        base_url: value.base_url,
        timeout_seconds: value.timeout_seconds,
        retry_limit: value.retry_limit,
      })
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '云喇叭配置加载失败。')
    } finally {
      setLoading(false)
    }
  }, [form, messageApi])

  useEffect(() => { void load() }, [load])

  const save = async () => {
    try {
      const values = await form.validateFields()
      setSaving(true)
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      const input: Record<string, unknown> = {
        enabled: values.enabled,
        source: values.source.trim(),
        app_id: values.app_id.trim(),
        clear_secret: values.clear_secret,
        base_url: values.base_url.trim(),
        timeout_seconds: values.timeout_seconds,
        retry_limit: values.retry_limit,
        reason: values.reason.trim(),
      }
      if (values.app_secret?.trim()) input.app_secret = values.app_secret.trim()
      const updated = await saveYunlabaSettings(input)
      setSettings(updated)
      form.setFieldsValue({ app_secret: '', clear_secret: false, reason: '', current_password: '', mfa_code: '' })
      messageApi.success('云喇叭配置已保存。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '云喇叭配置保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Form form={form} layout="vertical" initialValues={defaults} disabled={loading}>
    {contextHolder}
    <Alert
      showIcon
      type="info"
      message="云喇叭高校聚合配送"
      description="凭据保存后才会向云喇叭发单。快递代取支付成功自动排队，商城仅处理门店配送单，并等待店长确认接单。"
    />
    <section className="third-party-section">
      <Space wrap style={{ marginBottom: 16 }}>
        <Tag color={settings?.ready ? 'success' : 'warning'}>{settings?.ready ? '可联调' : '待配置'}</Tag>
        {settings?.app_secret.configured && <Tag color="success">Secret {settings.app_secret.masked}</Tag>}
      </Space>
      <Form.Item name="enabled" label="启用云喇叭配送" valuePropName="checked" extra="启用前必须完整填写开发者账号、AppId 和 Secret。"><Switch /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="source" label="开发者账号（source）" rules={[{ required: true, message: '请输入开发者账号。' }]}><Input maxLength={80} /></Form.Item>
        <Form.Item name="app_id" label="AppId" rules={[{ required: true, message: '请输入 AppId。' }]}><Input maxLength={128} /></Form.Item>
      </div>
      <Form.Item name="app_secret" label="AppSecret" extra="密钥默认脱敏，留空表示保留当前值；超级管理员可点下方按钮核对明文。"><Input.Password autoComplete="new-password" maxLength={500} /></Form.Item>
      {settings?.app_secret.configured && <Form.Item name="clear_secret" valuePropName="checked"><Checkbox>清除已保存的 AppSecret</Checkbox></Form.Item>}
      <SecretRevealButton
        provider="yunlaba"
        label="查看完整云喇叭参数"
        fields={[
          { key: 'source', label: '开发者账号（source）' },
          { key: 'app_id', label: 'AppId' },
          { key: 'app_secret', label: 'AppSecret' },
          { key: 'base_url', label: '服务地址' },
        ]}
      />
      <Form.Item name="base_url" label="服务地址" rules={[{ required: true, type: 'url', message: '请输入完整服务地址。' }]}><Input maxLength={255} /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="timeout_seconds" label="请求超时" rules={[{ required: true }]}><InputNumber min={1} max={120} addonAfter="秒" style={{ width: '100%' }} /></Form.Item>
        <Form.Item name="retry_limit" label="自动重试上限" rules={[{ required: true }]}><InputNumber min={1} max={30} addonAfter="次" style={{ width: '100%' }} /></Form.Item>
      </div>
      <Form.Item label="店铺授权 H5 地址">
        <Typography.Text code copyable={settings?.authorize_url ? { text: settings.authorize_url } : false}>{settings?.authorize_url || '加载中'}</Typography.Text>
      </Form.Item>
      <Form.Item label="配送状态回调地址">
        <Typography.Text code copyable={settings?.callback_url ? { text: settings.callback_url } : false}>{settings?.callback_url || '加载中'}</Typography.Text>
      </Form.Item>
    </section>
    <section className="third-party-section third-party-verification">
      <Typography.Title level={5}>管理员身份验证</Typography.Title>
      <Form.Item name="reason" label="修改原因" rules={[{ required: true, min: 4, max: 500, message: '请填写至少 4 个字的修改原因。' }]}><Input.TextArea rows={2} maxLength={500} showCount /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}><Input.Password autoComplete="current-password" /></Form.Item>
        <Form.Item name="mfa_code" label="MFA 验证码（已启用时必填）"><Input inputMode="numeric" maxLength={6} /></Form.Item>
      </div>
    </section>
    <Button type="primary" loading={saving} onClick={() => void save()}>保存云喇叭配置</Button>
  </Form>
}
