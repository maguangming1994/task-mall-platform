export function talentArtwork(title: string, category?: string | null) {
  const subject = title + (category || '')
  if (/征集|推广|宣传|招募/.test(title)) return 'broadcast'
  if (/学习|笔记|攻略|测评/.test(title)) return 'writing'
  if (/拍摄|视频|剪辑/.test(subject)) return 'video'
  if (/图片|图文|摄影|打卡/.test(subject)) return 'photo'
  return 'broadcast'
}
