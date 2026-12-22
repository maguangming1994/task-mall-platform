// A visible navigation group alone does not grant access to every queue.
export const arbitration = '/reviews/second-hand'
const registry = [
  ['/tasks/audit','任务交单','task.review'],
  ['/tasks/publish-approvals','任务发布','finance.manage'],
  ['/tasks/talent-publishers','达人发布人','task.publisher_review'],
  ['/users/identity-review','实名认证','identity.review'],
  ['/content-audit/posts','社区帖子','community.review'],
  ['/content-audit/comments','社区评论','community.review'],
  ['/community','社区举报','community.review'],
  ['/mall/second-hand','闲置发布','community.review'],
  ['/material/audit','资料发布','material.manage'],
  ['/material/requests','资料举报','material.manage'],
  ['/course/review','课程审核','course.view','course.review'],
  ['/course/applications','导师认证','course.application_review'],
  ['/talent/applications','达人入驻','talent.view','talent.review'],
  ['/talent/task-audit','达人任务','task.review'],
  ['/talent/profile-changes','达人资料变更','talent.view','talent.review'],
  ['/express-pickup/riders','骑手认证','express_pickup.manage'],
  ['/ai-lab/reviews','AI 内容','ai_lab.review'],
  ['/push/reviews','地推申请与交单','push.view','push.review'],
  ['/after-sales','商城退款','after_sale.review'],
  [arbitration,'闲置仲裁','after_sale.review']
]

export function reviewAccess(groups, permissions) {
  const granted = new Set(permissions)
  const entries = groups.flatMap(g=>g.pages)
  const rules = registry.filter(([path,,...needs]) =>
    entries.some(p=>p.path===(path===arbitration?'/after-sales':path)) && needs.every(code=>granted.has(code)))
  const reviews = rules.map(([path,title])=>({path,title}))
  // Preserve authorized read-only business pages outside the decision queue.
  const visible = groups.map(group => {
    const pages = group.pages.filter(p=>{
      const rule = registry.find(([path])=>path===p.path)
      if (!rule || p.path==='/after-sales') return true
      return granted.has(rule[2])
    })
    const audit=pages.findIndex(p=>p.path==='/tasks/audit')
    if(audit!==-1) pages[audit]={...pages[audit],title:'交单审核',description:'核对用户提交的任务步骤、凭证和补交记录。'}
    if(audit!==-1) pages.splice(audit+1,0,{path:'/tasks/rewards',title:'奖励对账',description:'核对缺单、等待超时和失败重试。'})
    if (pages.some(p=>p.path==='/after-sales') && granted.has('after_sale.review')) {
      pages.push({path:arbitration,title:'闲置仲裁'})
    }
    return {...group,pages}
  })
  const summary = ['task.review','community.review','material.manage','after_sale.review','identity.review']
    .some(code=>granted.has(code))
  return {visible, reviews, summary}
}
