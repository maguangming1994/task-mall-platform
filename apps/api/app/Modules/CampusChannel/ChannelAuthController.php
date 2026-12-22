<?php

namespace App\Modules\CampusChannel;

use App\Common\Support\ApiResponse;
use App\Models\User;
use App\Modules\Auth\Exceptions\AuthException;
use App\Modules\Auth\Exceptions\PhoneVerificationRateLimitedException;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\IdentityHasher;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Auth\Services\WechatIdentityProvider;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ChannelAuthController
{
    public function __construct(private ChannelSessions $sessions, private IdentityHasher $hasher) {}

    private function channel(Request $request, bool $lock = false): object
    {
        $settings = DB::table('campus_channel_settings')->useWritePdo()->where('id', 1);
        $settings = ($lock ? $settings->lockForUpdate() : $settings)->first();
        abort_unless($settings?->enabled, 503, '分校入口维护中');
        $appid = $request->header('X-App-Id');
        abort_unless(is_string($appid) && preg_match('/^wx[a-f0-9]{16}$/D', $appid), 400);
        $channel = DB::table('campus_channels as ch')->useWritePdo()->join('campuses as c', 'c.id', 'ch.campus_id')
            ->where('ch.appid', $appid)->where('c.status', 'active')
            ->first(['ch.*', 'c.public_id as campus_public_id']);
        abort_unless($channel, 404);
        abort_unless($channel->enabled, 503);
        abort_if($request->hasHeader('X-Campus-Id') && $request->header('X-Campus-Id') !== $channel->campus_public_id, 403);
        // Identity resolution is global. User's admin_campus scope would hide a member's other school.
        $request->attributes->set('channel_campus_id', $channel->campus_id);
        $channel->version = $settings->version;

        return $channel;
    }

    private function conflict(object $channel): JsonResponse
    {
        Log::warning('campus_channel.identity_conflict', ['channel' => $channel->public_id, 'request_id' => ApiResponse::requestId()]);

        return ApiResponse::error('CHANNEL_IDENTITY_CONFLICT', '身份存在冲突，请联系客服核验', 409);
    }

    public function login(Request $request, WechatIdentityProvider $wechat): JsonResponse
    {
        $candidate = $this->channel($request);
        abort_if($request->bearerToken() !== null, 401);
        $code = $request->validate(['code' => 'required|string|max:256'])['code'];
        try {
            $external = $wechat->exchangeMiniCode($code, ['app_id' => $candidate->appid,
                'app_secret' => Crypt::decryptString($candidate->secret_ciphertext), 'timeout_seconds' => 5]);
        } catch (AuthException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (\Throwable) {
            return ApiResponse::error('CHANNEL_EXCHANGE_FAILED', '渠道授权暂不可用', 503);
        }
        abort_if(blank($external['openid']), 401);

        return DB::transaction(function () use ($request, $candidate, $external) {
            // Serialize short identity writes across schools, never the network exchange.
            $channel = $this->channel($request, true);
            abort_if($channel->version !== $candidate->version, 409, '配置已更新，请重新登录');
            $openid = $this->hasher->hash($channel->appid.':'.$external['openid']);
            $match = ['channel_id' => $channel->id, 'openid_hash' => $openid];
            $identity = DB::table('campus_channel_identities')->where($match)->first();
            $trusted = config('campus_channel.verified_appids', []);
            $union = in_array($channel->appid, $trusted, true) && filled($external['unionid'])
                ? $this->hasher->hash($external['unionid']) : null;
            $userId = $identity?->user_id;
            if ($union) {
                if ($identity?->union_hash && ! hash_equals($identity->union_hash, $union)) {
                    return $this->conflict($channel);
                }
                $owners = DB::table('campus_channel_identities as i')->join('campus_channels as ch', 'i.channel_id', 'ch.id')
                    ->whereIn('ch.appid', $trusted)->where('i.union_hash', $union)->whereNotNull('i.user_id')->pluck('i.user_id');
                $legacy = UserIdentity::whereIn('provider', UserIdentity::WECHAT_PROVIDERS)->where('union_id', $union)
                    ->whereIn('metadata->app_id_hash', array_map(fn ($id) => hash('sha256', $id), $trusted))->pluck('user_id');
                $owners = $owners->merge($legacy)->push($userId)->filter()->unique();
                if ($owners->count() > 1) {
                    return $this->conflict($channel);
                }
                $userId = $owners->first();
            }
            if ($userId) {
                $user = User::whereKey($userId)->lockForUpdate()->first();
                abort_unless($user && $user->status === 'active' && $user->phone_verified_at, 403);
                if (DB::table('campus_channel_identities')->where('channel_id', $channel->id)
                    ->where('user_id', $userId)->where('openid_hash', '!=', $openid)->exists()) {
                    return $this->conflict($channel);
                }
            }
            if ($identity && ! $identity->user_id && $userId) {
                DB::table('campus_channel_sessions')->where('identity_id', $identity->id)->delete();
            }
            DB::table('campus_channel_identities')->updateOrInsert($match, [
                'user_id' => $userId, 'union_hash' => $union ?? $identity?->union_hash,
                'openid_ciphertext' => Crypt::encryptString($external['openid']),
                'created_at' => $identity->created_at ?? now(), 'updated_at' => now(),
            ]);
            $identity = DB::table('campus_channel_identities')->where($match)->first();

            return ApiResponse::success($this->sessions->issue($identity));
        });
    }

    public function session(Request $request, string $action): JsonResponse
    {
        if ($action === 'refresh') {
            abort_if($request->bearerToken() !== null, 401);
        }

        return DB::transaction(function () use ($request, $action) {
            $channel = $this->channel($request, true);
            $identity = $this->sessions->resolve($request, $channel, $action === 'refresh');
            if ($action === 'refresh' || $action === 'logout') {
                $this->sessions->revoke($request);

                return ApiResponse::success($action === 'refresh' ? $this->sessions->issue($identity) : null);
            }
            if ($action === 'phone') {
                return $this->bind($request, $channel, $identity);
            }

            return app(ChannelMembership::class)->handle($channel, $identity, $action);
        });
    }

    private function smsScope(Request $request): string
    {
        return 'campus-channel:'.$request->attributes->get('channel_session_id');
    }

    public function sendCode(Request $request, PhoneVerificationService $phones): JsonResponse
    {
        $channel = $this->channel($request);
        $identity = $this->sessions->resolve($request, $channel);
        abort_if($identity->user_id, 409);
        $phone = $request->validate(['phone' => ['required', 'string', 'regex:/^1[3-9][0-9]{9}$/D']])['phone'];
        $device = $request->header('X-Device-Id');
        abort_unless(filled($device) && strlen($device) <= 100, 422);
        try {
            $phones->issue($phone, 'bind_phone', $device, $this->smsScope($request));
        } catch (PhoneVerificationRateLimitedException $e) {
            return ApiResponse::error('PHONE_VERIFICATION_RATE_LIMITED', '请稍后再试', 429);
        } catch (\RuntimeException) {
            return ApiResponse::error('PHONE_VERIFICATION_PROVIDER_UNAVAILABLE', '短信服务暂不可用', 503);
        }

        return ApiResponse::success(null, 202);
    }

    private function bind(Request $request, object $channel, object $identity): JsonResponse
    {
        abort_if($identity->user_id, 409);
        $data = $request->validate(['phone' => ['required', 'string', 'regex:/^1[3-9][0-9]{9}$/D'],
            'code' => 'required|string|digits:6', 'confirm_link' => 'accepted']);
        $phones = app(PhoneVerificationService::class);
        $device = $request->header('X-Device-Id');
        abort_unless(filled($device) && $phones->verify($data['phone'], 'bind_phone', $data['code'], $device, $this->smsScope($request)), 422, '请核对验证码');
        $hash = $phones->phoneHash($data['phone']);
        $user = User::where('phone_hash', $hash)->lockForUpdate()->first();
        $phoneOwner = UserIdentity::where('provider', 'phone')->where('provider_user_id', $hash)->value('user_id');
        if (($phoneOwner && $phoneOwner !== $user?->id) || ($user && (! $user->phone_verified_at || $user->status !== 'active'))) {
            return $this->conflict($channel);
        }
        if ($identity->union_hash) {
            $other = DB::table('campus_channel_identities')->where('union_hash', $identity->union_hash)
                ->whereNotNull('user_id')->pluck('user_id');
            $legacy = UserIdentity::where('union_id', $identity->union_hash)->pluck('user_id');
            if ($other->merge($legacy)->contains(fn ($id) => $id !== $user?->id)) {
                return $this->conflict($channel);
            }
            if ($user && UserIdentity::where('user_id', $user->id)->whereIn('provider', UserIdentity::WECHAT_PROVIDERS)
                ->where('union_id', '!=', $identity->union_hash)->exists()) {
                return $this->conflict($channel);
            }
        }
        if (! $user) {
            abort_unless(app(SystemSettingService::class)->read('accounts.self_registration_enabled')['value'], 403);
            $user = User::create(['nickname' => '微信用户'.substr($identity->openid_hash, 0, 6),
                'status' => 'active', 'phone' => $data['phone'], 'phone_hash' => $hash, 'phone_verified_at' => now()]);
            UserIdentity::create(['user_id' => $user->id, 'provider' => 'phone', 'provider_user_id' => $hash,
                'metadata' => ['source' => 'channel_sms'], 'last_login_at' => now()]);
        } elseif (DB::table('campus_channel_identities')->where('user_id', $user->id)
            ->where(function ($q) use ($channel, $identity) {
                $q->where('channel_id', $channel->id);
                if ($identity->union_hash) {
                    $q->orWhere('union_hash', '!=', $identity->union_hash);
                }
            })->exists()) {
            return $this->conflict($channel);
        }
        DB::table('campus_channel_sessions')->where('identity_id', $identity->id)->delete();
        DB::table('campus_channel_identities')->where('id', $identity->id)->update(['user_id' => $user->id, 'updated_at' => now()]);
        $identity->user_id = $user->id;

        return ApiResponse::success($this->sessions->issue($identity));
    }
}
