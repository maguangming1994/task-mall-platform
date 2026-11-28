<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Store\Services\StoreReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreReviewController extends Controller
{
    public function store(Request $request, StoreReviewService $service): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'string', 'size:26'],
            'order_item_id' => ['required', 'string', 'size:26'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'content' => ['nullable', 'string', 'max:1000'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['string', 'max:2048'],
            'is_anonymous' => ['nullable', 'boolean'],
        ]);
        $review = $service->create($request->user(), $data);

        return ApiResponse::success($service->present($review), 201, '评价已发布。');
    }

    public function upload(Request $request, MediaStorageService $storage): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp']]);
        $asset = $storage->upload($request->file('file'), $request->user());

        return ApiResponse::success($storage->presentAsset($asset), 201);
    }
}
