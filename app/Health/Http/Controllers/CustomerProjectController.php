<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{Customer,CustomerProject,ServicePlan,Catalog,Staff,HealthRecord,HealthProjectAttachment,Center};
use App\Health\Services\{TreatmentSchedule,HealthDecimal,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

class CustomerProjectController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable',Rule::in(array_keys(CustomerProject::STATUSES))],'center_id'=>['nullable','integer','exists:centers,id']]);
        $query=$this->projectQuery();
        if(filled($filter['q']??null)){
            $term='%'.trim($filter['q']).'%';
            $query->where(fn($q)=>$q->where('project_name','like',$term)->orWhereHas('customer',fn($c)=>$c->where('name','like',$term)->orWhere('code','like',$term)));
        }
        if(isset($filter['status']))$query->where('status',$filter['status']);
        if(isset($filter['center_id']))$query->whereHas('customer',fn($c)=>$c->where('center_id',$filter['center_id']));
        $projects=$query->latest('id')->paginate(15)->withQueryString();
        $centers=Center::orderBy('name')->get();$customer=null;
        return view('rui-health.projects.index',compact('projects','customer','filter','centers'));
    }
    public function customerIndex(Customer $customer)
    {
        $projects=$this->projectQuery()->where('customer_id',$customer->id)->latest('id')->paginate(15);
        $centers=collect();$filter=[];
        return view('rui-health.projects.index',compact('projects','customer','centers','filter'));
    }
    private function projectQuery()
    {
        return CustomerProject::with(['customer.center','staff'])->withCount([
            'plans as completed_count'=>fn($q)=>$q->where('status','completed'),
            'plans as canceled_count'=>fn($q)=>$q->where('status','canceled'),
            'plans as remaining_count'=>fn($q)=>$q->whereIn('status',ServicePlan::OPEN),
        ])->withMin(['plans as next_planned_on'=>fn($q)=>$q->whereIn('status',ServicePlan::OPEN)->whereNotNull('planned_on')],'planned_on');
    }
    public function create(Customer $customer)
    {
        abort_unless($customer->isActive(),403,'客户服务已停止，不能新增项目。');
        return $this->form($customer,new CustomerProject(['confirmed_on'=>today(),'staff_id'=>$customer->staff_id,'schedule_mode'=>'custom','planned_count'=>1]));
    }
    public function store(Request $request,Customer $customer,TreatmentSchedule $service)
    {
        $meta=$this->metadata($request,$customer);
        $meta['catalog_id']=$request->validate(['catalog_id'=>['required','integer','exists:catalogs,id']])['catalog_id'];
        $request->validate(['confirmed_scheme'=>['accepted']],['confirmed_scheme.accepted'=>'请确认已由专业人员确认方案，系统仅登记。']);
        $data=$request->validate([
            'planned_count'=>['required','integer','between:1,100'],
            'first_date'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31','required_if:schedule_mode,fixed'],
            'first_time'=>['nullable','date_format:H:i'],
            'sessions'=>['nullable','array','max:100'],
            'sessions.*'=>['array:date,time'],
            'sessions.*.date'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],
            'sessions.*.time'=>['nullable','date_format:H:i'],
        ]);
        if($meta['schedule_mode']==='custom'){
            $data['sessions']=array_values($data['sessions']??[]);
            if(count($data['sessions'])!==(int)$data['planned_count'])
                throw ValidationException::withMessages(['sessions'=>'请为每次疗程保留一行（日期可待定）。']);
        }
        $p=$service->create($customer,$meta,$data);
        return redirect()->route('health.projects.show',[$customer,$p])->with('success','已建立项目与独立疗程。');
    }
    public function show(Customer $customer,CustomerProject $project)
    {
        $this->owned($customer,$project);
        $project->load(['staff','catalog','healthRecord','attachments','plans'=>fn($q)=>$q->orderBy('sequence')]);
        $project->setRelation('customer',$customer);
        foreach($project->plans as $plan)$plan->setRelation('project',$project);
        $events=$project->events()->latest('id')->paginate(10);
        return view('rui-health.projects.show',compact('customer','project','events'));
    }
    public function edit(Customer $customer,CustomerProject $project)
    {
        $this->owned($customer,$project);return $this->form($customer,$project);
    }
    public function update(Request $request,Customer $customer,CustomerProject $project,TreatmentSchedule $service)
    {
        $this->owned($customer,$project);
        $meta=$this->metadata($request,$customer,$project);
        $reason=$request->validate(['reason'=>['required','string','max:500'],'confirmed_scheme'=>['accepted']])['reason'];
        $service->update($customer,$project,$meta,$reason);
        return redirect()->route('health.projects.show',[$customer,$project])->with('success','方案资料已修改，原版本与已有预约保留。');
    }
    public function statusForm(Customer $customer,CustomerProject $project)
    {
        $this->owned($customer,$project);
        $open=$project->plans()->whereIn('status',ServicePlan::OPEN)->orderBy('sequence')->get();
        return view('rui-health.projects.status',compact('customer','project','open'));
    }
    public function changeStatus(Request $request,Customer $customer,CustomerProject $project,TreatmentSchedule $service)
    {
        $this->owned($customer,$project);
        $data=$request->validate([
            'action'=>['required',Rule::in(['pause','resume','cancel'])],'reason'=>['required','string','max:500'],'confirm'=>['accepted'],
            'resume_slots'=>['nullable','array','max:100'],'resume_slots.*'=>['array:date,time,revision'],
            'resume_slots.*.date'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],
            'resume_slots.*.time'=>['nullable','date_format:H:i'],'resume_slots.*.revision'=>['required','integer','min:0'],
        ],['confirm.accepted'=>'请确认项目状态操作及日期。']);
        $service->changeStatus($customer,$project,$data);
        return redirect()->route('health.projects.show',[$customer,$project])->with('success','项目状态已更新，历史保留。');
    }
    public function appendForm(Customer $customer,CustomerProject $project)
    {
        $this->owned($customer,$project);$project->setRelation('customer',$customer);
        abort_unless($project->maySchedule(),403);
        $suggestion=null;
        if($project->schedule_mode==='fixed'&&$project->interval_days){
            $last=$project->plans()->where('status','!=','canceled')->orderByDesc('sequence')->first();
            $date=$last?->actual_on??$last?->planned_on;
            if($date){
                try{$suggestion=TreatmentSchedule::day($date->toDateString(),$project->interval_days);}catch(ValidationException $ignored){}
            }
        }
        return view('rui-health.projects.append',compact('customer','project','suggestion'));
    }
    public function append(Request $request,Customer $customer,CustomerProject $project,TreatmentSchedule $service)
    {
        $this->owned($customer,$project);
        $data=$request->validate(['planned_on'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],'planned_time'=>['nullable','date_format:H:i'],'reason'=>['required','string','max:500'],'confirm'=>['accepted']]);
        $service->append($customer,$project,$data);
        return redirect()->route('health.projects.show',[$customer,$project])->with('success','已追加一次疗程。');
    }
    public function actionForm(Customer $customer,CustomerProject $project,ServicePlan $plan,string $action)
    {
        $this->owned($customer,$project,$plan);$project->setRelation('customer',$customer);
        abort_unless(in_array($action,['reschedule','complete','correct','cancel'],true),404);
        if($action==='correct')abort_unless($plan->status==='completed',403);
        else abort_unless($plan->isOpen()&&$project->maySchedule(),403);
        $following=$project->plans()->where('sequence','>',$plan->sequence)->whereIn('status',ServicePlan::OPEN)->orderBy('sequence')->get();
        return view('rui-health.projects.action',compact('customer','project','plan','action','following'));
    }
    public function planAction(Request $request,Customer $customer,CustomerProject $project,ServicePlan $plan,string $action,TreatmentSchedule $service)
    {
        $this->owned($customer,$project,$plan);
        abort_unless(in_array($action,['reschedule','complete','correct','cancel'],true),404);
        $shift=$request->validate(['shift_following'=>['required','boolean']])['shift_following']??0;
        if($action==='reschedule'){
            $data=$request->validate(['planned_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],
                'planned_time'=>['nullable','date_format:H:i'],'reason'=>['required','string','max:500'],'revision'=>['required','integer','min:0']]);
            $service->reschedule($customer,$project,$plan,$data+['shift_following'=>(bool)$shift]);
        }elseif(in_array($action,['complete','correct'],true)){
            $rules=['actual_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
                'actual_time'=>['nullable','date_format:H:i'],'completion_note'=>['nullable','string','max:2000'],'confirm'=>['accepted']];
            if($action==='correct')$rules['reason']=['required','string','max:500'];
            else $rules['revision']=['required','integer','min:0'];
            $data=$request->validate($rules)+['shift_following'=>(bool)$shift];
            if($action==='correct')$service->correct($customer,$project,$plan,$data);
            else $service->complete($customer,$project,$plan,$data);
        }else{
            $reason=$request->validate(['reason'=>['required','string','max:500'],'confirm'=>['accepted']])['reason'];
            $service->cancelSession($customer,$project,$plan,$reason);
        }
        return redirect()->route('health.projects.show',[$customer,$project])->with('success','疗程记录已更新。');
    }
    public function upload(Request $request,Customer $customer,CustomerProject $project)
    {
        $this->owned($customer,$project);
        $data=$request->validate(['attachments'=>['required','array','min:1','max:8'],'attachments.*'=>['required','file','mimes:pdf,jpg,jpeg,png,webp','max:20480']]);
        $disk=$this->disk();$paths=[];
        try{
            DB::transaction(function()use($customer,$project,$data,$disk,&$paths){
                Customer::lockForUpdate()->findOrFail($customer->id);
                $locked=CustomerProject::where('customer_id',$customer->id)->lockForUpdate()->findOrFail($project->id);
                foreach($data['attachments'] as $file){
                    $mime=$file->getMimeType();
                    $suffix=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
                    if(!$suffix)throw ValidationException::withMessages(['attachments'=>'附件内容类型不支持。']);
                    $path=$disk->putFileAs('projects/'.$locked->id,$file,Str::uuid()->toString().'.'.$suffix);
                    if(!$path)throw new \RuntimeException('附件写入失败。');
                    $paths[]=$path;
                    $name=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','_',basename(str_replace('\\','/',$file->getClientOriginalName())))??'附件',0,240);
                    $locked->attachments()->create(['original_name'=>$name,'path'=>$path,'mime'=>$mime,'size'=>$file->getSize()]);
                }
                $locked->events()->create(['type'=>'attachments_added','changes'=>['count'=>count($paths)]]);
                Audit::add($customer->id,'project_attachments_added',['project_id'=>$locked->id,'count'=>count($paths)]);
            });
        }catch(\Throwable $e){foreach($paths as $path){try{$disk->delete($path);}catch(\Throwable $ignored){report($ignored);}}throw $e;}
        return redirect()->route('health.projects.show',[$customer,$project])->with('success','方案附件已追加保存。');
    }
    public function download(Customer $customer,CustomerProject $project,HealthProjectAttachment $attachment)
    {
        $this->owned($customer,$project);
        abort_unless((int)$attachment->customer_project_id===(int)$project->id,404);
        $disk=$this->disk();abort_unless($disk->exists($attachment->path),404);
        return $disk->download($attachment->path,$attachment->original_name,['Content-Type'=>'application/octet-stream','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff']);
    }
    private function disk(){return Storage::build(['driver'=>'local','root'=>storage_path('app/private/rui-health'),'throw'=>true]);}
    private function owned(Customer $c,CustomerProject $p,?ServicePlan $plan=null): void
    {
        abort_unless((int)$p->customer_id===(int)$c->id,404);
        if($plan)abort_unless((int)$plan->customer_project_id===(int)$p->id,404);
    }
    private function form(Customer $customer,CustomerProject $project)
    {
        $catalogs=Catalog::where('enabled',true)->orderBy('category')->orderBy('kind')->orderBy('name')->get();
        $staff=Staff::where(fn($q)=>$q->where('enabled',true)->when($project->staff_id,fn($s)=>$s->orWhere('id',$project->staff_id)))->with('center')->orderBy('name')->get();
        $reports=HealthRecord::where('customer_id',$customer->id)->orderByDesc('report_date')->get();
        return view('rui-health.projects.form',compact('customer','project','catalogs','staff','reports'));
    }
    private function metadata(Request $request,Customer $customer,?CustomerProject $project=null): array
    {
        $data=$request->validate([
            'staff_id'=>['nullable','integer','exists:staff,id'],
            'health_record_id'=>['nullable','integer',Rule::exists('health_records','id')->where('customer_id',$customer->id)],
            'confirmed_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
            'purchased_on'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
            'start_on'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],
            'confirmed_by'=>['nullable','string','max:100'],'scheme'=>['required','string','max:10000'],
            'quantity'=>['nullable','string','max:30'],'unit'=>['nullable','string','max:50','required_with:quantity'],
            'schedule_mode'=>['required',Rule::in(array_keys(CustomerProject::MODES))],
            'interval_days'=>['nullable','integer','between:1,3650','required_if:schedule_mode,fixed'],
            'note'=>['nullable','string','max:5000'],
            'appointment_target'=>['nullable',Rule::in(array_keys(\App\Health\Services\Sms\SmsPlanner::TARGETS))],
            'appointment_send_time'=>['nullable','date_format:H:i'],
        ]);
        foreach(['staff_id','health_record_id','purchased_on','start_on','confirmed_by','quantity','unit','note'] as $key)$data[$key]=$data[$key]??null;
        if($data['quantity']!==null){
            $qty=HealthDecimal::parse($data['quantity']);
            if($qty===null||$qty<=0)throw ValidationException::withMessages(['quantity'=>'数量须为大于零的十进制数，最多10位整数、8位小数。']);
            $data['quantity']=HealthDecimal::format($qty);
        }
        $data['appointment_target']=$data['appointment_target']??$project?->appointment_target??'staff';
        if(!array_key_exists('appointment_send_time',$data))$data['appointment_send_time']=$project?->appointment_send_time;
        $data['interval_days']=$data['schedule_mode']==='fixed'?(int)$data['interval_days']:null;
        return $data;
    }
}
