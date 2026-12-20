<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentApplicationService;
use App\Modules\Talent\Services\TalentDictionaryService;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Talent\Services\TalentProfileChangeService;
use App\Modules\Talent\Services\TalentQueryService;
use App\Modules\Talent\Services\TalentSelfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TalentApplicationController extends Controller
{
    public function __construct(
        private readonly TalentApplicationService $applications,
        private readonly TalentDictionaryService $dictionary,
        private readonly TalentQueryService $queries,
        private readonly TalentSelfService $self,
        private readonly TalentProfileChangeService $changes,
        private readonly TalentLevelService $levels,
    ) {}

    public function meta(): JsonResponse
    {
        return ApiResponse::success([
            'platforms' => $this->dictionary->platforms(),
            'types' => $this->dictionary->types(),
            'task_categories' => $this->dictionary->taskCategories(),
            'levels' => $this->levels->levelsPayload(),
            'genders' => [
                ['value' => 'female', 'label' => '女'],
                ['value' => 'male', 'label' => '男'],
                ['value' => 'unknown', 'label' => '保密'],
                ['value' => 'org', 'label' => '机构'],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $items = $this->applications->mine($request->user());

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $platformCodes = $this->dictionary->platformCodes();
        $typeCodes = $this->dictionary->typeCodes();

        $data = $request->validate([
            'primary_platform_code' => ['required', 'string', Rule::in($platformCodes)],
            'nickname' => ['required', 'string', 'max:80'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'unknown', 'org'])],
            'talent_types' => ['required', 'array', 'min:1', 'max:15'],
            'talent_types.*' => ['string', Rule::in($typeCodes)],
            'wechat' => ['required', 'string', 'min:2', 'max:64'],
            'phone' => ['required', 'regex:/^1[3-9]\d{9}$/'],
            'phone_verification_code' => ['required', 'string', 'min:4', 'max:10'],
            'intro' => ['nullable', 'string', 'max:500'],
            'materials' => ['nullable', 'array', 'max:10'],
            'materials.*' => ['string', 'max:500'],
            'accounts' => ['required', 'array', 'min:1', 'max:10'],
            'accounts.*.platform_code' => ['required', 'string', Rule::in($platformCodes)],
            'accounts.*.account_nickname' => ['nullable', 'string', 'max:80'],
            'accounts.*.account_id' => ['required', 'string', 'max:100'],
            'accounts.*.homepage_url' => ['nullable', 'url', 'max:500'],
            'accounts.*.follower_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'accounts.*.like_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'accounts.*.collect_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
        ], [
            'phone.regex' => '请填写有效的手机号。',
            'phone_verification_code.required' => '请先获取并填写手机验证码。',
        ]);

        $application = $this->applications->apply($request->user(), $data);

        return ApiResponse::success([
            'application' => $this->applications->present($application),
        ], 201);
    }

    public function requestReauthorization(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            $profile = TalentProfile::query()->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($profile->claimStatus() !== 'authorization_invalid') {
                throw ValidationException::withMessages(['profile' => '当前状态无法提交重新授权核验。']);
            }
            if (! $profile->reauthorization_requested_at) {
                $profile->forceFill(['reauthorization_requested_at' => now()])->save();
            }
        });

        return $this->center($request);
    }

    public function center(Request $request): JsonResponse
    {
        return ApiResponse::success($this->queries->talentCenter($request->user()));
    }

    /** 达人资料变更记录：让用户能看到待复核进度与驳回原因。 */
    public function profileChangeRequests(Request $request): JsonResponse
    {
        return ApiResponse::success($this->changes->historyFor($request->user()));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:80'],
            'gender' => ['sometimes', Rule::in(['male', 'female', 'unknown', 'org'])],
            'intro' => ['nullable', 'string', 'max:500'],
            'avatar_url' => ['nullable', 'url', 'max:500'],
            'wechat' => ['nullable', 'string', 'min:2', 'max:64'],
            'phone' => ['nullable', 'regex:/^1[3-9]\d{9}$/'],
            // 变更手机号需携带新号码的短信验证码（场景 talent_profile_change），由服务层校验。
            'phone_verification_code' => ['nullable', 'string', 'min:4', 'max:10'],
        ], [
            'phone.regex' => '请填写有效的手机号。',
        ]);

        $result = $this->self->updateProfile($request->user(), $data);

        return ApiResponse::success([
            'profile' => $this->queries->presentProfile($result['profile'], true),
            // 非空表示关键字段变更已转入平台复核，前端应提示「待复核」而非已生效。
            'change_request' => $result['change_request'] === null ? null : $this->changes->present($result['change_request']),
        ]);
    }

    public function withdraw(Request $request, TalentApplication $application): JsonResponse
    {
        $withdrawn = $this->applications->withdraw($request->user(), $application);

        return ApiResponse::success([
            'application' => $this->applications->present($withdrawn),
        ]);
    }

    public function storeAccount(Request $request): JsonResponse
    {
        $data = $request->validate($this->accountRules(true));

        $this->self->addAccount($request->user(), $data);

        return ApiResponse::success([
            'center' => $this->queries->talentCenter($request->user()),
        ], 201);
    }

    public function updateAccount(Request $request, TalentAccount $account): JsonResponse
    {
        $data = $request->validate($this->accountRules(false));

        $this->self->updateAccount($request->user(), $account, $data);

        return ApiResponse::success([
            'center' => $this->queries->talentCenter($request->user()),
        ]);
    }

    public function destroyAccount(Request $request, TalentAccount $account): JsonResponse
    {
        $this->self->deleteAccount($request->user(), $account);

        return ApiResponse::success([
            'center' => $this->queries->talentCenter($request->user()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function accountRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $platformCodes = $this->dictionary->platformCodes();

        return [
            'platform_code' => [$required, 'string', Rule::in($platformCodes)],
            'account_id' => [$required, 'string', 'max:100'],
            'account_nickname' => ['nullable', 'string', 'max:80'],
            'homepage_url' => ['nullable', 'url', 'max:500'],
            'follower_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'like_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'collect_count' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }
}
