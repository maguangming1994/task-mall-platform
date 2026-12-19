<?php
// Run after an offline WeChat build. Only public, bundled illustrations are eligible.
use App\Modules\Media\Services\MediaStorageService;
use Illuminate\Support\Facades\Http;

$root = dirname(__DIR__);
chdir($root.'/apps/api');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$service = app(MediaStorageService::class);
$provider = $service->activeProvider();
$base = rtrim($provider->public_base_url, '/');
if ($provider->provider !== 'tencent_cos' || $provider->bucket === $provider->private_bucket
    || $base !== 'https://'.$provider->bucket.'.cos.'.$provider->region.'.myqcloud.com') {
    throw new RuntimeException('Review public COS configuration before publishing.');
}
$disk = $service->disk($provider);
$activity = in_array('--activity-only', $argv, true);
$dir = $root.'/apps/user-app/'.($activity ? 'src' : 'dist/build/mp-weixin').'/static/';
$files = $activity ? ['campus-v2/activity-art.jpg', 'campus-v2/activity-sky.jpg']
    : ['circle-pilot/sky.jpg', 'tasks/hero-task-campus-v09-final.jpg'];
$bundle = in_array('--bundle', $argv, true);
foreach (($activity || $bundle) ? [] : ['campus-v2', 'mall-v2', 'task-v2'] as $family) {
    $paths = glob($dir.$family.'/*.jpg');
    if (!$paths) throw new RuntimeException('Build with WECHAT_LOCAL_ART=1 first.');
    foreach ($paths as $path) $files[] = $family.'/'.basename($path);
}
sort($files);
if ($bundle) {
    $dir = $root.'/apps/user-app/dist/build/mp-weixin/';
    $files = [];
    $paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($paths as $path) {
        $name = str_replace('\\', '/', substr($path->getPathname(), strlen($dir)));
        if (!preg_match('~^(?:pages[\w/-]+/static/|static/(?:icons/(?:market|circle)/|circle-ui/0[12]/|mine/meui/))[\w/-]+\.(jpg|png)$~D', $name)) continue;
        $key = explode('static/', $name, 2)[1];
        if (isset($files[$key]) && hash_file('sha256', $dir.$files[$key]) !== hash_file('sha256', $dir.$name)) {
            throw new RuntimeException('Conflicting artwork: '.$key);
        }
        $files[$key] = $name;
    }
    if (!$files) throw new RuntimeException('Build the local bundle first.');
    ksort($files);
}
$hashes = [];
foreach ($files as $name => $file) {
    if (!preg_match('~^[\w/-]+\.(jpg|png)$~D', $file)
        || !is_file($dir.$file) || getimagesize($dir.$file)[2] !== (str_ends_with($file,'.png') ? IMAGETYPE_PNG : IMAGETYPE_JPEG)) {
        throw new RuntimeException('Invalid illustration: '.$file);
    }
    $hashes[$bundle ? $name : $file] = hash_file('sha256', $dir.$file);
}
$prefix = 'media/wechat/'.substr(hash('sha256', json_encode($hashes)), 0, 20).'/';
$probe = in_array('--probe', $argv, true);
$aliases = [];
$seen = [];
foreach ($hashes as $file => $digest) {
    if ($bundle && isset($seen[$digest])) {
        $aliases[$file] = $seen[$digest];
        continue;
    }
    $seen[$digest] = $file;
    $key = $prefix.$file;
    try {
        if (!$disk->exists($key)) {
            $disk->put($key, file_get_contents($dir.($bundle ? $files[$file] : $file)), [
                'ContentType' => str_ends_with($file,'.png') ? 'image/png' : 'image/jpeg', 'CacheControl' => 'public,max-age=31536000,immutable',
            ]);
        }
        $response = Http::timeout(15)->withoutRedirecting()->get($base.'/'.$key);
        if (!$response->ok() || hash('sha256', $response->body()) !== $digest) {
            throw new RuntimeException('Public read failed', $response->status());
        }
    } catch (Throwable $e) {
        fwrite(STDERR, $file.' '.get_class($e).' '.$e->getCode().PHP_EOL);
        exit(1);
    }
    if ($probe) { echo "Public JPEG verified\n"; exit; }
    if ($bundle && count($seen)%25===0) echo count($seen)." images verified\n";
}
$manifest = ['base' => $base.'/'.$prefix, 'sha256' => $hashes];
$filename = $activity ? 'wechat-activity-art.json' : 'wechat-art.json';
if ($bundle) {
    $filename = 'wechat-bundle-art.json';
    $manifest['aliases'] = $aliases;
}
file_put_contents($root.'/apps/user-app/scripts/'.$filename, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);
echo count($seen)." public images verified\n";
