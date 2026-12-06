import type { StoreProductOptionGroup } from '@/api/stores'

export type StoreOptionType = 'attribute' | 'topping'

export interface StoreOptionSelection {
  name: string
  options: string[]
}

export interface StoreOptionPayload {
  attributes: StoreOptionSelection[]
  toppings: StoreOptionSelection[]
}

export interface StoreOptionSnapshotRow {
  type: StoreOptionType
  group_name: string
  option: string
}

const optionKey = (type: StoreOptionType, name: string) => `${type}:${name}`

function seedGroup(type: StoreOptionType, group: StoreProductOptionGroup, target: Record<string, string[]>) {
  if (group.min <= 0 || group.options.length === 0) return
  const count = group.selection === 'single' ? 1 : Math.min(group.min, group.max > 0 ? group.max : group.min)
  target[optionKey(type, group.name)] = group.options.slice(0, count).map((option) => option.name)
}

/** 为必选分组填入默认选项，避免用户未操作就无法下单。 */
export function defaultOptionPayload(
  attributes: StoreProductOptionGroup[],
  toppings: StoreProductOptionGroup[],
): StoreOptionPayload {
  const selected: Record<string, string[]> = {}
  for (const group of attributes) seedGroup('attribute', group, selected)
  for (const group of toppings) seedGroup('topping', group, selected)

  return payloadFromRecord(selected)
}

export function payloadFromRecord(selected: Record<string, string[]>): StoreOptionPayload {
  const attributes: StoreOptionSelection[] = []
  const toppings: StoreOptionSelection[] = []
  for (const [key, options] of Object.entries(selected)) {
    if (options.length === 0) continue
    const separator = key.indexOf(':')
    if (separator < 0) continue
    const type = key.slice(0, separator)
    const name = key.slice(separator + 1)
    if (!name) continue
    ;(type === 'topping' ? toppings : attributes).push({ name, options: [...options] })
  }

  return { attributes, toppings }
}

/** 把购物车/订单里的选项快照还原成提交结构。 */
export function payloadFromSnapshot(snapshot: StoreOptionSnapshotRow[] | undefined | null): StoreOptionPayload {
  const selected: Record<string, string[]> = {}
  for (const row of snapshot || []) {
    const key = optionKey(row.type === 'topping' ? 'topping' : 'attribute', row.group_name)
    ;(selected[key] ||= []).push(row.option)
  }

  return payloadFromRecord(selected)
}

export function selectionRecord(payload: StoreOptionPayload): Record<string, string[]> {
  const selected: Record<string, string[]> = {}
  for (const group of payload.attributes) selected[optionKey('attribute', group.name)] = [...group.options]
  for (const group of payload.toppings) selected[optionKey('topping', group.name)] = [...group.options]
  return selected
}

export function optionSelectionAmount(
  attributes: StoreProductOptionGroup[],
  toppings: StoreProductOptionGroup[],
  payload: StoreOptionPayload,
): number {
  const record = [['attribute', attributes, payload.attributes], ['topping', toppings, payload.toppings]] as const
  let amount = 0
  for (const [, groups, selections] of record) {
    for (const group of groups) {
      const picked = selections.find((item) => item.name === group.name)?.options || []
      for (const name of picked) {
        amount += group.options.find((option) => option.name === name)?.cash_amount || 0
      }
    }
  }

  return amount
}

export function optionSelectionText(payload: StoreOptionPayload): string {
  const rows = [...payload.attributes, ...payload.toppings].filter((group) => group.options.length > 0)
  return rows.map((group) => `${group.name}：${group.options.join('/')}`).join('；')
}

export function validateOptionSelection(
  attributes: StoreProductOptionGroup[],
  toppings: StoreProductOptionGroup[],
  payload: StoreOptionPayload,
): string | null {
  const record = [['attribute', attributes, payload.attributes], ['topping', toppings, payload.toppings]] as const
  for (const [, groups, selections] of record) {
    for (const group of groups) {
      const picked = selections.find((item) => item.name === group.name)?.options || []
      if (picked.length < group.min) return group.min === 1 ? `请选择${group.name}` : `${group.name}至少选择 ${group.min} 项`
      if (group.max > 0 && picked.length > group.max) return `${group.name}最多选择 ${group.max} 项`
    }
  }

  return null
}
