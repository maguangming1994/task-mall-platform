import { Button, Card, Form, Input, message } from 'antd'
import { useEffect, useState } from 'react'
import { getPaymentCashier, savePaymentCashier, type PaymentCashierTemplate } from '../../../api/admin'
import { PaymentRecentFields, paymentRecentPayload, type PaymentRecentValues } from './RecentFields'

type CashierFormValues = PaymentCashierTemplate & PaymentRecentValues

export function CashierTemplateForm() {
  const [form] = Form.useForm<CashierFormValues>()
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = async () => {
    setLoading(true)
    try {
      const template = await getPaymentCashier()
      form.setFieldsValue({ ...template, reason: '', current_password: '', mfa_code: '' })
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '收银台模板加载失败。')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const save = async () => {
    try {
      const values = await form.validateFields()
      setSaving(true)
      const { brand_name, payment_description, footer_tip, reason, current_password, mfa_code } = values
      await savePaymentCashier({
        brand_name: brand_name.trim(),
        payment_description: payment_description.trim(),
        footer_tip: footer_tip.trim(),
        ...paymentRecentPayload({ reason, current_password, mfa_code }),
      })
      form.setFieldsValue({ reason: '', current_password: '', mfa_code: '' })
      messageApi.success('收银台模板已保存。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '收银台模板保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Card title="收银台模板" loading={loading}>
    {contextHolder}
    <Form form={form} layout="vertical" style={{ maxWidth: 760 }}>
      <Form.Item name="brand_name" label="收银台品牌名称" rules={[{ required: true, message: '请输入品牌名称。' }]}>
        <Input maxLength={80} placeholder="展示在收银台顶部" />
      </Form.Item>
      <Form.Item name="payment_description" label="支付说明" rules={[{ required: true, message: '请输入支付说明。' }]}>
        <Input.TextArea rows={3} maxLength={500} showCount placeholder="说明本次支付内容与注意事项" />
      </Form.Item>
      <Form.Item name="footer_tip" label="底部提示">
        <Input.TextArea rows={3} maxLength={500} showCount placeholder="例如客服、退款或支付安全提示" />
      </Form.Item>
      <PaymentRecentFields />
      <Button type="primary" loading={saving} onClick={() => void save()}>保存收银台模板</Button>
    </Form>
  </Card>
}
