<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupplierWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private string $base = '/api/v1/supplier/';

    private string $platform = '/api/v1/admin/suppliers';

    private function admin(string $role = 'super_admin'): string
    {
        $password = Str::random(24);
        $account = 'supplier-'.$role;
        $admin = AdminUser::create(['account' => $account, 'display_name' => '运营', 'password' => $password, 'status' => 'active']);
        $admin->roles()->attach(Role::where('code', $role)->firstOrFail()->id);

        return $this->postJson('/api/v1/admin/auth/login', compact('account', 'password'))->assertOk()->json('data.access_token');
    }

    private function profile(string $login): array
    {
        return ['login' => $login, 'password' => Str::random(24), 'name' => '企业'.$login, 'kind' => 'company', 'identity' => 'COMPANY-'.$login, 'contact' => '测试联系人', 'services' => ['goods']];
    }

    private function signIn(array $user, ?string $code = null): string
    {
        return $this->postJson($this->base.'login', [...$user, 'code' => $code])->assertOk()->json('data.token');
    }

    public function test_tenant_boundaries_and_revocation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->admin();
        $staff = $this->admin('warehouse');
        $this->withToken($staff)->getJson($this->platform)->assertForbidden();
        $a = $this->profile('alpha');
        $b = $this->profile('bravo');
        $code = $this->postJson($this->base.'register', $a)->assertCreated()->json('data.code');
        $other = $this->postJson($this->base.'register', $b)->assertCreated()->json('data.code');
        $one = $this->signIn($a);
        $two = $this->signIn($b);
        $this->withToken($one)->postJson($this->base.'offers', [])->assertForbidden();
        $this->withToken($one)->getJson($this->platform)->assertUnauthorized();
        $this->withToken($admin)->getJson($this->base.'workspace')->assertUnauthorized();
        $this->withToken($admin)->getJson($this->platform)->assertOk()->assertJsonCount(2, 'data.organizations')->assertJsonMissingPath('data.organizations.0.identity_encrypted');
        $review = ['action' => 'approve', 'reason' => '资质核对通过'];
        foreach ([$code, $other] as $id) {
            $this->withToken($admin)->postJson($this->platform.'/'.$id.'/review', $review)->assertOk();
            $this->postJson($this->platform.'/'.$id.'/review', $review)->assertStatus(409);
        }
        $offer = ['name' => '校徽', 'sku' => 'c01', 'cost_cents' => 1200, 'stock' => 8];
        $this->withToken($one)->postJson($this->base.'offers', $offer)->assertCreated();
        $this->postJson($this->base.'offers', $offer)->assertUnprocessable();
        $oid = $this->getJson($this->base.'workspace')->assertOk()->json('data.offers.0.id');
        $this->withToken($two)->getJson($this->base.'workspace')->assertJsonCount(0, 'data.offers');
        $this->withToken($admin)->postJson($this->platform.'/'.$other.'/review', [...$review, 'offer_id' => $oid])->assertStatus(409);
        $this->postJson($this->platform.'/'.$code.'/review', [...$review, 'offer_id' => $oid])->assertOk();
        $worker = $this->profile('worker');
        $invite = $this->withToken($one)->postJson($this->base.'invite', ['role' => 'warehouse'])->assertCreated()->json('data.invite');
        $this->postJson($this->base.'register', [...$worker, 'invite' => $invite])->assertCreated();
        $this->postJson($this->base.'register', [...$worker, 'invite' => $invite])->assertUnprocessable();
        $wt = $this->signIn($worker);
        $this->withToken($wt)->getJson($this->base.'workspace')->assertJsonPath('data.offers.0.stock', 8)->assertJsonMissingPath('data.offers.0.cost_cents')->assertJsonMissingPath('data.members');
        $this->postJson($this->base.'offers', $offer)->assertForbidden();
        $mid = $this->withToken($one)->getJson($this->base.'workspace')->json('data.members.1.id');
        $this->withToken($two)->postJson($this->base.'members/'.$mid.'/disable')->assertNotFound();
        $this->withToken($one)->postJson($this->base.'members/'.$mid.'/disable')->assertOk();
        $this->withToken($wt)->getJson($this->base.'workspace')->assertUnauthorized();
        $this->withToken($admin)->postJson($this->platform.'/'.$code.'/review', ['action' => 'suspend', 'reason' => '复查'])->assertOk();
        $this->withToken($one)->getJson($this->base.'workspace')->assertUnauthorized();
        $this->withToken($two)->getJson($this->base.'workspace')->assertOk();
    }

    public function test_invited_return_resubmit_and_expiry(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->admin();
        $invite = $this->withToken($admin)->postJson($this->platform.'/invite')->assertCreated()->json('data.invite');
        $a = $this->profile('invited');
        $code = $this->postJson($this->base.'register', [...$a, 'invite' => $invite])->assertCreated()->json('data.code');
        $this->postJson($this->platform.'/'.$code.'/review', ['action' => 'return', 'reason' => '补充联系人'])->assertOk();
        $token = $this->signIn($a);
        $this->withToken($token)->postJson($this->base.'resubmit', [...$a, 'identity' => 'other001'])->assertUnprocessable();
        $this->postJson($this->base.'resubmit', $a)->assertOk();
        $this->getJson($this->base.'workspace')->assertJsonPath('data.organization.status', 'pending');
        $this->travel(9)->hours();
        $this->getJson($this->base.'workspace')->assertUnauthorized();
    }
}
