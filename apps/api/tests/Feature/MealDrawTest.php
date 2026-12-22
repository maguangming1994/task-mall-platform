<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Growth\Services\MealDrawService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MealDrawTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    public function test_meal_flow(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::firstOrFail();
        [$owner,$staff] = $this->loginAndConsent('13800138201');
        [$buyer,$user] = $this->loginAndConsent('13800138202');
        [, $other] = $this->loginAndConsent('13800138203');
        [, $admin] = $this->admin('super_admin', 'meal-operations');
        $store = Store::create(['owner_user_id' => $owner->id, 'campus_id' => $this->campus->id, 'name' => '青禾', 'contact_phone' => '13800138201', 'status' => 'active']);
        StoreMember::create(['store_id' => $store->id, 'user_id' => $owner->id, 'role' => 'staff']);
        $a = '/api/v1/admin/meal-draws';
        $u = '/api/v1/meal-draws';
        $values = ['title' => '午餐', 'requirements' => '提交图片', 'quota' => 1, 'store' => $store->public_id, 'draw_at' => now()->addMinutes(10)->toDateTimeString(), 'expires_at' => now()->addDay()->toDateTimeString()];
        $this->withToken($admin)->postJson($a, $values + ['mode' => 'instant', 'chance' => 100])->assertOk();
        $id = DB::table('meal_draws')->value('id');
        $this->withToken($user)->postJson("$u/$id/join")->assertOk();
        $this->postJson("$u/$id/join")->assertStatus(422);
        $code = $this->getJson($u)->assertOk()->assertJsonPath('data.items.0.state', 'won')->json('data.items.0.code');
        $this->withToken($other)->postJson("$u/$id/join")->assertStatus(422);
        $ticket = ['store' => $store->public_id, 'code' => $code];
        $this->postJson("$u/redeem", $ticket)->assertNotFound();
        $second = Store::create(['owner_user_id' => $owner->id, 'campus_id' => $this->campus->id, 'name' => '二店', 'contact_phone' => '13800138204', 'status' => 'active']);
        StoreMember::create(['store_id' => $second->id, 'user_id' => $owner->id, 'role' => 'cashier']);
        $this->withToken($staff)->postJson("$u/redeem", ['store' => $second->public_id, 'code' => $code])->assertStatus(422);
        Storage::fake('local');
        Storage::fake('s3');
        config(['uploads.disk' => 's3', 'uploads.mode' => 'local_proxy', 'uploads.scanner' => 'local_safe']);
        [$proof, $original] = $this->uploadMealProof($user, 0x3399AA);
        $body = ['proof' => $proof, 'note' => '用餐记录'];
        $this->withToken($user)->postJson("$u/$id/submit", $body)->assertStatus(422);
        $this->withToken($staff)->postJson("$u/redeem", $ticket)->assertOk();
        $this->postJson("$u/redeem", $ticket)->assertStatus(422);
        $this->withToken($user)->postJson("$u/$id/submit", $body)->assertOk();
        $entry = $this->withToken($admin)->getJson($a)->assertOk()->json('data.pending.0.id');
        $this->getJson("$a/$entry/proof?proof=".$proof)->assertOk()->assertStreamedContent($original);
        $oldDue = DB::table('meal_entries')->value('due_at');
        $this->travel(5)->minutes();
        $this->postJson("$a/$entry/review", ['state' => 'returned', 'proof' => $proof, 'feedback' => '请补图'])->assertOk();
        $this->withToken($user)->getJson($u)->assertJsonPath('data.items.0.feedback', '请补图')
            ->assertJsonPath('data.items.0.state', 'returned')
            ->assertJsonPath('data.items.0.due_at', now()->addDay()->toDateTimeString());
        $this->assertGreaterThan($oldDue, DB::table('meal_entries')->value('due_at'));
        $this->postJson("$u/$id/submit", $body)->assertStatus(422);
        [$body['proof'], $replacement] = $this->uploadMealProof($user, 0x992211);
        $this->withToken($user)->postJson("$u/$id/submit", $body)->assertOk();
        $this->withToken($admin)->getJson("$a/$entry/proof?proof=".$body['proof'])->assertOk()->assertStreamedContent($replacement);
        $this->getJson("$a/$entry/proof?proof=".$proof)->assertNotFound();
        $this->withToken($admin)->postJson("$a/$entry/review", ['state' => 'approved', 'proof' => $proof])->assertStatus(409);
        $this->postJson("$a/$entry/review", ['state' => 'approved', 'proof' => $body['proof']])->assertOk();
        $this->withToken($user)->getJson($u)->assertJsonPath('data.items.0.state', 'approved')->assertJsonMissingPath('data.items.0.code');
        $this->withToken($admin)->postJson($a, $values + ['mode' => 'scheduled'])->assertOk();
        foreach (['meal_returned', 'meal_approved'] as $scene) {
            $this->assertSame(1, DB::table('notifications')->where('user_id', $buyer->id)->where('scene_code', $scene)->count());
        }
        $this->assertDatabaseHas('meal_entries', ['id' => $entry, 'round' => 2, 'state' => 'approved', 'due_at' => null]);
        $this->withToken($staff)->getJson($u)->assertJsonPath('data.stats.0.completed', 1);
        $id = DB::table('meal_draws')->max('id');
        foreach ([$user, $other] as $token) {
            $this->withToken($token)->postJson("$u/$id/join")->assertOk();
        }
        $service = app(MealDrawService::class);
        $service->drawDue();
        $this->assertSame(2, DB::table('meal_entries')->where('state', 'joined')->count());
        $this->travel(11)->minutes();
        $service->drawDue();
        $service->drawDue();
        $this->assertSame(1, DB::table('meal_entries')->where('state', 'won')->count());
        $this->assertSame(1, DB::table('meal_entries')->where('state', 'lost')->count());
        $winner = DB::table('meal_entries')->where('state', 'won')->first();
        DB::table('meal_draws')->where('id', $id)->update(['expires_at' => now()]);
        $this->withToken($staff)->postJson("$u/redeem", ['store' => $store->public_id, 'code' => $winner->code])->assertStatus(422);
        $this->withToken($winner->user_id === $buyer->id ? $user : $other)->getJson($u)
            ->assertJsonPath('data.items.0.state', 'expired')->assertJsonMissingPath('data.items.0.code');
    }

    public function test_operations_waitlist_and_enforcement(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::firstOrFail();
        [$owner,$staff] = $this->loginAndConsent('13800138301');
        [$buyer,$first] = $this->loginAndConsent('13800138302');
        [, $other] = $this->loginAndConsent('13800138303');
        [, $admin] = $this->admin('super_admin', 'meal-operator');
        $store = Store::create(['owner_user_id' => $owner->id, 'campus_id' => $this->campus->id, 'name' => '青禾', 'contact_phone' => '13800138301', 'status' => 'active']);
        StoreMember::create(['store_id' => $store->id, 'user_id' => $owner->id, 'role' => 'staff']);
        $a = '/api/v1/admin/meal-draws';
        $u = '/api/v1/meal-draws';
        $v = ['mode' => 'scheduled', 'reserve_hours' => 1, 'hours' => 1, 'title' => '套餐', 'requirements' => '图文', 'quota' => 1, 'store' => $store->public_id, 'draw_at' => now()->addMinutes(5)->toDateTimeString(), 'expires_at' => now()->addDay()->toDateTimeString()];
        $this->withToken($admin)->postJson($a, $v)->assertOk();
        $id = DB::table('meal_draws')->value('id');
        $this->putJson("$a/$id", $v + ['revision' => 1, 'price_cents' => 9900, 'rules' => '预约'])->assertOk();
        $this->postJson("$a/$id/status", ['revision' => 2, 'status' => 'paused'])->assertOk();
        $this->withToken($first)->postJson("$u/$id/join")->assertStatus(422);
        $this->withToken($admin)->postJson("$a/$id/status", ['revision' => 3, 'status' => 'active'])->assertOk();
        foreach ([$first, $other] as $token) {
            $this->withToken($token)->postJson("$u/$id/join")->assertOk();
        }
        $this->withToken($admin)->putJson("$a/$id", $v + ['revision' => 4])->assertStatus(409);
        $service = app(MealDrawService::class);
        $this->travel(6)->minutes();
        $service->drawDue();
        $service->drawDue();
        $this->assertDatabaseCount('meal_events', 2);
        foreach (['meal_won', 'meal_expiry'] as $scene) {
            $this->assertSame(1, DB::table('notifications')->where('scene_code', $scene)->count());
        }
        $this->assertDatabaseHas('meal_entries', ['state' => 'waiting']);
        $this->travel(61)->minutes();
        $service->drawDue();
        $this->assertDatabaseHas('meal_entries', ['state' => 'expired']);
        $winner = DB::table('meal_entries')->where('state', 'won')->sole();
        $who = $winner->user_id === $buyer->id ? $first : $other;
        $this->withToken($staff)->postJson("$u/redeem", ['store' => $store->public_id, 'code' => $winner->code])->assertOk();
        $this->getJson($u)->assertJsonPath('data.stats.0.used', 1);
        $service->drawDue();
        $service->drawDue();
        $this->assertSame(1, DB::table('meal_events')->where('kind', 'due')->count());
        $this->travel(61)->minutes();
        $service->drawDue();
        $service->drawDue();
        $this->assertSame(1, DB::table('notifications')->where('scene_code', 'meal_overdue')->where('user_id', $winner->user_id)->count());
        $who = app(AccessTokenService::class)->issue(User::findOrFail($winner->user_id), UserSession::where('user_id', $winner->user_id)->firstOrFail())['token'];
        [, $admin] = $this->admin('super_admin', 'meal-next-operator');
        $v['draw_at'] = now()->addHour()->toDateTimeString();
        $this->withToken($admin)->postJson($a, $v)->assertOk();
        $next = DB::table('meal_draws')->max('id');
        $this->withToken($who)->postJson("$u/$next/join")->assertStatus(422);
        $this->postJson("$u/$id/appeal", ['appeal' => '申请延期'])->assertOk();
        $resolve = "$a/$winner->id/resolve";
        $this->withToken($admin)->postJson($resolve, ['action' => 'waive', 'reason' => '同意'])->assertOk();
        $this->postJson($resolve, ['action' => 'block', 'reason' => '人工限制'])->assertOk();
        $this->withToken($who)->postJson("$u/$next/join")->assertForbidden();
        $this->withToken($admin)->postJson($resolve, ['action' => 'unblock', 'reason' => '已核对'])->assertOk();
        $this->getJson("$a/$id/records")->assertOk()->assertJsonCount(2, 'data.items')->assertJsonMissingPath('data.items.0.code');
        $this->assertDatabaseHas('meal_entries', ['id' => $winner->id, 'decision' => '同意']);
        $this->withToken($who)->postJson("$u/$next/join")->assertOk();
        $this->postJson("$u/$next/join")->assertStatus(422);
        $this->withToken($admin)->postJson($a, $v + ['win_limit' => 1])->assertOk();
        $limited = DB::table('meal_draws')->max('id');
        $this->withToken($who)->postJson("$u/$limited/join")->assertStatus(422);
        $this->assertDatabaseMissing('meal_entries', ['draw_id' => $limited, 'user_id' => $winner->user_id]);
    }

    public function test_activity_lifecycle_records_and_store_scope(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::firstOrFail();
        [$owner,$staff] = $this->loginAndConsent('13800138601');
        [$second,$cashier] = $this->loginAndConsent('13800138602');
        [, $guest] = $this->loginAndConsent('13800138603');
        [, $admin] = $this->admin('super_admin', 'meal-audit');
        $a = '/api/v1/admin/meal-draws';
        $u = '/api/v1/meal-draws';
        $ids = [];
        foreach ([$owner, $second] as $i => $person) {
            $store = Store::create(['owner_user_id' => $person->id, 'campus_id' => $this->campus->id, 'name' => '店'.$i, 'contact_phone' => '1380013860'.($i + 1), 'status' => 'active']);
            StoreMember::create(['store_id' => $store->id, 'user_id' => $person->id, 'role' => $i ? 'cashier' : 'manager']);
            $v = ['mode' => 'instant', 'chance' => 100, 'title' => '午餐'.$i, 'price_cents' => 2890, 'cover' => 'https://example.invalid/meal.jpg', 'rules' => '提前预约', 'requirements' => '用餐照片', 'quota' => 1, 'store' => $store->public_id, 'draw_at' => now()->addHour()->toDateTimeString(), 'expires_at' => now()->addDay()->toDateTimeString()];
            $this->withToken($admin)->postJson($a, $v)->assertOk();
            $ids[] = DB::table('meal_draws')->max('id');
        }
        [$id,$copy] = $ids;
        $this->postJson("$a/$id/status", ['status' => 'hidden', 'revision' => 1])->assertOk();
        $this->postJson("$a/$id/status", ['status' => 'active', 'revision' => 1])->assertStatus(409);
        $this->withToken($guest)->getJson($u)->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.price_cents', 2890)->assertJsonPath('data.items.0.rules', '提前预约')->assertJsonCount(0, 'data.stats');
        $this->postJson("$u/$id/join")->assertStatus(422);
        $this->withToken($admin)->postJson("$a/$id/status", ['status' => 'active', 'revision' => 2])->assertOk();
        $this->withToken($guest)->postJson("$u/$id/join")->assertOk();
        $this->withToken($admin)->postJson("$a/$id/status", ['status' => 'ended', 'revision' => 3])->assertOk();
        $this->postJson("$a/$id/status", ['status' => 'active', 'revision' => 4])->assertStatus(409);
        $this->withToken($guest)->getJson($u)->assertJsonFragment(['state' => 'won']);
        $this->withToken($staff)->getJson($u)->assertJsonCount(1, 'data.stats')->assertJsonPath('data.stats.0.id', $id)->assertJsonPath('data.stats.0.won', 1);
        $this->withToken($cashier)->getJson($u)->assertJsonCount(1, 'data.stats')->assertJsonPath('data.stats.0.id', $copy)->assertJsonPath('data.stats.0.won', 0);
        $this->withToken($admin)->getJson("$a/$id/records")->assertJsonPath('data.items.0.events.0.kind', 'won')->assertJsonMissingPath('data.items.0.code');
    }

    public function test_extend_migration_round_trip(): void
    {
        $migration = require database_path('migrations/2026_12_21_210000_extend_meal_draws.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('meal_events'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('meal_entries', 'due_at'));
    }

    private function uploadMealProof(string $token, int $color): array
    {
        $image = imagecreatetruecolor(24, 24);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        $ticket = $this->withToken($token)->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson('/api/v1/files/upload-tickets', [
                'filename' => 'meal.png', 'content_type' => 'image/png',
                'size' => strlen($bytes), 'purpose' => 'task_submission',
            ])->assertCreated()->json('data');
        $id = $ticket['file_id'];
        $this->call('PUT', "/api/v1/files/$id/content", [], [], [], [
            'CONTENT_TYPE' => 'image/png',
            'HTTP_X_UPLOAD_TOKEN' => $ticket['headers']['X-Upload-Token'],
        ], $bytes)->assertOk();
        $this->withToken($token)->postJson("/api/v1/files/$id/complete")
            ->assertOk()->assertJsonPath('data.status', 'clean');

        return [$id, $bytes];
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '门店用户'.$phone,
            'phone' => $phone,
            'phone_hash' => app(PhoneVerificationService::class)->phoneHash($phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'grade_year' => 2025,
            'major' => '设计',
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'store-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'store-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=task')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'store-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [$user, $token];
    }

    private function admin(string $roleCode, string $account): array
    {
        $password = Str::random(24);
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => $password, 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => $password])
            ->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
