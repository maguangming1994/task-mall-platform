<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\ExpressPickup\Printers\PrinterManager;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
use App\Modules\Order\Models\Order;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StorePrinter;
use App\Modules\Store\Models\StorePrinterPrintJob;
use App\Modules\Store\Services\StoreReceiptPrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreManagerPrinterController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, StoreReceiptPrintService $receipts, PrinterManager $printers): JsonResponse
    {
        $store = $this->currentStore($request);
        $items = StorePrinter::query()
            ->where('store_id', $store->id)
            ->latest('id')
            ->get()
            ->map(fn (StorePrinter $printer): array => $this->present($printer))
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'vendors' => collect(StorePrinter::VENDORS)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
                'ready' => $printers->isReady($code),
            ])->values()->all(),
            'variables' => collect(ReceiptTemplateRenderer::STORE_VARIABLES)->map(fn (string $label, string $key): array => [
                'key' => '${'.$key.'}',
                'label' => $label,
            ])->values()->all(),
            'default_template' => $receipts->defaultTemplate(),
        ]);
    }

    public function store(Request $request, StoreReceiptPrintService $receipts): JsonResponse
    {
        $this->assertCanManage($request);
        $data = $this->validatePrinter($request);
        $store = $this->currentStore($request);
        $printer = DB::transaction(function () use ($data, $store, $receipts): StorePrinter {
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
            ]);
            $printer->setSecret($data['secret'] ?? null);
            $printer->save();

            return $printer;
        });

        return ApiResponse::success($this->present($printer->fresh()), 201, '小票机已创建。');
    }

    public function update(Request $request, StorePrinter $printer): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $printer->store_id === (int) $this->currentStore($request)->id, 404);
        $data = $this->validatePrinter($request, true);
        DB::transaction(function () use ($data, $printer): void {
            if ((bool) ($data['is_default'] ?? false)) {
                StorePrinter::query()
                    ->where('store_id', $printer->store_id)
                    ->where('id', '!=', $printer->id)
                    ->update(['is_default' => false]);
            }
            $printer->fill([
                'name' => $data['name'] ?? $printer->name,
                'vendor' => $data['vendor'] ?? $printer->vendor,
                'sn' => $data['sn'] ?? $printer->sn,
                'username' => $data['username'] ?? $printer->username,
                'paper_width' => (int) ($data['paper_width'] ?? $printer->paper_width),
                'template' => $data['template'] ?? $printer->template,
                'is_default' => (bool) ($data['is_default'] ?? $printer->is_default),
                'status' => $data['status'] ?? $printer->status,
            ]);
            if (! empty($data['secret'])) {
                $printer->setSecret((string) $data['secret']);
            } elseif (! empty($data['clear_secret'])) {
                $printer->setSecret(null);
            }
            $printer->save();
        });

        return ApiResponse::success($this->present($printer->fresh()), 200, '小票机已保存。');
    }

    public function destroy(Request $request, StorePrinter $printer): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $printer->store_id === (int) $this->currentStore($request)->id, 404);
        $printer->delete();

        return ApiResponse::success(null, 200, '小票机已删除。');
    }

    public function test(Request $request, StorePrinter $printer, StoreReceiptPrintService $receipts): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $printer->store_id === (int) $this->currentStore($request)->id, 404);
        $result = $receipts->testPrinter($printer);

        return ApiResponse::success([
            'ok' => $result['ok'],
            'message' => $result['message'],
            'printer' => $this->present($printer->fresh()),
        ], $result['ok'] ? 200 : 422);
    }

    public function printOrder(Request $request, string $order, StoreReceiptPrintService $receipts): JsonResponse
    {
        $store = $this->currentStore($request);
        $model = Order::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $order)
            ->whereHas('items', fn ($query) => $query->where('store_id', $store->id))
            ->firstOrFail();
        $job = $receipts->printOrder($model, (int) $store->id, 'manual');
        if ($job === null) {
            throw ValidationException::withMessages(['order' => ['当前订单暂不支持打印门店小票。']]);
        }

        return ApiResponse::success($this->presentJob($job->fresh(['printer', 'order'])), 200, '门店小票已打印。');
    }

    public function retryJob(Request $request, string $job, StoreReceiptPrintService $receipts): JsonResponse
    {
        $store = $this->currentStore($request);
        $model = StorePrinterPrintJob::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $job)
            ->where('store_id', $store->id)
            ->firstOrFail();

        try {
            // 失败任务复用原记录重试，已打印成功则复制成新任务重打。
            $result = $model->status === 'failed' ? $receipts->printJob($model) : $receipts->reprintJob($model);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['job' => [mb_substr($exception->getMessage(), 0, 200)]]);
        }

        return ApiResponse::success($this->presentJob($result->fresh(['printer', 'order'])), 200, '小票已重新发送打印。');
    }

    public function jobs(Request $request): JsonResponse
    {
        $store = $this->currentStore($request);
        $status = (string) $request->query('status', '');
        $paginator = StorePrinterPrintJob::query()
            ->with(['printer', 'order'])
            ->where('store_id', $store->id)
            ->when(in_array($status, ['pending', 'printed', 'failed'], true), fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(
                min(50, max(1, (int) $request->query('page_size', 20))),
                ['*'],
                'page',
                max(1, (int) $request->query('page', 1)),
            );

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StorePrinterPrintJob $job): array => $this->presentJob($job))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function validatePrinter(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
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

    /** @return array<string, mixed> */
    private function present(StorePrinter $printer): array
    {
        return [
            'id' => $printer->public_id,
            'name' => $printer->name,
            'vendor' => $printer->vendor,
            'vendor_label' => StorePrinter::VENDORS[$printer->vendor] ?? $printer->vendor,
            'sn' => $printer->sn,
            'username' => $printer->username,
            'secret_configured' => $printer->secret_encrypted !== null && $printer->secret_encrypted !== '',
            'paper_width' => (int) $printer->paper_width,
            'template' => $printer->template,
            'is_default' => (bool) $printer->is_default,
            'status' => $printer->status,
            'last_test_at' => $printer->last_test_at?->toIso8601String(),
            'last_test_status' => $printer->last_test_status,
            'last_test_message' => $printer->last_test_message,
            'created_at' => $printer->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentJob(StorePrinterPrintJob $job): array
    {
        return [
            'id' => $job->public_id,
            'printer' => $job->printer === null ? null : ['id' => $job->printer->public_id, 'name' => $job->printer->name],
            'order_id' => $job->order?->public_id,
            'order_no' => $job->order?->order_no,
            'status' => $job->status,
            'attempts' => $job->attempts,
            'error_message' => $job->error_message,
            'content' => $job->content,
            'printed_at' => $job->printed_at?->toIso8601String(),
            'created_at' => $job->created_at?->toIso8601String(),
        ];
    }
}
