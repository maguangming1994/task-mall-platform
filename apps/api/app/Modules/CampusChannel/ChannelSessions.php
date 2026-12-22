<?php

namespace App\Modules\CampusChannel;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ChannelSessions
{
    public function resolveForRequest(Request $request): ?object
    {
        $token = $request->bearerToken();
        $appid = $request->header('X-App-Id');
        if (! is_string($token) || ! str_starts_with($token, 'cc1_')
            || ! is_string($appid) || ! preg_match('/^wx[a-f0-9]{16}$/D', $appid)) {
            return null;
        }
        $channel = DB::table('campus_channels')->where('appid', $appid)->where('enabled', true)->first();
        if (! $channel || ! DB::table('campus_channel_settings')->where('id', 1)->where('enabled', true)->exists()) {
            return null;
        }
        $session = DB::table('campus_channel_sessions as s')
            ->join('campus_channel_identities as i', 'i.id', 's.identity_id')
            ->where('s.access_hash', hash('sha256', $token))->where('i.channel_id', $channel->id)
            ->where('s.access_until', '>', now())->where('s.expires_at', '>', now())
            ->first(['s.id as session_id', 'i.id as identity_id', 'i.user_id', 'i.channel_id']);
        if (! $session) {
            return null;
        }
        $session->campus_id = $channel->campus_id;
        $request->attributes->set('channel_session_id', $session->session_id);
        $request->attributes->set('channel_identity_id', $session->identity_id);
        $request->attributes->set('channel_id', $channel->id);
        $request->attributes->set('channel_campus_id', $channel->campus_id);

        return $session;
    }

    public function issue(object $identity): array
    {
        $access = 'cc1_'.bin2hex(random_bytes(32));
        $refresh = 'ccr1_'.bin2hex(random_bytes(32));
        $until = now()->addMinutes(15);
        DB::table('campus_channel_sessions')->insert([
            'identity_id' => $identity->id,
            'access_hash' => hash('sha256', $access),
            'refresh_hash' => hash('sha256', $refresh),
            'access_until' => $until,
            'expires_at' => $identity->user_id ? now()->addDays(7) : $until,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => 900,
            'restricted' => $identity->user_id === null];
    }

    public function resolve(Request $request, object $channel, bool $refresh = false): object
    {
        $token = $refresh ? $request->input('refresh_token') : $request->bearerToken();
        abort_unless(is_string($token) && str_starts_with($token, $refresh ? 'ccr1_' : 'cc1_'), 401);
        $session = DB::table('campus_channel_sessions')
            ->where($refresh ? 'refresh_hash' : 'access_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->when(! $refresh, fn ($q) => $q->where('access_until', '>', now()))
            ->lockForUpdate()->first();
        abort_unless($session, 401);
        $identity = DB::table('campus_channel_identities')->where('id', $session->identity_id)
            ->where('channel_id', $channel->id)->lockForUpdate()->first();
        abort_unless($identity, 401);
        if ($identity->user_id) {
            $user = User::whereKey($identity->user_id)->lockForUpdate()->first();
            abort_unless($user && $user->status === 'active' && $user->phone_verified_at, 403);
        }
        $request->attributes->set('channel_session_id', $session->id);

        return $identity;
    }

    public function revoke(Request $request): void
    {
        DB::table('campus_channel_sessions')->where('id', $request->attributes->get('channel_session_id'))->delete();
    }
}
