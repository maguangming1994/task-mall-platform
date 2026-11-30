import { Form, Input, Typography } from 'antd'

export interface PaymentRecentValues {
  reason: string
  current_password: string
  mfa_code?: string
}

// eslint-disable-next-line react/only-export-components
export function paymentRecentPayload(values: PaymentRecentValues) {
  return {
    reason: values.reason.trim(),
    current_password: values.current_password,
    mfa_code: values.mfa_code?.trim() || undefined,
  }
}

export function PaymentRecentFields() {
  return <section className="third-party-section third-party-verification">
    <Typography.Title level={5}>管理员身份验证</Typography.Title>
    <Form.Item name="reason" label="修改原因" rules={[{ required: true, min: 4, max: 500, message: '请填写至少 4 个字的修改原因。' }]}>
      <Input.TextArea rows={2} maxLength={500} showCount />
    </Form.Item>
    <div className="third-party-two-column">
      <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}>
        <Input.Password autoComplete="current-password" />
      </Form.Item>
      <Form.Item name="mfa_code" label="MFA 验证码（已启用时必填）">
        <Input inputMode="numeric" maxLength={6} />
      </Form.Item>
    </div>
  </section>
}
