<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Identity\Services\UserIdentityVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UserIdentityVerificationController extends Controller
{
    public function show(Request $request, UserIdentityVerificationService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($service->status($user));
    }

    public function store(Request $request, UserIdentityVerificationService $service, PhoneVerificationService $phones): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'min:2', 'max:64', 'not_regex:/[<>{}\r\n]/'],
            'identity_number' => ['required', 'string', 'size:18'],
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
            'phone_verification_code' => ['required', 'string', 'min:4', 'max:10'],
            'personal_information_consent' => ['required', 'accepted'],
        ]);
        /** @var User $user */
        $user = $request->user();
        // 提交前必须通过短信验证码校验，避免使用他人手机号完成实名认证。
        if (! $phones->check($data['phone'], 'identity_verification', $data['phone_verification_code'])) {
            throw ValidationException::withMessages([
                'phone_verification_code' => ['手机验证码无效或已过期，请重新获取。'],
            ]);
        }
        try {
            $result = $service->verify($user, $data['real_name'], $data['identity_number']);
        } catch (RuntimeException) {
            // 服务商异常时保留验证码，恢复后用户可直接重试，无需重新发送短信。
            return ApiResponse::error('IDENTITY_PROVIDER_UNAVAILABLE', '实名认证服务暂时不可用，请稍后重试。', 503);
        }
        $phones->consume($data['phone'], 'identity_verification');

        $message = match ($result['status']) {
            'verified' => '实名认证已通过。',
            'pending' => '实名认证资料已提交审核。',
            default => '姓名与身份证号未能通过核验。',
        };

        return ApiResponse::success($result, 200, $message);
    }
}
