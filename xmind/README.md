# XMind 思维导图

## 当前版本

- `任务商城系统-项目总览-v2-20261211.xmind`：当前基线（2026-12-11）。保留 v1 全部已确认节点，新增「13. 增量业务与模块」「14. 技术与工程现状」「15. 当前工作区与待办」「16. 版本与维护记录」四个一级分支；共 16 个一级分支、470 个节点。
- `source/content.json`：当前基线的结构化主题源；`source/metadata.json`、`source/manifest.json` 为 XMind 包元数据，三者即 `.xmind`（zip）内的内容。

## 历史版本（保留，不覆盖）

- `任务商城系统-项目总览.xmind`：v1 基线（2026-08-04），12 个一级分支、369 个节点，覆盖产品定位至第三十二组需求确认；旧版源内容可从 git 历史取回。
- `task-mall-xmind-20260804163945493.zip`、`task-mall-xmind-batch24.zip`、`task-mall-xmind-batch30.zip`：v1 历史构建快照。

## 当前系统状态（与代码对齐）

- 三端规模：用户端 uni-app 共 172 页（主包 83 + 分包 89），管理后台 51 个 feature 模块，服务端 53 个领域模块目录、`apps/api/routes/api.php` 1156 条路由定义。
- 质量：后端 PHPUnit 全量回归 1035 通过、1 跳过、21616 条断言（2026-12-11 本机执行）；Pint、admin-web `tsc`、user-app `vue-tsc` 通过；用户 H5、微信小程序与管理后台生产构建通过。
- 发布：线上 `rwsc.jxgxnxs.cn` 为 `ae332c7`（`release.json`，健康检查 `status: ok`）；本机 HEAD 为 `4a32a6dc`，尚未部署。
- 未闭环：微信真实凭据与真机 UAT、支付/短信/内容安全等外部渠道联调；拼车、校历、骑手认证专项测试；CPS 云瞻接入仍在工作区未提交。

## 使用与维护

使用已安装的 XMind 直接打开 `.xmind` 文件即可。

- 已确认节点不覆盖。新增或改变需求先记录原因、收益、成本、风险和排期影响，再生成新基线（如 v3），文件名带日期，旧版本保留。
- 每次同步进度时，实现、专项测试、全量回归、OpenAPI、项目文档与 XMind 一起更新。
- v2 依据 `apps/api/app/Modules`、`apps/api/routes/api.php`、`docs/project/PRODUCTIZATION_STATUS.md`（2026-12-08）、`docs/PROJECT_ROADMAP.md`、`docs/product`、`docs/specs`、`docs/business`、`docs/architecture`、`docs/merchant-ai-video` 与本机 git 状态生成；`handoff/新号交接与进度.md`（2026-10-03）已过时，仅作历史参考。
