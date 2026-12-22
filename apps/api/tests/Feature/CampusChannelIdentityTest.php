<?php

namespace Tests\Feature;

use App\Modules\Campus\Models\Campus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CampusChannelIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const A = 'wx1111111111111111';

    private const B = 'wx2222222222222222';

    private array $schools = [];

    private array $secrets = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->schools[self::A] = Campus::create(['name' => 'Campus A', 'code' => 'cca', 'status' => 'active']);
        $this->schools[self::B] = Campus::create(['name' => 'Campus B', 'code' => 'ccb', 'status' => 'active']);
        foreach ([self::A, self::B] as $i => $app) {
            $this->secrets[$app] = Str::random(32);
            DB::table('campus_channels')->insert(['public_id' => (string) Str::ulid(), 'appid' => $app, 'campus_id' => $this->schools[$app]->id, 'name' => 'Channel '.$i, 'enabled' => true, 'secret_ciphertext' => Crypt::encryptString($this->secrets[$app])]);
        } DB::table('campus_channel_settings')->update(['enabled' => true]);
        Http::fake(['api.weixin.qq.com/*' => Http::response(['openid' => 'openid-a', 'session_key' => 'key', 'unionid' => 'union-a'])]);
    }

    private function login(string $app): array
    {
        return $this->withHeaders(['X-App-Id' => $app])->postJson('/api/v1/campus-channel/login', ['appid' => $app, 'code' => 'code'])->assertOk()->json('data');
    }

    public function test_channel_token_is_bound_to_its_campus_for_legacy_search_and_rejects_queue(): void
    {
        $p = $this->login(self::A);
        $h = ['Authorization' => 'Bearer '.$p['access_token'], 'X-App-Id' => self::A];
        $this->getJson('/api/v1/tasks?keyword=private', $h)->assertOk();
        $id = (string) Str::ulid();
        $this->getJson('/api/v1/share/qrcode?type=task&id='.$id, $h)->assertNotFound();
        $this->getJson('/api/v1/files/'.$id, $h)->assertNotFound();
        $this->getJson('/api/v1/files/'.$id.'/content', $h)->assertNotFound();
        $this->getJson('/api/v1/admin/tasks/'.$id.'/orders/export', $h)->assertNotFound();
        $this->postJson('/api/v1/jobs/lease', [], $h)->assertNotFound();
        $p2 = $this->login(self::B);
        $h2 = ['Authorization' => 'Bearer '.$p2['access_token'], 'X-App-Id' => self::B];
        $this->getJson('/api/v1/tasks?keyword=private', $h2)->assertOk();
    }
}
