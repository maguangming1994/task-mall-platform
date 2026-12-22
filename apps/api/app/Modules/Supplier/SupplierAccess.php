<?php

namespace App\Modules\Supplier;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait SupplierAccess
{
    private function member(Request $request, bool $active = true): object
    {
        $session = DB::table('supplier_sessions')->where('digest', hash('sha256', $request->bearerToken() ?? ''))->where('expires_at', '>', now())->first();
        abort_unless($session, 401, '请重新登录');
        $m = DB::table('supplier_members')->where('id', $session->member_id)->where('enabled', true)->first();
        abort_unless($m, 401, '账号权限已变更');
        $m->org = DB::table('suppliers')->where('id', $m->supplier_id)->first();
        abort_if($active && $m->org->status !== 'active', 403, '供应商尚未启用');

        return $m;
    }

    private function writeMember(Request $request, array $roles, bool $active = true): object
    {
        $m = $this->member($request, false);
        $org = DB::table('suppliers')->where('id', $m->supplier_id)->lockForUpdate()->first();
        $m = $this->member($request, $active);
        abort_unless($org && in_array($m->role, $roles, true), 403);

        return $m;
    }
}
