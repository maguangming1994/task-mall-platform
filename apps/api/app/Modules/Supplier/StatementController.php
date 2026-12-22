<?php

namespace App\Modules\Supplier;

use App\Common\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StatementController
{
    use SupplierAccess;

    public function listing(Request $request)
    {
        $m = $this->member($request);
        abort_unless(in_array($m->role, ['owner', 'finance'], true), 403);

        return $this->rows($m->supplier_id);
    }

    public function directory(Request $request)
    {
        abort_unless($request->user()->hasGlobalRoleScope(), 403);

        return $this->rows(null);
    }

    private function rows(?int $org)
    {
        $query = DB::table('supplier_statements as s')->join('supplier_purchases as p', 'p.id', '=', 's.purchase_id');
        if ($org) {
            $query->where('p.supplier_id', $org);
        }

        return ApiResponse::success(['items' => $query->orderByDesc('s.id')->get(['p.public_id', 'p.reference', 's.amount_cents', 's.credit_cents', 's.refund_receipt', DB::raw('(select coalesce(sum(amount_cents),0) from supplier_deposit_entries where statement_id=s.id) as deposit_balance_cents'), 's.due_on', 's.contract', 's.invoice', 's.status', 's.receipt', 's.attempt', 's.deposit_required_cents', 's.deposit_receipt'])]);
    }

    public function invoice(Request $r, string $id)
    {
        return $this->apply($r, $id, true);
    }

    public function manage(Request $r, string $id)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);

        return $this->apply($r, $id, false);
    }

    private function apply(Request $r, string $id, bool $supplier)
    {
        $action = $supplier ? 'invoice' : $r->validate(['action' => 'required|in:issue,prepare,failed,paid,retry,refund,release'])['action'];
        try {
            return DB::transaction(function () use ($r, $id, $supplier, $action) {
                $q = DB::table('supplier_purchases')->where('public_id', $id);
                if ($supplier) {
                    $member = $this->writeMember($r, ['owner', 'finance']);
                    $actor = 'member:'.$member->id;
                    $q->where('supplier_id', $member->supplier_id);
                } else {
                    $actor = 'admin:'.$r->user()->id;
                }
                $p = $q->lockForUpdate()->firstOrFail();
                abort_unless($p->status === 'verified' || ($p->status === 'returned' && in_array($action, ['refund', 'release'], true)), 409, '仅复核通过的采购单可结算');
                $statement = DB::table('supplier_statements')->where('purchase_id', $p->id)->lockForUpdate()->first();
                if (in_array($action, ['refund', 'release'], true)) {
                    $note = $r->validate(['note' => 'required|string|max:100'])['note'];
                    abort_unless($statement, 409);
                    if ($action === 'refund') {
                        abort_unless($statement->status === 'refund_due', 409);
                        DB::table('supplier_statements')->where('id', $statement->id)->update(['status' => 'refunded', 'refund_receipt' => $note, 'updated_at' => now()]);
                    } else {
                        abort_unless(in_array($statement->status, ['paid', 'refunded', 'voided'], true), 409);
                        $balance = DB::table('supplier_deposit_entries')->where('statement_id', $statement->id)->sum('amount_cents');
                        abort_unless($balance > 0, 409, '无可退保证金');
                        DB::table('supplier_deposit_entries')->insert(['statement_id' => $statement->id, 'kind' => 'release', 'amount_cents' => -$balance, 'reference' => $note, 'actor' => $actor, 'created_at' => now()]);
                    }
                    DB::table('supplier_statement_events')->insert(['statement_id' => $statement->id, 'actor' => $actor, 'action' => $action, 'attempt' => $statement->attempt, 'note' => $note, 'created_at' => now()]);

                    return ApiResponse::success();
                }
                $stage = ['issue' => null, 'invoice' => 'issued', 'prepare' => 'invoiced', 'failed' => 'processing', 'paid' => 'processing', 'retry' => 'failed'];
                abort_unless($statement?->status === $stage[$action], 409, '结算状态已变化');
                $attempt = $statement?->attempt ?? 0;
                if ($action === 'issue') {
                    $data = $r->validate(['contract' => 'required|string|max:80', 'cycle_days' => 'required|integer|min:0|max:3650', 'deposit_required_cents' => 'required|integer|min:0|max:100000000000', 'deposit_receipt' => 'nullable|string|max:100']);
                    abort_if($data['deposit_required_cents'] > 0 && empty($data['deposit_receipt']), 422, '请提供保证金凭证编号');
                    $amount = DB::table('supplier_purchase_ledger')->where('purchase_id', $p->id)->sum('amount_cents');
                    abort_unless((int) $amount === $p->quantity * $p->cost_cents, 409, '账实不符');
                    $due = Carbon::parse($p->updated_at)->addDays((int) $data['cycle_days'])->toDateString();
                    $pk = DB::table('supplier_statements')->insertGetId([...$data, 'purchase_id' => $p->id, 'amount_cents' => $amount, 'due_on' => $due, 'status' => 'issued', 'created_at' => now(), 'updated_at' => now()]);
                    if ($data['deposit_required_cents'] > 0) {
                        DB::table('supplier_deposit_entries')->insert(['statement_id' => $pk, 'kind' => 'deposit', 'amount_cents' => $data['deposit_required_cents'], 'reference' => $data['deposit_receipt'], 'actor' => $actor, 'created_at' => now()]);
                    }
                    $note = $data['contract'];
                } else {
                    $pk = $statement->id;
                    $changes = ['updated_at' => now()];
                    if ($action === 'invoice') {
                        $note = $changes['invoice'] = $r->validate(['invoice' => 'required|string|max:80'])['invoice'];
                        $changes['status'] = 'invoiced';
                    } elseif (in_array($action, ['prepare', 'retry'], true)) {
                        abort_if($statement->due_on > today()->toDateString(), 409, '未到合同结算日');
                        $changes['attempt'] = ++$attempt;
                        $changes['status'] = 'processing';
                        $note = '登记人工付款处理中';
                    } else {
                        $v = $r->validate(['attempt' => 'required|integer|min:1', 'note' => 'required|string|max:100']);
                        abort_unless((int) $v['attempt'] === $attempt, 409, '回执批次不匹配');
                        $note = $v['note'];
                        if ($action === 'paid') {
                            $changes['receipt'] = $note;
                        }
                        $changes['status'] = $action;
                    }
                    DB::table('supplier_statements')->where('id', $pk)->update($changes);
                }
                DB::table('supplier_statement_events')->insert(['statement_id' => $pk, 'actor' => $actor, 'action' => $action, 'attempt' => $attempt, 'note' => $note, 'created_at' => now()]);

                return ApiResponse::success(['attempt' => $attempt]);
            });
        } catch (UniqueConstraintViolationException $e) {
            abort(409, '发票或回执已被登记');
        }
    }
}
