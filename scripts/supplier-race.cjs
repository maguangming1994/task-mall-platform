const assert=require('node:assert/strict')
module.exports=async function supplierRace(php){
 const actor=String.raw`
 $admin=new class {
  public $id=1;
  public function hasGlobalRoleScope(){return true;}
 };
 $controller=app(App\Modules\Supplier\PurchaseController::class);
 $request=function($body)use($admin){
  $r=Illuminate\Http\Request::create('/','POST',$body);
  $r->setUserResolver(fn()=>$admin);
  return $r;
 };
 `
 const offer=Number(await php(actor+String.raw`
 app(App\Modules\Supplier\SupplierController::class)->register($request([
 'login'=>'local-supplier','password'=>Illuminate\Support\Str::random(24),'name'=>'Supplier','kind'=>'company','identity'=>'RACE-SUPPLIER','contact'=>'local','services'=>['goods']]));
 $org=DB::table('suppliers')->sole();
 DB::table('suppliers')->where('id',$org->id)->update(['status'=>'active']);
 echo DB::table('supplier_offers')->insertGetId(['supplier_id'=>$org->id,'sku'=>'RACE','name'=>'Stock','cost_cents'=>100,'stock'=>1,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
 `))
 assert.ok(offer>0)
 async function race(code){
  const replies=await Promise.all([1,2,3].map(i=>php(actor+'$i='+i+';try{echo '+code+'->getStatusCode();}catch(Symfony\\Component\\HttpKernel\\Exception\\HttpExceptionInterface $e){echo $e->getStatusCode();}')))
  return replies.map(Number).sort()
 }
 assert.deepEqual(await race("$controller->place($request(['offer_id'=>"+offer+",'quantity'=>1,'reference'=>'LAST-'.$i]))"),[201,409,409])
 const snapshot=()=>php("echo json_encode([DB::table('supplier_offers')->sole()->stock,DB::table('supplier_purchases')->sole()->status,DB::table('supplier_purchase_events')->count()]);")
 assert.deepEqual(JSON.parse(await snapshot()),[0,'placed',1])
 assert.deepEqual(await race("$controller->platform($request(['action'=>'cancel']),DB::table('supplier_purchases')->sole()->public_id)"),[200,409,409])
 assert.deepEqual(JSON.parse(await snapshot()),[1,'cancelled',2])
 console.log('PASS supplier last unit and single stock release')
}
