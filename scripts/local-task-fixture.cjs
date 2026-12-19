module.exports=String.raw`
  $admin=App\Modules\Admin\Models\AdminUser::create(['account'=>'d02','display_name'=>'临时发布者','password'=>Str::random(32)]);
  $budgets=app(App\Modules\Task\Services\RewardBudgetService::class);
  $tasks=app(App\Modules\Task\Services\TaskDefinitionService::class);
  $bindings=[];
  foreach(['points','wallet_cash'] as $i=>$asset){
    $pool=$budgets->create($admin,['name'=>'联调'.$asset,'asset_type'=>$asset,'total_amount'=>10000,'reason'=>'临时库测试预算'],'test-pool-'.$asset);
    $bindings[]=['reward_sequence'=>$i+1,'budget_pool_id'=>$pool->public_id];
  }
  $content=[
    'visibility'=>'public','category'=>'campaign','task_type'=>'daily',
    'participation_mode'=>'claim_and_submit','verification_mode'=>'manual','title'=>'临时库每日任务',
    'description'=>'领取后核对预留与当日截止。','tags'=>['联调'],'talent_only'=>false,
    'rewards'=>[['type'=>'points','points'=>10],['type'=>'wallet_balance','balance_amount'=>100]],
    'reward_budgets'=>$bindings,'reward_quota_total'=>1,'reward_quota_per_cycle'=>1,
    'completion_window_hours'=>24,'submission_limit'=>3,'review_deadline_hours'=>48,
    'appeal_deadline_days'=>7,'appeal_limit'=>1,'claim_starts_at'=>now()->subMinute()->toIso8601String(),
    'claim_ends_at'=>now()->addDays(5)->toIso8601String(),'submit_ends_at'=>now()->addDays(7)->toIso8601String(),'rules'=>[],
  ];
  $publish=function($key,$changes=[]) use($tasks,$content,$admin) {
    $task=$tasks->create($admin,array_replace($content,$changes),'create-'.$key);
    return $tasks->publish($admin,$task,'发布临时测试任务','publish-'.$key)->public_id;
  };
`
