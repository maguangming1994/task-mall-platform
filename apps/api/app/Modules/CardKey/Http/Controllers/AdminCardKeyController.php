<?php

namespace App\Modules\CardKey\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Common\Support\XlsxSpreadsheet;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\CardKey\Models\CardKeyAuditLog;
use App\Modules\CardKey\Models\CardKeyBatch;
use App\Modules\CardKey\Models\CardKeyItem;
use App\Modules\CardKey\Models\CardKeyStock;
use App\Modules\CardKey\Models\CardKeyViewLog;
use App\Modules\CardKey\Services\CardKeyAuditService;
use App\Modules\CardKey\Services\CardKeyCipher;
use App\Modules\CardKey\Services\CardKeyDeliveryService;
use App\Modules\CardKey\Services\CardKeyFieldService;
use App\Modules\CardKey\Services\CardKeyImportService;
use App\Modules\CardKey\Services\CardKeyStockService;
use App\Modules\CardKey\Support\CardKeyScope;
use App\Modules\Product\Models\ProductSku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 平台卡密池管理：池概览、批量导入、批次撤回、明文解密审计。
 */
class AdminCardKeyController extends Controller
{
    public function __construct(
        private readonly CardKeyFieldService $fields,
        private readonly CardKeyImportService $imports,
        private readonly CardKeyStockService $stocks,
        private readonly CardKeyCipher $cipher,
        private readonly CardKeyDeliveryService $delivery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
        ]);
        $skus = ProductSku::query()
            ->with('product')
            ->where('card_key_enabled', true)
            ->when(! empty($data['keyword']), fn ($query) => $query->where('name', 'like', '%'.$data['keyword'].'%'))
            ->orderBy('id')
            ->get();
        $stocks = CardKeyStock::query()
            ->where('owner_type', CardKeyStock::OWNER_PLATFORM)
            ->whereIn('product_sku_id', $skus->pluck('id'))
            ->get()
            ->keyBy('product_sku_id');

        return ApiResponse::success([
            'items' => $skus->map(function (ProductSku $sku) use ($stocks): array {
                $stock = $stocks->get($sku->id);

                return [
                    'sku_id' => $sku->public_id,
                    'sku_name' => $sku->name,
                    'product_name' => $sku->product?->name,
                    'fulfillment_type' => $sku->fulfillment_type,
                    'status' => $sku->status,
                    'copy_template' => $sku->card_key_copy_template,
                    'delivery_note' => $sku->card_key_delivery_note,
                    'available_count' => (int) ($stock?->available_count ?? 0),
                    'sold_count' => (int) ($stock?->sold_count ?? 0),
                    'voided_count' => (int) ($stock?->voided_count ?? 0),
                    'total_count' => (int) ($stock?->total_count ?? 0),
                    'last_imported_at' => $stock?->last_imported_at?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    public function show(ProductSku $productSku): JsonResponse
    {
        if (! $productSku->card_key_enabled) {
            throw ValidationException::withMessages(['sku' => '该 SKU 未开启卡密交付。']);
        }
        $scope = CardKeyScope::platform((int) $productSku->id);
        $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();

        return ApiResponse::success([
            'sku' => [
                'sku_id' => $productSku->public_id,
                'sku_name' => $productSku->name,
                'copy_template' => $productSku->card_key_copy_template,
                'delivery_note' => $productSku->card_key_delivery_note,
            ],
            'stock' => $this->presentStock($stock),
            'fields' => $this->fields->fields($scope),
            'batches' => $stock === null ? [] : $stock->batches()->limit(20)->get()->map(fn (CardKeyBatch $batch): array => $this->presentBatch($batch))->values(),
        ]);
    }

    public function updateFields(ProductSku $productSku, Request $request): JsonResponse
    {
        $data = $request->validate([
            'fields' => ['required', 'array', 'min:1', 'max:20'],
            'fields.*.field_key' => ['required', 'string', 'max:40'],
            'fields.*.field_label' => ['nullable', 'string', 'max:60'],
            'fields.*.is_sensitive' => ['nullable', 'boolean'],
            'fields.*.include_in_copy_all' => ['nullable', 'boolean'],
            'copy_template' => ['nullable', 'string', 'max:500'],
            'delivery_note' => ['nullable', 'string', 'max:500'],
        ]);
        $scope = CardKeyScope::platform((int) $productSku->id);
        $fields = $this->fields->replace($scope, $data['fields']);
        $productSku->update([
            'card_key_copy_template' => $data['copy_template'] ?? null,
            'card_key_delivery_note' => $data['delivery_note'] ?? null,
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();
        app(CardKeyAuditService::class)->record(
            CardKeyAuditLog::ACTION_FIELD_CONFIG,
            'admin',
            $admin->id,
            $admin->display_name,
            ['fields' => array_column($fields, 'field_key'), 'copy_template' => $data['copy_template'] ?? null],
            $stock?->id,
            null,
            null,
            null,
            $request,
        );

        return ApiResponse::success(['fields' => $fields]);
    }

    public function import(ProductSku $productSku, Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $this->imports->importFromRows(
            CardKeyScope::platform((int) $productSku->id),
            XlsxSpreadsheet::read($data['file']),
            CardKeyBatch::SOURCE_EXCEL,
            $request->file('file')?->getClientOriginalName(),
            'admin',
            $admin->id,
            $admin->display_name,
            $data['note'] ?? null,
            $request,
        );

        return ApiResponse::success($this->importResult($productSku, $result), 201);
    }

    public function importText(ProductSku $productSku, Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:200000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $this->imports->importFromRows(
            CardKeyScope::platform((int) $productSku->id),
            $this->imports->parseText($data['text']),
            CardKeyBatch::SOURCE_TEXT,
            null,
            'admin',
            $admin->id,
            $admin->display_name,
            $data['note'] ?? null,
            $request,
        );

        return ApiResponse::success($this->importResult($productSku, $result), 201);
    }

    public function template(ProductSku $productSku): Response
    {
        $fields = $this->fields->fields(CardKeyScope::platform((int) $productSku->id));
        $headers = array_column($fields, 'field_key');
        $csv = XlsxSpreadsheet::writeCsv([$headers, array_map(fn (string $key): string => '示例'.$key, $headers)]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="card-key-template.csv"',
        ]);
    }

    public function items(ProductSku $productSku, Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([CardKeyItem::STATUS_AVAILABLE, CardKeyItem::STATUS_SOLD, CardKeyItem::STATUS_VOIDED])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $stock = $this->stockOf(CardKeyScope::platform((int) $productSku->id));
        if ($stock === null) {
            return ApiResponse::success(['items' => [], 'pagination' => ['page' => 1, 'page_size' => 20, 'total' => 0, 'last_page' => 1]]);
        }
        $paginator = CardKeyItem::query()
            ->where('card_key_stock_id', $stock->id)
            ->when(! empty($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (CardKeyItem $item): array => $this->presentItem($item))->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function voidItem(CardKeyItem $item, Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $this->imports->voidItem($item, 'admin', $admin->id, $admin->display_name, $data['reason'], $request);

        return ApiResponse::success(['item' => $this->presentItem($item->fresh())]);
    }

    /** 明文解密查看：需 card_key.decrypt 权限并显式二次确认，全量留痕。 */
    public function reveal(CardKeyItem $item, Request $request): JsonResponse
    {
        $data = $request->validate([
            'confirmed' => ['required', 'accepted'],
            'reason' => ['required', 'string', 'max:200'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $fields = $this->cipher->decrypt($item->payload);
        app(CardKeyAuditService::class)->record(
            CardKeyAuditLog::ACTION_DECRYPT,
            'admin',
            $admin->id,
            $admin->display_name,
            ['item' => $item->public_id, 'order_id' => $item->order_id, 'reason' => $data['reason']],
            (int) $item->card_key_stock_id,
            (int) $item->card_key_batch_id,
            (int) $item->id,
            $item->order_id,
            $request,
        );
        CardKeyViewLog::query()->create([
            'card_key_item_id' => $item->id,
            'order_id' => $item->order_id,
            'viewer_type' => CardKeyViewLog::VIEWER_ADMIN,
            'viewer_id' => $admin->id,
            'view_type' => CardKeyViewLog::VIEW_REVEAL,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return ApiResponse::success(['item' => $item->public_id, 'fields' => $fields]);
    }

    public function batches(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([CardKeyBatch::STATUS_ACTIVE, CardKeyBatch::STATUS_REVOKED])],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = CardKeyBatch::query()
            ->with('stock')
            ->whereHas('stock', fn ($query) => $query->where('owner_type', CardKeyStock::OWNER_PLATFORM))
            ->when(! empty($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->when(! empty($data['keyword']), fn ($query) => $query->where('batch_no', 'like', '%'.$data['keyword'].'%'))
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (CardKeyBatch $batch): array => $this->presentBatch($batch))->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function revokeBatch(CardKeyBatch $batch, Request $request): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $revoked = $this->imports->revokeBatch($batch, 'admin', $admin->id, $admin->display_name, $data['note'] ?? null, $request);

        return ApiResponse::success(['batch' => $this->presentBatch($revoked)]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['nullable', 'string', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = CardKeyAuditLog::query()
            ->when(! empty($data['action']), fn ($query) => $query->where('action', $data['action']))
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (CardKeyAuditLog $log): array => [
                'id' => $log->public_id,
                'action' => $log->action,
                'actor_type' => $log->actor_type,
                'actor_name' => $log->actor_name,
                'detail' => $log->detail,
                'ip' => $log->ip,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function viewLogs(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = CardKeyViewLog::query()
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (CardKeyViewLog $log): array => [
                'item_id' => $log->card_key_item_id,
                'order_id' => $log->order_id,
                'viewer_type' => $log->viewer_type,
                'viewer_id' => $log->viewer_id,
                'view_type' => $log->view_type,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    private function stockOf(CardKeyScope $scope): ?CardKeyStock
    {
        return CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();
    }

    /** @param array{batch:CardKeyBatch,imported:int,duplicates:int,invalid:int,fields:array<int,array<string,mixed>>} $result */
    private function importResult(ProductSku $sku, array $result): array
    {
        // 补货后立即重试因缺货挂起的订单。
        $stock = $result['batch']->stock;
        if ($stock !== null) {
            $this->delivery->retryStockoutForStock($stock);
        }

        return [
            'batch' => $this->presentBatch($result['batch']),
            'imported' => $result['imported'],
            'duplicates' => $result['duplicates'],
            'invalid' => $result['invalid'],
            'fields' => $result['fields'],
            'sku_id' => $sku->public_id,
        ];
    }

    /** @return array<string,mixed>|null */
    private function presentStock(?CardKeyStock $stock): ?array
    {
        if ($stock === null) {
            return null;
        }

        return [
            'stock_id' => $stock->public_id,
            'name' => $stock->name,
            'available_count' => (int) $stock->available_count,
            'sold_count' => (int) $stock->sold_count,
            'voided_count' => (int) $stock->voided_count,
            'total_count' => (int) $stock->total_count,
            'last_imported_at' => $stock->last_imported_at?->toIso8601String(),
        ];
    }

    private function presentBatch(CardKeyBatch $batch): array
    {
        return [
            'id' => $batch->public_id,
            'batch_no' => $batch->batch_no,
            'source_type' => $batch->source_type,
            'source_name' => $batch->source_name,
            'field_names' => $batch->field_names,
            'total_count' => (int) $batch->total_count,
            'available_count' => (int) $batch->available_count,
            'sold_count' => (int) $batch->sold_count,
            'voided_count' => (int) $batch->voided_count,
            'status' => $batch->status,
            'imported_by_name' => $batch->imported_by_name,
            'revoked_by_name' => $batch->revoked_by_name,
            'revoked_at' => $batch->revoked_at?->toIso8601String(),
            'note' => $batch->note,
            'sku_id' => $batch->stock?->product_sku_id === null ? null : ProductSku::query()->whereKey($batch->stock->product_sku_id)->value('public_id'),
            'created_at' => $batch->created_at?->toIso8601String(),
        ];
    }

    /** 列表默认只返回脱敏预览，明文需走 decrypt 权限的 reveal 接口。 */
    private function presentItem(CardKeyItem $item): array
    {
        return [
            'id' => $item->public_id,
            'masked_preview' => $item->masked_preview,
            'status' => $item->status,
            'order_id' => $item->order_id,
            'batch_id' => $item->card_key_batch_id,
            'sold_at' => $item->sold_at?->toIso8601String(),
            'voided_at' => $item->voided_at?->toIso8601String(),
            'void_reason' => $item->void_reason,
            'created_at' => $item->created_at?->toIso8601String(),
        ];
    }
}
