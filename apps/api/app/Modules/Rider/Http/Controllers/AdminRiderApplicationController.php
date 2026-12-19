<?php

namespace App\Modules\Rider\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\ExpressPickup\Models\ExpressPickupRunner;
use App\Modules\Rider\Models\RiderApplication;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminRiderApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([
                RiderApplication::STATUS_PENDING,
                RiderApplication::STATUS_APPROVED,
                RiderApplication::STATUS_REJECTED,
            ])],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'keyword' => ['nullable', 'string', 'max:60'],
        ]);

        $items = RiderApplication::query()
            ->with(['user:id,public_id,nickname,campus_id', 'campus:id,name'])
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['campus_id'] ?? null, fn ($query, $campusId) => $query->where('campus_id', $campusId))
            ->when($data['keyword'] ?? null, fn ($query, $keyword) => $query->where(function ($inner) use ($keyword): void {
                $inner->where('real_name', 'like', '%'.$keyword.'%')
                    ->orWhere('student_no', 'like', '%'.$keyword.'%')
                    ->orWhere('phone', 'like', '%'.$keyword.'%');
            }))
            ->orderByDesc('created_at')
            ->limit(200)
            ->get()
            ->map(fn (RiderApplication $application) => $this->serialize($application));

        $counts = RiderApplication::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ApiResponse::success([
            'items' => $items,
            'counts' => [
                'pending' => (int) ($counts[RiderApplication::STATUS_PENDING] ?? 0),
                'approved' => (int) ($counts[RiderApplication::STATUS_APPROVED] ?? 0),
                'rejected' => (int) ($counts[RiderApplication::STATUS_REJECTED] ?? 0),
            ],
        ]);
    }

    public function review(Request $request, RiderApplication $riderApplication): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['decision'] === 'reject' && trim((string) ($data['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => ['驳回时必须填写原因。']]);
        }

        DB::transaction(function () use ($request, $riderApplication, $data): void {
            $riderApplication = RiderApplication::query()->lockForUpdate()->findOrFail($riderApplication->id);
            $approved = $riderApplication->status === RiderApplication::STATUS_APPROVED;
            $runner = ExpressPickupRunner::query()->lockForUpdate()->firstOrNew([
                'campus_id' => $riderApplication->campus_id,
                'user_id' => $riderApplication->user_id,
            ]);
            if ($data['decision'] === 'approve') {
                if (! $riderApplication->campus_id || $runner->status === 'suspended') {
                    throw ValidationException::withMessages(['decision' => ['请先核实申请校区或恢复暂停的跑腿资格。']]);
                }
                $runner->fill([
                    'status' => 'active',
                    'real_name' => $riderApplication->real_name,
                    'phone' => $riderApplication->phone,
                    'applied_at' => $runner->applied_at ?? now(),
                    'reviewed_at' => now(),
                    'reviewed_by_admin_id' => $request->user()?->id,
                    'reject_reason' => null,
                ])->save();
            } elseif ($approved && $runner->exists && $runner->status === 'active') {
                $runner->update([
                    'status' => 'rejected',
                    'reject_reason' => $data['note'],
                    'reviewed_at' => now(),
                    'reviewed_by_admin_id' => $request->user()->id,
                ]);
            }

            $riderApplication->update([
                'status' => $data['decision'] === 'approve' ? RiderApplication::STATUS_APPROVED : RiderApplication::STATUS_REJECTED,
                'review_note' => $data['note'] ?? null,
                'reviewer_admin_id' => $request->user()?->id,
                'reviewed_at' => now(),
            ]);
        });

        return ApiResponse::success([
            'application' => $this->serialize($riderApplication->fresh(['user:id,public_id,nickname,campus_id', 'campus:id,name'])),
        ]);
    }

    /**
     * 管理端查看骑手证件材料（按需返回原图，不在列表中直接暴露链接）。
     */
    public function media(Request $request, RiderApplication $riderApplication, string $side, ControlledUploadDiskResolver $disks): StreamedResponse|JsonResponse
    {
        if (! in_array($side, ['front', 'back', 'student'], true)) {
            abort(404);
        }

        $fileId = match ($side) {
            'front' => $riderApplication->id_card_front_url,
            'back' => $riderApplication->id_card_back_url,
            default => $riderApplication->student_card_url,
        };
        if ($fileId === null || $fileId === '') {
            return ApiResponse::error('FILE_NOT_FOUND', '未上传该证件材料。', 404);
        }

        $file = UploadedFile::query()->where('public_id', $fileId)->first();
        if ($file === null || $file->status !== 'clean') {
            return ApiResponse::error('FILE_NOT_AVAILABLE', '证件材料尚未通过安全扫描。', 409);
        }

        return response()->streamDownload(function () use ($file, $disks): void {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $file->original_name, ['Content-Type' => $file->detected_mime ?? $file->declared_mime]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(RiderApplication $application): array
    {
        return [
            'id' => $application->public_id,
            'user' => [
                'id' => $application->user?->public_id,
                'nickname' => $application->user?->nickname,
            ],
            'campus' => $application->campus === null ? null : ['id' => $application->campus->id, 'name' => $application->campus->name],
            'real_name' => $application->real_name,
            'phone' => $application->phone,
            'student_no' => $application->student_no,
            'id_card_no' => $application->id_card_no,
            'id_card_front_url' => $application->id_card_front_url,
            'id_card_back_url' => $application->id_card_back_url,
            'student_card_url' => $application->student_card_url,
            'status' => $application->status,
            'review_note' => $application->review_note,
            'reviewed_at' => $application->reviewed_at?->toDateTimeString(),
            'created_at' => $application->created_at?->toDateTimeString(),
        ];
    }
}
