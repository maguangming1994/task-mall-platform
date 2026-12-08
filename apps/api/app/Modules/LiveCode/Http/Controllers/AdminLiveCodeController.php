<?php

namespace App\Modules\LiveCode\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\LiveCode\Models\LiveCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminLiveCodeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::in([LiveCode::STATUS_ACTIVE, LiveCode::STATUS_DISABLED])],
        ]);

        $query = LiveCode::query()->latest('id');
        if (! empty($data['keyword'])) {
            $query->where('title', 'like', '%'.$data['keyword'].'%');
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        return ApiResponse::success([
            'items' => $query->get()->map(fn (LiveCode $code) => $this->present($code))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:60'],
            'qr_image_url' => ['required', 'string', 'max:500'],
            'status' => ['nullable', Rule::in([LiveCode::STATUS_ACTIVE, LiveCode::STATUS_DISABLED])],
        ]);

        $code = LiveCode::query()->create([
            'title' => $data['title'],
            'qr_image_url' => $data['qr_image_url'],
            'status' => $data['status'] ?? LiveCode::STATUS_ACTIVE,
            'created_by' => $request->user()?->id,
        ]);

        return ApiResponse::success(['live_code' => $this->present($code)], 201);
    }

    public function update(Request $request, LiveCode $liveCode): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:2', 'max:60'],
            'qr_image_url' => ['sometimes', 'string', 'max:500'],
            'status' => ['sometimes', Rule::in([LiveCode::STATUS_ACTIVE, LiveCode::STATUS_DISABLED])],
        ]);

        $liveCode->update($data);

        return ApiResponse::success(['live_code' => $this->present($liveCode)]);
    }

    public function destroy(LiveCode $liveCode): JsonResponse
    {
        $liveCode->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function present(LiveCode $code): array
    {
        return [
            'id' => $code->public_id,
            'title' => $code->title,
            'qr_image_url' => $code->qr_image_url,
            'status' => $code->status,
            'scan_count' => (int) $code->scan_count,
            'minicode_url' => $this->baseUrl().'/api/v1/live-codes/'.$code->public_id.'/minicode',
            'page_url' => $this->h5Url($code),
            'created_at' => $code->created_at?->toIso8601String(),
            'updated_at' => $code->updated_at?->toIso8601String(),
        ];
    }

    private function h5Url(LiveCode $code): string
    {
        return $this->baseUrl().'/#/pages/live-code/index?scene='.rawurlencode($code->public_id);
    }

    private function baseUrl(): string
    {
        $h5Base = rtrim((string) config('app.user_h5_url'), '/');

        return $h5Base !== '' ? $h5Base : rtrim((string) config('app.url'), '/');
    }
}
