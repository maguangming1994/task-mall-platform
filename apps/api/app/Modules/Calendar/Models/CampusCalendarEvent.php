<?php

namespace App\Modules\Calendar\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CampusCalendarEvent extends Model
{
    public const TYPE_SEMESTER = 'semester';

    public const TYPE_HOLIDAY = 'holiday';

    public const TYPE_EXAM = 'exam';

    public const TYPE_ACTIVITY = 'activity';

    public const TYPE_OTHER = 'other';

    public const TYPES = [
        self::TYPE_SEMESTER,
        self::TYPE_HOLIDAY,
        self::TYPE_EXAM,
        self::TYPE_ACTIVITY,
        self::TYPE_OTHER,
    ];

    protected $fillable = [
        'campus_id',
        'title',
        'type',
        'start_date',
        'start_time',
        'end_date',
        'semester',
        'week_no',
        'location',
        'description',
        'is_published',
        'sort_order',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'week_no' => 'integer',
        'is_published' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function startsAt(): ?Carbon
    {
        return $this->start_time ? $this->start_date->copy()->setTimeFromTimeString($this->start_time) : null;
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'campus_id' => $this->campus_id,
            'title' => $this->title,
            'type' => $this->type,
            'start_date' => $this->start_date?->toDateString(),
            'start_time' => $this->start_time ? substr($this->start_time, 0, 5) : null,
            'end_date' => $this->end_date?->toDateString(),
            'semester' => $this->semester,
            'week_no' => $this->week_no,
            'location' => $this->location,
            'description' => $this->description,
            'is_published' => (bool) $this->is_published,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
