import type { CommunityWechatPayPayload } from '@/api/community-promotion'
import { invokeSaobeiPayment } from '@/platform/saobeiPay'

/**
 * 社区置顶与广告投放支付调起。
 * - 微信通道：小程序内调起 wxpay；
 * - 扫呗通道：小程序 / 公众号调起 JSAPI，外部浏览器跳转收银台。
 * 调用方仍需以服务端支付结果为准。
 */
export async function requestCommunityPayment(payload: CommunityWechatPayPayload | null | undefined): Promise<void> {
  if (!payload) throw new Error('支付参数生成失败，请稍后重试。')
  if (payload.sandbox) return
  if (payload.kind === 'saobei_mini' || payload.kind === 'saobei_jsapi') {
    await invokeSaobeiPayment({
      kind: payload.kind,
      appId: payload.appId || '',
      timeStamp: payload.timeStamp || '',
      nonceStr: payload.nonceStr || '',
      package: payload.package || '',
      signType: payload.signType || 'MD5',
      paySign: payload.paySign || '',
    })

    return
  }
  if (payload.kind === 'saobei_h5' && payload.pay_url) {
    await invokeSaobeiPayment({ kind: 'saobei_h5', pay_url: payload.pay_url })

    return
  }
  // #ifdef MP-WEIXIN
  await uni.requestPayment({
    provider: 'wxpay',
    timeStamp: payload.timeStamp || '',
    nonceStr: payload.nonceStr || '',
    package: payload.package || '',
    signType: payload.signType || 'RSA',
    paySign: payload.paySign || '',
  })
  // #endif
  // #ifndef MP-WEIXIN
  throw new Error('请在微信小程序内完成支付。')
  // #endif
}

/** @deprecated 使用 requestCommunityPayment */
export const requestCommunityWechatPayment = requestCommunityPayment
