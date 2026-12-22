<?php

namespace App\Modules\Supplier;

use App\Common\Support\ApiResponse;
use App\Modules\Task\Models\Task;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;

class SupplierTaskController
{
    use SupplierAccess;

    private function operator(Request $r, bool $write = false): object
    {
        $roles = ['owner', 'operations'];
        $m = $write ? $this->writeMember($r, $roles) : $this->member($r);
        abort_unless(in_array($m->role, $roles, true) && array_intersect(json_decode($m->org->services, true), ['task', 'talent']), 403);

        return $m;
    }

    public function index(Request $r)
    {
        $m = $this->operator($r);

        $items = DB::table('supplier_task_projects')->where('supplier_id', $m->supplier_id)->orderByDesc('id')
            ->get(['public_id', 'title', 'description', 'budget_cents', 'reward_cents', 'quota', 'review_mode', 'dispatch_mode', 'status', 'reason', 'task_public_id', 'task_version_no', 'task_version_id', 'created_at']);
        $versions = $items->where('status', 'linked')->pluck('task_version_id')->filter();
        // Aggregate once per claim. A retry or a second reward type must not add another completed unit.
        $cash = DB::table('task_reward_deliveries as d')->join('task_claims as source', 'source.id', '=', 'd.task_claim_id')
            ->whereIn('source.task_version_id', $versions)->where('d.asset_type', 'wallet_cash')->where('d.status', 'delivered')
            ->groupBy('d.task_claim_id')->selectRaw('d.task_claim_id, SUM(d.amount) AS paid');
        $totals = DB::table('task_claims as c')->whereIn('c.task_version_id', $versions)
            ->join('supplier_task_projects as project', 'project.task_version_id', '=', 'c.task_version_id')
            ->leftJoinSub($cash, 'cash', 'cash.task_claim_id', '=', 'c.id')
            ->groupBy('c.task_version_id')->select('c.task_version_id')
            ->selectRaw("SUM(CASE WHEN c.status = 'approved' THEN 1 ELSE 0 END) AS approved")
            ->selectRaw("SUM(CASE WHEN c.status = 'appealed' THEN 1 ELSE 0 END) AS appeals")
            ->selectRaw("SUM(CASE WHEN COALESCE(cash.paid, 0) <> (CASE WHEN c.status = 'approved' THEN project.reward_cents ELSE 0 END) THEN 1 ELSE 0 END) AS mismatches")
            ->selectRaw('COALESCE(SUM(cash.paid), 0) AS paid')->get()->keyBy('task_version_id');
        foreach ($items as $item) {
            if ($item->status === 'linked' && $item->task_version_id) {
                $total = $totals->get($item->task_version_id);
                $approved = (int) ($total->approved ?? 0);
                $paid = (int) ($total->paid ?? 0);
                $item->reward_summary = [
                    'approved' => $approved, 'appeals' => (int) ($total->appeals ?? 0),
                    'delivered_cents' => $paid, 'difference_cents' => $approved * $item->reward_cents - $paid,
                    'mismatched_claims' => (int) ($total->mismatches ?? 0),
                ];
            }
            unset($item->task_version_id);
        }

        return ApiResponse::success(['items' => $items]);
    }

    public function projects(Request $r)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);

        return ApiResponse::success(['items' => DB::table('supplier_task_projects as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')->orderByDesc('p.id')->get(['p.*', 's.name as supplier_name', 's.code'])]);
    }

    private function record(int $project, string $actor, string $action, array $data = []): void
    {
        DB::table('supplier_task_events')->insert(['project_id' => $project, 'actor' => $actor, 'action' => $action, 'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public function store(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $m = $this->operator($r, true);
            abort_if(in_array($r->input('review_mode'), ['supplier', 'auto'], true), 422, '当前仅支持平台审核或供应商初审后平台终审。');
            $v = $r->validate(['title' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:5000'], 'budget_cents' => ['required', 'integer', 'min:1', 'max:2147483647'], 'reward_cents' => ['required', 'integer', 'min:1', 'max:2147483647'], 'quota' => ['required', 'integer', 'min:1', 'max:100000'], 'review_mode' => ['required', 'in:platform,supplier,double,auto'], 'dispatch_mode' => ['required', 'in:public,assigned']]);
            abort_if($v['budget_cents'] < $v['reward_cents'] * $v['quota'], 422, '任务预算不足');
            $id = (string) Str::ulid();
            $project = DB::table('supplier_task_projects')->insertGetId([...$v, 'supplier_id' => $m->supplier_id, 'public_id' => $id, 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now()]);
            $this->record($project, 'member:'.$m->id, 'submitted', $v);

            return ApiResponse::success(['id' => $id], 201);
        });
    }

    private function transition(object $p, string $actor, string $status, ?string $reason = null)
    {
        abort_unless($p->status === 'pending_review', 409, '项目已处理');
        DB::table('supplier_task_projects')->where('id', $p->id)->update(['status' => $status, 'reason' => $reason, 'updated_at' => now()]);
        $this->record($p->id, $actor, $status, ['reason' => $reason]);

        return ApiResponse::success();
    }

    public function withdraw(Request $r, string $id)
    {
        return DB::transaction(function () use ($r, $id) {
            $m = $this->operator($r, true);
            $p = DB::table('supplier_task_projects')->where('supplier_id', $m->supplier_id)->where('public_id', $id)->lockForUpdate()->firstOrFail();

            return $this->transition($p, 'member:'.$m->id, 'withdrawn');
        });
    }

    public function reviseReviewMode(Request $r, string $id)
    {
        $input = $r->validate(['review_mode' => 'required|in:platform,double']);

        return DB::transaction(function () use ($r, $id, $input) {
            $member = $this->operator($r, true);
            $project = DB::table('supplier_task_projects')->where('supplier_id', $member->supplier_id)
                ->where('public_id', $id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($project->review_mode, ['supplier', 'auto'], true)
                && in_array($project->status, ['approved', 'pending_review', 'returned'], true)
                && ! $project->task_version_id && ! $project->task_public_id, 409, '项目状态已变化，请刷新。');
            DB::table('supplier_task_projects')->where('id', $project->id)->update([
                ...$input, 'status' => 'pending_review', 'reason' => null, 'updated_at' => now(),
            ]);
            $this->record($project->id, 'member:'.$member->id, 'review_mode_changed', [
                'from' => $project->review_mode, 'to' => $input['review_mode'], 'previous_status' => $project->status,
            ]);

            return ApiResponse::success();
        });
    }

    public function link(Request $r, string $id)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);
        $input = $r->validate(['task_id' => 'required|ulid']);

        return DB::transaction(function () use ($r, $id, $input) {
            $query = DB::table('supplier_task_projects')->where('public_id', $id);
            $org = DB::table('suppliers')->where('id', (clone $query)->firstOrFail()->supplier_id)->lockForUpdate()->firstOrFail();
            $project = $query->lockForUpdate()->firstOrFail();
            abort_unless($org->status === 'active' && $project->status === 'approved' && ! $project->task_public_id, 409, '仅启用中的供应商可关联已审核且未关联的项目');
            $task = Task::query()->where('public_id', $input['task_id'])->lockForUpdate()->firstOrFail();
            abort_unless($task->status === 'published' && $task->published_version_no, 409, '任务尚未发布或已暂停');
            abort_if(DB::table('supplier_task_projects')->where('task_public_id', $task->public_id)->exists(), 409, '该任务已有对应项目');
            $version = $task->versions()->where('version_no', $task->published_version_no)->firstOrFail();
            $content = $version->content;
            if ($project->review_mode === 'double') {
                abort_if(DB::table('task_claims')->where('task_version_id', $version->id)->exists(), 409, '双审任务须在首次领取前关联');
            }
            abort_unless(in_array($project->review_mode, ['platform', 'double'], true) && ($content['verification_mode'] ?? null) === 'manual' && ($content['participation_mode'] ?? null) === 'claim_and_submit', 422, '目前仅支持平台审核或双审的人工领取提交任务');
            abort_unless(($content['dispatch_mode'] ?? 'public') === $project->dispatch_mode && ($project->dispatch_mode !== 'assigned' || ! empty($content['assignee_ids'])), 422, '派发方式不匹配或未指定用户');
            $amount = collect($content['rewards'] ?? [])->where('type', 'wallet_balance')->sum('balance_amount');
            abort_unless(($content['title'] ?? null) === $project->title && (int) ($content['reward_quota_total'] ?? 0) === $project->quota && $amount === $project->reward_cents, 422, '请核对任务名称、份数及单份余额奖励');
            $binding = ['task_public_id' => $task->public_id, 'task_version_no' => $task->published_version_no];
            DB::table('supplier_task_projects')->where('id', $project->id)->update([...$binding, 'task_version_id' => $version->id, 'status' => 'linked', 'updated_at' => now()]);
            $this->record($project->id, 'admin:'.$r->user()->id, 'linked', $binding);

            return ApiResponse::success($binding);
        });
    }

    private function proofQueue(object $member)
    {
        abort_unless(in_array($member->role, ['owner', 'review'], true) && array_intersect(json_decode($member->org->services, true), ['task', 'talent']), 403);

        return DB::table('task_submissions as s')
            ->join('task_claims as c', 'c.id', '=', 's.task_claim_id')
            ->join('supplier_task_projects as p', 'p.task_version_id', '=', 'c.task_version_id')
            ->where('p.supplier_id', $member->supplier_id)->where('p.status', 'linked')->where('p.review_mode', 'double')
            ->whereIn('s.status', ['submitted', 'reviewing'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('supplier_task_events as e')->whereColumn('e.submission_id', 's.id'))
            ->select('s.id', 's.public_id', 's.content_snapshot', 's.file_public_ids', 's.submission_no', 'p.id as project_id', 'p.title');
    }

    public function proofs(Request $r)
    {
        $items = $this->proofQueue($this->member($r))->orderBy('s.id')->limit(100)->get()->map(function ($row) {
            $text = json_decode($row->content_snapshot, true)['text'] ?? '';

            return ['id' => $row->public_id, 'title' => $row->title, 'number' => $row->submission_no,
                'text' => is_string($text) ? $text : '', 'files' => count(json_decode($row->file_public_ids ?? '[]', true) ?? [])];
        });

        return ApiResponse::success(['items' => $items]);
    }

    public function proofFile(Request $r, string $id, int $number, ControlledUploadDiskResolver $disks)
    {
        $member = $this->member($r);
        $row = $this->proofQueue($member)->where('s.public_id', $id)
            ->addSelect('c.user_id as claimant')->firstOrFail();
        $files = json_decode($row->file_public_ids ?? '[]', true);
        abort_unless($number > 0 && isset($files[$number - 1]), 404);
        $file = UploadedFile::query()->where('public_id', $files[$number - 1])
            ->where('owner_user_id', $row->claimant)->where('purpose', 'task_submission')->firstOrFail();
        abort_unless($file->status === 'clean', 409);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'video/mp4' => 'mp4', 'video/webm' => 'webm', 'application/pdf' => 'pdf', 'text/plain' => 'txt'];
        $mime = $file->detected_mime;
        abort_unless(isset($types[$mime]), 415);
        try {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
        } catch (UnableToReadFile) {
            $stream = null;
        }
        abort_unless(is_resource($stream), 503);
        // Record authorization to open the file, not a completed download or an initial decision.
        DB::table('supplier_events')->insert([
            'supplier_id' => $member->supplier_id, 'actor' => 'member:'.$member->id,
            'action' => 'proof_opened', 'subject' => $row->public_id.':'.$number, 'created_at' => now(),
        ]);

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 'proof-'.$number.'.'.$types[$mime], [
            'Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function inspect(Request $r, string $id)
    {
        return DB::transaction(function () use ($r, $id) {
            $member = $this->writeMember($r, ['owner', 'review']);
            $row = $this->proofQueue($member)->where('s.public_id', $id)->lockForUpdate()->firstOrFail();
            $v = $r->validate(['decision' => 'required|in:approve,reject', 'note' => 'required|string|max:500']);
            DB::table('supplier_task_events')->insert(['project_id' => $row->project_id, 'submission_id' => $row->id,
                'actor' => 'member:'.$member->id, 'action' => 'first_'.$v['decision'], 'payload' => json_encode($v, JSON_THROW_ON_ERROR), 'created_at' => now()]);

            return ApiResponse::success();
        });
    }

    public function decide(Request $r, string $id)
    {
        abort_unless($r->user()->hasGlobalRoleScope(), 403);
        $v = $r->validate(['action' => 'required|in:approve,return', 'reason' => 'required|string|max:500']);

        return DB::transaction(function () use ($r, $id, $v) {
            $query = DB::table('supplier_task_projects')->where('public_id', $id);
            $org = DB::table('suppliers')->where('id', (clone $query)->firstOrFail()->supplier_id)->lockForUpdate()->firstOrFail();
            abort_unless($org->status === 'active', 409);

            $project = $query->lockForUpdate()->firstOrFail();
            if ($r->has('review_mode') || DB::table('supplier_task_events')->where('project_id', $project->id)
                ->where('action', 'review_mode_changed')->exists()) {
                abort_unless($r->input('review_mode') === $project->review_mode, 409, '审核方式已变更，请刷新后重新核对。');
            }
            abort_if($v['action'] === 'approve' && ! in_array($project->review_mode, ['platform', 'double'], true),
                422, '当前审核方式无法关联任务，请退回供应商修改。');

            return $this->transition($project, 'admin:'.$r->user()->id, $v['action'] === 'approve' ? 'approved' : 'returned', $v['reason']);
        });
    }
}
