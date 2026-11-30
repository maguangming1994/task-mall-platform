export interface SaobeiMiniPayPayload {
  kind: 'saobei_mini' | 'saobei_jsapi'
  appId: string
  timeStamp: string
  nonceStr: string
  package: string
  signType: string
  paySign: string
  sandbox?: boolean
}

export interface SaobeiH5PayPayload {
  kind: 'saobei_h5'
  pay_url: string
  sandbox?: boolean
}

export type SaobeiPayPayload = SaobeiMiniPayPayload | SaobeiH5PayPayload

export function isSaobeiPayPayload(payload: unknown): payload is SaobeiPayPayload {
  if (!payload || typeof payload !== 'object') return false
  const kind = (payload as { kind?: unknown }).kind
  return kind === 'saobei_mini' || kind === 'saobei_jsapi' || kind === 'saobei_h5'
}

/**
 * 调起扫呗支付。
 * - 小程序 / 公众号内：复用微信 JSAPI 参数调起 wxpay；
 * - 外部浏览器：跳转扫呗 H5 收银台，支付完成后由后端回调收口。
 */
export function invokeSaobeiPayment(payload: SaobeiPayPayload): Promise<void> {
  if (payload.kind === 'saobei_h5') {
    if (!payload.pay_url) {
      return Promise.reject(new Error('扫呗收银台地址缺失，请稍后重试。'))
    }
    const payUrl = payload.pay_url
    // #ifdef H5
    window.location.href = payUrl
    return Promise.resolve()
    // #endif
    // #ifndef H5
    return new Promise<void>((resolve, reject) => {
      uni.navigateTo({
        url: `/pages/webview/index?url=${encodeURIComponent(payUrl)}`,
        success: () => resolve(),
        fail: () => reject(new Error('无法打开扫呗收银台。')),
      })
    })
    // #endif
  }

  return new Promise<void>((resolve, reject) => {
    // #ifdef H5
    if (payload.kind === 'saobei_jsapi') {
      import('@/platform/wechatPay')
        .then(({ invokeWechatJsapiPayment }) => invokeWechatJsapiPayment(payload))
        .then(resolve)
        .catch(reject)
      return
    }
    // #endif
    uni.requestPayment({
      provider: 'wxpay',
      timeStamp: payload.timeStamp,
      nonceStr: payload.nonceStr,
      package: payload.package,
      signType: payload.signType || 'MD5',
      paySign: payload.paySign,
      success: () => resolve(),
      fail: (error) => reject(new Error(error?.errMsg || '扫呗支付未完成。')),
    })
  })
}

export const SAOBEI_PAY_LABEL = '扫呗支付'
