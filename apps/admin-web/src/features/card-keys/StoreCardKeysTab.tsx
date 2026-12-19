import { useMemo } from 'react'
import { Alert } from 'antd'
import { managerRequest, managerRequestBlob } from '../../api/admin'
import { CardKeyPoolsPanel, type CardKeyAdapter } from './CardKeyPoolsPanel'

/** 门店工作台：门店自有卡密池的导入、批次撤回与字段配置。 */
export function StoreCardKeysTab({ storeId, readOnly = false }: { storeId: string; readOnly?: boolean }) {
  const adapter = useMemo<CardKeyAdapter>(() => ({
    list: (keyword) => {
      const qs = keyword ? `?keyword=${encodeURIComponent(keyword)}` : ''
      return managerRequest(`/store-manager/card-keys${qs}`, storeId)
    },
    detail: (skuId) => managerRequest(`/store-manager/card-keys/${encodeURIComponent(skuId)}`, storeId),
    importFile: (skuId, file, note) => {
      const body = new FormData()
      body.append('file', file)
      if (note) body.append('note', note)
      return managerRequest(`/store-manager/card-keys/${encodeURIComponent(skuId)}/import`, storeId, { method: 'POST', body })
    },
    importText: (skuId, text, note) => managerRequest(`/store-manager/card-keys/${encodeURIComponent(skuId)}/import-text`, storeId, {
      method: 'POST',
      body: JSON.stringify({ text, note: note ?? null }),
    }),
    // 后端返回 CSV 附件，与平台模板下载一致，直接以 Blob 交给前端下载。
    downloadTemplate: (skuId) => managerRequestBlob(`/store-manager/card-keys/${encodeURIComponent(skuId)}/template`, storeId),
    items: (skuId, filters) => {
      const query = new URLSearchParams({ page: String(filters.page), page_size: String(filters.page_size) })
      if (filters.status) query.set('status', filters.status)
      return managerRequest(`/store-manager/card-keys/${encodeURIComponent(skuId)}/items?${query.toString()}`, storeId)
    },
    saveFields: (skuId, input) => managerRequest(`/store-manager/card-keys/${encodeURIComponent(skuId)}/fields`, storeId, {
      method: 'PUT',
      body: JSON.stringify(input),
    }),
    revokeBatch: (batchId, note) => managerRequest(`/store-manager/card-key-batches/${encodeURIComponent(batchId)}/revoke`, storeId, {
      method: 'POST',
      body: JSON.stringify({ note: note ?? null }),
    }),
  }), [storeId])

  return (
    <>
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 12 }}
        title="门店卡密优先发放给本店订单，不足时自动回落到平台公共池。"
        description="付款成功后系统自动发放，无需人工点发货；卡密内容加密存储，列表仅展示脱敏预览。"
      />
      <CardKeyPoolsPanel adapter={adapter} canManage canDecrypt={false} readOnly={readOnly} />
    </>
  )
}
