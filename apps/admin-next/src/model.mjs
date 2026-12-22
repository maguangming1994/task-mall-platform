// Inputs must already have passed the legacy visibleGroups permission filter.
const campusPaths = new Set(['/operations/carpool', '/mall/second-hand', '/express-pickup',
  '/express-pickup/riders', '/security/campus-addresses'])
const domains = [
  ['运营工作区', ['workbench', 'operations', 'campus-decoration', 'ai-lab']],
  ['用户与任务', ['users', 'tasks']],
  ['校园生活', []],
  ['交易与门店', ['mall', 'orders', 'manager', 'chain-store']],
  ['社区与学习', ['community', 'library']],
  ['商务与渠道', ['talent', 'push', 'channel', 'cps']],
  ['财务与结算', ['finance']],
  ['平台管理', ['config', 'security']]
]

export function workspaces(groups) {
  const spaces = domains.map(([label]) => ({label, pages: []}))
  for (const group of groups) {
    for (const page of group.pages) {
      const index = campusPaths.has(page.path) ? 2 : domains.findIndex(([, keys]) => keys.includes(group.key))
      if (index < 0) throw new Error('未映射业务域 ' + group.key)
      spaces[index].pages.push(page)
    }
  }
  return spaces.filter(space => space.pages.length)
}

export function campusOptions(admin) {
  if (admin.roles.includes('super_admin')) return null
  return admin.roles.some(r => ['campus_agent', 'region_agent'].includes(r)) ? admin.campuses : null
}

export function initialScope(options, stored) {
  return options?.find(c => c.id === stored)?.id ?? options?.find(c => c.is_primary)?.id ?? options?.[0]?.id ?? null
}

const queues = [
  ['task_submissions_pending', '任务交单', '/tasks/audit'],
  ['identity_verifications_pending', '实名申请', '/users/identity-review'],
  ['community_posts_pending', '社区帖子', '/content-audit/posts'],
  ['community_comments_pending', '评论复核', '/content-audit/comments'],
  ['community_reports_pending', '社区举报', '/community'],
  ['second_hand_pending', '闲置发布', '/mall/second-hand'],
  ['materials_pending', '资料审核', '/material/audit'],
  ['material_reports_pending', '资料举报', '/material/requests'],
  ['refunds_pending', '退款申请', '/after-sales'],
  ['second_hand_refunds_pending', '闲置仲裁', '/reviews/second-hand']
]

export function pending(summary, pages) {
  return queues.filter(([key,, path]) => Number.isSafeInteger(summary[key]) && summary[key] >= 0 &&
    pages.some(page => page.path === path))
    .map(([key, label, path]) => ({key, label, path, count: summary[key]}))
    .sort((a, b) => b.count - a.count)
}
