<?php

// Read-only local audit. Never print raw settings, identifiers or exception messages.
use App\Modules\Auth\Services\SmsProviderSettingsService;
use App\Modules\Auth\Services\WechatProviderSettingsService;
use App\Modules\Identity\Services\IdentityVerificationSettingsService;
use App\Modules\Payment\Services\WechatPaymentSettingsService;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use App\Modules\Ai\Services\AiVisionSettingsService;
use App\Modules\Media\Models\MediaStorageProvider;
use Illuminate\Support\Facades\DB;

chdir(__DIR__.'/../apps/api');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $db = DB::connection();
    if (! $app->environment('local') || $db->getDriverName() !== 'pgsql'
        || ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)) {
        exit(2);
    }
    $db->beginTransaction();
    $db->statement('SET TRANSACTION READ ONLY');
    if (($argv[1] ?? '') === '--schema') {
        $path = getenv('E20_BASELINE');
        $stream = fopen($path, 'xb');
        if (! $stream) {
            exit(3);
        }
        $env = ['PGHOST' => $db->getConfig('host'), 'PGPORT' => (string) $db->getConfig('port'),
            'PGUSER' => $db->getConfig('username'), 'PGPASSWORD' => $db->getConfig('password')];
        foreach ([['--schema-only'], ['--data-only', '--table=public.migrations']] as $flags) {
            $dump = new Symfony\Component\Process\Process([
                getenv('E20_DUMP'), '--no-owner', '--no-privileges', '--no-password',
                ...$flags, $db->getDatabaseName(),
            ], null, $env);
            $dump->mustRun();
            fwrite($stream, $dump->getOutput());
        }
        fclose($stream);
        $db->rollBack();
        exit(0);
    }
    $applied = DB::table('migrations')->pluck('migration')->all();
    $files = array_map(fn ($p) => basename($p, '.php'), glob(database_path('migrations/*.php')));
    $wechat = app(WechatProviderSettingsService::class)->snapshot();
    $result = ['migrations' => count($applied), 'pending' => array_values(array_diff($files, $applied)),
        'missing_files' => count(array_diff($applied, $files)), 'disk' => config('filesystems.default'),
        'media' => MediaStorageProvider::where('active', true)->get(['provider','enabled','last_test_status'])
            ->map(fn ($p) => $p->only(['provider','enabled','last_test_status']))];
    foreach (['mini' => $wechat['mini'], 'official' => $wechat['official_account'],
        'sms' => app(SmsProviderSettingsService::class)->snapshot(),
        'identity' => app(IdentityVerificationSettingsService::class)->snapshot(),
        'payment' => app(WechatPaymentSettingsService::class)->snapshot(),
        'saobei' => app(SaobeiPaymentSettingsService::class)->snapshot(),
        'ai' => app(AiVisionSettingsService::class)->snapshot()] as $key => $settings) {
        $result[$key] = array_intersect_key(array_merge($settings['configuration'] ?? [], $settings),
            array_flip(['driver','mode','enabled','ready','login_enabled','manual_review_enabled','collection_enabled']));
    }
    $db->rollBack();
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().PHP_EOL);
    exit(1);
}
