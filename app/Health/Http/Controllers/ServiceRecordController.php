<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\{Customer,CustomerProject,ServicePlan,ServiceRecord,Center};
use App\Health\Services\{ServiceExecution,TreatmentSchedule,HealthDecimal};
use Illuminate\Http\Request;
use Illuminate\Validation\{Rule,ValidationException};

class ServiceRecordController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'scope'=>['nullable',Rule::in(['scheduled','issued','completed','all'])],'center_id'=>['nullable','integer','exists:centers,id']]);
        $scope=$filter['scope']??'all';
        $q=ServiceRecord::with(['customer','project','plan','center']);
        match($scope){'scheduled'=>$q->where('outbound_status','scheduled')->whereHas('plan',fn($p)=>$p->operational()),'issued'=>$q->where('outbound_status','issued'),'completed'=>$q->whereHas('plan',fn($p)=>$p->where('status','completed')),default=>null};
        if(filled($filter['q']??null)){$term='%'.$filter['q'].'%';$q->where(fn($q)=>$q->where('cell_type','like',$term)->orWhereHas('customer',fn($c)=>$c->where('name','like',$term))->orWhereHas('project',fn($p)=>$p->where('project_name','like',$term)));}
        if(isset($filter['center_id']))$q->where('center_id',$filter['center_id']);
        $records=$q->orderByDesc('id')->paginate(20)->withQueryString();$centers=Center::orderBy('name')->get();
        return view('rui-health.executions.index',compact('records','centers','filter','scope'));
    }
    public function show(Customer $customer,CustomerProject $project,ServicePlan $plan)
    {
        $this->owned($customer,$project,$plan);$project->setRelation('customer',$customer);
        $record=ServiceRecord::where('service_plan_id',$plan->id)->first()??new ServiceRecord(['outbound_status'=>'none']);
        $events=$record->exists?$record->events()->latest('id')->get():collect();
        $first=$project->plans()->whereIn('status',ServicePlan::OPEN)->orderBy('sequence')->first();
        $following=$project->plans()->where('sequence','>',$plan->sequence)->whereIn('status',ServicePlan::OPEN)->orderBy('sequence')->get();
        return view('rui-health.executions.show',compact('customer','project','plan','record','events','first','following'));
    }
    public function outbound(Request $request,Customer $customer,CustomerProject $project,ServicePlan $plan,ServiceExecution $service)
    {
        $this->owned($customer,$project,$plan);
        $data=$request->validate([
            'outbound_status'=>['required',Rule::in(['scheduled','issued','canceled'])],
            'outbound_on'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31','required_if:outbound_status,scheduled,issued'],
            'pickup_time'=>['nullable','date_format:H:i'],'cell_type'=>['nullable','string','max:150','required_if:outbound_status,issued'],
            'outbound_quantity'=>['nullable','string','max:30','required_if:outbound_status,issued'],
            'outbound_unit'=>['nullable','string','max:50','required_with:outbound_quantity'],
            'sample_source'=>['nullable','string','max:200'],'cell_scheme'=>['nullable','string','max:10000'],
            'outbound_note'=>['nullable','string','max:5000'],'reason'=>['required','string','max:500'],'confirm'=>['accepted'],
        ]);
        if($data['outbound_status']==='issued'&&$data['outbound_on']>today()->toDateString())throw ValidationException::withMessages(['outbound_on'=>'已出库日期不能晚于今天。']);
        $reason=$data['reason'];unset($data['reason'],$data['confirm']);
        foreach(['outbound_on','pickup_time','cell_type','outbound_quantity','outbound_unit','sample_source','cell_scheme','outbound_note'] as $key)$data[$key]=$data[$key]??null;
        $data['outbound_quantity']=$this->number($data['outbound_quantity'],'outbound_quantity');
        $service->outbound($customer,$project,$plan,$data,$reason);
        return redirect()->route('health.executions.show',[$customer,$project,$plan])->with('success','出库记录已保存，未将疗程标记为完成。');
    }
    public function complete(Request $request,Customer $customer,CustomerProject $project,ServicePlan $plan,TreatmentSchedule $service)
    {
        $this->owned($customer,$project,$plan);
        $correct=$plan->status==='completed';
        $rules=['actual_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
            'actual_time'=>['nullable','date_format:H:i'],'completion_note'=>['nullable','string','max:2000'],
            'shift_following'=>['required','boolean'],'revision'=>['required','integer','min:0'],'confirm'=>['accepted'],
            'actual_service_name'=>['required','string','max:150'],'infusion_method'=>['nullable','string','max:100'],
            'location'=>['nullable','string','max:200'],'actual_quantity'=>['nullable','string','max:30'],'actual_unit'=>['nullable','string','max:50','required_with:actual_quantity'],
            'actual_note'=>['nullable','string','max:5000']];
        if($correct)$rules['reason']=['required','string','max:500'];
        $data=$request->validate($rules);
        $exec=[];foreach(['actual_service_name','infusion_method','location','actual_quantity','actual_unit','actual_note'] as $key)$exec[$key]=$data[$key]??null;
        $exec['actual_quantity']=$this->number($exec['actual_quantity'],'actual_quantity');$data['execution']=$exec;
        if($correct)$service->correct($customer,$project,$plan,$data);else $service->complete($customer,$project,$plan,$data);
        return redirect()->route('health.executions.show',[$customer,$project,$plan])->with('success','实际服务记录已确认，并同步疗程与符合规则的随访待办。');
    }
    private function number(?string $value,string $key): ?string
    {
        if($value===null)return null;$n=HealthDecimal::parse($value);
        if($n===null||$n<=0)throw ValidationException::withMessages([$key=>'请输入大于零的实际数量，最多10位整数和8位小数。']);
        return HealthDecimal::format($n);
    }
    private function owned(Customer $c,CustomerProject $p,ServicePlan $plan): void
    {
        abort_unless((int)$p->customer_id===(int)$c->id&&(int)$plan->customer_project_id===(int)$p->id,404);
    }
}
