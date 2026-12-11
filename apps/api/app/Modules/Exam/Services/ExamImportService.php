<?php

namespace App\Modules\Exam\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Exam\Models\ExamImportBatch;
use App\Modules\Exam\Models\ExamPaperQuestion;
use App\Modules\Exam\Models\ExamQuestion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ExamImportService
{
    private const MAX_ROWS = 5000;

    /** @var array<string, string> */
    private const HEADER_ALIASES = [
        '题型' => 'type', '类型' => 'type', 'type' => 'type',
        '题干' => 'stem', '题目' => 'stem', '问题' => 'stem', 'stem' => 'stem',
        '选项a' => 'option_a', 'a' => 'option_a',
        '选项b' => 'option_b', 'b' => 'option_b',
        '选项c' => 'option_c', 'c' => 'option_c',
        '选项d' => 'option_d', 'd' => 'option_d',
        '选项e' => 'option_e', 'e' => 'option_e',
        '选项f' => 'option_f', 'f' => 'option_f',
        '正确答案' => 'answer', '答案' => 'answer', 'answer' => 'answer',
        '解析' => 'analysis', '答案解析' => 'analysis', 'analysis' => 'analysis',
        '分类' => 'category', '知识点' => 'category', 'category' => 'category',
    ];

    /**
     * @return array<string, mixed>
     */
    public function import(AdminUser $admin, UploadedFile $file, bool $dryRun): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            throw ValidationException::withMessages(['file' => ['仅支持 .xlsx / .xls / .csv 表格，请使用模板另存后上传。']]);
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => ['文件不能超过 10MB。']]);
        }

        [$rows, $headers, $format] = $this->read($file, $extension);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => ['表格中没有可识别的数据行。']]);
        }

        $prepared = [];
        $existing = ExamQuestion::query()->pluck('content_hash')->flip();
        $seen = [];
        foreach ($rows as $index => $cells) {
            $result = $this->normalizeRow($cells, $headers, $index + 2);
            if ($result['skip']) {
                continue;
            }
            $hash = $result['question']['content_hash'] ?? null;
            if ($hash !== null) {
                if ($existing->has($hash) || isset($seen[$hash])) {
                    $result['errors'][] = '题库中已存在相同题型的相同题干，已按重复题跳过。';
                    $result['duplicate'] = true;
                }
                $seen[$hash] = true;
            }
            $prepared[] = $result;
        }

        if (count($prepared) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => ['单次最多导入 '.self::MAX_ROWS.' 道题。']]);
        }

        $valid = array_values(array_filter($prepared, fn (array $row): bool => $row['errors'] === []));
        $invalid = array_values(array_filter($prepared, fn (array $row): bool => $row['errors'] !== []));
        $duplicates = array_values(array_filter($prepared, fn (array $row): bool => ($row['duplicate'] ?? false)));

        $summary = [
            'row_count' => count($prepared),
            'valid_count' => count($valid),
            'invalid_count' => count($invalid),
            'duplicate_count' => count($duplicates),
        ];

        $batch = null;
        if (! $dryRun) {
            $batch = DB::transaction(function () use ($admin, $file, $format, $valid, $summary, $invalid): ExamImportBatch {
                $batch = ExamImportBatch::query()->create([
                    'original_filename' => $file->getClientOriginalName(),
                    'source_format' => $format,
                    'row_count' => $summary['row_count'],
                    'valid_count' => $summary['valid_count'],
                    'invalid_count' => $summary['invalid_count'],
                    'duplicate_count' => $summary['duplicate_count'],
                    'errors' => collect($invalid)->map(fn (array $row): array => [
                        'row_no' => $row['row_no'],
                        'errors' => $row['errors'],
                    ])->values()->all() ?: null,
                    'created_by_admin_id' => $admin->id,
                ]);

                foreach ($valid as $row) {
                    ExamQuestion::query()->create([
                        ...$row['question'],
                        'import_batch_id' => $batch->id,
                        'created_by_admin_id' => $admin->id,
                    ]);
                }

                return $batch;
            });
        }

        return [
            'format' => $format,
            'headers' => $headers,
            'summary' => $summary,
            'rows' => collect($prepared)->take(200)->map(fn (array $row): array => [
                'row_no' => $row['row_no'],
                'type' => $row['question']['type'] ?? null,
                'stem' => $row['question']['stem'] ?? ($row['raw']['stem'] ?? ''),
                'errors' => $row['errors'],
                'duplicate' => $row['duplicate'] ?? false,
            ])->values()->all(),
            'batch_id' => $batch?->public_id,
        ];
    }

    /**
     * 回滚指定批次：删除该批次导入、且未被任何试卷引用的试题。
     * 被试卷引用的试题会被保留，避免静默改动已组成的试卷；请先从试卷移除后再回滚。
     *
     * @return array{deleted: int, blocked: int, remaining: int}
     */
    public function rollback(ExamImportBatch $batch, AdminUser $admin): array
    {
        return DB::transaction(function () use ($batch, $admin): array {
            $questionIds = ExamQuestion::query()
                ->where('import_batch_id', $batch->id)
                ->pluck('id');

            $total = $questionIds->count();
            if ($total === 0) {
                throw ValidationException::withMessages(['batch' => ['本批次没有可回滚的试题，可能已回滚或已被手动删除。']]);
            }

            $blockedIds = ExamPaperQuestion::query()
                ->whereIn('question_id', $questionIds)
                ->distinct()
                ->pluck('question_id');

            $deletableIds = $questionIds->diff($blockedIds);
            $deleted = $deletableIds->count();
            if ($deleted === 0) {
                throw ValidationException::withMessages(['batch' => ["本批次 {$total} 道试题均已被试卷引用，请先从试卷中移除后再回滚。"]]);
            }

            ExamQuestion::query()->whereIn('id', $deletableIds)->delete();

            $batch->forceFill([
                'rolled_back_at' => now(),
                'rolled_back_by_admin_id' => $admin->id,
            ])->save();

            return [
                'deleted' => $deleted,
                'blocked' => $blockedIds->count(),
                'remaining' => $total - $deleted,
            ];
        });
    }

    /**
     * @return array{0: array<int, array<int, string>>, 1: array<string, int>, 2: string}
     */
    private function read(UploadedFile $file, string $extension): array
    {
        try {
            if ($extension === 'csv') {
                return $this->readCsv($file->getRealPath());
            }

            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($file->getRealPath())->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);
            [$data, $headerMap] = $this->mapHeaders($rows);

            return [$data, $headerMap, $extension];
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['file' => ['表格解析失败：'.$exception->getMessage()]]);
        }
    }

    /**
     * @return array{0: array<int, array<int, string>>, 1: array<string, int>, 2: string}
     */
    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'GBK');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        $lines = preg_split("/\r\n|\r|\n/", $content) ?: [];
        $lines = array_values(array_filter($lines, fn (string $line): bool => trim($line) !== ''));
        $delimiter = $this->detectDelimiter($lines[0] ?? '');

        $rows = [];
        foreach ($lines as $line) {
            $rows[] = array_map(fn ($value): string => trim((string) $value), str_getcsv($line, $delimiter));
        }
        [$data, $headerMap] = $this->mapHeaders($rows);

        return [$data, $headerMap, 'csv'];
    }

    private function detectDelimiter(string $line): string
    {
        $candidates = [',', "\t", ';', '|'];
        $best = ',';
        $max = 0;
        foreach ($candidates as $candidate) {
            $count = substr_count($line, $candidate);
            if ($count > $max) {
                $max = $count;
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * 找到表头行并把表头名映射为列下标。
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: array<int, array<int, string>>, 1: array<string, int>}
     */
    private function mapHeaders(array $rows): array
    {
        $headerIndex = null;
        $headerMap = [];
        foreach ($rows as $index => $cells) {
            $normalized = array_map(fn ($value): string => $this->normalizeHeader((string) $value), $cells);
            if (in_array('题干', $normalized, true) || in_array('题目', $normalized, true) || in_array('stem', $normalized, true)) {
                foreach ($normalized as $column => $header) {
                    $field = self::HEADER_ALIASES[$header] ?? null;
                    if ($field !== null && ! isset($headerMap[$field])) {
                        $headerMap[$field] = $column;
                    }
                }
                $headerIndex = $index;
                break;
            }
        }

        if ($headerIndex === null || ! isset($headerMap['stem'])) {
            throw ValidationException::withMessages(['file' => ['未找到表头，请使用模板：题型、题干、选项A~D、正确答案、解析、分类。']]);
        }

        $data = [];
        foreach (array_slice($rows, $headerIndex + 1) as $cells) {
            $data[] = array_map(fn ($value): string => trim((string) $value), $cells);
        }

        return [$data, $headerMap];
    }

    private function normalizeHeader(string $value): string
    {
        $value = str_replace([' ', '　', '（', '）', '(', ')', ':', '：'], '', mb_strtolower(trim($value)));

        return $value;
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<string, int>  $headers
     * @return array<string, mixed>
     */
    private function normalizeRow(array $cells, array $headers, int $rowNo): array
    {
        $read = fn (string $field): string => trim((string) ($cells[$headers[$field] ?? -1] ?? ''));
        $rawStem = $read('stem');
        if ($rawStem === '' && implode('', $cells) === '') {
            return ['skip' => true];
        }

        $errors = [];
        $type = $this->normalizeType($read('type'));
        if ($type === null) {
            $errors[] = '题型必须是「单选」「判断」「填空」之一。';
        }

        $stem = trim(preg_replace('/\s+/u', ' ', $rawStem) ?? $rawStem);
        if ($stem === '') {
            $errors[] = '题干不能为空。';
        }

        $options = [];
        if ($type === ExamQuestion::TYPE_SINGLE) {
            foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $key) {
                $value = $read('option_'.strtolower($key));
                if ($value !== '') {
                    $options[] = ['key' => $key, 'text' => $value];
                }
            }
            if (count($options) < 2) {
                $errors[] = '单选题至少需要填写两个选项（选项A、选项B）。';
            }
        } elseif ($type === ExamQuestion::TYPE_JUDGE) {
            $options = [
                ['key' => 'T', 'text' => '正确'],
                ['key' => 'F', 'text' => '错误'],
            ];
        }

        $answer = $this->normalizeAnswer($type, $read('answer'), $options, $errors);
        $analysis = $read('analysis');
        $category = $read('category');

        $question = null;
        if ($errors === []) {
            $question = [
                'type' => $type,
                'stem' => $stem,
                'options' => $options === [] ? null : $options,
                'answer' => $answer,
                'analysis' => $analysis === '' ? null : $analysis,
                'category' => $category === '' ? null : mb_substr($category, 0, 60),
                'status' => 'active',
                'content_hash' => hash('sha256', $type.'|'.mb_strtolower($stem)),
            ];
        }

        return [
            'row_no' => $rowNo,
            'question' => $question,
            'errors' => $errors,
            'raw' => ['stem' => $stem],
            'skip' => false,
        ];
    }

    private function normalizeType(string $value): ?string
    {
        $value = str_replace(['题', ' ', '　'], '', mb_strtolower(trim($value)));

        return match ($value) {
            '单选', '单选题', 'single', 'choice' => ExamQuestion::TYPE_SINGLE,
            '判断', '判断题', 'judge', 'truefalse', 'true_false' => ExamQuestion::TYPE_JUDGE,
            '填空', '填空题', 'fill', 'blank' => ExamQuestion::TYPE_FILL,
            default => null,
        };
    }

    /**
     * @param  array<int, array{key: string, text: string}>  $options
     * @param  array<int, string>  $errors
     * @return array<int, string>
     */
    private function normalizeAnswer(?string $type, string $value, array $options, array &$errors): array
    {
        $value = trim($value);
        if ($value === '') {
            $errors[] = '正确答案不能为空。';

            return [];
        }

        if ($type === ExamQuestion::TYPE_SINGLE) {
            $picked = mb_strtoupper(trim($value));
            $keys = array_column($options, 'key');
            if (! in_array($picked, $keys, true)) {
                // 允许直接填写正确选项的完整文案。
                foreach ($options as $option) {
                    if (mb_strtolower($option['text']) === mb_strtolower($value)) {
                        return [$option['key']];
                    }
                }
                $errors[] = '单选题的正确答案必须是选项字母（如 A）。';

                return [];
            }

            return [$picked];
        }

        if ($type === ExamQuestion::TYPE_JUDGE) {
            $normalized = mb_strtolower(str_replace([' ', '　'], '', $value));
            if (in_array($normalized, ['正确', '对', '是', 't', 'true', '√', '1'], true)) {
                return ['T'];
            }
            if (in_array($normalized, ['错误', '错', '否', 'f', 'false', '×', 'x', '0'], true)) {
                return ['F'];
            }
            $errors[] = '判断题的正确答案请填写「正确」或「错误」。';

            return [];
        }

        if ($type === ExamQuestion::TYPE_FILL) {
            $answers = array_values(array_unique(array_filter(
                array_map(fn (string $item): string => trim($item), explode('|', $value)),
                fn (string $item): bool => $item !== '',
            )));
            if ($answers === []) {
                $errors[] = '填空题至少需要一个正确答案，多个可接受答案用 | 分隔。';
            }

            return $answers;
        }

        return [$value];
    }
}
