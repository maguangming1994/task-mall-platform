const fs = require('node:fs')
const path = require('node:path')
const os = require('node:os')
const net = require('node:net')
const {once} = require('node:events')
const {spawn,execFileSync} = require('node:child_process')
const {chromium} = require('playwright')

module.exports = async function withTestApi(run) {
  const cwd = path.resolve(__dirname,'../apps/api')
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(),'mall-h5-'))
  const database = path.join(tmp,'test.sqlite')
  fs.writeFileSync(database,'',{flag:'wx'})
  const env = {...process.env, APP_ENV:'testing', APP_CONFIG_CACHE:path.join(tmp,'config.php'),
    DB_CONNECTION:'sqlite', DB_DATABASE:database, DB_URL:'', CACHE_STORE:'database', DB_CACHE_CONNECTION:'sqlite', DB_CACHE_LOCK_CONNECTION:'sqlite',
    SESSION_DRIVER:'array', QUEUE_CONNECTION:'sync', MAIL_MAILER:'array', LOG_CHANNEL:'null',
    PHONE_VERIFICATION_RESEND_SECONDS:'1', BCRYPT_ROUNDS:'4'}
  const php = code => execFileSync('php',['-r',String.raw`
    require 'vendor/autoload.php';
    $app=require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!$app->environment('testing') || DB::connection()->getDriverName()!=='sqlite'
        || realpath(DB::connection()->getDatabaseName())!==realpath(getenv('DB_DATABASE'))) exit(2);
  `+code],{env,cwd,windowsHide:true,encoding:'utf8',timeout:90000}).trim()
  let server,browser
  try {
    const ready=php(String.raw`
      DB::statement('PRAGMA synchronous=OFF');
      DB::statement('PRAGMA journal_mode=MEMORY');
      if (Artisan::call('migrate',['--seed'=>true,'--force'=>true])!==0) exit(3);
      if ($app->make(App\Modules\Auth\Services\SmsProviderSettingsService::class)->effective()['driver']!=='log') exit(4);
      echo 'ready';
    `)
    if(ready!=='ready') throw Error('Test database initialization failed: '+ready.slice(0,120))
    const socket=net.createServer().listen(0,'127.0.0.1')
    await once(socket,'listening')
    const port=socket.address().port
    socket.close()
    await once(socket,'close')
    server=spawn('php',['-S','127.0.0.1:'+port,'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
      {env,cwd:path.join(cwd,'public'),windowsHide:true,stdio:'ignore'})
    browser=await chromium.launch(process.env.LOCAL_CHROME === '1' ? {channel:'chrome'} : {})
    async function newPage(){
      const page=await browser.newPage({viewport:{width:390,height:844}})
      page.setDefaultTimeout(10000)
      await page.route('**/*',route=>{
        const url=new URL(route.request().url())
        if(url.origin!=='http://127.0.0.1:5173') return route.abort()
        if(url.pathname.startsWith('/api/')) url.port=String(port)
        return route.continue({url:url.href})
      })
      return page
    }
    await run({php,newPage,apiOrigin:'http://127.0.0.1:'+port})
  } finally {
    await browser?.close()
    if(server && server.exitCode===null){
      const closed=once(server,'close')
      server.kill()
      await closed
    }
    for(const name of ['test.sqlite','test.sqlite-wal','test.sqlite-shm','test.sqlite-journal']){
      const file=path.join(tmp,name)
      if(fs.existsSync(file)) fs.unlinkSync(file)
    }
    fs.rmdirSync(tmp)
  }
}
