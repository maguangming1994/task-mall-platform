<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Task\Exceptions\PublicDataAgentLeaseException;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use App\Modules\Task\Services\TaskPublicDataAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicDataAgentController extends Controller
{
    public function lease(Request $request, TaskPublicDataAgentService $agent): JsonResponse
    {
        if ($unauthorized = $this->authorizeAgent($request)) {
            return $unauthorized;
        }
        $data = $request->validate([
            'agent_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);
        try {
            $jobs = $agent->lease($data['agent_id'], (int) ($data['limit'] ?? 5));
        } catch (PublicDataAgentLeaseException $exception) {
            return ApiResponse::error('AGENT_MODE_CONFLICT', $exception->getMessage(), 409);
        }

        return ApiResponse::success(['jobs' => $jobs]);
    }

    public function result(Request $request, TaskPublicDataEvidence $evidence, TaskPublicDataAgentService $agent): JsonResponse
    {
        if ($unauthorized = $this->authorizeAgent($request)) {
            return $unauthorized;
        }
        $data = $request->validate([
            'agent_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'lease_token' => ['required', 'string', 'size:48'],
            'status' => ['required', 'in:succeeded,failed'],
            'normalized_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
            'note_id' => ['required_if:status,succeeded', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'metrics' => ['required_if:status,succeeded', 'sometimes', 'array'],
            'raw_metrics' => ['sometimes', 'array'],
            'error' => ['required_if:status,failed', 'nullable', 'string', 'max:500'],
        ]);
        if (! empty($data['normalized_url'])) {
            $host = strtolower((string) parse_url($data['normalized_url'], PHP_URL_HOST));
            if (! in_array($host, ['xiaohongshu.com', 'www.xiaohongshu.com'], true)) {
                throw ValidationException::withMessages(['normalized_url' => ['规范链接必须是小红书域名。']]);
            }
        }
        try {
            $updated = $agent->applyResult($evidence, $data);
        } catch (PublicDataAgentLeaseException $exception) {
            return ApiResponse::error('AGENT_LEASE_CONFLICT', $exception->getMessage(), 409);
        }

        return ApiResponse::success([
            'id' => $updated->public_id,
            'link_status' => $updated->link_status,
            'source_state' => $updated->source_state,
            'warning_count' => $updated->warning_count,
        ]);
    }

    private function authorizeAgent(Request $request): ?JsonResponse
    {
        $token = trim((string) config('services.task_public_data.agent.token'));
        if ($token === '') {
            return ApiResponse::error('AGENT_NOT_CONFIGURED', '未配置本地采集 Agent。', 503);
        }
        $provided = (string) ($request->bearerToken() ?? $request->header('X-Agent-Token', ''));
        if ($provided === '' || ! hash_equals($token, $provided)) {
            return ApiResponse::error('AGENT_UNAUTHORIZED', '本地采集 Agent 鉴权失败。', 401);
        }

        return null;
    }
}
