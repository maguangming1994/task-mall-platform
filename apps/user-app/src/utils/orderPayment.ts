import { createPayment, type Payment } from '@/api/orders'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'
import { invokeWechatJsapiPayment } from '@/platform/wechatPay'

const PENDING_PAYMENT_STORAGE_KEY = 'task_mall_pending_payment'

export interface StartedOrderPayment {
  payment: Payment
  /** true 表示已交给外部收银台跳转，调用方不要再做页面导航。 */
  redirected: boolean
}

/**
 * 下单成功后立即创建支付单并调起收银台。
 * 支付是否到账由 payment-result 页面轮询确认，这里只负责发起。
 */
export async function startOrderPayment(token: string, orderId: string): Promise<StartedOrderPayment> {
  const payment = await createPayment(token, orderId, `payment-${orderId}-${Date.now()}`)
  if (payment.status === 'succeeded') return { payment, redirected: false }
  uni.setStorageSync(PENDING_PAYMENT_STORAGE_KEY, { paymentId: payment.id, orderId: payment.order_id })
  try {
    const redirected = await invokePaymentClient(payment)
    return { payment, redirected }
  } catch (error) {
    clearPendingPayment(payment.order_id)
    throw error
  }
}

function clearPendingPayment(orderId: string) {
  const stored = uni.getStorageSync(PENDING_PAYMENT_STORAGE_KEY) as { orderId?: string } | null
  if (stored?.orderId === orderId) uni.removeStorageSync(PENDING_PAYMENT_STORAGE_KEY)
}

async function invokePaymentClient(payment: Payment): Promise<boolean> {
  const payload = payment.client_payload
  if (!payload || payload.kind === 'wallet') return false
  if (payload.sandbox) {
    uni.showToast({ title: '本地模拟支付单已创建，正在查询结果', icon: 'none' })
    return false
  }
  if (payload.kind === 'saobei_h5') {
    await invokeSaobeiPayment(payload)
    return true
  }
  if (payload.kind === 'saobei_mini' || payload.kind === 'saobei_jsapi') {
    await invokeSaobeiPayment(payload)
    return false
  }
  if (payload.kind === 'mweb') {
    // #ifdef H5
    const returnUrl = new URL(window.location.href)
    returnUrl.searchParams.set('resumePayment', payment.id)
    returnUrl.searchParams.set('resumeOrder', payment.order_id)
    returnUrl.searchParams.set('paymentId', payment.id)
    const separator = payload.mweb_url.includes('?') ? '&' : '?'
    window.location.assign(`${payload.mweb_url}${separator}redirect_url=${encodeURIComponent(returnUrl.toString())}`)
    // #endif
    return true
  }
  // #ifdef H5
  if (payload.kind === 'jsapi') await invokeWechatJsapiPayment(payload)
  // #endif
  // #ifdef MP-WEIXIN
  await uni.requestPayment({
    provider: 'wxpay',
    timeStamp: payload.timeStamp,
    nonceStr: payload.nonceStr,
    package: payload.package,
    signType: payload.signType || 'RSA',
    paySign: payload.paySign,
  })
  // #endif
  return false
}

export function paymentErrorMessage(error: unknown): string {
  if (error && typeof error === 'object' && 'errMsg' in error) {
    const message = String((error as { errMsg?: string }).errMsg || '')
    if (message.includes('cancel')) return '已取消支付'
    if (message) return '支付未完成，请重试'
  }
  if (error instanceof Error && error.message) return error.message
  return '支付未完成，请重试'
}
