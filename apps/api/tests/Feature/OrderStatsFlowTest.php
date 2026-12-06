<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderStatsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_order_stats_are_user_scoped_and_reflect_pending_refunds(): void
    {
        [$user, $token] = $this->loginAndConsent('13800138301');
        [$other, $otherToken] = $this->loginAndConsent('13800138302');

        $this->order($user, 'pending_payment', 'U-1');
        $this->order($user, 'pending_payment', 'U-2');
        $this->order($user, 'pending_fulfillment', 'U-3');
        $this->order($user, 'completed', 'U-4');
        $this->order($user, 'completed', 'U-5');
        $this->order($user, 'cancelled', 'U-6');
        $paidOrder = $this->order($user, 'pending_fulfillment', 'U-7');
        $this->order($other, 'pending_payment', 'O-1');

        $this->refund($user, $paidOrder, 'submitted', 'U-REFUND-1');
        $this->refund($user, $paidOrder, 'succeeded', 'U-REFUND-2');
        $this->refund($user, $paidOrder, 'cancelled', 'U-REFUND-3');
        $this->refund($other, $paidOrder, 'submitted', 'O-REFUND-1');

        $this->withToken($token)->getJson('/api/v1/orders/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_payment', 2)
            ->assertJsonPath('data.pending_fulfillment', 2)
            ->assertJsonPath('data.completed', 2)
            ->assertJsonPath('data.refund', 1);

        $this->withToken($otherToken)->getJson('/api/v1/orders/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_payment', 1)
            ->assertJsonPath('data.pending_fulfillment', 0)
            ->assertJsonPath('data.completed', 0)
            ->assertJsonPath('data.refund', 1);
    }

    private function order(User $user, string $status, string $suffix): int
    {
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $suffix.'-token'),
            'request_hash' => hash('sha256', $suffix.'-request'),
            'request_snapshot' => '{}',
            'pricing_snapshot' => '{}',
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'batch_no' => 'B-'.$suffix,
            'user_id' => $user->id,
            'client_platform' => 'h5',
            'capability_version' => 1,
            'status' => 'active',
            'idempotency_key_hash' => hash('sha256', $suffix.'-batch'),
            'checkout_preview_id' => $previewId,
            'items_cash_amount' => 0,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 0,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('orders')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'order_no' => 'STATS-'.$suffix,
            'order_batch_id' => $batchId,
            'user_id' => $user->id,
            'fulfillment_type' => 'no_logistics',
            'status' => $status,
            'cash_payment_method' => 'none',
            'items_cash_amount' => 0,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 0,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function refund(User $user, int $orderId, string $status, string $suffix): void
    {
        DB::table('refunds')->insert([
            'public_id' => (string) Str::ulid(),
            'refund_no' => 'REFUND-'.$suffix,
            'order_id' => $orderId,
            'user_id' => $user->id,
            'service_type' => 'refund_only',
            'reason_code' => 'other',
            'status' => $status,
            'refund_cash_amount' => 0,
            'refund_wallet_amount' => 0,
            'refund_external_amount' => 0,
            'refund_points' => 0,
            'coupon_returned' => false,
            'idempotency_key_hash' => hash('sha256', 'refund-'.$suffix),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array{User, string} */
    private function loginAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'order-stats-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'order-stats-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
