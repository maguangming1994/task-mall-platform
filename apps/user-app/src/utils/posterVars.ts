// 海报文案占位符：后台可插入 {campus_name}/{label}/{year} 等，绘制海报时用真实数据替换。
const CAMPUS_SUFFIXES = [
  '职业技术学院', '高等专科学校', '职业学院', '工业大学', '科技大学',
  '理工大学', '师范大学', '财经大学', '政法大学', '医科大学', '中医药大学',
  '农业大学', '海洋大学', '民族大学', '外国语大学', '语言大学', '传媒大学',
  '体育大学', '艺术学院', '美术学院', '音乐学院', '电影学院', '大学', '学院',
  '学校', '职业', '专科', '高等', '院校', '校区',
]

export interface PosterVarSource {
  label?: string | null
  title?: string | null
  content?: string | null
  campusName?: string | null
  storeName?: string | null
  customParams?: Record<string, string> | null
}

/** 和后端 PosterTemplateService::resolveVars 的简称规则保持一致。 */
export function shortCampusName(name?: string | null): string {
  let short = String(name ?? '').trim()
  for (const suffix of CAMPUS_SUFFIXES) {
    if (short.endsWith(suffix) && short.length > suffix.length + 1) {
      short = short.slice(0, -suffix.length)
      break
    }
  }
  const chars = Array.from(short)
  return chars.length > 6 ? chars.slice(0, 4).join('') : short
}

export function buildPosterVars(source: PosterVarSource, now = new Date()): Record<string, string> {
  const campusName = String(source.campusName ?? '').trim()
  const year = now.getFullYear()
  return {
    campus_name: campusName,
    campus_short: shortCampusName(campusName),
    label: String(source.label ?? ''),
    title: String(source.title ?? ''),
    content: String(source.content ?? ''),
    store: String(source.storeName ?? '').trim(),
    year: String(year),
    date: `${year}年${now.getMonth() + 1}月${now.getDate()}日`,
    ...(source.customParams ?? {}),
  }
}

/** 只替换白名单占位符；未知占位符原样保留，避免误删文案。 */
export function applyPosterVars(text: string | null | undefined, vars: Record<string, string>): string {
  return String(text ?? '').replace(/\{([a-z][a-z0-9_]*)\}/g, (match, key: string) => (key in vars ? vars[key] : match))
}
