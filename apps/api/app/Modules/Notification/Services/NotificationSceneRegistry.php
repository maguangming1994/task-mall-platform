<?php

namespace App\Modules\Notification\Services;

use InvalidArgumentException;

class NotificationSceneRegistry
{
    /** @return array<string,array<string,mixed>> */
    public function all(): array
    {
        return [
            'task_claimed' => $this->scene('task', '领取成功', '已领取任务', '你已领取“{{task_title}}”，请在 {{deadline}} 前完成。', ['in_app'], 10),
            'task_batch_due_soon' => $this->scene('task', '多账号交单临期', '交单即将截止', '“{{task_title}}”将在 {{deadline}} 截止，请核对账号并及时提交材料。', ['in_app'], 12),
            'task_progress_started' => $this->scene('task', '任务进行中', '任务已开始', '“{{task_title}}”已开始，当前进度：{{progress_summary}}。', ['in_app'], 15),
            'task_ready_to_submit' => $this->scene('task', '等待提交', '任务可以提交', '“{{task_title}}”已达到提交条件，请及时提交完成材料。', ['in_app'], 18),
            'task_submission_received' => $this->scene('task', '材料已提交', '任务材料提交成功', '“{{task_title}}”的材料已提交，平台将尽快审核。', ['in_app'], 20),
            'task_review_started' => $this->scene('task', '开始审核', '任务进入审核', '“{{task_title}}”已进入审核，请留意后续结果。', ['in_app'], 30),
            'task_submission_withdrawn' => $this->scene('task', '撤回材料', '任务材料已撤回', '你已撤回“{{task_title}}”的本次提交，可修改后重新提交。', ['in_app'], 40),
            'task_revision_required' => $this->scene('task', '需要修改', '任务材料需要修改', '“{{task_title}}”暂未通过：{{review_note}}', ['in_app', 'wechat_mini'], 50),
            'task_completed' => $this->scene('task', '审核通过', '任务已完成', '“{{task_title}}”已审核通过，奖励将按规则发放。', ['in_app', 'wechat_mini'], 60),
            'task_claim_cancelled' => $this->scene('task', '取消领取', '任务领取已取消', '你已取消“{{task_title}}”，本次名额已释放。', ['in_app'], 70),
            'task_claim_cancelled_by_platform' => $this->scene('task', '平台取消', '任务已被平台取消', '“{{task_title}}”已被平台取消：{{review_note}}，本次名额已释放。', ['in_app'], 72),
            'task_claim_expired' => $this->scene('task', '任务到期', '任务已到期', '“{{task_title}}”未在 {{deadline}} 前完成，本次领取已结束。', ['in_app', 'wechat_mini'], 80),
            'task_appeal_submitted' => $this->scene('task', '申诉已提交', '任务申诉已提交', '“{{task_title}}”的申诉已提交，请等待复核。', ['in_app'], 90),
            'task_appeal_approved' => $this->scene('task', '申诉通过', '任务申诉通过', '“{{task_title}}”的申诉已通过，任务按完成处理。', ['in_app', 'wechat_mini'], 100),
            'task_appeal_rejected' => $this->scene('task', '申诉未通过', '任务申诉未通过', '“{{task_title}}”的申诉未通过：{{review_note}}', ['in_app', 'wechat_mini'], 110),
            'task_reward_delivered' => $this->scene('task', '奖励到账', '任务奖励已到账', '“{{task_title}}”的奖励已发放：{{reward_summary}}。', ['in_app', 'wechat_mini'], 120, true),
            'task_reward_failed' => $this->scene('task', '奖励处理中', '任务奖励发放异常', '“{{task_title}}”的奖励暂未全部到账，平台正在处理。', ['in_app', 'wechat_mini'], 130, true),
            'task_blacklist_added' => $this->scene('task', '任务限制', '任务领取已受限', '你暂时不能领取任务：{{review_note}}{{deadline}}', ['in_app'], 140, true, 'pages/tasks/index'),
            'task_blacklist_revoked' => $this->scene('task', '限制解除', '任务领取限制已解除', '你的任务领取限制已解除：{{review_note}}，可以继续领取任务了。', ['in_app'], 145, true, 'pages/tasks/index'),
            'task_paused' => $this->scene('task', '任务暂停', '任务已暂停', '“{{task_title}}”已暂停接单：{{review_note}}，已提交的内容仍会正常审核。', ['in_app'], 150, true),
            'task_closed' => $this->scene('task', '任务关闭', '任务已关闭', '“{{task_title}}”已被平台关闭：{{review_note}}，请留意任务页后续处理说明。', ['in_app'], 155, true),

            'exam_requirement_published' => $this->scene('exam', '考核上线', '新的培训考核要求', '「{{requirement_title}}」已生效：需完成{{material_summary}}的学习并通过考试（{{pass_score}} 分及格）后才能接单该分类任务。', ['in_app'], 10),
            'exam_requirement_updated' => $this->scene('exam', '考核变更', '培训考核要求已更新', '「{{requirement_title}}」的学习或考试内容已调整：{{review_note}}', ['in_app'], 20),

            'order_pending_payment' => $this->scene('order', '等待支付', '订单待支付', '订单 {{order_no}} 已创建，请在有效期内完成支付。', ['in_app', 'wechat_mini'], 10),
            'order_paid' => $this->scene('order', '支付成功', '订单支付成功', '订单 {{order_no}} 已支付，正在准备履约。', ['in_app', 'wechat_mini'], 20, true),
            'order_fulfillment_updated' => $this->scene('order', '履约更新', '订单履约已更新', '订单 {{order_no}} 已更新履约信息：{{tracking_text}}', ['in_app'], 30),
            'order_fulfilled' => $this->scene('order', '已发货或交付', '订单已发货', '订单 {{order_no}} 已发货或交付：{{tracking_text}}', ['in_app', 'wechat_mini'], 40),
            'order_completed' => $this->scene('order', '订单完成', '订单已完成', '订单 {{order_no}} 已完成，感谢你的使用。', ['in_app'], 50),
            'order_cancelled' => $this->scene('order', '订单取消', '订单已取消', '订单 {{order_no}} 已取消，已锁定的库存、积分或优惠将按规则释放。', ['in_app', 'wechat_mini'], 60),
            'order_partially_refunded' => $this->scene('order', '部分退款', '订单部分退款完成', '订单 {{order_no}} 本次已退回 {{refund_summary}}，剩余部分仍可在订单中查看。', ['in_app', 'wechat_mini'], 70, true),
            'order_refunded' => $this->scene('order', '全部退款', '订单退款完成', '订单 {{order_no}} 本次已退回 {{refund_summary}}，订单已全部退款。', ['in_app', 'wechat_mini'], 80, true),
            'store_delivery_updated' => $this->scene('order', '配送状态更新', '门店配送状态更新', '订单 {{order_no}} 配送状态更新：{{status_text}}', ['in_app'], 90, false, 'pages/order-detail/index?id={{order_id}}'),
            'express_delivery_updated' => $this->scene('order', '代取配送更新', '快递代取状态更新', '代取订单 {{order_no}} 状态更新：{{status_text}}', ['in_app'], 91, false, 'pages-express/detail?id={{order_id}}'),

            'post_review_pending' => $this->scene('community', '等待审核', '帖子已提交审核', '“{{post_title}}”已提交，审核完成后会通知你。', ['in_app'], 10, false, 'pages/community/index?view=mine'),
            'comment_published' => $this->scene('community', '评论发布成功', '评论已发布', '你在“{{post_title}}”下的评论已发布：{{comment_excerpt}}', ['in_app'], 11, false, 'pages/community-detail/index?id={{post_id}}'),
            'post_published' => $this->scene('community', '发布成功', '帖子发布成功', '“{{post_title}}”已公开发布。', ['in_app'], 15),
            'community_post_commented' => $this->scene('community', '收到评论', '帖子收到新评论', '{{comment_author}} 评论了你的帖子“{{post_title}}”：{{comment_excerpt}}', ['in_app', 'wechat_mini', 'wechat_oa'], 12, false, 'pages/community-detail/index?id={{post_id}}'),
            'community_comment_replied' => $this->scene('community', '收到回复', '评论收到新回复', '{{comment_author}} 回复了你在“{{post_title}}”下的评论：{{comment_excerpt}}', ['in_app', 'wechat_mini', 'wechat_oa'], 14, false, 'pages/community-detail/index?id={{post_id}}'),
            'comment_review_approved' => $this->scene('community', '评论审核通过', '评论审核通过', '你在“{{post_title}}”下的评论已通过审核并公开。', ['in_app', 'wechat_mini', 'wechat_oa'], 13, false, 'pages/community-detail/index?id={{post_id}}'),
            'post_review_approved' => $this->scene('community', '审核通过', '帖子审核通过', '“{{post_title}}”已通过审核并公开发布。', ['in_app', 'wechat_mini', 'wechat_oa'], 20),
            'post_review_rejected' => $this->scene('community', '审核未通过', '帖子审核未通过', '“{{post_title}}”暂未通过：{{review_note}}', ['in_app', 'wechat_mini'], 30, false, 'pages/community/index?view=mine'),
            'post_warning' => $this->scene('community', '内容警告', '帖子收到平台警告', '“{{post_title}}”收到平台警告：{{review_note}}', ['in_app', 'wechat_mini'], 35, true),
            'post_hidden' => $this->scene('community', '内容已隐藏', '帖子已被隐藏', '“{{post_title}}”已被隐藏：{{review_note}}', ['in_app', 'wechat_mini'], 40, true, 'pages/community/index?view=mine'),
            'post_deleted' => $this->scene('community', '内容已删除', '帖子已删除', '“{{post_title}}”已删除：{{review_note}}', ['in_app'], 50, true, 'pages/community/index?view=mine'),
            'post_appeal_submitted' => $this->scene('community', '申诉已提交', '帖子申诉已提交', '“{{post_title}}”的申诉已提交，请等待复核。', ['in_app'], 60, false, 'pages/community/index?view=mine'),
            'post_restored' => $this->scene('community', '申诉通过', '帖子已恢复', '“{{post_title}}”的申诉已通过，内容已经恢复。', ['in_app', 'wechat_mini'], 70, true),
            'post_appeal_rejected' => $this->scene('community', '申诉未通过', '帖子申诉未通过', '“{{post_title}}”的申诉未通过：{{review_note}}', ['in_app', 'wechat_mini'], 80, true, 'pages/community/index?view=mine'),

            // 圈子公告：仅站内信，避免圈主频繁发布消耗成员的一次性微信订阅授权。
            'circle_announcement_updated' => $this->scene('circle', '圈子公告', '圈子公告已更新', '「{{circle_name}}」发布了新公告：{{announcement}}', ['in_app'], 10, false, 'pages-circle/home/index'),
            'circle_announcement_reminded' => $this->scene('circle', '公告提醒', '圈子公告待查看', '「{{circle_name}}」提醒你查看最新公告：{{announcement}}', ['in_app'], 12, false, 'pages-circle/announcements/index'),
            // 圈内内容发布：扇出给本圈其他活跃成员，让圈子消息入口真正有内容。
            'circle_post_published' => $this->scene('circle', '圈内新动态', '圈子有新动态', '「{{circle_name}}」有新动态：{{author_name}} 发布了“{{post_title}}”', ['in_app'], 20, false, 'pages/community-detail/index?id={{post_id}}'),
            // 评论与回复通知复用社区场景（community_post_commented / community_comment_replied），避免同一条评论发两份通知。
            'circle_task_published' => $this->scene('circle', '圈内新任务', '圈子有新任务', '「{{circle_name}}」发布了新任务“{{task_title}}”，快去看看吧。', ['in_app'], 30, false, 'pages/task-detail/index?id={{task_id}}'),
            'circle_material_published' => $this->scene('circle', '圈内新资料', '圈子有新资料', '「{{circle_name}}」新增资料《{{material_title}}》，欢迎查看。', ['in_app'], 40, false, 'pages-circle/materials/index'),
            // 成员治理结果：只通知被操作的成员本人。
            'circle_member_muted' => $this->scene('circle', '成员禁言', '你已被禁言', '你在「{{circle_name}}」被禁言至 {{muted_until}}{{reason}}', ['in_app'], 50, true, 'pages-circle/join/index?circle={{circle_id}}'),
            'circle_member_unmuted' => $this->scene('circle', '解除禁言', '禁言已解除', '你在「{{circle_name}}」的禁言已解除，可以正常发帖与评论了。', ['in_app'], 55, true, 'pages-circle/join/index?circle={{circle_id}}'),
            'circle_member_role_changed' => $this->scene('circle', '身份变更', '圈子身份已变更', '你在「{{circle_name}}」的身份已调整为：{{role_name}}。', ['in_app'], 60, false, 'pages-circle/join/index?circle={{circle_id}}'),
            'circle_join_pending' => $this->scene('circle', '入圈申请', '有新的入圈申请', '请到「{{circle_name}}」圈子设置审核申请。', ['in_app'], 70, true, 'pages/circles-detail/index?id={{circle_id}}'),
            'circle_join_approved' => $this->scene('circle', '入圈通过', '入圈申请已通过', '你已加入「{{circle_name}}」。', ['in_app'], 70, true, 'pages/circles-detail/index?id={{circle_id}}'),
            'circle_join_rejected' => $this->scene('circle', '入圈拒绝', '入圈申请未通过', '「{{circle_name}}」拒绝原因：{{reason}}。可重新申请。', ['in_app'], 70, true, 'pages/circles-detail/index?id={{circle_id}}'),
            'circle_member_removed' => $this->scene('circle', '移出圈子', '你已被移出圈子', '你已被移出「{{circle_name}}」，如有疑问请联系圈主。', ['in_app'], 70, true, 'pages-circle/join/index?circle={{circle_id}}'),
            // 动态被置顶 / 加精：只通知动态作者本人。
            'circle_post_pinned' => $this->scene('circle', '动态置顶', '你的动态被设为置顶', '你的动态“{{post_title}}”被「{{circle_name}}」设为置顶。', ['in_app'], 80, false, 'pages/community-detail/index?id={{post_id}}'),
            'circle_post_unpinned' => $this->scene('circle', '取消置顶', '你的动态已取消置顶', '你的动态“{{post_title}}”在「{{circle_name}}」的置顶已取消。', ['in_app'], 82, false, 'pages/community-detail/index?id={{post_id}}'),
            'circle_post_featured' => $this->scene('circle', '动态加精', '你的动态被设为精华', '你的动态“{{post_title}}”被「{{circle_name}}」设为精华。', ['in_app'], 84, false, 'pages/community-detail/index?id={{post_id}}'),
            'circle_post_unfeatured' => $this->scene('circle', '取消精华', '你的动态已取消精华', '你的动态“{{post_title}}”在「{{circle_name}}」的精华已取消。', ['in_app'], 86, false, 'pages/community-detail/index?id={{post_id}}'),

            'second_hand_item_approved' => $this->scene('second_hand', '审核通过', '闲置商品审核通过', '你发布的“{{item_title}}”已通过审核，公开展示中。', ['in_app'], 10),
            'second_hand_item_rejected' => $this->scene('second_hand', '审核未通过', '闲置商品审核未通过', '你发布的“{{item_title}}”未通过审核：{{review_note}}', ['in_app'], 20, false, 'pages/second-hand/my-items'),
            'second_hand_order_created' => $this->scene('second_hand', '有人下单', '闲置订单已创建', '你的“{{item_title}}”被下单了，等待买家支付。', ['in_app'], 30),
            'second_hand_order_paid' => $this->scene('second_hand', '买家已付款', '买家已付款', '你的“{{item_title}}”订单已支付 ¥{{amount}}，请尽快发货。', ['in_app'], 40),
            'second_hand_order_shipped' => $this->scene('second_hand', '卖家已发货', '卖家已发货', '你购买的“{{item_title}}”已发货，收货后请及时确认。', ['in_app'], 50),
            'second_hand_order_completed' => $this->scene('second_hand', '货款到账', '闲置订单已完成', '你的“{{item_title}}”订单已完成，¥{{amount}} 已结算到你的钱包。', ['in_app'], 60),
            'second_hand_order_cancelled' => $this->scene('second_hand', '订单取消', '闲置订单已取消', '你购买的“{{item_title}}”订单已取消，款项已退回钱包。', ['in_app'], 70),
            'second_hand_rating_received' => $this->scene('second_hand', '收到评价', '收到闲置订单评价', '对方给了你一个 {{score}} 星评价。', ['in_app'], 80),
            'second_hand_refund_requested' => $this->scene('second_hand', '退款申请', '买家申请退款', '“{{item_title}}”订单买家申请退款 ¥{{amount}}，24 小时内未处理将自动同意。', ['in_app'], 90),
            'second_hand_refund_approved' => $this->scene('second_hand', '退款成功', '退款已到账', '“{{item_title}}”退款 ¥{{amount}} 已退回你的钱包。', ['in_app'], 100, true),
            'second_hand_refund_rejected' => $this->scene('second_hand', '退款被拒', '退款申请被拒绝', '“{{item_title}}”退款申请被卖家拒绝：{{review_note}}，可申请平台介入。', ['in_app'], 110),
            'second_hand_refund_arbitrated' => $this->scene('second_hand', '平台仲裁', '平台仲裁结果', '“{{item_title}}”平台仲裁结果：{{review_note}}', ['in_app'], 120, true),
            'second_hand_refund_cancelled' => $this->scene('second_hand', '退款撤销', '买家已撤销退款申请', '“{{item_title}}”订单买家已撤销退款申请，订单继续履约。', ['in_app'], 130),

            'material_report_result' => $this->scene('material', '举报处理结果', '举报处理结果', '你的举报已处理：{{review_note}}', ['in_app'], 10, false, 'pages/material/index'),
            'material_takedown' => $this->scene('material', '资料已下架', '资料已被下架', '你分享的资料《{{material_title}}》已被下架：{{review_note}}', ['in_app', 'wechat_mini'], 20, true, 'pages/material-post/index?tab=mine'),
            'material_review_approved' => $this->scene('material', '审核通过', '资料审核通过', '你分享的资料《{{material_title}}》已通过审核并已上架。', ['in_app', 'wechat_mini'], 30, false, 'pages/material-post/index?tab=mine'),
            'material_review_rejected' => $this->scene('material', '审核未通过', '资料审核未通过', '你分享的资料《{{material_title}}》未通过审核：{{review_note}}', ['in_app', 'wechat_mini'], 40, false, 'pages/material-post/index?tab=mine'),
            'material_request_replied' => $this->scene('material', '求资料回复', '求资料需求有新回复', '你提交的求资料需求《{{material_title}}》有新回复：{{review_note}}', ['in_app', 'wechat_mini'], 50, false, 'pages/material-request/index?tab=mine'),

            'talent_application_submitted' => $this->scene('talent', '申请已提交', '达人入驻申请已提交', '你的达人入驻申请已提交，平台将尽快审核。', ['in_app'], 10, false, 'pages-talent/progress'),
            'talent_application_approved' => $this->scene('talent', '审核通过', '达人入驻审核通过', '恭喜你已通过达人入驻审核，可前往达人中心查看资料与收益。', ['in_app', 'wechat_mini'], 20, false, 'pages-talent/center'),
            'talent_application_rejected' => $this->scene('talent', '审核未通过', '达人入驻审核未通过', '你的达人入驻申请暂未通过：{{review_note}}', ['in_app', 'wechat_mini'], 30, false, 'pages-talent/progress'),
            'talent_settlement_credited' => $this->scene('talent', '结算到账', '达人合作结算到账', '合作结算 ¥{{amount}} 已入账到你的钱包。', ['in_app', 'wechat_mini'], 40, true, 'pages-talent/center'),
            'talent_level_upgraded' => $this->scene('talent', '等级提升', '达人等级提升', '恭喜你升级为 {{level_name}}，可前往达人中心查看新的等级权益。', ['in_app', 'wechat_mini'], 45, false, 'pages-talent/center'),
            'talent_profile_suspended' => $this->scene('talent', '身份停用', '达人身份已停用', '你的达人身份已被平台停用：{{review_note}}。达人专属任务将不再展示，如有异议请联系客服。', ['in_app', 'wechat_mini'], 46, true, 'pages-talent/center'),
            'talent_profile_resumed' => $this->scene('talent', '身份恢复', '达人身份已恢复', '你的达人身份已恢复，可继续查看与领取达人专属任务。', ['in_app', 'wechat_mini'], 47, true, 'pages-talent/center'),
        ];
    }

    /** @return array<string,mixed> */
    public function get(string $sceneCode): array
    {
        $definition = $this->all()[$sceneCode] ?? null;
        if ($definition === null) {
            throw new InvalidArgumentException("Unknown notification scene [{$sceneCode}].");
        }

        return ['scene_code' => $sceneCode, ...$definition];
    }

    public function has(string $sceneCode): bool
    {
        return array_key_exists($sceneCode, $this->all());
    }

    /** @return array<string,mixed> */
    private function scene(string $domain, string $name, string $subject, string $body, array $channels, int $sort, bool $essential = false, ?string $deepLink = null): array
    {
        $variables = match ($domain) {
            'task' => ['task_title', 'status_text', 'task_claim_id', 'task_id', 'deadline', 'review_note', 'reward_summary', 'progress_summary', 'occurred_at'],
            'exam' => ['requirement_title', 'requirement_id', 'material_summary', 'pass_score', 'status_text', 'review_note', 'deadline', 'occurred_at'],
            'order' => ['order_no', 'status_text', 'order_id', 'amount', 'refund_amount', 'refunded_points', 'refund_summary', 'tracking_text', 'occurred_at'],
            'second_hand' => ['item_title', 'item_id', 'order_id', 'amount', 'score', 'review_note', 'occurred_at'],
            'material' => ['material_title', 'material_id', 'report_id', 'review_note', 'occurred_at'],
            'talent' => ['application_id', 'settlement_id', 'amount', 'review_note', 'status_text', 'level_name', 'level_code', 'profile_id', 'occurred_at'],
            'circle' => ['circle_name', 'announcement', 'circle_id', 'post_title', 'post_id', 'author_name', 'task_title', 'task_id', 'material_title', 'material_id', 'occurred_at', 'muted_until', 'reason', 'role_name'],
            default => ['post_title', 'status_text', 'post_id', 'review_note', 'comment_author', 'comment_excerpt', 'occurred_at'],
        };

        return [
            'domain' => $domain,
            'domain_name' => ['task' => '任务进度', 'exam' => '培训考核', 'order' => '订单状态', 'community' => '社区互动', 'second_hand' => '闲置交易', 'material' => '资料共享', 'talent' => '达人合作', 'circle' => '圈子通知'][$domain],
            'name' => $name,
            // 培训考核与任务门槛同属任务场景，统一归到任务消息分类，避免新增无法筛选的消息分类。
            'category' => match ($domain) {
                'exam' => 'task',
                'community' => 'community',
                default => $domain,
            },
            'default_subject' => $subject,
            'default_body' => $body,
            'default_channels' => $channels,
            'allowed_channels' => ['in_app', 'wechat_mini', 'wechat_oa', 'sms'],
            'allowed_variables' => $variables,
            'deep_link' => $deepLink ?? match ($domain) {
                'task' => 'pages/task-claim/index?id={{task_claim_id}}',
                'exam' => 'pages-exam/index?requirement={{requirement_id}}',
                'order' => 'pages/order-detail/index?id={{order_id}}',
                'second_hand' => 'pages/second-hand/order-detail?id={{order_id}}',
                'circle' => 'pages-circle/home/index',
                default => 'pages/community-detail/index?id={{post_id}}',
            },
            'subscription_context' => $domain,
            'essential' => $essential,
            'sort' => $sort,
        ];
    }
}
