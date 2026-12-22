<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupplierTaskProjectTest extends TestCase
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
        return ['login' => $login, 'password' => Str::random(24), 'name' => '企业'.$login, 'kind' => 'company', 'identity' => 'COMPANY-'.$login, 'contact' => '测试联系人', 'services' => ['task']];
    }

    private function signIn(array $user, ?string $code = null): string
    {
        return $this->postJson($this->base.'login', [...$user, 'code' => $code])->assertOk()->json('data.token');
    }

    public function test_project_boundaries(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->admin();
        $url = $this->base.'tasks';
        $review = ['action' => 'approve', 'reason' => '符合要求'];
        foreach (['alpha', 'bravo', 'goods'] as $login) {
            $profile = $this->profile($login);
            if ($login === 'goods') {
                $profile['services'] = ['goods'];
            }
            $code = $this->postJson($this->base.'register', $profile)->assertCreated()->json('data.code');
            $tokens[$login] = $this->signIn($profile);
            $this->withToken($tokens[$login])->getJson($url)->assertForbidden();
            $this->withToken($admin)->postJson($this->platform.'/'.$code.'/review', $review)->assertOk();
        }
        $this->withToken($tokens['goods'])->getJson($url)->assertForbidden();
        $data = ['title' => 'Campus Task', 'budget_cents' => 12000, 'reward_cents' => 1200, 'quota' => 10, 'review_mode' => 'double', 'dispatch_mode' => 'assigned'];
        $this->withToken($tokens['alpha'])->postJson($url, ['budget_cents' => 11999] + $data)->assertUnprocessable();
        $id = $this->postJson($url, $data)->assertCreated()->json('data.id');
        $this->withToken($tokens['bravo'])->getJson($url)->assertJsonCount(0, 'data.items');
        $this->postJson("$url/$id/withdraw")->assertNotFound();
        $this->withToken($tokens['alpha'])->postJson("$url/$id/withdraw")->assertOk();
        $this->postJson("$url/$id/withdraw")->assertConflict();
        $projects = $this->platform.'/projects';
        $this->withToken($this->admin('warehouse'))->getJson($projects)->assertForbidden();
        foreach (['approve' => 'approved', 'return' => 'returned'] as $action => $status) {
            $id = $this->withToken($tokens['alpha'])->postJson($url, $data)->assertCreated()->json('data.id');
            $this->withToken($admin)->getJson($projects)->assertOk()->assertJsonPath('data.items.0.public_id', $id);
            $this->postJson("$projects/$id/review", ['action' => $action])->assertUnprocessable();
            $this->postJson("$projects/$id/review", ['action' => $action] + $review)->assertOk();
            $this->postJson("$projects/$id/review", $review)->assertConflict();
            $this->withToken($tokens['alpha'])->getJson($url)->assertJsonPath('data.items.0.status', $status)->assertJsonPath('data.items.0.reason', $review['reason'])->assertJsonMissingPath('data.items.0.supplier_id');
            $this->postJson("$url/$id/withdraw")->assertConflict();
        }
        $this->assertDatabaseCount('supplier_task_events', 6);
        foreach (['supplier' => 'approved', 'auto' => 'pending_review'] as $mode => $status) {
            $this->withToken($tokens['alpha'])->postJson($url, ['review_mode' => $mode] + $data)->assertUnprocessable();
            $id = $this->postJson($url, $data)->assertCreated()->json('data.id');
            $project = DB::table('supplier_task_projects')->where('public_id', $id);
            $project->update(['status' => $status, 'review_mode' => $mode]);
            $this->withToken($admin)->postJson("$projects/$id/review", $review)->assertUnprocessable();
            $change = "$url/$id/review-mode";
            $body = ['review_mode' => 'double'];
            $this->withToken($tokens['bravo'])->postJson($change, $body)->assertNotFound();
            $this->withToken($tokens['alpha'])->postJson($change, ['review_mode' => 'auto'])->assertUnprocessable();
            $this->postJson($change, $body)->assertOk();
            $this->postJson($change, $body)->assertConflict();
            $this->assertDatabaseHas('supplier_task_projects', ['public_id' => $id, 'status' => 'pending_review'] + $data);
            $this->withToken($admin)->postJson("$projects/$id/review", $review)->assertConflict();
            $this->postJson("$projects/$id/review", ['review_mode' => $mode] + $review)->assertConflict();
            $this->postJson("$projects/$id/review", $body + $review)->assertOk();
            $this->assertSame('approved', $project->value('status'));
        }
    }
}
