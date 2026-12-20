// Each range is inclusive. The frame number is the design index, not a route number.
const ranges = {
  meui: [[3,1],[15,2]], market: [[3,3],[6,4]], community: [[6,6],[9,5]],
  mall: [[7,7],[15,8],[24,9]], 'campus-ui': [[6,10],[12,11]],
  life: [[9,12],[15,13]], parcel: [[6,14]], promo: [[6,15]],
  study: [[12,16]], talent: [[15,17]], tasks: [[9,18],[15,19]],
  'circle-ui': [[18,20],[33,21]], ai: [[6,22]], login: [[6,23]], 'card-key': [[4,24]],
}
const names = {
  meui: ['01-account','02-services','03-notifications','04-user-activity','05-follows','06-account-security',
    '07-assets','08-assets-detail','09-wallet-recharge','10-withdraw','11-bank-cards','12-identity-verification',
    '13-privacy','14-data-export','15-account-cancel'],
  market: ['01-live','02-live','03-edit','04-my','05-buyer','06-buyer0'],
  community: {6:'community-entry',7:'community-detail',8:'community-exit'},
}
// 2026-12-19 最新人工核查截图：圈子首页、动态、任务、课程、我的圈子优先使用 b25。
const verified = {
  'circle-ui-4': '../b25/home-mock.png',
  'circle-ui-5': '../b25/posts-mock.png',
  'circle-ui-10': '../b25/tasks-mock.png',
  'circle-ui-13': '../b25/courses-mock.png',
  'circle-ui-33': '../b25/mine-mock.png',
}
export function capturePath(id,n) {
  const override = verified[`${id}-${n}`]
  if (override) return override
  const [,batch] = ranges[id].find(([last])=>n<=last)
  const name = names[id]?.[n-1] || String(n).padStart(2,'0')
  return '../c12/b'+String(batch).padStart(2,'0')+'/'+name+'.png'
}
