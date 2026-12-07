<?php

namespace App\Modules\Calendar\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Calendar\Models\CampusCalendarEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCampusCalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'type' => ['nullable', Rule::in(CampusCalendarEvent::TYPES)],
            'keyword' => ['nullable', 'string', 'max:60'],
            'is_published' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $items = CampusCalendarEvent::query()
            ->when($data['campus_id'] ?? null, fn ($query, $campusId) => $query->where('campus_id', $campusId))
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($data['keyword'] ?? null, fn ($query, $keyword) => $query->where('title', 'like', '%'.$keyword.'%'))
            ->when(isset($data['is_published']), fn ($query) => $query->where('is_published', $data['is_published'] === '1'))
            ->orderByDesc('start_date')
            ->orderBy('sort_order')
            ->limit(300)
            ->get()
            ->map(fn (CampusCalendarEvent $event) => $event->toPublicArray());

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $event = CampusCalendarEvent::query()->create($request->validate($this->rules()));

        return ApiResponse::success(['event' => $event->fresh()->toPublicArray()], 201);
    }

    public function update(Request $request, CampusCalendarEvent $event): JsonResponse
    {
        $event->update($request->validate($this->rules(true)));

        return ApiResponse::success(['event' => $event->fresh()->toPublicArray()]);
    }

    public function destroy(CampusCalendarEvent $event): JsonResponse
    {
        $event->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'title' => [$required, 'string', 'max:120'],
            'type' => [$required, Rule::in(CampusCalendarEvent::TYPES)],
            'start_date' => [$required, 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'semester' => ['nullable', 'string', 'max:32'],
            'week_no' => ['nullable', 'integer', 'min:1', 'max:60'],
            'location' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
