<?php

namespace App\Modules\Supplier;

use Illuminate\Support\Facades\DB;

final class SupplierReconciliation
{
    public function check(): array
    {
        $ledger = DB::table('supplier_purchase_ledger')->selectRaw('purchase_id, sum(amount_cents) as balance')->groupBy('purchase_id');
        $deposits = DB::table('supplier_deposit_entries')->selectRaw("statement_id, sum(amount_cents) as balance, sum(case when kind='deposit' then amount_cents else 0 end) as incoming")->groupBy('statement_id');
        $bills = DB::table('supplier_statements as s')->leftJoinSub($ledger, 'l', 's.purchase_id', '=', 'l.purchase_id')->leftJoinSub($deposits, 'd', 's.id', '=', 'd.statement_id');

        return [
            'ledger_mismatch' => (clone $bills)->whereRaw('l.balance is null or s.amount_cents-s.credit_cents <> l.balance or s.credit_cents < 0 or s.credit_cents > s.amount_cents')->count(),
            'deposit_mismatch' => (clone $bills)->whereRaw('coalesce(d.incoming,0) <> s.deposit_required_cents or d.balance < 0 or d.balance > s.deposit_required_cents')->count(),
            'missing_receipt' => (clone $bills)->whereRaw("(s.status in ('paid','refund_due','refunded') and s.receipt is null) or (s.status='refunded' and s.refund_receipt is null)")->count(),
            'refund_due' => DB::table('supplier_statements')->where('status', 'refund_due')->count(),
            'unresolved_payment' => DB::table('supplier_statements')->whereIn('status', ['failed', 'processing'])->count(),
            'disputed' => DB::table('supplier_purchases')->where('status', 'disputed')->count(),
            'push_exhausted' => DB::table('supplier_purchase_events')->whereNull('pushed_at')->where('push_attempts', '>=', 6)->count(),
        ];
    }
}
