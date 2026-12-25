<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Supplier\PurchaseWebhook;
use App\Modules\Supplier\SupplierReconciliation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupplierPurchaseTest extends TestCase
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
        return ['login' => $login, 'password' => Str::random(24), 'name' => '企业'.$login, 'kind' => 'company', 'identity' => 'COMPANY-'.$login, 'contact' => '测试联系人', 'services' => ['goods', 'api']];
    }

    private function signIn(array $user, ?string $code = null): string
    {
        return $this->postJson($this->base.'login', [...$user, 'code' => $code])->assertOk()->json('data.token');
    }

    public function test_purchase_returns_ledger_and_event_scope(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->admin();
        $approve = ['action' => 'approve', 'reason' => '测试审核通过'];
        foreach (['vendor-a', 'vendor-b'] as $i => $login) {
            $profile = $this->profile($login);
            $passwords[$i] = $profile['password'];
            $code[$i] = $this->postJson($this->base.'register', $profile)->assertCreated()->json('data.code');
            $this->withToken($admin)->postJson($this->platform.'/'.$code[$i].'/review', $approve)->assertOk();
            $token[$i] = $this->signIn($profile);
        }
        $this->withToken($token[0])->postJson($this->base.'offers', ['sku' => 'SKU01', 'name' => '商品', 'image_url' => 'https://example.org/item.jpg', 'cost_cents' => 1234, 'stock' => 5])->assertCreated();
        $offer = $this->withToken($admin)->getJson($this->platform)->json('data.offers.0.id');
        $orders = $this->platform.'/purchases';
        $data = ['offer_id' => $offer, 'quantity' => 4, 'reference' => 'PO-01'];
        $this->postJson($orders, $data)->assertConflict();
        $this->postJson($this->platform.'/'.$code[0].'/review', $approve + ['offer_id' => $offer])->assertOk();
        $id = $this->postJson($orders, $data)->assertCreated()->json('data.id');
        $this->postJson($orders, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($orders, ['quantity' => 1] + $data)->assertConflict();
        $this->postJson($orders, ['reference' => 'PO-02'] + $data)->assertConflict();
        $this->assertDatabaseHas('supplier_offers', ['id' => $offer, 'stock' => 1]);
        $url = $this->base.'purchases/'.$id;
        $platform = $orders.'/'.$id;
        $this->withToken($token[1])->postJson($this->base.'offers', ['sku' => 'SKU01', 'name' => '其他供应商', 'cost_cents' => 100, 'stock' => 1])->assertCreated();
        $this->withToken($token[0])->getJson($this->base.'purchases')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.product_name', '商品')->assertJsonPath('data.items.0.image_url', 'https://example.org/item.jpg');
        $this->withToken($token[1])->getJson($this->base.'purchases')->assertJsonCount(0, 'data.items');
        $this->postJson($url, ['action' => 'accept'])->assertNotFound();
        $this->withToken($token[0])->postJson($url, ['action' => 'receive'])->assertForbidden();
        $this->postJson($url, ['action' => 'ship'])->assertConflict();
        $this->postJson($url, ['action' => 'accept'])->assertOk();
        $this->postJson($url, ['action' => 'ship'])->assertUnprocessable();
        $this->postJson($url, ['action' => 'ship', 'tracking' => 'T-0001'])->assertOk();
        $this->withToken($admin)->postJson($platform, ['action' => 'receive'])->assertOk();
        $this->postJson($platform, ['action' => 'receive'])->assertConflict();
        $this->withToken($token[0])->postJson($url, ['action' => 'confirm'])->assertOk();
        $this->withToken($admin)->postJson($platform, ['action' => 'verify'])->assertOk();
        $ledger = $this->base.'ledger';
        $this->withToken($token[0])->getJson($ledger)->assertJsonPath('data.verified_cents', 4936);
        $this->withToken($admin)->postJson($platform, ['action' => 'return', 'return_reason' => '退货测试'])->assertOk();
        $this->withToken($token[0])->getJson($ledger)->assertJsonPath('data.disputed_cents', 4936)->assertJsonPath('data.verified_cents', 0);
        $this->postJson($url, ['action' => 'restock'])->assertOk();
        $this->postJson($url, ['action' => 'restock'])->assertConflict();
        $this->getJson($ledger)->assertJsonPath('data.net_cents', 0)->assertJsonCount(2, 'data.items');
        $this->assertDatabaseHas('supplier_offers', ['id' => $offer, 'stock' => 5]);
        $feed = $this->base.'integration/events';
        $event = $this->getJson($feed)->assertOk()->assertJsonCount(8, 'data.items')->json('data.items.0.id');
        $ack = $feed.'/'.$event.'/ack';
        $this->withToken($token[1])->getJson($feed)->assertJsonCount(0, 'data.items');
        $this->postJson($ack)->assertNotFound();
        $this->getJson($ledger)->assertJsonCount(0, 'data.items');
        $this->withToken($token[0])->postJson($ack)->assertOk();
        $this->postJson($ack)->assertOk();
        $this->getJson($feed)->assertJsonCount(7, 'data.items');
        $data['reference'] = 'PO-SPLIT';
        $id = $this->withToken($admin)->postJson($orders, $data)->assertCreated()->json('data.id');
        $url = $this->base.'purchases/'.$id;
        $platform = $orders.'/'.$id;
        $this->withToken($token[0])->postJson($url, ['action' => 'accept'])->assertOk();
        $this->postJson($url, ['action' => 'ship', 'tracking' => 'SPLIT'])->assertOk();
        $this->withToken($admin)->postJson($platform, ['action' => 'receive', 'quantity' => 5])->assertUnprocessable();
        $ref = $this->postJson($platform, ['action' => 'receive', 'quantity' => 3])->assertOk()->json('data.remainder_reference');
        $this->assertDatabaseHas('supplier_purchases', ['reference' => $ref, 'quantity' => 1, 'status' => 'shipped']);
        $this->postJson($orders, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($platform, ['action' => 'return', 'quantity' => 1, 'return_reason' => '破损'])->assertOk();
        $this->withToken($token[0])->getJson($ledger)->assertJsonPath('data.net_cents', 3702)->assertJsonPath('data.disputed_cents', 1234);
        $this->withToken($token[1])->postJson($url, ['action' => 'dispute', 'dispute' => '异议'])->assertNotFound();
        $this->withToken($token[0])->postJson($url, ['action' => 'dispute', 'dispute' => '运输破损'])->assertOk();
        $this->postJson($url, ['action' => 'restock'])->assertConflict();
        $this->withToken($admin)->postJson($platform, ['action' => 'uphold', 'resolution' => '已核实'])->assertOk();
        $this->withToken($token[0])->postJson($url, ['action' => 'restock'])->assertOk();
        $this->getJson($ledger)->assertJsonPath('data.net_cents', 2468)->assertJsonPath('data.disputed_cents', 0);
        $this->assertDatabaseHas('supplier_offers', ['id' => $offer, 'stock' => 2]);
        $child = DB::table('supplier_purchases')->where('root_reference', 'PO-SPLIT')->where('status', 'received')->sole();
        $this->postJson($this->base.'purchases/'.$child->public_id, ['action' => 'confirm'])->assertOk();
        $this->withToken($admin)->postJson($orders.'/'.$child->public_id, ['action' => 'verify'])->assertOk();
        $stmt = $this->platform.'/statements/'.$child->public_id;
        $issue = ['action' => 'issue', 'contract' => 'C-1', 'cycle_days' => 0, 'deposit_required_cents' => 100];
        $this->postJson($stmt, $issue)->assertUnprocessable();
        $this->postJson($stmt, $issue + ['deposit_receipt' => 'DEP-1'])->assertOk();
        $this->postJson($orders.'/'.$child->public_id, ['action' => 'return', 'return_reason' => '重复'])->assertConflict();
        $invoice = $this->base.'statements/'.$child->public_id;
        $this->withToken($token[1])->postJson($invoice, ['invoice' => 'INV-1'])->assertNotFound();
        $this->withToken($token[0])->postJson($invoice, ['invoice' => 'INV-1'])->assertOk();
        $this->withToken($admin)->postJson($stmt, ['action' => 'prepare'])->assertOk();
        $this->postJson($stmt, ['action' => 'prepare'])->assertConflict();
        $this->postJson($stmt, ['action' => 'failed', 'attempt' => 1, 'note' => '退回'])->assertOk();
        $this->postJson($stmt, ['action' => 'retry'])->assertJsonPath('data.attempt', 2);
        $this->postJson($stmt, ['action' => 'paid', 'attempt' => 1, 'note' => 'OLD'])->assertConflict();
        $this->postJson($stmt, ['action' => 'paid', 'attempt' => 2, 'note' => 'BANK-2'])->assertOk();
        $this->getJson($this->platform.'/statements')->assertJsonPath('data.items.0.amount_cents', 2468)->assertJsonPath('data.items.0.status', 'paid');
        $pair = sodium_crypto_sign_keypair();
        $key = $this->base.'integration/key';
        $this->withToken($token[0])->postJson($key, ['password' => $passwords[0], 'public_key' => base64_encode(sodium_crypto_sign_publickey($pair))])->assertOk();
        $this->flushHeaders();
        $exchange = $this->base.'integration/exchange';
        $signed = function ($action) use ($code, $pair) {
            $time = (string) time();
            $nonce = Str::random(20);
            $data = ['action' => $action];
            $sig = sodium_crypto_sign_detached(implode("\n", ['supplier-exchange-v1', $code[0], $time, $nonce, json_encode($data)]), sodium_crypto_sign_secretkey($pair));

            return ['X-Supplier' => $code[0], 'X-Timestamp' => $time, 'X-Nonce' => $nonce, 'X-Signature' => base64_encode($sig)];
        };
        $headers = $signed('inventory');
        $this->postJson($exchange, ['action' => 'orders'], $headers)->assertUnauthorized();
        $this->postJson($exchange, ['action' => 'inventory'], $headers)->assertOk()->assertJsonPath('data.items.0.stock', 2);
        $this->postJson($exchange, ['action' => 'inventory'], $headers)->assertConflict();
        foreach (['orders', 'events', 'projects', 'statements', 'returns'] as $action) {
            $this->postJson($exchange, compact('action'), $signed($action))->assertOk();
        }
        $this->withToken($token[0])->postJson($key, ['password' => $passwords[0], 'public_key' => null])->assertOk();
        $this->postJson($exchange, ['action' => 'orders'], $signed('orders'))->assertUnauthorized();
        $rating = $this->platform.'/'.$code[0].'/rating';
        $rule = ['grade' => '观察', 'blocked' => true, 'reason' => '复查库存', 'version' => 0];
        $this->withToken($admin)->postJson($rating, $rule)->assertOk();
        $this->postJson($rating, $rule)->assertConflict();
        $this->postJson($orders, ['quantity' => 1, 'reference' => 'BLOCKED'] + $data)->assertConflict();
        $this->postJson($orders, $data)->assertOk();
        $this->getJson($this->platform)->assertOk()->assertJsonPath('data.organizations.1.rating.grade', '观察');
        config(['supplier_hooks' => [$code[0] => ['url' => 'https://supplier.invalid/hooks', 'secret' => Str::random(40)]]]);
        $http = Http::class;
        $http::preventStrayRequests();
        $http::fakeSequence()->pushStatus(503)->push(['event_id' => $event], 200);
        $hooks = app(PurchaseWebhook::class);
        $this->assertSame(0, $hooks->dispatch($event));
        $this->assertSame(1, $hooks->dispatch($event));
        $this->assertSame(0, $hooks->dispatch($event));
        $http::assertSentCount(2);
        $pending = DB::table('supplier_purchase_events')->whereNull('pushed_at')->first();
        DB::table('supplier_purchase_events')->where('id', $pending->id)->update(['push_attempts' => 6]);
        $this->withToken($admin)->getJson($this->platform)->assertJsonPath('data.failures.'.$code[0].'.first_event', $pending->id);
        $this->withToken($token[1])->getJson($this->base.'workspace')->assertJsonMissingPath('data.failures');
        $return = ['action' => 'return', 'quantity' => 1, 'credit_confirmed' => true, 'return_reason' => '部分退货'];
        $this->withToken($admin)->postJson($orders.'/'.$child->public_id, $return)->assertOk();
        $this->postJson($stmt, ['action' => 'release', 'note' => 'DEP-2'])->assertConflict();
        $this->withToken($token[0])->getJson($ledger)->assertJsonPath('data.disputed_cents', 1234);
        $this->postJson($this->base.'purchases/'.$child->public_id, ['action' => 'restock'])->assertOk();
        $this->getJson($ledger)->assertJsonPath('data.net_cents', 1234);
        $this->assertDatabaseHas('supplier_offers', ['id' => $offer, 'stock' => 3]);
        $this->withToken($admin)->getJson($this->platform.'/statements')->assertJsonPath('data.items.0.status', 'refund_due')->assertJsonPath('data.items.0.credit_cents', 1234);
        $this->postJson($stmt, ['action' => 'refund', 'note' => 'REF-1'])->assertOk();
        $this->postJson($stmt, ['action' => 'refund', 'note' => 'REF-1'])->assertConflict();
        $this->postJson($stmt, ['action' => 'release', 'note' => 'DEP-2'])->assertOk();
        $this->postJson($stmt, ['action' => 'release', 'note' => 'DEP-2'])->assertConflict();
        $this->assertDatabaseCount('supplier_deposit_entries', 2);
        $this->getJson($this->platform.'/statements')->assertJsonPath('data.items.0.deposit_balance_cents', 0);
        $check = app(SupplierReconciliation::class);
        $issues = $check->check();
        $this->assertSame(0, $issues['ledger_mismatch']);
        $this->assertSame(0, $issues['deposit_mismatch']);
        $this->assertSame(1, $issues['push_exhausted']);
        $this->artisan('supplier:reconcile')->assertExitCode(1);
        DB::table('supplier_purchase_events')->where('id', $pending->id)->update(['pushed_at' => now()]);
        $this->artisan('supplier:reconcile')->assertExitCode(0);
        DB::table('supplier_statements')->where('purchase_id', $child->id)->increment('credit_cents');
        $this->assertSame(1, $check->check()['ledger_mismatch']);
    }
}
