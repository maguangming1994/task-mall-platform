<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserCenterStatsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_center_stats_count_second_hand_and_task_entries_per_user(): void
    {
        [$user, $token] = $this->loginAndConsent('13800138401');
        [$other, $otherToken] = $this->loginAndConsent('13800138402');

        $this->secondHandItem($user, 'SELLER-1');
        $this->secondHandItem($user, 'SELLER-2');
        $myItem = $this->secondHandItem($other, 'OTHER-ITEM');
        $this->secondHandOrder($user, $other, $myItem, 'USER-BUY-1');
        $this->secondHandOrder($other, $user, $myItem, 'USER-SELL-1');
        $this->secondHandOrder($user, $other, $myItem, 'USER-BUY-2');
        $this->secondHandItem($other, 'OTHER-EXTRA');

        $admin = AdminUser::query()->create(['account' => 'center-stats-admin', 'display_name' => '统计测试', 'password' => 'AdminPassword12345!']);
        $taskId = DB::table('tasks')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'created_by_admin_id' => $admin->id,
            'creation_channel' => 'admin_web',
            'status' => 'published',
            'current_version_no' => 1,
            'lock_version' => 1,
            'idempotency_key_hash' => hash('sha256', 'center-stats-task'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $versionId = DB::table('task_versions')->insertGetId([
            'task_id' => $taskId,
            'version_no' => 1,
            'status' => 'published',
            'change_type' => 'initial',
            'changed_fields' => '[]',
            'content' => '{}',
            'created_by_admin_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->taskClaim($user, $taskId, $versionId, 'claimed', 'CYCLE-1');
        $this->taskClaim($user, $taskId, $versionId, 'approved', 'CYCLE-2');
        $this->taskClaim($other, $taskId, $versionId, 'claimed', 'CYCLE-1');

        $this->withToken($token)->getJson('/api/v1/me/center-stats')
            ->assertOk()
            ->assertJsonPath('data.second_hand.published', 2)
            ->assertJsonPath('data.second_hand.sold', 1)
            ->assertJsonPath('data.second_hand.bought', 2)
            ->assertJsonPath('data.tasks.published', 0)
            ->assertJsonPath('data.tasks.accepted', 2)
            ->assertJsonPath('data.tasks.in_progress', 1);

        $this->withToken($otherToken)->getJson('/api/v1/me/center-stats')
            ->assertOk()
            ->assertJsonPath('data.second_hand.published', 2)
            ->assertJsonPath('data.second_hand.sold', 2)
            ->assertJsonPath('data.second_hand.bought', 1)
            ->assertJsonPath('data.tasks.accepted', 1)
            ->assertJsonPath('data.tasks.in_progress', 1);
    }

    private function secondHandItem(User $seller, string $suffix): int
    {
        return DB::table('second_hand_items')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'seller_user_id' => $seller->id,
            'title' => '统计测试闲置 '.$suffix,
            'price' => 1000,
            'condition' => 'like_new',
            'trade_type' => 'meetup',
            'status' => 'on_sale',
            'idempotency_key_hash' => hash('sha256', 'sh-item-'.$suffix),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function secondHandOrder(User $buyer, User $seller, int $itemId, string $suffix): void
    {
        DB::table('second_hand_orders')->insert([
            'public_id' => (string) Str::ulid(),
            'order_no' => 'SH-ORDER-'.$suffix,
            'buyer_user_id' => $buyer->id,
            'seller_user_id' => $seller->id,
            'item_id' => $itemId,
            'title_snapshot' => '统计测试闲置',
            'price' => 1000,
            'trade_type' => 'meetup',
            'status' => 'completed',
            'cash_payment_method' => 'wallet',
            'paid_amount' => 1000,
            'idempotency_key_hash' => hash('sha256', 'sh-order-'.$suffix),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function taskClaim(User $user, int $taskId, int $versionId, string $status, string $cycleKey): void
    {
        DB::table('task_claims')->insert([
            'public_id' => (string) Str::ulid(),
            'task_id' => $taskId,
            'task_version_id' => $versionId,
            'user_id' => $user->id,
            'enrollment_source' => 'hall',
            'cycle_key' => $cycleKey,
            'task_snapshot' => '{}',
            'status' => $status,
            'slot_status' => 'consumed',
            'completion_deadline_at' => now()->addDay(),
            'claim_idempotency_key_hash' => hash('sha256', 'claim-'.$user->id.'-'.$cycleKey),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array{User, string} */
    private function loginAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'center-stats-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'center-stats-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
