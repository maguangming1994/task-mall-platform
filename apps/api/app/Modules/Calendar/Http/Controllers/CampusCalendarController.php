<?php

namespace App\Modules\Calendar\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Calendar\Models\CampusCalendarEvent;
use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampusCalendarController extends Controller
{
    private function visible(Request $request): Builder
    {
        $campusId = $request->attributes->get('campus_database_id');

        return CampusCalendarEvent::query()->published()->where(function ($query) use ($campusId) {
            $query->whereNull('campus_id');
            if (is_int($campusId)) {
                $query->orWhere('campus_id', $campusId);
            }
        });
    }

    public function show(Request $request, int $event): JsonResponse
    {
        $item = $this->visible($request)->findOrFail($event);
        $minutes = $request->user() ? DB::table('campus_calendar_reminders')
            ->where('user_id', $request->user()->id)->where('event_id', $event)->value('minutes') : null;

        return ApiResponse::success([
            'event' => $item->toPublicArray(),
            'starts_at' => $item->startsAt()?->toIso8601String(),
            'reminder_minutes' => (int) $minutes,
        ]);
    }

    public function reminder(Request $request, int $event): JsonResponse
    {
        $data = $request->validate(['minutes' => ['required', 'integer', Rule::in([0, 15, 30, 60])]]);
        $minutes = (int) $data['minutes'];

        return DB::transaction(function () use ($request, $event, $minutes) {
            $item = $this->visible($request)->lockForUpdate()->findOrFail($event);
            $key = ['event_id' => $event, 'user_id' => $request->user()->id];
            $reminders = DB::table('campus_calendar_reminders');
            if ($minutes === 0) {
                $reminders->where($key)->delete();
            } else {
                $due = $item->startsAt()?->subMinutes($minutes);
                if (! $due || $due->isPast()) {
                    throw ValidationException::withMessages(['minutes' => '未设置开始时间或提醒时间已过，请重新选择。']);
                }
                $reminders->updateOrInsert($key, ['minutes' => $minutes, 'remind_at' => $due]);
            }

            return ApiResponse::success(['reminder_minutes' => $minutes]);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'type' => ['nullable', Rule::in(CampusCalendarEvent::TYPES)],
        ]);

        $campusId = $request->attributes->get('campus_database_id');
        $base = $this->visible($request);

        $from = null;
        $to = null;
        if (! empty($data['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $data['month']);
            $from = $month->copy()->startOfMonth();
            $to = $month->copy()->endOfMonth();
        } else {
            $from = ! empty($data['from']) ? Carbon::parse($data['from'])->startOfDay() : Carbon::today()->subDays(15);
            $to = ! empty($data['to']) ? Carbon::parse($data['to'])->endOfDay() : null;
        }

        $query = (clone $base)
            ->when($data['type'] ?? null, fn ($inner, $type) => $inner->where('type', $type))
            ->when($from !== null, fn ($inner) => $inner->whereDate('start_date', '<=', $to?->toDateString() ?? '9999-12-31'))
            ->when($from !== null, function ($inner) use ($from): void {
                $inner->where(fn ($nested) => $nested->whereDate('end_date', '>=', $from->toDateString())->orWhereDate('start_date', '>=', $from->toDateString()));
            })
            ->orderBy('start_date')
            ->orderByDesc('sort_order')
            ->limit(200);

        $items = $query->get()->map(fn (CampusCalendarEvent $event) => $event->toPublicArray());

        $semesterStart = CampusCalendarEvent::query()->published()
            ->when(
                is_int($campusId),
                fn ($inner) => $inner->where(fn ($nested) => $nested->where('campus_id', $campusId)->orWhereNull('campus_id')),
                fn ($inner) => $inner->whereNull('campus_id'),
            )
            ->where('type', CampusCalendarEvent::TYPE_SEMESTER)
            ->whereDate('start_date', '<=', Carbon::today()->toDateString())
            ->orderByDesc('start_date')
            ->first();

        $currentWeek = null;
        if ($semesterStart !== null) {
            $currentWeek = max(1, (int) floor($semesterStart->start_date->diffInDays(Carbon::today()) / 7) + 1);
        }

        $campus = is_int($campusId) ? Campus::query()->find($campusId, ['id', 'name']) : null;

        return ApiResponse::success([
            'items' => $items,
            'meta' => [
                'campus' => $campus === null ? null : ['id' => $campus->id, 'name' => $campus->name],
                'semester' => $semesterStart?->semester,
                'current_week' => $currentWeek,
                'week_start_date' => $semesterStart?->start_date?->toDateString(),
            ],
        ]);
    }
}
