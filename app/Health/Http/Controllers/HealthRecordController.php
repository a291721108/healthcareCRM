<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{Customer,Catalog,HealthRecord,HealthIndicator,HealthReportItem,HealthAttachment};
use App\Health\Services\{Audit,HealthDecimal,HealthComparison,FollowupEngine};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

class HealthRecordController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'from'=>['nullable','date_format:Y-m-d'],'to'=>array_merge(['nullable','date_format:Y-m-d'],$request->filled('from')?['after_or_equal:from']:[]),'source'=>['nullable',Rule::in(array_keys(HealthRecord::SOURCES))]]);
        $query=HealthRecord::with(['customer.center','catalog'])->withCount(['items','attachments']);
        if(filled($filter['q']??null)){
            $term='%'.trim($filter['q']).'%';
            $query->where(fn($q)=>$q->where('title','like',$term)->orWhere('institution','like',$term)->orWhereHas('customer',fn($c)=>$c->where('name','like',$term)->orWhere('code','like',$term)->orWhere('phone','like',$term)));
        }
        if(isset($filter['from'])) $query->whereDate('report_date','>=',$filter['from']);
        if(isset($filter['to'])) $query->whereDate('report_date','<=',$filter['to']);
        if(isset($filter['source'])) $query->where('source',$filter['source']);
        $records=$query->orderByDesc('report_date')->orderByDesc('id')->paginate(15)->withQueryString();
        $customer=null;
        return view('rui-health.records.index',compact('records','customer','filter'));
    }
    public function customerIndex(Customer $customer)
    {
        $records=HealthRecord::where('customer_id',$customer->id)->with(['customer.center','catalog'])->withCount(['items','attachments'])->orderByDesc('report_date')->orderByDesc('id')->paginate(15);
        $filter=[];
        return view('rui-health.records.index',compact('records','customer','filter'));
    }
    public function create(Customer $customer)
    {
        return $this->recordForm($customer,new HealthRecord(['source'=>'self','result_label'=>'pending','report_date'=>today()]));
    }
    public function store(Request $request,Customer $customer)
    {
        $data=$this->validateRecord($request);
        $record=DB::transaction(function()use($data,$customer){
            $lockedCustomer=Customer::lockForUpdate()->findOrFail($customer->id);
            $record=HealthRecord::create($data+['customer_id'=>$customer->id]);
            Audit::add($customer->id,'health_record_created',['record_id'=>$record->id]);
            app(FollowupEngine::class)->syncCustomerLocked($lockedCustomer);
            return $record;
        });
        return redirect()->route('health.records.show',[$customer,$record])->with('success','报告档案已建立，可继续上传附件、录入指标。');
    }
    public function show(Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        $record->load(['catalog','attachments','items.indicator','items.revisions']);
        $revisions=$record->revisions()->latest('id')->get();
        return view('rui-health.records.show',compact('customer','record','revisions'));
    }
    public function edit(Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        return $this->recordForm($customer,$record);
    }
    public function update(Request $request,Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        $data=$this->validateRecord($request,$record);
        $reason=$request->validate(['reason'=>['required','string','max:500']])['reason'];
        DB::transaction(function()use($customer,$record,$data,$reason){
            $lockedCustomer=Customer::lockForUpdate()->findOrFail($customer->id);
            $locked=HealthRecord::lockForUpdate()->findOrFail($record->id);
            $this->owned($customer,$locked);
            $locked->revisions()->create(['previous_data'=>$locked->only($locked->getFillable()),'reason'=>$reason]);
            $locked->update($data);
            Audit::add($customer->id,'health_record_corrected',['record_id'=>$record->id]);
            app(FollowupEngine::class)->syncCustomerLocked($lockedCustomer);
        });
        return redirect()->route('health.records.show',[$customer,$record])->with('success','报告信息已更正，旧版本保留。');
    }
    public function createItem(Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        return $this->itemForm($customer,$record,new HealthReportItem());
    }
    public function editItem(Customer $customer,HealthRecord $record,HealthReportItem $item)
    {
        $this->owned($customer,$record,$item);
        return $this->itemForm($customer,$record,$item);
    }
    public function storeItem(Request $request,Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        $data=$this->validateItem($request);
        DB::transaction(function()use($customer,$record,$data){
            $locked=HealthRecord::lockForUpdate()->findOrFail($record->id);
            $this->ensureUniqueItem($locked,$data);
            $item=$locked->items()->create($data);
            Audit::add($customer->id,'health_item_created',['record_id'=>$record->id,'item_id'=>$item->id]);
        });
        $redirect=$request->boolean('continue')?'health.records.items.create':'health.records.show';
        return redirect()->route($redirect,[$customer,$record])->with('success','指标已保存。');
    }
    public function updateItem(Request $request,Customer $customer,HealthRecord $record,HealthReportItem $item)
    {
        $this->owned($customer,$record,$item);
        $data=$this->validateItem($request,$item);
        $reason=$request->validate(['reason'=>['required','string','max:500']])['reason'];
        DB::transaction(function()use($customer,$record,$item,$data,$reason){
            $locked=HealthRecord::lockForUpdate()->findOrFail($record->id);
            $current=HealthReportItem::lockForUpdate()->findOrFail($item->id);
            $this->owned($customer,$locked,$current);
            $this->ensureUniqueItem($locked,$data,$current);
            $snapshot=$current->only($current->getFillable());
            $snapshot['indicator_code']=$current->indicator?->code;
            $snapshot['indicator_name']=$current->indicator?->name;
            $current->revisions()->create(['previous_data'=>$snapshot,'reason'=>$reason]);
            $current->update($data);
            Audit::add($customer->id,'health_item_corrected',['record_id'=>$record->id,'item_id'=>$item->id]);
        });
        return redirect()->route('health.records.show',[$customer,$record])->with('success','指标已更正，旧值保留在更正历史。');
    }
    public function upload(Request $request,Customer $customer,HealthRecord $record)
    {
        $this->owned($customer,$record);
        $data=$request->validate([
            'attachments'=>['required','array','min:1','max:8'],
            'attachments.*'=>['required','file','mimes:pdf,jpg,jpeg,png,webp','max:20480'],
        ],['attachments.*.mimes'=>'只支持 PDF、JPG、PNG、WEBP 附件。','attachments.*.max'=>'每个附件不得超过 20 MB。']);
        $disk=$this->disk();$paths=[];
        try {
            DB::transaction(function()use($customer,$record,$data,$disk,&$paths){
                HealthRecord::lockForUpdate()->findOrFail($record->id);
                foreach($data['attachments'] as $file){
                    $mime=$file->getMimeType();
                    $suffix=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
                    if($suffix===null) throw ValidationException::withMessages(['attachments'=>'附件内容类型不支持。']);
                    $path=$disk->putFileAs('reports/'.$record->id,$file,Str::uuid()->toString().'.'.$suffix);
                    if(!$path) throw new \RuntimeException('附件写入失败。');
                    $paths[]=$path;
                    $name=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','_',basename(str_replace('\\','/', $file->getClientOriginalName())))??'附件',0,240);
                    $record->attachments()->create(['original_name'=>$name,'path'=>$path,'mime'=>$mime,'size'=>$file->getSize()]);
                }
                Audit::add($customer->id,'health_attachments_added',['record_id'=>$record->id,'count'=>count($paths)]);
            });
        }catch(\Throwable $e){
            foreach($paths as $path){try{$disk->delete($path);}catch(\Throwable $ignored){report($ignored);}}
            throw $e;
        }
        return redirect()->route('health.records.show',[$customer,$record])->with('success','附件已上传，既有附件未被覆盖。');
    }
    public function download(Customer $customer,HealthRecord $record,HealthAttachment $attachment)
    {
        $this->owned($customer,$record);
        abort_unless((int)$attachment->health_record_id===(int)$record->id,404);
        $disk=$this->disk();
        abort_unless($disk->exists($attachment->path),404);
        return $disk->download($attachment->path,$attachment->original_name,[
            'Content-Type'=>'application/octet-stream','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function compare(Request $request,Customer $customer,HealthComparison $comparison)
    {
        $filter=$request->validate(['report_ids'=>['nullable','array','max:10'],'report_ids.*'=>['required','integer','distinct']]);
        $all=HealthRecord::where('customer_id',$customer->id)->orderByDesc('report_date')->orderByDesc('id')->get();
        $ids=isset($filter['report_ids'])?array_map('intval',$filter['report_ids']):$all->take(3)->pluck('id')->all();
        $selected=HealthRecord::where('customer_id',$customer->id)->whereIn('id',$ids)->with(['items.indicator','catalog'])->get()
            ->sortBy(fn($r)=>$r->effectiveDate().':'.str_pad((string)$r->id,20,'0',STR_PAD_LEFT))->values();
        if($selected->count()!==count($ids)) throw ValidationException::withMessages(['report_ids'=>'选择的报告不存在或不属于当前客户。']);
        $rows=$comparison->build($selected);
        return view('rui-health.records.compare',compact('customer','all','ids','selected','rows'));
    }
    private function owned(Customer $customer,HealthRecord $record,?HealthReportItem $item=null): void
    {
        abort_unless((int)$record->customer_id===(int)$customer->id,404);
        if($item) abort_unless((int)$item->health_record_id===(int)$record->id,404);
    }
    private function recordForm(Customer $customer,HealthRecord $record)
    {
        $catalogs=Catalog::where('kind','test')->where(function($q)use($record){
            $q->where('enabled',true);
            if($record->catalog_id) $q->orWhere('id',$record->catalog_id);
        })->orderBy('category')->orderBy('id')->get();
        return view('rui-health.records.form',compact('customer','record','catalogs'));
    }
    private function itemForm(Customer $customer,HealthRecord $record,HealthReportItem $item)
    {
        $indicators=HealthIndicator::where(function($q)use($item){
            $q->where('enabled',true);
            if($item->indicator_id) $q->orWhere('id',$item->indicator_id);
        })->orderBy('category')->orderBy('name')->get();
        return view('rui-health.records.item',compact('customer','record','item','indicators'));
    }
    private function validateRecord(Request $request,?HealthRecord $record=null): array
    {
        $data=$request->validate([
            'title'=>['required','string','max:150'],'report_date'=>['required','date_format:Y-m-d','before_or_equal:today'],
            'test_date'=>['nullable','date_format:Y-m-d','before_or_equal:report_date'],
            'source'=>['required',Rule::in(array_keys(HealthRecord::SOURCES))],
            'institution'=>['nullable','string','max:180'],'catalog_id'=>['nullable','integer',Rule::exists('catalogs','id')->where('kind','test')],
            'result_label'=>['required',Rule::in(array_keys(HealthRecord::LABELS))],
            'result_tag'=>['nullable','string','max:100'],
            'history'=>['nullable','string','max:10000'],'physical_condition'=>['nullable','string','max:10000'],
            'abnormal_summary'=>['nullable','string','max:10000'],'note'=>['nullable','string','max:10000'],
        ]);
        if(!empty($data['catalog_id']) && (int)$data['catalog_id']!==(int)($record?->catalog_id??0) && !Catalog::whereKey($data['catalog_id'])->where('kind','test')->where('enabled',true)->exists()){
            throw ValidationException::withMessages(['catalog_id'=>'检测项目已停用，请选择启用项目。']);
        }
        return $data;
    }
    private function validateItem(Request $request,?HealthReportItem $item=null): array
    {
        $data=$request->validate([
            'indicator_id'=>['required','integer','exists:health_indicators,id'],'raw_name'=>['nullable','string','max:150'],
            'raw_result'=>['required','string','max:255'],'unit'=>['nullable','string','max:50'],
            'reference_low'=>['nullable','string','max:30'],'reference_high'=>['nullable','string','max:30'],
            'reference_text'=>['nullable','string','max:255'],'note'=>['nullable','string','max:2000'],
        ]);
        if((int)$data['indicator_id']!==(int)($item?->indicator_id??0) && !HealthIndicator::whereKey($data['indicator_id'])->where('enabled',true)->exists()){
            throw ValidationException::withMessages(['indicator_id'=>'该指标已停用，请选择启用指标。']);
        }
        $data['unit']=trim((string)($data['unit']??''));
        $data['unit_key']=hash('sha256',$data['unit']);
        $data['numeric_value']=HealthDecimal::clean($data['raw_result']);
        foreach(['reference_low','reference_high'] as $key){
            $raw=$data[$key]??null;
            $data[$key]=HealthDecimal::clean($raw);
            if(filled($raw) && $data[$key]===null) throw ValidationException::withMessages([$key=>'参考界限须为普通十进制数字（最多10位整数、8位小数），复杂范围请填原文。']);
        }
        $low=HealthDecimal::parse($data['reference_low']);$high=HealthDecimal::parse($data['reference_high']);
        if($low!==null && $high!==null && $low>$high) throw ValidationException::withMessages(['reference_high'=>'参考上限不得小于下限。']);
        return $data;
    }
    private function ensureUniqueItem(HealthRecord $record,array $data,?HealthReportItem $item=null): void
    {
        $q=$record->items()->where('indicator_id',$data['indicator_id'])->where('unit_key',$data['unit_key']);
        if($item) $q->where('id','!=',$item->id);
        if($q->exists()) throw ValidationException::withMessages(['indicator_id'=>'该报告已录入同一标准指标及单位，请更正已有明细或为独立检测另建报告。']);
    }
    private function disk()
    {
        // Dedicated private storage, independent of the existing application's public disk.
        $root=app()->environment('testing') ? config('rui_health.test_reports_root',storage_path('app/private/rui-health')) : storage_path('app/private/rui-health');
        return Storage::build(['driver'=>'local','root'=>$root,'throw'=>true]);
    }
}
