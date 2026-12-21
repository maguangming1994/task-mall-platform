<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampusDecorationScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_campus_agent_only_decorates_assigned_campus(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);

        $platform = $this->createAdmin('decoration-platform', 'super_admin');
        $agent = $this->createAdmin('decoration-agent', 'campus_agent');
        $own = $this->campus('deco-own', 'OWN', '本校');
        $other = $this->campus('deco-other', 'OTHER', '外校');
        $agent->campuses()->attach($own->id, ['is_primary' => true]);

        $platformToken = $this->login($platform);
        $ownScheme = $this->withToken($platformToken)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '本校首页方案',
            'page_key' => 'home',
            'campus_id' => $own->id,
        ])->assertCreated()->json('data.scheme.id');
        $otherScheme = $this->withToken($platformToken)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '外校首页方案',
            'page_key' => 'home',
            'campus_id' => $other->id,
        ])->assertCreated()->json('data.scheme.id');
        $this->withToken($platformToken)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '全站社区方案',
            'page_key' => 'community',
        ])->assertCreated();

        $token = $this->login($agent);

        $agentNavigation = $this->withToken($token)->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertNotNull(collect($agentNavigation)->firstWhere('code', 'campus_decoration'));
        $platformNavigation = $this->withToken($platformToken)->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertNull(collect($platformNavigation)->firstWhere('code', 'campus_decoration'));

        $overview = $this->withToken($token)->getJson('/api/v1/admin/decoration/schemes')
            ->assertOk()
            ->json('data');
        $this->assertSame($own->id, $overview['selected_campus_id']);
        $this->assertSame([$ownScheme], array_column($overview['schemes'], 'id'));
        $this->assertArrayNotHasKey('all', $overview['pages']);
        $this->assertArrayHasKey((string) $own->id, $overview['pages']);

        $campuses = $this->withToken($token)->getJson('/api/v1/admin/decoration/campuses')
            ->assertOk()
            ->json('data.items');
        $this->assertSame([$own->id], array_column($campuses, 'id'));

        $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '越权外校方案',
            'page_key' => 'home',
            'campus_id' => $other->id,
        ])->assertStatus(403);

        $created = $this->withToken($token)->postJson('/api/v1/admin/decoration/schemes', [
            'name' => '本校新方案',
            'page_key' => 'home',
        ])->assertCreated()->json('data.scheme');
        $this->assertSame($own->id, $created['campus_id']);

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$otherScheme}", [
            'name' => '越权改名',
            'page' => ['sections' => []],
        ])->assertStatus(403);
        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$otherScheme}/channel", [
            'channel' => 'h5',
            'enabled' => true,
        ])->assertStatus(403);
        $this->withToken($token)->deleteJson("/api/v1/admin/decoration/schemes/{$otherScheme}")
            ->assertStatus(403);

        $this->withToken($token)->putJson("/api/v1/admin/decoration/schemes/{$ownScheme}", [
            'name' => '本校首页方案',
            'page' => ['sections' => []],
        ])->assertOk()->assertJsonCount(2, 'data.overview.schemes')
            ->assertJsonMissingPath('data.overview.pages.all')
            ->assertJsonMissingPath('data.overview.pages.'.$other->id);
        $channel = "/api/v1/admin/decoration/schemes/{$ownScheme}/channel";
        foreach ([true, false] as $enabled) {
            $this->withToken($token)->putJson($channel, ['channel' => 'miniapp', 'enabled' => $enabled])
                ->assertOk()->assertJsonCount(2, 'data.schemes')
                ->assertJsonMissingPath('data.pages.all')
                ->assertJsonMissingPath('data.pages.'.$other->id)
                ->assertJsonPath('data.pages.'.$own->id.'.home.miniapp', $enabled ? $ownScheme : null);
        }

        $templates = $this->withToken($token)->getJson('/api/v1/admin/decoration/templates')
            ->assertOk()
            ->json('data.items');
        $this->assertNotEmpty($templates);
        $this->withToken($token)->putJson('/api/v1/admin/decoration/templates/'.$templates[0]['id'], [
            'name' => '越权模板改名',
            'page' => $templates[0]['page'],
        ])->assertStatus(403);
    }

    private function createAdmin(string $account, string $role): AdminUser
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $admin;
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
    }

    private function campus(string $publicId, string $code, string $name): Campus
    {
        return Campus::query()->create([
            'public_id' => $publicId,
            'code' => $code,
            'name' => $name,
            'catalog_type' => 'manual',
            'catalog_status' => 'listed',
            'status' => 'active',
        ]);
    }
}
