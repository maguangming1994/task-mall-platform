<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCommunityTopicController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(CommunityTopic::STATUSES)],
            'campus_id' => ['nullable', 'integer', 'min:1'],
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $query = CommunityTopic::query()
            ->with('campus')
            ->withCount(['posts as published_posts_count' => fn ($query) => $query->where('status', 'published')])
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['campus_id'] ?? null, fn ($query, $campusId) => $query->where('campus_id', $campusId))
            ->when($data['keyword'] ?? null, fn ($query, $keyword) => $query->where('title', 'like', '%'.$keyword.'%'))
            ->orderByDesc('sort_order')
            ->orderByDesc('id');
        $total = $query->count();

        return ApiResponse::success([
            'items' => $query->forPage($page, $size)->get()->map(fn (CommunityTopic $topic) => $this->present($topic))->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateTopic($request);
        $topic = CommunityTopic::query()->create([...$data, 'created_by_admin_id' => $request->user()->id]);
        $audit->record($request->user(), 'community.topic.create', 'community_topic', $topic->public_id, null, $this->present($topic));

        return ApiResponse::success(['topic' => $this->present($topic->fresh('campus'))], 201);
    }

    public function update(Request $request, CommunityTopic $topic, AuditLogger $audit): JsonResponse
    {
        $before = $this->present($topic);
        $topic->update($this->validateTopic($request));
        $audit->record($request->user(), 'community.topic.update', 'community_topic', $topic->public_id, $before, $this->present($topic->fresh('campus')));

        return ApiResponse::success(['topic' => $this->present($topic->fresh('campus'))]);
    }

    public function destroy(Request $request, CommunityTopic $topic, AuditLogger $audit): JsonResponse
    {
        $before = $this->present($topic);
        $topic->delete();
        $audit->record($request->user(), 'community.topic.delete', 'community_topic', $before['id'], $before, null);

        return ApiResponse::success(['deleted' => true]);
    }

    /** @return array<string,mixed> */
    private function validateTopic(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'cover_url' => ['nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'avatars' => ['nullable', 'array', 'max:3'],
            'avatars.*' => ['string', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'tag_text' => ['nullable', 'string', 'max:16'],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'category_code' => ['nullable', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'participant_base' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'status' => ['required', Rule::in(CommunityTopic::STATUSES)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        return [
            'title' => $data['title'],
            'cover_url' => $data['cover_url'] ?? null,
            'avatars' => array_values(array_filter($data['avatars'] ?? [], fn ($url) => is_string($url) && trim($url) !== '')),
            'tag_text' => $data['tag_text'] ?? '今日话题',
            'subtitle' => $data['subtitle'] ?? null,
            'category_code' => $data['category_code'] ?? null,
            'participant_base' => $data['participant_base'] ?? 0,
            'status' => $data['status'],
            'sort_order' => $data['sort_order'] ?? 0,
            'campus_id' => $data['campus_id'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ];
    }

    /** @return array<string,mixed> */
    private function present(CommunityTopic $topic): array
    {
        return [
            'id' => $topic->public_id,
            'campus_id' => $topic->campus_id,
            'campus_name' => $topic->campus?->name,
            'title' => $topic->title,
            'cover_url' => $topic->cover_url,
            'avatars' => $topic->avatars ?? [],
            'tag_text' => $topic->tag_text,
            'subtitle' => $topic->subtitle,
            'category_code' => $topic->category_code,
            'category_label' => $topic->category_code !== null
                ? (CommunityPost::CATEGORIES[$topic->category_code] ?? null)
                : null,
            'participant_base' => $topic->participant_base,
            'participant_count' => (int) $topic->participant_base + (int) ($topic->published_posts_count ?? 0),
            'status' => $topic->status,
            'sort_order' => $topic->sort_order,
            'starts_at' => $topic->starts_at?->toIso8601String(),
            'ends_at' => $topic->ends_at?->toIso8601String(),
            'created_at' => $topic->created_at?->toIso8601String(),
        ];
    }
}
