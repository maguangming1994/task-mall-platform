import type { CommunityWechatPayPayload } from '@/api/community-promotion'

/**
 * 复用小程序现有支付调起方式；调用方仍需以服务端支付结果为准。
 * 当前社区置顶与广告投放仅在微信小程序内发起微信支付。
 */
export async function requestCommunityWechatPayment(payload: CommunityWechatPayPayload | null | undefined): Promise<void> {
  if (!payload) throw new Error('支付参数生成失败，请稍后重试。')
  if (payload.sandbox) return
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
