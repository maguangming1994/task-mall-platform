<?php

namespace App\Modules\Supplier;

use App\Common\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierController
{
    private const SERVICES = 'goods,virtual,task,talent,local,dealer,api,custom';

    private const ROLES = 'operations,warehouse,finance,support,review';

    private function event(?int $org, string $actor, string $action, ?string $subject = null): void
    {
        DB::table('supplier_events')->insert(['supplier_id' => $org, 'actor' => $actor, 'action' => $action, 'subject' => $subject, 'created_at' => now()]);
    }

    private function issue(?int $org, string $role, int $issuer)
    {
        $code = bin2hex(random_bytes(16));
        $expires = now()->addDays(2);
        DB::table('supplier_invites')->insert(['supplier_id' => $org, 'digest' => hash('sha256', $code), 'issuer_id' => $issuer, 'role' => $role, 'expires_at' => $expires]);
        $this->event($org, ($org ? 'member:' : 'admin:').$issuer, 'invite', $role);

        return ApiResponse::success(['invite' => $code, 'expires_at' => $expires], 201);
    }

    use SupplierAccess;

    private function profile(Request $r): array
    {
        $v = $r->validate(['name' => ['required', 'string', 'max:100'], 'kind' => ['required', 'in:company,personal'],
            'identity' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{6,32}$/'], 'contact' => ['required', 'string', 'min:5', 'max:100'],
            'services' => ['required', 'array', 'list', 'min:1', 'max:8'], 'services.*' => ['distinct', 'in:'.self::SERVICES]]);
        $identity = strtoupper($v['identity']);

        return ['name' => $v['name'], 'kind' => $v['kind'], 'services' => json_encode($v['services']),
            'identity_hash' => hash_hmac('sha256', $identity, config('app.key')),
            'identity_encrypted' => Crypt::encryptString($identity), 'contact_encrypted' => Crypt::encryptString($v['contact']), 'updated_at' => now()];
    }

    public function register(Request $r)
    {
        $v = $r->validate(['login' => ['required', 'regex:/^[A-Za-z0-9_.-]{4,48}$/'], 'password' => ['required', 'string', 'min:12', 'max:72'],
            'invite' => ['nullable', 'string', 'size:32']]);

        return DB::transaction(function () use ($r, $v) {
            $invite = null;
            if (! empty($v['invite'])) {
                $invite = DB::table('supplier_invites')->where('digest', hash('sha256', $v['invite']))->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
                abort_unless($invite, 422, '邀请码无效、过期或已使用');
                DB::table('supplier_invites')->where('id', $invite->id)->update(['used_at' => now()]);
            }
            $login = strtolower($v['login']);
            $account = DB::table('supplier_accounts')->where('login', $login)->first();
            if ($account) {
                abort_unless($invite?->supplier_id && Hash::check($v['password'], $account->password), 422, '账号已使用或凭据不匹配');
                $aid = $account->id;
            } else {
                $this->insertUnique('supplier_accounts', ['login' => $login, 'password' => Hash::make($v['password']), 'created_at' => now(), 'updated_at' => now()]);
                $aid = DB::table('supplier_accounts')->where('login', $login)->value('id');
            }
            if ($invite?->supplier_id) {
                $org = DB::table('suppliers')->where('id', $invite->supplier_id)->lockForUpdate()->first();
                abort_unless($org->status === 'active', 403, '组织未启用');
                $id = $org->id;
                $code = $org->code;
            } else {
                $code = 'SUP'.Str::upper((string) Str::ulid());
                $this->insertUnique('suppliers', [...$this->profile($r), 'code' => $code, 'source' => $invite ? 'invite' : 'self', 'inviter_id' => $invite?->issuer_id, 'created_at' => now()]);
                $id = DB::table('suppliers')->where('code', $code)->value('id');
            }
            $this->insertUnique('supplier_members', ['supplier_id' => $id, 'account_id' => $aid, 'role' => $invite?->role ?? 'owner']);
            $this->event($id, 'account:'.$aid, $invite?->supplier_id ? 'joined' : 'applied');

            return ApiResponse::success(['code' => $code], 201);
        });
    }

    private function insertUnique(string $table, array $data): void
    {
        if (! DB::table($table)->insertOrIgnore($data)) {
            throw ValidationException::withMessages(['supplier' => ['账号、主体、成员或商品编码重复，请核对后重试。']]);
        }
    }

    public function login(Request $r)
    {
        $v = $r->validate(['login' => ['required', 'string', 'max:48'], 'password' => ['required', 'string', 'max:72'], 'code' => ['nullable', 'string', 'max:32']]);
        $account = DB::table('supplier_accounts')->where('login', strtolower($v['login']))->first();
        abort_unless($account && Hash::check($v['password'], $account->password), 401, '账号或密码不正确');
        $members = DB::table('supplier_members as m')->join('suppliers as s', 's.id', '=', 'm.supplier_id')->where('m.account_id', $account->id)->where('m.enabled', true)
            ->when(! empty($v['code']), fn ($q) => $q->where('s.code', $v['code']))->get(['m.id', 's.code', 's.name', 's.status', 'm.role']);
        abort_if($members->isEmpty(), 403, '没有可用的组织权限');
        if ($members->count() > 1) {
            return ApiResponse::success(['organizations' => $members->map(fn ($m) => ['name' => $m->name, 'code' => $m->code])]);
        }
        $m = $members->first();
        abort_if($m->status === 'suspended' || ($m->role !== 'owner' && $m->status !== 'active'), 403, '组织暂不可登录');
        $token = bin2hex(random_bytes(32));
        DB::table('supplier_sessions')->insert(['digest' => hash('sha256', $token), 'member_id' => $m->id, 'expires_at' => now()->addHours(8)]);

        return ApiResponse::success(['token' => $token])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $r)
    {
        DB::table('supplier_sessions')->where('digest', hash('sha256', $r->bearerToken() ?? ''))->delete();

        return ApiResponse::success();
    }

    private function present(object $s): array
    {
        return ['code' => $s->code, 'name' => $s->name, 'kind' => $s->kind, 'services' => json_decode($s->services, true), 'status' => $s->status, 'reason' => $s->reason, 'created_at' => $s->created_at];
    }

    public function workspace(Request $r)
    {
        $m = $this->member($r, false);
        $data = ['organization' => $this->present($m->org), 'role' => $m->role];
        if ($m->org->status === 'active') {
            if ($m->role === 'owner') {
                $data['members'] = DB::table('supplier_members as m')->join('supplier_accounts as a', 'm.account_id', '=', 'a.id')->where('m.supplier_id', $m->supplier_id)->get(['m.id', 'a.login', 'm.role', 'm.enabled']);
                $data['events'] = DB::table('supplier_events')->where('supplier_id', $m->supplier_id)->latest('id')->limit(20)->get(['action', 'created_at']);
            }
            if (in_array($m->role, ['owner', 'operations', 'warehouse'], true)) {
                $fields = ['id', 'sku', 'image_url', 'name', 'stock', 'status', 'reason'];
                if ($m->role !== 'warehouse') {
                    $fields[] = 'cost_cents';
                }
                $data['offers'] = DB::table('supplier_offers')->where('supplier_id', $m->supplier_id)->latest('id')->get($fields);
            }
        }

        return ApiResponse::success($data)->header('Cache-Control', 'no-store');
    }

    public function resubmit(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $m = $this->writeMember($r, ['owner'], false);
            abort_unless($m->org->status === 'returned', 409);
            $profile = $this->profile($r);
            abort_unless(hash_equals($m->org->identity_hash, $profile['identity_hash']), 422, '请填写原申请主体证件编号');
            DB::table('suppliers')->where('id', $m->supplier_id)->update([...$profile, 'status' => 'pending', 'reason' => null]);
            $this->event($m->supplier_id, 'member:'.$m->id, 'resubmitted');

            return ApiResponse::success();
        });
    }

    public function invite(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $m = $this->writeMember($r, ['owner']);
            $v = $r->validate(['role' => ['required', 'in:'.self::ROLES]]);

            return $this->issue($m->supplier_id, $v['role'], $m->id);
        });
    }

    public function disable(Request $r, int $id)
    {
        return DB::transaction(function () use ($r, $id) {
            $m = $this->writeMember($r, ['owner']);
            $changed = DB::table('supplier_members')->where('id', $id)->where('supplier_id', $m->supplier_id)->where('role', '!=', 'owner')->where('enabled', true)->update(['enabled' => false]);
            abort_unless($changed, 404);
            DB::table('supplier_sessions')->where('member_id', $id)->delete();
            $this->event($m->supplier_id, 'member:'.$m->id, 'disabled', (string) $id);

            return ApiResponse::success();
        });
    }

    public function offer(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $m = $this->writeMember($r, ['owner', 'operations']);
            abort_unless(array_intersect(json_decode($m->org->services, true), ['goods', 'virtual', 'local', 'dealer']), 403, '未开通供货业务');
            $v = $r->validate(['name' => ['required', 'string', 'max:100'], 'image_url' => ['nullable', 'string', 'max:1024', 'url:https'], 'sku' => ['required', 'regex:/^[A-Za-z0-9_-]{1,48}$/'], 'stock' => ['required', 'integer', 'min:0', 'max:1000000000'], 'cost_cents' => ['required', 'integer', 'min:1', 'max:1000000000']]);
            $this->insertUnique('supplier_offers', [...$v, 'sku' => strtoupper($v['sku']), 'supplier_id' => $m->supplier_id, 'created_at' => now(), 'updated_at' => now()]);
            $this->event($m->supplier_id, 'member:'.$m->id, 'offered', $v['sku']);

            return ApiResponse::success(null, 201);
        });
    }

    public function directory(Request $r)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);
        $ratings = DB::table('supplier_ratings')->whereIn('id', DB::table('supplier_ratings')->selectRaw('max(id)')->groupBy('supplier_id'))->get()->keyBy('supplier_id');
        $orgs = DB::table('suppliers')->latest('id')->get()->map(fn ($s) => [
            ...$this->present($s), 'rating' => $ratings->get($s->id), 'source' => $s->source, 'identity_tail' => substr(Crypt::decryptString($s->identity_encrypted), -4),
            'contact' => Crypt::decryptString($s->contact_encrypted),
        ]);
        $offers = DB::table('supplier_offers as o')->join('suppliers as s', 'o.supplier_id', '=', 's.id')->where('s.status', 'active')
            ->latest('o.id')->get(['o.id', 'o.name', 'o.sku', 'o.image_url', 'o.cost_cents', 'o.stock', 'o.status', 's.name as supplier', 's.code']);

        $alerts = DB::table('supplier_purchase_events as e')->join('supplier_purchases as p', 'p.id', '=', 'e.purchase_id')
            ->whereNull('e.pushed_at')->where('e.push_attempts', '>=', 6)
            ->selectRaw('p.supplier_id, count(*) as failed_events, min(e.id) as first_event')
            ->groupBy('p.supplier_id')->get()->keyBy('supplier_id');
        $failures = DB::table('suppliers')->whereIn('id', $alerts->keys())->pluck('id', 'code')->map(fn ($id) => [
            'count' => (int) $alerts[$id]->failed_events, 'first_event' => $alerts[$id]->first_event,
        ]);

        return ApiResponse::success(['organizations' => $orgs, 'offers' => $offers, 'failures' => $failures])->header('Cache-Control', 'no-store');
    }

    public function generate(Request $r)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);

        return DB::transaction(fn () => $this->issue(null, 'owner', $r->user()->id));
    }

    public function review(Request $r, string $code)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);
        $v = $r->validate(['action' => ['required', 'in:approve,return,suspend,restore'], 'reason' => ['required', 'string', 'max:300'], 'offer_id' => ['nullable', 'integer', 'min:1']]);

        return DB::transaction(function () use ($r, $code, $v) {
            $s = DB::table('suppliers')->where('code', $code)->lockForUpdate()->first();
            abort_unless($s, 404);
            $offer = $v['offer_id'] ?? null;
            $map = ['approve' => ['pending', 'active'], 'return' => ['pending', 'returned'], 'suspend' => ['active', 'suspended'], 'restore' => ['suspended', 'active']];
            [$before,$after] = $map[$v['action']];
            $table = $offer ? 'supplier_offers' : 'suppliers';
            if ($offer) {
                abort_unless($s->status === 'active' && $before === 'pending', 409);
            }
            $q = DB::table($table)->where('id', $offer ?? $s->id)->where('status', $before);
            if ($offer) {
                $q->where('supplier_id', $s->id);
            }
            abort_unless($q->update(['status' => $after, 'reason' => $v['reason'], 'updated_at' => now()]), 409, '状态已变更，请刷新');
            if ($after === 'suspended') {
                DB::table('supplier_sessions')->whereIn('member_id', DB::table('supplier_members')->where('supplier_id', $s->id)->select('id'))->delete();
                DB::table('supplier_invites')->where('supplier_id', $s->id)->whereNull('used_at')->update(['expires_at' => now()]);
            }
            $this->event($s->id, 'admin:'.$r->user()->id, ($offer ? 'offer_' : '').$v['action'], (string) ($offer ?? $code));

            return ApiResponse::success();
        });
    }
}
