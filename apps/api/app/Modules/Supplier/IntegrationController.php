<?php

namespace App\Modules\Supplier;

use App\Common\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class IntegrationController
{
    use SupplierAccess;

    public function key(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $member = $this->writeMember($r, ['owner']);
            abort_unless(in_array('api', json_decode($member->org->services, true), true), 403);
            $v = $r->validate(['public_key' => 'present|nullable|string|max:64', 'password' => 'required|string|max:72']);
            abort_unless(Hash::check($v['password'], DB::table('supplier_accounts')->where('id', $member->account_id)->value('password')), 403);
            $key = $v['public_key'];
            if ($key !== null) {
                $bytes = base64_decode($key, true);
                abort_unless($bytes !== false && strlen($bytes) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && base64_encode($bytes) === $key, 422);
                abort_if(DB::table('supplier_integrations')->where('public_key', $key)->where('supplier_id', '!=', $member->supplier_id)->exists(), 409);
            }
            DB::table('supplier_integrations')->updateOrInsert(['supplier_id' => $member->supplier_id], ['member_id' => $member->id, 'public_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('supplier_events')->insert(['supplier_id' => $member->supplier_id, 'actor' => 'member:'.$member->id, 'action' => $key ? 'api_key_set' : 'api_key_revoked', 'created_at' => now()]);

            return ApiResponse::success();
        });
    }

    public function exchange(Request $r)
    {
        abort_unless($r->isJson() && ! $r->query->count(), 400);
        $code = $r->header('X-Supplier', '');
        $time = $r->header('X-Timestamp', '');
        $nonce = $r->header('X-Nonce', '');
        $sig = base64_decode($r->header('X-Signature', ''), true);
        abort_unless(ctype_digit($time) && abs(time() - (int) $time) <= 300 && preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $nonce) && $sig !== false && strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES, 401);
        $org = DB::table('suppliers')->where('code', $code)->where('status', 'active')->first();
        abort_unless($org && in_array('api', json_decode($org->services, true), true), 401);
        $key = DB::table('supplier_integrations as i')->join('supplier_members as m', 'm.id', '=', 'i.member_id')->where('m.enabled', true)->where('m.role', 'owner')->where('i.supplier_id', $org->id)->value('i.public_key');
        $signed = implode("\n", ['supplier-exchange-v1', $code, $time, $nonce, $r->getContent()]);
        abort_unless($key && sodium_crypto_sign_verify_detached($sig, $signed, base64_decode($key, true)), 401);
        DB::table('supplier_request_nonces')->where('expires_at', '<', now())->delete();
        abort_unless(DB::table('supplier_request_nonces')->insertOrIgnore(['digest' => hash('sha256', $code.':'.$nonce), 'expires_at' => now()->addMinutes(11)]), 409, '请求已处理');
        $v = $r->validate(['action' => 'required|in:events,ack,inventory,orders,projects,statements,returns', 'id' => 'required_if:action,ack|integer|min:1', 'after' => 'sometimes|integer|min:0']);
        $after = $v['after'] ?? 0;
        $events = DB::table('supplier_purchase_events')->whereIn('purchase_id', DB::table('supplier_purchases')->where('supplier_id', $org->id)->select('id'));
        if ($v['action'] === 'ack') {
            $events->where('id', $v['id']);
            abort_unless((clone $events)->exists(), 404);
            $events->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);

            return ApiResponse::success(['id' => $v['id']]);
        }
        if ($v['action'] === 'events') {
            $rows = $events->join('supplier_purchases as p', 'p.id', '=', 'supplier_purchase_events.purchase_id')->whereNull('acknowledged_at')->where('supplier_purchase_events.id', '>', $after)->orderBy('supplier_purchase_events.id')->limit(100)->get(['supplier_purchase_events.id', 'action', 'supplier_purchase_events.status', 'supplier_purchase_events.quantity', 'p.reference', 'p.sku']);
        } else {
            [$table,$fields] = match ($v['action']) {
                'orders' => ['supplier_purchases', ['id', 'reference', 'root_reference', 'quantity', 'status', 'sku', 'tracking']],
                'returns' => ['supplier_purchases', ['id', 'reference', 'quantity', 'return_units', 'status', 'return_reason', 'dispute', 'resolution']],
                'inventory' => ['supplier_offers', ['id', 'sku', 'name', 'stock', 'status']],
                'projects' => ['supplier_task_projects', ['id', 'public_id', 'title', 'status']],
                'statements' => ['supplier_statements', ['supplier_statements.id', 'p.reference', 'supplier_statements.status', 'amount_cents', 'credit_cents', 'due_on', DB::raw('amount_cents-credit_cents as net_cents')]]
            };
            $query = DB::table($table);
            if ($v['action'] === 'returns') {
                $query->whereNotNull('return_reason');
            }
            if ($table === 'supplier_statements') {
                $query->join('supplier_purchases as p', 'p.id', '=', 'purchase_id');
            }
            $rows = $query->where('supplier_id', $org->id)->where($table.'.id', '>', $after)->orderBy($table.'.id')->limit(100)->get($fields);
        }

        return ApiResponse::success(['items' => $rows]);
    }
}
