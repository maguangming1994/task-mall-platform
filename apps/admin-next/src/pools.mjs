export const amounts=['total_amount','locked_amount','issued_amount','available_amount']
export function summarizePools(items){
  const pools=new Map(),groups=new Map()
  for(const p of items){
    if(!p.id || !['wallet_cash','points','coupon'].includes(p.asset_type) ||
      (p.asset_type==='coupon' && !p.coupon_template_id) ||
      amounts.some(k=>!Number.isSafeInteger(p[k]) || p[k]<0))throw Error('预算池数据不完整')
    const previous=pools.get(p.id)
    if(previous){
      if(['asset_type','coupon_template_id','version',...amounts].some(k=>p[k]!==previous[k]))throw Error('同一预算池存在不同快照')
      continue
    }
    pools.set(p.id,p)
    const id=p.asset_type==='coupon'?'coupon:'+p.coupon_template_id:p.asset_type
    const group=groups.get(id)||{id,asset_type:p.asset_type,coupon_template_id:p.coupon_template_id,items:[]}
    group.items.push(p)
    for(const key of amounts){
      group[key]=(group[key]??0)+p[key]
      if(!Number.isSafeInteger(group[key]))throw Error('预算合计超出显示范围')
    }
    groups.set(id,group)
  }
  return [...groups.values()]
}
