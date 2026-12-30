<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{CustomerImport,Customer};
use App\Health\Services\{CustomerImportService,CustomerService,CustomerFilters,HealthWorkbook,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

final class CustomerImportController
{
    public function index(){return view('rui-health.imports.index');}
    private function format(Request $request): string{return $request->validate(['format'=>['nullable',Rule::in(['xlsx','csv'])]])['format']??'xlsx';}
    private function sessionHash(Request $r): string{return hash('sha256',$r->session()->getId());}
    public function template(Request $request,HealthWorkbook $book)
    {
        return $book->download('客户导入模板',$this->format($request),CustomerImportService::HEADERS,[]);
    }
    public function preview(Request $request,HealthWorkbook $book,CustomerImportService $service)
    {
        $request->validate(['file'=>['required','file','max:5120']]);
        $document=$book->read($request->file('file'));
        $analysis=$service->analyze($document);
        CustomerImport::where('expires_at','<',now())->whereNotNull('payload')->update(['payload'=>null]);
        $batch=CustomerImport::create(['token'=>(string)Str::uuid(),'session_hash'=>$this->sessionHash($request),
            'expires_at'=>now()->addMinutes(30),'payload'=>['document'=>$document,'analysis'=>$analysis]]);
        return redirect()->route('health.imports.preview.show',$batch->token);
    }
    private function batch(Request $r,string $token,bool $lock=false): CustomerImport
    {
        $q=CustomerImport::where('token',$token)->where('session_hash',$this->sessionHash($r));
        if($lock)$q->lockForUpdate();
        $b=$q->firstOrFail();
        abort_unless(!$b->completed_at&&$b->payload&&$b->expires_at->isFuture(),410,'预览已失效，请重新上传。');
        return $b;
    }
    public function previewShow(Request $request,string $token)
    {
        $batch=$this->batch($request,$token);$analysis=$batch->payload['analysis'];
        return view('rui-health.imports.preview',compact('batch','analysis'));
    }
    public function commit(Request $request,string $token,CustomerImportService $import,CustomerService $customers)
    {
        $d=$request->validate([
            'selected'=>['required','array','min:1','max:500'],'selected.*'=>['required','integer','min:1','max:10000','distinct'],
            'confirm'=>['accepted'],'accept_review'=>['nullable','accepted'],'accept_unknown'=>['nullable','accepted'],
        ]);
        $created=DB::transaction(function()use($request,$token,$import,$customers,$d){
            DB::table('health_import_guard')->where('id',1)->lockForUpdate()->first();
            $batch=$this->batch($request,$token,true);$payload=$batch->payload;
            $old=collect($payload['analysis']['rows'])->keyBy('line');
            $current=$import->analyze($payload['document']);
            if($current['unknown']&&empty($d['accept_unknown']))throw ValidationException::withMessages(['file'=>'请确认忽略未映射的列。']);
            $fresh=collect($current['rows'])->keyBy('line');$chosen=[];
            foreach($d['selected'] as $line){
                $before=$old->get((int)$line);$row=$fresh->get((int)$line);
                if(!$row||!$before||$before['status']==='blocked'||$row['status']==='blocked'||$row['data']!=$before['data']||
                    ($row['status']==='review'&&$before['status']!=='review')||array_diff($row['warnings'],$before['warnings']))
                    throw ValidationException::withMessages(['file'=>'第'.$line.'行已失效或重复校验结果发生变化，请重新上传预览；本批未写入。']);
                if(($before['status']==='review'||$row['status']==='review')&&empty($d['accept_review']))throw ValidationException::withMessages(['file'=>'已选择疑似重复行，请明确确认它们是不同客户。']);
                $chosen[]=$row;
            }
            $n=0;foreach($chosen as $row){
                $customer=$customers->create($row['data'],true);
                Audit::add($customer->id,'customer_imported',['batch_id'=>$batch->id,'line'=>$row['line'],'followup_hold'=>true]);
                $n++;
            }
            $batch->update(['payload'=>null,'completed_at'=>now(),'summary'=>['created'=>$n,'not_selected'=>count($current['rows'])-$n]]);
            Audit::add(null,'customers_imported',['batch_id'=>$batch->id,'created'=>$n,'not_selected'=>count($current['rows'])-$n]);
            return $n;
        });
        return redirect()->route('health.customers.index')->with('success','新增 '.$created.' 名客户。未选择行未导入；已冻结自动随访，短信授权关闭，请逐档核对后恢复。');
    }
    public function export(Request $request,CustomerFilters $filters,HealthWorkbook $book)
    {
        [$query]=$filters->query($request);$format=$this->format($request);
        $headers=['客户编号','客户姓名','性别','年龄','出生日期','手机号','客户来源','所属中心','负责人','成交状态','服务状态','短信授权','随访冻结','建档时间'];
        $rows=(function()use($query){
            foreach($query->lazyByIdDesc(500) as $c)yield [$c->code,$c->name,Customer::SEXES[$c->sex]??'未填写',$c->display_age,
                $c->birthday?->toDateString(),$c->phone,Customer::SOURCES[$c->source]??'待补充',$c->center?->name??'未分配',$c->staff?->name??'未分配',
                Customer::DEALS[$c->deal_status]??$c->deal_status,Customer::SERVICES[$c->service_status]??$c->service_status,$c->sms_opt_in?'已授权':'未授权',$c->followup_hold?'是':'否',$c->created_at?->format('Y-m-d H:i:s')];
        })();
        $response=$book->download('客户档案_'.today()->toDateString(),$format,$headers,$rows);
        Audit::add(null,'customers_exported',['format'=>$format]);
        return $response;
    }
}
