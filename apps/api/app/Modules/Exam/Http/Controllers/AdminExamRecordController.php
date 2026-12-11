<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Services\ExamAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminExamRecordController extends Controller
{
    public function attempts(Request $request, ExamAdminService $service): JsonResponse
    {
        $filters = $this->validatedFilters($request);

        return ApiResponse::success($service->attempts($filters, $this->campusScopeIds($request)));
    }

    public function show(Request $request, ExamAttempt $attempt, ExamAdminService $service): JsonResponse
    {
        $this->assertAccessible($request, $attempt);

        return ApiResponse::success($service->attemptDetail($attempt));
    }

    public function export(Request $request, ExamAdminService $service): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $filters['page'] = 1;
        $filters['page_size'] = 100;
        $scope = $this->campusScopeIds($request);

        $rows = [];
        // 最多 1000 页（10 万条）作为防死循环保护，正常数据量会自然结束。
        for ($page = 1; $page <= 1000; $page++) {
            $result = $service->attempts([...$filters, 'page' => $page], $scope);
            $rows = [...$rows, ...$result['items']];
            if (count($result['items']) < 100) {
                break;
            }
        }

        $filename = 'exam-attempts-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['用户', '手机号', '试卷', '考核规则', '状态', '得分', '得分点', '总分', '开始时间', '交卷时间']);
            foreach ($rows as $row) {
                fputcsv($output, array_map(
                    fn ($value): string => $this->safeCsv((string) ($value ?? '')),
                    [
                        $row['user']['nickname'] ?? '',
                        $row['user']['phone'] ?? '',
                        $row['paper'] ?? '',
                        $row['requirement'] ?? '',
                        $row['status'] ?? '',
                        $row['score'] ?? '',
                        $row['earned_points'] ?? '',
                        $row['total_points'] ?? '',
                        $row['started_at'] ?? '',
                        $row['submitted_at'] ?? '',
                    ],
                ));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function qualifications(Request $request, ExamAdminService $service): JsonResponse
    {
        $filters = $request->validate([
            'category' => ['sometimes', 'string', 'max:32'],
        ]);

        return ApiResponse::success($service->qualifications($filters, $this->campusScopeIds($request)));
    }

    /** @return array<string, mixed> */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'paper_id' => ['sometimes', 'string', 'size:26'],
            'status' => ['sometimes', 'in:in_progress,passed,failed,expired'],
            'keyword' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /** @return array<int, int>|null */
    private function campusScopeIds(Request $request): ?array
    {
        $regional = $request->attributes->get('regional_campus_scope_ids');
        if (is_array($regional)) {
            return array_map('intval', $regional);
        }
        $campusId = $request->attributes->get('campus_database_id');
        if ($request->attributes->get('campus_context_strict') === true && is_int($campusId)) {
            return [$campusId];
        }

        return null;
    }

    private function assertAccessible(Request $request, ExamAttempt $attempt): void
    {
        $scope = $this->campusScopeIds($request);
        if ($scope === null) {
            return;
        }
        $campusId = $attempt->user?->campus_id;
        abort_if($campusId === null || ! in_array((int) $campusId, $scope, true), 404);
    }

    private function safeCsv(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
