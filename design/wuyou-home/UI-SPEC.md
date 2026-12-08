# 校圈 · wuyou-home UI 规范

> 版本：2026-12-08 09:25  
> 适用目录：`design/wuyou-home/`  
> 适用页面：index、discover、circle、tasks、shop、message、profile  
> 视觉基线：在校无忧蓝色校园风 + 校圈蓝狐品牌  
> 源文件：[wuyou.css](./wuyou.css)

---

## 0. 30 秒开始

- **标准内页**：引入 `wuyou.css`，复制 `discover.html` 或 `tasks.html` 的页面骨架。
- **首页**：`index.html` 同样引入 `wuyou.css` 复用公共壳层，仅 hero、服务卡、电商区为页面级内联样式；不作为新页模板，新页优先复用标准壳层。
- **取值**：颜色、圆角、阴影、字号从本文第 2、3、4 节取；不要在新页面里散落新的十六进制色值。
- **结构**：`.phone > .statusbar + .page > header.sky-head + section.sheet + nav.tabbar`。

```html
<div class="phone">
  <div class="statusbar">
    <span>00:14</span>
    <div class="sb-right">
      <span class="signal"><i></i><i></i><i></i><i></i></span>
      <span class="fourg">4G</span>
      <span class="battery"><span>20</span></span>
    </div>
  </div>
  <div class="island"></div>

  <div class="page">
    <header class="sky-head h-discover">
      <img class="bg" src="../xiaoquan-ui/assets/gen/processed/bg-campus.jpg" alt="校园" />
      <span class="bokeh b1"></span>
      <span class="bokeh b2"></span>
      <div class="brandbar">
        <span class="mini-brand">校圈</span>
        <span class="location"><i class="ic" data-icon="pin"></i>江西工程学院</span>
        <span class="scan-btn"><i class="ic" data-icon="scan"></i></span>
      </div>
      <div class="hd-wrap">
        <div class="hd-3d" data-word="发现">发现</div>
        <div><span class="hd-ribbon">发现校园 · 玩转生活</span></div>
      </div>
    </header>

    <section class="sheet">
      <!-- 页面内容 -->
      <div class="list-end">— 没有更多了 —</div>
    </section>
  </div>

  <nav class="tabbar">
    <a href="circle.html"><i class="ic" data-icon="chat"></i><span>圈子</span></a>
    <a href="discover.html" class="on"><i class="ic" data-icon="map"></i><span>发现</span></a>
    <a href="index.html" class="home-tab off"><span class="orb"><img src="../xiaoquan-ui/assets/bluefox-face.jpg" alt="校圈" /></span><span>首页</span></a>
    <a href="message.html"><i class="ic" data-icon="bell"></i><span class="msg-badge">1</span><span>消息</span></a>
    <a href="profile.html"><i class="ic" data-icon="user"></i><span>我的</span></a>
  </nav>
</div>
```

---

## 1. 视觉定位

**关键词**：晴空、蓝白、圆润、轻拟物、校园感、可信、低门槛。

三条原则：

1. **天空头图负责情绪，白色面板负责信息**。头图只放品牌、标题、一句主张；业务信息全部进白色 sheet。
2. **蓝色只做品牌与主行动**。绿、黄、紫只做分类/状态，不抢主色。
3. **大圆角、轻阴影、高留白**。不用重边框、纯黑正文、密集分割线。

---

## 2. 色彩与渐变

### 2.1 品牌蓝与天空蓝

| Token | 色值 | 用途 |
|---|---|---|
| `--blue` | `#1E5AFF` | 主品牌色、主按钮、选中态、强调数字 |
| `--blue-deep` | `#0B41D8` | 丝带底部、按下态、深色描边 |
| `--blue-mid` | `#2F6BFF` | 图标底板、按钮渐变、tagline |
| `--blue-light` | `#5A9BFF` | 渐变高光、丝带顶部 |
| `--blue-soft` | `#6AA7FF` | 按钮渐变顶部、浅蓝图标 |
| `--sky` | `#8FD3FF` | 天空辅助色、邀请卡渐变尾 |
| `--sky-deep` | `#9FD4FF` | 头图兜底背景 |
| `--bg-top` | `#BFE3FF` | 页面天空渐变起点 |
| `--bg` | `#EAF7FF` | 页面主背景、冰蓝底 |
| `--bg-bottom` | `#F7FCFF` | 页面渐变终点、sheet 底部 |
| `--ice` | `#EAF4FF` | 图片占位、浅蓝图标底 |
| `--panel` | `#F9FDFF → #F2FAFF` | 白色 sheet 渐变 |
| `--white` | `#FFFFFF` | 卡片、按钮文字、底栏 |

### 2.2 中性色

| Token | 色值 | 用途 |
|---|---|---|
| `--ink` | `#173A6B` | 页面/区块标题（index 用 `#15315C`，建议统一为 `#173A6B`） |
| `--ink-2` | `#2B4E7E` | 卡片标题、次级深色 |
| `--body` | `#3C5B82` | 动态正文 |
| `--muted` | `#7E93B0` | 辅助说明 |
| `--hint` | `#91A6BF` | 更多、弱提示 |
| `--tertiary` | `#8CA3BC` | 时间、次要 meta |
| `--disabled` | `#A5B7CB` | 占位、禁用、弱化数字 |
| `--placeholder` | `#A9BACE` | 输入框 placeholder |
| `--line` | `rgba(47,107,255,.10)` | 卡片描边、分割线 |
| `--line-2` | `#D8E5F2` | 头像描边、竖分割 |
| `--line-3` | `#EDF4FC` | 统计项内分割 |

### 2.3 语义色

| 语义 | 主色 | 浅色/底 | 文字色 | 用途 |
|---|---|---|---|---|
| 成功/认证 | `#12B76A` | `#5EE3A0` / `#E6FBF0` | `#0E9F63` | 已认证、完成、绿色服务卡 |
| 警告/积分 | `#F5A700` | `#FFD75E` / `#FFF3DF` | `#E58A00` | 黄色服务卡、积分 |
| 价格/热度 | `#F5811F` | `#FFF3DF` | `#F5811F` | 任务价、商品价、热榜 fire |
| 紫色分类 | `#7B5CFF` | `#B79BFF` / `#F1ECFF` | `#7B5CFF` | 紫色服务卡、工具入口 |
| 危险/未读 | `#FF4D4F` | `#FFEDED` | `#F04438` | 角标、未读、点赞 |
| 青色分类 | `#1D9BF0` | `#7ED4FF` | `#1D9BF0` | 校园外卖、热榜第三 |
| 粉色分类 | `#F0517A` | `#FF9DB2` | `#F0517A` | 校园活动 |
| 金色装饰 | `#FFD84D` | `#FFC93C` / `#FFE873` | — | 3D 标题、星点、CTA |
| 通话绿 | `#0FBF6A` | `#42D98B` | — | 校园热线悬浮卡 |

### 2.4 渐变原值

```css
/* 页面天空 */
background:
  radial-gradient(900px 500px at 50% -10%, #DDF2FF 0%, transparent 60%),
  linear-gradient(180deg, #BFE3FF 0%, #EAF7FF 55%, #F7FCFF 100%);

/* 头图压暗与融底 */
linear-gradient(180deg,
  rgba(28,112,220,.36) 0%,
  rgba(80,170,255,.14) 30%,
  rgba(255,255,255,0) 56%,
  rgba(234,247,255,.94) 92%,
  #F7FBFF 100%);

/* 3D 标题字面 */
linear-gradient(180deg, #FFFBD6 0%, #FFE04D 42%, #FFB020 100%);

/* 丝带 */
linear-gradient(180deg, #5A9BFF 0%, #1E5AFF 55%, #0B41D8 100%);

/* 主按钮 / FAB */
linear-gradient(180deg, #6AA7FF, #2F6BFF);
linear-gradient(180deg, #6AA7FF, #1E5AFF);

/* 任务统计条 */
linear-gradient(135deg, #E8F3FF 0%, #F4FAFF 60%, #FFF8E3 100%);

/* 商城 banner */
linear-gradient(120deg, #2F6BFF 0%, #5A9BFF 58%, #9BD8FF 100%);

/* 邀请好友 */
linear-gradient(120deg, #4C8FFF 0%, #2F6BFF 58%, #8FD3FF 100%);

/* 校园电商底 */
linear-gradient(180deg, #F7FBFF 0%, #E7F4FF 100%);
```

服务卡四色：

| 变体 | 图标底 | GO 按钮 | 卡片底 |
|---|---|---|---|
| `.svc.blue` | `linear-gradient(158deg,#8FC2FF,#2F6BFF)` | `linear-gradient(180deg,#6AA7FF,#2F6BFF)` | `linear-gradient(180deg,#FFF,#E8F3FF)` |
| `.svc.green` | `linear-gradient(158deg,#8FF0C2,#12B76A)` | `linear-gradient(180deg,#5EE3A0,#12B76A)` | `linear-gradient(180deg,#FFF,#E9FFF4)` |
| `.svc.purple` | `#E6F2FF` + 紫描边 | `linear-gradient(180deg,#B79BFF,#7B5CFF)` | `linear-gradient(180deg,#FFF,#F2EDFF)` |
| `.svc.yellow` | `linear-gradient(158deg,#FFE08A,#F5A700)` | `linear-gradient(180deg,#FFD75E,#F5A700)` | `linear-gradient(180deg,#FFF,#FFF7DF)` |

### 2.5 用色规则

- 建议比例：**70% 白/冰蓝底，20% 蓝，5% 金/橙，5% 其他语义色**。
- 绿色只做成功/认证和一张服务卡，不做页面主色。
- 正文不用 `#000`；唯一的近黑是灵动岛 `#06080C`。
- 价格统一 `#F5811F`；红色只用于未读、删除、点赞，不做普通强调。
- 新颜色必须先补进 `:root` 语义 token，再使用；禁止页面内新增散落色值。

---

## 3. 字体层级

**字体栈**

```css
--font: -apple-system, BlinkMacSystemFont, "PingFang SC",
        "Hiragino Sans GB", "Microsoft YaHei", "Segoe UI", sans-serif;
```

| 层级 | 字号/字重 | 行高/字距 | 颜色 | 用途 |
|---|---|---|---|---|
| 首页 3D 标题 | `60px / 900` | `1.05 / .04em` | 金色渐变 + `#1746D6` 5.5px 描边 | 仅 `index` 的「校圈」 |
| 内页 3D 标题 | `44px / 900` | `1.05 / .05em` | 金色渐变 + `#1746D6` 4px 描边 | 发现、圈子、任务大厅、校园商城、消息 |
| 品牌字 | `18px / 900` | — / `.02em` | 白字 + `#2F6BFF` 1px 描边 | 头图左上「校圈」 |
| 横幅大标题 | `22px / 900` | — / `.06em` | `#fff` | 校园墙 banner |
| 页面/区块大标题 | `17px / 900` | — / `.02em` | `#173A6B` | 校园电商、商城 banner、邀请卡、我的昵称 |
| 区块标题 | `16px / 900` | — / `.02em` | `#173A6B` | `section-head h2` |
| 卡片标题 | `12.5px / 800–900` | `1.4` | `#183A6A / #1B3A6B` | 任务标题、圈子名 |
| 列表标题 | `11px / 700–900` | `1.4` | `#1B3A6B` | 商品名、动态名、服务项 |
| 正文 | `11px / 400–600` | `1.5–1.7` | `#3C5B82` | 动态正文 |
| 任务描述 | `10px / 400–500` | `1.5` | `#8499B3` | 任务卡第二行 |
| 辅助说明 | `9.5px / 600–800` | `1.4–1.5` | `#7E93B0 / #5D7CA3` | 公告、已读条、meta |
| 微字 | `8.5px / 600–800` | `1.3` | `#A5B7CB / #93A8C0` | 时间、次要信息 |
| 角标/价格小字 | `7.5–8px / 700–900` | `1.1–1.4` | 按语义 | 服务卡副标题、badge、价格单位 |
| 底栏 | `9px / 600`（首页 Tab 800） | — / `.02em` | `#8EA2BA` / `#1E5AFF` | 5 Tab |
| 状态栏 | `12px / 700` | — | `#fff` | 时间、信号、电量 |

规则：

- 3D 标题最多 4 个汉字，必须保持一行；超过 4 字改用普通 17/900 标题。
- 丝带文案一行，建议 8–12 字；不换行。
- 正文最小 11px；生产页面不建议使用 7.5px 以下字号，角标最低 8px。
- 价格、统计数字使用 `font-variant-numeric: tabular-nums`。
- 字重只用 500/600/700/800/900，不用 400 以下。

---

## 4. 布局与基础规则

### 4.1 画布与壳层

```text
.phone 390 × 844 / radius 40
├─ .statusbar 44（absolute overlay）
├─ .island 92 × 26 / top 9
├─ .page top 0 / bottom 64 / overflow-y auto
│  ├─ .sky-head 高度由内容撑开，约 187–191
│  └─ .sheet margin-top -22 / radius 24 顶部
└─ .tabbar 64 / 5 列
```

| 项 | 值 |
|---|---|
| 画布 | `390 × 844px`；`<=440px` 时 `100vw × 100vh`、去圆角 |
| 状态栏 | 高 `44px`，左右 padding `20px`，白色 `12/700` |
| 品牌行 | `padding: 52px 16px 0`，gap `8px` |
| 3D 标题区 | `padding-top: 10px`，标题 `44px`，丝带 `28px`，底部留白 `26px`（任务页 `30px`） |
| 内容面板 | `margin-top: -22px`，`padding: 18px 16px 30px`，顶部圆角 `24px` |
| 滚动区 | `.page` 底部预留 `64px`，隐藏滚动条 |
| 底栏 | 高 `64px`，5 等分，白底 97% + `blur(14px)` |
| 悬浮按钮 | `right: 16px; bottom: 82px` |
| 首页 hero | 高 `612px`；服务条 `bottom: 12px`；电商区 `168px`；底栏 `64px`，合计 `844px` |

### 4.2 间距刻度

以 4px 为基础，实际高频值：

| 值 | 用途 |
|---|---|
| `2/3/4px` | 图标与文字、标签内微调 |
| `5/6px` | 服务卡内边距、按钮 gap、底栏图标与文字 |
| `7/8px` | chip 间距、品牌行、搜索框内 gap |
| `9/10/11px` | 入口宫格 gap、卡片内 gap、工具行 gap |
| `12px` | 卡片 padding、消息行高度基准 |
| `14/16px` | 页面左右 padding、任务统计 padding |
| `18px` | 区块标题上边距、卡片圆角 |
| `20/22/24px` | 页面安全边、丝带 padding、sheet 顶部圆角 |
| `26/30/34px` | 头部底部留白、sheet 底部 padding |

规则：页面左右统一 `16px`；卡片内统一 `12px`；区块之间 `18px`；卡片之间 `10–11px`；不要出现 `13/17/19px` 这类无规律间距。

### 4.3 圆角刻度

| 圆角 | 用途 |
|---|---|
| `50%` | 头像、orb、圆形按钮、步骤圆点 |
| `40px` | 手机外框 |
| `24px` | sheet 顶部 |
| `22px` | 服务条玻璃容器 |
| `20px` | 搜索框、FAB、通话卡 |
| `18px` | 主卡片、banner、动态卡、任务卡、邀请卡 |
| `17px` | 服务卡、商品卡 |
| `16px` | chip、入口卡、工具卡、消息分类、统计条 |
| `15px` | 主按钮、身份条 |
| `14px` | 公告、电商小卡、头像容器 |
| `13px` | 任务按钮、消息头像 |
| `12px` | GO 按钮、白色 CTA |
| `11px` | 切换按钮、小图标底 |
| `9px` | 服务列表图标、学校 pill |
| `8px` | 角标 |
| `7px` | 首页丝带 |
| `6px` | 标签 |

### 4.4 阴影层级

| 层级 | 值 | 用途 |
|---|---|---|
| L0 | `0 0 0 1px rgba(47,107,255,.04)` | 平面卡片描边 |
| L1 | `0 8px 18px rgba(20,80,160,.08), 0 0 0 1px rgba(47,107,255,.04)` | 列表卡、入口卡、搜索框 |
| L2 | `0 10px 22px rgba(20,80,160,.10), 0 0 0 1px rgba(47,107,255,.04)` | 动态卡、任务卡、商品卡 |
| L3 | `0 14px 26px rgba(30,90,255,.24)` | banner、邀请卡、悬浮层 |
| L4 | `0 40px 90px rgba(28,86,160,.28), 0 0 0 1px rgba(20,70,180,.08)` | 手机外框 |
| 蓝色按钮 | `0 6px 12px rgba(47,107,255,.28)` | 主按钮/FAB |
| 底栏 | `0 -8px 24px rgba(20,80,160,.06)` | tabbar |
| orb | `0 10px 20px rgba(30,90,255,.30), 0 0 0 6px rgba(255,255,255,.55)` | 中央吉祥物 |

规则：列表卡不超过 L2；banner/FAB 才用 L3；阴影颜色统一偏蓝 `rgba(20,80,160,…)`，不用纯黑阴影；按钮可加 `inset 0 1px 0 rgba(255,255,255,.3)` 高光。

### 4.5 边框与毛玻璃

| 场景 | 参数 |
|---|---|
| 卡片描边 | `1px solid rgba(47,107,255,.10)` 或 `0 0 0 1px rgba(47,107,255,.04)` |
| 头图按钮 | `background: rgba(255,255,255,.18)` + `border: 1px solid rgba(255,255,255,.42)` + `blur(10px)` |
| 服务条 | `background: rgba(255,255,255,.38)` + `border: 1px solid rgba(255,255,255,.7)` + `blur(14px) saturate(1.1)` |
| 底栏 | `background: rgba(255,255,255,.97)` + `blur(14px)` |
| 身份 pill | `background: rgba(14,64,150,.32)` + `blur(4px)` |

---

## 5. 吉祥物与图标

### 5.1 图片资源

| 资源 | 路径（相对页面） | 用量与尺寸 |
|---|---|---|
| `bluefox-full.jpg` | `../xiaoquan-ui/assets/bluefox-full.jpg` | 首页 hero `262×292`；电商中心 `100×116`；邀请卡 `104×112` |
| `bluefox-face.jpg` | `../xiaoquan-ui/assets/bluefox-face.jpg` | 头像 `34/40/46/62`；底栏 orb `54`；发现校园墙 `82×86` |
| `bg-campus.jpg` | `../xiaoquan-ui/assets/gen/processed/bg-campus.jpg` | 各页天空头图；`object-position` 按页调整 |
| `product-tea.jpg` | `../xiaoquan-ui/assets/gen/processed/product-tea.jpg` | 首页漂浮奶茶、电商卡、商品卡 |
| `product-bag.jpg` | `../xiaoquan-ui/assets/gen/processed/product-bag.jpg` | 首页漂浮帆布包、电商卡、商品卡 |
| `photo-noodle.jpg` | `../xiaoquan-ui/assets/gen/processed/photo-noodle.jpg` | 电商食堂好物、商品卡 |
| `photo-market.jpg` | `../xiaoquan-ui/assets/gen/processed/photo-market.jpg` | 市集代购、商品卡 |
| `icon-task.jpg` | `../xiaoquan-ui/assets/gen/processed/icon-task.jpg` | 任务卡图标 `50×50` |
| `icon-runner.jpg` | `../xiaoquan-ui/assets/gen/processed/icon-runner.jpg` | 跑腿/骑手类任务 |
| `icon-shop.jpg` | `../xiaoquan-ui/assets/gen/processed/icon-shop.jpg` | 商品/商城类任务 |

### 5.2 吉祥物用法

- **全身**：只用于 hero、电商中心、邀请卡；每屏最多 2 个全身形象。
- **头像**：列表、消息、底栏 orb 一律用 `bluefox-face.jpg`，不裁全身。
- **遮罩**：全身图边缘用径向遮罩融入背景：
  ```css
  mask-image: radial-gradient(ellipse 68% 62% at 50% 42%, #000 56%, transparent 82%);
  ```
- **裁切**：`object-fit: cover`；全身 `object-position: 50% 10–16%`；头像 `50% 20–22%`。
- **光影**：全身加 `drop-shadow(0 20px 28px rgba(20,80,160,.3))`；头像加白色描边 + 浅蓝外环。
- **禁止**：拉伸、压扁、换色、加描边、把全身图塞进方形头像。

### 5.3 图标系统

- 统一用 `<i class="ic" data-icon="..."></i>`，由 `design/ui-system/ui.js` 注入 SVG。
- SVG 规格：`viewBox="0 0 24 24"`、`fill="none"`、`stroke="currentColor"`、`stroke-width="1.8"`、圆头圆角。
- 颜色跟随父级 `color`；尺寸用 `.ic` 的 `width/height` 控制。
- 常用尺寸：`8/9/10/11/12/13/14/15/16/17/19/20/21/27px`；列表默认 `15–21px`，大图标底 `27px`。
- 图标分类：
  - 导航：`home`、`chevron`、`chevronLeft`、`arrowRight`、`more`
  - 任务：`task`、`clock`、`pin`、`run`、`shield`
  - 商城：`shop`、`cart`、`wallet`、`gift`、`box`
  - 社交：`chat`、`comment`、`heart`、`share`、`user`、`userPlus`
  - 系统：`search`、`bell`、`scan`、`calendar`、`help`、`settings`、`plus`
  - 装饰：`sparkle`、`fire`、`crown`、`trophy`
- 功能图标不要用 emoji；`✦` 只做装饰星点。

### 5.4 装饰元素

- 星点：`#FFC93C / #FFE873`，`✦` 字符或 `sparkle` 图标，`twinkle 3s` 呼吸。
- 漂浮物：奶茶、帆布包，旋转 `-8deg / +7deg`，上下浮动 `5.2s / 6s`。
- 光斑：白色/浅蓝径向渐变，`blur(10px)`，`opacity .5`。
- 动效只出现在首页；内页保持静态，避免干扰信息阅读。新增动效需支持 `prefers-reduced-motion`。

---

## 6. 组件清单

> 页面代号：首页 / 发现 / 圈子 / 任务 / 商城 / 消息 / 我的。

### 6.1 全局壳层

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 手机画布 | `.phone` | `390×844`，圆角 `40`，外框 L4 阴影 | 小屏 `<=440` 满屏无圆角 |
| 状态栏 | `.statusbar` | 高 `44`，`12/700` 白字，左右 `20` | 仅叠在天空头图上；生产接真实安全区 |
| 灵动岛 | `.island` | `92×26`，圆角 `14`，`#06080C` | 装饰，不承载交互 |
| 品牌行 | `.brandbar` | `padding:52px 16px 0`，gap `8` | `mini-brand` + `location` + 右侧 `scan-btn` |
| 品牌字 | `.mini-brand` | `18/900` 白字，`#2F6BFF` 1px 描边 | 每页左上，文案固定「校圈」 |
| 3D 标题 | `.hd-3d` | `44/900`，金色渐变，4px 描边，多层阴影 | 内页一屏一个；`data-word` 提供渐变字面 |
| 首页 3D 标题 | `.brand-3d` | `60/900`，5.5px 描边 | 仅首页；不要复用到内页 |
| 丝带 | `.hd-ribbon` / `.ribbon` | 高 `28/34`，圆角 `6/7`，蓝色渐变，两端缺口 | 一句主张，单行；内页 11px，首页 13px |
| Tagline | `.tagline` | `11/700`，`#2F6BFF`，字距 `.16em` | 仅首页；两侧细线 + 金色星点 |
| 天空头图 | `.sky-head` | 背景图 cover + 压暗渐变 + 光斑 | 页面修饰类 `.h-*` 控制 `object-position` |
| 内容面板 | `.sheet` | 上移 `-22`，顶部圆角 `24`，`padding:18 16 30` | 所有内页业务内容容器 |
| 底栏 | `.tabbar` | 高 `64`，5 列，白 97% + blur 14 | 当前项 `.on` 蓝色；中央首页特殊 |
| 中央 orb | `.orb` | `54×54`，白 3px 边，蓝色外环 | 首页高亮；非首页加 `.off` 降阴影/灰字 |
| 消息角标 | `.msg-badge` | 高 `15`，红色 `#FF4D4F`，白 1.5px 边 | 数字最多 2 位；0 时隐藏 |

### 6.2 通用组件

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 区块标题 | `.section-head` | 3×16 蓝条 + `16/900` 标题 + 右侧 `10/700` 更多 | 每个区块一个；更多带 `chevron` 11px |
| 筛选 chip | `.chip` | 高 `31`，圆角 `16`，`11/700`，白底 | `.is-active` 蓝渐变白字；`.n` 计数 9px |
| 标签 | `.tag` | `9/800`，圆角 `6`，`padding:2 7` | 变体 `tag-blue/green/purple/orange/red`；一卡最多 2 个 |
| 内联主按钮 | `.fi-btn` | 高 `30`，圆角 `15`，`11/800`，蓝色渐变 | `.green` 成功、`.yellow` 警告；一卡一个主按钮 |
| 任务按钮 | `.t-btn` | 高 `26`，圆角 `13`，`10/800` | 默认蓝、`.green` 加入、`.yellow` 进行中 |
| 悬浮按钮 | `.fab` | 高 `40`，圆角 `20`，`12/800`，蓝渐变 | `right:16; bottom:82`；配 14px 图标 |
| 卡片 | `.card` | 白底，圆角 `18`，L1/L2 阴影 | 通用容器；更具体的卡可覆盖圆角/内边距 |
| 列表结束 | `.list-end` | `9.5–10px`，`#A9BACE`，居中 | 列表末尾「— 没有更多了 —」 |
| 空状态 | 建议 `.empty` | 吉祥物头像 + 一句说明 + 一个主按钮 | 当前未实现；新页建议补 |

### 6.3 首页

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 服务条 | `.service-strip` | 玻璃底，圆角 `22`，`padding:6`，gap `6` | 固定在 hero 底部 `12px`，4 张卡等分 |
| 服务卡 | `.svc` | 高 `142`，圆角 `17`，`padding:9 5 7` | 四色变体 `blue/green/purple/yellow` |
| 服务图标 | `.svc-ic` | `58×58`，圆角 `18`，渐变底 + 高光 | 图标 `27px` 白色；可放图片 cover |
| GO 按钮 | `.svc .go` | 高 `23`，圆角 `12`，`8/800` | 颜色跟随服务卡变体 |
| 电商区 | `.ecom` | 高 `168`，`padding:10 16 0`，浅蓝渐变 | 标题 `17/900` + 右侧 30 分钟达 |
| 电商小卡 | `.e-item` | 宽 `66`，圆角 `14`，`padding:5 5 6` | 四角绝对定位，旋转 `-5/+5/+4/-4deg` |
| 电商中心 | `.e-center` | `100×116`，底部 `-4` | 全身蓝狐 + 白色径向底 |
| 通话卡 | `.call-card` | `74×88`，圆角 `20`，白底 L3 | `top:218; right:14`；绿色脉冲 `2.4s` |

### 6.4 发现

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 搜索框 | `.search` | 高 `40`，圆角 `20`，白底 L1 | 输入 `11px`；按钮高 `30`，圆角 `15`，蓝渐变 |
| 校园墙 banner | `.wall` | 高 `112`，圆角 `18`，图片 + 蓝色遮罩 | `:active` 缩放 `.985`；右侧蓝狐脸 `82×86` |
| 宫格 | `.grid` | 3 列，gap `9` | 6 个入口；每行 3 个 |
| 入口卡 | `.entry` | 圆角 `16`，`padding:11 4 9`，图标 `34` | 6 色变体 `b1–b6`；标签 `9.5/800` |
| 热榜行 | `.hot` | 高 `47`，gap `10` | 排名宽 `20`；前三名橙/紫/青；fire `8.5` |

### 6.5 圈子

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 圈子资料卡 | `.campus-card` | 圆角 `18`，padding `12`，gap `11` | 46px 圈徽 + 圈名 + 人数/帖子 + 切换 |
| 公告 | `.notice` | 圆角 `14`，padding `9 12`，`9.5` | 蓝色图标 + 「公告」加粗蓝字 |
| 工具行 | `.tools` | 3 等分，gap `10` | 日历/地图/拼车；图标 `38`，圆角 `13` |
| 工具卡 | `.tool` | 圆角 `16`，`padding:11 6 9` | 蓝/绿/紫三变体 |
| 动态 Tab | `.feed-tabs` / `.ft` | `14/800`，gap `22` | `.on` 深蓝 900 + 20×3 蓝色下划线 |
| 动态卡 | `.post` | 圆角 `18`，padding `12`，L2 | 34px 头像；正文 `11/1.7`；图片高 `118` 圆角 `14` |
| 互动 | `.p-acts` | `9.5/600`，gap `18` | 浏览/评论/点赞；`.liked` 红色 |
| 发布按钮 | `.fab` | 高 `40`，圆角 `20` | 「+ 发布动态」；右下 `bottom:82` |

### 6.6 任务

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 统计条 | `.task-stat` | 圆角 `16`，padding `11 14`，三列 | 蓝色 135° 渐变；数字 `15/900`，单位 `9` |
| 任务卡 | `.task` | 圆角 `18`，padding `12`，gap `11`，L2 | 50px 图标；标题 `12.5/800`；价格 `15/900` 橙 |
| 任务元信息 | `.t-meta` | `9.5px`，gap `10` | 地点/时间/距离；图标 `10px` |
| 接单按钮 | `.t-btn` | 高 `26`，圆角 `13`，`10/800` | 快递蓝、食堂绿、拼车黄；一卡一个 |

### 6.7 商城

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 商城 banner | `.shop-banner` | 高 `106`，圆角 `18`，蓝 120° 渐变 | 标题 `17/900`；黄色 CTA 高 `24` 圆角 `12` |
| 商品网格 | `.goods` | 2 列，gap `11` | 4 个商品；两行 |
| 商品卡 | `.good` | 圆角 `17`，白底 L2，thumb 高 `94` | 左上角 `.tag`；正文 padding `8 9 10` |
| 价格/加购 | `.price` / `.add` | 价格 `14/900` 橙；加购 `24` 圆形蓝渐变 | 价格单位 `9/800`；加购图标 `12` |
| 购物车 | `.cart-fab` | `46×46` 圆形，蓝渐变 | 右上角红色数字徽标 `16`；`bottom:82` |

### 6.8 消息

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 已读条 | `.readbar` | 圆角 `14`，padding `10 13`，`9.5` | 左侧未读数蓝色加粗；右侧「一键已读」 |
| 分类入口 | `.cats` / `.cat` | 4 等分，gap `8`；图标 `40` 圆形 | 消息/通知/圈子/私信；通知可带红点 |
| 会话行 | `.chat` | 高 `63`，gap `10` | 40px 方形圆角头像；名称 `11/900`；时间 `8.5` |
| 未读徽标 | `.c-name em` | 高 `15`，红色，圆角 `8` | 数字；0 隐藏 |
| 消息预览 | `.c-msg` | `9.5/500`，`#8CA3BC` | 单行省略；关键词可加粗 |

### 6.9 我的

| 组件 | class | 关键规格 | 状态与用法 |
|---|---|---|---|
| 个人信息行 | `.profile-row` | `padding:16 20 34`，gap `12` | 62px 头像 + 昵称 `17/900` + 学校 |
| 身份条 | `.identity` | 高 `36`，圆角 `15`，蓝色横向渐变 | 左「身份：普通用户」，右 chevron |
| 快捷统计 | `.quick-stats` | 圆角 `16`，padding `13 4`，三列 | 图标 `30` + 数字 `14/900` + 标签 `9` |
| 邀请卡 | `.invite` | 高 `118`，圆角 `18`，蓝 120° 渐变 | 蓝狐 `104×112`；标题 `17/900`；三步按钮 |
| 服务列表 | `.service-list` / `.srv` | 圆角 `16`，行高 `44` | 28px 图标 + 标签 `11/700` + 值/标签 + chevron |
| 状态标签 | `.srv .tag` | `8.5px` | 已认证 `tag-green`；进行中 `tag-blue`；未开通用 `.val` 灰字 |

### 6.10 状态约定

| 状态 | 现有 class | 适用 | 说明 |
|---|---|---|---|
| 默认 | 无 | 全部 | 白底/浅底，蓝色主文字 |
| 选中 | `.is-active` | chip | 蓝渐变白字 + 蓝色光晕 |
| 激活 | `.on` | 底栏、动态 Tab | 底栏只变蓝；首页 Tab 800；动态 Tab 900 + 20×3 下划线 |
| 未激活 | `.off` | 底栏首页 | 灰色文字；orb 降低阴影 |
| 已点赞 | `.liked` | 动态互动 | 红色 `#F04438` |
| 未读 | `.msg-badge`、`.c-name em`、`.cat .dot` | 底栏/会话/分类 | 红色 `#FF4D4F`，白描边 |
| 已认证 | `.tag-green` | 服务列表 | 浅绿底 + 深绿字 |
| 进行中 | `.tag-blue` | 服务列表 | 浅蓝底 + 蓝字 |
| 列表结束 | `.list-end` | 所有列表 | 居中弱灰字 |
| 按下 | `.wall:active`（现有）；建议 `.is-pressed` | banner/按钮 | 缩放 `.985` + 降低阴影；按钮可下移 `1px` |
| 禁用 | 建议 `.is-disabled` | 按钮/输入 | 透明度 `.45`，禁用点击 |
| 加载 | 建议 `.is-loading` | 列表/按钮 | 骨架屏或旋转图标，保持高度 |
| 空状态 | 建议 `.empty` | 列表/页面 | 蓝狐头像 + 说明 + 主按钮 |

---

## 7. 页面模板

| 页面 | 头部 | 内容顺序 | 特殊组件 |
|---|---|---|---|
| 首页 `index.html` | 自定义 hero `612` | hero → 服务条 → 校园电商 → 底栏 | 引入 `wuyou.css` 壳层；hero/服务卡/电商区为页面级样式 |
| 发现 `discover.html` | `.sky-head.h-discover` | 搜索 → 校园墙 → 校园玩法 6 宫格 → 热门话题 3 条 → 结束 | 搜索框在 sheet 顶部 |
| 圈子 `circle.html` | `.h-circle` | 圈子资料卡 → 公告 → 工具 3 项 → 动态 Tab → 筛选 chip → 动态流 → 结束 → 发布 FAB | 双层信息：圈子 + 动态 |
| 任务 `tasks.html` | `.h-tasks` | 统计条 → 分类 chip → 任务卡 ×4 → 结束 → 发布 FAB | 头部底部留白 `30` |
| 商城 `shop.html` | `.h-shop` | 搜索 → 分类 chip → 商城 banner → 为你推荐 4 商品 → 结束 → 购物车 FAB | 2 列商品网格 |
| 消息 `message.html` | `.h-msg` | 已读条 → 4 分类 → 最近消息 ×5 → 结束 | 会话行高 `63` |
| 我的 `profile.html` | `.h-profile` + 个人信息行 | 身份条 → 快捷统计 → 邀请卡 → 我的服务 ×5 → 版本号 | 头图遮罩更深 |

标准页骨架见第 0 节；首页骨架：

```html
<div class="phone">
  <div class="hero">
    <!-- statusbar / island / topbar / 3D 标题 / 丝带 / tagline / 吉祥物 / 漂浮物 -->
    <div class="service-strip"><!-- 4 × .svc --></div>
  </div>
  <div class="ecom"><!-- 电商标题 + 4 × .e-item + .e-center --></div>
  <nav class="tabbar"><!-- 5 Tab --></nav>
</div>
```

头部高度：

- 内页：品牌行 `52` 顶部 + 标题区 `10` + `44` 标题 + `7` 间距 + `28` 丝带 + `26/30` 底部留白，整体约 `187–191px`（不含状态栏）。
- 首页：hero 固定 `612px`；服务条绝对定位在底部 `12px`；电商区 `168px`；底栏 `64px`。

---

## 8. 新增页面复用约定

1. **先选模板**：列表页复制 `discover.html`，任务/商品流复制 `tasks.html` 或 `shop.html`，个人中心复制 `profile.html`；不要从 `index.html` 复制。
2. **只引入公共壳层**：`wuyou.css` 提供 `.phone/.statusbar/.page/.sky-head/.brandbar/.hd-*/.sheet/.chip/.section-head/.card/.tag/.fi-btn/.fab/.tabbar/.orb/.msg-badge`，不要重复实现。
3. **标题一屏一个**：`hd-3d` + `hd-ribbon`；标题 ≤4 字；丝带文案 ≤12 字且单行。
4. **颜色只用 token**：新增语义色先加到 `:root` 和本文第 2 节；禁止在页面里写新的 `#hex`（图片遮罩/渐变高光除外）。
5. **圆角只用刻度**：卡片 `18`、子卡 `16`、按钮 `15`、标签 `6`；不要出现 `19/21/23` 等随意值。
6. **阴影只用层级**：列表 L1/L2，banner/FAB L3；不要给列表卡加彩色大阴影。
7. **一卡一主行动**：主按钮蓝渐变；成功用绿；警告/积分用黄；红色只做删除/未读。
8. **列表三段式**：`section-head` + 卡片列表 + `list-end`；3–6 条为宜；空列表补 `.empty`。
9. **图片规范**：商品 thumb 高 `94`，动态图高 `118`，任务图标 `50`，头像 `34/40/46/62`；一律 `object-fit: cover`。
10. **吉祥物规范**：头像只用 `bluefox-face`；全身每屏 ≤2 个；必须加径向遮罩，不拉伸。
11. **状态命名**：选中 `.is-active`，激活 `.on`，未激活 `.off`，点赞 `.liked`；新增禁用 `.is-disabled`、加载 `.is-loading`。
12. **可点击区域**：页面级主行动（底部/FAB）≥`40px`，列表行 ≥`44px`；卡片内 `.fi-btn` `30px`、`.t-btn` `26px` 仅用于密集卡片；`31px` chip 只放在横向筛选条里。

### 新增页面检查清单

- [ ] `390×844` 下无横向滚动，底部内容不被 `64px` 底栏遮挡。
- [ ] 头部品牌行、3D 标题、丝带、sheet 叠压 `-22px` 正常。
- [ ] 页面左右 `16px`、卡片内 `12px`、区块间 `18px`。
- [ ] 颜色、圆角、阴影全部来自本文 token/刻度。
- [ ] 每屏只有一个主按钮；标签不超过 2 个。
- [ ] 列表有 `list-end`；空列表有 `.empty`。
- [ ] 图片 `object-fit: cover`，吉祥物有 alt 和遮罩。
- [ ] 底栏当前项 `.on`；首页 orb 在非首页加 `.off`。
- [ ] 新组件有 default/active/disabled 至少三态。
- [ ] 在 `<=440px` 下检查满屏模式。

---

## 9. 已知差异与收敛建议

| 问题 | 现状 | 建议 |
|---|---|---|
| ~~首页独立实现~~（已解决 2026-12-08） | `index.html` 已引入 `wuyou.css`，重复的状态栏、tabbar、orb、角标、品牌行样式全部移除；类名统一为 `.brandbar` / `.scan-btn`，hero 内定位差异用 `.hero .brandbar` 覆盖 | 保留首页作为落地页例外（仅业务样式页面级） |
| ~~墨色 token 不一致~~（已解决 2026-12-08） | `index` 内联 `:root` 已删除，`--ink` 统一为 `wuyou.css` 的 `#173A6B` | — |
| 蓝色变体过多 | `#1E5AFF/#2F6BFF/#5A9BFF/#6AA7FF/#8FC2FF` | 收敛为 `primary/primary-strong/primary-soft` 三级 |
| 灰色文字过多 | `#7E93B0/#8CA3BC/#91A6BF/#93A8C0/#A5B7CB/#A9BACE/#B4C4D6` | 收敛为 `muted/hint/disabled` 三级 |
| 按钮两套 | `.fi-btn`（30h）与 `.t-btn`（26h）各自实现 | 抽 `.btn` 基础类，尺寸 `.btn-sm/.btn-md` |
| 标签字号不一 | `.tag` 9px，部分页面 8.5px | 统一 9px；紧凑场景用 8.5px 需登记 |
| 头部留白不一 | 多数 `26px`，任务页 `30px` | 统一 `26px`；任务页用负 margin 处理统计条 |
| 首页标题 60px | 内页 44px，首页 60px | 保留首页特例；文档标注清楚 |
| 点击区域偏小 | chip 31、加购 24、任务按钮 26 | 仅限密集列表；新页面主操作 ≥40 |
| 动效无降级 | 首页 4 个 keyframes，无 `prefers-reduced-motion` | 增加媒体查询，关闭浮动/脉冲/闪烁 |
| 状态栏是仿真 | 固定 00:14 / 4G / 20% | 生产页面改用真实状态栏或 `safe-area-inset-top` |
| 空状态缺失 | 只有 `list-end` 文案 | 新增 `.empty`：蓝狐头像 + 说明 + 主按钮 |
| class 命名冲突 | `.b1–b6` 既用于光斑又用于入口色 | 入口改用 `.entry.blue/green/...` 语义名 |

---

## 附录 A：建议补齐的语义 token

> `wuyou.css` 目前只有 7 个变量；下面是本文使用的目标 token 集，建议直接补进 `:root`。

```css
:root{
  --font:-apple-system,BlinkMacSystemFont,"PingFang SC","Hiragino Sans GB","Microsoft YaHei","Segoe UI",sans-serif;

  --blue:#1E5AFF;
  --blue-deep:#0B41D8;
  --blue-mid:#2F6BFF;
  --blue-light:#5A9BFF;
  --blue-soft:#6AA7FF;
  --sky:#8FD3FF;
  --sky-deep:#9FD4FF;
  --bg-top:#BFE3FF;
  --bg:#EAF7FF;
  --bg-bottom:#F7FCFF;
  --ice:#EAF4FF;

  --ink:#173A6B;
  --ink-2:#2B4E7E;
  --body:#3C5B82;
  --muted:#7E93B0;
  --hint:#91A6BF;
  --tertiary:#8CA3BC;
  --disabled:#A5B7CB;
  --placeholder:#A9BACE;
  --line:rgba(47,107,255,.10);
  --line-2:#D8E5F2;
  --line-3:#EDF4FC;

  --green:#12B76A;
  --green-light:#5EE3A0;
  --green-bg:#E6FBF0;
  --green-text:#0E9F63;
  --orange:#F5A700;
  --orange-light:#FFD75E;
  --orange-bg:#FFF3DF;
  --orange-text:#E58A00;
  --price:#F5811F;
  --purple:#7B5CFF;
  --purple-light:#B79BFF;
  --purple-bg:#F1ECFF;
  --red:#FF4D4F;
  --red-deep:#F04438;
  --red-bg:#FFEDED;
  --gold:#FFD84D;
  --gold-soft:#FFC93C;

  --shadow-card:0 8px 18px rgba(20,80,160,.08),0 0 0 1px rgba(47,107,255,.04);
  --shadow-card-lg:0 10px 22px rgba(20,80,160,.10),0 0 0 1px rgba(47,107,255,.04);
  --shadow-float:0 14px 26px rgba(30,90,255,.24);
  --shadow-blue:0 6px 12px rgba(47,107,255,.28);

  --radius-phone:40px;
  --radius-sheet:24px;
  --radius-card:18px;
  --radius-subcard:16px;
  --radius-btn:15px;
  --radius-tag:6px;
}
```

## 附录 B：文件与页面映射

| 文件 | 页面 | 依赖 |
|---|---|---|
| `index.html` | 首页 | `wuyou.css` + 页面级内联样式（hero/服务卡/电商区）+ `../xiaoquan-ui/assets/*` + `ui.js` |
| `discover.html` | 发现 | `wuyou.css` + `../ui-system/ui.js` |
| `circle.html` | 圈子 | `wuyou.css` + `ui.js` |
| `tasks.html` | 任务大厅 | `wuyou.css` + `ui.js` |
| `shop.html` | 校园商城 | `wuyou.css` + `ui.js` |
| `message.html` | 消息 | `wuyou.css` + `ui.js` |
| `profile.html` | 我的 | `wuyou.css` + `ui.js` |
| `wuyou.css` | 公共壳层 | 全部 7 个页面引用 |

> 截图与总览：`design/exports/latest-ui-2026-12-08/wuyou-home/`。
