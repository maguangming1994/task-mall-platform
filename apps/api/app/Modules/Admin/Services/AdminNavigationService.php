<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\AdminUser;

class AdminNavigationService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function for(AdminUser $admin): array
    {
        $permissions = $admin->permissionCodes();
        $roles = $admin->roles()->pluck('code');
        $roleScopes = $admin->roles()->pluck('scope');

        // 店长PC账号只保留门店工作台，避免误入平台管理页面。
        if ($roles->contains('store_manager')) {
            return [[
                'code' => 'manager',
                'label' => '店长工作台',
                'icon' => 'ShopOutlined',
                'path' => '/manager',
                'permissions' => ['store.manager_portal'],
            ]];
        }

        $items = [
            ['code' => 'workbench', 'label' => '工作台', 'icon' => 'DashboardOutlined', 'path' => '/', 'permissions' => []],
            ['code' => 'users', 'label' => '用户中心', 'icon' => 'TeamOutlined', 'path' => '/users', 'permissions' => ['user.view_masked', 'user.view_sensitive']],
            ['code' => 'campuses', 'label' => '学校与校园代理', 'icon' => 'EnvironmentOutlined', 'path' => '/campuses', 'permissions' => ['campus.manage']],
            ['code' => 'campus_addresses', 'label' => '特定地址', 'icon' => 'EnvironmentOutlined', 'path' => '/security/campus-addresses', 'permissions' => ['campus_address.manage']],
            ['code' => 'campus_decoration', 'label' => '本校装修', 'icon' => 'BgColorsOutlined', 'path' => '/campus-decoration', 'permissions' => ['campus.decoration_manage']],
            ['code' => 'region_agents', 'label' => '省市区经销商', 'icon' => 'EnvironmentOutlined', 'path' => '/security/region-agents', 'permissions' => ['rbac.manage']],
            ['code' => 'dealer_procurement', 'label' => '经销商进货', 'icon' => 'ShoppingCartOutlined', 'path' => '/dealer/procurement', 'permissions' => ['dealer.procurement']],
            ['code' => 'dealer_orders', 'label' => '经销商订单', 'icon' => 'FileDoneOutlined', 'path' => '/dealer/orders', 'permissions' => ['dealer.order_manage']],
            ['code' => 'dealer_shipping', 'label' => '经销商发货', 'icon' => 'CarOutlined', 'path' => '/dealer/shipping', 'permissions' => ['dealer.ship_manage']],
            ['code' => 'dealer_printers', 'label' => '经销商小票机', 'icon' => 'PrinterOutlined', 'path' => '/dealer/printers', 'permissions' => ['dealer.printer_manage']],
            ['code' => 'campus_agent_bindings', 'label' => '校园代理绑定', 'icon' => 'TeamOutlined', 'path' => '/security/campus-agent-bindings', 'permissions' => ['rbac.manage']],
            ['code' => 'privacy', 'label' => '协议与隐私', 'icon' => 'SafetyCertificateOutlined', 'path' => '/privacy', 'permissions' => ['legal.manage', 'privacy.manage']],
            ['code' => 'tasks', 'label' => '任务中心', 'icon' => 'ProfileOutlined', 'path' => '/tasks', 'permissions' => ['task.view', 'task.manage', 'task.review']],
            ['code' => 'task_publish_options', 'label' => '任务发布配置', 'icon' => 'SettingOutlined', 'path' => '/tasks/publish-options', 'permissions' => ['task.view']],
            ['code' => 'exam', 'label' => '培训考核', 'icon' => 'ReadOutlined', 'path' => '/exam', 'permissions' => ['exam.view', 'exam.question_manage', 'exam.paper_manage', 'exam.requirement_manage', 'exam.attempt_view']],
            ['code' => 'task_templates', 'label' => '任务模板中心', 'icon' => 'ProfileOutlined', 'path' => '/task-templates', 'permissions' => ['task.view', 'task.manage']],
            ['code' => 'task_publish_approvals', 'label' => '任务发布审核', 'icon' => 'AuditOutlined', 'path' => '/tasks/publish-approvals', 'permissions' => ['finance.manage']],
            ['code' => 'talent_publisher_applications', 'label' => '达人发布人审核', 'icon' => 'IdcardOutlined', 'path' => '/tasks/talent-publishers', 'permissions' => ['task.publisher_review']],
            ['code' => 'mall', 'label' => '商城中心', 'icon' => 'ShopOutlined', 'path' => '/mall', 'permissions' => ['product.manage']],
            ['code' => 'distribution', 'label' => '商品分销', 'icon' => 'PercentageOutlined', 'path' => '/mall/distribution', 'permissions' => ['distribution.view']],
            ['code' => 'distribution_applications', 'label' => '分销员审核', 'icon' => 'AuditOutlined', 'path' => '/mall/distribution/applications', 'permissions' => ['distribution.review']],
            ['code' => 'distribution_members', 'label' => '分销员管理', 'icon' => 'TeamOutlined', 'path' => '/mall/distribution/members', 'permissions' => ['distribution.member_view', 'distribution.member_manage']],
            ['code' => 'distribution_levels', 'label' => '分销等级', 'icon' => 'RiseOutlined', 'path' => '/mall/distribution/levels', 'permissions' => ['distribution.rule_manage']],
            ['code' => 'distribution_settings', 'label' => '分销配置', 'icon' => 'ControlOutlined', 'path' => '/mall/distribution/settings', 'permissions' => ['distribution.settings_manage']],
            ['code' => 'stores', 'label' => '门店管理', 'icon' => 'ShopOutlined', 'path' => '/stores', 'permissions' => ['store.view', 'store.review', 'store.manage', 'store.settle', 'store.printer_manage']],
            ['code' => 'store_analytics', 'label' => '营业统计', 'icon' => 'BarChartOutlined', 'path' => '/stores/analytics', 'permissions' => ['store.view', 'store.manage']],
            ['code' => 'cloud_products', 'label' => '云商品库', 'icon' => 'DatabaseOutlined', 'path' => '/stores/cloud-products', 'permissions' => ['product.manage', 'store.manage']],
            ['code' => 'chain_brands', 'label' => '连锁品牌', 'icon' => 'ApartmentOutlined', 'path' => '/chain-brands', 'permissions' => ['chain_brand.view', 'chain_brand.manage', 'chain_brand.settle']],
            ['code' => 'catering_companies', 'label' => '餐饮公司', 'icon' => 'CoffeeOutlined', 'path' => '/catering-companies', 'permissions' => ['catering.view', 'catering.manage', 'catering.settle']],
            ['code' => 'orders', 'label' => '订单与售后', 'icon' => 'FileDoneOutlined', 'path' => '/orders', 'permissions' => ['fulfillment.manage', 'after_sale.review']],
            ['code' => 'finance', 'label' => '资产与财务', 'icon' => 'WalletOutlined', 'path' => '/finance', 'permissions' => ['finance.manage']],
            ['code' => 'community', 'label' => '社区内容', 'icon' => 'MessageOutlined', 'path' => '/community', 'permissions' => ['community.review']],
            ['code' => 'second_hand', 'label' => '闲置审核', 'icon' => 'SwapOutlined', 'path' => '/second-hand', 'permissions' => ['community.review', 'after_sale.review']],
            ['code' => 'material', 'label' => '资料共享', 'icon' => 'ReadOutlined', 'path' => '/material', 'permissions' => ['material.manage']],
            ['code' => 'live_code', 'label' => '活码管理', 'icon' => 'QrcodeOutlined', 'path' => '/operations/live-codes', 'permissions' => ['live_code.manage']],
            ['code' => 'course', 'label' => '课程中心', 'icon' => 'ReadOutlined', 'path' => '/course', 'permissions' => ['course.view', 'course.review', 'course.category_manage', 'course.application_review']],
            ['code' => 'talent_applications', 'label' => '达人入驻审核', 'icon' => 'IdcardOutlined', 'path' => '/talent/applications', 'permissions' => ['talent.view', 'talent.review']],
            ['code' => 'talent_profile_changes', 'label' => '资料变更复核', 'icon' => 'AuditOutlined', 'path' => '/talent/profile-changes', 'permissions' => ['talent.view', 'talent.review']],
            ['code' => 'talent_task_audit', 'label' => '达人任务审核', 'icon' => 'AuditOutlined', 'path' => '/talent/task-audit', 'permissions' => ['task.review']],
            ['code' => 'talent_library', 'label' => '达人库', 'icon' => 'TeamOutlined', 'path' => '/talent/library', 'permissions' => ['talent.view']],
            ['code' => 'talent_levels', 'label' => '等级规则', 'icon' => 'TrophyOutlined', 'path' => '/talent/levels', 'permissions' => ['talent.view']],
            ['code' => 'talent_platforms', 'label' => '平台分类', 'icon' => 'AppstoreOutlined', 'path' => '/talent/platforms', 'permissions' => ['talent.view']],
            ['code' => 'talent_types', 'label' => '达人类型', 'icon' => 'ProfileOutlined', 'path' => '/talent/types', 'permissions' => ['talent.view']],
            ['code' => 'talent_task_categories', 'label' => '任务类目', 'icon' => 'TagOutlined', 'path' => '/talent/task-categories', 'permissions' => ['talent.view']],
            ['code' => 'talent_business', 'label' => '商务合作', 'icon' => 'FileDoneOutlined', 'path' => '/talent/business', 'permissions' => ['talent.business_manage']],
            ['code' => 'talent_settlements', 'label' => '达人结算', 'icon' => 'AccountBookOutlined', 'path' => '/talent/settlements', 'permissions' => ['talent.settle']],
            ['code' => 'identity_review', 'label' => '实名审核', 'icon' => 'SafetyCertificateOutlined', 'path' => '/identity-review', 'permissions' => ['identity.review']],
            ['code' => 'support', 'label' => '客服工单', 'icon' => 'CustomerServiceOutlined', 'path' => '/support', 'permissions' => ['after_sale.review', 'privacy.manage']],
            ['code' => 'operations', 'label' => '运营与消息', 'icon' => 'NotificationOutlined', 'path' => '/operations', 'permissions' => ['operations.manage']],
            ['code' => 'robot', 'label' => 'XP 机器人', 'icon' => 'RobotOutlined', 'path' => '/robot', 'permissions' => ['robot.view', 'robot.settings_manage', 'robot.message_send']],
            ['code' => 'push', 'label' => '地推运营', 'icon' => 'RocketOutlined', 'path' => '/push', 'permissions' => ['push.view', 'push.team_manage', 'push.settle']],
            ['code' => 'express_pickup', 'label' => '快递代取', 'icon' => 'CarOutlined', 'path' => '/express-pickup', 'permissions' => ['express_pickup.view', 'express_pickup.manage', 'express_pickup.settle', 'express_pickup.printer_manage']],
            ['code' => 'yunlaba', 'label' => '云喇叭配送', 'icon' => 'RocketOutlined', 'path' => '/yunlaba/deliveries', 'permissions' => ['yunlaba.view', 'yunlaba.manage']],
            ['code' => 'cps', 'label' => 'CPS/代购', 'icon' => 'ApiOutlined', 'path' => '/cps', 'permissions' => ['cps.view']],
            ['code' => 'cps_settings', 'label' => 'CPS 对接配置', 'icon' => 'SettingOutlined', 'path' => '/cps/settings', 'permissions' => ['cps.manage']],
            ['code' => 'cps_promotions', 'label' => 'CPS 推广位与业务', 'icon' => 'LinkOutlined', 'path' => '/cps/promotions', 'permissions' => ['cps.view']],
            ['code' => 'cps_orders', 'label' => 'CPS 订单', 'icon' => 'ShoppingCartOutlined', 'path' => '/cps/orders', 'permissions' => ['cps.view']],
            ['code' => 'cps_settlements', 'label' => 'CPS 佣金结算', 'icon' => 'AccountBookOutlined', 'path' => '/cps/settlements', 'permissions' => ['cps.settle']],
            ['code' => 'cps_proxy', 'label' => 'CPS 代购中心', 'icon' => 'ShopOutlined', 'path' => '/cps/proxy', 'permissions' => ['cps.view']],
            ['code' => 'cps_callbacks', 'label' => 'CPS 回调日志', 'icon' => 'HistoryOutlined', 'path' => '/cps/callbacks', 'permissions' => ['cps.manage']],
            ['code' => 'data_board', 'label' => '数据看板', 'icon' => 'BarChartOutlined', 'path' => '/data-board', 'permissions' => ['operations.manage']],
            ['code' => 'data_screen', 'label' => '数字大屏', 'icon' => 'FundProjectionScreenOutlined', 'path' => '/data-screen', 'permissions' => ['operations.manage']],
            ['code' => 'ai_lab_tasks', 'label' => 'AI 生成任务', 'icon' => 'ExperimentOutlined', 'path' => '/ai-lab/tasks', 'permissions' => ['ai_lab.task_view', 'ai_lab.task_manage']],
            ['code' => 'ai_lab_templates', 'label' => 'AI 模板与提示词', 'icon' => 'SnippetsOutlined', 'path' => '/ai-lab/templates', 'permissions' => ['ai_lab.template_manage']],
            ['code' => 'ai_lab_quotas', 'label' => 'AI 额度与成本', 'icon' => 'WalletOutlined', 'path' => '/ai-lab/quotas', 'permissions' => ['ai_lab.quota_manage']],
            ['code' => 'ai_lab_credits', 'label' => 'AI 创作点', 'icon' => 'WalletOutlined', 'path' => '/ai-lab/credits', 'permissions' => ['ai_lab.credit_view']],
            ['code' => 'ai_lab_reviews', 'label' => 'AI 内容审核', 'icon' => 'AuditOutlined', 'path' => '/ai-lab/reviews', 'permissions' => ['ai_lab.review']],
            ['code' => 'short_drama', 'label' => '短剧工场', 'icon' => 'VideoCameraOutlined', 'path' => '/short-drama', 'permissions' => ['short_drama.view']],
            ['code' => 'poster_templates', 'label' => '海报模板', 'icon' => 'PictureOutlined', 'path' => '/config/poster-templates', 'permissions' => ['settings.manage', 'poster.manage']],
            ['code' => 'settings', 'label' => '配置中心', 'icon' => 'SettingOutlined', 'path' => '/settings', 'permissions' => ['settings.manage']],
            ['code' => 'readiness', 'label' => '上线准备', 'icon' => 'SafetyCertificateOutlined', 'path' => '/readiness', 'permissions' => ['settings.manage']],
            ['code' => 'security_roles', 'label' => '角色与管理员', 'icon' => 'SafetyCertificateOutlined', 'path' => '/security/roles', 'permissions' => ['rbac.manage']],
            ['code' => 'security', 'label' => '权限与审计', 'icon' => 'SafetyCertificateOutlined', 'path' => '/security', 'permissions' => ['audit.view', 'audit.view_own']],
        ];

        return array_values(array_filter($items, function (array $item) use ($permissions, $roles, $roleScopes): bool {
            if ($item['code'] === 'dealer_procurement') {
                return $roles->contains('region_agent') && ! $roles->contains('super_admin');
            }
            if ($item['code'] === 'campus_decoration') {
                // 本校范围的角色使用本校装修；全局账号继续使用完整装修中心。
                return $roleScopes->contains('campus') && ! $roleScopes->contains('global');
            }

            return $item['permissions'] === []
                || array_intersect($item['permissions'], $permissions) !== [];
        }));
    }
}
