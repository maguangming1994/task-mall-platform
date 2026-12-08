<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Services\StoreBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminStoreImportController extends Controller
{
    public function template(StoreBulkImportService $imports): Response
    {
        $content = $imports->template();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="store-bulk-import-template.xlsx"',
            'Content-Length' => strlen($content),
        ]);
    }

    public function import(Request $request, StoreBulkImportService $imports): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:8192'],
        ]);
        $result = $imports->import($request->file('file'), (int) $request->user()->id);

        return ApiResponse::success($result, 200, "已创建 {$result['created_count']} 家门店，失败 {$result['failed_count']} 行。");
    }
}
