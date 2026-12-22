<?php

namespace App\Modules\Growth\Services;

use App\Models\User;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

class MealDrawService
{
    public function event($e, string $kind, string $message, ?int $admin = null, ?string $detail = null): void
    {
        $key = ['entry_id' => $e->id, 'kind' => $kind, 'round' => $e->round];
        if (DB::table('meal_events')->where($key)->exists()) {
            return;
        }
        DB::table('meal_events')->insert($key + ['admin_id' => $admin, 'detail' => $detail, 'created_at' => now()]);
        if ($message === '') {
            return;
        }
        $title = DB::table('meal_draws')->where('id', $e->draw_id)->value('title');
        app(NotificationService::class)->create(User::findOrFail($e->user_id), 'task', 'meal_'.$kind, '霸王餐 · '.$title, $message.' 请到任务大厅「霸王餐抽奖」查看。', 'meal:'.$e->id.':'.$kind.':'.$e->round, false, ['in_app'], ['meal_draw_id' => $e->draw_id]);
    }

    private function blocked($uid, $draw): bool
    {
        if (DB::table('meal_blocks')->where('user_id', $uid)->exists()) {
            return true;
        }
        $late = DB::table('meal_entries')->where('user_id', $uid)->whereNotNull('overdue_at')->whereNull('waived_at')->where('state', '!=', 'approved')->get();

        return $late->count() > 1 || ($late->count() === 1 && (! $late[0]->skip_draw || $late[0]->skip_draw === $draw));
    }

    private function capped($uid, $d): bool
    {
        return $d->win_limit && DB::table('meal_entries')->where('user_id', $uid)->where('won_at', '>=', now()->subDays(30))->count() >= $d->win_limit;
    }

    public function join(int $id, int $user): void
    {
        $error = DB::transaction(function () use ($id, $user) {
            $d = DB::table('meal_draws')->where('id', $id)->lockForUpdate()->first();
            abort_unless($d && $d->status === 'active' && ! $d->drawn_at && $d->draw_at > now()->toDateTimeString(), 422, '活动已停止报名');
            User::lockForUpdate()->findOrFail($user);
            $entries = DB::table('meal_entries')->where('draw_id', $id);
            abort_if((clone $entries)->where('user_id', $user)->exists(), 422, '已报名，请刷新');
            abort_if($d->mode === 'instant' && $entries->whereNotNull('code')->count() >= $d->quota, 422, '名额已发完');
            abort_if(DB::table('meal_blocks')->where('user_id', $user)->exists(), 403, '报名已限制，可在我的报名中申诉');
            abort_if($this->capped($user, $d), 422, '已达本活动规定的近30天中奖上限');
            $this->overdues($user);
            if ($this->blocked($user, $id)) {
                DB::table('meal_entries')->where('user_id', $user)->whereNotNull('overdue_at')->whereNull('skip_draw')->whereNull('waived_at')->where('state', '!=', 'approved')->update(['skip_draw' => $id]);

                return '存在逾期任务，本场暂不能报名。可补交或申诉';
            }
            $eid = DB::table('meal_entries')->insertGetId(['draw_id' => $id, 'user_id' => $user, 'state' => 'joined', 'created_at' => now(), 'updated_at' => now()]);
            if ($d->mode === 'instant') {
                if (random_int(1, 100) <= $d->chance) {
                    $this->award($d, $eid);
                } else {
                    DB::table('meal_entries')->where('id', $eid)->update(['state' => 'lost']);
                }
            }

            return null;
        }, 3);
        if ($error) {
            abort(422, $error);
        }
    }

    private function award($d, $id): void
    {
        $expires = Carbon::parse($d->expires_at);
        if ($d->reserve_hours) {
            $expires = $expires->min(now()->addHours($d->reserve_hours));
        }
        $q = DB::table('meal_entries')->where('id', $id);
        $q->update(['state' => 'won', 'code' => strtoupper(bin2hex(random_bytes(8))), 'won_at' => now(), 'valid_until' => $expires, 'updated_at' => now()]);
        $this->event($q->first(), 'won', '你已中奖，请在 '.$expires->toDateTimeString().' 前到店用餐并核销。');
    }

    private function allocate($d, int $quota, string $state): void
    {
        $pool = DB::table('meal_entries')->where('draw_id', $d->id)->where('state', $state);
        $ids = (new Randomizer)->shuffleArray((clone $pool)->pluck('user_id', 'id')->keys()->all());
        foreach ($ids as $id) {
            if (! $quota) {
                break;
            }
            $uid = DB::table('meal_entries')->where('id', $id)->value('user_id');
            User::lockForUpdate()->findOrFail($uid);
            if ($this->blocked($uid, $d->id) || $this->capped($uid, $d)) {
                continue;
            }
            $this->award($d, $id);
            $quota--;
        }
        if ($state === 'joined') {
            $pool->update(['state' => $d->reserve_hours ? 'waiting' : 'lost', 'updated_at' => now()]);
        }
    }

    public function draw(int $id): void
    {
        DB::transaction(function () use ($id) {
            $d = DB::table('meal_draws')->where('id', $id)->lockForUpdate()->first();
            if (! $d || $d->mode !== 'scheduled' || $d->drawn_at || $d->draw_at > now()->toDateTimeString()) {
                return;
            }
            if ($d->expires_at > now()->toDateTimeString()) {
                $this->allocate($d, $d->quota, 'joined');
            } else {
                DB::table('meal_entries')->where('draw_id', $id)->where('state', 'joined')->update(['state' => 'lost']);
            }
            DB::table('meal_draws')->where('id', $id)->update(['drawn_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    private function overdues(?int $user = null): void
    {
        $late = DB::table('meal_entries')->whereIn('state', ['redeemed', 'returned'])
            ->whereNull('waived_at')->where('due_at', '<=', now())
            ->when($user, fn ($q) => $q->where('user_id', $user))
            ->whereNotExists(fn ($q) => $q->from('meal_events')->whereColumn('entry_id', 'meal_entries.id')
                ->whereColumn('meal_events.round', 'meal_entries.round')->where('kind', 'overdue'));

        $late->eachById(function ($row) use ($late) {
            DB::transaction(function () use ($row, $late) {
                $entry = (clone $late)->where('id', $row->id)->lockForUpdate()->first();
                if (! $entry) {
                    return;
                }
                if (! $entry->overdue_at) {
                    DB::table('meal_entries')->where('id', $entry->id)->update(['overdue_at' => now()]);
                }
                $this->event($entry, 'overdue', '餐后任务已逾期，请尽快补交图文凭证。');
            });
        });
    }

    public function drawDue(): void
    {
        $this->overdues();
        DB::table('meal_draws')->where('mode', 'scheduled')->whereNull('drawn_at')->where('draw_at', '<=', now())->eachById(function ($d) {
            $this->draw($d->id);
        });
        DB::table('meal_draws')->whereExists(fn ($q) => $q->from('meal_entries')->whereColumn('draw_id', 'meal_draws.id')->whereIn('state', ['won', 'waiting'])->where(fn ($w) => $w->where('valid_until', '<=', now())->orWhere('meal_draws.expires_at', '<=', now())))->eachById(function ($row) {
            DB::transaction(function () use ($row) {
                $d = DB::table('meal_draws')->where('id', $row->id)->lockForUpdate()->first();
                $ended = $d->expires_at <= now()->toDateTimeString();
                $pool = DB::table('meal_entries')->where('draw_id', $d->id);
                $n = (clone $pool)->where('state', 'won')->when(! $ended, fn ($q) => $q->where('valid_until', '<=', now()))->update(['state' => 'expired', 'updated_at' => now()]);
                if ($ended) {
                    $pool->where('state', 'waiting')->update(['state' => 'lost']);
                } elseif ($n && $d->reserve_hours) {
                    $this->allocate($d, $n, 'waiting');
                }
            }, 3);
        });
        foreach (['won' => 'valid_until', 'redeemed' => 'due_at', 'returned' => 'due_at'] as $state => $column) {
            $kind = $state === 'won' ? 'expiry' : 'due';
            DB::table('meal_entries')->where('state', $state)->where($column, '>', now())->where($column, '<=', now()->addHours(2))
                ->whereNotExists(fn ($q) => $q->from('meal_events')->whereColumn('entry_id', 'meal_entries.id')->whereColumn('meal_events.round', 'meal_entries.round')->where('kind', $kind))
                ->eachById(function ($row) use ($kind, $state, $column) {
                    DB::transaction(function () use ($row, $kind, $state, $column) {
                        $e = DB::table('meal_entries')->where('id', $row->id)->where('state', $state)->lockForUpdate()->first();
                        if ($e) {
                            $this->event($e, $kind, ($kind === 'expiry' ? '餐券即将过期，请核销' : '任务即将到期，请提交').'，截止 '.$e->$column.'。');
                        }
                    });
                });
        }
    }
}
