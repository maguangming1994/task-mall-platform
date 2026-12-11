import { useEffect, useState } from 'react'
import { Alert, Button, Form, Input, Typography } from 'antd'
import { LoginOutlined, SafetyCertificateOutlined } from '@ant-design/icons'
import { sendTutorLoginCode, loginTutor, TutorApiError, type TutorSession } from '../../api/tutor'

const { Title, Paragraph } = Typography

export function TutorLoginPage({ onLoggedIn }: { onLoggedIn: (session: TutorSession) => void }) {
  const [form] = Form.useForm<{ phone: string; code: string }>()
  const [sending, setSending] = useState(false)
  const [countdown, setCountdown] = useState(0)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (countdown <= 0) return
    const timer = window.setTimeout(() => setCountdown((value) => value - 1), 1000)
    return () => window.clearTimeout(timer)
  }, [countdown])

  const sendCode = async () => {
    setError(null)
    try {
      const phone = await form.validateFields(['phone'])
      setSending(true)
      await sendTutorLoginCode(phone.phone.trim())
      setCountdown(60)
      form.setFieldValue('code', '')
    } catch (cause) {
      if (cause instanceof TutorApiError) setError(cause.message)
      else if (cause instanceof Error && cause.message) setError(cause.message)
    } finally {
      setSending(false)
    }
  }

  const submit = async (values: { phone: string; code: string }) => {
    setError(null)
    setSubmitting(true)
    try {
      const session = await loginTutor(values.phone.trim(), values.code.trim())
      onLoggedIn(session)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : '登录失败，请稍后再试。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="tutor-login">
      <div className="tutor-login-brand">
        <div className="tutor-login-logo">校</div>
        <Title level={2} style={{ color: '#fff', marginTop: 20 }}>导师工作台</Title>
        <Paragraph style={{ color: 'rgba(255,255,255,.78)', fontSize: 15, maxWidth: 420 }}>
          在电脑上创建课程、编辑章节、上传封面与视频，并提交平台审核。
        </Paragraph>
        <ul className="tutor-login-points">
          <li>课程内容统一存放云存储，学员打开即可播放</li>
          <li>课程草稿、审核状态与学员进度集中查看</li>
          <li>与小程序导师端共用同一账号和课程数据</li>
        </ul>
      </div>

      <div className="tutor-login-panel">
        <div className="tutor-login-card">
          <Title level={3} style={{ marginBottom: 4 }}>手机号登录</Title>
          <Paragraph type="secondary" style={{ marginBottom: 24 }}>
            使用已通过导师认证的手机号登录，验证码 5 分钟内有效。
          </Paragraph>

          {error && <Alert type="error" showIcon message={error} style={{ marginBottom: 16 }} />}

          <Form form={form} layout="vertical" onFinish={submit} requiredMark={false}>
            <Form.Item
              name="phone"
              label="手机号"
              rules={[
                { required: true, message: '请输入手机号' },
                { pattern: /^\+?[0-9]{6,20}$/, message: '手机号格式不正确' },
              ]}
            >
              <Input size="large" placeholder="请输入手机号" autoComplete="tel" />
            </Form.Item>
            <Form.Item
              name="code"
              label="短信验证码"
              rules={[
                { required: true, message: '请输入验证码' },
                { pattern: /^[0-9A-Za-z]{4,10}$/, message: '验证码格式不正确' },
              ]}
            >
              <div className="tutor-code-row">
                <Input size="large" placeholder="请输入验证码" autoComplete="one-time-code" />
                <Button size="large" onClick={sendCode} loading={sending} disabled={countdown > 0}>
                  {countdown > 0 ? `${countdown}s 后重发` : '获取验证码'}
                </Button>
              </div>
            </Form.Item>
            <Button type="primary" size="large" htmlType="submit" block loading={submitting} icon={<LoginOutlined />}>
              登录导师工作台
            </Button>
          </Form>

          <div className="tutor-login-tip">
            <SafetyCertificateOutlined />
            <span>仅已认证导师可进入。未认证请先在微信小程序「我的 → 导师认证」提交申请。</span>
          </div>
        </div>
      </div>
    </div>
  )
}