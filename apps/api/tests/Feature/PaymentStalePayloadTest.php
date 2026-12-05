<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentStalePayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_payments_with_payload_are_closed_when_configuration_changes(): void
    {
        $user = User::factory()->create();
        $stale = $this->makePayment($user, [
            'status' => 'pending',
            'client_payload' => ['kind' => 'mini_program', 'generated_at' => now()->toIso8601String()],
        ]);
        $succeeded = $this->makePayment($user, ['status' => 'succeeded']);
        $withoutPayload = $this->makePayment($user, ['status' => 'pending', 'client_payload' => null]);

        $closed = app(PaymentService::class)->closePendingForChannel('wechat');

        $this->assertSame(1, $closed);
        $this->assertSame('closed', $stale->fresh()->status);
        $this->assertSame('succeeded', $succeeded->fresh()->status);
        $this->assertSame('pending', $withoutPayload->fresh()->status);
    }

    public function test_other_channels_are_not_touched(): void
    {
        $user = User::factory()->create();
        $saobei = $this->makePayment($user, [
            'channel' => 'saobei',
            'status' => 'pending',
            'client_payload' => ['kind' => 'saobei_mini'],
        ]);

        app(PaymentService::class)->closePendingForChannel('wechat');

        $this->assertSame('pending', $saobei->fresh()->status);
    }

    private function makePayment(User $user, array $attributes = []): Payment
    {
        return Payment::query()->create(array_merge([
            'payment_no' => 'P'.now()->format('YmdHis').strtoupper(Str::random(10)),
            'user_id' => $user->id,
            'channel' => 'wechat',
            'scene' => 'wechat-mini',
            'cash_amount' => 1,
            'idempotency_key_hash' => hash('sha256', Str::random(16)),
            'expires_at' => now()->addHour(),
            'status' => 'pending',
        ], $attributes));
    }
}
