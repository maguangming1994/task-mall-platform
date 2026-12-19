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
use App\Modules\CardKey\Services\CardKeyAuditService;
use App\Modules\CardKey\Services\CardKeyDeliveryService;
use App\Modules\CardKey\Services\CardKeyFieldService;
use App\Modules\CardKey\Services\CardKeyImportService;
use App\Modules\CardKey\Support\CardKeyScope;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 门店端卡密管理：门店自有卡密池的导入、撤回与字段配置。
 */
class StoreManagerCardKeyController extends Controller
{
    use ResolvesStoreContext;

    public function __construct(
        private readonly CardKeyFieldService $fields,
        private readonly CardKeyImportService $imports,
        private readonly CardKeyDeliveryService $delivery,
        private readonly CardKeyAuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->currentStore($request);
        $skus = StoreProductSku::query()
            ->with('product')
            ->whereHas('product', fn ($query) => $query->where('store_id', $store->id))
            ->where('card_key_enabled', true)
            ->orderBy('id')
            ->get();
        $stocks = CardKeyStock::query()
            ->where('owner_type', CardKeyStock::OWNER_STORE)
            ->where('store_id', $store->id)
            ->whereIn('store_product_sku_id', $skus->pluck('id'))
            ->get()
            ->keyBy('store_product_sku_id');

        return ApiResponse::success([
            'items' => $skus->map(function (StoreProductSku $sku) use ($stocks): array {
                $stock = $stocks->get($sku->id);

                return [
                    'sku_id' => $sku->public_id,
                    'sku_name' => $sku->name,
                    'product_name' => $sku->product?->name,
                    'status' => $sku->status,
                    'copy_template' => $sku->card_key_copy_template,
                    'delivery_note' => $sku->card_key_delivery_note,
                    'available_count' => (int) ($stock?->available_count ?? 0),
                    'sold_count' => (int) ($stock?->sold_count ?? 0),
                    'total_count' => (int) ($stock?->total_count ?? 0),
                    'last_imported_at' => $stock?->last_imported_at?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    public function show(Request $request, string $storeSku): JsonResponse
    {
        $sku = $this->sku($request, $storeSku);
        $scope = CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id);
        $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();

        return ApiResponse::success([
            'sku' => [
                'sku_id' => $sku->public_id,
                'sku_name' => $sku->name,
                'copy_template' => $sku->card_key_copy_template,
                'delivery_note' => $sku->card_key_delivery_note,
            ],
            'stock' => $stock === null ? null : [
                'stock_id' => $stock->public_id,
                'available_count' => (int) $stock->available_count,
                'sold_count' => (int) $stock->sold_count,
                'voided_count' => (int) $stock->voided_count,
                'total_count' => (int) $stock->total_count,
                'last_imported_at' => $stock->last_imported_at?->toIso8601String(),
            ],
            'fields' => $this->fields->fields($scope),
            'batches' => $stock === null ? [] : $stock->batches()->limit(20)->get()->map(fn (CardKeyBatch $batch): array => [
                'id' => $batch->public_id,
                'batch_no' => $batch->batch_no,
                'total_count' => (int) $batch->total_count,
                'available_count' => (int) $batch->available_count,
                'sold_count' => (int) $batch->sold_count,
                'status' => $batch->status,
                'created_at' => $batch->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function updateFields(Request $request, string $storeSku): JsonResponse
    {
        $this->assertCanManage($request);
        if ($denied = $this->platformCardKeyManageDenied($request)) {
            return $denied;
        }
        $sku = $this->sku($request, $storeSku);
        $data = $request->validate([
            'fields' => ['required', 'array', 'min:1', 'max:20'],
            'fields.*.field_key' => ['required', 'string', 'max:40'],
            'fields.*.field_label' => ['nullable', 'string', 'max:60'],
            'fields.*.is_sensitive' => ['nullable', 'boolean'],
            'fields.*.include_in_copy_all' => ['nullable', 'boolean'],
            'copy_template' => ['nullable', 'string', 'max:500'],
            'delivery_note' => ['nullable', 'string', 'max:500'],
        ]);
        $scope = CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id);
        $fields = $this->fields->replace($scope, $data['fields']);
        $sku->update([
            'card_key_copy_template' => $data['copy_template'] ?? null,
            'card_key_delivery_note' => $data['delivery_note'] ?? null,
        ]);
        $member = $this->currentMember($request);
        $this->audit->record(
            CardKeyAuditLog::ACTION_FIELD_CONFIG,
            'store_member',
            $member->user_id,
            $this->actorName($member),
            ['fields' => array_column($fields, 'field_key')],
            null,
            null,
            null,
            null,
            $request,
        );

        return ApiResponse::success(['fields' => $fields]);
    }

    public function import(Request $request, string $storeSku): JsonResponse
    {
        $this->assertCanManage($request);
        if ($denied = $this->platformCardKeyManageDenied($request)) {
            return $denied;
        }
        $sku = $this->sku($request, $storeSku);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $member = $this->currentMember($request);
        $result = $this->imports->importFromRows(
            CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id),
            XlsxSpreadsheet::read($data['file']),
            CardKeyBatch::SOURCE_EXCEL,
            $request->file('file')?->getClientOriginalName(),
            'store_member',
            $member->user_id,
            $this->actorName($member),
            $data['note'] ?? null,
            $request,
        );
        $this->retryStockout($result['batch']);

        return ApiResponse::success([
            'batch_id' => $result['batch']->public_id,
            'imported' => $result['imported'],
            'duplicates' => $result['duplicates'],
            'invalid' => $result['invalid'],
            'fields' => $result['fields'],
        ], 201);
    }

    public function importText(Request $request, string $storeSku): JsonResponse
    {
        $this->assertCanManage($request);
        if ($denied = $this->platformCardKeyManageDenied($request)) {
            return $denied;
        }
        $sku = $this->sku($request, $storeSku);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:200000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $member = $this->currentMember($request);
        $result = $this->imports->importFromRows(
            CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id),
            $this->imports->parseText($data['text']),
            CardKeyBatch::SOURCE_TEXT,
            null,
            'store_member',
            $member->user_id,
            $this->actorName($member),
            $data['note'] ?? null,
            $request,
        );
        $this->retryStockout($result['batch']);

        return ApiResponse::success([
            'batch_id' => $result['batch']->public_id,
            'imported' => $result['imported'],
            'duplicates' => $result['duplicates'],
            'invalid' => $result['invalid'],
            'fields' => $result['fields'],
        ], 201);
    }

    public function template(Request $request, string $storeSku): Response
    {
        $sku = $this->sku($request, $storeSku);
        $fields = $this->fields->fields(CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id));
        $headers = array_column($fields, 'field_key');
        $csv = XlsxSpreadsheet::writeCsv([$headers, array_map(fn (string $key): string => '示例'.$key, $headers)]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="card-key-template.csv"',
        ]);
    }

    public function items(Request $request, string $storeSku): JsonResponse
    {
        $sku = $this->sku($request, $storeSku);
        $data = $request->validate([
            'status' => ['nullable', Rule::in([CardKeyItem::STATUS_AVAILABLE, CardKeyItem::STATUS_SOLD, CardKeyItem::STATUS_VOIDED])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $scope = CardKeyScope::store((int) $this->currentStore($request)->id, (int) $sku->id);
        $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();
        if ($stock === null) {
            return ApiResponse::success(['items' => [], 'pagination' => ['page' => 1, 'page_size' => 20, 'total' => 0, 'last_page' => 1]]);
        }
        $paginator = CardKeyItem::query()
            ->where('card_key_stock_id', $stock->id)
            ->when(! empty($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (CardKeyItem $item): array => [
                'id' => $item->public_id,
                'masked_preview' => $item->masked_preview,
                'status' => $item->status,
                'sold_at' => $item->sold_at?->toIso8601String(),
                'created_at' => $item->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function revokeBatch(Request $request, CardKeyBatch $batch): JsonResponse
    {
        $this->assertCanManage($request);
        if ($denied = $this->platformCardKeyManageDenied($request)) {
            return $denied;
        }
        $store = $this->currentStore($request);
        $stock = CardKeyStock::query()->find($batch->card_key_stock_id);
        if ($stock === null || $stock->owner_type !== CardKeyStock::OWNER_STORE || (int) $stock->store_id !== (int) $store->id) {
            throw ValidationException::withMessages(['batch' => '批次不属于当前门店。']);
        }
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $member = $this->currentMember($request);
        $revoked = $this->imports->revokeBatch($batch, 'store_member', $member->user_id, $this->actorName($member), $data['note'] ?? null, $request);

        return ApiResponse::success(['batch_id' => $revoked->public_id, 'status' => $revoked->status, 'voided_count' => (int) $revoked->voided_count]);
    }

    /**
     * 平台控制台账号以门店店主身份进入工作台时，卡密写操作还需具备 card_key.manage；
     * 门店店长/店员会话没有 store_console_admin 属性，仍沿用成员权限判断。
     */
    private function platformCardKeyManageDenied(Request $request): ?JsonResponse
    {
        $admin = $request->attributes->get('store_console_admin');
        if (! $admin instanceof AdminUser || $admin->hasPermission('card_key.manage')) {
            return null;
        }

        return ApiResponse::error('STORE_PERMISSION_DENIED', '当前账号没有卡密管理权限，请联系平台管理员。', 403);
    }

    /** 门店 SKU 必须属于当前门店，且已开启卡密交付。 */
    private function sku(Request $request, string $publicId): StoreProductSku
    {
        $store = $this->currentStore($request);
        $sku = StoreProductSku::query()->with('product')->where('public_id', $publicId)->first();
        if ($sku === null || $sku->product === null || (int) $sku->product->store_id !== (int) $store->id) {
            abort(404);
        }
        if (! $sku->card_key_enabled) {
            throw ValidationException::withMessages(['sku' => '该 SKU 未开启卡密交付。']);
        }

        return $sku;
    }

    private function actorName(StoreMember $member): ?string
    {
        return $member->user?->nickname;
    }

    private function retryStockout(CardKeyBatch $batch): void
    {
        $stock = CardKeyStock::query()->find($batch->card_key_stock_id);
        if ($stock !== null) {
            $this->delivery->retryStockoutForStock($stock);
        }
    }
}
