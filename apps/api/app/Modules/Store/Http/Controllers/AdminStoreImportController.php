<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Store\Services\StoreBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminStoreImportController extends Controller
{
    public function template(Request $request, StoreBulkImportService $imports): Response
    {
        // 支持 format=csv 下载 CSV 模板（仅表头与示例行），默认仍为多工作表 XLSX。
        if ($request->query('format') === 'csv') {
            $content = $imports->templateCsv();

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="store-bulk-import-template.csv"',
                'Content-Length' => strlen($content),
            ]);
        }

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
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:8192'],
        ]);
        $admin = $request->user();
        $campusScope = null;
        if ($admin instanceof AdminUser && RequirePlatformAdmin::isCampusAgent($admin)) {
            // 校区/区域代理：仅允许在自身管理范围内建店，未填校区时默认当前校区
            $campusScope = [
                'allowed_campus_ids' => $admin->campuses()->pluck('campuses.id')
                    ->merge((array) $request->attributes->get('regional_campus_scope_ids', []))
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
                'default_campus_id' => (int) $request->attributes->get('campus_database_id'),
            ];
        }
        $result = $imports->import($request->file('file'), (int) $admin->id, $campusScope);

        return ApiResponse::success($result, 200, "已创建 {$result['created_count']} 家门店，失败 {$result['failed_count']} 行。");
    }
}
