<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Auth\Exceptions\PhoneVerificationRateLimitedException;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Auth\Services\SmsProviderSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PhoneVerificationController extends Controller
{
    public function store(Request $request, PhoneVerificationService $verification): JsonResponse
    {
        $data = validator([
            ...$request->all(),
            'client_platform' => $request->header('X-Client-Platform'),
            'device_id' => $request->header('X-Device-Id'),
        ], [
            'phone' => ['required', 'string', 'max:32'],
            'purpose' => ['required', Rule::in(SmsProviderSettingsService::PURPOSES)],
            'client_platform' => ['required', 'in:wechat-mini,h5-wechat,h5-browser'],
            'device_id' => ['required', 'string', 'max:100'],
        ])->validate();

        $phone = $this->normalizePhone($data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => '仅支持中国大陆手机号。']);
        }

        try {
            $verification->issue($phone, $data['purpose'], $data['device_id']);
        } catch (PhoneVerificationRateLimitedException $exception) {
            return ApiResponse::error(
                'PHONE_VERIFICATION_RATE_LIMITED',
                '验证码发送过于频繁，请稍后再试。',
                429,
                ['retry_after_seconds' => $exception->retryAfterSeconds],
            );
        } catch (RuntimeException) {
            return ApiResponse::error(
                'PHONE_VERIFICATION_PROVIDER_UNAVAILABLE',
                '验证码服务暂不可用。',
                503,
            );
        }

        return ApiResponse::success(null, 202, '验证码已发送，请注意查收。');
    }

    private function normalizePhone(string $phone): ?string
    {
        $normalized = preg_replace('/[^0-9+]/', '', $phone) ?? '';
        if (str_starts_with($normalized, '+86')) {
            $normalized = substr($normalized, 3);
        } elseif (str_starts_with($normalized, '0086')) {
            $normalized = substr($normalized, 4);
        } elseif (str_starts_with($normalized, '86') && strlen($normalized) === 13) {
            $normalized = substr($normalized, 2);
        }

        return preg_match('/^1[3-9][0-9]{9}$/', $normalized) === 1 ? $normalized : null;
    }
}
