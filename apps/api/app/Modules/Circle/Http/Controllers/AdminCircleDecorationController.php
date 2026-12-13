<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Services\CircleDecorationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 后台圈子装修：按圈子独立配置圈首页与一级页面。
 */
class AdminCircleDecorationController extends Controller
{
    public function __construct(private readonly CircleDecorationService $decorations) {}

    public function show(Circle $circle): JsonResponse
    {
        return ApiResponse::success($this->payload($circle));
    }

    public function update(Request $request, Circle $circle): JsonResponse
    {
        $data = $request->validate([
            'pages' => ['sometimes', 'array'],
            'enabled' => ['sometimes', 'array'],
        ]);

        $this->decorations->save(
            $circle,
            is_array($data['pages'] ?? null) ? $data['pages'] : [],
            is_array($data['enabled'] ?? null) ? $data['enabled'] : [],
            $request->user()?->id,
        );

        return ApiResponse::success($this->payload($circle));
    }

    public function destroy(Circle $circle): JsonResponse
    {
        $this->decorations->reset($circle);

        return ApiResponse::success($this->payload($circle));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Circle $circle): array
    {
        $overview = $this->decorations->overview($circle);

        return [
            'circle_id' => $circle->public_id,
            'pages' => $overview['pages'],
            'enabled' => $overview['enabled'],
            'page_types' => $this->decorations->pageTypes(),
        ];
    }
}
