<?php

namespace App\Modules\CampusChannel;

use App\Common\Support\ApiResponse;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ChannelMembership
{
    public function handle(object $channel, object $identity, string $action): JsonResponse
    {
        $key = ['user_id' => $identity->user_id, 'campus_id' => $channel->campus_id];
        $membership = $identity->user_id ? DB::table('user_campus_memberships')->where($key)->lockForUpdate()->first() : null;
        $status = $membership->status ?? 'none';
        $info = ['campus_id' => $channel->campus_public_id, 'restricted' => ! $identity->user_id];
        if ($action === 'me') {
            return ApiResponse::success($info + ['membership' => $status]);
        }
        abort_unless($identity->user_id, 403, '请先验证手机号');
        if ($action === 'school') {
            abort_unless($status === 'active', 403, '请先取得本校成员资格');

            return ApiResponse::success($info + ['name' => $channel->name, 'membership_id' => $membership->public_id]);
        }
        if ($action === 'apply') {
            abort_unless(in_array($status, ['none', 'left', 'rejected'], true), 409);
            // New public ID invalidates a stale review after withdrawal and reapplication.
            DB::table('user_campus_memberships')->updateOrInsert($key, [
                'public_id' => (string) Str::ulid(), 'channel_id' => $channel->id,
                'status' => 'pending', 'reviewer_id' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return ApiResponse::success($info + ['membership' => 'pending']);
        }
        abort_unless($action === 'leave' && in_array($status, ['active', 'pending'], true), 409);
        DB::table('user_campus_memberships')->where('id', $membership->id)->update(['status' => 'left', 'updated_at' => now()]);
        DB::table('campus_channel_sessions')->where('identity_id', $identity->id)->delete();

        return ApiResponse::success($info + ['membership' => 'left']);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->roles()->where('code', 'super_admin')->exists(), 403);
        $items = DB::table('user_campus_memberships as m')->join('campuses as c', 'm.campus_id', 'c.id')
            ->join('users as u', 'm.user_id', 'u.id')->where('m.status', 'pending')
            ->orderBy('m.created_at')->limit(100)
            ->get(['m.public_id as id', 'c.name as school', 'u.nickname', 'u.public_id as account', 'm.created_at']);

        return ApiResponse::success(['items' => $items]);
    }

    public function review(Request $request, string $membership, AuditLogger $audit): JsonResponse
    {
        $admin = $request->user();
        abort_unless($admin->roles()->where('code', 'super_admin')->exists(), 403);
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required|string|min:2|max:200']);

        return DB::transaction(function () use ($admin, $membership, $data, $audit) {
            $settings = DB::table('campus_channel_settings')->where('id', 1)->lockForUpdate()->first();
            abort_unless($settings?->enabled, 503);
            $row = DB::table('user_campus_memberships')->where('public_id', $membership)->lockForUpdate()->firstOrFail();
            abort_unless($row->status === 'pending', 409);
            abort_unless(DB::table('campus_channels')->where('id', $row->channel_id)
                ->where('campus_id', $row->campus_id)->where('enabled', true)->exists(), 409);
            abort_unless(DB::table('campuses')->where('id', $row->campus_id)->where('status', 'active')->exists(), 409);
            $status = $data['decision'] === 'approve' ? 'active' : 'rejected';
            DB::table('user_campus_memberships')->where('id', $row->id)->update([
                'status' => $status, 'reviewer_id' => $admin->id, 'updated_at' => now(),
            ]);
            $audit->record($admin, 'campus_channel.membership', 'membership', $membership,
                ['status' => 'pending'], ['status' => $status], $data['reason']);

            return ApiResponse::success(['status' => $status]);
        });
    }
}
