<?php

namespace App\Modules\CampusChannel;

use App\Common\Support\ApiResponse;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ChannelController
{
    // Public branding only. AppID does not authorize any membership or transaction.
    public function preview(Request $request, CampusChannelSwitch $switch): JsonResponse
    {
        if (! $switch->enabled()) {
            return ApiResponse::error('CAMPUS_CHANNEL_DISABLED', '分校入口维护中', 503);
        }
        $app = $request->header('X-App-Id');
        if (! is_string($app) || ! preg_match('/^wx[a-f0-9]{16}$/D', $app)) {
            return ApiResponse::error('APP_ID_REQUIRED', '请提供有效的 AppID', 400);
        }
        $channel = DB::table('campus_channels as ch')->useWritePdo()
            ->join('campuses as c', 'c.id', '=', 'ch.campus_id')
            ->where('ch.appid', $app)->where('c.status', 'active')
            ->first(['ch.enabled', 'ch.name', 'c.public_id as campus_id']);
        if (! $channel) {
            return ApiResponse::error('CHANNEL_UNKNOWN', '渠道不存在', 404);
        }
        if (! $channel->enabled) {
            return ApiResponse::error('CHANNEL_PAUSED', '该校渠道已暂停', 503);
        }
        if ($request->hasHeader('X-Campus-Id') && $request->header('X-Campus-Id') !== $channel->campus_id) {
            return ApiResponse::error('CHANNEL_MISMATCH', '校区不匹配', 403);
        }

        return ApiResponse::success((array) $channel);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()->roles()->where('code', 'super_admin')->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize($request);

        return DB::transaction(function () {
            $settings = DB::table('campus_channel_settings')->where('id', 1)->sharedLock()->first();
            abort_unless($settings, 503);

            return ApiResponse::success([
                'enabled' => (bool) $settings->enabled, 'version' => $settings->version,
                'campuses' => DB::table('campuses')->where('status', 'active')->orderBy('name')->get(['public_id as id', 'name']),
                'channels' => DB::table('campus_channels as ch')->join('campuses as c', 'c.id', '=', 'ch.campus_id')
                    ->orderBy('ch.id')->get(['ch.public_id as id', 'ch.name', 'ch.appid', 'ch.enabled',
                        'c.public_id as campus_id', 'c.name as campus_name', 'c.status as campus_status']),
            ]);
        });
    }

    public function change(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'action' => ['required', 'in:switch,create,update'],
            'version' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:2', 'max:200'],
            'enabled' => ['required', 'boolean'],
            'id' => ['required_if:action,update', 'ulid'],
            'campus_id' => ['required_if:action,create', 'ulid'],
            'appid' => ['required_if:action,create', 'regex:/^wx[a-f0-9]{16}$/D'],
            'name' => ['required_unless:action,switch', 'string', 'max:60'],
            'secret' => ['required_if:action,create', 'nullable', 'string', 'regex:/^[A-Za-z0-9]{32}$/D'],
        ]);
        $admin = $request->user();
        ksort($data);
        $hash = hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($data, $admin, $hash, $audit) {
            $settings = DB::table('campus_channel_settings')->where('id', 1)->lockForUpdate()->first();
            abort_unless($settings, 503);
            $key = ['admin_id' => $admin->id, 'request_key' => $data['request_key']];
            $prior = DB::table('campus_channel_events')->where($key)->first();
            if ($prior) {
                abort_unless(hash_equals($prior->fingerprint, $hash), 409, '请求编号已被使用');

                return ApiResponse::success(['version' => $prior->version]);
            }
            if ((int) $data['version'] !== (int) $settings->version) {
                return ApiResponse::error('CHANNEL_STALE', '配置已变更，请刷新后重试', 409);
            }
            $version = $settings->version + 1;
            $enabled = (bool) $data['enabled'];
            $action = $data['action'];
            $changes = ['updated_by_admin_id' => $admin->id, 'updated_at' => now(), 'version' => $version];
            $id = 'platform';
            $before = ['enabled' => (bool) $settings->enabled];
            $after = ['enabled' => $enabled, 'version' => $version];
            if ($action === 'switch') {
                $changes['enabled'] = $enabled;
            } else {
                $create = $action === 'create';
                $current = $create ? null : DB::table('campus_channels')->where('public_id', $data['id'])->firstOrFail();
                $id = $current->public_id ?? (string) Str::ulid();
                $campus = DB::table('campuses')->when($create,
                    fn ($q) => $q->where('public_id', $data['campus_id']),
                    fn ($q) => $q->where('id', $current->campus_id))->firstOrFail();
                if ($enabled && (! $settings->enabled || $campus->status !== 'active')) {
                    throw ValidationException::withMessages(['enabled' => '请先开启总开关并确认学校可用']);
                }
                $appid = $current->appid ?? $data['appid'];
                if (($create || $enabled) && $appid === app(WechatProviderSettingsService::class)->effective('mini')['app_id']) {
                    throw ValidationException::withMessages(['appid' => '旧小程序 AppID 不可用作分校渠道']);
                }
                $values = ['name' => $data['name'], 'enabled' => $enabled, 'updated_at' => now()];
                if (! empty($data['secret'])) {
                    $values['secret_ciphertext'] = Crypt::encryptString($data['secret']);
                }
                $before = $current ? ['name' => $current->name, 'enabled' => (bool) $current->enabled] : null;
                $after += ['name' => $data['name'], 'campus_id' => $campus->public_id,
                    'appid' => $appid, 'secret_changed' => isset($values['secret_ciphertext'])];
                if ($create) {
                    if (DB::table('campus_channels')->where('appid', $appid)->orWhere('campus_id', $campus->id)->exists()) {
                        return ApiResponse::error('CHANNEL_DUPLICATE', '该学校或 AppID 已配置', 409);
                    }
                    DB::table('campus_channels')->insert($values + ['public_id' => $id, 'campus_id' => $campus->id,
                        'appid' => $appid, 'created_at' => now()]);
                } else {
                    DB::table('campus_channels')->where('public_id', $id)->update($values);
                }
            }
            DB::table('campus_channel_settings')->where('id', 1)->update($changes);
            if ($action === 'switch' && ! $enabled) {
                DB::table('campus_channel_sessions')->delete();
            } elseif ($action === 'update' && (! $enabled || isset($values['secret_ciphertext']))) {
                DB::table('campus_channel_sessions')->whereIn('identity_id',
                    DB::table('campus_channel_identities')->select('id')->where('channel_id', $current->id)
                )->delete();
            }
            DB::table('campus_channel_events')->insert($key + ['fingerprint' => $hash, 'version' => $version, 'created_at' => now()]);
            $audit->record($admin, 'campus_channel.'.$action, 'campus_channel', $id, $before, $after, $data['reason']);

            return ApiResponse::success(['version' => $version]);
        });
    }
}
