<?php

namespace App\Modules\CardKey\Services;

use App\Modules\CardKey\Models\CardKeyAuditLog;
use App\Modules\CardKey\Models\CardKeyBatch;
use App\Modules\CardKey\Models\CardKeyItem;
use App\Modules\CardKey\Models\CardKeyStock;
use App\Modules\CardKey\Support\CardKeyScope;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 卡密批量导入与批次撤回：Excel/CSV 首行表头即字段名，文本粘贴同构。
 */
class CardKeyImportService
{
    public const MAX_ROWS = 2000;

    /** 单条卡密的字段数量上限，避免异常文件写入超宽字段结构。 */
    public const MAX_FIELDS = 20;

    /** 单个字段值的长度上限（字符）。 */
    public const MAX_VALUE_LENGTH = 500;

    public function __construct(
        private readonly CardKeyCipher $cipher,
        private readonly CardKeyFieldService $fields,
        private readonly CardKeyStockService $stocks,
        private readonly CardKeyAuditService $audit,
    ) {}

    /**
     * @param  array<int,array<string,string>>  $rows  XlsxSpreadsheet::read 的结果（含 _row 行号）
     * @return array{batch:CardKeyBatch,imported:int,duplicates:int,invalid:int}
     */
    public function importFromRows(
        CardKeyScope $scope,
        array $rows,
        string $sourceType,
        ?string $sourceName,
        string $actorType,
        ?int $actorId,
        ?string $actorName,
        ?string $note = null,
        ?Request $request = null,
    ): array {
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => '没有读取到任何卡密数据。']);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => '单次最多导入 '.self::MAX_ROWS.' 行。']);
        }

        $headers = $this->headers($rows);
        if ($headers === []) {
            throw ValidationException::withMessages(['file' => '缺少表头，请使用「账号 / 密码」等字段名作为首行。']);
        }
        if (count($headers) > self::MAX_FIELDS) {
            throw ValidationException::withMessages(['file' => '单条卡密最多 '.self::MAX_FIELDS.' 个字段，请精简表头后重试。']);
        }
        // 表头与字段模板同口径归一化（去换行/花括号、截断 40 字），否则超长表头会与字段配置对不上。
        [$headers, $rows] = $this->normalizeHeaders($headers, $rows);
        $fieldDefinitions = $this->fields->syncFromHeaders($scope, $headers);

        $prepared = $this->prepareRows($headers, $rows);
        if ($prepared['items'] === []) {
            throw ValidationException::withMessages([
                'file' => $prepared['invalid'] > 0
                    ? '没有可导入的有效卡密：'.$prepared['invalid'].' 行缺少首个字段内容。'
                    : '没有可导入的有效卡密：全部为重复内容。',
            ]);
        }

        return DB::transaction(function () use ($scope, $headers, $fieldDefinitions, $prepared, $sourceType, $sourceName, $actorType, $actorId, $actorName, $note, $request): array {
            $stock = $this->stocks->resolve($scope, $this->stockName($scope));
            $batch = CardKeyBatch::query()->create([
                'card_key_stock_id' => $stock->id,
                'batch_no' => 'CK'.now()->format('YmdHis').strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
                'source_type' => $sourceType,
                'source_name' => $sourceName === null ? null : mb_substr($sourceName, 0, 255),
                'field_names' => $headers,
                'status' => CardKeyBatch::STATUS_ACTIVE,
                'imported_by_type' => $actorType,
                'imported_by_id' => $actorId,
                'imported_by_name' => $actorName === null ? null : mb_substr($actorName, 0, 80),
                'note' => $note === null ? null : mb_substr($note, 0, 500),
            ]);

            $existing = $this->existingFingerprints($stock, array_column($prepared['items'], 'fingerprint'));
            $inserted = 0;
            foreach ($prepared['items'] as $item) {
                if (isset($existing[$item['fingerprint']])) {
                    continue;
                }
                try {
                    CardKeyItem::query()->create([
                        'card_key_stock_id' => $stock->id,
                        'card_key_batch_id' => $batch->id,
                        'fingerprint_hash' => $item['fingerprint'],
                        'payload' => $this->cipher->encrypt($item['fields']),
                        'masked_preview' => $this->cipher->preview($item['fields']),
                        'status' => CardKeyItem::STATUS_AVAILABLE,
                    ]);
                } catch (QueryException $exception) {
                    // 并发导入可能同时通过存在性预检，唯一约束兜底：冲突行按重复跳过而不是 500。
                    if ($this->isUniqueViolation($exception)) {
                        $existing[$item['fingerprint']] = true;

                        continue;
                    }
                    throw $exception;
                }
                $existing[$item['fingerprint']] = true;
                $inserted++;
            }
            if ($inserted === 0) {
                throw ValidationException::withMessages(['file' => '没有可导入的有效卡密：全部为重复内容。']);
            }

            $batch->update(['total_count' => $inserted, 'available_count' => $inserted]);
            DB::table('card_key_stocks')->where('id', $stock->id)->update([
                'total_count' => DB::raw('total_count + '.$inserted),
                'available_count' => DB::raw('available_count + '.$inserted),
                'last_imported_at' => now(),
                'updated_at' => now(),
            ]);

            $duplicates = $prepared['duplicates'] + (count($prepared['items']) - $inserted);

            $this->audit->record(
                CardKeyAuditLog::ACTION_IMPORT,
                $actorType,
                $actorId,
                $actorName,
                [
                    'batch_no' => $batch->batch_no,
                    'imported' => $inserted,
                    'duplicates' => $duplicates,
                    'invalid' => $prepared['invalid'],
                    'fields' => $headers,
                ],
                $stock->id,
                $batch->id,
                null,
                null,
                $request,
            );

            return [
                'batch' => $batch->fresh(),
                'imported' => $inserted,
                'duplicates' => $duplicates,
                'invalid' => $prepared['invalid'],
                'fields' => $fieldDefinitions,
            ];
        });
    }

    /**
     * 文本粘贴导入：首行表头，默认支持 Tab 分隔，兼容逗号与「----」。
     *
     * @return array<int,array<string,string>>
     */
    public function parseText(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['text' => '至少需要表头与一行卡密内容。']);
        }
        $headers = $this->splitLine((string) array_shift($lines));
        if ($headers === []) {
            throw ValidationException::withMessages(['text' => '表头不能为空。']);
        }
        $rows = [];
        foreach ($lines as $index => $line) {
            $values = $this->splitLine($line);
            $row = ['_row' => (string) ($index + 2)];
            foreach ($headers as $column => $header) {
                $row[$header] = $values[$column] ?? '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    public function revokeBatch(CardKeyBatch $batch, string $actorType, ?int $actorId, ?string $actorName, ?string $note = null, ?Request $request = null): CardKeyBatch
    {
        return DB::transaction(function () use ($batch, $actorType, $actorId, $actorName, $note, $request): CardKeyBatch {
            $locked = CardKeyBatch::query()->lockForUpdate()->findOrFail($batch->id);
            if ($locked->status === CardKeyBatch::STATUS_REVOKED) {
                return $locked;
            }

            $ids = CardKeyItem::query()
                ->where('card_key_batch_id', $locked->id)
                ->where('status', CardKeyItem::STATUS_AVAILABLE)
                ->lockForUpdate()
                ->pluck('id');
            $count = $ids->count();

            if ($count > 0) {
                CardKeyItem::query()->whereIn('id', $ids)->update([
                    'status' => CardKeyItem::STATUS_VOIDED,
                    'voided_at' => now(),
                    'void_reason' => '批次撤回',
                    'updated_at' => now(),
                ]);
                DB::table('card_key_stocks')->where('id', $locked->card_key_stock_id)->update([
                    'available_count' => DB::raw('available_count - '.$count),
                    'voided_count' => DB::raw('voided_count + '.$count),
                    'updated_at' => now(),
                ]);
            }

            $locked->update([
                'status' => CardKeyBatch::STATUS_REVOKED,
                'available_count' => 0,
                'voided_count' => $locked->voided_count + $count,
                'revoked_by_id' => $actorId,
                'revoked_by_name' => $actorName === null ? null : mb_substr($actorName, 0, 80),
                'revoked_at' => now(),
                'note' => $note === null ? $locked->note : mb_substr($note, 0, 500),
            ]);

            $this->audit->record(
                CardKeyAuditLog::ACTION_REVOKE_BATCH,
                $actorType,
                $actorId,
                $actorName,
                ['batch_no' => $locked->batch_no, 'voided' => $count, 'sold' => $locked->sold_count],
                $locked->card_key_stock_id,
                $locked->id,
                null,
                null,
                $request,
            );

            return $locked->fresh();
        });
    }

    public function voidItem(CardKeyItem $item, string $actorType, ?int $actorId, ?string $actorName, string $reason, ?Request $request = null): CardKeyItem
    {
        return DB::transaction(function () use ($item, $actorType, $actorId, $actorName, $reason, $request): CardKeyItem {
            $locked = CardKeyItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($locked->status === CardKeyItem::STATUS_VOIDED) {
                return $locked;
            }
            $fromSold = $locked->status === CardKeyItem::STATUS_SOLD;
            $locked->update([
                'status' => CardKeyItem::STATUS_VOIDED,
                'voided_at' => now(),
                'void_reason' => mb_substr($reason, 0, 200),
            ]);
            $stock = CardKeyStock::query()->find($locked->card_key_stock_id);
            if ($stock !== null) {
                $this->stocks->voided($stock, 1, $fromSold);
            }
            $batchUpdate = [
                'voided_count' => DB::raw('voided_count + 1'),
                'updated_at' => now(),
            ];
            if ($fromSold) {
                $batchUpdate['sold_count'] = DB::raw('sold_count - 1');
            } else {
                $batchUpdate['available_count'] = DB::raw('available_count - 1');
            }
            DB::table('card_key_batches')->where('id', $locked->card_key_batch_id)->update($batchUpdate);

            $this->audit->record(
                CardKeyAuditLog::ACTION_VOID_ITEM,
                $actorType,
                $actorId,
                $actorName,
                ['reason' => $reason, 'from_status' => $fromSold ? 'sold' : 'available'],
                $locked->card_key_stock_id,
                $locked->card_key_batch_id,
                $locked->id,
                $locked->order_id,
                $request,
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  array<int,array<string,string>>  $rows
     * @return array<int,string>
     */
    private function headers(array $rows): array
    {
        $headers = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                if ($key === '_row') {
                    continue;
                }
                $key = trim((string) $key);
                if ($key !== '' && ! in_array($key, $headers, true)) {
                    $headers[] = $key;
                }
            }
        }

        return $headers;
    }

    /**
     * 把原始表头归一化为字段 key，并把行数据重映射到归一化后的键。
     *
     * @param  array<int,string>  $headers
     * @param  array<int,array<string,string>>  $rows
     * @return array{0:array<int,string>,1:array<int,array<string,string>>}
     */
    private function normalizeHeaders(array $headers, array $rows): array
    {
        $keyMap = [];
        foreach ($headers as $header) {
            $key = $this->fields->normalizeKey($header);
            if ($key === '' || array_key_exists($key, $keyMap)) {
                continue;
            }
            $keyMap[$key] = $header;
        }
        if ($keyMap === []) {
            throw ValidationException::withMessages(['file' => '缺少表头，请使用「账号 / 密码」等字段名作为首行。']);
        }

        $normalizedRows = [];
        foreach ($rows as $row) {
            $mapped = ['_row' => (string) ($row['_row'] ?? '')];
            foreach ($keyMap as $key => $raw) {
                $mapped[$key] = (string) ($row[$raw] ?? '');
            }
            $normalizedRows[] = $mapped;
        }

        return [array_keys($keyMap), $normalizedRows];
    }

    /**
     * @param  array<int,string>  $headers
     * @param  array<int,array<string,string>>  $rows
     * @return array{items:array<int,array{fingerprint:string,fields:array<string,string>}>,duplicates:int,invalid:int}
     */
    private function prepareRows(array $headers, array $rows): array
    {
        $items = [];
        $seen = [];
        $duplicates = 0;
        $invalid = 0;
        $first = $headers[0];
        foreach ($rows as $row) {
            $values = [];
            $empty = true;
            foreach ($headers as $header) {
                $value = trim((string) ($row[$header] ?? ''));
                if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                    throw ValidationException::withMessages([
                        'file' => '第 '.($row['_row'] ?? '?').' 行「'.$header.'」超过 '.self::MAX_VALUE_LENGTH.' 个字符，请缩短后重试。',
                    ]);
                }
                $values[$header] = $value;
                if ($value !== '') {
                    $empty = false;
                }
            }
            if ($empty) {
                continue;
            }
            if (($values[$first] ?? '') === '') {
                $invalid++;

                continue;
            }
            $fingerprint = $this->cipher->fingerprint($values);
            if (isset($seen[$fingerprint])) {
                $duplicates++;

                continue;
            }
            $seen[$fingerprint] = true;
            $items[] = ['fingerprint' => $fingerprint, 'fields' => $values];
        }

        return ['items' => $items, 'duplicates' => $duplicates, 'invalid' => $invalid];
    }

    /** 唯一约束冲突（PostgreSQL 23505 / MySQL 23000），用于把并发导入的重复行降级为跳过。 */
    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($sqlState, ['23505', '23000'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }

    /**
     * @param  array<int,string>  $fingerprints
     * @return array<string,bool>
     */
    private function existingFingerprints(CardKeyStock $stock, array $fingerprints): array
    {
        if ($fingerprints === []) {
            return [];
        }
        $result = [];
        foreach (array_chunk($fingerprints, 500) as $chunk) {
            foreach (CardKeyItem::query()
                ->where('card_key_stock_id', $stock->id)
                ->whereIn('fingerprint_hash', $chunk)
                ->pluck('fingerprint_hash') as $hash) {
                $result[(string) $hash] = true;
            }
        }

        return $result;
    }

    /** @return array<int,string> */
    private function splitLine(string $line): array
    {
        foreach (["\t", '----', ',', '，', '|'] as $delimiter) {
            if (str_contains($line, $delimiter)) {
                return array_map(static fn (string $value): string => trim($value), explode($delimiter, $line));
            }
        }

        return [trim($line)];
    }

    private function stockName(CardKeyScope $scope): string
    {
        return $scope->isStore() ? '门店卡密池' : '平台卡密池';
    }
}
