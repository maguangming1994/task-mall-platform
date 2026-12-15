<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\ExpressPickup\Printers\PrinterManager;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
use App\Modules\Order\Models\Order;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StorePrinter;
use App\Modules\Store\Models\StorePrinterPrintJob;
use App\Modules\Store\Services\StoreReceiptPrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminStorePrinterController extends Controller
{
    public function index(Request $request, PrinterManager $printers): JsonResponse
    {
        $storeId = null;
        if ($request->filled('store_id')) {
            $storeId = Store::query()->where('public_id', (string) $request->query('store_id'))->value('id');
        }

        $query = StorePrinter::query()
            ->with('store')
            ->latest('id')
            ->when($storeId !== null, fn ($builder) => $builder->where('store_id', $storeId))
            ->when($storeId === null && $request->filled('store_id'), fn ($builder) => $builder->whereRaw('1 = 0'))
            ->when($request->filled('status'), fn ($builder) => $builder->where('status', (string) $request->query('status')));

        return ApiResponse::success([
            'items' => $query->limit(100)->get()->map(fn (StorePrinter $printer): array => $this->present($printer))->all(),
            'vendors' => collect(StorePrinter::VENDORS)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
                'ready' => $printers->isReady($code),
            ])->values()->all(),
            'variables' => collect(ReceiptTemplateRenderer::STORE_VARIABLES)->map(fn (string $label, string $key): array => [
                'key' => '${'.$key.'}',
                'label' => $label,
            ])->values()->all(),
            'default_template' => app(StoreReceiptPrintService::class)->defaultTemplate(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StoreReceiptPrintService $receipts): JsonResponse
    {
        $data = $this->validatePrinter($request);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $store = Store::query()->where('public_id', $data['store_id'])->firstOrFail();

        $printer = DB::transaction(function () use ($data, $store, $admin, $receipts): StorePrinter {
            if ((bool) ($data['is_default'] ?? false)) {
                StorePrinter::query()->where('store_id', $store->id)->update(['is_default' => false]);
            }
            $printer = new StorePrinter([
                'store_id' => $store->id,
                'campus_id' => $store->campus_id,
                'name' => $data['name'],
                'vendor' => $data['vendor'],
                'sn' => $data['sn'],
                'username' => $data['username'] ?? null,
                'paper_width' => (int) ($data['paper_width'] ?? 58),
                'template' => $data['template'] ?? $receipts->defaultTemplate(),
                'is_default' => (bool) ($data['is_default'] ?? false),
                'status' => $data['status'] ?? 'enabled',
                'created_by_admin_id' => $admin->id,
                'updated_by_admin_id' => $admin->id,
            ]);
            $printer->setSecret($data['secret'] ?? null);
            $printer->save();

            return $printer;
        });

        $presented = $this->present($printer->fresh('store'));
        $audit->record($admin, 'store.printer.create', 'store_printer', $printer->public_id, null, $presented, '新增门店小票机。');

        return ApiResponse::success($presented, 201, '门店小票机已创建。');
    }

    public function update(Request $request, StorePrinter $storePrinter, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePrinter($request, true);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->present($storePrinter);

        DB::transaction(function () use ($data, $storePrinter, $admin): void {
            if ((bool) ($data['is_default'] ?? false)) {
                StorePrinter::query()
                    ->where('store_id', $storePrinter->store_id)
                    ->where('id', '!=', $storePrinter->id)
                    ->update(['is_default' => false]);
            }
            $storePrinter->fill([
                'name' => $data['name'] ?? $storePrinter->name,
                'vendor' => $data['vendor'] ?? $storePrinter->vendor,
                'sn' => $data['sn'] ?? $storePrinter->sn,
                'username' => $data['username'] ?? $storePrinter->username,
                'paper_width' => (int) ($data['paper_width'] ?? $storePrinter->paper_width),
                'template' => $data['template'] ?? $storePrinter->template,
                'is_default' => (bool) ($data['is_default'] ?? $storePrinter->is_default),
                'status' => $data['status'] ?? $storePrinter->status,
                'updated_by_admin_id' => $admin->id,
            ]);
            if (! empty($data['secret'])) {
                $storePrinter->setSecret((string) $data['secret']);
            } elseif (! empty($data['clear_secret'])) {
                $storePrinter->setSecret(null);
            }
            $storePrinter->save();
        });

        $after = $this->present($storePrinter->fresh('store'));
        $audit->record($admin, 'store.printer.update', 'store_printer', $storePrinter->public_id, $before, $after, '编辑门店小票机。');

        return ApiResponse::success($after, 200, '门店小票机已保存。');
    }

    public function destroy(Request $request, StorePrinter $storePrinter, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->present($storePrinter);
        $id = $storePrinter->public_id;
        $storePrinter->delete();
        $audit->record($admin, 'store.printer.delete', 'store_printer', $id, $before, null, '删除门店小票机。');

        return ApiResponse::success(['id' => $id], 200, '门店小票机已删除。');
    }

    public function test(Request $request, StorePrinter $storePrinter, StoreReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $receipts->testPrinter($storePrinter);
        $audit->record($admin, 'store.printer.test', 'store_printer', $storePrinter->public_id, null, $result, '测试门店小票机连接。');

        return ApiResponse::success([
            'ok' => $result['ok'],
            'message' => $result['message'],
            'printer' => $this->present($storePrinter->fresh('store')),
        ], $result['ok'] ? 200 : 422);
    }

    public function preview(Request $request, StoreReceiptPrintService $receipts): JsonResponse
    {
        $data = $request->validate([
            'template' => ['nullable', 'string', 'max:20000'],
            'paper_width' => ['nullable', 'integer', Rule::in([58, 80])],
            'store_id' => ['nullable', 'string', 'max:64'],
        ]);
        $storeId = 0;
        if (! empty($data['store_id'])) {
            $store = Store::query()->where('public_id', $data['store_id'])->first();
            if ($store === null) {
                throw ValidationException::withMessages(['store_id' => ['门店不存在或无权访问。']]);
            }
            $storeId = (int) $store->id;
        }

        return ApiResponse::success([
            'content' => $receipts->preview($data['template'] ?? null, (int) ($data['paper_width'] ?? 58), $storeId),
        ]);
    }

    public function jobs(Request $request): JsonResponse
    {
        $storeId = null;
        if ($request->filled('store_id')) {
            $storeId = Store::query()->where('public_id', (string) $request->query('store_id'))->value('id');
        }

        $query = StorePrinterPrintJob::query()
            ->with(['store', 'printer', 'order'])
            ->latest('id')
            ->when($storeId !== null, fn ($builder) => $builder->where('store_id', $storeId))
            ->when($storeId === null && $request->filled('store_id'), fn ($builder) => $builder->whereRaw('1 = 0'))
            ->when($request->filled('status'), fn ($builder) => $builder->where('status', (string) $request->query('status')))
            ->when($request->filled('order_no'), fn ($builder) => $builder->whereHas('order', fn ($order) => $order->where('order_no', 'like', '%'.(string) $request->query('order_no').'%')))
            ->when($request->filled('created_from'), fn ($builder) => $builder->where('created_at', '>=', (string) $request->query('created_from')))
            ->when($request->filled('created_to'), fn ($builder) => $builder->where('created_at', '<=', (string) $request->query('created_to').' 23:59:59'));

        $paginator = $query->paginate(min(50, max(1, (int) $request->query('page_size', 20))), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StorePrinterPrintJob $job): array => $this->presentJob($job))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function reprint(Request $request, StorePrinterPrintJob $job, StoreReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $newJob = $receipts->reprintJob($job, $admin);
        $presented = $this->presentJob($newJob->fresh(['store', 'printer', 'order']));
        $audit->record($admin, 'store.printer.reprint', 'store_printer_job', $newJob->public_id, null, $presented, '重打门店小票。');

        return ApiResponse::success($presented, 200, '小票已重打。');
    }

    public function printOrder(Request $request, Order $order, StoreReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['nullable', 'string', 'max:64'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $storeId = null;
        if (! empty($data['store_id'])) {
            $storeId = Store::query()->where('public_id', $data['store_id'])->value('id');
            if ($storeId === null) {
                throw ValidationException::withMessages(['store_id' => ['门店不存在或无权访问。']]);
            }
        }

        $job = $receipts->printOrder($order, $storeId !== null ? (int) $storeId : null, 'manual', $admin);
        if ($job === null) {
            throw ValidationException::withMessages(['order' => ['当前订单暂不支持打印门店小票。']]);
        }

        $presented = $this->presentJob($job->fresh(['store', 'printer', 'order']));
        $audit->record($admin, 'store.order.print', 'store_printer_job', $job->public_id, null, $presented, '后台补打门店订单小票。');

        return ApiResponse::success($presented, 200, '门店小票已打印。');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePrinter(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'store_id' => [$required, 'string', 'max:64'],
            'name' => [$required, 'string', 'max:60'],
            'vendor' => [$required, Rule::in(array_keys(StorePrinter::VENDORS))],
            'sn' => [$required, 'string', 'max:64'],
            'username' => ['nullable', 'string', 'max:64'],
            'secret' => ['nullable', 'string', 'max:200'],
            'clear_secret' => ['nullable', 'boolean'],
            'paper_width' => ['nullable', 'integer', Rule::in([58, 80])],
            'template' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', Rule::in(['enabled', 'disabled'])],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * 返回小票机明文凭据供超级管理员核对并复制到本地环境。
     * 普通列表仍只返回 secret_configured，本接口每次调用写审计日志。
     */
    public function reveal(Request $request, StorePrinter $storePrinter, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $this->isSuperAdmin($admin)) {
            return ApiResponse::error('ADMIN_PERMISSION_DENIED', '仅超级管理员可查看完整密钥。', 403);
        }

        $secret = $storePrinter->secret();
        $fields = [
            'vendor' => ['value' => $storePrinter->vendor, 'source' => 'configuration'],
            'sn' => ['value' => $storePrinter->sn, 'source' => 'configuration'],
            'username' => ['value' => $storePrinter->username, 'source' => 'configuration'],
            'paper_width' => ['value' => (string) $storePrinter->paper_width, 'source' => 'configuration'],
            'secret' => ['value' => $secret, 'source' => filled($secret) ? 'backend' : 'none'],
        ];
        $audit->record($admin, 'store.printer.reveal', 'store_printer', $storePrinter->public_id, null, [
            'fields' => array_keys(array_filter($fields, static fn (array $field): bool => filled($field['value']))),
        ], '超级管理员查看门店小票机完整密钥。');

        return ApiResponse::success(['provider' => 'store_printer', 'fields' => $fields]);
    }

    private function isSuperAdmin(mixed $admin): bool
    {
        return $admin instanceof AdminUser && $admin->roles()->where('code', 'super_admin')->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StorePrinter $printer): array
    {
        return [
            'id' => $printer->public_id,
            'store' => $printer->store === null ? null : [
                'id' => $printer->store->public_id,
                'name' => $printer->store->name,
            ],
            'campus_id' => $printer->campus_id,
            'name' => $printer->name,
            'vendor' => $printer->vendor,
            'vendor_label' => StorePrinter::VENDORS[$printer->vendor] ?? $printer->vendor,
            'sn' => $printer->sn,
            'username' => $printer->username,
            'secret_configured' => $printer->secret_encrypted !== null && $printer->secret_encrypted !== '',
            'paper_width' => $printer->paper_width,
            'template' => $printer->template,
            'is_default' => (bool) $printer->is_default,
            'status' => $printer->status,
            'last_test_at' => $printer->last_test_at?->toIso8601String(),
            'last_test_status' => $printer->last_test_status,
            'last_test_message' => $printer->last_test_message,
            'created_at' => $printer->created_at?->toIso8601String(),
            'updated_at' => $printer->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentJob(StorePrinterPrintJob $job): array
    {
        return [
            'id' => $job->public_id,
            'store' => $job->store === null ? null : ['id' => $job->store->public_id, 'name' => $job->store->name],
            'printer' => $job->printer === null ? null : ['id' => $job->printer->public_id, 'name' => $job->printer->name],
            'order_id' => $job->order?->public_id,
            'order_no' => $job->order?->order_no,
            'business_type' => $job->business_type,
            'source' => $job->source,
            'status' => $job->status,
            'attempts' => $job->attempts,
            'error_message' => $job->error_message,
            'content' => $job->content,
            'printed_at' => $job->printed_at?->toIso8601String(),
            'created_at' => $job->created_at?->toIso8601String(),
        ];
    }
}
