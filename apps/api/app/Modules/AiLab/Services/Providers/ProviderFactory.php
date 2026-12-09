<?php

namespace App\Modules\AiLab\Services\Providers;

class ProviderFactory
{
    public function image(): ImageProviderContract
    {
        return app(DashScopeImageProvider::class);
    }

    public function video(): VideoProviderContract
    {
        return app(DashScopeVideoProvider::class);
    }
}
