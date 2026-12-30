<?php
namespace App\Health\Services;
use App\Health\Models\{Customer,CustomerProject,ServicePlan,ServiceRecord};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ServiceExecution
{
    private function record(Customer $c,CustomerProject $p,ServicePlan $plan): ServiceRecord
    {
        return ServiceRecord::firstOrCreate(['service_plan_id'=>$plan->id],['customer_id'=>$c->id,'customer_project_id'=>$p->id,'center_id'=>$c->center_id,'outbound_status'=>'none']);
    }
    private function event(ServiceRecord $record,string $type,?string $reason,array $changes): void
    {
        $record->events()->create(['type'=>$type,'reason'=>$reason,'changes'=>$changes]);
        Audit::add($record->customer_id,'execution_'.$type,['service_record_id'=>$record->id,'plan_id'=>$record->service_plan_id]);
    }
    public function outbound(Customer $c,CustomerProject $p,ServicePlan $plan,array $data,string $reason): void
    {
        DB::transaction(function()use($c,$p,$plan,$data,$reason){
            $customer=Customer::lockForUpdate()->findOrFail($c->id);
            $project=CustomerProject::where('customer_id',$c->id)->lockForUpdate()->findOrFail($p->id);
            $row=ServicePlan::where('customer_project_id',$project->id)->lockForUpdate()->findOrFail($plan->id);
            $record=ServiceRecord::where('service_plan_id',$row->id)->lockForUpdate()->first();
            $active=$customer->isActive()&&$project->isOpen()&&$row->isOpen();
            $historical=$row->status==='completed'||$record?->outbound_status==='issued';
            if(!$active && (!$historical||!in_array($data['outbound_status'],['issued','canceled'],true)))
                throw ValidationException::withMessages(['outbound_status'=>'已停止或结束的疗程仅允许核实补正真实历史出库或取消错误出库记录，不新增出库安排。']);
            if($record?->outbound_status==='issued'&&$data['outbound_status']==='scheduled')
                throw ValidationException::withMessages(['outbound_status'=>'已出库记录不能退回待出库；错误应明确更正或取消。']);
            $record??=$this->record($customer,$project,$row);
            $before=$record->only(array_keys($data));
            if($data['outbound_status']==='issued'&&!$record->issued_at)$record->issued_at=now();
            if($data['outbound_status']!=='issued')$record->issued_at=null;
            $record->fill($data)->save();
            $this->event($record,'outbound',$reason,['before'=>$before,'after'=>$record->only(array_keys($data))]);
            // Deliberately do NOT update service_plans.status or create completion followups.
        });
    }
    /** Called by TreatmentSchedule inside its customer/project/plan transaction. */
    public function completion(Customer $c,CustomerProject $p,ServicePlan $plan,array $data,bool $correction): void
    {
        $record=$this->record($c,$p,$plan);
        $fields=['actual_service_name','infusion_method','location','actual_quantity','actual_unit','actual_note'];
        $before=$record->only($fields);
        $execution=$data['execution']??[];
        if(!isset($execution['actual_service_name'])&&!$record->actual_service_name)$execution['actual_service_name']=$p->project_name;
        $record->fill(array_intersect_key($execution,array_flip($fields)));
        if(!$record->execution_confirmed_at)$record->execution_confirmed_at=$plan->completed_at??now();
        $record->save();
        $this->event($record,$correction?'corrected':'completed',$data['reason']??null,['before'=>$before,'after'=>$record->only($fields),'actual_on'=>$plan->actual_on?->toDateString()]);
    }
}
