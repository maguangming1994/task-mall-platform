<?php

namespace App\Modules\CampusAddress\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\CampusAddress\Models\CampusAddressNode;
use App\Modules\CampusAddress\Services\CampusAddressFeeImportService;
use App\Modules\CampusAddress\Services\CampusAddressService;
use App\Modules\CampusAddress\Services\CampusAddressSpreadsheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AdminCampusAddressController extends Controller
{
    public function __construct(private readonly CampusAddressService $addresses) {}

    public function show(Request $request): JsonResponse
    {
        $campus = $this->campus($request);

        return ApiResponse::success([
            'campus' => ['id' => $campus->public_id, 'name' => $campus->name],
            'settings' => $this->addresses->presentSettings($this->addresses->settings($campus->id)),
            'nodes' => $this->addresses->tree($campus->id),
        ]);
    }

    public function updateSettings(Request $request, AuditLogger $audit): JsonResponse
    {
        $campus = $this->campus($request);
        $data = $request->validate([
            'address_mode' => ['required', Rule::in(['default', 'specific'])],
            'delivery_fee_mode' => ['required', Rule::in(['default', 'specific'])],
            'runner_fee_mode' => ['required', Rule::in(['default', 'specific'])],
        ]);
        $settings = $this->addresses->settings($campus->id);
        $before = $this->addresses->presentSettings($settings);
        $settings->fill($data)->save();
        $after = $this->addresses->presentSettings($settings);
        $audit->record($request->user(), 'campus_address.settings_update', 'campus', $campus->public_id, $before, $after);

        return ApiResponse::success($after, 200, '特定地址模式已保存。');
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $campus = $this->campus($request);
        $data = $this->validateNode($request);
        $node = DB::transaction(fn () => $this->createNode($campus, $data));
        $audit->record($request->user(), 'campus_address.node_create', 'campus_address_node', $node->public_id, null, $this->addresses->presentNode($node));

        return ApiResponse::success($this->addresses->presentNode($node), 201, '地址节点已创建。');
    }

    public function batchStore(Request $request, AuditLogger $audit): JsonResponse
    {
        $campus = $this->campus($request);
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string'],
            'parent_id' => ['nullable', 'string', 'size:26'],
            'names' => ['required', 'array', 'min:1', 'max:100'],
            'names.*' => ['required', 'string', 'min:1', 'max:80', 'distinct'],
            'delivery_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'runner_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        $created = [];
        $skipped = [];
        DB::transaction(function () use ($campus, $data, &$created, &$skipped): void {
            $parent = $this->parent($campus, $data['parent_id'] ?? null);
            foreach ($data['names'] as $rawName) {
                $name = trim($rawName);
                $exists = CampusAddressNode::query()->where('campus_id', $campus->id)
                    ->where('name', $name)
                    ->when($parent, fn ($query) => $query->where('parent_id', $parent->id), fn ($query) => $query->whereNull('parent_id'))
                    ->exists();
                if ($exists) {
                    $skipped[] = $name;

                    continue;
                }
                $created[] = $this->createNode($campus, [...$data, 'name' => $name], $parent);
            }
        });
        $audit->record($request->user(), 'campus_address.node_batch_create', 'campus', $campus->public_id, null, [
            'created' => array_map(fn (CampusAddressNode $node) => $node->public_id, $created), 'skipped' => $skipped,
        ]);

        return ApiResponse::success([
            'items' => array_map(fn (CampusAddressNode $node) => $this->addresses->presentNode($node), $created),
            'created_count' => count($created), 'skipped_names' => $skipped,
        ], 201, '批量新增已完成。');
    }

    public function update(Request $request, CampusAddressNode $node, AuditLogger $audit): JsonResponse
    {
        $campus = $this->campus($request);
        $this->authorizeNode($campus, $node);
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string'],
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'delivery_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'runner_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'sort_order' => ['required', 'integer', 'min:-9999', 'max:9999'],
        ]);
        $data['name'] = trim($data['name']);
        if (($data['status'] ?? null) === 'disabled' && $node->children()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['status' => ['请先停用该楼栋下的点位。']]);
        }
        $duplicate = CampusAddressNode::query()->where('campus_id', $campus->id)->where('name', $data['name'])->whereKeyNot($node->id)
            ->when($node->parent_id, fn ($query) => $query->where('parent_id', $node->parent_id), fn ($query) => $query->whereNull('parent_id'))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => ['同一层级下已存在同名地址。']]);
        }
        $before = $this->addresses->presentNode($node);
        $node->update($data);
        $after = $this->addresses->presentNode($node->fresh());
        $audit->record($request->user(), 'campus_address.node_update', 'campus_address_node', $node->public_id, $before, $after);

        return ApiResponse::success($after, 200, '地址节点与费用已保存。');
    }

    public function template(Request $request, CampusAddressSpreadsheetService $spreadsheet): Response
    {
        $campus = $this->campus($request);
        $nodes = CampusAddressNode::query()->where('campus_id', $campus->id)->with('parent')->orderBy('sort_order')->orderBy('id')->get();
        $content = $spreadsheet->template($campus, $nodes, $this->addresses);

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="campus-address-fees.xlsx"',
            'Content-Length' => strlen($content),
        ]);
    }

    public function previewImport(Request $request, CampusAddressFeeImportService $imports): JsonResponse
    {
        $campus = $this->campus($request);
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:4096'],
        ]);

        return ApiResponse::success($imports->preview($campus, $request->user(), $data['file']));
    }

    public function commitImport(Request $request, CampusAddressFeeImportService $imports, AuditLogger $audit): JsonResponse
    {
        $campus = $this->campus($request);
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string'],
            'preview_token' => ['required', 'string', 'size:64'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $result = $imports->commit($campus, $request->user(), $data['preview_token']);
        $audit->record($request->user(), 'campus_address.fee_import', 'campus', $campus->public_id, null, $result);

        return ApiResponse::success($result, 200, '费用已按预览结果全量导入。');
    }

    private function validateNode(Request $request): array
    {
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string'],
            'parent_id' => ['nullable', 'string', 'size:26'],
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'delivery_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'runner_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'sort_order' => ['sometimes', 'integer', 'min:-9999', 'max:9999'],
        ]);
        $data['name'] = trim($data['name']);

        return $data;
    }

    private function createNode(Campus $campus, array $data, ?CampusAddressNode $parent = null): CampusAddressNode
    {
        $parent ??= $this->parent($campus, $data['parent_id'] ?? null);
        $duplicate = CampusAddressNode::query()->where('campus_id', $campus->id)->where('name', $data['name'])
            ->when($parent, fn ($query) => $query->where('parent_id', $parent->id), fn ($query) => $query->whereNull('parent_id'))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => ['同一层级下已存在同名地址。']]);
        }

        return CampusAddressNode::query()->create([
            'campus_id' => $campus->id, 'parent_id' => $parent?->id, 'level' => $parent ? 3 : 2,
            'name' => $data['name'], 'delivery_fee_cents' => $data['delivery_fee_cents'] ?? null,
            'runner_fee_cents' => $data['runner_fee_cents'] ?? null, 'status' => $data['status'] ?? 'active',
            'sort_order' => $data['sort_order'] ?? 0,
        ]);
    }

    private function parent(Campus $campus, ?string $publicId): ?CampusAddressNode
    {
        if (! $publicId) {
            return null;
        }
        $parent = CampusAddressNode::query()->where('campus_id', $campus->id)->where('public_id', $publicId)->first();
        if ($parent === null || $parent->parent_id !== null) {
            throw ValidationException::withMessages(['parent_id' => ['上级地址必须是本校区的楼栋。']]);
        }

        return $parent;
    }

    private function campus(Request $request): Campus
    {
        $campusId = $request->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            return Campus::query()->findOrFail($campusId);
        }
        $publicId = (string) ($request->input('campus_id') ?? $request->query('campus_id') ?? '');
        if ($publicId !== '') {
            return Campus::query()->where('public_id', $publicId)->firstOrFail();
        }

        throw ValidationException::withMessages(['campus_id' => ['请先选择要配置的校区。']]);
    }

    private function authorizeNode(Campus $campus, CampusAddressNode $node): void
    {
        abort_unless((int) $node->campus_id === (int) $campus->id, 404);
    }
}
