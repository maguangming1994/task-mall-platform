<?php

namespace App\Modules\CampusAddress\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\CampusAddress\Models\CampusAddressNode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampusAddressFeeImportService
{
    public function __construct(
        private readonly CampusAddressSpreadsheetService $spreadsheet,
        private readonly CampusAddressService $addresses,
    ) {}

    public function preview(Campus $campus, AdminUser $admin, UploadedFile $file): array
    {
        $records = $this->spreadsheet->read($file);
        $nodes = CampusAddressNode::query()->where('campus_id', $campus->id)->get()->keyBy('public_id');
        $rows = [];
        $seen = [];
        $errorCount = 0;
        foreach ($records as $record) {
            $publicId = trim((string) ($record['节点ID'] ?? ''));
            $deliveryRaw = trim((string) ($record['配送费(元)'] ?? ''));
            $runnerRaw = trim((string) ($record['跑腿费(元)'] ?? ''));
            if ($publicId === '' && $deliveryRaw === '' && $runnerRaw === '') {
                continue;
            }
            $errors = [];
            /** @var CampusAddressNode|null $node */
            $node = $nodes->get($publicId);
            if ($node === null) {
                $errors[] = '节点ID不存在或不属于当前校区';
            } elseif (isset($seen[$publicId])) {
                $errors[] = '节点ID与第 '.$seen[$publicId].' 行重复';
            }
            $seen[$publicId] = $record['_row'];
            $delivery = $this->money($deliveryRaw, '配送费', $errors);
            $runner = $this->money($runnerRaw, '跑腿费', $errors);
            if ($delivery === null && $runner === null && $errors === []) {
                continue;
            }
            if ($errors !== []) {
                $errorCount++;
            }
            $rows[] = [
                'row' => $record['_row'], 'node_id' => $publicId,
                'node_name' => $node?->name ?? '未知节点',
                'path' => $node ? $this->addresses->path($node) : '',
                'old_delivery_fee_cents' => $node?->delivery_fee_cents,
                'delivery_fee_cents' => $delivery,
                'old_runner_fee_cents' => $node?->runner_fee_cents,
                'runner_fee_cents' => $runner,
                'errors' => $errors,
            ];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => ['文件中没有需要更新的费用。空单元格不会修改原值。']]);
        }
        $token = bin2hex(random_bytes(32));
        $payload = [
            'campus_id' => $campus->id, 'admin_id' => $admin->id, 'rows' => $rows,
            'error_count' => $errorCount, 'expires_at' => now()->addMinutes(10),
        ];
        Cache::put($this->cacheKey($token), $payload, now()->addMinutes(10));

        return [
            'preview_token' => $token, 'rows' => $rows, 'error_count' => $errorCount,
            'change_count' => count($rows), 'expires_at' => $payload['expires_at']->toIso8601String(),
        ];
    }

    public function commit(Campus $campus, AdminUser $admin, string $token): array
    {
        $payload = Cache::get($this->cacheKey($token));
        if (! is_array($payload) || (int) $payload['campus_id'] !== (int) $campus->id || (int) $payload['admin_id'] !== (int) $admin->id) {
            throw ValidationException::withMessages(['preview_token' => ['导入预览已失效，请重新上传文件。']]);
        }
        if ((int) $payload['error_count'] > 0) {
            throw ValidationException::withMessages(['file' => ['预览仍有错误，请修正文件后重新上传。']]);
        }
        $updated = 0;
        DB::transaction(function () use ($payload, $campus, &$updated): void {
            foreach ($payload['rows'] as $row) {
                $node = CampusAddressNode::query()->where('campus_id', $campus->id)->where('public_id', $row['node_id'])->lockForUpdate()->first();
                if ($node === null) {
                    throw ValidationException::withMessages(['file' => ['节点在导入前已变化，请重新预览。']]);
                }
                if ($row['delivery_fee_cents'] !== null) {
                    $node->delivery_fee_cents = $row['delivery_fee_cents'];
                }
                if ($row['runner_fee_cents'] !== null) {
                    $node->runner_fee_cents = $row['runner_fee_cents'];
                }
                if ($node->isDirty(['delivery_fee_cents', 'runner_fee_cents'])) {
                    $node->save();
                    $updated++;
                }
            }
        });
        Cache::forget($this->cacheKey($token));

        return ['updated_count' => $updated, 'previewed_count' => count($payload['rows'])];
    }

    private function money(string $value, string $label, array &$errors): ?int
    {
        if ($value === '') {
            return null;
        }
        $normalized = str_replace([',', '¥', '￥', ' '], '', $value);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            $errors[] = "{$label}必须是不小于 0 的数字，最多两位小数";

            return null;
        }
        [$yuan, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $cents = (int) $yuan * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents > 1000000) {
            $errors[] = "{$label}不能超过 10000 元";

            return null;
        }

        return $cents;
    }

    private function cacheKey(string $token): string
    {
        return 'campus-address-fee-import:'.hash('sha256', $token);
    }
}
