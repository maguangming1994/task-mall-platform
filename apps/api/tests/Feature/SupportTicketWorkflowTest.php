<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Support\Http\Controllers\AdminSupportTicketController;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\LegalDocumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportTicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LegalDocumentSeeder::class);
    }

    public function test_user_ticket_returns_server_driven_chinese_workflow_and_capabilities(): void
    {
        $token = $this->loginAndConsent('13800138132');
        $ticket = $this->withToken($token)->postJson('/api/v1/support-tickets', [
            'category' => 'task', 'subject' => '任务审核结果咨询', 'content' => '请帮我查看第二步材料为什么未通过。',
        ])->assertCreated()
            ->assertJsonPath('data.workflow.status_label', '待客服受理')
            ->assertJsonPath('data.workflow.can_reply', true)
            ->json('data');

        $this->withToken($token)->postJson('/api/v1/support-tickets/'.$ticket['id'].'/messages', ['content' => '补充了完整截图。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'waiting_service')
            ->assertJsonPath('data.workflow.status_label', '等待客服回复')
            ->assertJsonPath('data.workflow.can_close', true);

        $this->withToken($token)->postJson('/api/v1/support-tickets/'.$ticket['id'].'/close')
            ->assertOk()
            ->assertJsonPath('data.workflow.status_label', '工单已关闭')
            ->assertJsonPath('data.workflow.can_reply', false)
            ->assertJsonPath('data.workflow.can_close', false);
    }

    public function test_feedback_persists_text_and_up_to_three_scanned_screenshots(): void
    {
        $token = $this->loginAndConsent('13800138135');
        $user = User::query()->latest('id')->firstOrFail();
        $files = collect(range(1, 4))->map(fn ($i) => UploadedFile::query()->create([
            'owner_user_id' => $user->id, 'purpose' => 'support_feedback', 'original_name' => 'proof.png',
            'extension' => 'png', 'declared_mime' => 'image/png', 'declared_size' => 12, 'disk' => 'local',
            'quarantine_path' => 'feedback/'.$i.'.png', 'status' => 'clean', 'idempotency_key_hash' => hash('sha256', (string) $i),
            'ticket_expires_at' => now()->addHour(),
        ]));
        $payload = ['category' => 'other', 'related_type' => 'feedback', 'subject' => '意见反馈', 'content' => '校历事件显示不完整'];
        $url = '/api/v1/support-tickets';
        $this->withToken($token)->postJson($url, $payload + ['attachment_file_ids' => $files->pluck('public_id')->all()])->assertStatus(422);
        $files->last()->update(['status' => 'scanning']);
        $this->withToken($token)->postJson($url, $payload + ['attachment_file_ids' => [$files->last()->public_id]])->assertStatus(422);
        $ids = $files->take(3)->pluck('public_id')->all();
        $this->withToken($token)->postJson($url, $payload + ['attachment_file_ids' => $ids])->assertCreated()
            ->assertJsonPath('data.messages.0.attachment_file_ids', $ids);
        $ticket = SupportTicket::query()->firstOrFail();
        $admin = app(AdminSupportTicketController::class);
        $message = $admin->show($ticket)->getData(true)['data']['messages'][0];
        $this->assertSame($payload['content'], $message['content']);
        $this->assertSame($ids, $message['attachment_file_ids']);
    }

    private function loginAndConsent(string $phone): string
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'support-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'support-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }

        return $token;
    }
}
