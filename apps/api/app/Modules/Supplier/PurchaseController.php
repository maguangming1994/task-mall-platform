<?php

namespace App\Modules\Supplier;

use App\Common\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseController
{
    use SupplierAccess;

    private const READ = ['owner', 'operations', 'warehouse', 'finance', 'support'];

    private const STEPS = [
        'accept' => [['placed'], 'accepted', ['owner', 'operations', 'warehouse']],
        'ship' => [['accepted'], 'shipped', ['owner', 'warehouse']],
        'cancel' => [['placed', 'accepted'], 'cancelled', []],
        'receive' => [['shipped'], 'received', []],
        'confirm' => [['received'], 'confirmed', ['owner', 'finance']],
        'verify' => [['confirmed'], 'verified', []],
        'return' => [['received', 'confirmed', 'verified'], 'returning', []],
        'dispute' => [['returning'], 'disputed', ['owner', 'support']],
        'uphold' => [['disputed'], 'returning', []],
        'dismiss' => [['disputed'], 'retained', []],
        'restock' => [['returning'], 'returned', ['owner', 'warehouse']],
    ];

    private function event(int $id, string $actor, string $action, string $status): void
    {
        DB::table('supplier_purchase_events')->insert(['purchase_id' => $id, 'quantity' => DB::table('supplier_purchases')->where('id', $id)->selectRaw('coalesce(return_units,quantity) as units')->first()->units, 'actor' => $actor, 'action' => $action, 'status' => $status, 'created_at' => now()]);
    }

    private function admin(Request $r): string
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);

        return 'admin:'.$r->user()->id;
    }

    public function rate(Request $r, string $code)
    {
        $this->admin($r);
        $v = $r->validate(['grade' => 'required|string|max:32', 'reason' => 'required|string|max:300', 'blocked' => 'required|boolean', 'version' => 'required|integer|min:0']);

        return DB::transaction(function () use ($r, $code, $v) {
            $org = DB::table('suppliers')->where('code', $code)->lockForUpdate()->firstOrFail();
            $current = DB::table('supplier_ratings')->where('supplier_id', $org->id)->latest('id')->value('id');
            abort_if((int) $current !== (int) $v['version'], 409, '评级已修改，请刷新');
            unset($v['version']);
            DB::table('supplier_ratings')->insert([...$v, 'supplier_id' => $org->id, 'admin_id' => $r->user()->id, 'created_at' => now()]);

            return ApiResponse::success();
        });
    }

    public function place(Request $r)
    {
        $actor = $this->admin($r);
        $v = $r->validate(['offer_id' => 'required|integer|min:1', 'quantity' => 'required|integer|min:1|max:1000000', 'reference' => 'required|regex:/^[A-Za-z0-9_-]{1,64}$/']);

        return DB::transaction(function () use ($actor, $v) {
            $offers = DB::table('supplier_offers')->where('id', $v['offer_id']);
            $org = DB::table('suppliers')->where('id', (clone $offers)->firstOrFail()->supplier_id)->lockForUpdate()->firstOrFail();
            $offer = $offers->lockForUpdate()->firstOrFail();
            abort_unless($org->status === 'active' && $offer->status === 'active', 409, '供货关系未生效');
            $prior = DB::table('supplier_purchases')->where('reference', $v['reference'])->first();
            if ($prior) {
                abort_unless($prior->offer_id === $offer->id && $prior->original_quantity === (int) $v['quantity'], 409, '采购编号已使用');

                return ApiResponse::success(['id' => $prior->public_id]);
            }
            abort_if(DB::table('supplier_ratings')->where('supplier_id', $org->id)->latest('id')->value('blocked'), 409, '该企业已暂停新增采购');
            abort_if($offer->stock < $v['quantity'], 409, '库存不足');
            $id = (string) Str::ulid();
            $inserted = DB::table('supplier_purchases')->insertOrIgnore([...$v, 'original_quantity' => $v['quantity'], 'root_reference' => $v['reference'], 'public_id' => $id, 'supplier_id' => $org->id, 'sku' => $offer->sku, 'cost_cents' => $offer->cost_cents, 'status' => 'placed', 'created_at' => now(), 'updated_at' => now()]);
            abort_unless($inserted === 1, 409, '采购编号已使用');
            $pk = DB::table('supplier_purchases')->where('public_id', $id)->value('id');
            $offers->decrement('stock', $v['quantity']);
            $this->event($pk, $actor, 'place', 'placed');

            return ApiResponse::success(['id' => $id], 201);
        });
    }

    private function listing(?object $m = null)
    {
        $query = DB::table('supplier_purchases as p')->join('suppliers as s', 'p.supplier_id', '=', 's.id')
            ->leftJoin('supplier_offers as offer', 'offer.id', '=', 'p.offer_id')->orderByDesc('p.id');
        if ($m) {
            abort_unless(in_array($m->role, self::READ, true), 403);
            $query->where('p.supplier_id', $m->supplier_id);
        }
        $fields = ['offer.name as product_name', 'offer.image_url', 'p.public_id', 'p.reference', 'p.sku', 'p.return_units', 'p.root_reference', 'p.dispute', 'p.resolution', 'p.quantity', 'p.status', 'p.tracking', 'p.return_reason', 's.code', 's.name as supplier_name', 'p.created_at'];
        if (! $m || in_array($m->role, ['owner', 'finance'], true)) {
            $fields[] = 'p.cost_cents';
        }

        return ApiResponse::success(['items' => $query->get($fields)]);
    }

    private function feed(Request $r)
    {
        $m = $this->member($r);
        abort_unless(in_array($m->role, ['owner', 'operations'], true) && in_array('api', json_decode($m->org->services, true), true), 403);

        return DB::table('supplier_purchase_events as e')->join('supplier_purchases as p', 'p.id', '=', 'e.purchase_id')->where('p.supplier_id', $m->supplier_id);
    }

    public function events(Request $r)
    {
        $rows = $this->feed($r)->whereNull('e.acknowledged_at')->orderBy('e.id')->limit(100)->get(['e.id', 'e.action', 'e.status', 'e.created_at', 'p.public_id', 'p.reference', 'p.sku', 'p.root_reference', 'e.quantity']);

        return ApiResponse::success(['items' => $rows]);
    }

    public function acknowledge(Request $r, int $event)
    {
        return DB::transaction(function () use ($r, $event) {
            $entry = $this->feed($r)->where('e.id', $event)->select('e.id', 'e.acknowledged_at')->lockForUpdate()->firstOrFail();
            if (! $entry->acknowledged_at) {
                DB::table('supplier_purchase_events')->where('id', $event)->update(['acknowledged_at' => now()]);
            }

            return ApiResponse::success(['id' => $entry->id]);
        });
    }

    public function ledger(Request $r)
    {
        $m = $this->member($r);
        abort_unless(in_array($m->role, ['owner', 'finance'], true), 403);
        $rows = DB::table('supplier_purchase_ledger as l')->join('supplier_purchases as p', 'p.id', '=', 'l.purchase_id')->where('p.supplier_id', $m->supplier_id)->orderByDesc('l.id')->get(['p.reference', 'p.status', 'l.kind', 'l.amount_cents', 'l.created_at']);

        return ApiResponse::success(['items' => $rows, 'net_cents' => $rows->sum('amount_cents'), 'disputed_cents' => DB::table('supplier_purchases')->where('supplier_id', $m->supplier_id)->whereIn('status', ['returning', 'disputed'])->get()->sum(fn ($o) => ($o->return_units ?? $o->quantity) * $o->cost_cents), 'verified_cents' => $rows->where('status', 'verified')->sum('amount_cents')]);
    }

    public function index(Request $r)
    {
        return $this->listing($this->member($r));
    }

    public function all(Request $r)
    {
        $this->admin($r);

        return $this->listing();
    }

    public function platform(Request $r, string $id)
    {
        return $this->move($r, $id, true);
    }

    public function supplier(Request $r, string $id)
    {
        return $this->move($r, $id, false);
    }

    // The original reference identifies the processed portion. The remainder continues separately.
    private function split(object $p, int $units, string $actor): string
    {
        $remainder = $p->quantity - $units;
        $ref = 'PART-'.Str::ulid();
        $child = DB::table('supplier_purchases')->insertGetId([
            'public_id' => (string) Str::ulid(), 'reference' => $ref, 'root_reference' => $p->root_reference,
            'supplier_id' => $p->supplier_id, 'offer_id' => $p->offer_id, 'sku' => $p->sku,
            'quantity' => $remainder, 'original_quantity' => $remainder, 'cost_cents' => $p->cost_cents,
            'tracking' => $p->tracking, 'status' => $p->status, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($p->status !== 'shipped') {
            $value = $remainder * $p->cost_cents;
            foreach ([[$p->id, 'split_out', -$value], [$child, 'split_in', $value]] as [$id,$kind,$amount]) {
                DB::table('supplier_purchase_ledger')->insert(['purchase_id' => $id, 'kind' => $kind, 'amount_cents' => $amount, 'actor' => $actor, 'created_at' => now()]);
            }
        }
        $this->event($child, $actor, 'split', $p->status);

        return $ref;
    }

    private function move(Request $r, string $id, bool $platform)
    {
        $action = $r->validate(['action' => 'required|string'])['action'];
        abort_unless(isset(self::STEPS[$action]), 422);
        [$from,$to,$roles] = self::STEPS[$action];
        abort_unless($platform === ($roles === []), 403);

        return DB::transaction(function () use ($r, $id, $action, $from, $to, $roles, $platform) {
            $q = DB::table('supplier_purchases')->where('public_id', $id);
            if ($platform) {
                $actor = $this->admin($r);
            } else {
                $m = $this->writeMember($r, $roles);
                $actor = 'member:'.$m->id;
                $q->where('supplier_id', $m->supplier_id);
            }
            $p = $q->lockForUpdate()->firstOrFail();
            abort_unless(in_array($p->status, $from, true), 409, '该订单已处理，请刷新');
            $changes = ['status' => $to, 'updated_at' => now()];
            $child = null;
            $bill = DB::table('supplier_statements')->where('purchase_id', $p->id)->lockForUpdate()->first();
            if ($action === 'return' && $bill) {
                abort_unless($r->user()->hasPermission('finance.manage'), 403);
                abort_if($bill->status === 'processing' || $bill->credit_cents > 0, 409, '付款处理中或已有退货冲减');
                abort_unless($r->boolean('credit_confirmed'), 409, '已出账，须确认冲减');
            }
            if (in_array($action, ['receive', 'return'], true)) {
                $units = (int) ($r->validate(['quantity' => ['sometimes', 'integer', 'min:1', 'max:'.$p->quantity]])['quantity'] ?? $p->quantity);
                if ($bill) {
                    $changes['return_units'] = $units;
                } elseif ($units < $p->quantity) {
                    $child = $this->split($p, $units, $actor);
                    $changes['quantity'] = $p->quantity = $units;
                }
            }
            if ($action === 'dispute') {

                abort_if($p->resolution !== null, 409, '已经裁决');
                $changes += $r->validate(['dispute' => 'required|string|max:300']);
            }
            if (in_array($action, ['uphold', 'dismiss'], true)) {
                if ($action === 'dismiss') {
                    $changes['status'] = $to = $p->before_return;
                }
                $changes += $r->validate(['resolution' => 'required|string|max:300']);

            }
            if ($action === 'ship') {
                $changes += $r->validate(['tracking' => 'required|string|max:100']);
            }
            if ($action === 'return') {

                abort_if($p->resolution !== null, 409, '退货已裁决');
                $changes['before_return'] = $p->status;
                $changes += $r->validate(['return_reason' => 'required|string|max:300']);
            }
            if ($action === 'dismiss') {
                $changes['return_units'] = null;
            }
            if ($action === 'restock' && $bill) {
                $p->quantity = $p->return_units;
                $credit = $p->quantity * $p->cost_cents;
                $paid = $bill->status === 'paid';
                $full = $credit === $bill->amount_cents;
                if (! $full) {
                    $changes['status'] = $to = 'verified';
                }
                DB::table('supplier_statements')->where('id', $bill->id)->update([
                    'credit_cents' => $credit, 'status' => $paid ? 'refund_due' : ($full ? 'voided' : $bill->status), 'updated_at' => now(),
                ]);
                DB::table('supplier_statement_events')->insert(['statement_id' => $bill->id, 'actor' => $actor, 'action' => 'credit', 'attempt' => $bill->attempt, 'note' => (string) $credit, 'created_at' => now()]);
            }
            if (in_array($action, ['cancel', 'restock'], true)) {
                DB::table('supplier_offers')->where('id', $p->offer_id)->increment('stock', $p->quantity);
            }
            if (in_array($action, ['receive', 'restock'], true)) {
                DB::table('supplier_purchase_ledger')->insert(['purchase_id' => $p->id, 'kind' => $action, 'actor' => $actor, 'amount_cents' => $p->quantity * $p->cost_cents * ($action === 'receive' ? 1 : -1), 'created_at' => now()]);
            }
            $q->update($changes);
            $this->event($p->id, $actor, $action, $to);

            return ApiResponse::success(['status' => $to, 'remainder_reference' => $child]);
        });
    }
}
