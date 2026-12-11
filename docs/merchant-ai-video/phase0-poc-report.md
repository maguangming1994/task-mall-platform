# Phase 0 POC 报告：商家菜品视频（万相 / HappyWan）字段、耗时与成本校准

> 生成时间：2026/12/10 04:35:16（Asia/Shanghai）
> 执行模式：dry-run + mock；live 校准：未执行（缺 API Key）
> mock 数据仅验证管线，不代表线上真实耗时。脚本：`scripts/poc/happywan/run.mjs`；原始数据：`docs/merchant-ai-video/phase0-poc-report.json`

## 1. 结论

1. **字段层必须先改设计**：官方百炼接口路径、模型名、参考图字段、分辨率/宽高比参数与设计稿不一致——4 处字段必修 + 2 处产品参数需调整，详见第 3 节。
2. **`happywan` 不是可用 model id**：图生视频应使用 `wan2.5-i2v-preview`（480P 预览）与 `wan2.6-i2v-flash`（720P/1080P 正式片）。
3. **两段式参数需调整**：480P 仅支持 5/10 秒，预览应从 15s 改为 **10s/480P（¥3.00）**；单任务上限 15s，45s 正式片必须 **3×15s 生成后拼接**。
4. **成本比设计更低**：45s/1080P 按 ¥1.0/秒约 **¥45**（设计按 ¥1.2/秒估 ¥54，偏保守约 20%）。
5. **live 未执行**：当前环境没有 `HAPPYWAN_API_KEY` / `DASHSCOPE_API_KEY`，真实耗时与真实账单待补 key 后重跑 `--mode=live`。

## 2. 用例与静态校验

| 用例 | 菜品 | 参考图 | 实际尺寸/比例 | 预估成本 | 校验结果 |
| --- | --- | --- | --- | --- | --- |
| dish-01 | 招牌鸡腿煎蛋饭 | frame-dish.jpg | 9:16（1440x2560） | ¥3.00 | 通过 |
| dish-02 | 红油麻辣米线 | photo-noodle.jpg | 1:1（1920x1920） | ¥3.00 | 通过（有告警） |
| dish-03 | 冰镇柠檬茶 | product-tea.jpg | 1:1（1920x1920） | ¥3.00 | 通过（有告警） |

**图片告警：**

- `input.img_url`：参考图不是 9:16（实际 1:1（1920x1920）），万相按输入图比例出片，需先裁切/扩图
- `input.img_url`：参考图不是 9:16（实际 1:1（1920x1920）），万相按输入图比例出片，需先裁切/扩图

## 3. 字段校准（设计稿 vs 官方文档）

| 设计稿字段 | 官方实际 | 结论 | 说明 |
| --- | --- | --- | --- |
| POST /api/v1/services/aigc/video-synthesis | POST /api/v1/services/aigc/video-generation/video-synthesis | 必修 | 设计稿路径缺少 video-generation 段，按文档会 404。 |
| model = happywan | wan2.5-i2v-preview（480P 预览）/ wan2.6-i2v-flash（720P/1080P 正式片） | 必修 | 百炼模型列表中没有 happywan 这个 model id，需用万相 i2v 系列。 |
| input.ref_images = [3-5 张] | input.img_url = 单张首帧（URL / OSS 临时 URL / Base64 data URL） | 必修 | 首帧图生视频只接受单图；多参考图需改用参考生视频模型（wan2.6-r2v 等），本期不建议。 |
| parameters.resolution = "480P" + parameters.aspect_ratio = "9:16" | i2v 用 parameters.resolution（480P/720P/1080P），宽高比由 img_url 自动继承，无 aspect_ratio 字段 | 必修 | 要 9:16 必须先把参考图做成 9:16，不能靠参数强制。 |
| 预览 15s / 480P | 480P 仅 wan2.5-i2v-preview 支持，且时长只能 5 或 10 秒 | 需改产品参数 | 建议预览改为 10s / 480P，成本 ¥3.00；15s/480P 在万相上不成立。 |
| 正式片 45s / 1080P 一次生成 | 万相单任务上限 15s（wan2.6-i2v-flash 2-15s） | 需改产品参数 | 45s 必须 3 段 15s 生成后用 ffmpeg 拼接，成本约 ¥45，且要处理段间一致性。 |
| parameters.audio = true | 仅 wan2.6-i2v-flash 支持 audio 布尔值（有声/无声）；wan2.5-i2v-preview 不传该字段 | 按模型区分 | 有声/无声价格不同，最终成本以控制台账单为准。 |
| parameters.watermark = true | 支持，水印固定为右下角“AI生成” | 可用 | 可直接作为 AI 标识第一道保障。 |
| parameters.prompt_extend / seed | 均支持；seed 范围 0-2147483647 | 可用 | prompt_extend=true 会增加耗时，POC 固定 false 以稳定耗时。 |
| input.prompt ≤ 1500 字符，negative_prompt ≤ 500 字符 | wan2.6/2.5 提示词上限 1500，负向 500 | 可用 | 模板渲染后需截断校验。 |

官方参考：
- [万相-图生视频（首帧）API](https://help.aliyun.com/zh/model-studio/legacy-image-to-video-api-reference/)
- [万相-文生视频 API](https://help.aliyun.com/zh/model-studio/legacy-wan-text-to-video-api-reference)
- [wan2.5-i2v-preview 价格](https://docs.bailian.console.aliyun.com/zh/model-studio/wan2-5-i2v)

## 4. 耗时（mock 管线）

| 指标 | P50 | P90 | 样本 |
| --- | --- | --- | --- |
| 提交 | 0.02s | 0.05s | 3 |
| 排队（至 RUNNING） | 4.08s | 4.09s | 3 |
| 生成（RUNNING→SUCCEEDED） | 6.03s | 6.04s | 3 |
| 下载 | 0.01s | 0.01s | 3 |
| 端到端 | 10.1s | 10.12s | 3 |

> mock 的排队/生成时长由 `config.json.mock` 固定为 2.5s / 5s，并压缩了轮询间隔；观测值受轮询粒度影响。它只证明提交→轮询→下载→哈希链路可用，**不能用于容量规划**。

## 5. 成本

| 场景 | 模型 | 规格 | 单价 | 预估 |
| --- | --- | --- | --- | --- |
| 预览（本期建议） | wan2.5-i2v-preview | 10s / 480P | ¥0.30/s | ¥3.00 |
| 预览（设计稿原方案） | 不支持 | 15s / 480P | — | 不成立 |
| 正式片单段 | wan2.6-i2v-flash | 15s / 1080P | ¥0.55-1.00/s（地域差异） | 约 ¥8.25-15.00 |
| 正式片成片 | wan2.6-i2v-flash ×3 | 45s / 1080P | 按 ¥1.00/s 保守估 | ¥45.00 |
| 完整链路 | 预览 + 正式片 | 10s + 45s | — | ¥48.00 |

> 以上为北京地域公开原价（2026-12 查询），有声/无声、地域、活动优惠会导致差异，最终以百炼控制台账单为准。

## 6. 阻断项与解锁

- **缺少 API Key**：HAPPYWAN_API_KEY / DASHSCOPE_API_KEY 在环境变量与 apps/api/.env 中均为空，无法发起真实调用；live 数据待补 key 后重跑。
- **本机缺少 ffprobe/ffmpeg**：无法在 POC 中校验下载视频的时长/编码/分辨率，也无法抽封面；上线镜像必须内置 ffmpeg，否则 Finalize 任务会失败。
- **3 张菜品图中 2 张不是 9:16**：红油米线与柠檬茶为 1:1，万相按输入图比例出片；正式片前需裁切或扩图为 9:16，否则成片与页面竖屏容器不匹配。

解锁 live 校准只需一步：在 `apps/api/.env` 写入 `HAPPYWAN_API_KEY=sk-xxx`（或在终端设置同名环境变量），然后执行：

```powershell
node scripts/poc/happywan/run.mjs --mode=live
```

图片无需公网 URL：脚本会把本地菜品图转成 Base64 data URL 传给 `input.img_url`（官方支持，≤20MB）。

## 7. 下一步

1. 用真实 key 跑 live，记录 3 个用例的真实排队/生成/下载耗时与 `usage` 账单字段。
2. 依 live 结果确认预览是否改为 10s/480P、正式片是否采用 3 段拼接。
3. 修正 `technical-design.md` 第 8 节的 endpoint、model、`img_url`、`resolution`、`audio` 与 45s 组合方案。
4. 补充 ffmpeg/ffprobe 到部署镜像，否则 Finalize 无法校验时长与抽封面。
