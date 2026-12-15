<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\DealerPrinter;
use App\Modules\Campus\Models\DealerPrinterPrintJob;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\DealerReceiptPrintService;
use App\Modules\ExpressPickup\Printers\PrinterManager;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminDealerPrinterController extends Controller
{
    public function index(PrinterManager $printers): JsonResponse
    {
        $query = DealerPrinter::query()->latest('id');

        return ApiResponse::success([
            'items' => $query->limit(100)->get()->map(fn (DealerPrinter $printer): array => $this->present($printer))->all(),
            'vendors' => collect(DealerPrinter::VENDORS)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
                'ready' => $printers->isReady($code),
            ])->values()->all(),
            'variables' => collect(ReceiptTemplateRenderer::DEALER_VARIABLES)->map(fn (string $label, string $key): array => [
                'key' => '${'.$key.'}',
                'label' => $label,
            ])->values()->all(),
            'default_template' => app(DealerReceiptPrintService::class)->defaultTemplate(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, DealerReceiptPrintService $receipts): JsonResponse
    {
        $data = $this->validatePrinter($request);
        /** @var AdminUser $admin */
        $admin = $request->user();

        $printer = DB::transaction(function () use ($data, $admin, $receipts): DealerPrinter {
            if ((bool) ($data['is_default'] ?? false)) {
                DealerPrinter::query()->update(['is_default' => false]);
            }
            $printer = new DealerPrinter([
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

        $presented = $this->present($printer->fresh());
        $audit->record($admin, 'dealer.printer.create', 'dealer_printer', $printer->public_id, null, $presented, '新增经销商小票机。');

        return ApiResponse::success($presented, 201, '经销商小票机已创建。');
    }

    public function update(Request $request, DealerPrinter $dealerPrinter, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePrinter($request, true);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->present($dealerPrinter);

        DB::transaction(function () use ($data, $dealerPrinter, $admin): void {
            if ((bool) ($data['is_default'] ?? false)) {
                DealerPrinter::query()->where('id', '!=', $dealerPrinter->id)->update(['is_default' => false]);
            }
            $dealerPrinter->fill([
                'name' => $data['name'] ?? $dealerPrinter->name,
                'vendor' => $data['vendor'] ?? $dealerPrinter->vendor,
                'sn' => $data['sn'] ?? $dealerPrinter->sn,
                'username' => $data['username'] ?? $dealerPrinter->username,
                'paper_width' => (int) ($data['paper_width'] ?? $dealerPrinter->paper_width),
                'template' => $data['template'] ?? $dealerPrinter->template,
                'is_default' => (bool) ($data['is_default'] ?? $dealerPrinter->is_default),
                'status' => $data['status'] ?? $dealerPrinter->status,
                'updated_by_admin_id' => $admin->id,
            ]);
            if (! empty($data['secret'])) {
                $dealerPrinter->setSecret((string) $data['secret']);
            } elseif (! empty($data['clear_secret'])) {
                $dealerPrinter->setSecret(null);
            }
            $dealerPrinter->save();
        });

        $after = $this->present($dealerPrinter->fresh());
        $audit->record($admin, 'dealer.printer.update', 'dealer_printer', $dealerPrinter->public_id, $before, $after, '编辑经销商小票机。');

        return ApiResponse::success($after, 200, '经销商小票机已保存。');
    }

    public function destroy(Request $request, DealerPrinter $dealerPrinter, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->present($dealerPrinter);
        $id = $dealerPrinter->public_id;
        $dealerPrinter->delete();
        $audit->record($admin, 'dealer.printer.delete', 'dealer_printer', $id, $before, null, '删除经销商小票机。');

        return ApiResponse::success(['id' => $id], 200, '经销商小票机已删除。');
    }

    public function test(Request $request, DealerPrinter $dealerPrinter, DealerReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $receipts->testPrinter($dealerPrinter);
        $audit->record($admin, 'dealer.printer.test', 'dealer_printer', $dealerPrinter->public_id, null, $result, '测试经销商小票机连接。');

        return ApiResponse::success([
            'ok' => $result['ok'],
            'message' => $result['message'],
            'printer' => $this->present($dealerPrinter->fresh()),
        ], $result['ok'] ? 200 : 422);
    }

    public function preview(Request $request, DealerReceiptPrintService $receipts): JsonResponse
    {
        $data = $request->validate([
            'template' => ['nullable', 'string', 'max:20000'],
            'paper_width' => ['nullable', 'integer', Rule::in([58, 80])],
        ]);

        return ApiResponse::success([
            'content' => $receipts->preview($data['template'] ?? null, (int) ($data['paper_width'] ?? 58)),
        ]);
    }

    public function jobs(Request $request): JsonResponse
    {
        $query = DealerPrinterPrintJob::query()
            ->with(['printer', 'order'])
            ->latest('id')
            ->when($request->filled('status'), fn ($builder) => $builder->where('status', (string) $request->query('status')))
            ->when($request->filled('order_no'), fn ($builder) => $builder->whereHas('order', fn ($order) => $order->where('order_no', 'like', '%'.(string) $request->query('order_no').'%')));

        $paginator = $query->paginate(min(50, max(1, (int) $request->query('page_size', 20))), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (DealerPrinterPrintJob $job): array => $this->presentJob($job))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function reprint(Request $request, DealerPrinterPrintJob $job, DealerReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $newJob = $receipts->reprintJob($job, $admin);
        $presented = $this->presentJob($newJob->fresh(['printer', 'order']));
        $audit->record($admin, 'dealer.printer.reprint', 'dealer_printer_job', $newJob->public_id, null, $presented, '重打经销商小票。');

        return ApiResponse::success($presented, 200, '小票已重打。');
    }

    public function printOrder(Request $request, DealerPurchaseOrder $order, DealerReceiptPrintService $receipts, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $job = $receipts->printOrder($order, 'manual', $admin);
        $presented = $this->presentJob($job->fresh(['printer', 'order']));
        $audit->record($admin, 'dealer.order.print', 'dealer_printer_job', $job->public_id, null, $presented, '后台补打经销商发货小票。');

        return ApiResponse::success($presented, 200, '经销商小票已打印。');
    }

    /**
     * 返回小票机明文凭据供超级管理员核对并复制到本地环境。
     * 普通列表仍只返回 secret_configured，本接口每次调用写审计日志。
     */
    public function reveal(Request $request, DealerPrinter $dealerPrinter, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $this->isSuperAdmin($admin)) {
            return ApiResponse::error('ADMIN_PERMISSION_DENIED', '仅超级管理员可查看完整密钥。', 403);
        }

        $secret = $dealerPrinter->secret();
        $fields = [
            'vendor' => ['value' => $dealerPrinter->vendor, 'source' => 'configuration'],
            'sn' => ['value' => $dealerPrinter->sn, 'source' => 'configuration'],
            'username' => ['value' => $dealerPrinter->username, 'source' => 'configuration'],
            'paper_width' => ['value' => (string) $dealerPrinter->paper_width, 'source' => 'configuration'],
            'secret' => ['value' => $secret, 'source' => filled($secret) ? 'backend' : 'none'],
        ];
        $audit->record($admin, 'dealer.printer.reveal', 'dealer_printer', $dealerPrinter->public_id, null, [
            'fields' => array_keys(array_filter($fields, static fn (array $field): bool => filled($field['value']))),
        ], '超级管理员查看经销商小票机完整密钥。');

        return ApiResponse::success(['provider' => 'dealer_printer', 'fields' => $fields]);
    }

    private function isSuperAdmin(mixed $admin): bool
    {
        return $admin instanceof AdminUser && $admin->roles()->where('code', 'super_admin')->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePrinter(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:60'],
            'vendor' => [$required, Rule::in(array_keys(DealerPrinter::VENDORS))],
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
     * @return array<string, mixed>
     */
    private function present(DealerPrinter $printer): array
    {
        return [
            'id' => $printer->public_id,
            'name' => $printer->name,
            'vendor' => $printer->vendor,
            'vendor_label' => DealerPrinter::VENDORS[$printer->vendor] ?? $printer->vendor,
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
    private function presentJob(DealerPrinterPrintJob $job): array
    {
        return [
            'id' => $job->public_id,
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
