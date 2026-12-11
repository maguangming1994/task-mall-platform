<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Task\Services\PublisherDepositService;
use App\Modules\Task\Services\TalentPublisherApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserTalentPublisherController extends Controller
{
    public function show(Request $request, TalentPublisherApplicationService $applications, PublisherDepositService $deposits): JsonResponse
    {
        /** @var User $user */ $user = $request->user();

        return ApiResponse::success([
            ...$applications->present($user),
            'deposit_account' => $deposits->present($user),
        ]);
    }

    public function store(Request $request, TalentPublisherApplicationService $applications): JsonResponse
    {
        $data = $request->validate([
            'applicant_type' => ['required', 'in:individual,mcn'],
            'organization_name' => ['required_if:applicant_type,mcn', 'nullable', 'string', 'max:120'],
            'organization_code' => ['required_if:applicant_type,mcn', 'nullable', 'string', 'size:18'],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'regex:/^1[3-9]\d{9}$/'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [
            'applicant_type.required' => '请选择入驻主体类型。',
            'organization_name.required_if' => 'MCN 机构必须填写机构名称。',
            'organization_code.required_if' => 'MCN 机构必须填写统一社会信用代码。',
            'organization_code.size' => '统一社会信用代码为 18 位。',
            'contact_phone.regex' => '请填写有效的联系电话。',
        ]);
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 128) {
            $key = (string) Str::ulid();
        }
        $application = $applications->apply($request->user(), $data, $key);

        return ApiResponse::success([
            'id' => $application->public_id,
            'status' => $application->status,
            'applicant_type' => $application->applicant_type,
        ], 201);
    }
}
