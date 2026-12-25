<?php

/**
 * B1 双进程并发验证脚本（仅本地使用）。
 *
 * 用法（在 apps/api 下，schema 用 DB_SEARCH_PATH 切换，需先迁移到干净库）：
 *   $env:DB_SEARCH_PATH='concur_test'; php concurrency_check.php prepare
 *   $env:DB_SEARCH_PATH='concur_test'; php concurrency_check.php claim 1 <startAt>
 *   $env:DB_SEARCH_PATH='concur_test'; php concurrency_check.php claim 2 <startAt>
 *
 * prepare 通过真实后台接口建素材组并上传 1 组素材，任务与版本直接落库（后台发布接口要求近期 MFA，
 * 本地脚本不绕过安全校验）；claim 直接调用 AccountBatchService::claim，两个进程同时抢最后一组。
 */

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\TaskClaimService;
use Database\Seeders\RbacSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$statePath = __DIR__.'/storage/app/concur_state.json';

function api(string $method, string $uri, array $payload = [], ?string $token = null, array $files = []): array
{
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($token !== null) {
        $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
    }
    if (isset($payload['_idem'])) {
        $server['HTTP_IDEMPOTENCY_KEY'] = (string) $payload['_idem'];
        unset($payload['_idem']);
    }
    $request = Request::create($uri, $method, [], [], $files, $server, $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE));
    $response = app()->handle($request);

    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
}

function makePng(string $path, int $seed, int $width = 120): void
{
    $image = imagecreatetruecolor($width, 120);
    for ($x = 0; $x < $width; $x++) {
        imageline($image, $x, 0, $x, 119, (int) imagecolorallocate($image, ($x * 2 + $seed) % 255, (255 - $x * 2 + $seed) % 255, ($seed * 7) % 255));
    }
    imagepng($image, $path);
    imagedestroy($image);
}

$cmd = $argv[1] ?? 'help';

if ($cmd === 'prepare') {
    // set：1 组素材 + 名额 2，抢「最后一组」；quota：2 组素材 + 名额 1，抢「最后一个名额」。
    // 可追加第 3 个参数指定参与进程数，用于 3+ 进程高并发争用同一把行锁。
    $mode = $argv[2] ?? 'set';
    $contestants = max(2, (int) ($argv[3] ?? 2));
    // quota 模式给每个进程都备一组素材，只有奖励名额是瓶颈，避免把失败原因混到素材不足。
    $setTarget = $mode === 'quota' ? max(2, $contestants) : 1;
    $quota = $mode === 'quota' ? 1 : 2;
    Artisan::call('db:seed', ['--class' => RbacSeeder::class, '--force' => true]);

    $admin = AdminUser::query()->firstOrCreate(
        ['account' => 'concur_admin'],
        ['display_name' => '并发验证管理员', 'password' => Hash::make('ConcurPass12345!'), 'status' => 'active'],
    );
    $roleId = Role::query()->where('code', 'super_admin')->value('id') ?? Role::query()->value('id');
    if ($roleId !== null) {
        $admin->roles()->syncWithoutDetaching([$roleId]);
    }

    [$code, $login] = api('POST', '/api/v1/admin/auth/login', ['account' => 'concur_admin', 'password' => 'ConcurPass12345!']);
    $token = $login['data']['access_token'] ?? null;
    if ($token === null) {
        fwrite(STDERR, "管理员登录失败 HTTP {$code}: ".json_encode($login, JSON_UNESCAPED_UNICODE).PHP_EOL);
        exit(1);
    }

    // 建池接口带 admin.recent_verification（需近期 MFA），本地直接落库。
    $poolPublic = (string) Str::ulid();
    DB::table('reward_budget_pools')->insert([
        'public_id' => $poolPublic, 'name' => '并发验证积分池', 'asset_type' => 'points',
        'total_amount' => 1000, 'locked_amount' => 0, 'issued_amount' => 0, 'status' => 'active', 'version' => 1,
        'created_by_admin_id' => $admin->id, 'idempotency_key_hash' => hash('sha256', 'concur-pool-'.microtime(true)),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    [$bc, $batch] = api('POST', '/api/v1/admin/task-material-batches', [
        'name' => '并发验证素材组', 'slot_definitions' => [['key' => 'photo', 'label' => '图片']], 'release_policy' => 'usage_based',
    ], $token);
    $batchId = $batch['data']['id'] ?? null;
    if ($batchId === null) {
        fwrite(STDERR, "建素材组失败 HTTP {$bc}: ".json_encode($batch, JSON_UNESCAPED_UNICODE).PHP_EOL);
        exit(1);
    }

    $uploadFiles = [];
    for ($i = 1; $i <= $setTarget; $i++) {
        $tmp = sys_get_temp_dir().'/concur-'.$i.'-'.getmypid().'.png';
        // 宽度随序号递增，保证各张图字节不同，不会撞上批内 sha256 去重。
        makePng($tmp, random_int(1, 999999), 120 + $i);
        $uploadFiles[] = new HttpUploadedFile($tmp, 'concur-'.$i.'.png', 'image/png', null, true);
    }
    [$sc, $sets] = api('POST', "/api/v1/admin/task-material-batches/{$batchId}/sets", [], $token, [
        'files' => ['photo' => $uploadFiles],
    ]);
    if (($sets['data']['set_count'] ?? 0) !== $setTarget) {
        fwrite(STDERR, "上传素材失败 HTTP {$sc}: ".json_encode($sets, JSON_UNESCAPED_UNICODE).PHP_EOL);
        exit(1);
    }

    $batchRow = DB::table('task_material_batches')->where('public_id', $batchId)->first();
    $now = now();
    $taskPublic = (string) Str::ulid();
    $taskId = DB::table('tasks')->insertGetId([
        'public_id' => $taskPublic, 'created_by_admin_id' => $admin->id, 'creation_channel' => 'admin_web',
        'status' => 'published', 'current_version_no' => 1, 'published_version_no' => 1, 'lock_version' => 1,
        'idempotency_key_hash' => hash('sha256', 'concur-task-'.microtime(true)), 'published_at' => $now,
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $content = [
        'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
        'participation_mode' => 'claim_and_submit', 'verification_mode' => 'manual',
        'title' => '并发验证任务', 'description' => '<p>两个进程同时抢最后一组素材。</p>', 'description_text' => '两个进程同时抢最后一组素材。',
        'tags' => ['并发'], 'rewards' => [['type' => 'points', 'points' => 10]],
        'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolPublic]],
        'reward_quota_total' => $quota, 'completion_window_hours' => 24, 'submission_limit' => 3,
        'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
        'claim_starts_at' => $now->copy()->subMinute()->toIso8601String(),
        'claim_ends_at' => $now->copy()->addDays(5)->toIso8601String(),
        'submit_ends_at' => $now->copy()->addDays(7)->toIso8601String(),
        'rules' => [], 'steps' => [['id' => 'account_proof', 'title' => '上传作品截图', 'required' => true, 'input_type' => 'image']],
        'account_batch' => ['platform' => 'xiaohongshu', 'limit' => 1, 'followers' => 0],
        'material_batch' => [
            'id' => $batchId, 'snapshot_hash' => $batchRow->snapshot_hash,
            'release_policy' => 'usage_based', 'slot_definitions' => json_decode((string) $batchRow->slot_definitions, true),
        ],
    ];
    $versionId = DB::table('task_versions')->insertGetId([
        'task_id' => $taskId, 'version_no' => 1, 'status' => 'published', 'change_type' => 'initial',
        'changed_fields' => json_encode(array_keys($content), JSON_UNESCAPED_UNICODE),
        'content' => json_encode($content, JSON_UNESCAPED_UNICODE), 'created_by_admin_id' => $admin->id,
        'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('task_reward_budgets')->insert([
        'public_id' => (string) Str::ulid(), 'task_id' => $taskId, 'task_version_id' => $versionId,
        'reward_budget_pool_id' => DB::table('reward_budget_pools')->where('public_id', $poolPublic)->value('id'),
        'reward_sequence' => 1, 'asset_type' => 'points', 'unit_amount' => 10, 'max_deliveries_total' => $quota,
        'locked_amount' => $quota * 10, 'reserved_amount' => 0, 'issued_amount' => 0, 'released_amount' => 0, 'recovered_amount' => 0,
        'status' => 'locked', 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('task_material_batches')->where('id', $batchRow->id)->update([
        'task_id' => $taskId, 'task_version_id' => $versionId, 'status' => 'locked', 'locked_at' => $now,
        'release_policy' => 'usage_based', 'updated_at' => $now,
    ]);
    DB::table('task_material_sets')->where('task_material_batch_id', $batchRow->id)->update(['dispatch_rank' => 1, 'updated_at' => $now]);

    $users = [];
    foreach (range(1, $contestants) as $index) {
        $user = User::query()->create([
            'nickname' => '并发用户'.$index, 'phone' => '139'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), 'status' => 'active', 'phone_verified_at' => now(),
        ]);
        DB::table('user_identity_verifications')->insert([
            'public_id' => (string) Str::ulid(), 'user_id' => $user->id, 'provider' => 'test',
            'status' => 'verified', 'real_name_masked' => '并*', 'identity_number_masked' => '***',
            'identity_number_hash' => hash('sha256', 'concur-'.$index.'-'.Str::ulid()),
        ]);
        $accountId = (string) Str::ulid();
        DB::table('task_platform_accounts')->insert([
            'public_id' => $accountId, 'user_id' => $user->id, 'platform' => 'xiaohongshu',
            'handle' => 'concur-'.strtolower(substr((string) Str::ulid(), -8)).'-'.$index, 'nickname' => '并发账号'.$index,
            'homepage' => 'https://example.org/concur'.$index, 'followers' => 500, 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $users[] = ['user_id' => $user->id, 'account' => $accountId];
    }

    file_put_contents($statePath, json_encode(['task' => $taskPublic, 'users' => $users], JSON_UNESCAPED_UNICODE));
    echo "PREPARE_OK mode={$mode} task={$taskPublic} sets={$setTarget} quota={$quota} users={$contestants}".PHP_EOL;
    exit(0);
}

if ($cmd === 'claim') {
    $index = (int) ($argv[2] ?? 1);
    $state = json_decode((string) file_get_contents($statePath), true);
    $target = $state['users'][$index - 1] ?? null;
    if ($target === null) {
        fwrite(STDERR, 'no prepared user'.PHP_EOL);
        exit(1);
    }
    $user = User::query()->whereKey($target['user_id'])->firstOrFail();
    $task = Task::query()->withoutGlobalScope('campus_context')->where('public_id', $state['task'])->firstOrFail();
    $startAt = (float) ($argv[3] ?? 0);
    if ($startAt > 0) {
        while (microtime(true) < $startAt) {
            usleep(2000);
        }
    }
    try {
        app(AccountBatchService::class)->claim($user, $task, [$target['account']], 'concur-claim-'.$index.'-'.Str::random(6), app(TaskClaimService::class));
        echo "CLAIM_OK user={$index}".PHP_EOL;
    } catch (Throwable $exception) {
        echo 'CLAIM_FAIL user='.$index.' '.get_class($exception).': '.$exception->getMessage().PHP_EOL;
    }
    exit(0);
}

echo 'usage: php concurrency_check.php prepare|claim <userIndex> [startAtTimestamp]'.PHP_EOL;
