// Run with Node, PHP and PostgreSQL 17 binaries available. Uses a new local cluster only.
const fs = require('node:fs')
const path = require('node:path')
const crypto = require('node:crypto')
const assert = require('node:assert/strict')
const { execFileSync, execFile } = require('node:child_process')
const run = require('node:util').promisify(execFile)
const fixture = require('./local-task-fixture.cjs')
const cwd = path.resolve(__dirname, '../apps/api')
const pg = name => path.join(process.env.PGBIN || 'C:/Program Files/PostgreSQL/17/bin', name + '.exe')
const boot = String.raw`
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
    || DB::selectOne('select current_user as owner')->owner !== getenv('DB_USERNAME')
    || DB::connection()->getDatabaseName() !== 'postgres') exit(9);
$claims=app(App\Modules\Task\Services\TaskClaimService::class);
`
async function main() {
  const tmp = fs.mkdtempSync(path.resolve(__dirname, '../build/d02-pg-'))
  const data = path.join(tmp,'db')
  const port = crypto.randomInt(20000, 45000)
  const env = {...process.env, APP_ENV:'testing',APP_CONFIG_CACHE:path.join(tmp,'config.php'),
    DB_CONNECTION:'pgsql', DB_DATABASE:'postgres', DB_HOST:'127.0.0.1', DB_PORT:String(port),
    DB_USERNAME:'d02_'+crypto.randomBytes(6).toString('hex'), DB_PASSWORD:crypto.randomBytes(24).toString('hex'),
    DB_URL:'', CACHE_STORE:'array', SESSION_DRIVER:'array', QUEUE_CONNECTION:'sync',
    MAIL_MAILER:'array', LOG_CHANNEL:'null', BCRYPT_ROUNDS:'4', FILESYSTEM_DISK:'local'}
  const options = {cwd, env, windowsHide:true, encoding:'utf8', timeout:90000}
  const php = async code => (await run('php',['-r',boot+code],options)).stdout.trim()
  const ctl = (...args) => execFileSync(pg('pg_ctl'),['-D',data,'-w',...args],{windowsHide:true,stdio:'ignore'})
  let running = false
  try {
    const pipe = '\\\\.\\pipe\\'+env.DB_USERNAME
    const passwordInput = require('node:net').createServer(socket=>socket.end(env.DB_PASSWORD+'\n'))
    await new Promise((resolve,reject)=>passwordInput.once('error',reject).listen(pipe,resolve))
    try {
      await run(pg('initdb'),['-D',data,'-U',env.DB_USERNAME,'--pwfile='+pipe,'--auth=scram-sha-256','--locale=C','-E','UTF8'],{windowsHide:true,timeout:30000})
    } finally { passwordInput.close() }
    ctl('-l',path.join(tmp,'server.log'),'-o','-h 127.0.0.1 -p '+port+' -F','start')
    running = true
    if (process.argv.includes('--local-rehearsal')) {
      // Only schema and migration history leave the local source. All writes target the fresh cluster.
      const file = path.join(tmp, 'baseline.sql')
      await run('php', [path.resolve(__dirname,'check-e-local.php'),'--schema'], {
        cwd, windowsHide:true, timeout:90000,
        env:{...process.env, E20_DUMP:pg('pg_dump'), E20_BASELINE:file},
      })
      await run(pg('psql'), ['-Xq','-v','ON_ERROR_STOP=1','-f',file,'postgres'], {
        ...options, env:{...env,PGHOST:env.DB_HOST,PGPORT:env.DB_PORT,PGUSER:env.DB_USERNAME,PGPASSWORD:env.DB_PASSWORD},
      })
      const state = async () => JSON.parse(await php(String.raw`
        echo json_encode([DB::table('migrations')->count(),
          Schema::hasColumn('talent_profiles','certification_expires_at'),
          Schema::hasTable('circle_join_requests'),
          Schema::hasColumn('content_reports','reported_version_no'),
          Schema::hasColumn('express_pickup_orders','confirmation_due_at'),
          Schema::hasTable('meal_draws'), Schema::hasTable('meal_entries'),
          Schema::hasColumn('meal_entries','due_at'),
          Schema::hasTable('meal_events'), Schema::hasTable('meal_blocks'),
          Schema::hasTable('task_platform_accounts'), Schema::hasTable('task_claim_batches'),
          Schema::hasTable('task_dispatch_groups'), Schema::hasColumn('task_invitation_declines','replacement_id'),
          Schema::hasTable('suppliers'), Schema::hasTable('supplier_accounts'),
          Schema::hasTable('supplier_members'), Schema::hasTable('supplier_invites'),
          Schema::hasTable('supplier_sessions'), Schema::hasTable('supplier_events'),
          Schema::hasTable('supplier_deposit_entries'),Schema::hasColumn('supplier_statements','credit_cents'),Schema::hasColumn('supplier_purchases','return_units'),Schema::hasTable('supplier_ratings'), Schema::hasTable('supplier_statements'), Schema::hasTable('supplier_statement_events'),
          Schema::hasTable('supplier_integrations'), Schema::hasTable('supplier_request_nonces'), Schema::hasColumn('supplier_purchases','root_reference'),
          Schema::hasTable('supplier_purchases'), Schema::hasTable('supplier_purchase_events'), Schema::hasTable('supplier_purchase_ledger'),
          Schema::hasColumn('supplier_task_events','submission_id'), Schema::hasColumn('supplier_task_projects','task_version_id'), Schema::hasColumn('supplier_task_projects','task_version_no'), Schema::hasTable('supplier_task_projects'), Schema::hasTable('supplier_task_events'),
          Schema::hasTable('supplier_offers'), Schema::hasColumn('task_claims','batch_ref')]);
      `))
      const baseline = await state()
      console.log('local schema copy',baseline)
      assert.deepEqual(baseline,[267,...Array(38).fill(false)])
      for (const action of ['migrate','migrate:rollback','migrate']) {
        await php(`if(Artisan::call('${action}',['--force'=>true])!==0)exit(4);`)
        const result = await state()
        console.log(action,result)
        assert.deepEqual(result,action==='migrate'? [280,...Array(38).fill(true)]:baseline)
      }
      if(process.argv.includes('--supplier-race')){
        await require('./supplier-race.cjs')(php)
        const backup=path.join(tmp,'supplier.dump')
        const isolated={...options,env:{...env,PGHOST:env.DB_HOST,PGPORT:env.DB_PORT,PGUSER:env.DB_USERNAME,PGPASSWORD:env.DB_PASSWORD}}
        await run(pg('pg_dump'),['-Fc','-f',backup,'postgres'],isolated)
        await run(pg('createdb'),['supplier_restore'],isolated)
        await run(pg('pg_restore'),['--exit-on-error','--no-owner','-d','supplier_restore',backup],isolated)
        const query="select (select count(*) from supplier_purchases where status='cancelled'), (select count(*) from supplier_purchase_events), (select sum(stock) from supplier_offers), (select count(*) from migrations)"
        const restored=await run(pg('psql'),['-XAt','-v','ON_ERROR_STOP=1','-c',query,'supplier_restore'],isolated)
        assert.equal(restored.stdout.trim(),'1|2|1|280')
        console.log('PASS isolated backup restore of purchase, events, stock and migrations')
      }
      return
    }
    await php(String.raw`if(Artisan::call('migrate',['--force'=>true,'--seed'=>true])!==0) exit(3);`)
    console.log('isolated PostgreSQL migrations OK')
    if (process.argv.includes('--channel-race')) {
      await require('./channel-race.cjs')(php)
      return
    }
    if (process.argv.includes('--meal-race')) {
      await require('./meal-race.cjs')(php)
      return
    }
    const ids = JSON.parse(await php(fixture+String.raw`
      config(['filesystems.disks.public.root'=>dirname(getenv('APP_CONFIG_CACHE')).'/media']);
      $m=app(App\Modules\Task\Services\TaskMaterialBatchService::class);
      $batch=$m->create($admin,'并发专项',[['key'=>'photo','label'=>'图片']],'usage_based');
      for($i=0;$i<5;$i++) $files[]=Illuminate\Http\UploadedFile::fake()->image('test.png',107+$i,80);
      $m->appendSets($admin,$batch,['photo'=>$files]);
      $publish('race',['task_type'=>'one_time','reward_quota_total'=>4,'reward_quota_per_cycle'=>4,
        'material_batch'=>$m->reference($batch->public_id)]);
      echo json_encode(App\Models\User::factory()->count(10)->create(['status'=>'active','phone_verified_at'=>now()])->modelKeys());
    `))
    // All workers bootstrap and read the task before the parent releases them.
    async function race(jobs, lockFirst = false) {
      const dir = fs.mkdtempSync(path.join(tmp,'race-')).replaceAll('\\','/')
      const group = Promise.all(jobs.map(([id,action],i)=>php(String.raw`
        $task=App\Modules\Task\Models\Task::firstOrFail();
        $user=App\Models\User::findOrFail(${id});
        $claim=App\Modules\Task\Models\TaskClaim::where('user_id',$user->id)->first();
        if (${lockFirst && i === 0 ? 'true':'false'}) {
          DB::beginTransaction();
          App\Modules\Task\Models\TaskClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
        }
        touch('${dir}/${i}');
        $until=microtime(true)+30;
        while (!file_exists('${dir}/go')) {if(microtime(true)>$until) exit(7);usleep(1000);}
        try {
          switch ('${action}') {
            case 'view': $set=$claims->markMaterialViewed($user,$claim);
              if(empty($set['slots'][0]['url'])) exit(8);
              echo 'view'; break;
            case 'cancel': $claims->cancel($user,$claim,'并发测试取消','cancel-'.$user->id);
              echo 'cancel'; break;
            default: $claim=$claims->claim($user,$task,'test-'.$user->id);
              echo $claims->presentClaim($claim)['material_set']['id'];
          }
          if(DB::transactionLevel()) DB::commit();
        } catch (Illuminate\Validation\ValidationException $e) {echo $e->getMessage();}
      `)))
      const until = Date.now()+25000
      while(fs.readdirSync(dir).length < jobs.length) {
        await Promise.race([group,new Promise(resolve=>setTimeout(resolve,50))])
        if(Date.now()>until) throw Error('workers not ready')
      }
      fs.writeFileSync(path.join(dir,'go'),'')
      return group
    }
    const answers = await race(ids.slice(0,8).map(id=>[id,'claim']))
    const won = answers.flatMap((answer,i)=>/^[A-Z0-9]{26}$/.test(answer)?[i]:[])
    console.log('claims',answers.map(a=>a.length===26?'allocated':a))
    assert.equal(won.length,4)
    assert.equal(new Set(won.map(i=>answers[i])).size,4)
    assert.equal(answers.filter(a=>a.includes('名额已满')).length,4)
    const [view,cancel] = await race(['view','cancel'].map(action=>[ids[won[0]],action]),true)
    assert.equal(cancel,'cancel')
    assert.ok(view==='view'||view.includes('无法查看素材'),view)
    const [replacement] = await race([[ids[8],'claim']])
    assert.match(replacement,/^[A-Z0-9]{26}$/)
    if(view==='view') assert.ok(!answers.includes(replacement))
    const reversed = await race(['cancel','view','cancel'].map(action=>[ids[won[1]],action]),true)
    console.log('cancel first',reversed)
    const repeats = await race(Array.from({length:4},()=>[ids[9],'claim']))
    console.log('concurrent retries',repeats.map(r=>r===answers[won[1]]?'recycled unseen':r))
    assert.equal(view,'view')
    assert.ok(reversed[1].includes('无法查看素材'))
    assert.equal(reversed[0],'cancel')
    assert.equal(reversed[2],'cancel')
    assert.ok(repeats.every(id=>id===answers[won[1]]))
    const state = JSON.parse(await php(String.raw`
      echo json_encode([DB::table('task_material_sets')->where('status','allocated')->distinct()->count('allocated_user_id'),
        DB::table('task_material_sets')->where('status','void')->count(),
        DB::table('task_reward_reservations')->where('status','reserved')->count(),
        DB::table('task_material_allocations')->where('status','allocated')->count()]);
    `))
    console.log('view outcome',view,'active users, void sets, reservations, allocations',state)
    assert.deepEqual(state,[4,view==='view'?1:0,8,4])
    await require('./e19-review-race.cjs')(php, tmp, ids[9])
    const dbOptions = {...options, env:{...env, PGHOST:env.DB_HOST, PGPORT:env.DB_PORT,
      PGUSER:env.DB_USERNAME, PGPASSWORD:env.DB_PASSWORD}}
    const dump = path.join(tmp, 'local.dump')
    await run(pg('pg_dump'), ['-Fc','-f',dump,'postgres'], dbOptions)
    await run(pg('createdb'), ['restore_check'], dbOptions)
    await run(pg('pg_restore'), ['-e','-d','restore_check',dump], dbOptions)
    const snapshot = async db => (await run(pg('psql'), ['-XAt','-d',db,'-c',
      'SELECT (SELECT count(*) FROM migrations), (SELECT count(*) FROM task_reviews), (SELECT count(*) FROM task_reward_deliveries), (SELECT sum(issued_amount) FROM task_reward_budgets)'], dbOptions)).stdout.trim()
    const before = await snapshot('postgres')
    assert.match(before,/^[1-9]\d*\|1\|2\|110$/)
    assert.equal(await snapshot('restore_check'), before)
    console.log('local restore migrations/reviews/deliveries/issued',before)
  } finally {
    if(running) ctl('-m','fast','stop')
    if(!fs.existsSync(path.join(data,'postmaster.pid')) && path.dirname(tmp)===path.resolve(__dirname,'../build') && path.basename(tmp).startsWith('d02-pg-')) fs.rmSync(tmp,{recursive:true})
  }
}
main().catch(error=>{console.error((error.stdout || error.stderr || error.message).toString().slice(0,1050));process.exitCode=1})
