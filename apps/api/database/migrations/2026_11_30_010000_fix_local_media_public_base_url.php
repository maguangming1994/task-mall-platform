<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 修正本地公共存储的对外访问地址。
 *
 * 历史环境里 media_storage_providers 的 public_base_url 可能是裸 IP + http，
 * 在 HTTPS 后台与小程序里会被当作混合内容/不安全地址拦截，导致上传的图片无法显示。
 * 这里在 APP_URL 为 https 时把该地址统一改为 https://<APP_URL>/storage，
 * 并同步刷新已入库素材的 public_url。
 */
return new class extends Migration
{
    public function up(): void
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        if (! str_starts_with($appUrl, 'https://')) {
            return;
        }

        $provider = DB::table('media_storage_providers')->where('provider', 'local')->first();
        if ($provider === null) {
            return;
        }

        $expected = $appUrl.'/storage';
        $current = rtrim((string) $provider->public_base_url, '/');
        if ($current === $expected) {
            return;
        }

        $scheme = parse_url($current, PHP_URL_SCHEME);
        $host = parse_url($current, PHP_URL_HOST);
        $insecure = $scheme !== 'https' || filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (! $insecure) {
            return;
        }

        DB::table('media_storage_providers')->where('id', $provider->id)->update([
            'public_base_url' => $expected,
            'updated_at' => now(),
        ]);

        DB::table('media_assets')
            ->where('storage_provider', 'local')
            ->chunkById(500, function ($assets) use ($expected): void {
                foreach ($assets as $asset) {
                    DB::table('media_assets')->where('id', $asset->id)->update([
                        'public_url' => $expected.'/'.ltrim((string) $asset->object_path, '/'),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // 数据修正迁移，不回滚历史地址。
    }
};
