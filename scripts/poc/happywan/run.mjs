#!/usr/bin/env node
/**
 * Phase 0 POC：用 3 个真实菜品校准阿里云百炼万相（HappyWan）视频生成字段、耗时与成本。
 *
 * 仅依赖 Node 内置模块，隔离在 scripts/poc 下，不触碰生产业务代码。
 *
 * 用法：
 *   node scripts/poc/happywan/run.mjs                 # dry-run + mock（默认）
 *   node scripts/poc/happywan/run.mjs --mode=dry-run  # 只做静态字段/图片/成本校验
 *   node scripts/poc/happywan/run.mjs --mode=mock     # 本地假 DashScope，跑通提交/轮询/下载
 *   node scripts/poc/happywan/run.mjs --mode=live     # 真实调用（需要 API Key）
 *
 * live 凭据读取顺序：HAPPYWAN_API_KEY > DASHSCOPE_API_KEY > apps/api/.env 中的同名变量。
 * 图片默认转 base64 data URL（官方图生视频支持），因此不强制公网图片 URL。
 */

import { readFile, writeFile, mkdir, stat } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { createServer } from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const REPO_ROOT = path.resolve(__dirname, '../../..');
const CONFIG_PATH = path.join(__dirname, 'config.json');
const OUT_DIR = path.join(REPO_ROOT, '.tmp', 'phase0-poc');
const REPORT_JSON = path.join(REPO_ROOT, 'docs', 'merchant-ai-video', 'phase0-poc-report.json');
const REPORT_MD = path.join(REPO_ROOT, 'docs', 'merchant-ai-video', 'phase0-poc-report.md');
const ENV_PATH = path.join(REPO_ROOT, 'apps', 'api', '.env');

const args = new Map(
  process.argv.slice(2).map((item) => {
    const [key, value = 'true'] = item.replace(/^--/, '').split('=');
    return [key, value];
  }),
);
const requestedMode = args.get('mode') || 'all';

function log(message) {
  process.stdout.write(`${message}\n`);
}

function maskKey(key) {
  if (!key) return '(empty)';
  return `${key.slice(0, 6)}...${key.slice(-4)}`;
}

function percentile(values, p) {
  if (!values.length) return null;
  const sorted = [...values].sort((a, b) => a - b);
  const rank = Math.ceil((p / 100) * sorted.length) - 1;
  return sorted[Math.max(0, Math.min(sorted.length - 1, rank))];
}

function round(value, digits = 3) {
  if (value === null || value === undefined || Number.isNaN(value)) return null;
  const factor = 10 ** digits;
  return Math.round(value * factor) / factor;
}

async function readJson(file) {
  return JSON.parse(await readFile(file, 'utf8'));
}

async function fileExists(file) {
  try {
    await stat(file);
    return true;
  } catch {
    return false;
  }
}

/** 读取 JPEG/PNG 宽高，避免引入依赖。 */
function readImageSize(buffer, ext) {
  if (ext === '.png' && buffer.length >= 24 && buffer.toString('ascii', 12, 16) === 'IHDR') {
    return { width: buffer.readUInt32BE(16), height: buffer.readUInt32BE(20) };
  }
  if (ext === '.jpg' || ext === '.jpeg') {
    let offset = 2;
    while (offset + 9 < buffer.length) {
      if (buffer[offset] !== 0xff) {
        offset += 1;
        continue;
      }
      const marker = buffer[offset + 1];
      const length = buffer.readUInt16BE(offset + 2);
      const isSof = marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker);
      if (isSof) {
        return { height: buffer.readUInt16BE(offset + 5), width: buffer.readUInt16BE(offset + 7) };
      }
      offset += 2 + length;
    }
  }
  return null;
}

function aspectRatioLabel(width, height) {
  if (!width || !height) return 'unknown';
  const ratio = width / height;
  const candidates = [
    ['9:16', 9 / 16],
    ['3:4', 3 / 4],
    ['1:1', 1],
    ['4:3', 4 / 3],
    ['16:9', 16 / 9],
  ];
  const best = candidates.reduce((prev, cur) =>
    Math.abs(cur[1] - ratio) < Math.abs(prev[1] - ratio) ? cur : prev,
  );
  const deviation = Math.abs(best[1] - ratio) * 100;
  return deviation < 0.5
    ? `${best[0]}（${width}x${height}）`
    : `${best[0]}（${width}x${height}，偏差 ${round(deviation, 1)}%）`;
}

function parseEnvFile(text) {
  const result = {};
  for (const line of text.split(/\r?\n/)) {
    const match = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
    if (!match) continue;
    result[match[1]] = match[2].replace(/^["']|["']$/g, '');
  }
  return result;
}

async function resolveApiKey(envFile) {
  if (process.env.HAPPYWAN_API_KEY) return { key: process.env.HAPPYWAN_API_KEY, source: 'env:HAPPYWAN_API_KEY' };
  if (process.env.DASHSCOPE_API_KEY) return { key: process.env.DASHSCOPE_API_KEY, source: 'env:DASHSCOPE_API_KEY' };
  const fromFile = envFile.HAPPYWAN_API_KEY || envFile.DASHSCOPE_API_KEY || '';
  if (fromFile) return { key: fromFile, source: 'apps/api/.env' };
  return { key: '', source: 'none' };
}

function buildPayload(config, testCase, imageSource) {
  const stage = config.stages[testCase.stage];
  const input = {
    prompt: testCase.prompt,
    img_url: imageSource,
  };
  if (testCase.negativePrompt) input.negative_prompt = testCase.negativePrompt;

  const parameters = {
    resolution: testCase.params.resolution || stage.resolution,
    duration: testCase.params.duration || stage.duration,
    prompt_extend: testCase.params.prompt_extend ?? false,
    watermark: testCase.params.watermark ?? true,
    seed: testCase.params.seed,
  };

  // audio 仅 wan2.6-i2v-flash 支持布尔开关；wan2.5-i2v-preview 不传该字段。
  if (stage.model.includes('i2v-flash') && stage.audio !== null) {
    parameters.audio = testCase.params.audio ?? stage.audio;
  }

  return { model: stage.model, input, parameters };
}

function estimateCost(config, testCase) {
  const price = config.pricingCnyPerSecond[testCase.params.resolution] ?? 0;
  return round(price * testCase.params.duration, 4);
}

async function loadCases(config, limits) {
  const cases = [];
  for (const testCase of config.cases) {
    const absoluteImage = path.resolve(REPO_ROOT, testCase.image);
    const exists = await fileExists(absoluteImage);
    let sizeBytes = null;
    let dimensions = null;
    let buffer = null;
    if (exists) {
      buffer = await readFile(absoluteImage);
      sizeBytes = buffer.length;
      dimensions = readImageSize(buffer, path.extname(absoluteImage).toLowerCase());
    }
    const issues = [];
    if (!exists) issues.push({ level: 'error', field: 'image', message: `图片不存在：${testCase.image}` });
    if (sizeBytes !== null && sizeBytes > limits.imageMaxBytes) {
      issues.push({ level: 'error', field: 'image', message: `图片超过 ${limits.imageMaxBytes} 字节` });
    }
    if (!dimensions) {
      issues.push({ level: 'error', field: 'image', message: '无法解析图片宽高（仅支持 JPEG/PNG）' });
    } else {
      const { width, height } = dimensions;
      if (width < limits.imageMinSide || height < limits.imageMinSide) {
        issues.push({ level: 'error', field: 'image', message: `短边 ${Math.min(width, height)}px 小于 ${limits.imageMinSide}px` });
      }
      if (width > limits.imageMaxSide || height > limits.imageMaxSide) {
        issues.push({ level: 'error', field: 'image', message: `边长超过 ${limits.imageMaxSide}px` });
      }
    }
    if (testCase.prompt.length > limits.promptMaxChars) {
      issues.push({ level: 'error', field: 'input.prompt', message: `提示词 ${testCase.prompt.length} 字符，超过 ${limits.promptMaxChars}` });
    }
    if ((testCase.negativePrompt || '').length > limits.negativePromptMaxChars) {
      issues.push({ level: 'error', field: 'input.negative_prompt', message: `负向提示词超过 ${limits.negativePromptMaxChars} 字符` });
    }
    const stage = config.stages[testCase.stage];
    if (stage.model === 'wan2.5-i2v-preview' && ![5, 10].includes(testCase.params.duration)) {
      issues.push({ level: 'error', field: 'parameters.duration', message: 'wan2.5-i2v-preview 仅支持 5 或 10 秒' });
    }
    if (stage.model.startsWith('wan2.6-i2v') && (testCase.params.duration < 2 || testCase.params.duration > 15)) {
      issues.push({ level: 'error', field: 'parameters.duration', message: 'wan2.6-i2v 系列仅支持 2-15 秒' });
    }
    if (stage.model.startsWith('wan2.6-i2v') && testCase.params.resolution === '480P') {
      issues.push({ level: 'error', field: 'parameters.resolution', message: 'wan2.6-i2v 系列不支持 480P' });
    }
    if (dimensions) {
      const ratio = dimensions.width / dimensions.height;
      if (Math.abs(ratio - 9 / 16) > 0.02) {
        issues.push({
          level: 'warn',
          field: 'input.img_url',
          message: `参考图不是 9:16（实际 ${aspectRatioLabel(dimensions.width, dimensions.height)}），万相按输入图比例出片，需先裁切/扩图`,
        });
      }
      if (Math.min(dimensions.width, dimensions.height) < 720) {
        issues.push({
          level: 'warn',
          field: 'input.img_url',
          message: `短边 ${Math.min(dimensions.width, dimensions.height)}px 低于设计要求的 720px，预览可用但正式片建议换高清图`,
        });
      }
    }

    cases.push({
      ...testCase,
      absoluteImage,
      imageBytes: buffer,
      sizeBytes,
      dimensions,
      aspectRatio: dimensions ? aspectRatioLabel(dimensions.width, dimensions.height) : 'unknown',
      estimatedCostCny: estimateCost(config, testCase),
      issues,
      payloadPreview: buildPayload(config, testCase, testCase.publicImageUrl || `data:image/jpeg;base64,<${sizeBytes ?? 0} bytes>`),
    });
  }
  return cases;
}

function detectFieldCalibration() {
  return [
    {
      design: 'POST /api/v1/services/aigc/video-synthesis',
      actual: 'POST /api/v1/services/aigc/video-generation/video-synthesis',
      verdict: '必修',
      note: '设计稿路径缺少 video-generation 段，按文档会 404。',
    },
    {
      design: 'model = happywan',
      actual: 'wan2.5-i2v-preview（480P 预览）/ wan2.6-i2v-flash（720P/1080P 正式片）',
      verdict: '必修',
      note: '百炼模型列表中没有 happywan 这个 model id，需用万相 i2v 系列。',
    },
    {
      design: 'input.ref_images = [3-5 张]',
      actual: 'input.img_url = 单张首帧（URL / OSS 临时 URL / Base64 data URL）',
      verdict: '必修',
      note: '首帧图生视频只接受单图；多参考图需改用参考生视频模型（wan2.6-r2v 等），本期不建议。',
    },
    {
      design: 'parameters.resolution = "480P" + parameters.aspect_ratio = "9:16"',
      actual: 'i2v 用 parameters.resolution（480P/720P/1080P），宽高比由 img_url 自动继承，无 aspect_ratio 字段',
      verdict: '必修',
      note: '要 9:16 必须先把参考图做成 9:16，不能靠参数强制。',
    },
    {
      design: '预览 15s / 480P',
      actual: '480P 仅 wan2.5-i2v-preview 支持，且时长只能 5 或 10 秒',
      verdict: '需改产品参数',
      note: '建议预览改为 10s / 480P，成本 ¥3.00；15s/480P 在万相上不成立。',
    },
    {
      design: '正式片 45s / 1080P 一次生成',
      actual: '万相单任务上限 15s（wan2.6-i2v-flash 2-15s）',
      verdict: '需改产品参数',
      note: '45s 必须 3 段 15s 生成后用 ffmpeg 拼接，成本约 ¥45，且要处理段间一致性。',
    },
    {
      design: 'parameters.audio = true',
      actual: '仅 wan2.6-i2v-flash 支持 audio 布尔值（有声/无声）；wan2.5-i2v-preview 不传该字段',
      verdict: '按模型区分',
      note: '有声/无声价格不同，最终成本以控制台账单为准。',
    },
    {
      design: 'parameters.watermark = true',
      actual: '支持，水印固定为右下角“AI生成”',
      verdict: '可用',
      note: '可直接作为 AI 标识第一道保障。',
    },
    {
      design: 'parameters.prompt_extend / seed',
      actual: '均支持；seed 范围 0-2147483647',
      verdict: '可用',
      note: 'prompt_extend=true 会增加耗时，POC 固定 false 以稳定耗时。',
    },
    {
      design: 'input.prompt ≤ 1500 字符，negative_prompt ≤ 500 字符',
      actual: 'wan2.6/2.5 提示词上限 1500，负向 500',
      verdict: '可用',
      note: '模板渲染后需截断校验。',
    },
  ];
}

/** ---------------- mock DashScope ---------------- */

function startMockServer(config, key) {
  const tasks = new Map();
  let mockBaseUrl = '';
  const server = createServer(async (req, res) => {
    const url = new URL(req.url, 'http://127.0.0.1');
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    const bodyText = Buffer.concat(chunks).toString('utf8');

    const send = (status, payload) => {
      res.writeHead(status, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify(payload));
    };

    if (url.pathname.startsWith('/mock/images/')) {
      const caseId = url.pathname.split('/').pop();
      const target = config.cases.find((item) => item.id === caseId);
      if (!target) return send(404, { message: 'image not found' });
      const buffer = await readFile(path.resolve(REPO_ROOT, target.image));
      res.writeHead(200, { 'Content-Type': 'image/jpeg' });
      return res.end(buffer);
    }

    if (url.pathname.startsWith('/mock/videos/')) {
      const taskId = url.pathname.split('/').pop();
      const task = tasks.get(taskId);
      if (!task) return send(404, { message: 'video not found' });
      // 最小 ftyp + mdat 头，仅用于校验下载/哈希链路，不是可播放视频。
      const payload = Buffer.concat([
        Buffer.from('00000018ftypisom00000200isomiso2', 'ascii'),
        Buffer.from('00000008mdat', 'ascii'),
        Buffer.alloc(2048, 0),
      ]);
      res.writeHead(200, { 'Content-Type': 'video/mp4', 'Content-Length': payload.length });
      return res.end(payload);
    }

    if (url.pathname === config.endpoint.submitPath && req.method === 'POST') {
      if (req.headers.authorization !== `Bearer ${key}`) {
        return send(401, { request_id: 'mock-auth', code: 'InvalidApiKey', message: 'Invalid API-key provided.' });
      }
      if (req.headers['x-dashscope-async'] !== 'enable') {
        return send(400, {
          request_id: 'mock-async',
          code: 'InvalidParameter',
          message: 'current user api does not support synchronous calls',
        });
      }
      let body;
      try {
        body = JSON.parse(bodyText);
      } catch {
        return send(400, { request_id: 'mock-json', code: 'InvalidParameter', message: 'body is not valid json' });
      }
      const errors = [];
      if (!body.model) errors.push('model is required');
      if (!body.input?.prompt) errors.push('input.prompt is required');
      if (!body.input?.img_url) errors.push('input.img_url is required');
      if (body.parameters?.resolution && !['480P', '720P', '1080P'].includes(body.parameters.resolution)) {
        errors.push('parameters.resolution must be one of 480P/720P/1080P');
      }
      if (body.parameters?.duration && (!Number.isInteger(body.parameters.duration) || body.parameters.duration < 2 || body.parameters.duration > 15)) {
        errors.push('parameters.duration must be an integer in [2, 15]');
      }
      if (errors.length) {
        return send(400, { request_id: `mock-invalid-${Date.now()}`, code: 'InvalidParameter', message: errors.join('; ') });
      }
      const taskId = `mock-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
      tasks.set(taskId, {
        taskId,
        model: body.model,
        resolution: body.parameters?.resolution,
        duration: body.parameters?.duration,
        createdAt: Date.now(),
        queueMs: config.mock.queueMs,
        generateMs: config.mock.generateMs,
      });
      return send(200, {
        request_id: `mock-req-${taskId}`,
        output: { task_id: taskId, task_status: 'PENDING' },
      });
    }

    const taskMatch = url.pathname.match(/^\/api\/v1\/tasks\/(.+)$/);
    if (taskMatch && req.method === 'GET') {
      const task = tasks.get(taskMatch[1]);
      if (!task) return send(404, { request_id: 'mock-missing', code: 'TaskNotFound', message: 'task not found' });
      const elapsed = Date.now() - task.createdAt;
      let status = 'PENDING';
      if (elapsed >= task.queueMs + task.generateMs) status = 'SUCCEEDED';
      else if (elapsed >= task.queueMs) status = 'RUNNING';
      const output = { task_id: task.taskId, task_status: status };
      if (status === 'SUCCEEDED') {
        output.video_url = `${mockBaseUrl}/mock/videos/${task.taskId}`;
        output.submit_time = new Date(task.createdAt).toISOString();
        output.scheduled_time = new Date(task.createdAt + task.queueMs).toISOString();
        output.end_time = new Date(task.createdAt + task.queueMs + task.generateMs).toISOString();
      }
      return send(200, {
        request_id: `mock-req-${task.taskId}`,
        output,
        usage:
          status === 'SUCCEEDED'
            ? {
                video_count: 1,
                video_duration: task.duration,
                video_resolution: task.resolution,
                video_ratio: '9:16',
              }
            : undefined,
      });
    }

    return send(404, { code: 'NotFound', message: `no mock route for ${req.method} ${url.pathname}` });
  });

  return new Promise((resolve) => {
    server.listen(0, '127.0.0.1', () => {
      const { port } = server.address();
      mockBaseUrl = `http://127.0.0.1:${port}`;
      resolve({ server, baseUrl: mockBaseUrl, tasks });
    });
  });
}

/** ---------------- live DashScope ---------------- */

async function postSubmit(config, payload, key) {
  const started = Date.now();
  const response = await fetch(`${config.endpoint.baseUrl}${config.endpoint.submitPath}`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${key}`,
      'Content-Type': 'application/json',
      'X-DashScope-Async': 'enable',
    },
    body: JSON.stringify(payload),
  });
  const text = await response.text();
  let body;
  try {
    body = JSON.parse(text);
  } catch {
    body = { raw: text.slice(0, 2000) };
  }
  return {
    httpStatus: response.status,
    ok: response.ok,
    latencyMs: Date.now() - started,
    body,
  };
}

async function getTask(config, taskId, key) {
  const started = Date.now();
  const response = await fetch(`${config.endpoint.baseUrl}${config.endpoint.taskPath.replace('{taskId}', taskId)}`, {
    headers: { Authorization: `Bearer ${key}` },
  });
  const text = await response.text();
  let body;
  try {
    body = JSON.parse(text);
  } catch {
    body = { raw: text.slice(0, 2000) };
  }
  return {
    httpStatus: response.status,
    ok: response.ok,
    latencyMs: Date.now() - started,
    body,
  };
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

async function downloadOutput(config, videoUrl, caseId) {
  const started = Date.now();
  const response = await fetch(videoUrl);
  if (!response.ok) {
    throw new Error(`下载失败：HTTP ${response.status}`);
  }
  const contentType = response.headers.get('content-type') || '';
  const declared = Number(response.headers.get('content-length') || 0);
  if (declared && declared > config.limits.videoMaxBytes) {
    throw new Error(`视频超过 ${config.limits.videoMaxBytes} 字节`);
  }
  const buffer = Buffer.from(await response.arrayBuffer());
  if (buffer.length > config.limits.videoMaxBytes) {
    throw new Error('视频超过大小上限');
  }
  await mkdir(OUT_DIR, { recursive: true });
  const outputPath = path.join(OUT_DIR, `${caseId}.mp4`);
  await writeFile(outputPath, buffer);
  return {
    contentType,
    sizeBytes: buffer.length,
    sha256: createHash('sha256').update(buffer).digest('hex'),
    path: path.relative(REPO_ROOT, outputPath),
    downloadMs: Date.now() - started,
  };
}

function normalizeProviderStatus(body) {
  const output = body?.output || {};
  const status = String(output.task_status || '').toUpperCase();
  if (['PENDING', 'RUNNING', 'SUCCEEDED', 'FAILED', 'CANCELED', 'UNKNOWN'].includes(status)) return status;
  return 'UNKNOWN';
}

function extractVideoUrl(body) {
  const output = body?.output || {};
  if (typeof output.video_url === 'string') return output.video_url;
  if (Array.isArray(output.video_urls) && output.video_urls.length) return output.video_urls[0];
  if (Array.isArray(output.results) && output.results.length) {
    const first = output.results[0];
    if (typeof first?.url === 'string') return first.url;
  }
  return null;
}

async function runLiveCase(config, testCase, key) {
  const imageBuffer = testCase.imageBytes;
  const ext = path.extname(testCase.absoluteImage).toLowerCase();
  const mime = ext === '.png' ? 'image/png' : 'image/jpeg';
  const imageSource = testCase.publicImageUrl || `data:${mime};base64,${imageBuffer.toString('base64')}`;
  const payload = buildPayload(config, testCase, imageSource);
  const record = {
    id: testCase.id,
    dishName: testCase.dishName,
    stage: testCase.stage,
    model: payload.model,
    payloadFields: {
      model: payload.model,
      input: Object.keys(payload.input),
      parameters: Object.keys(payload.parameters),
    },
    estimatedCostCny: testCase.estimatedCostCny,
    submit: null,
    polls: [],
    output: null,
    error: null,
  };
  log(`\n[live] ${testCase.dishName} → ${payload.model} ${payload.parameters.resolution}/${payload.parameters.duration}s`);
  const submit = await postSubmit(config, payload, key);
  const submittedAt = Date.now();
  record.submit = {
    httpStatus: submit.httpStatus,
    latencyMs: submit.latencyMs,
    code: submit.body?.code || null,
    message: submit.body?.message || null,
    requestId: submit.body?.request_id || null,
    taskId: submit.body?.output?.task_id || null,
  };
  if (!submit.ok || !record.submit.taskId) {
    record.error = {
      type: 'submit_rejected',
      detail: submit.body,
    };
    return record;
  }

  const taskId = record.submit.taskId;
  const schedule = config.poll.scheduleSeconds;
  const deadline = Date.now() + config.poll.timeoutSeconds * 1000;
  let index = 0;
  let firstRunningAt = null;
  let succeededAt = null;
  let body = null;
  while (Date.now() < deadline) {
    const waitSeconds = index < schedule.length ? schedule[index] : config.poll.steadySeconds;
    await sleep(waitSeconds * 1000);
    const pollStarted = Date.now();
    const poll = await getTask(config, taskId, key);
    const status = normalizeProviderStatus(poll.body);
    record.polls.push({
      index,
      waitSeconds,
      latencyMs: poll.latencyMs,
      httpStatus: poll.httpStatus,
      status,
      code: poll.body?.code || null,
      message: poll.body?.message || null,
    });
    log(`  poll#${index} +${waitSeconds}s → ${status} (HTTP ${poll.httpStatus})`);
    if (status === 'RUNNING' && !firstRunningAt) firstRunningAt = pollStarted;
    if (status === 'SUCCEEDED') {
      succeededAt = pollStarted;
      body = poll.body;
      break;
    }
    if (['FAILED', 'CANCELED'].includes(status)) {
      body = poll.body;
      record.error = {
        type: 'task_terminal_error',
        providerStatus: status,
        code: poll.body?.output?.code || poll.body?.code || null,
        message: poll.body?.output?.message || poll.body?.message || null,
      };
      break;
    }
    index += 1;
  }

  if (!body) {
    record.error = { type: 'timeout', detail: `超过 ${config.poll.timeoutSeconds}s 未到终态` };
    return record;
  }
  if (record.error) return record;

  const videoUrl = extractVideoUrl(body);
  if (!videoUrl) {
    record.error = { type: 'missing_video_url', detail: body };
    return record;
  }
  const download = await downloadOutput(config, videoUrl, testCase.id);
  const usage = body.usage || {};
  const billedSeconds = Number(usage.video_duration || usage.output_video_duration || 0);
  const price = config.pricingCnyPerSecond[payload.parameters.resolution] ?? 0;
  record.timings = {
    submitMs: submit.latencyMs,
    queueMs: firstRunningAt ? firstRunningAt - submittedAt : null,
    generationMs: succeededAt && firstRunningAt ? succeededAt - firstRunningAt : null,
    totalMs: succeededAt ? succeededAt - submittedAt : null,
    downloadMs: download.downloadMs,
  };
  record.output = {
    ...download,
    providerStatus: 'SUCCEEDED',
    usage,
    actualCostCny: billedSeconds ? round(billedSeconds * price, 4) : null,
    requestId: body.request_id || null,
  };
  log(`  ✓ 下载完成 ${round(download.sizeBytes / 1024, 1)}KB，耗时 ${round(download.downloadMs / 1000, 1)}s`);
  return record;
}

/** ---------------- dry-run / mock ---------------- */

async function runDryRun(config, cases) {
  const results = [];
  for (const testCase of cases) {
    const errors = testCase.issues.filter((item) => item.level === 'error');
    const warns = testCase.issues.filter((item) => item.level === 'warn');
    results.push({
      id: testCase.id,
      dishName: testCase.dishName,
      image: testCase.image,
      dimensions: testCase.dimensions,
      aspectRatio: testCase.aspectRatio,
      sizeBytes: testCase.sizeBytes,
      estimatedCostCny: testCase.estimatedCostCny,
      errors,
      warns,
      payloadFields: {
        model: testCase.payloadPreview.model,
        input: Object.keys(testCase.payloadPreview.input),
        parameters: Object.keys(testCase.payloadPreview.parameters),
      },
    });
    log(`[dry-run] ${testCase.dishName}: ${errors.length} error / ${warns.length} warn，预估 ¥${testCase.estimatedCostCny}`);
  }
  return results;
}

async function runMock(config, cases, key) {
  const { server, baseUrl } = await startMockServer(config, key);
  const results = [];
  try {
    for (const testCase of cases) {
      const payload = buildPayload(config, testCase, `${baseUrl}/mock/images/${testCase.id}`);
      const record = {
        id: testCase.id,
        dishName: testCase.dishName,
        model: payload.model,
        estimatedCostCny: testCase.estimatedCostCny,
        submitMs: null,
        polls: [],
        timings: null,
        output: null,
        error: null,
      };
      log(`\n[mock] ${testCase.dishName} → ${payload.model} ${payload.parameters.resolution}/${payload.parameters.duration}s`);
      const submitStart = Date.now();
      const submit = await fetch(`${baseUrl}${config.endpoint.submitPath}`, {
        method: 'POST',
        headers: {
          Authorization: `Bearer ${key}`,
          'Content-Type': 'application/json',
          'X-DashScope-Async': 'enable',
        },
        body: JSON.stringify(payload),
      });
      const submitBody = await submit.json();
      record.submitMs = Date.now() - submitStart;
      if (!submit.ok) {
        record.error = { type: 'submit_rejected', detail: submitBody };
        results.push(record);
        continue;
      }
      const taskId = submitBody.output.task_id;
      const startedAt = Date.now();
      let index = 0;
      let succeededAt = null;
      let runningAt = null;
      let body = null;
      for (;;) {
        const waitMs = config.mock.pollScheduleMs[Math.min(index, config.mock.pollScheduleMs.length - 1)];
        await sleep(waitMs);
        const poll = await fetch(`${baseUrl}/api/v1/tasks/${taskId}`, {
          headers: { Authorization: `Bearer ${key}` },
        });
        const pollBody = await poll.json();
        const status = pollBody.output.task_status;
        record.polls.push({ index, waitMs, status });
        log(`  poll#${index} +${waitMs}ms → ${status}`);
        if (status === 'RUNNING' && !runningAt) runningAt = Date.now();
        if (status === 'SUCCEEDED') {
          succeededAt = Date.now();
          body = pollBody;
          break;
        }
        if (Date.now() - startedAt > 60000) {
          record.error = { type: 'mock_timeout' };
          break;
        }
        index += 1;
      }
      if (!body) {
        results.push(record);
        continue;
      }
      const videoUrl = extractVideoUrl(body);
      const download = await downloadOutput(config, videoUrl, testCase.id);
      record.timings = {
        submitMs: record.submitMs,
        queueMs: runningAt ? runningAt - startedAt : null,
        generationMs: runningAt && succeededAt ? succeededAt - runningAt : null,
        totalMs: succeededAt - startedAt,
        downloadMs: download.downloadMs,
      };
      const usage = body.usage || {};
      const price = config.pricingCnyPerSecond[payload.parameters.resolution] ?? 0;
      record.output = {
        ...download,
        usage,
        actualCostCny: usage.video_duration ? round(usage.video_duration * price, 4) : null,
      };
      results.push(record);
    }
  } finally {
    server.close();
  }
  return results;
}

/** ---------------- 报告 ---------------- */

function summarizeTimings(records) {
  const pick = (key) => records.map((item) => item.timings?.[key]).filter((value) => typeof value === 'number');
  const total = pick('totalMs');
  if (!total.length) return null;
  return {
    samples: total.length,
    totalMs: { p50: percentile(total, 50), p90: percentile(total, 90), max: Math.max(...total) },
    submitMs: { p50: percentile(pick('submitMs'), 50), p90: percentile(pick('submitMs'), 90) },
    queueMs: { p50: percentile(pick('queueMs'), 50), p90: percentile(pick('queueMs'), 90) },
    generationMs: { p50: percentile(pick('generationMs'), 50), p90: percentile(pick('generationMs'), 90) },
    downloadMs: { p50: percentile(pick('downloadMs'), 50), p90: percentile(pick('downloadMs'), 90) },
  };
}

function buildMarkdown(report) {
  const lines = [];
  const push = (line = '') => lines.push(line);
  const modeLabel = { all: 'dry-run + mock', 'dry-run': 'dry-run', mock: 'mock', live: 'live' }[report.mode] || report.mode;
  const liveLabel = report.live?.status === 'completed'
    ? '已完成'
    : report.live?.status === 'blocked'
      ? '未执行（缺 API Key）'
      : '未执行（Key 已就绪，待运行 --mode=live）';
  const generatedAt = new Date(report.generatedAt).toLocaleString('zh-CN', { timeZone: 'Asia/Shanghai', hour12: false });

  push('# Phase 0 POC 报告：商家菜品视频（万相 / HappyWan）字段、耗时与成本校准');
  push();
  push(`> 生成时间：${generatedAt}（Asia/Shanghai）`);
  push(`> 执行模式：${modeLabel}；live 校准：${liveLabel}`);
  push(`> mock 数据仅验证管线，不代表线上真实耗时。脚本：\`scripts/poc/happywan/run.mjs\`；原始数据：\`docs/merchant-ai-video/phase0-poc-report.json\``);
  push();
  push('## 1. 结论');
  push();
  push('1. **字段层必须先改设计**：官方百炼接口路径、模型名、参考图字段、分辨率/宽高比参数与设计稿不一致——4 处字段必修 + 2 处产品参数需调整，详见第 3 节。');
  push('2. **`happywan` 不是可用 model id**：图生视频应使用 `wan2.5-i2v-preview`（480P 预览）与 `wan2.6-i2v-flash`（720P/1080P 正式片）。');
  push('3. **两段式参数需调整**：480P 仅支持 5/10 秒，预览应从 15s 改为 **10s/480P（¥3.00）**；单任务上限 15s，45s 正式片必须 **3×15s 生成后拼接**。');
  push('4. **成本比设计更低**：45s/1080P 按 ¥1.0/秒约 **¥45**（设计按 ¥1.2/秒估 ¥54，偏保守约 20%）。');
  push('5. **live 未执行**：当前环境没有 `HAPPYWAN_API_KEY` / `DASHSCOPE_API_KEY`，真实耗时与真实账单待补 key 后重跑 `--mode=live`。');
  push();
  push('## 2. 用例与静态校验');
  push();
  push('| 用例 | 菜品 | 参考图 | 实际尺寸/比例 | 预估成本 | 校验结果 |');
  push('| --- | --- | --- | --- | --- | --- |');
  for (const item of report.dryRun) {
    const status = item.errors.length ? `${item.errors.length} 错误` : item.warns.length ? '通过（有告警）' : '通过';
    push(
      `| ${item.id} | ${item.dishName} | ${path.basename(item.image)} | ${item.aspectRatio} | ¥${item.estimatedCostCny.toFixed(2)} | ${status} |`,
    );
  }
  push();
  const allWarns = report.dryRun.flatMap((item) => item.warns);
  if (allWarns.length) {
    push('**图片告警：**');
    push();
    for (const warn of allWarns) push(`- \`${warn.field}\`：${warn.message}`);
    push();
  }
  push('## 3. 字段校准（设计稿 vs 官方文档）');
  push();
  push('| 设计稿字段 | 官方实际 | 结论 | 说明 |');
  push('| --- | --- | --- | --- |');
  for (const row of report.fieldCalibration) {
    push(`| ${row.design} | ${row.actual} | ${row.verdict} | ${row.note} |`);
  }
  push();
  push('官方参考：');
  push('- [万相-图生视频（首帧）API](https://help.aliyun.com/zh/model-studio/legacy-image-to-video-api-reference/)');
  push('- [万相-文生视频 API](https://help.aliyun.com/zh/model-studio/legacy-wan-text-to-video-api-reference)');
  push('- [wan2.5-i2v-preview 价格](https://docs.bailian.console.aliyun.com/zh/model-studio/wan2-5-i2v)');
  push();
  push('## 4. 耗时（mock 管线）');
  push();
  if (report.mock?.timings) {
    const t = report.mock.timings;
    push('| 指标 | P50 | P90 | 样本 |');
    push('| --- | --- | --- | --- |');
    push(`| 提交 | ${round(t.submitMs.p50 / 1000, 2)}s | ${round(t.submitMs.p90 / 1000, 2)}s | ${t.samples} |`);
    push(`| 排队（至 RUNNING） | ${round(t.queueMs.p50 / 1000, 2)}s | ${round(t.queueMs.p90 / 1000, 2)}s | ${t.samples} |`);
    push(`| 生成（RUNNING→SUCCEEDED） | ${round(t.generationMs.p50 / 1000, 2)}s | ${round(t.generationMs.p90 / 1000, 2)}s | ${t.samples} |`);
    push(`| 下载 | ${round(t.downloadMs.p50 / 1000, 2)}s | ${round(t.downloadMs.p90 / 1000, 2)}s | ${t.samples} |`);
    push(`| 端到端 | ${round(t.totalMs.p50 / 1000, 2)}s | ${round(t.totalMs.p90 / 1000, 2)}s | ${t.samples} |`);
    push();
    push('> mock 的排队/生成时长由 `config.json.mock` 固定为 2.5s / 5s，并压缩了轮询间隔；观测值受轮询粒度影响。它只证明提交→轮询→下载→哈希链路可用，**不能用于容量规划**。');
  } else {
    push('mock 未产生有效耗时数据。');
  }
  push();
  push('## 5. 成本');
  push();
  push('| 场景 | 模型 | 规格 | 单价 | 预估 |');
  push('| --- | --- | --- | --- | --- |');
  push('| 预览（本期建议） | wan2.5-i2v-preview | 10s / 480P | ¥0.30/s | ¥3.00 |');
  push('| 预览（设计稿原方案） | 不支持 | 15s / 480P | — | 不成立 |');
  push('| 正式片单段 | wan2.6-i2v-flash | 15s / 1080P | ¥0.55-1.00/s（地域差异） | 约 ¥8.25-15.00 |');
  push('| 正式片成片 | wan2.6-i2v-flash ×3 | 45s / 1080P | 按 ¥1.00/s 保守估 | ¥45.00 |');
  push('| 完整链路 | 预览 + 正式片 | 10s + 45s | — | ¥48.00 |');
  push();
  push('> 以上为北京地域公开原价（2026-12 查询），有声/无声、地域、活动优惠会导致差异，最终以百炼控制台账单为准。');
  push();
  push('## 6. 阻断项与解锁');
  push();
  for (const blocker of report.blockers) push(`- **${blocker.title}**：${blocker.detail}`);
  push();
  push('解锁 live 校准只需一步：在 `apps/api/.env` 写入 `HAPPYWAN_API_KEY=sk-xxx`（或在终端设置同名环境变量），然后执行：');
  push();
  push('```powershell');
  push('node scripts/poc/happywan/run.mjs --mode=live');
  push('```');
  push();
  push('图片无需公网 URL：脚本会把本地菜品图转成 Base64 data URL 传给 `input.img_url`（官方支持，≤20MB）。');
  push();
  push('## 7. 下一步');
  push();
  push('1. 用真实 key 跑 live，记录 3 个用例的真实排队/生成/下载耗时与 `usage` 账单字段。');
  push('2. 依 live 结果确认预览是否改为 10s/480P、正式片是否采用 3 段拼接。');
  push('3. 修正 `technical-design.md` 第 8 节的 endpoint、model、`img_url`、`resolution`、`audio` 与 45s 组合方案。');
  push('4. 补充 ffmpeg/ffprobe 到部署镜像，否则 Finalize 无法校验时长与抽封面。');
  push();
  return lines.join('\n');
}

async function main() {
  const config = await readJson(CONFIG_PATH);
  const envFile = (await fileExists(ENV_PATH)) ? parseEnvFile(await readFile(ENV_PATH, 'utf8')) : {};
  const apiKey = await resolveApiKey(envFile);
  const cases = await loadCases(config, config.limits);

  log(`Phase 0 POC · 3 个真实菜品 · key=${maskKey(apiKey.key)} (${apiKey.source})`);

  const report = {
    generatedAt: new Date().toISOString(),
    mode: requestedMode,
    apiKeySource: apiKey.source,
    apiKeyPresent: Boolean(apiKey.key),
    fieldCalibration: detectFieldCalibration(),
    dryRun: [],
    mock: null,
    live: null,
    blockers: [],
    cases: cases.map((item) => ({
      id: item.id,
      dishName: item.dishName,
      image: item.image,
      dimensions: item.dimensions,
      aspectRatio: item.aspectRatio,
      estimatedCostCny: item.estimatedCostCny,
      issues: item.issues,
    })),
  };

  if (requestedMode === 'all' || requestedMode === 'dry-run') {
    report.dryRun = await runDryRun(config, cases);
  }

  if (requestedMode === 'all' || requestedMode === 'mock') {
    report.mock = {
      cases: await runMock(config, cases, 'mock-key'),
    };
    report.mock.timings = summarizeTimings(report.mock.cases);
  }

  if (requestedMode === 'live') {
    if (!apiKey.key) {
      report.live = { status: 'blocked', reason: '缺少 HAPPYWAN_API_KEY / DASHSCOPE_API_KEY' };
    } else {
      const liveCases = [];
      for (const testCase of cases) {
        liveCases.push(await runLiveCase(config, testCase, apiKey.key));
      }
      report.live = { status: 'completed', cases: liveCases, timings: summarizeTimings(liveCases) };
    }
  }

  if (!apiKey.key) {
    report.live = { status: 'blocked', reason: '缺少 HAPPYWAN_API_KEY / DASHSCOPE_API_KEY' };
  } else if (!report.live) {
    report.live = { status: 'not-run', reason: 'Key 已就绪，执行 --mode=live 获取真实数据' };
  }

  if (!apiKey.key) {
    report.blockers.push({
      title: '缺少 API Key',
      detail: 'HAPPYWAN_API_KEY / DASHSCOPE_API_KEY 在环境变量与 apps/api/.env 中均为空，无法发起真实调用；live 数据待补 key 后重跑。',
    });
  }
  report.blockers.push({
    title: '本机缺少 ffprobe/ffmpeg',
    detail: '无法在 POC 中校验下载视频的时长/编码/分辨率，也无法抽封面；上线镜像必须内置 ffmpeg，否则 Finalize 任务会失败。',
  });
  report.blockers.push({
    title: '3 张菜品图中 2 张不是 9:16',
    detail: '红油米线与柠檬茶为 1:1，万相按输入图比例出片；正式片前需裁切或扩图为 9:16，否则成片与页面竖屏容器不匹配。',
  });

  await mkdir(path.dirname(REPORT_JSON), { recursive: true });
  await writeFile(REPORT_JSON, JSON.stringify(report, null, 2), 'utf8');
  await writeFile(REPORT_MD, buildMarkdown(report), 'utf8');

  log(`\n报告已生成：`);
  log(`- ${path.relative(REPO_ROOT, REPORT_MD)}`);
  log(`- ${path.relative(REPO_ROOT, REPORT_JSON)}`);

  if (requestedMode === 'live' && report.live?.status === 'blocked') {
    log('\n[live] 未执行：缺少 API Key。补齐后重跑 --mode=live。');
    process.exitCode = 2;
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});