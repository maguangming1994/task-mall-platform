<?php

namespace App\Modules\Exam\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Models\ExamImportBatch;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Exam\Services\ExamAdminService;
use App\Modules\Exam\Services\ExamImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminExamController extends Controller
{
    public function meta(ExamAdminService $service): JsonResponse
    {
        return ApiResponse::success($service->meta());
    }

    public function questions(Request $request, ExamAdminService $service): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['sometimes', 'in:single,judge,fill'],
            'status' => ['sometimes', 'in:active,disabled'],
            'category' => ['sometimes', 'string', 'max:60'],
            'keyword' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return ApiResponse::success($service->questions($filters));
    }

    public function storeQuestion(Request $request, ExamAdminService $service): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $question = $service->storeQuestion($admin, $this->validatedQuestion($request));

        return ApiResponse::success(['id' => $question->public_id], 201, '试题已创建。');
    }

    public function updateQuestion(Request $request, ExamQuestion $question, ExamAdminService $service): JsonResponse
    {
        $service->updateQuestion($question, $this->validatedQuestion($request));

        return ApiResponse::success(['id' => $question->public_id], 200, '试题已更新。');
    }

    public function destroyQuestion(ExamQuestion $question, ExamAdminService $service): JsonResponse
    {
        $service->destroyQuestion($question);

        return ApiResponse::success(null, 200, '试题已删除。');
    }

    public function import(Request $request, ExamImportService $importService): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $importService->import($admin, $request->file('file'), (bool) ($data['dry_run'] ?? false));
        $message = ! empty($result['batch_id']) ? '导入完成。' : '预检完成，请确认后导入。';

        return ApiResponse::success($result, 200, $message);
    }

    public function importBatches(): JsonResponse
    {
        $items = ExamImportBatch::query()
            ->withCount(['questions as remaining'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (ExamImportBatch $batch): array => [
                'id' => $batch->public_id,
                'filename' => $batch->original_filename,
                'format' => $batch->source_format,
                'row_count' => $batch->row_count,
                'valid_count' => $batch->valid_count,
                'invalid_count' => $batch->invalid_count,
                'duplicate_count' => $batch->duplicate_count,
                'remaining' => (int) ($batch->remaining ?? 0),
                'rolled_back_at' => $batch->rolled_back_at?->toIso8601String(),
                'errors' => $batch->errors ?? [],
                'created_at' => $batch->created_at?->toIso8601String(),
            ])->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function rollback(Request $request, ExamImportBatch $batch, ExamImportService $importService): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $importService->rollback($batch, $admin);
        $message = "已回滚 {$result['deleted']} 道试题。";
        if ($result['blocked'] > 0) {
            $message .= " 另有 {$result['blocked']} 道因被试卷引用而保留。";
        }

        return ApiResponse::success($result, 200, $message);
    }

    public function template(): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('试题导入模板');
        $headers = ['题型', '题干', '选项A', '选项B', '选项C', '选项D', '正确答案', '解析', '分类'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray(['单选题', '校园任务接单前需要先完成什么？', '学习培训并通过考核', '直接接单', '无需任何条件', '充值会员', 'A', '接单前必须完成指定学习并通过考试。', '新手任务'], null, 'A2');
        $sheet->fromArray(['判断题', '任务名额已满时仍然可以继续接单。', '', '', '', '', '错误', '名额已满时需等待下一周期。', '新手任务'], null, 'A3');
        $sheet->fromArray(['填空题', '本次培训要求考试及格分数为____分。', '', '', '', '', '60|60分', '及格分可在后台按试卷配置。', '新手任务'], null, 'A4');
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setWidth(22);
        }

        $path = tempnam(sys_get_temp_dir(), 'exam-template-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return response()->download($path, '试题导入模板.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** @return array<string, mixed> */
    private function validatedQuestion(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'in:single,judge,fill'],
            'stem' => ['required', 'string', 'max:2000'],
            'options' => ['sometimes', 'array'],
            'options.*.key' => ['required_with:options', 'string', 'max:8'],
            'options.*.text' => ['required_with:options', 'string', 'max:500'],
            'answer' => ['required', 'array', 'min:1', 'max:10'],
            'answer.*' => ['string', 'max:500'],
            'analysis' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', 'in:active,disabled'],
        ]);
    }
}
