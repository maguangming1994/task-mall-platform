<?php

namespace Database\Seeders;

use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['code' => 'user.view_masked', 'name' => '查看脱敏用户', 'group' => 'user'],
            ['code' => 'user.view_sensitive', 'name' => '查看完整敏感资料', 'group' => 'user'],
            ['code' => 'identity.resolve', 'name' => '处理身份合并冲突', 'group' => 'user'],
            ['code' => 'identity.review', 'name' => '审核实名认证', 'group' => 'user'],
            ['code' => 'privacy.manage', 'name' => '处理隐私请求与账号注销', 'group' => 'user'],
            ['code' => 'legal.manage', 'name' => '管理协议版本与发布', 'group' => 'system'],
            ['code' => 'task.view', 'name' => '查看任务', 'group' => 'task'],
            ['code' => 'task.manage', 'name' => '管理任务', 'group' => 'task'],
            ['code' => 'task.review', 'name' => '审核任务提交', 'group' => 'task'],
            ['code' => 'task.frontend_publish', 'name' => '用户端发布任务', 'group' => 'task'],
            ['code' => 'task.publisher_review', 'name' => '审核达人任务发布人申请', 'group' => 'task'],
            ['code' => 'exam.view', 'name' => '查看培训考核', 'group' => 'task'],
            ['code' => 'exam.question_manage', 'name' => '管理试题库与导入', 'group' => 'task'],
            ['code' => 'exam.paper_manage', 'name' => '管理试卷与组卷', 'group' => 'task'],
            ['code' => 'exam.requirement_manage', 'name' => '管理考核规则与学习资料', 'group' => 'task'],
            ['code' => 'exam.attempt_view', 'name' => '查看考试成绩与资格', 'group' => 'task'],
            ['code' => 'push.view', 'name' => '查看地推运营', 'group' => 'push'],
            ['code' => 'push.team_manage', 'name' => '管理地推团队', 'group' => 'push'],
            ['code' => 'push.member_manage', 'name' => '管理地推成员与等级', 'group' => 'push'],
            ['code' => 'push.rule_manage', 'name' => '配置地推佣金规则', 'group' => 'push'],
            ['code' => 'push.task_manage', 'name' => '配置地推推广任务', 'group' => 'push'],
            ['code' => 'push.review', 'name' => '审核地推申请与交单', 'group' => 'push'],
            ['code' => 'push.settle', 'name' => '管理地推结算批次', 'group' => 'push'],
            ['code' => 'push.admin_manage', 'name' => '管理本区域地推运营账号', 'group' => 'push'],
            ['code' => 'robot.view', 'name' => '查看 XP 机器人', 'group' => 'robot'],
            ['code' => 'robot.settings_manage', 'name' => '配置 XP 机器人', 'group' => 'robot'],
            ['code' => 'robot.message_send', 'name' => '发送 XP 群消息', 'group' => 'robot'],
            ['code' => 'express_pickup.view', 'name' => '查看快递代取', 'group' => 'express_pickup'],
            ['code' => 'express_pickup.manage', 'name' => '管理快递代取订单与跑腿', 'group' => 'express_pickup'],
            ['code' => 'express_pickup.settle', 'name' => '结算跑腿收益', 'group' => 'express_pickup'],
            ['code' => 'express_pickup.printer_manage', 'name' => '配置校区小票机', 'group' => 'express_pickup'],
            ['code' => 'yunlaba.view', 'name' => '查看云喇叭配送', 'group' => 'yunlaba'],
            ['code' => 'yunlaba.manage', 'name' => '管理云喇叭配送与重试', 'group' => 'yunlaba'],
            ['code' => 'cps.view', 'name' => '查看 CPS/代购', 'group' => 'cps'],
            ['code' => 'cps.manage', 'name' => '管理 CPS 配置、推广与回调', 'group' => 'cps'],
            ['code' => 'cps.settle', 'name' => '管理 CPS 结算与佣金', 'group' => 'cps'],
            ['code' => 'community.review', 'name' => '审核社区内容', 'group' => 'community'],
            ['code' => 'material.manage', 'name' => '管理资料共享', 'group' => 'material'],
            ['code' => 'live_code.manage', 'name' => '管理活码', 'group' => 'operations'],
            ['code' => 'course.view', 'name' => '查看课程', 'group' => 'course'],
            ['code' => 'course.review', 'name' => '审核与上下架课程', 'group' => 'course'],
            ['code' => 'course.category_manage', 'name' => '管理课程类目', 'group' => 'course'],
            ['code' => 'course.application_review', 'name' => '审核导师与班主任认证', 'group' => 'course'],
            ['code' => 'talent.view', 'name' => '查看达人库', 'group' => 'talent'],
            ['code' => 'talent.review', 'name' => '审核达人入驻申请', 'group' => 'talent'],
            ['code' => 'talent.manage', 'name' => '管理达人资料与状态', 'group' => 'talent'],
            ['code' => 'talent.business_manage', 'name' => '管理达人商务合作', 'group' => 'talent'],
            ['code' => 'talent.settle', 'name' => '创建与确认达人结算', 'group' => 'talent'],
            ['code' => 'product.manage', 'name' => '管理商品与优惠券', 'group' => 'mall'],
            ['code' => 'distribution.view', 'name' => '查看商品分销佣金', 'group' => 'mall'],
            ['code' => 'distribution.member_view', 'name' => '查看分销员与团队', 'group' => 'mall'],
            ['code' => 'distribution.member_manage', 'name' => '管理分销员状态与等级', 'group' => 'mall'],
            ['code' => 'distribution.review', 'name' => '审核分销员申请', 'group' => 'mall'],
            ['code' => 'distribution.rule_manage', 'name' => '管理分销等级规则', 'group' => 'mall'],
            ['code' => 'distribution.settings_manage', 'name' => '配置分销开关与比例', 'group' => 'mall'],
            ['code' => 'dealer.procurement', 'name' => '省市区经销商自主进货', 'group' => 'mall'],
            ['code' => 'dealer.order_manage', 'name' => '管理经销商进货单', 'group' => 'mall'],
            ['code' => 'dealer.ship_manage', 'name' => '经销商订单发货', 'group' => 'mall'],
            ['code' => 'dealer.printer_manage', 'name' => '管理经销商小票机', 'group' => 'mall'],
            ['code' => 'dealer.settings_manage', 'name' => '配置经销商进货折扣', 'group' => 'mall'],
            ['code' => 'store.view', 'name' => '查看门店', 'group' => 'store'],
            ['code' => 'store.review', 'name' => '审核开店申请', 'group' => 'store'],
            ['code' => 'store.manage', 'name' => '管理门店与门店商品', 'group' => 'store'],
            ['code' => 'store.settle', 'name' => '管理门店结算', 'group' => 'store'],
            ['code' => 'store.printer_manage', 'name' => '管理门店小票机', 'group' => 'store'],
            ['code' => 'store.manager_portal', 'name' => '店长PC工作台', 'group' => 'store'],
            ['code' => 'chain_brand.view', 'name' => '查看连锁品牌', 'group' => 'store'],
            ['code' => 'chain_brand.manage', 'name' => '管理连锁品牌与克隆', 'group' => 'store'],
            ['code' => 'chain_brand.settle', 'name' => '查看连锁品牌汇总结算', 'group' => 'store'],
            ['code' => 'catering.view', 'name' => '查看餐饮公司', 'group' => 'store'],
            ['code' => 'catering.manage', 'name' => '管理餐饮公司与档口归组', 'group' => 'store'],
            ['code' => 'catering.settle', 'name' => '查看餐饮公司汇总结算', 'group' => 'store'],
            ['code' => 'fulfillment.manage', 'name' => '管理库存与履约', 'group' => 'mall'],
            ['code' => 'after_sale.review', 'name' => '审核售后', 'group' => 'after_sale'],
            ['code' => 'finance.manage', 'name' => '管理支付与对账', 'group' => 'finance'],
            ['code' => 'supplier.manage', 'name' => '供应商中心管理', 'group' => 'operations'],
            ['code' => 'operations.manage', 'name' => '管理通知与运营', 'group' => 'operations'],
            ['code' => 'poster.manage', 'name' => '管理代理海报模板', 'group' => 'operations'],
            ['code' => 'campus.manage', 'name' => '管理学校与代理', 'group' => 'campus'],
            ['code' => 'campus.module_manage', 'name' => '配置校区功能模块与套餐', 'group' => 'campus'],
            ['code' => 'campus_address.manage', 'name' => '管理校区特定地址与费用', 'group' => 'campus'],
            ['code' => 'campus.decoration_manage', 'name' => '装修本校页面', 'group' => 'campus'],
            ['code' => 'deployment.manage', 'name' => '管理发布、灰度与回滚', 'group' => 'system'],
            ['code' => 'settings.manage', 'name' => '管理系统配置', 'group' => 'system'],
            ['code' => 'settings.approve', 'name' => '审核高风险系统配置', 'group' => 'system'],
            ['code' => 'rbac.manage', 'name' => '管理角色权限', 'group' => 'system'],
            ['code' => 'audit.view', 'name' => '查看全局审计', 'group' => 'audit'],
            ['code' => 'audit.view_own', 'name' => '查看本人审计', 'group' => 'audit'],
            ['code' => 'ai_lab.task_view', 'name' => '查看 AI 实验室任务与成本', 'group' => 'ai'],
            ['code' => 'ai_lab.task_manage', 'name' => '重试与取消 AI 实验室任务', 'group' => 'ai'],
            ['code' => 'ai_lab.template_manage', 'name' => '管理 AI 实验室模板与提示词', 'group' => 'ai'],
            ['code' => 'ai_lab.quota_manage', 'name' => '管理 AI 实验室额度与预算', 'group' => 'ai'],
            ['code' => 'ai_lab.review', 'name' => '审核 AI 实验室生成内容', 'group' => 'ai'],
            ['code' => 'ai_lab.credit_view', 'name' => '查看 AI 创作点账户与流水', 'group' => 'ai'],
            ['code' => 'ai_lab.credit_purchase', 'name' => '购买与分配 AI 创作点', 'group' => 'ai'],
            ['code' => 'ai_lab.credit_manage', 'name' => '管理 AI 创作点账户与退款', 'group' => 'ai'],
            ['code' => 'ai_lab.credit_package_manage', 'name' => '管理 AI 创作点套餐', 'group' => 'ai'],
            ['code' => 'ai_lab.credit_order_manage', 'name' => '确认 AI 创作点订单收款', 'group' => 'ai'],
            ['code' => 'short_drama.view', 'name' => '查看短剧项目、任务与流水', 'group' => 'short_drama'],
            ['code' => 'short_drama.manage', 'name' => '创建、取消与重试短剧项目', 'group' => 'short_drama'],
            ['code' => 'short_drama.review', 'name' => '审核短剧成片', 'group' => 'short_drama'],
            ['code' => 'short_drama.tenant_manage', 'name' => '管理短剧租户与额度', 'group' => 'short_drama'],
            ['code' => 'short_drama.provider_manage', 'name' => '管理短剧生成供应商', 'group' => 'short_drama'],
            ['code' => 'card_key.view', 'name' => '查看卡密池、批次与发放记录', 'group' => 'card_key'],
            ['code' => 'card_key.manage', 'name' => '导入卡密、撤回批次与配置字段', 'group' => 'card_key'],
            ['code' => 'card_key.decrypt', 'name' => '解密查看卡密明文（需二次确认）', 'group' => 'card_key'],
        ];

        foreach ($permissions as $attributes) {
            Permission::query()->updateOrCreate(['code' => $attributes['code']], $attributes);
        }

        $rolePermissions = [
            'super_admin' => array_column($permissions, 'code'),
            'platform_admin' => ['user.view_masked', 'identity.review', 'privacy.manage', 'legal.manage', 'task.view', 'task.manage', 'task.frontend_publish', 'task.publisher_review', 'exam.view', 'push.view', 'push.team_manage', 'push.member_manage', 'push.rule_manage', 'push.task_manage', 'push.review', 'push.settle', 'push.admin_manage', 'store.view', 'store.review', 'dealer.order_manage', 'dealer.ship_manage', 'dealer.printer_manage', 'talent.view', 'talent.review', 'card_key.view', 'card_key.manage', 'card_key.decrypt', 'audit.view_own'],
            'operations_admin' => ['user.view_masked', 'task.view', 'task.manage', 'task.publisher_review', 'exam.view', 'exam.question_manage', 'exam.paper_manage', 'exam.requirement_manage', 'exam.attempt_view', 'product.manage', 'distribution.view', 'distribution.member_view', 'distribution.member_manage', 'distribution.review', 'distribution.rule_manage', 'distribution.settings_manage', 'dealer.order_manage', 'dealer.ship_manage', 'dealer.printer_manage', 'operations.manage', 'material.manage', 'live_code.manage', 'course.view', 'course.review', 'course.category_manage', 'course.application_review', 'robot.view', 'robot.settings_manage', 'express_pickup.view', 'express_pickup.manage', 'express_pickup.printer_manage', 'yunlaba.view', 'yunlaba.manage', 'store.view', 'store.review', 'store.manage', 'store.printer_manage', 'chain_brand.view', 'chain_brand.manage', 'chain_brand.settle', 'catering.view', 'catering.manage', 'catering.settle', 'talent.view', 'talent.review', 'talent.manage', 'talent.business_manage', 'cps.view', 'cps.manage', 'ai_lab.task_view', 'ai_lab.task_manage', 'ai_lab.template_manage', 'ai_lab.quota_manage', 'ai_lab.review', 'ai_lab.credit_view', 'ai_lab.credit_purchase', 'ai_lab.credit_manage', 'ai_lab.credit_package_manage', 'ai_lab.credit_order_manage', 'short_drama.view', 'short_drama.manage', 'short_drama.review', 'short_drama.tenant_manage', 'short_drama.provider_manage', 'card_key.view', 'card_key.manage', 'audit.view_own'],
            'campus_agent' => ['user.view_masked', 'identity.review', 'task.view', 'task.manage', 'task.review', 'exam.view', 'exam.attempt_view', 'community.review', 'material.manage', 'course.view', 'course.review', 'course.category_manage', 'course.application_review', 'product.manage', 'distribution.view', 'distribution.member_view', 'distribution.review', 'campus.manage', 'campus_address.manage', 'campus.decoration_manage', 'poster.manage', 'push.view', 'push.team_manage', 'push.member_manage', 'push.review', 'push.admin_manage', 'robot.view', 'robot.settings_manage', 'express_pickup.view', 'express_pickup.manage', 'express_pickup.printer_manage', 'yunlaba.view', 'yunlaba.manage', 'store.view', 'store.review', 'store.manage', 'store.printer_manage', 'talent.view', 'talent.review', 'audit.view_own', 'ai_lab.credit_view', 'ai_lab.credit_purchase'],
            'region_agent' => ['user.view_masked', 'identity.review', 'task.view', 'task.manage', 'task.review', 'exam.view', 'exam.attempt_view', 'community.review', 'material.manage', 'course.view', 'course.review', 'course.category_manage', 'course.application_review', 'product.manage', 'distribution.view', 'distribution.member_view', 'distribution.review', 'dealer.procurement', 'campus.manage', 'campus_address.manage', 'poster.manage', 'push.view', 'push.team_manage', 'push.member_manage', 'push.review', 'push.admin_manage', 'robot.view', 'robot.settings_manage', 'express_pickup.view', 'express_pickup.manage', 'express_pickup.printer_manage', 'yunlaba.view', 'yunlaba.manage', 'store.view', 'store.review', 'store.manage', 'store.printer_manage', 'audit.view_own', 'ai_lab.credit_view', 'ai_lab.credit_purchase'],
            'task_reviewer' => ['user.view_masked', 'task.view', 'task.review', 'task.publisher_review', 'talent.view', 'talent.review', 'after_sale.review', 'audit.view_own'],
            'push_operator' => ['user.view_masked', 'push.view', 'push.team_manage', 'push.member_manage', 'push.rule_manage', 'push.task_manage', 'push.review', 'push.settle', 'push.admin_manage', 'audit.view_own'],
            'region_push_operator' => ['user.view_masked', 'push.view', 'push.team_manage', 'push.member_manage', 'push.review', 'push.admin_manage', 'audit.view_own'],
            'campus_push_operator' => ['user.view_masked', 'push.view', 'push.team_manage', 'push.member_manage', 'push.review', 'push.admin_manage', 'audit.view_own'],
            'community_reviewer' => ['user.view_masked', 'community.review', 'ai_lab.review', 'short_drama.view', 'short_drama.review', 'audit.view_own'],
            'customer_service' => ['user.view_masked', 'identity.review', 'privacy.manage', 'task.view', 'after_sale.review', 'store.view', 'talent.view', 'ai_lab.task_view', 'ai_lab.credit_view', 'short_drama.view', 'card_key.view', 'audit.view_own'],
            'warehouse' => ['user.view_sensitive', 'product.manage', 'fulfillment.manage', 'store.view', 'store.manage', 'store.printer_manage', 'dealer.ship_manage', 'dealer.printer_manage', 'card_key.view', 'card_key.manage', 'audit.view_own'],
            'finance' => ['user.view_masked', 'finance.manage', 'distribution.view', 'after_sale.review', 'express_pickup.view', 'express_pickup.settle', 'store.view', 'store.settle', 'chain_brand.view', 'chain_brand.settle', 'catering.view', 'catering.settle', 'talent.view', 'talent.settle', 'cps.view', 'cps.settle', 'ai_lab.task_view', 'ai_lab.quota_manage', 'ai_lab.credit_view', 'ai_lab.credit_manage', 'ai_lab.credit_package_manage', 'ai_lab.credit_order_manage', 'card_key.view', 'audit.view'],
            'auditor' => ['user.view_masked', 'task.view', 'distribution.view', 'store.view', 'talent.view', 'cps.view', 'audit.view'],
            'store_manager' => ['store.manager_portal'],
        ];

        $roleNames = [
            'super_admin' => '超级管理员',
            'platform_admin' => '平台管理员',
            'operations_admin' => '运营管理员',
            'campus_agent' => '学校代理',
            'region_agent' => '省市区经销商（省/市/区县）',
            'task_reviewer' => '任务审核员',
            'push_operator' => '地推运营',
            'region_push_operator' => '区域地推运营',
            'campus_push_operator' => '本校地推运营',
            'community_reviewer' => '社区审核员',
            'customer_service' => '客服人员',
            'warehouse' => '仓储人员',
            'finance' => '财务人员',
            'auditor' => '审计人员',
            'store_manager' => '店长',
        ];

        $roleScopes = [
            'campus_agent' => Role::SCOPE_CAMPUS,
            'region_agent' => Role::SCOPE_REGION,
            'campus_push_operator' => Role::SCOPE_CAMPUS,
            'region_push_operator' => Role::SCOPE_REGION,
        ];

        foreach ($rolePermissions as $code => $permissionCodes) {
            $role = Role::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $roleNames[$code], 'system_role' => true, 'scope' => $roleScopes[$code] ?? Role::SCOPE_GLOBAL],
            );
            $role->permissions()->sync(
                Permission::query()->whereIn('code', $permissionCodes)->pluck('id'),
            );
        }
    }
}
