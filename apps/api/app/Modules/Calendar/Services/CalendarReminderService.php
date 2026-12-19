<?php

namespace App\Modules\Calendar\Services;

use App\Models\User;
use App\Modules\Calendar\Models\CampusCalendarEvent;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Support\Facades\DB;

class CalendarReminderService
{
    public function __construct(private NotificationService $notifications) {}

    public function dispatchDue(): void
    {
        DB::table('campus_calendar_reminders')->where('remind_at', '<=', now())
            ->lazyById(100)->each(function ($candidate) {
                try {
                    DB::transaction(function () use ($candidate) {
                        // 活动只读，不加行锁：同一活动的多条提醒曾因锁事件行被迫串行发送。
                        $event = CampusCalendarEvent::query()->find($candidate->event_id);
                        $query = DB::table('campus_calendar_reminders')->where('id', $candidate->id)
                            ->where('remind_at', '<=', now());
                        $row = (clone $query)->lockForUpdate()->first();
                        if (! $row) {
                            return;
                        }
                        $user = User::query()->find($row->user_id);
                        $start = $event?->startsAt();
                        if ($start?->isFuture() && $event->is_published && $user?->status === 'active'
                            && (! $event->campus_id || $event->campus_id === $user->campus_id)) {
                            $this->notifications->create(
                                $user, 'system', 'campus_calendar_reminder', '校历活动提醒',
                                '「'.$event->title.'」将于'.$start->format('m月d日 H:i').'开始'.($event->location ? '，地点：'.$event->location : '').'。',
                                'calendar:'.$row->id,
                                data: ['calendar_event_id' => (string) $event->id],
                            );
                        }
                        $query->delete();
                    }, 3);
                } catch (\Throwable $error) {
                    report($error);
                }
            });
    }
}
