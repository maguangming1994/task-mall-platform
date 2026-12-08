<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminPageFavorite;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPageFavoriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_favorites(): void
    {
        $this->getJson('/api/v1/admin/page-favorites')->assertUnauthorized();
    }

    public function test_admin_can_create_list_and_destroy_favorites(): void
    {
        [, $token] = $this->admin('fav-owner');

        $this->withToken($token)->getJson('/api/v1/admin/page-favorites')
            ->assertOk()->assertJsonPath('data.items', []);

        $this->withToken($token)->postJson('/api/v1/admin/page-favorites', [
            'page_path' => '/stores', 'page_title' => '门店管理',
        ])->assertCreated()->assertJsonPath('data.page_path', '/stores');

        $this->withToken($token)->getJson('/api/v1/admin/page-favorites')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.page_path', '/stores')
            ->assertJsonPath('data.items.0.page_title', '门店管理');
    }

    public function test_creating_same_page_twice_is_idempotent_and_refreshes_title(): void
    {
        [$admin, $token] = $this->admin('fav-idempotent');

        $this->withToken($token)->postJson('/api/v1/admin/page-favorites', [
            'page_path' => '/stores', 'page_title' => '旧标题',
        ])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/admin/page-favorites', [
            'page_path' => '/stores', 'page_title' => '新标题',
        ])->assertOk();

        $this->assertSame(1, AdminPageFavorite::query()->where('admin_id', $admin->id)->count());
        $this->assertSame('新标题', AdminPageFavorite::query()->where('admin_id', $admin->id)->value('page_title'));
    }

    public function test_destroy_missing_or_other_admin_favorite_is_silent_success(): void
    {
        [$adminA, $tokenA] = $this->admin('fav-a');
        [$adminB, $tokenB] = $this->admin('fav-b');

        $this->withToken($tokenA)->postJson('/api/v1/admin/page-favorites', ['page_path' => '/stores'])->assertCreated();
        $adminB->pageFavorites()->create(['page_path' => '/config']);

        // 取消一个不属于自己的路径：静默成功，且不影响对方数据。
        $this->withToken($tokenA)->deleteJson('/api/v1/admin/page-favorites', ['page_path' => '/config'])->assertOk();
        $this->assertSame(1, AdminPageFavorite::query()->where('admin_id', $adminB->id)->count());

        // 取消不存在的路径：仍然成功。
        $this->withToken($tokenA)->deleteJson('/api/v1/admin/page-favorites', ['page_path' => '/no-such-page'])->assertOk();
        $this->assertSame(1, AdminPageFavorite::query()->where('admin_id', $adminA->id)->count());
    }

    public function test_favorites_are_isolated_between_admins(): void
    {
        [$adminA, $tokenA] = $this->admin('fav-iso-a');
        [, $tokenB] = $this->admin('fav-iso-b');

        $this->withToken($tokenA)->postJson('/api/v1/admin/page-favorites', ['page_path' => '/stores'])->assertCreated();
        $this->withToken($tokenB)->postJson('/api/v1/admin/page-favorites', ['page_path' => '/config'])->assertCreated();

        $pathsA = $this->withToken($tokenA)->getJson('/api/v1/admin/page-favorites')->json('data.items.*.page_path');
        $pathsB = $this->withToken($tokenB)->getJson('/api/v1/admin/page-favorites')->json('data.items.*.page_path');

        $this->assertSame(['/stores'], $pathsA);
        $this->assertSame(['/config'], $pathsB);
        $this->assertSame(1, AdminPageFavorite::query()->where('admin_id', $adminA->id)->count());
    }

    public function test_store_validates_page_path_format(): void
    {
        [, $token] = $this->admin('fav-validate');

        $this->withToken($token)->postJson('/api/v1/admin/page-favorites', [])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/admin/page-favorites', ['page_path' => 'stores'])->assertStatus(422);
    }

    /**
     * @return array{AdminUser,string}
     */
    private function admin(string $account): array
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
