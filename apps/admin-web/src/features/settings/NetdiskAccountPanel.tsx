import { Alert, Button, Descriptions, Form, Input, InputNumber, Space, Tag, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError, connectNetdiskAccount, disconnectNetdiskAccount, getNetdiskAccount, verifyAdminRecent,
  type NetdiskAccount,
} from '../../api/admin'
import { NetdiskAuthorizeWizard } from './NetdiskAuthorizeWizard'

type FormValues = {
  access_token: string
  refresh_token?: string
  client_id?: string
  client_secret?: string
  expires_in: number
  reason: string
  current_password: string
  mfa_code?: string
}

/**
 * 阿里云盘个人账号授权：用于分享链接的转存下载。
 * 非官方接口，可能失效；失败会自动提示改用 ZIP / 批量上传。
 */
export function NetdiskAccountPanel() {
  const [form] = Form.useForm<FormValues>()
  const [account, setAccount] = useState<NetdiskAccount | null>(null)
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      setAccount(await getNetdiskAccount())
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '网盘账号状态加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const verify = async (values: FormValues) => {
    await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
  }

  const connect = async () => {
    try {
      const values = await form.validateFields()
      if (!values.access_token?.trim()) {
        messageApi.warning('请粘贴 access_token，或直接使用上方「扫码授权」。')

        return
      }
      setSubmitting(true)
      await verify(values)
      const updated = await connectNetdiskAccount({
        access_token: values.access_token.trim(),
        refresh_token: values.refresh_token?.trim() || '',
        client_id: values.client_id?.trim() || '',
        client_secret: values.client_secret?.trim() || '',
        expires_in: values.expires_in,
        reason: values.reason.trim(),
      })
      setAccount(updated)
      form.resetFields(['access_token', 'refresh_token', 'client_id', 'client_secret', 'reason', 'current_password', 'mfa_code'])
      messageApi.success('网盘账号已绑定。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '绑定失败，请检查 token。')
    } finally {
      setSubmitting(false)
    }
  }

  const disconnect = async () => {
    try {
      const values = await form.validateFields(['reason', 'current_password', 'mfa_code'])
      setSubmitting(true)
      await verify(values as FormValues)
      setAccount(await disconnectNetdiskAccount(values.reason.trim()))
      messageApi.success('已解绑并删除本地凭证。')
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '解绑失败。')
    } finally {
      setSubmitting(false)
    }
  }

  return <Form form={form} layout="vertical" initialValues={{ expires_in: 7200 }} disabled={loading}>
    {contextHolder}
    <Alert
      showIcon type="warning"
      message="个人账号中转下载（非官方接口）"
      description="阿里云盘已关闭未登录下载，个人开发者申请也暂停。绑定一个账号后，系统会把分享文件转存到该账号、下载、再自动删除中转副本。接口可能随阿里调整而失效，届时请改用 ZIP 或批量上传。强烈建议使用专用小号，token 已加密存储且界面只显示掩码。"
    />
    <section className="third-party-section">
      {account?.needs_reauth && <Alert
        showIcon type="error" style={{ marginBottom: 16 }}
        message="网盘授权已过期"
        description="个人 token 有效期有限（通常约 2 小时），过期后网盘导入会失败。点击「扫码 / 登录授权」重新登录一次即可，无需再手动抓 token。"
      />}
      <Space wrap style={{ marginBottom: 16 }}>
        <NetdiskAuthorizeWizard onSuccess={setAccount} />
        <Tag color={account?.connected ? 'success' : 'default'}>{account?.connected ? '已绑定' : '未绑定'}</Tag>
        {account?.connected && <Tag color={account.expired ? 'error' : 'processing'}>{account.expired ? 'token 已过期，需重新授权' : 'token 有效'}</Tag>}
        {account?.connected && !account.expired && account.seconds_remaining > 0 && <Tag>剩余约 {Math.max(1, Math.round(account.seconds_remaining / 60))} 分钟</Tag>}
        {account?.can_refresh && <Tag color="success">支持自动刷新</Tag>}
      </Space>
      {account?.connected && <Descriptions size="small" column={1} bordered style={{ marginBottom: 16 }}>
        <Descriptions.Item label="账号昵称">{account.nickname ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="user_id">{account.user_id ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="drive_id">{account.drive_id ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="token">{account.access_token_preview ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="过期时间">{account.expires_at ?? '-'}</Descriptions.Item>
      </Descriptions>}

      <Form.Item name="access_token" label="access_token（手动粘贴，备用）" extra="优先用上方「扫码授权」；此处用于扫码通道失效时的兜底，登录网页版后在请求头 Authorization: Bearer 后面那串即是。">
        <Input.TextArea rows={3} autoComplete="off" placeholder="粘贴 token，保存后立即校验并加密存储" />
      </Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="refresh_token" label="refresh_token（可选）"><Input autoComplete="off" /></Form.Item>
        <Form.Item name="expires_in" label="有效期"><InputNumber min={300} max={86400} addonAfter="秒" style={{ width: '100%' }} /></Form.Item>
      </div>
      <div className="third-party-two-column">
        <Form.Item name="client_id" label="client_id（可选，自动刷新用）" extra="官方应用审核通过后填写即可自动续期。"><Input autoComplete="off" /></Form.Item>
        <Form.Item name="client_secret" label="client_secret（可选）"><Input.Password autoComplete="new-password" /></Form.Item>
      </div>
      <Form.Item name="reason" label="操作原因" rules={[{ required: true, min: 4, message: '请填写至少 4 个字的原因。' }]}><Input maxLength={500} placeholder="如：绑定素材专用小号用于网盘导入" /></Form.Item>
      <div className="third-party-two-column">
        <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}><Input.Password autoComplete="current-password" /></Form.Item>
        <Form.Item name="mfa_code" label="MFA 验证码（如已开启）"><Input maxLength={12} /></Form.Item>
      </div>
      <Space>
        <Button loading={submitting} onClick={() => void connect()}>手动粘贴绑定</Button>
        <Button danger disabled={!account?.connected} loading={submitting} onClick={() => void disconnect()}>解绑并删除凭证</Button>
      </Space>
    </section>
  </Form>
}
