#!/usr/bin/env node
/**
 * 本地小红书公开数据采集 Agent。
 *
 * 用法：
 *   AGENT_API_BASE=https://example.com/api/v1 \
 *   AGENT_TOKEN=与 TASK_PUBLIC_DATA_AGENT_TOKEN 一致 \
 *   AGENT_ID=office-pc-1 \
 *   node scripts/public-data-agent/agent.mjs
 *
 * 可选：
 *   AGENT_POLL_INTERVAL_MS=5000    空闲轮询间隔
 *   AGENT_REQUEST_INTERVAL_MS=2000 两次小红书请求之间的最小间隔
 *   AGENT_LIMIT=5                  每次领取任务数，最大 20
 *   AGENT_MAX_FAILURES=5           连续失败熔断阈值
 *   AGENT_CIRCUIT_COOLDOWN_MS=300000 本地熔断冷却时间
 */

const config = {
  apiBase: (process.env.AGENT_API_BASE || '').replace(/\/+$/, ''),
  token: process.env.AGENT_TOKEN || '',
  agentId: process.env.AGENT_ID || 'local-agent',
  pollIntervalMs: Number(process.env.AGENT_POLL_INTERVAL_MS || 5000),
  requestIntervalMs: Number(process.env.AGENT_REQUEST_INTERVAL_MS || 2000),
  limit: Math.min(20, Math.max(1, Number(process.env.AGENT_LIMIT || 5))),
  maxFailures: Math.max(1, Number(process.env.AGENT_MAX_FAILURES || 5)),
  circuitCooldownMs: Math.max(30000, Number(process.env.AGENT_CIRCUIT_COOLDOWN_MS || 300000)),
  timeoutMs: Math.max(5000, Number(process.env.AGENT_TIMEOUT_MS || 15000)),
  maxRedirects: Math.min(8, Math.max(0, Number(process.env.AGENT_MAX_REDIRECTS || 4))),
}

const LONG_HOSTS = new Set(['xiaohongshu.com', 'www.xiaohongshu.com'])
const SHORT_HOSTS = new Set(['xhslink.com', 'www.xhslink.com'])
const ALL_HOSTS = new Set([...LONG_HOSTS, ...SHORT_HOSTS])
const METRIC_FIELDS = {
  like: ['likedCount', 'likeCount'],
  comment: ['commentCount'],
  collect: ['collectedCount', 'collectCount'],
  share: ['sharedCount', 'shareCount'],
  play: ['playCount'],
  view: ['viewCount'],
}

let lastRequestAt = 0
let consecutiveFailures = 0
let circuitOpenUntil = 0
let stopping = false

function log(message, extra) {
  const suffix = extra === undefined ? '' : ` ${JSON.stringify(extra)}`
  console.log(`[${new Date().toISOString()}] ${message}${suffix}`)
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

function supportedParts(value) {
  let url
  try {
    url = new URL(value)
  } catch {
    throw new Error('链接格式无效。')
  }
  if (url.protocol !== 'https:' || !ALL_HOSTS.has(url.hostname) || url.username || url.password || (url.port && url.port !== '443')) {
    throw new Error('仅支持小红书 xiaohongshu.com 长链接或 xhslink.com 短链接（HTTPS）。')
  }
  return url
}

function noteIdFromUrl(value) {
  const match = value.match(/\/(?:explore|discovery\/item)\/([a-zA-Z0-9]{24})(?:\/|$)/)
  return match ? match[1].toLowerCase() : null
}

function noteIdFromHtml(html) {
  const match = html.match(/(?:explore|discovery\/item)\/([a-zA-Z0-9]{24})/)
  return match ? match[1].toLowerCase() : null
}

function normalizedUrl(value, noteId) {
  const url = new URL(value)
  const kept = new URLSearchParams()
  for (const key of ['xsec_token', 'xsec_source']) {
    if (url.searchParams.has(key)) kept.set(key, url.searchParams.get(key))
  }
  const query = kept.toString()
  return `https://www.xiaohongshu.com/explore/${noteId}${query ? `?${query}` : ''}`
}

function number(value) {
  if (value === null || value === undefined || typeof value === 'boolean' || typeof value === 'object') return null
  const text = String(value).replace(/[,，\s]/g, '')
  const match = text.match(/^(\d+(?:\.\d+)?)(亿|万|[wWkK])?/)
  if (!match) return null
  const multiplier = { 亿: 100000000, 万: 10000, w: 10000, W: 10000, k: 1000, K: 1000 }[match[2]] || 1
  return Math.round(Number(match[1]) * multiplier)
}

function metricsFromHtml(html, noteId) {
  const stateMatch = html.match(/window\.__INITIAL_STATE__\s*=\s*([\s\S]*?)<\/script>/)
  if (!stateMatch) return { metrics: {}, raw: {} }
  const json = stateMatch[1].trim().replace(/\bundefined\b/g, 'null').replace(/;\s*$/, '')
  let state
  try {
    state = JSON.parse(json)
  } catch {
    return { metrics: {}, raw: {} }
  }
  const detail = state?.note?.noteDetailMap?.[noteId]?.note
    ?? state?.noteDetailMap?.[noteId]?.note
    ?? state?.note?.noteDetailMap?.[noteId]
    ?? state?.noteDetailMap?.[noteId]
  const interact = detail?.interactInfo
  if (!interact || typeof interact !== 'object') return { metrics: {}, raw: {} }
  const raw = {}
  for (const [metric, fields] of Object.entries(METRIC_FIELDS)) {
    for (const field of fields) {
      if (interact[field] !== null && interact[field] !== undefined && interact[field] !== '') {
        raw[metric] = interact[field]
        break
      }
    }
  }
  const metrics = {}
  for (const [key, value] of Object.entries(raw)) {
    const parsed = number(value)
    if (parsed !== null) metrics[key] = parsed
  }
  return { metrics, raw }
}

async function fetchPublicPage(originalUrl) {
  let current = originalUrl
  supportedParts(current)
  for (let redirect = 0; redirect <= config.maxRedirects; redirect++) {
    supportedParts(current)
    const response = await fetch(current, {
      redirect: 'manual',
      signal: AbortSignal.timeout(config.timeoutMs),
      headers: {
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36',
        Accept: 'text/html,application/xhtml+xml',
      },
    })
    if ([301, 302, 303, 307, 308].includes(response.status)) {
      const location = response.headers.get('location')
      if (!location) throw new Error('短链接跳转缺少目标地址。')
      const next = new URL(location, current).toString()
      supportedParts(next)
      current = next
      continue
    }
    if (!response.ok) throw new Error(`公开页面访问失败（HTTP ${response.status}）。`)
    return { url: current, html: await response.text() }
  }
  throw new Error('短链接跳转次数超过安全上限。')
}

async function collect(originalUrl) {
  const { url, html } = await fetchPublicPage(originalUrl)
  const noteId = noteIdFromUrl(url) || noteIdFromHtml(html)
  if (!noteId) throw new Error('跳转后仍未识别到小红书笔记 ID。')
  const { metrics, raw } = metricsFromHtml(html, noteId)
  if (Object.keys(metrics).length === 0) {
    throw new Error('公开页面未提供可识别的互动数据，请使用截图来源人工核验。')
  }
  return {
    normalized_url: normalizedUrl(url, noteId),
    note_id: noteId,
    metrics,
    raw_metrics: raw,
  }
}

async function api(path, body) {
  const response = await fetch(`${config.apiBase}${path}`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${config.token}`,
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify(body),
    signal: AbortSignal.timeout(30000),
  })
  const text = await response.text()
  let payload = null
  try {
    payload = text ? JSON.parse(text) : null
  } catch {
    payload = { raw: text }
  }
  if (!response.ok) {
    const error = new Error(payload?.message || payload?.error?.message || `API 请求失败（HTTP ${response.status}）`)
    error.status = response.status
    throw error
  }
  return payload?.data ?? payload
}

async function leaseJobs() {
  const data = await api('/public-data-agent/jobs/lease', { agent_id: config.agentId, limit: config.limit })
  return Array.isArray(data?.jobs) ? data.jobs : []
}

async function reportResult(job, payload) {
  return api(`/public-data-agent/jobs/${encodeURIComponent(job.id)}/result`, {
    agent_id: config.agentId,
    lease_token: job.lease_token,
    ...payload,
  })
}

async function processJob(job) {
  const wait = Math.max(0, config.requestIntervalMs - (Date.now() - lastRequestAt))
  if (wait > 0) await sleep(wait)
  lastRequestAt = Date.now()
  try {
    const result = await collect(job.original_url)
    await reportResult(job, { status: 'succeeded', ...result })
    consecutiveFailures = 0
    log('采集成功', { id: job.id, note_id: result.note_id, metrics: result.metrics })
  } catch (cause) {
    consecutiveFailures++
    const message = cause instanceof Error ? cause.message : String(cause)
    try {
      await reportResult(job, { status: 'failed', error: message.slice(0, 500) })
    } catch (reportError) {
      log('回传失败结果时出错', { id: job.id, error: reportError instanceof Error ? reportError.message : String(reportError) })
    }
    log('采集失败', { id: job.id, error: message, consecutive_failures: consecutiveFailures })
    if (consecutiveFailures >= config.maxFailures) {
      circuitOpenUntil = Date.now() + config.circuitCooldownMs
      log('本地熔断已开启', { cooldown_ms: config.circuitCooldownMs })
    }
  }
}

async function main() {
  if (!config.apiBase || !config.token) {
    console.error('缺少 AGENT_API_BASE 或 AGENT_TOKEN。')
    process.exit(1)
  }
  log('本地采集 Agent 已启动', { api: config.apiBase, agent_id: config.agentId })
  while (!stopping) {
    if (Date.now() < circuitOpenUntil) {
      await sleep(Math.min(5000, circuitOpenUntil - Date.now()))
      continue
    }
    try {
      const jobs = await leaseJobs()
      if (jobs.length === 0) {
        await sleep(config.pollIntervalMs)
        continue
      }
      log('领取到任务', { count: jobs.length })
      for (const job of jobs) {
        if (stopping) break
        await processJob(job)
      }
    } catch (cause) {
      const status = cause && typeof cause === 'object' ? cause.status : undefined
      log('拉取任务失败', { status, error: cause instanceof Error ? cause.message : String(cause) })
      await sleep(status === 401 || status === 503 ? 30000 : config.pollIntervalMs)
    }
  }
  log('本地采集 Agent 已停止')
}

process.on('SIGINT', () => {
  stopping = true
  log('收到停止信号，等待当前任务结束')
})
process.on('SIGTERM', () => {
  stopping = true
  log('收到停止信号，等待当前任务结束')
})

main().catch((cause) => {
  console.error(cause)
  process.exit(1)
})
