// 通过 Docker Registry v2 HTTP API 清理 CCR 个人版旧 tag。
// 保留来源：
//   - buildcache 始终保留
//   - KEEP_CONFIG=true 时读取 tcr-prune-keep.json 的保留清单
//   - KEEP_TAGS 逗号分隔的额外 tag（如当前生产版本）
//   - KEEP_COMMITS=N 时保留最近 N 个提交
// dry-run 时只打印，不删除。
import fs from 'node:fs';
import { execSync } from 'node:child_process';

const registry = process.env.TCR_REGISTRY || 'ccr.ccs.tencentyun.com';
const username = process.env.TCR_USERNAME;
const password = process.env.TCR_PASSWORD;
const dryRun = (process.env.DRY_RUN ?? 'true') !== 'false';
const useConfig = (process.env.KEEP_CONFIG ?? 'true') !== 'false';
const extraKeep = (process.env.KEEP_TAGS || '')
  .split(',')
  .map((tag) => tag.trim())
  .filter(Boolean);
const keepConfig = JSON.parse(
  fs.readFileSync(new URL('./tcr-prune-keep.json', import.meta.url), 'utf8'),
);

if (!username || !password) {
  console.error('TCR_USERNAME / TCR_PASSWORD 未配置');
  process.exit(1);
}

const basic = `Basic ${Buffer.from(`${username}:${password}`).toString('base64')}`;
const tokenCache = new Map();
let challenge = null;

const manifestAccept = [
  'application/vnd.oci.image.index.v1+json',
  'application/vnd.oci.image.manifest.v1+json',
  'application/vnd.docker.distribution.manifest.list.v2+json',
  'application/vnd.docker.distribution.manifest.v2+json',
].join(', ');

async function discoverChallenge() {
  if (challenge !== null) return challenge;
  const res = await fetch(`https://${registry}/v2/`, {
    headers: { Authorization: basic },
  });
  const header = res.headers.get('www-authenticate') || '';
  if (!/^Bearer /i.test(header)) {
    challenge = { mode: 'basic' };
    return challenge;
  }
  challenge = {
    mode: 'bearer',
    realm: /realm="([^"]+)"/.exec(header)?.[1],
    service: /service="([^"]+)"/.exec(header)?.[1],
  };
  if (!challenge.realm) throw new Error(`无法解析 Registry 认证挑战: ${header}`);
  console.log(`Registry 认证方式: Bearer (${challenge.realm})`);
  return challenge;
}

async function authHeader(repo) {
  const info = await discoverChallenge();
  if (info.mode === 'basic') return basic;
  const scope = `repository:${repo}:*`;
  if (tokenCache.has(scope)) return `Bearer ${tokenCache.get(scope)}`;
  const url = new URL(info.realm);
  if (info.service) url.searchParams.set('service', info.service);
  url.searchParams.set('scope', scope);
  const res = await fetch(url, { headers: { Authorization: basic } });
  if (!res.ok) throw new Error(`获取 Registry token 失败: HTTP ${res.status}`);
  const data = await res.json();
  const token = data.token || data.access_token;
  if (!token) throw new Error('Registry token 响应缺少 token 字段');
  tokenCache.set(scope, token);
  return `Bearer ${token}`;
}

async function call(repo, path, options = {}) {
  const authorization = await authHeader(repo);
  const url = /^https?:\/\//i.test(path) ? path : `https://${registry}${path}`;
  return fetch(url, {
    ...options,
    headers: { Authorization: authorization, ...(options.headers || {}) },
  });
}

async function listTags(repo) {
  const tags = new Set();
  let path = `/v2/${repo}/tags/list?n=100`;
  let last = '';
  // CCR 单次最多返回 100 个；优先跟随 Link 头，Link 缺失时用 last 翻页。
  for (let page = 0; page < 200; page += 1) {
    const res = await call(repo, path);
    if (res.status === 404) break;
    if (!res.ok) throw new Error(`列出 tag 失败 ${repo}: HTTP ${res.status}`);
    const data = await res.json();
    const batch = data.tags || [];
    for (const tag of batch) tags.add(tag);

    const link = res.headers.get('link');
    const next = link && /<([^>]+)>/.exec(link)?.[1];
    if (next && next !== path) {
      path = next;
      continue;
    }

    if (batch.length < 100) break;
    const nextLast = batch[batch.length - 1];
    if (nextLast === last) break;
    last = nextLast;
    path = `/v2/${repo}/tags/list?n=100&last=${encodeURIComponent(last)}`;
  }
  console.log(`  ${repo}: listed ${tags.size} tags: ${[...tags].join(', ')}`);
  return [...tags];
}

const digestCache = new Map();
async function resolveDigest(repo, tag) {
  const key = `${repo}:${tag}`;
  if (digestCache.has(key)) return digestCache.get(key);
  const res = await call(repo, `/v2/${repo}/manifests/${tag}`, {
    method: 'HEAD',
    headers: { Accept: manifestAccept },
  });
  if (!res.ok) throw new Error(`读取 manifest 失败 ${repo}:${tag} -> HTTP ${res.status}`);
  const digest = res.headers.get('docker-content-digest');
  if (!digest) throw new Error(`manifest 响应缺少 digest ${repo}:${tag}`);
  digestCache.set(key, digest);
  return digest;
}

async function deleteManifest(repo, digest) {
  const res = await call(repo, `/v2/${repo}/manifests/${digest}`, { method: 'DELETE' });
  if (res.status === 202 || res.status === 204) return;
  const body = await res.text();
  throw new Error(`删除 manifest 失败 ${repo}@${digest}: HTTP ${res.status} ${body.slice(0, 300)}`);
}

function recentCommitTags() {
  const count = Number(process.env.KEEP_COMMITS || 0);
  if (!Number.isInteger(count) || count <= 0) return [];
  try {
    return execSync(`git log -${count} --format=%H`, { encoding: 'utf8' })
      .split('\n')
      .map((line) => line.trim())
      .filter(Boolean);
  } catch (error) {
    console.warn(`读取最近提交失败，忽略动态保留: ${error.message}`);
    return [];
  }
}

const dynamicKeep = recentCommitTags();
let failures = 0;

for (const repo of Object.keys(keepConfig)) {
  const configKeep = useConfig ? keepConfig[repo] || [] : [];
  for (let pass = 1; pass <= 4; pass += 1) {
    const keep = new Set(['buildcache', ...configKeep, ...dynamicKeep, ...extraKeep]);
    const tags = await listTags(repo);
    const targets = tags.filter((tag) => !keep.has(tag));

    console.log(`\n=== ${repo} pass ${pass} ===`);
    console.log(`registry tags=${tags.length}, keep=${keep.size}, delete=${targets.length}`);
    if (targets.length === 0) break;

    if (dryRun) {
      console.log(`DRY-RUN，以下 tag 将被删除:\n${targets.join('\n')}`);
      break;
    }

    // 保护保留 tag 指向的 manifest，避免共享 digest 被连带删除。
    const keepDigests = new Set();
    for (const tag of keep) {
      if (!tags.includes(tag)) continue;
      try {
        keepDigests.add(await resolveDigest(repo, tag));
      } catch (error) {
        console.warn(`保留 tag 读取失败 ${repo}:${tag} -> ${error.message}`);
      }
    }

    const deletedDigests = new Set();
    let deleted = 0;
    for (const tag of targets) {
      try {
        const digest = await resolveDigest(repo, tag);
        if (keepDigests.has(digest) || deletedDigests.has(digest)) continue;
        await deleteManifest(repo, digest);
        deletedDigests.add(digest);
        deleted += 1;
        console.log(`deleted ${repo}:${tag} (${digest})`);
      } catch (error) {
        if (/HTTP 404/.test(error.message)) continue;
        failures += 1;
        console.error(`FAILED ${repo}:${tag} -> ${error.message}`);
        if (/HTTP 40[13]/.test(error.message)) throw error;
      }
    }
    console.log(`pass ${pass}: deleted ${deleted}`);
    if (deleted === 0) break;
  }
}

console.log(`\ndryRun=${dryRun}, failures=${failures}`);
if (failures > 0) process.exit(1);