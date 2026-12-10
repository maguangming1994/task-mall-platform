<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Services\AiLabCatalogService;
use App\Modules\AiLab\Services\AiLabPresenter;
use App\Modules\AiLab\Services\AiLabReplicaSourceService;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class AiLabBaseController extends Controller
{
    public function __construct(
        protected readonly AiLabCatalogService $catalog,
        protected readonly AiLabTaskService $tasks,
        protected readonly AiLabPresenter $presenter,
        protected readonly AiLabReplicaSourceService $replicaSources,
    ) {}

    /** @return array{type: string, id: int, owner_user_id: ?int, store_id: ?int} */
    abstract protected function scope(Request $request): array;

    public function catalog(Request $request): JsonResponse
    {
        $scope = $this->scope($request);

        return ApiResponse::success($this->catalog->catalog($scope['type'], $scope['id']));
    }

    public function createCopy(Request $request): JsonResponse
    {
        return $this->createFor($request, AiLabCapability::COPY);
    }

    public function createImage(Request $request): JsonResponse
    {
        return $this->createFor($request, AiLabCapability::IMAGE);
    }

    public function resolveReplicaLink(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:500'],
        ]);
        $scope = $this->scope($request);
        $source = $this->replicaSources->resolveLink(
            $scope['type'],
            $scope['id'],
            $scope['owner_user_id'],
            $scope['store_id'],
            $data['url'],
        );

        return ApiResponse::success($this->replicaSources->present($source), 201, '链接已解析为参考视频。');
    }

    public function uploadReplicaSource(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:102400'],
            'rights_confirmed' => ['required', 'boolean'],
        ]);
        if (! $data['rights_confirmed']) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '请先确认你拥有该视频的使用权。', 422);
        }

        $scope = $this->scope($request);
        $source = $this->replicaSources->storeUpload(
            $scope['type'],
            $scope['id'],
            $scope['owner_user_id'],
            $scope['store_id'],
            $request->file('file'),
        );

        return ApiResponse::success($this->replicaSources->present($source), 201, '参考视频已上传。');
    }

    public function replicaSources(Request $request): JsonResponse
    {
        $scope = $this->scope($request);

        return ApiResponse::success([
            'items' => $this->replicaSources->listForScope(
                $scope['type'],
                $scope['id'],
                (int) $request->query('limit', 20),
            )->map(fn ($source) => $this->replicaSources->present($source))->all(),
        ]);
    }

    public function createVideo(Request $request): JsonResponse
    {
        return $this->createFor($request, AiLabCapability::VIDEO);
    }

    public function index(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $paginator = $this->tasks->listForScope(
            $scope['type'],
            $scope['id'],
            $request->only(['capability', 'status', 'review_status', 'keyword', 'date_from', 'date_to']),
            (int) $request->query('page_size', 20),
        );

        return ApiResponse::success([
            'items' => collect($paginator->items())
                ->map(fn ($task) => $this->presenter->task($task))
                ->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $task): JsonResponse
    {
        $scope = $this->scope($request);
        $model = $this->tasks->findForScope($task, $scope['type'], $scope['id']);

        return ApiResponse::success($this->presenter->task($model, true));
    }

    public function cancel(Request $request, string $task): JsonResponse
    {
        $scope = $this->scope($request);
        $model = $this->tasks->findForScope($task, $scope['type'], $scope['id']);
        $model = $this->tasks->cancel($model, $scope['type']);

        return ApiResponse::success($this->presenter->task($model, true), 200, '任务已取消。');
    }

    public function regenerate(Request $request, string $task): JsonResponse
    {
        $scope = $this->scope($request);
        $model = $this->tasks->findForScope($task, $scope['type'], $scope['id']);
        $newTask = $this->tasks->regenerate($model, $request->header('Idempotency-Key'));

        return ApiResponse::success($this->presenter->task($newTask, true), 201, '已创建新的生成任务。');
    }

    private function createFor(Request $request, string $capability): JsonResponse
    {
        $scope = $this->scope($request);
        $input = $this->validatedInput($request, $capability);

        $task = $this->tasks->create(
            $scope['type'],
            $scope['id'],
            $scope['owner_user_id'],
            $scope['store_id'],
            isset($input['store_product_id']) ? (int) $input['store_product_id'] : null,
            $capability,
            $input,
            $request->header('Idempotency-Key'),
        );

        return ApiResponse::success(
            $this->presenter->task($task, true),
            $capability === AiLabCapability::COPY ? 201 : 202,
            $capability === AiLabCapability::COPY ? '文案已生成。' : '任务已提交，请稍候。',
        );
    }

    /** @return array<string, mixed> */
    private function validatedInput(Request $request, string $capability): array
    {
        $rules = [
            'template_id' => ['nullable', 'integer', 'min:1'],
            'template_code' => ['nullable', 'string', 'max:40'],
            'topic' => ['required', 'string', 'min:1', 'max:100'],
            'keywords' => ['nullable', 'string', 'max:300'],
            'tone' => ['nullable', 'string', 'max:20'],
        ];

        if ($capability === AiLabCapability::IMAGE) {
            $rules['size'] = ['nullable', 'string', 'max:20'];
        }

        if ($capability === AiLabCapability::VIDEO) {
            $rules['image_url'] = ['nullable', 'string', 'max:3000000'];
            $rules['image_payload'] = ['nullable', 'string', 'max:3000000'];
            $rules['resolution'] = ['nullable', 'string', 'in:480P,720P,1080P'];
            $rules['duration'] = ['nullable', 'integer', 'in:5,10,15'];
            $rules['store_product_id'] = ['nullable', 'integer', 'min:1'];
        }

        $input = $request->validate($rules);

        if ($capability === AiLabCapability::VIDEO) {
            $image = $input['image_payload'] ?? $input['image_url'] ?? null;
            if (! is_string($image) || $image === '') {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '请先选择一张菜品或商品首帧图。', 422);
            }
            $input['image_payload'] = $image;
        }

        return $input;
    }
}
