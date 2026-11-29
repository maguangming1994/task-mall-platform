-- =====================================================================
-- 配置「评论订阅提醒」通知模板（PostgreSQL 方言）
-- 场景：comment_published（评论发布成功）、comment_review_approved（评论审核通过）
-- 适用库：apps/api 的 PostgreSQL 数据库（schema: public）
--
-- 思路：
--   1. 为两个场景启用 in_app + wechat_mini + wechat_oa 渠道；
--   2. 复用已发布的 community_post_commented 模板的「微信模板 ID + 关键词正文」，
--      让新场景与现有“收到评论/收到回复”共用同一套微信模板（订阅授权按模板 ID 计，
--      共用后用户在评论时已有的一次授权即可覆盖这些场景，不会被小程序单次 3 个模板的上限挤掉）；
--   3. 若参考模板不存在，则回退到默认正文与占位符模板 ID，请手动替换。
--
-- 执行方式：用 psql / DBeaver / Navicat 等客户端直接运行本文件（幂等，可重复执行）。
-- 执行后查看末尾的校验 SQL 确认结果。
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1) 场景渠道配置（幂等，唯一键 scene_code）
-- ---------------------------------------------------------------------
INSERT INTO notification_scene_configs (scene_code, enabled, channels, lock_version, created_at, updated_at)
VALUES
  ('comment_published',       true, '["in_app","wechat_mini","wechat_oa"]'::json, 1, NOW(), NOW()),
  ('comment_review_approved', true, '["in_app","wechat_mini","wechat_oa"]'::json, 1, NOW(), NOW())
ON CONFLICT (scene_code) DO UPDATE SET
  enabled      = EXCLUDED.enabled,
  channels     = EXCLUDED.channels,
  lock_version = notification_scene_configs.lock_version + 1,
  updated_at   = NOW();

-- ---------------------------------------------------------------------
-- 2) 运行参数（用单行临时表承载，替代会话变量）
--    ref_scene         : 参考场景，复用其已发布模板的微信模板 ID 与正文
--    admin_id          : 创建人，取首个管理员（可改为指定管理员 id）
--    default_body      : 参考模板不存在时的默认正文（关键词名须与微信后台模板一致！）
--    default_provider  : 参考模板不存在时的占位符模板 ID，请替换为真实微信模板 ID
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS tmp_comment_cfg;
CREATE TEMP TABLE tmp_comment_cfg AS
SELECT
  'community_post_commented'::varchar(64)                         AS ref_scene,
  (SELECT id FROM admin_users ORDER BY id LIMIT 1)                 AS admin_id,
  '{"thing1":"{{post_title}}","thing2":"{{comment_excerpt}}","character_string3":"{{occurred_at}}"}'::text AS default_body,
  'REPLACE_WITH_REAL_WECHAT_TEMPLATE_ID'::varchar(160)            AS default_provider;

-- ---------------------------------------------------------------------
-- 3) 待配置的目标（场景 × 渠道）
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS tmp_comment_tpl_targets;
CREATE TEMP TABLE tmp_comment_tpl_targets (
  target_scene   varchar(64)  NOT NULL,
  target_channel varchar(24)  NOT NULL,
  subject        varchar(160) NOT NULL,
  PRIMARY KEY (target_scene, target_channel)
);
INSERT INTO tmp_comment_tpl_targets VALUES
  ('comment_published',       'wechat_mini', '评论已发布'),
  ('comment_published',       'wechat_oa',   '评论已发布'),
  ('comment_review_approved', 'wechat_mini', '评论审核通过'),
  ('comment_review_approved', 'wechat_oa',   '评论审核通过');

-- ---------------------------------------------------------------------
-- 4) 写入/更新 notification_templates（幂等，唯一键 scene_code+channel+locale）
--    public_id 取 md5 前 26 位，确定且唯一。
-- ---------------------------------------------------------------------
INSERT INTO notification_templates
  (public_id, scene_code, channel, locale, status, current_version_no, created_by_admin_id, created_at, updated_at)
SELECT
  left(md5(concat(t.target_scene, t.target_channel)), 26),
  t.target_scene, t.target_channel, 'zh-CN', 'published', 1, c.admin_id, NOW(), NOW()
FROM tmp_comment_tpl_targets t
CROSS JOIN tmp_comment_cfg c
ON CONFLICT (scene_code, channel, locale) DO UPDATE SET
  status             = 'published',
  current_version_no = 1,
  updated_at         = NOW();

-- ---------------------------------------------------------------------
-- 5) 写入 notification_template_versions 版本 1（幂等：已存在则跳过）
--    优先复用参考模板的 body / allowed_variables / provider_template_id；
--    参考模板不存在则用 cfg.default_body 与 cfg.default_provider 占位。
-- ---------------------------------------------------------------------
INSERT INTO notification_template_versions
  (notification_template_id, version_no, subject, body, allowed_variables,
   provider_template_id, status, created_by_admin_id, published_at, created_at, updated_at)
SELECT
  tpl.id,
  1,
  t.subject,
  COALESCE(ref.body, c.default_body),
  COALESCE(ref.allowed_variables, '["post_title","comment_excerpt","occurred_at"]'::json),
  COALESCE(ref.provider_template_id, c.default_provider),
  'published',
  c.admin_id,
  NOW(),
  NOW(),
  NOW()
FROM tmp_comment_tpl_targets t
CROSS JOIN tmp_comment_cfg c
JOIN notification_templates tpl
  ON tpl.scene_code = t.target_scene
 AND tpl.channel    = t.target_channel
 AND tpl.locale     = 'zh-CN'
LEFT JOIN (
  SELECT tpl2.channel, v.body, v.allowed_variables, v.provider_template_id
  FROM notification_templates tpl2
  JOIN notification_template_versions v
    ON v.notification_template_id = tpl2.id
   AND v.version_no = tpl2.current_version_no
  WHERE tpl2.scene_code = (SELECT ref_scene FROM tmp_comment_cfg)
    AND tpl2.locale = 'zh-CN'
    AND tpl2.status = 'published'
    AND v.status = 'published'
) ref ON ref.channel = t.target_channel
WHERE NOT EXISTS (
  SELECT 1
  FROM notification_template_versions v2
  WHERE v2.notification_template_id = tpl.id
    AND v2.version_no = 1
);

-- 同步模板主表当前版本号（防御性）
UPDATE notification_templates tpl
SET current_version_no = 1, status = 'published', updated_at = NOW()
FROM tmp_comment_tpl_targets t
WHERE tpl.scene_code = t.target_scene
  AND tpl.channel    = t.target_channel
  AND tpl.locale     = 'zh-CN';

-- ---------------------------------------------------------------------
-- 6) 校验（执行后查看结果，应返回 4 行模板 + 2 行场景配置）
-- ---------------------------------------------------------------------
SELECT
  t.scene_code,
  t.channel,
  t.status            AS tpl_status,
  t.current_version_no,
  v.version_no,
  v.status            AS version_status,
  v.provider_template_id,
  v.body
FROM notification_templates t
JOIN notification_template_versions v
  ON v.notification_template_id = t.id AND v.version_no = t.current_version_no
WHERE t.scene_code IN ('comment_published', 'comment_review_approved')
ORDER BY t.scene_code, t.channel;

SELECT scene_code, enabled, channels
FROM notification_scene_configs
WHERE scene_code IN ('comment_published', 'comment_review_approved');
