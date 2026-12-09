<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabAsset;
use App\Modules\AiLab\Services\AiLabAssetStorage;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Http\Response;

class AiLabAssetController extends Controller
{
    public function __construct(private readonly AiLabAssetStorage $storage) {}

    public function show(string $asset): Response
    {
        $model = AiLabAsset::query()->where('public_id', $asset)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::ASSET_UNAVAILABLE, '生成结果不存在。', 404);
        }

        $content = $this->storage->content($model);

        return response($content, 200, [
            'Content-Type' => $model->mime_type,
            'Content-Length' => (string) $model->size_bytes,
            'Cache-Control' => 'private, max-age=300',
            'Content-Disposition' => 'inline',
        ]);
    }
}
