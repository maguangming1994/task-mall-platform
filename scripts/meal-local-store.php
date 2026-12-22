<?php
use Illuminate\Support\Facades\DB;
chdir(__DIR__.'/../apps/api');
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection();
if(!$app->environment('local') || $db->getDriverName()!=='pgsql' || !in_array($db->getConfig('host'),['localhost','127.0.0.1','::1'],true))exit(2);
$db->beginTransaction();
$db->statement('SET TRANSACTION READ ONLY');
try{
 $shop=$db->table('stores as s')->join('store_campuses as c','c.store_id','s.id')->where('c.status','active')->where('s.status','active')->where('s.is_visible',true)->where('s.business_status','!=','resting')->orderByDesc('s.id')->select('s.name','s.business_status','s.is_visible')->first();
 echo json_encode($shop,JSON_UNESCAPED_UNICODE);
}finally{$db->rollBack();}
