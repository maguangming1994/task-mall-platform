<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Growth\Models\LotteryPrize;
use App\Modules\Settings\Services\PageSchemeService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Services\TaskClaimService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * 本地演示数据补全（仅 local/testing）。
 *
 * 目标：让「体验账号 13800000001」在用户端各业务页面上都有可展示的示例数据，
 * 便于按模块截图与装修评审。订单/售后/二手/优惠券/购物车/组团/私信复用
 * AuditScreenshotDataSeeder，本 Seeder 只补它没覆盖到的模块。
 */
class LocalScreenshotDemoSeeder extends Seeder
{
    public const DEMO_PHONE = '13800000001';

    public const DEMO_NICKNAME = '用户0001';

    private User $user;

    private int $campusId;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Local screenshot demo data can only be seeded in local or testing environments.');
        }

        $this->campusId = (int) (Campus::query()->where('name', '南昌大学')->value('id')
            ?? Campus::query()->orderBy('id')->value('id'));

        // 商城订单、售后、二手、优惠券、购物车、组团与私信：复用审计演示数据
        $this->callWith(AuditScreenshotDataSeeder::class, [
            'phone' => self::DEMO_PHONE,
            'nickname' => self::DEMO_NICKNAME,
        ]);

        $this->user = User::query()
            ->where('phone_hash', app(PhoneVerificationService::class)->phoneHash(self::DEMO_PHONE))
            ->firstOrFail();

        // 补全年级/专业/学院：否则 client-capabilities 会返回 campus_required=true，
        // 用户端首页会被强制跳到「绑定你的学校」向导，截图里就看不到任何业务数据。
        DB::table('users')->where('id', $this->user->id)->update([
            'campus_id' => $this->campusId,
            'grade_year' => (int) now()->format('Y') - 1,
            'major' => '计算机科学与技术',
            'college' => '信息学院',
            'profile_completed_at' => $this->user->profile_completed_at ?? now(),
            'updated_at' => now(),
        ]);
        $this->user->refresh();

        $this->lotteryPrizes();
        $this->checkIns();
        $this->expressPickupOrders();
        $this->carpoolTrips();
        $this->calendarEvents();
        $this->pushData();
        $this->circlePosts();
        $this->materialRequests();
        $this->aiLabTasks();
        $this->decorationScheme();
        $this->platformMaterials();
        $this->publicCircles();
        $this->refreshActivities();
        $this->refreshTaskWindows();
        $this->taskClaim();

        $this->command?->info(sprintf(
            '本地演示数据就绪：用户 #%d（%s），校区 #%d。',
            $this->user->id,
            $this->user->nickname,
            $this->campusId,
        ));
    }

    private function lotteryPrizes(): void
    {
        $couponTemplateId = CouponTemplate::query()->orderBy('id')->value('id');
        $definitions = [
            ['name' => '谢谢参与', 'prize_type' => LotteryPrize::TYPE_NONE, 'points_amount' => 0, 'weight' => 30, 'stock' => 0, 'icon' => '🎈'],
            ['name' => '5 积分', 'prize_type' => LotteryPrize::TYPE_POINTS, 'points_amount' => 5, 'weight' => 25, 'stock' => 0, 'icon' => '⭐'],
            ['name' => '20 积分', 'prize_type' => LotteryPrize::TYPE_POINTS, 'points_amount' => 20, 'weight' => 20, 'stock' => 0, 'icon' => '🌟'],
            ['name' => '50 积分', 'prize_type' => LotteryPrize::TYPE_POINTS, 'points_amount' => 50, 'weight' => 12, 'stock' => 0, 'icon' => '💫'],
            ['name' => '100 积分', 'prize_type' => LotteryPrize::TYPE_POINTS, 'points_amount' => 100, 'weight' => 5, 'stock' => 0, 'icon' => '🏆'],
            ['name' => '满 20 减 5 元券', 'prize_type' => LotteryPrize::TYPE_COUPON, 'points_amount' => 0, 'weight' => 8, 'stock' => 100, 'icon' => '🎫', 'coupon_template_id' => $couponTemplateId],
        ];

        foreach ($definitions as $index => $definition) {
            LotteryPrize::query()->firstOrCreate(
                ['name' => $definition['name']],
                [
                    'public_id' => (string) Str::ulid(),
                    'prize_type' => $definition['prize_type'],
                    'points_amount' => $definition['points_amount'],
                    'coupon_template_id' => $definition['coupon_template_id'] ?? null,
                    'icon' => $definition['icon'],
                    'weight' => $definition['weight'],
                    'sort' => $index + 1,
                    'is_enabled' => true,
                    'stock' => $definition['stock'],
                ],
            );
        }
    }

    private function checkIns(): void
    {
        // 连续 4 天已签到，今天留空，便于截图展示「立即签到」状态
        for ($offset = 4; $offset >= 1; $offset--) {
            $date = now()->subDays($offset)->toDateString();
            DB::table('daily_check_ins')->updateOrInsert(
                ['user_id' => $this->user->id, 'check_in_date' => $date],
                [
                    'public_id' => (string) Str::ulid(),
                    'streak_days' => 5 - $offset,
                    'reward_points' => 5,
                    'reward_event_key' => 'local-screenshot-checkin-'.$date,
                    'created_at' => now()->subDays($offset),
                    'updated_at' => now()->subDays($offset),
                ],
            );
        }
    }

    private function expressPickupOrders(): void
    {
        $definitions = [
            [
                'key' => 'pending', 'status' => 'pending_accept', 'site' => '菜鸟驿站（三食堂旁）',
                'code' => '8-2-1043', 'info' => '中通快递 小件', 'building' => '3 号宿舍楼',
                'address' => '305 室', 'reward' => 300, 'created' => now()->subMinutes(25),
            ],
            [
                'key' => 'delivered', 'status' => 'delivered', 'site' => '学校快递中心 A 区',
                'code' => 'A-77-2210', 'info' => '京东 中等包裹', 'building' => '图书馆',
                'address' => '一楼服务台', 'reward' => 400, 'created' => now()->subHours(5),
            ],
            [
                'key' => 'completed', 'status' => 'completed', 'site' => '北门丰巢柜',
                'code' => 'F-3019', 'info' => '顺丰 小件', 'building' => '7 号宿舍楼',
                'address' => '212 室', 'reward' => 350, 'created' => now()->subDays(2),
            ],
        ];

        foreach ($definitions as $definition) {
            $paidAt = $definition['created']->copy()->addMinutes(2);
            DB::table('express_pickup_orders')->updateOrInsert(
                ['order_no' => 'EXPSHOT'.strtoupper($definition['key'])],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'user_id' => $this->user->id,
                    'runner_user_id' => $definition['status'] === 'pending_accept' ? null : User::query()->whereKeyNot($this->user->id)->orderBy('id')->value('id'),
                    'status' => $definition['status'],
                    'pickup_site' => $definition['site'],
                    'pickup_code' => $definition['code'],
                    'package_info' => $definition['info'],
                    'package_count' => 1,
                    'deliver_building' => $definition['building'],
                    'deliver_address' => $definition['address'],
                    'contact_name' => $this->user->nickname,
                    'contact_phone' => self::DEMO_PHONE,
                    'reward_cents' => $definition['reward'],
                    'total_cents' => $definition['reward'],
                    'payment_method' => 'wallet',
                    'paid_at' => $paidAt,
                    'paid_amount_cents' => $definition['reward'],
                    'expected_at' => $definition['created']->copy()->addHour(),
                    'accepted_at' => $definition['status'] === 'pending_accept' ? null : $paidAt->copy()->addMinutes(6),
                    'picked_up_at' => in_array($definition['status'], ['delivered', 'completed'], true) ? $paidAt->copy()->addMinutes(18) : null,
                    'delivered_at' => in_array($definition['status'], ['delivered', 'completed'], true) ? $paidAt->copy()->addMinutes(32) : null,
                    'completed_at' => $definition['status'] === 'completed' ? $paidAt->copy()->addMinutes(48) : null,
                    'created_at' => $definition['created'],
                    'updated_at' => $definition['created'],
                ],
            );
        }
    }

    private function carpoolTrips(): void
    {
        $definitions = [
            ['origin' => '南昌大学前湖校区', 'destination' => '南昌西站', 'depart' => now()->addDay()->setTime(8, 30), 'price' => 25.00, 'seats' => 4, 'taken' => 2],
            ['origin' => '南昌大学前湖校区', 'destination' => '红谷滩万达广场', 'depart' => now()->addDays(2)->setTime(14, 0), 'price' => 15.00, 'seats' => 3, 'taken' => 1],
        ];

        foreach ($definitions as $index => $definition) {
            DB::table('carpool_trips')->updateOrInsert(
                ['creator_user_id' => $this->user->id, 'destination' => $definition['destination']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'origin' => $definition['origin'],
                    'depart_at' => $definition['depart'],
                    'seats_total' => $definition['seats'],
                    'seats_taken' => $definition['taken'],
                    'price_per_person' => $definition['price'],
                    'vehicle_type' => $index === 0 ? '轿车' : 'SUV',
                    'contact_note' => '微信联系，出发前 10 分钟在宿舍楼下集合。',
                    'description' => '行李不多可以帮带，费用 AA。',
                    'status' => 'open',
                    'created_at' => now()->subHours(6),
                    'updated_at' => now()->subHours(6),
                ],
            );
        }
    }

    private function calendarEvents(): void
    {
        $definitions = [
            ['title' => '期末考试周', 'type' => 'exam', 'start' => now()->addDays(20), 'end' => now()->addDays(26), 'location' => '各教学楼', 'desc' => '期末考试周，请提前查看考场安排并携带学生证。'],
            ['title' => '校园迎新晚会', 'type' => 'activity', 'start' => now()->addDays(6), 'end' => now()->addDays(6), 'location' => '大学生活动中心', 'desc' => '晚上 19:00 开始，凭学生证入场。'],
            ['title' => '元旦假期', 'type' => 'holiday', 'start' => now()->addDays(17), 'end' => now()->addDays(19), 'location' => null, 'desc' => '元旦放假 3 天，图书馆开放时间另行通知。'],
        ];

        foreach ($definitions as $index => $definition) {
            DB::table('campus_calendar_events')->updateOrInsert(
                ['campus_id' => $this->campusId, 'title' => $definition['title']],
                [
                    'type' => $definition['type'],
                    'start_date' => $definition['start']->toDateString(),
                    'end_date' => $definition['end']->toDateString(),
                    'semester' => '2026-2027 学年第一学期',
                    'week_no' => null,
                    'location' => $definition['location'],
                    'description' => $definition['desc'],
                    'is_published' => true,
                    'sort_order' => $index,
                    'created_at' => now()->subDays(7),
                    'updated_at' => now()->subDays(7),
                ],
            );
        }
    }

    private function pushData(): void
    {
        $leader = User::query()->whereKeyNot($this->user->id)->orderBy('id')->firstOrFail();

        $teams = [
            ['key' => 'star', 'name' => '前湖地推一队', 'slogan' => '一起把校园推广做成正经副业', 'leader' => $leader->id, 'status' => 'recruiting', 'members' => 12],
            ['key' => 'night', 'name' => '校园夜跑推广组', 'slogan' => '晚上也能顺手赚点零花', 'leader' => $this->user->id, 'status' => 'active', 'members' => 8],
        ];

        $teamIds = [];
        foreach ($teams as $team) {
            DB::table('push_teams')->updateOrInsert(
                ['name' => $team['name']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'slogan' => $team['slogan'],
                    'intro' => '校园地推团队，按推广位结算，团队额外奖励按等级发放。',
                    'leader_user_id' => $team['leader'],
                    'level_code' => 'A2',
                    'status' => $team['status'],
                    'settlement_cycle' => 'monthly',
                    'review_hours' => 24,
                    'member_limit' => 50,
                    'member_count' => $team['members'],
                    'month_orders' => 36,
                    'month_commission_cents' => 126000,
                    'created_at' => now()->subDays(30),
                    'updated_at' => now()->subDays(2),
                ],
            );
            $teamIds[$team['key']] = (int) DB::table('push_teams')->where('name', $team['name'])->value('id');
        }

        foreach ($teamIds as $key => $teamId) {
            DB::table('push_team_members')->updateOrInsert(
                ['team_id' => $teamId, 'user_id' => $this->user->id],
                [
                    'campus_id' => $this->campusId,
                    'role' => $key === 'night' ? 'leader' : 'member',
                    'level_code' => 'A1',
                    'status' => 'active',
                    'month_orders' => 9,
                    'month_commission_cents' => 31500,
                    'joined_at' => now()->subDays(20),
                    'created_at' => now()->subDays(20),
                    'updated_at' => now()->subDays(3),
                ],
            );
        }

        $tasks = [
            ['title' => '食堂门口扫码关注', 'desc' => '在三食堂门口引导同学扫码关注小程序，现场发放小礼品。', 'reward' => 200, 'quota' => 100, 'claimed' => 42],
            ['title' => '宿舍楼张贴活动海报', 'desc' => '在 3 号、7 号宿舍楼公告栏张贴活动海报并拍照回传。', 'reward' => 150, 'quota' => 60, 'claimed' => 23],
            ['title' => '新生群推广邀请', 'desc' => '在新生群转发活动链接，保留 24 小时并截图。', 'reward' => 300, 'quota' => 80, 'claimed' => 51],
        ];

        $taskIds = [];
        foreach ($tasks as $index => $task) {
            DB::table('push_tasks')->updateOrInsert(
                ['title' => $task['title']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'description' => $task['desc'],
                    'cover_text' => '校园推广',
                    'reward_cents' => $task['reward'],
                    'quota' => $task['quota'],
                    'claimed_count' => $task['claimed'],
                    'per_user_limit' => 1,
                    'starts_at' => now()->subDays(5),
                    'ends_at' => now()->addDays(20),
                    'status' => 'published',
                    'created_at' => now()->subDays(5),
                    'updated_at' => now()->subDays(5),
                ],
            );
            $taskIds[] = (int) DB::table('push_tasks')->where('title', $task['title'])->value('id');
        }

        foreach (array_slice($taskIds, 0, 2) as $index => $taskId) {
            DB::table('push_positions')->updateOrInsert(
                ['task_id' => $taskId, 'user_id' => $this->user->id],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'team_id' => $teamIds['night'],
                    'keyword' => $index === 0 ? '校园推广-食堂' : '校园推广-宿舍',
                    'status' => 'active',
                    'claimed_at' => now()->subDays(2 - $index),
                    'expires_at' => now()->addDays(10),
                    'created_at' => now()->subDays(2 - $index),
                    'updated_at' => now()->subDays(2 - $index),
                ],
            );
        }
    }

    private function circlePosts(): void
    {
        $circleId = (int) (DB::table('circles')->orderBy('id')->value('id') ?? 0);
        if ($circleId === 0) {
            return;
        }

        $authors = User::query()->whereKeyNot($this->user->id)->orderBy('id')->limit(2)->pluck('id')->all();
        $definitions = [
            ['title' => '今天自习室占到靠窗位置了，效率翻倍', 'content' => '早上 7 点半到图书馆，靠窗座位还剩几个，建议大家早点来。下午一起自习的可以留言～'],
            ['title' => '求推荐靠谱的考研机构', 'content' => '打算报 2027 考研，想问问大家有没有踩过坑或者推荐的机构，最好有自习位的那种。'],
            ['title' => '图书馆闭馆音乐换成钢琴曲了', 'content' => '闭馆前那首钢琴曲真的很好听，有人知道名字吗？'],
        ];

        foreach ($definitions as $index => $definition) {
            $hash = hash('sha256', 'local-screenshot-circle-post-'.$index);
            if (DB::table('community_posts')->where('idempotency_key_hash', $hash)->exists()) {
                continue;
            }
            $publicId = (string) Str::ulid();
            $postId = DB::table('community_posts')->insertGetId([
                'public_id' => $publicId,
                'user_id' => $authors[$index % max(1, count($authors))] ?? $this->user->id,
                'title' => $definition['title'],
                'content' => $definition['content'],
                'status' => 'published',
                'current_version_no' => 1,
                'published_version_no' => 1,
                'comment_count' => 0,
                'reward_granted' => true,
                'idempotency_key_hash' => $hash,
                'review_note' => '本地演示内容。',
                'published_at' => now()->subHours(6 - $index),
                'created_at' => now()->subHours(6 - $index),
                'updated_at' => now()->subHours(6 - $index),
            ]);

            DB::table('community_post_versions')->insert([
                'public_id' => (string) Str::ulid(),
                'community_post_id' => $postId,
                'version_no' => 1,
                'title' => $definition['title'],
                'content' => $definition['content'],
                'review_status' => 'approved',
                'rule_snapshot' => json_encode(['review_mode' => 'pre_review', 'title_min' => 5, 'title_max' => 60, 'content_min' => 20, 'content_max' => 5000]),
                'review_note' => '本地演示内容。',
                'reviewed_at' => now()->subHours(6 - $index),
                'created_at' => now()->subHours(6 - $index),
                'updated_at' => now()->subHours(6 - $index),
            ]);

            DB::table('community_post_circles')->updateOrInsert(
                ['community_post_id' => $postId, 'circle_id' => $circleId],
                ['created_at' => now()->subHours(6 - $index), 'updated_at' => now()->subHours(6 - $index)],
            );
        }
    }

    private function materialRequests(): void
    {
        $definitions = [
            ['title' => '求《数据库系统概论》第 6 版 PDF', 'requirement' => '王珊版，最好是带习题答案的版本，愿意用积分交换。', 'status' => 'pending'],
            ['title' => '求高数期末复习提纲', 'requirement' => '同济第八版上册，希望有老师划的重点范围。', 'status' => 'processing'],
        ];

        foreach ($definitions as $definition) {
            DB::table('material_requests')->updateOrInsert(
                ['user_id' => $this->user->id, 'title' => $definition['title']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'requirement' => $definition['requirement'],
                    'status' => $definition['status'],
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subDays(1),
                ],
            );
        }
    }

    private function aiLabTasks(): void
    {
        $definitions = [
            ['capability' => 'copy', 'title' => '校园奶茶店开业文案', 'result' => ['copy' => '新店开业，第二杯半价，前 100 名送小料。']],
            ['capability' => 'image', 'title' => '社团招新主视觉', 'result' => ['asset_url' => '/content/home/promo-group-buy.png']],
        ];

        foreach ($definitions as $index => $definition) {
            DB::table('ai_lab_tasks')->updateOrInsert(
                ['scope_type' => 'user', 'scope_id' => $this->user->id, 'title' => $definition['title']],
                [
                    'public_id' => (string) Str::ulid(),
                    'owner_user_id' => $this->user->id,
                    'capability' => $definition['capability'],
                    'stage' => 'done',
                    'status' => 'succeeded',
                    'progress' => 100,
                    'input_payload' => json_encode(['prompt' => $definition['title']]),
                    'request_hash' => hash('sha256', 'local-screenshot-ai-'.$index),
                    'idempotency_key_hash' => hash('sha256', 'local-screenshot-ai-idem-'.$index),
                    'result_payload' => json_encode($definition['result']),
                    'review_status' => 'none',
                    'quota_units' => 1,
                    'submitted_at' => now()->subDays(1),
                    'finished_at' => now()->subDays(1)->addMinutes(2),
                    'created_at' => now()->subDays(1),
                    'updated_at' => now()->subDays(1),
                ],
            );
        }
    }

    /**
     * 通用 DIY 页面（pages/decoration/index）必须带方案 ID 才能打开，
     * 这里建一个演示方案，并把 ID 写给截图脚本使用。
     */
    private function decorationScheme(): void
    {
        $actor = AdminUser::query()->orderBy('id')->first();
        if ($actor === null) {
            return;
        }

        $service = app(PageSchemeService::class);
        $name = '校园活动专题页';
        $page = $this->demoDecorationPage();
        $existing = collect($service->overview()['schemes'] ?? [])->firstWhere('name', $name);
        // 方案必须是全站级（campus_id 为空），否则其它校区的请求会 404
        if ($existing !== null && ($existing['campus_id'] ?? null) !== null) {
            $service->remove((string) $existing['id'], $actor);
            $existing = null;
        }
        $scheme = $existing
            ? $service->update((string) $existing['id'], $name, $page, $actor)
            : $service->createWithPage($name, 'home', null, $page, $actor);

        $dir = storage_path('app/local-screenshot');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/decoration-scheme-id.txt', (string) $scheme['id']);
    }

    /** @return array<string, mixed> */
    private function demoDecorationPage(): array
    {
        return [
            'name' => '校园活动专题页',
            'title' => '校园活动专题',
            'description' => '后台可视化装修生成的本地演示专题页',
            'cover_url' => '',
            'background_color' => '#F5F6F8',
            'background_url' => '',
            'style_version' => 'v1',
            'sections' => [
                [
                    'id' => 'local-sec-title',
                    'type' => 'page_title',
                    'enabled' => true,
                    'style' => $this->sectionStyle(),
                    'props' => ['title' => '校园活动专题', 'subtitle' => '本地演示装修页面', 'align' => 'left'],
                ],
                [
                    'id' => 'local-sec-notice',
                    'type' => 'notice_bar',
                    'enabled' => true,
                    'style' => $this->sectionStyle(),
                    'props' => ['title' => '活动报名中', 'content' => '本周活动名额有限，先到先得。', 'tone' => 'warning'],
                ],
                [
                    'id' => 'local-sec-rich',
                    'type' => 'rich_text',
                    'enabled' => true,
                    'style' => $this->sectionStyle(),
                    'props' => ['html' => '<p>这里是管理后台「页面装修」下发的专题内容，可自由调整模块顺序、文案与配色。</p>'],
                ],
                [
                    'id' => 'local-sec-nav',
                    'type' => 'list_nav',
                    'enabled' => true,
                    'style' => $this->sectionStyle(),
                    'props' => ['items' => [
                        ['title' => '任务大厅', 'subtitle' => '领取校园悬赏任务', 'link_type' => 'tasks'],
                        ['title' => '校园商城', 'subtitle' => '积分兑换好物', 'link_type' => 'products'],
                        ['title' => '校园社区', 'subtitle' => '看看同学们在聊什么', 'link_type' => 'community'],
                    ]],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function sectionStyle(): array
    {
        return [
            'margin' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
            'padding' => ['top' => 12, 'right' => 16, 'bottom' => 12, 'left' => 16],
            'radius' => 16,
            'corner_radius' => false,
            'radius_corners' => ['top_left' => 0, 'top_right' => 0, 'bottom_left' => 0, 'bottom_right' => 0],
            'opacity' => 100,
            'display_daily_start' => '',
            'display_daily_end' => '',
            'background_type' => 'none',
            'background_color' => '',
            'background_image' => '',
            'background_gradient' => '',
            'border' => false,
            'border_color' => '',
            'shadow' => false,
            'channels' => ['h5', 'miniapp'],
            'display_start' => '',
            'display_end' => '',
        ];
    }

    /** 平台资料库只展示 circle_id 为空的资料，圈内资料不会出现在这里 */
    private function platformMaterials(): void
    {
        $definitions = [
            ['title' => '高数期末复习提纲（同济第八版）', 'desc' => '按章节整理的重点公式与典型例题，适合考前一周速览。', 'type' => 'pdf', 'url' => 'https://pan.baidu.com/s/demo-platform-math', 'code' => 'math'],
            ['title' => '大学英语四级高频词汇表', 'desc' => '近 5 年真题高频词 1200 个，附例句与音频。', 'type' => 'doc', 'url' => 'https://pan.baidu.com/s/demo-platform-cet4', 'code' => 'cet4'],
        ];

        foreach ($definitions as $definition) {
            DB::table('materials')->updateOrInsert(
                ['title' => $definition['title']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'category_id' => null,
                    'uploader_user_id' => $this->user->id,
                    'uploader_name' => $this->user->nickname,
                    'description' => $definition['desc'],
                    'netdisk_type' => 'baidu',
                    'share_url' => $definition['url'],
                    'extract_code' => $definition['code'],
                    'file_type' => $definition['type'],
                    'source' => 'user',
                    'status' => 'approved',
                    'reviewed_at' => now()->subDay(),
                    'view_count' => 128,
                    'fetch_count' => 46,
                    'circle_id' => null,
                    'created_at' => now()->subDays(3),
                    'updated_at' => now()->subDays(1),
                ],
            );
        }
    }

    /** 口令圈不会出现在校区圈子广场，这里补两个公开圈子 */
    private function publicCircles(): void
    {
        $definitions = [
            ['name' => '前湖二手交易圈', 'desc' => '校内当面交易，闲置转让、求购都可以发。', 'category' => 'second_hand', 'members' => 128],
            ['name' => '图书馆自习搭子', 'desc' => '每天组队自习，互相监督打卡。', 'category' => 'study', 'members' => 64],
        ];

        foreach ($definitions as $definition) {
            DB::table('circles')->updateOrInsert(
                ['name' => $definition['name']],
                [
                    'public_id' => (string) Str::ulid(),
                    'campus_id' => $this->campusId,
                    'description' => $definition['desc'],
                    'cover_url' => null,
                    'category' => $definition['category'],
                    'member_count' => $definition['members'],
                    'is_published' => true,
                    'sort_order' => 0,
                    'access_mode' => 'campus',
                    'owner_user_id' => $this->user->id,
                    'announcement' => '欢迎加入，发言请遵守校园社区规范。',
                    'announcement_updated_at' => now()->subDay(),
                    'created_at' => now()->subDays(20),
                    'updated_at' => now()->subDay(),
                ],
            );
        }
    }

    /** 组装演示活动早于当前时间会从大厅消失，这里把开始时间顺延到未来 */
    private function refreshActivities(): void
    {
        $titles = ['期末图书馆自习打卡小队', '周末羽毛球双打约球'];
        foreach ($titles as $index => $title) {
            DB::table('community_activities')
                ->where('title', $title)
                ->update([
                    'starts_at' => now()->addDays($index * 2 + 2),
                    'updated_at' => now(),
                ]);
        }
    }

    /** 演示任务的领取截止时间早已过期，这里顺延到未来，让任务大厅会出现「可接单」任务 */
    private function refreshTaskWindows(): void
    {
        foreach (DB::table('task_versions')->where('status', 'published')->get(['id', 'content']) as $row) {
            $content = json_decode((string) $row->content, true);
            if (! is_array($content)) {
                continue;
            }
            $content['claim_starts_at'] = now()->subDays(2)->toIso8601String();
            $content['claim_ends_at'] = now()->addDays(9)->toIso8601String();
            $content['submit_ends_at'] = now()->addDays(14)->toIso8601String();
            DB::table('task_versions')->where('id', $row->id)->update([
                'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    /** 为演示账号领一单任务，让「任务领取」页有进行中的记录 */
    private function taskClaim(): void
    {
        if (DB::table('task_claims')->where('user_id', $this->user->id)->whereIn('status', ['claimed', 'submitted', 'in_progress'])->exists()) {
            return;
        }

        $service = app(TaskClaimService::class);
        foreach (Task::query()->where('status', 'published')->orderBy('id')->limit(10)->get() as $task) {
            try {
                $service->claim($this->user, $task, 'local-screenshot-claim-v1');

                return;
            } catch (\Throwable) {
                continue;
            }
        }
    }
}
