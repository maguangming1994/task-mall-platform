import type { CashPaymentMethod } from '@/api/orders'
import type {
  PaymentCashierCopy,
  PaymentSceneCode,
  ScenePaymentChannel,
  ScenePaymentConfig,
} from '@/platform/capabilities'
import { useModulesStore } from '@/stores/modules'

const DEFAULT_CASHIER_COPY: PaymentCashierCopy = {
  brand_name: '任务商城',
  payment_description: '请选择支付方式并完成付款',
  footer_tip: '支付结果以订单状态为准',
}

function scenePaymentConfig(scene: PaymentSceneCode): ScenePaymentConfig {
  const capabilities = useModulesStore().capabilities
  const configured = capabilities?.payment_scenes?.[scene]
  if (configured) return configured

  // 旧版服务端没有场景配置时，沿用全局支付方式的顺序与可用状态。
  const channels: ScenePaymentChannel[] = (capabilities?.payment_methods || []).map(item => ({
    code: item.code,
    label: item.label,
    subtitle: null,
    enabled: item.enabled,
    reason: item.reason,
  }))
  return {
    default: channels.find(item => item.enabled)?.code || null,
    channels,
  }
}

export function scenePaymentOptions(scene: PaymentSceneCode): ScenePaymentChannel[] {
  return scenePaymentConfig(scene).channels.filter(item => item.code !== 'saobei' || item.enabled)
}

export function defaultSceneMethod(scene: PaymentSceneCode): CashPaymentMethod | null {
  const config = scenePaymentConfig(scene)
  if (config.default && config.channels.some(item => item.code === config.default && item.enabled)) return config.default
  return config.channels.find(item => item.enabled)?.code || null
}

export function sceneCashierCopy(): PaymentCashierCopy {
  return {
    ...DEFAULT_CASHIER_COPY,
    ...(useModulesStore().capabilities?.payment_cashier || {}),
  }
}

export async function chooseScenePayment(scene: PaymentSceneCode): Promise<CashPaymentMethod | null> {
  // 页面可能直接进入支付流程，先复用模块能力的加载与缓存逻辑。
  await useModulesStore().ensureReady()
  const options = scenePaymentOptions(scene)
  if (!options.length) {
    uni.showToast({ title: '暂无可用支付方式', icon: 'none' })
    return null
  }

  return new Promise((resolve) => {
    uni.showActionSheet({
      itemList: options.map(item => item.enabled ? item.label : `${item.label}（不可用）`),
      success: (result) => {
        const selected = options[result.tapIndex]
        if (!selected) return resolve(null)
        if (!selected.enabled) {
          uni.showToast({ title: selected.reason || '该支付方式暂不可用', icon: 'none' })
          return resolve(null)
        }
        resolve(selected.code)
      },
      // 用户取消与原生面板打开失败都按未选择处理。
      fail: () => resolve(null),
    })
  })
}
