// 通过 Docker Registry v2 HTTP API 清理 CCR 个人版旧 tag。
// 保留清单见同目录 tcr-prune-keep.json；不在清单内的 tag 会被删除（dry-run 时只打印）。
import fs from 'node:fs';

const registry = process.env.TCR_REGISTRY || 'ccr.ccs.tencentyun.com';
const username = process.env.TCR_USERNAME;
const password = process.env.TCR_PASSWORD;
const dryRun = (process.env.DRY_RUN ?? 'true') !== 'false';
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
  return fetch(`https://${registry}${path}`, {
    ...options,
    headers: { Authorization: authorization, ...(options.headers || {}) },
  });
}

async function listTags(repo) {
  const tags = [];
  let path = `/v2/${repo}/tags/list?n=1000`;
  while (path) {
    const res = await call(repo, path);
    if (res.status === 404) return tags;
    if (!res.ok) throw new Error(`列出 tag 失败 ${repo}: HTTP ${res.status}`);
    const data = await res.json();
    tags.push(...(data.tags || []));
    const link = res.headers.get('link');
    path = link && /<(.*?)>/.test(link) ? RegExp.$1 : null;
  }
  return tags;
}

async function resolveDigest(repo, tag) {
  const res = await call(repo, `/v2/${repo}/manifests/${tag}`, {
    method: 'HEAD',
    headers: { Accept: manifestAccept },
  });
  if (!res.ok) throw new Error(`读取 manifest 失败 ${repo}:${tag} -> HTTP ${res.status}`);
  const digest = res.headers.get('docker-content-digest');
  if (!digest) throw new Error(`manifest 响应缺少 digest ${repo}:${tag}`);
  return digest;
}

async function deleteManifest(repo, digest) {
  const res = await call(repo, `/v2/${repo}/manifests/${digest}`, { method: 'DELETE' });
  if (res.status === 202) return;
  const body = await res.text();
  throw new Error(`删除 manifest 失败 ${repo}@${digest}: HTTP ${res.status} ${body.slice(0, 300)}`);
}

let failures = 0;
for (const [repo, keepList] of Object.entries(keepConfig)) {
  const keep = new Set(keepList);
  const tags = await listTags(repo);
  const targets = tags.filter((tag) => !keep.has(tag));
  console.log(`\n=== ${repo} ===`);
  console.log(`registry tags=${tags.length}, keep=${keep.size}, delete=${targets.length}`);
  if (!keep.has('buildcache')) throw new Error(`${repo} 保留清单缺少 buildcache，中止`);
  if (targets.length === 0) continue;
  if (dryRun) {
    console.log(`DRY-RUN，以下 tag 将被删除:\n${targets.join('\n')}`);
    continue;
  }
  for (const tag of targets) {
    try {
      const digest = await resolveDigest(repo, tag);
      await deleteManifest(repo, digest);
      console.log(`deleted ${repo}:${tag} (${digest})`);
    } catch (error) {
      failures += 1;
      console.error(`FAILED ${repo}:${tag} -> ${error.message}`);
      if (/HTTP 40[0-9]/.test(error.message)) throw error;
    }
  }
}

console.log(`\ndryRun=${dryRun}, failures=${failures}`);
if (failures > 0) process.exit(1);
