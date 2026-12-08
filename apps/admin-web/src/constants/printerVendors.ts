export interface PrinterVendorFields {
  label: string
  snLabel: string
  snPlaceholder: string
  accountLabel: string
  accountPlaceholder: string
  secretLabel: string
  secretPlaceholder: string
  tip: string
}

export const PRINTER_VENDOR_FIELDS: Record<string, PrinterVendorFields> = {
  feie: {
    label: '飞鹅',
    snLabel: '打印机 SN',
    snPlaceholder: '飞鹅打印机底部 SN',
    accountLabel: '飞鹅账号（user）',
    accountPlaceholder: '飞鹅开放平台注册账号',
    secretLabel: '飞鹅接口密钥（ukey）',
    secretPlaceholder: '飞鹅开放平台 ukey',
    tip: '先在飞鹅开放平台把该 SN 添加到账号下，再填写账号与 ukey。',
  },
  daqu: {
    label: '大趋',
    snLabel: '打印机 SN',
    snPlaceholder: '大趋打印机编号',
    accountLabel: '应用 ID（APPID）',
    accountPlaceholder: '大趋开放平台 APPID',
    secretLabel: '应用密钥（APPKEY）',
    secretPlaceholder: '大趋开放平台 APPKEY',
    tip: '先在大趋开放平台把设备绑定到该 APPID，再填写 APPID 与 APPKEY。',
  },
  shangpeng: {
    label: '商鹏',
    snLabel: '打印机 SN',
    snPlaceholder: '商鹏打印机编号',
    accountLabel: '应用 ID（appid）',
    accountPlaceholder: '商鹏开放平台 appid',
    secretLabel: '应用密钥（appsecret）',
    secretPlaceholder: '商鹏开放平台 appsecret',
    tip: '先在商鹏开放平台完成设备绑定，再填写 appid 与 appsecret。',
  },
}

export function printerVendorFields(vendor?: string | null): PrinterVendorFields {
  return (
    (vendor ? PRINTER_VENDOR_FIELDS[vendor] : undefined) ?? {
      label: vendor || '云打印',
      snLabel: '打印机 SN',
      snPlaceholder: '打印机底部 SN',
      accountLabel: '账号（APPID）',
      accountPlaceholder: '云打印平台账号或 APPID',
      secretLabel: '接口密钥（APPKEY）',
      secretPlaceholder: '云打印平台接口密钥',
      tip: '请先在对应云打印平台完成设备绑定，再填写账号与密钥。',
    }
  )
}