<?php

namespace App\Modules\Growth\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Modules\Growth\Services\MealDrawService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MealController
{
    private function eligible($user)
    {
        return Store::where('status', 'active')->whereHas('activeCampuses', fn ($q) => $q->where('campus_id', $user->campus_id))->select('stores.id');
    }

    private function staff($user)
    {
        return StoreMember::where('user_id', $user->id)->where('status', 'active')->whereIn('role', ['owner', 'manager', 'staff', 'cashier'])->select('store_id');
    }

    public function index(Request $r)
    {
        $u = $r->user();
        $items = DB::table('meal_draws as d')->join('stores as s', 's.id', 'd.store_id')
            ->leftJoin('meal_entries as e', fn ($j) => $j->on('e.draw_id', '=', 'd.id')->where('e.user_id', $u->id))
            ->where(fn ($q) => $q->whereNotNull('e.id')->orWhere(fn ($q) => $q->whereIn('d.store_id', $this->eligible($u))->where('d.status', 'active')->where('d.draw_at', '>', now())))
            ->select('d.id', 'd.title', 'd.requirements', 'd.mode', 'd.quota', 'd.chance', 'd.draw_at', 'd.expires_at', 's.name as store', 's.address', 'e.state', 'e.code', 'e.feedback', 'e.appeal', 'e.decision', 'e.waived_at', 'e.overdue_at', 'e.due_at', 'e.valid_until', 'd.rules', 'd.cover', 'd.price_cents', 'd.hours', 'd.reserve_hours', 'd.win_limit', 's.latitude', 's.longitude')
            ->selectSub(DB::table('meal_entries')->whereColumn('draw_id', 'd.id')->whereNotNull('code')->selectRaw('count(*)'), 'issued')
            ->orderByDesc('d.id')->get();
        foreach ($items as $row) {
            if ($row->valid_until && $row->valid_until < $row->expires_at) {
                $row->expires_at = $row->valid_until;
            }
            if ($row->state === 'won' && $row->expires_at <= now()->toDateTimeString()) {
                $row->state = 'expired';
            }
            if ($row->state !== 'won') {
                unset($row->code);
            }
            if (! $row->state && $row->issued >= $row->quota) {
                $row->state = 'sold';
            }
        }
        $stores = Store::whereIn('id', $this->staff($u))->where('status', 'active')->get(['public_id', 'name'])->toArray();

        $stats = $this->stats($this->staff($u));
        $blocked = DB::table('meal_blocks')->where('user_id', $u->id)->value('reason');

        return ApiResponse::success(compact('items', 'stores', 'stats', 'blocked'));
    }

    public function join(Request $r, int $draw, MealDrawService $service)
    {
        abort_unless(DB::table('meal_draws')->where('id', $draw)->whereIn('store_id', $this->eligible($r->user()))->exists(), 403);
        $service->join($draw, $r->user()->id);

        return ApiResponse::success();
    }

    public function redeem(Request $r)
    {
        $v = $r->validate(['code' => 'required|string|size:16', 'store' => 'required|string']);
        $u = $r->user();
        DB::transaction(function () use ($u, $v) {
            $store = Store::whereIn('id', $this->staff($u))->where('status', 'active')->where('public_id', $v['store'])->firstOrFail();
            $entry = DB::table('meal_entries')->where('code', strtoupper($v['code']))->where('state', 'won')->where('user_id', '!=', $u->id)->lockForUpdate()->first();
            abort_unless($entry && (! $entry->valid_until || $entry->valid_until > now()->toDateTimeString()) && DB::table('meal_draws')->where('id', $entry->draw_id)->where('store_id', $store->id)->where('expires_at', '>', now())->exists(), 422, '券码无效、已过期或不属于本店');
            DB::table('meal_entries')->where('id', $entry->id)->update(['state' => 'redeemed', 'due_at' => now()->addHours(DB::table('meal_draws')->where('id', $entry->draw_id)->value('hours')), 'redeemer' => $u->id, 'redeemed_at' => now(), 'updated_at' => now()]);
        });

        return ApiResponse::success();
    }

    private function image($user, $proof)
    {
        return UploadedFile::where('public_id', $proof)->where('owner_user_id', $user)->where('purpose', 'task_submission')->where('status', 'clean')->whereIn('detected_mime', ['image/jpeg', 'image/png', 'image/webp']);
    }

    public function submit(Request $r, int $draw)
    {
        $v = $r->validate(['proof' => 'required|string|max:64', 'note' => 'required|string|max:1500']);
        $uid = $r->user()->id;
        DB::transaction(function () use ($v, $uid, $draw) {
            $file = $this->image($uid, $v['proof'])->lockForUpdate()->first();
            abort_unless($file && ! DB::table('meal_entries')->where('proof', $v['proof'])->exists(), 422, '请上传新的有效图片');
            $e = DB::table('meal_entries')->where('draw_id', $draw)->where('user_id', $uid)->lockForUpdate()->first();
            abort_unless($e, 422);
            $late = $e->due_at && $e->due_at <= now()->toDateTimeString() && ! $e->waived_at;
            $ok = DB::table('meal_entries')->where('draw_id', $draw)->where('user_id', $uid)->whereIn('state', ['redeemed', 'returned'])->update($v + ['state' => 'pending', 'round' => $e->round + 1, 'overdue_at' => $e->overdue_at ?: ($late ? now() : null), 'feedback' => null, 'reviewer' => null, 'updated_at' => now()]);
            abort_unless($ok, 422, '请核销后提交，勿重复提交');
            $e->round++;
            app(MealDrawService::class)->event($e, 'submitted', '', null, $v['note']);
        });

        return ApiResponse::success();
    }

    private function platform(Request $r)
    {
        abort_unless($r->user()->hasGlobalRoleScope() && ! $r->attributes->get('campus_context_strict'), 403, '仅平台全局账号可管理');
    }

    public function manage(Request $r)
    {
        $this->platform($r);
        $stores = Store::where('status', 'active')->has('activeCampuses')->get(['public_id', 'name']);
        $items = DB::table('meal_draws as d')->join('stores as s', 's.id', 'd.store_id')->select('d.*', 's.name as store', 's.public_id as shop')->selectSub(DB::table('meal_entries')->whereColumn('draw_id', 'd.id')->selectRaw('count(*)'), 'participants')->selectSub(DB::table('meal_entries')->whereColumn('draw_id', 'd.id')->whereNotNull('code')->selectRaw('count(*)'), 'issued')->orderByDesc('d.id')->get();
        $pending = DB::table('meal_entries as e')->join('meal_draws as d', 'd.id', 'e.draw_id')->where('state', 'pending')->select('e.id', 'e.note', 'e.proof', 'd.title', 'd.requirements', 'e.redeemed_at')->get();

        return ApiResponse::success(compact('stores', 'items', 'pending') + ['appeals' => DB::table('meal_entries')->whereNotNull('appeal')->whereNull('decision')->select('id', 'draw_id', 'appeal')->get()]);
    }

    public function create(Request $r, ?int $draw = null)
    {
        $this->platform($r);
        $v = $r->validate(['cover' => 'nullable|url:https|max:1024', 'rules' => 'nullable|string|max:1000', 'price_cents' => 'nullable|integer|min:0|max:99999999', 'hours' => 'sometimes|required|integer|min:1|max:720', 'reserve_hours' => 'exclude_unless:mode,scheduled|nullable|integer|min:1|max:720', 'win_limit' => 'nullable|integer|min:1|max:1000', 'store' => 'required|string', 'title' => 'required|string|max:80', 'requirements' => 'required|string|max:1500', 'quota' => 'required|integer|min:1|max:1000', 'mode' => 'required|in:scheduled,instant', 'chance' => 'exclude_unless:mode,instant|required|integer|min:1|max:100', 'draw_at' => 'required|date_format:Y-m-d H:i:s|after:now', 'expires_at' => 'required|date_format:Y-m-d H:i:s|after:draw_at']);
        $store = Store::where('public_id', $v['store'])->where('status', 'active')->has('activeCampuses')->firstOrFail();
        unset($v['store']);
        if ($draw) {
            DB::transaction(function () use ($draw, $r, $v, $store) {
                $q = DB::table('meal_draws')->where('id', $draw);
                $d = $q->lockForUpdate()->first();
                abort_unless($d && $d->revision === $r->integer('revision') && ! $d->drawn_at && $d->status !== 'ended' && ! DB::table('meal_entries')->where('draw_id', $draw)->exists(), 409, '活动已变化或有人报名，请复制新建');
                $q->update($v + ['store_id' => $store->id, 'chance' => null, 'reserve_hours' => null, 'revision' => $d->revision + 1, 'updated_at' => now()]);
            });
        } else {
            DB::table('meal_draws')->insert($v + ['store_id' => $store->id, 'creator' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return ApiResponse::success();
    }

    public function proof(Request $r, int $entry, ControlledUploadDiskResolver $disks)
    {
        $this->platform($r);
        $e = DB::table('meal_entries')->where('id', $entry)->where('state', 'pending')->where('proof', $r->query('proof'))->first();
        abort_unless($e, 404);
        $f = $this->image($e->user_id, $e->proof)->firstOrFail();

        return $disks->disk($f->disk)->response($f->quarantine_path, 'proof', ['Content-Type' => $f->detected_mime, 'Cache-Control' => 'private, no-store']);
    }

    public function review(Request $r, int $entry)
    {
        $this->platform($r);
        $v = $r->validate(['state' => 'required|in:returned,approved', 'feedback' => 'required_if:state,returned|nullable|string|max:200', 'proof' => 'required|string']);
        DB::transaction(function () use ($entry, $r, $v) {
            $e = DB::table('meal_entries')->where('id', $entry)->lockForUpdate()->first();
            $hours = $e ? DB::table('meal_draws')->where('id', $e->draw_id)->value('hours') : 24;
            $ok = DB::table('meal_entries')->where('id', $entry)->where('state', 'pending')->where('proof', $v['proof'])->update($v + ['due_at' => $v['state'] === 'returned' ? now()->addHours($hours) : null, 'reviewer' => $r->user()->id, 'updated_at' => now()]);
            abort_unless($ok, 409, '凭证已变化，请刷新');
            app(MealDrawService::class)->event($e, $v['state'], $v['state'] === 'approved' ? '任务审核通过。' : '请补交：'.$v['feedback'], $r->user()->id, $v['feedback'] ?? null);
        });

        return ApiResponse::success();
    }

    private function stats($stores)
    {
        return DB::table('meal_draws as d')->leftJoin('meal_entries as e', 'd.id', 'e.draw_id')->join('stores as s', 's.id', 'd.store_id')->whereIn('d.store_id', $stores)
            ->groupBy('s.public_id', 'd.id', 'd.title')->selectRaw("s.public_id as shop,d.id,d.title,count(e.id) as total,count(e.won_at) as won,count(e.redeemed_at) as used,sum(case when e.state='approved' then 1 else 0 end) as completed")->get();
    }

    public function lifecycle(Request $r, int $draw)
    {
        $this->platform($r);
        $v = $r->validate(['status' => 'required|in:active,paused,hidden,ended', 'revision' => 'required|integer']);
        $ok = DB::table('meal_draws')->where('id', $draw)->where('revision', $v['revision'])->where('status', '!=', 'ended')->where('draw_at', '>', now())
            ->update(['status' => $v['status'], 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
        abort_unless($ok, 409, '活动已结束或发生变化，请刷新');

        return ApiResponse::success();
    }

    public function records(Request $r, int $draw)
    {
        $this->platform($r);
        $entries = DB::table('meal_entries as e')->join('users as u', 'u.id', 'e.user_id')->leftJoin('meal_blocks as b', 'b.user_id', 'e.user_id')
            ->where('e.draw_id', $draw)->select('u.nickname', 'u.public_id', 'e.id', 'e.created_at', 'e.state', 'e.won_at', 'e.redeemed_at', 'e.redeemer', 'e.due_at', 'e.overdue_at', 'e.appeal', 'e.decision', 'e.waived_at', 'b.reason')->orderByDesc('e.id')->get();
        $events = DB::table('meal_events')->whereIn('entry_id', $entries->pluck('id'))->orderBy('id')->get()->groupBy('entry_id');
        foreach ($entries as $e) {
            $e->events = $events->get($e->id, []);
        }

        return ApiResponse::success(['items' => $entries]);
    }

    public function appeal(Request $r, int $draw)
    {
        $text = $r->validate(['appeal' => 'required|string|max:500']);
        $uid = $r->user()->id;
        $blocked = DB::table('meal_blocks')->where('user_id', $uid)->exists();
        $ok = DB::table('meal_entries')->where('draw_id', $draw)->where('user_id', $uid)->whereNull('appeal')->when(! $blocked, fn ($q) => $q->whereNotNull('overdue_at')->whereNull('waived_at')->where('state', '!=', 'approved'))->update($text);
        abort_unless($ok, 422, '没有可申诉的限制或已申诉');

        return ApiResponse::success();
    }

    public function resolve(Request $r, int $entry)
    {
        $this->platform($r);
        $v = $r->validate(['action' => 'required|in:block,unblock,waive,reject', 'reason' => 'required|string|max:200']);
        DB::transaction(function () use ($r, $entry, $v) {
            $q = DB::table('meal_entries')->where('id', $entry);
            $e = $q->lockForUpdate()->first();
            abort_unless($e, 404);
            $admin = $r->user()->id;
            $blocks = DB::table('meal_blocks')->where('user_id', $e->user_id);
            switch ($v['action']) {
                case 'block':abort_if($blocks->exists(), 409);
                    DB::table('meal_blocks')->insert(['user_id' => $e->user_id, 'reason' => $v['reason'], 'admin_id' => $admin, 'created_at' => now()]);
                    break;
                case 'unblock':abort_unless($blocks->delete(), 409);
                    break;
                case 'waive':abort_unless($e->overdue_at && ! $e->waived_at, 409);
                    $q->update(['waived_at' => now()]);
                    break;
                case 'reject':abort_unless($e->appeal && ! $e->decision, 409);
                    break;
            }
            if ($e->appeal && ! $e->decision && $v['action'] !== 'block') {
                $q->update(['decision' => $v['reason']]);
            }
            DB::table('meal_events')->insert(['entry_id' => $entry, 'kind' => $v['action'], 'round' => DB::table('meal_events')->where('entry_id', $entry)->where('kind', $v['action'])->count() + 1, 'admin_id' => $admin, 'detail' => $v['reason'], 'created_at' => now()]);
        });

        return ApiResponse::success();
    }
}
