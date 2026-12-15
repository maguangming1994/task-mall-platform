import { ApiOutlined, CloudUploadOutlined, SafetyCertificateOutlined } from '@ant-design/icons'
import { Alert, Button, Checkbox, Form, Input, InputNumber, Select, Space, Switch, Tag, Typography, Upload, message, type UploadFile } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  getWechatPaymentSettings,
  saveWechatPaymentCredentials,
  saveWechatPaymentSettings,
  testWechatPaymentSettings,
  verifyAdminRecent,
  type SecureValueState,
  type WechatPaymentSettings,
} from '../../api/admin'
import { SecretRevealButton } from './SecretRevealButton'

type RecentValues = { reason: string; current_password: string; mfa_code?: string }
type PaymentFormValues = RecentValues & {
  enabled: boolean
  driver: 'local' | 'wechat'; api_version: 'v2' | 'v3'
  merchant_id: string; merchant_certificate_serial: string
  notify_url: string; refund_notify_url: string; timeout_seconds: number
  api_key: string; api_v3_key: string
  clear_api_key: boolean; clear_api_v3_key: boolean
  clear_merchant_certificate: boolean; clear_merchant_private_key: boolean; clear_platform_certificate: boolean
}

function errorText(error: unknown, fallback: string) {
  if (error instanceof ApiError) return error.message
  if (error instanceof Error && error.message) return `${fallback}（${error.message}）`
  return fallback
}

function secretTag(state: SecureValueState) {
  const source = state.source === 'backend' ? '后台' : state.source === 'env' ? '环境变量' : '未配置'
  return <Tag color={state.configured ? 'success' : 'default'}>{state.configured ? `${source}${state.masked ? ` · ${state.masked}` : ''}` : source}</Tag>
}

function statusTags(ready: boolean, status: 'success' | 'failed' | null, enabled: boolean) {
  return <Space wrap>
    <Tag color={enabled ? 'success' : 'default'}>{enabled ? '微信支付已启用' : '微信支付已关闭'}</Tag>
    <Tag color={ready ? 'success' : 'warning'}>{ready ? '配置完整' : '待完善'}</Tag>
    <Tag color={status === 'success' ? 'success' : status === 'failed' ? 'error' : 'default'}>
      {status === 'success' ? '最近测试通过' : status === 'failed' ? '最近测试失败' : '尚未测试'}
    </Tag>
  </Space>
}

function RecentFields() {
  return <section className="third-party-section third-party-verification">
    <Typography.Title level={5}>管理员身份验证</Typography.Title>
    <Form.Item name="reason" label="修改原因" rules={[{ required: true, min: 4, max: 500, message: '请填写至少 4 个字的修改原因。' }]}>
      <Input.TextArea rows={2} maxLength={500} showCount />
    </Form.Item>
    <div className="third-party-two-column">
      <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}><Input.Password autoComplete="current-password" /></Form.Item>
      <Form.Item name="mfa_code" label="MFA 验证码（已启用时必填）"><Input inputMode="numeric" maxLength={6} /></Form.Item>
    </div>
  </section>
}

export function WechatPaymentPanel() {
  const [payment, setPayment] = useState<WechatPaymentSettings | null>(null)
  const [denied, setDenied] = useState(false)
  const [busy, setBusy] = useState('')
  const [privateKey, setPrivateKey] = useState<UploadFile | null>(null)
  const [merchantCertificate, setMerchantCertificate] = useState<UploadFile | null>(null)
  const [platformCertificate, setPlatformCertificate] = useState<UploadFile | null>(null)
  const [paymentForm] = Form.useForm<PaymentFormValues>()
  const apiVersion = Form.useWatch('api_version', paymentForm) ?? payment?.api_version ?? 'v3'
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    try {
      const paymentValue = await getWechatPaymentSettings()
      setPayment(paymentValue)
      paymentForm.setFieldsValue({
        enabled: paymentValue.enabled,
        driver: paymentValue.driver, api_version: paymentValue.api_version,
        merchant_id: paymentValue.merchant_id,
        merchant_certificate_serial: paymentValue.merchant_certificate_serial,
        notify_url: paymentValue.notify_url, refund_notify_url: paymentValue.refund_notify_url,
        timeout_seconds: paymentValue.timeout_seconds, api_key: '', api_v3_key: '',
        clear_api_key: false, clear_api_v3_key: false,
        clear_merchant_certificate: false, clear_merchant_private_key: false, clear_platform_certificate: false,
        reason: '', current_password: '', mfa_code: '',
      })
    } catch (error) {
      if (error instanceof ApiError && error.status === 403) { setDenied(true); return }
      messageApi.error(errorText(error, '微信支付配置加载失败。'))
    }
  }, [messageApi, paymentForm])

  useEffect(() => { void load() }, [load])

  const verifyRecent = async (values: RecentValues) => {
    await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
  }

  const savePayment = async () => {
    try {
      const values = await paymentForm.validateFields(); setBusy('payment-save'); await verifyRecent(values)
      const text = (value: unknown) => String(value ?? '').trim()
      let updated = await saveWechatPaymentSettings({
        reason: text(values.reason), enabled: values.enabled, driver: values.driver, api_version: values.api_version,
        merchant_id: text(values.merchant_id),
        merchant_certificate_serial: text(values.merchant_certificate_serial), notify_url: text(values.notify_url),
        refund_notify_url: text(values.refund_notify_url), timeout_seconds: Number(values.timeout_seconds),
      })
      const clears = ['api_key', 'api_v3_key', 'merchant_certificate', 'merchant_private_key', 'platform_certificate'].filter((field) => values[`clear_${field}` as keyof PaymentFormValues])
      if (values.api_key || values.api_v3_key || privateKey?.originFileObj || merchantCertificate?.originFileObj || platformCertificate?.originFileObj || clears.length) {
        updated = await saveWechatPaymentCredentials({
          reason: text(values.reason), apiKey: text(values.api_key) || undefined, apiV3Key: text(values.api_v3_key) || undefined,
          privateKey: privateKey?.originFileObj, merchantCertificate: merchantCertificate?.originFileObj,
          platformCertificate: platformCertificate?.originFileObj, clear: clears,
        })
      }
      setPayment(updated); setPrivateKey(null); setMerchantCertificate(null); setPlatformCertificate(null)
      paymentForm.setFieldsValue({
        api_key: '', api_v3_key: '', clear_api_key: false, clear_api_v3_key: false,
        clear_merchant_certificate: false, clear_merchant_private_key: false, clear_platform_certificate: false,
        reason: '', current_password: '', mfa_code: '',
      })
      messageApi.success('微信支付配置、密钥和证书已保存。')
    } catch (error) { messageApi.error(errorText(error, '微信支付配置保存失败。')) } finally { setBusy('') }
  }

  const testPayment = async () => {
    try {
      const values = paymentForm.getFieldsValue(); setBusy('payment-test'); await verifyRecent(values)
      const result = await testWechatPaymentSettings(); messageApi.success(result.message); await load()
    } catch (error) { messageApi.error(errorText(error, '微信支付连接测试失败。')) } finally { setBusy('') }
  }

  if (denied) return <Alert showIcon type="warning" message="仅超级管理员可查看和修改微信支付配置。" description="如需调整，请联系超级管理员操作。" />

  return <>
    {contextHolder}
    <Form form={paymentForm} layout="vertical">
      {payment && <div className="third-party-summary">{statusTags(payment.ready, payment.last_test_status, payment.enabled)}<Button icon={<ApiOutlined />} loading={busy === 'payment-test'} onClick={() => void testPayment()}>测试商户连接</Button></div>}
      <div className="third-party-grid">
        <section className="third-party-section">
          <Typography.Title level={5}>商户参数</Typography.Title>
          <Form.Item
            name="enabled"
            label="启用微信支付"
            valuePropName="checked"
            extra="关闭后所有端都不再展示微信支付；场景渠道里的开关会同时失效。"
          >
            <Switch />
          </Form.Item>
          <div className="third-party-two-column"><Form.Item name="driver" label="支付模式"><Select options={[{ value: 'wechat', label: '真实微信支付' }, { value: 'local', label: '本地模拟（仅开发）' }]} /></Form.Item><Form.Item name="timeout_seconds" label="请求超时"><InputNumber min={1} max={30} addonAfter="秒" style={{ width: '100%' }} /></Form.Item></div>
          <div className="third-party-two-column">
            <Form.Item
              name="api_version"
              label="接口版本"
              extra={apiVersion === 'v2' ? 'V2 只需商户号、APIKEY、AppID，证书与私钥用于退款。' : 'V3 需要证书序列号、APIv3 密钥和平台证书。'}
            >
              <Select options={[{ value: 'v3', label: 'API V3（推荐）' }, { value: 'v2', label: 'API V2（兼容旧商户）' }]} />
            </Form.Item>
            <Form.Item name="merchant_id" label="商户号"><Input /></Form.Item>
          </div>
          {apiVersion === 'v3' && <Form.Item name="merchant_certificate_serial" label="商户证书序列号"><Input /></Form.Item>}
          <Form.Item name="notify_url" label="支付回调 HTTPS 地址"><Input /></Form.Item>
          <Form.Item name="refund_notify_url" label="退款回调 HTTPS 地址"><Input /></Form.Item>
          <Typography.Paragraph type="secondary" style={{ marginBottom: 4 }}>场景 AppID 绑定（由「微信应用」AppID 自动同步）：</Typography.Paragraph>
          <Typography.Text>小程序：{payment?.mini_app_id || '未配置'}</Typography.Text><br />
          <Typography.Text>公众号：{payment?.official_account_app_id || '未配置'}</Typography.Text>
        </section>
        <section className="third-party-section">
          <Typography.Title level={5}>密钥与证书</Typography.Title>
          <SecretRevealButton
            provider="wechat_pay"
            label="查看已保存的完整支付参数"
            fields={[
              { key: 'merchant_id', label: '商户号', env: 'WECHAT_PAYMENT_MERCHANT_ID' },
              { key: 'merchant_certificate_serial', label: '商户证书序列号', env: 'WECHAT_PAYMENT_CERT_SERIAL' },
              { key: 'api_key', label: 'APIKEY（V2）', env: 'WECHAT_PAYMENT_API_KEY' },
              { key: 'api_v3_key', label: 'APIv3 密钥', env: 'WECHAT_PAYMENT_API_V3_KEY' },
              { key: 'notify_url', label: '支付回调地址', env: 'WECHAT_PAYMENT_NOTIFY_URL' },
              { key: 'refund_notify_url', label: '退款回调地址', env: 'WECHAT_PAYMENT_REFUND_NOTIFY_URL' },
              { key: 'merchant_certificate', label: '商户证书 PEM' },
              { key: 'merchant_private_key', label: '商户私钥 PEM' },
              { key: 'platform_certificate', label: '平台证书 PEM' },
            ]}
          />
          <div style={{ height: 12 }} />
          {payment && <>
            {apiVersion === 'v2' ? <>
              <Form.Item name="api_key" label={<Space>APIKEY（32 位）{secretTag(payment.api_key)}</Space>}><Input.Password maxLength={32} autoComplete="new-password" /></Form.Item>
              {payment.api_key.configured && <Form.Item name="clear_api_key" valuePropName="checked"><Checkbox>清除 APIKEY</Checkbox></Form.Item>}
            </> : <>
              <Form.Item name="api_v3_key" label={<Space>APIv3 密钥 {secretTag(payment.api_v3_key)}</Space>}><Input.Password maxLength={32} autoComplete="new-password" /></Form.Item>
              {payment.api_v3_key.configured && <Form.Item name="clear_api_v3_key" valuePropName="checked"><Checkbox>清除 APIv3 密钥</Checkbox></Form.Item>}
            </>}
            <Typography.Text>商户私钥 {secretTag(payment.merchant_private_key)}</Typography.Text>
            <Upload accept=".pem,.key" maxCount={1} fileList={privateKey ? [privateKey] : []} beforeUpload={(file) => { setPrivateKey(file); return false }} onRemove={() => { setPrivateKey(null); return true }}><Button block icon={<CloudUploadOutlined />}>选择商户私钥 PEM</Button></Upload>
            {payment.merchant_private_key.configured && <Form.Item name="clear_merchant_private_key" valuePropName="checked"><Checkbox>清除商户私钥</Checkbox></Form.Item>}
            {apiVersion === 'v2' ? <>
              <Typography.Text>商户证书 {secretTag(payment.merchant_certificate)}</Typography.Text>
              <Upload accept=".pem,.cer,.crt" maxCount={1} fileList={merchantCertificate ? [merchantCertificate] : []} beforeUpload={(file) => { setMerchantCertificate(file); return false }} onRemove={() => { setMerchantCertificate(null); return true }}><Button block icon={<CloudUploadOutlined />}>选择商户证书 PEM（退款用）</Button></Upload>
              {payment.merchant_certificate.configured && <Form.Item name="clear_merchant_certificate" valuePropName="checked"><Checkbox>清除商户证书</Checkbox></Form.Item>}
            </> : <>
              <Typography.Text>平台证书 {secretTag(payment.platform_certificate)}</Typography.Text>
              <Upload accept=".pem,.cer,.crt" maxCount={1} fileList={platformCertificate ? [platformCertificate] : []} beforeUpload={(file) => { setPlatformCertificate(file); return false }} onRemove={() => { setPlatformCertificate(null); return true }}><Button block icon={<CloudUploadOutlined />}>选择微信支付平台证书</Button></Upload>
              {payment.platform_certificate.configured && <Form.Item name="clear_platform_certificate" valuePropName="checked"><Checkbox>清除平台证书</Checkbox></Form.Item>}
            </>}
          </>}
        </section>
      </div>
      <RecentFields />
      <Button type="primary" icon={<SafetyCertificateOutlined />} loading={busy === 'payment-save'} onClick={() => void savePayment()}>保存微信支付配置</Button>
    </Form>
  </>
}
