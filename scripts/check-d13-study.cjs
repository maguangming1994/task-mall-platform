const assert=require('node:assert/strict')
const {verifyConsent}=require('./local-h5-login.cjs')
require('./local-h5-test-api.cjs')(async({php,newPage})=>{
 const p=await newPage()
 p.setDefaultTimeout(10000)
 await verifyConsent(p,false,'13800000001')
 const [course,material]=JSON.parse(php(String.raw`
 use App\Modules\Course\Models\{Course,CourseChapter,CourseLesson};
 use App\Modules\Material\Models\Material;
 foreach(['module_course','module_material','module_material_post'] as $code)
 App\Modules\Operations\Models\FeatureFlag::updateOrCreate(['code'=>$code],['mode'=>'enabled','rollout_percentage'=>100]);
 $u=App\Models\User::whereNotNull('phone_verified_at')->latest('id')->firstOrFail();
 $c=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail()->id;
 $u->update(['campus_id'=>$c,'major'=>'中文','grade_year'=>2025]);
 $t=App\Models\User::factory()->create(['campus_id'=>$c]);
 $course=Course::create(['campus_id'=>$c,'tutor_id'=>$t->id,'type'=>Course::TYPE_VIDEO,'title'=>'校园写作课','sale_type'=>'free','visible_scope'=>Course::VISIBLE_CAMPUS,'status'=>Course::STATUS_PUBLISHED,'published_at'=>now(),'lesson_count'=>2]);
 $ch=CourseChapter::create(['course_id'=>$course->id,'title'=>'第一章','sort_order'=>0]);
 foreach(['选题','提纲'] as $i=>$title) CourseLesson::create(['chapter_id'=>$ch->id,'type'=>'article','title'=>$title,'content'=>'<p>学习'.$title.'的方法</p>','sort_order'=>$i]);
 $base=['campus_id'=>$c,'uploader_name'=>'同学','netdisk_type'=>'baidu','share_url'=>'https://pan.baidu.com/s/1StudyDemo002','share_text'=>'https://pan.baidu.com/s/1StudyDemo002 提取码：cd34','file_type'=>'pdf','source'=>'user'];
 $m=Material::create(['title'=>'写作资料','uploader_user_id'=>$t->id,'status'=>'approved']+$base);
 Material::create(['title'=>'旧资料','uploader_user_id'=>$u->id,'status'=>'rejected','reject_reason'=>'请更新失效链接','share_url'=>'https://pan.baidu.com/s/1StudyOld002']+$base);
 echo json_encode([$course->public_id,$m->public_id]);`))
 const go=async route=>{await p.goto('http://127.0.0.1:5173/#/'+route);await p.reload()}
 const find=s=>p.getByText(s,{exact:true}).first()
 const shot=async name=>{await p.screenshot({path:'reports/d13-study/'+name+'.png',fullPage:true});console.log(name)}
 const post=async(s,end)=>{
   const [r]=await Promise.all([p.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(end)),find(s).click()])
   assert.ok(r.ok(),end+' '+r.status())
 }
 try{
   await go('pages-course/detail?id='+course)
   await find('立即报名').waitFor()
   assert.equal(await p.locator('.cd-lesson-lock').count(),2)
   await shot('locked')
   await post('立即报名','enrollments')
   await find('去学习').click()
   await find('学习选题的方法').waitFor()
   await find('已学 0%').waitFor()
   await find('已读完，完成本节').click()
   await find('已学 50%').waitFor()
   await shot('half')
   await go('pages-course/my')
   await find('继续学习').click()
   await find('学习提纲的方法').waitFor()
   await find('已学 50%').waitFor()
   await shot('resume')
   await find('已读完，完成本节').click()
   await find('已学 100%').waitFor()
   await shot('complete')
   await go('pages/material-detail/index?id='+material)
   await p.locator('.md-action-btn').click()
   await find('已获取网盘地址').waitFor()
   await shot('fetch')
   await find('链接失效或举报').click()
   await post('内容失效/无法打开','reports')
   await find('举报已提交').waitFor()
   await shot('report')
   await go('pages/material-post/index?tab=mine')
   await find('驳回原因：请更新失效链接').waitFor()
   await shot('rejected')
 }catch(e){console.log((await p.locator('body').innerText()).slice(-260));throw e}
}).catch(e=>{console.error(e.message.slice(0,400));process.exitCode=1})
