import { Alert, Form, Input, Modal, message } from 'antd'
import { useCallback, useEffect, useRef, useState } from 'react'
import { ApiError, setRecentVerificationHandler, verifyAdminRecent } from '../../api/admin'
import { useAdminAuth } from './AdminAuthContext'
import { rememberBrowserPassword } from './browserPassword'

interface VerifyFormValues {
  current_password: string
  mfa_code?: string
}

/**
 * 全局近期验证弹窗：任意页面收到 ADMIN_RECENT_VERIFICATION_REQUIRED 时统一弹出，
 * 核验通过后由请求层自动重放原操作，避免各页面只提示错误却无法继续。
 */
export function RecentVerificationGate() {
  const { admin } = useAdminAuth()
  const [messageApi, messageContext] = message.useMessage()
  const [form] = Form.useForm<VerifyFormValues>()
  const [open, setOpen] = useState(false)
  const [verifying, setVerifying] = useState(false)
  const resolveRef = useRef<((verified: boolean) => void) | null>(null)

  useEffect(() => {
    setRecentVerificationHandler(() => new Promise<boolean>((resolve) => {
      resolveRef.current = resolve
      form.setFieldsValue({ current_password: '', mfa_code: '' })
      setOpen(true)
    }))
    return () => {
      setRecentVerificationHandler(null)
      resolveRef.current?.(false)
      resolveRef.current = null
    }
  }, [form])

  const settle = useCallback((verified: boolean) => {
    resolveRef.current?.(verified)
    resolveRef.current = null
    setOpen(false)
    setVerifying(false)
    form.resetFields()
  }, [form])

  const submit = async (values: VerifyFormValues) => {
    setVerifying(true)
    try {
      await verifyAdminRecent(values.current_password, values.mfa_code?.trim() || undefined)
      if (admin?.account) void rememberBrowserPassword(admin.account, values.current_password)
      messageApi.success('身份已核验，正在继续刚才的操作。')
      settle(true)
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '身份核验失败，请重试。')
      setVerifying(false)
    }
  }

  return (
    <>
      {messageContext}
      <Modal
        title="操作前请再次核验身份"
        open={open}
        onCancel={() => { if (!verifying) settle(false) }}
        onOk={() => form.submit()}
        confirmLoading={verifying}
        cancelButtonProps={{ disabled: verifying }}
        maskClosable={!verifying}
        keyboard={!verifying}
        okText="核验并继续"
        cancelText="取消"
        destroyOnHidden
        // 页面可能已有弹窗或抽屉打开，核验框必须压在最上层，避免被遮罩挡住。
        zIndex={3000}
      >
        <Alert
          showIcon
          type="warning"
          style={{ marginBottom: 16 }}
          message="该操作需要近期完成密码或 MFA 验证。核验通过后会自动重试刚才的操作。"
        />
        <Form<VerifyFormValues> form={form} layout="vertical" onFinish={(values) => void submit(values)}>
          <Form.Item name="current_password" label="当前管理员密码" rules={[{ required: true, message: '请输入当前管理员密码。' }]}>
            <Input.Password autoComplete="current-password" />
          </Form.Item>
          {admin?.requires_mfa ? (
            <Form.Item name="mfa_code" label="动态验证码或恢复码" rules={[{ required: true, message: '请输入动态验证码或恢复码。' }]}>
              <Input autoComplete="one-time-code" />
            </Form.Item>
          ) : null}
        </Form>
      </Modal>
    </>
  )
}
