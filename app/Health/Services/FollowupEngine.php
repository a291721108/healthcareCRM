<?php
namespace App\Health\Services;
use App\Health\Models\{Customer,CustomerProject,FollowupRule,Followup,HealthRecord,Staff};
use Illuminate\Support\Facades\DB;

final class FollowupEngine
{
    public function __construct(private FollowupDates $dates){}
    public function customerAllowed(Customer $c): bool{return $c->isActive()&&!$c->followup_hold;}
    public function projectAllowed(?CustomerProject $p): bool{return !$p||in_array($p->status,['pending','in_progress','completed','closed'],true);}
    private function matches(FollowupRule $r,Customer $c): bool
    {
        return $r->enabled && $this->customerAllowed($c)
            && ($r->deal_condition==='any'||$r->deal_condition===$c->deal_status)
            && (!$r->customer_source||$r->customer_source===$c->source);
    }
    private function staffId(?int $preferred,?int $fallback): ?int
    {
        foreach(array_unique(array_filter([$preferred,$fallback])) as $id)if(Staff::whereKey($id)->where('enabled',true)->exists())return (int)$id;
        return null;
    }
    private function sources(FollowupRule $r,Customer $c): array
    {
        if(!$this->matches($r,$c))return [];
        $out=[];
        $push=function(string $type,int $id,?string $date,?CustomerProject $p=null,?int $plan=null,?int $report=null)use(&$out,$c){
            if($date===null)return;
            $out[$type.':'.$id]=['type'=>$type,'id'=>$id,'anchor'=>$date,'project_id'=>$p?->id,'plan_id'=>$plan,'report_id'=>$report,'staff_id'=>$this->staffId($p?->staff_id,$c->staff_id)];
        };
        if($r->trigger==='customer_created'){
            $push('customer',$c->id,$c->created_at?->toDateString());return $out;
        }
        if($r->trigger==='report_date'){
            $reports=HealthRecord::where('customer_id',$c->id)->with('catalog')->get();
            foreach($reports as $report){
                if($r->catalog_id&&(int)$report->catalog_id!==(int)$r->catalog_id)continue;
                if($r->category&&$report->catalog?->category!==$r->category)continue;
                if($r->result_label&&$report->result_label!==$r->result_label)continue;
                if($r->result_tag&&$report->result_tag!==$r->result_tag)continue;
                $push('record',$report->id,$report->report_date?->toDateString(),null,null,$report->id);
            }
            return $out;
        }
        $projects=CustomerProject::where('customer_id',$c->id)->with('plans')->get();
        foreach($projects as $p){
            if(!$this->projectAllowed($p))continue;
            if($r->stop_on_project_end&&in_array($p->status,['completed','closed'],true))continue;
            if($r->category&&$p->business_category!==$r->category)continue;
            if($r->catalog_id&&(int)$p->catalog_id!==(int)$r->catalog_id)continue;
            if($r->trigger==='session_completed'){
                foreach($p->plans as $row)if($row->status==='completed')$push('plan',$row->id,$row->actual_on?->toDateString(),$p,$row->id);
                continue;
            }
            $date=match($r->trigger){
                'scheme_confirmed'=>$p->confirmed_on?->toDateString(),
                'project_purchase'=>$p->purchased_on?->toDateString(),
                'project_start'=>$p->start_on?->toDateString(),
                'project_completed'=>$p->status==='completed'?$p->plans->where('status','completed')->map(fn($row)=>$row->actual_on?->toDateString())->filter()->max():null,
                default=>null,
            };
            $push('project',$p->id,$date,$p);
        }
        return $out;
    }
    private function key(FollowupRule $r,array $src,int $i): string{return hash('sha256',$r->id.'|'.$src['type'].'|'.$src['id'].'|'.$i);}
    private function data(FollowupRule $r,Customer $c,array $src,int $i,string $due): array
    {
        $key=$this->key($r,$src,$i);
        return ['customer_id'=>$c->id,'customer_project_id'=>$src['project_id'],'service_plan_id'=>$src['plan_id'],'health_record_id'=>$src['report_id'],'rule_id'=>$r->id,
            'staff_id'=>$src['staff_id'],'title'=>$r->name,'source_type'=>$src['type'],'source_id'=>$src['id'],'occurrence'=>$i,'business_key'=>$key,'active_key'=>$key,
            'rule_revision'=>$r->revision,'anchor_on'=>$src['anchor'],'due_on'=>$due,'target'=>$r->target,'send_time'=>$r->send_time?substr($r->send_time,0,5):null,'status'=>'pending'];
    }
    private function changed(Followup $task,array $data): bool
    {
        foreach($data as $field=>$value){
            $old=$task->$field;
            if(in_array($field,['due_on','anchor_on']))$old=$old?->toDateString();
            if($field==='send_time'&&$old)$old=substr($old,0,5);
            if((string)$old!==(string)$value)return true;
        }
        return false;
    }
    /** Reconcile one rule for a customer; preview and apply use identical decisions. */
    private function actions(FollowupRule $r,Customer $c): array
    {
        $today=today()->toDateString();$sources=$this->sources($r,$c);$actions=[];
        $existing=Followup::where('customer_id',$c->id)->where('rule_id',$r->id)->get();
        $blocked=$existing->whereNotNull('active_key')->keyBy('active_key');
        foreach($existing->where('status','pending') as $task){
            $src=$sources[$task->source_type.':'.$task->source_id]??null;
            $due=$src?$this->dates->at($r,$src['anchor'],(int)$task->occurrence):null;
            if(!$src||$due===null){
                $actions[]=['type'=>'cancel','task'=>$task,'reason'=>'规则或起算条件不再适用'];
                continue;
            }
            $current=$task->due_on->toDateString();
            if($task->manual_override)$due=$current;
            elseif($due<$today&&$due!==$current){
                $actions[]=['type'=>'cancel','task'=>$task,'reason'=>'重算日期已经过去，不补发历史待办'];continue;
            }
            $data=$this->data($r,$c,$src,(int)$task->occurrence,$due);
            if($task->manual_override){
                $data['title']=$task->title;$data['staff_id']=$task->staff_id;$data['target']=$task->target;$data['send_time']=$task->send_time?substr($task->send_time,0,5):null;
            }
            if($this->changed($task,$data))$actions[]=['type'=>'update','task'=>$task,'data'=>$data];
        }
        foreach($sources as $src)foreach($this->dates->future($r,$src['anchor'],$today) as $i=>$due){
            $key=$this->key($r,$src,$i);
            if(!$blocked->has($key))$actions[]=['type'=>'create','data'=>$this->data($r,$c,$src,$i,$due)];
        }
        return $actions;
    }
    public function event(Followup $task,string $type,?string $reason=null,array $changes=[]): void
    {
        $task->events()->create(['type'=>$type,'reason'=>$reason===null?null:mb_substr($reason,0,500),'changes'=>$changes]);
        Audit::add($task->customer_id,'followup_'.$type,['followup_id'=>$task->id]);
    }
    public function cancel(Followup $task,string $reason,bool $system=true): void
    {
        if($task->status!=='pending')return;
        $task->fill(['status'=>'canceled','canceled_at'=>now(),'cancel_reason'=>mb_substr($reason,0,500)]);
        // System cancellation retains historical business_key, releases active identity for future explicit recovery.
        if($system)$task->active_key=null;
        $task->save();$this->event($task,'canceled',$reason);
    }
    private function apply(array $actions): array
    {
        $counts=['create'=>0,'update'=>0,'cancel'=>0];
        foreach($actions as $action){
            $type=$action['type'];
            if($type==='cancel')$this->cancel($action['task'],$action['reason']);
            elseif($type==='update'){
                $task=$action['task'];$before=$task->only(array_keys($action['data']));
                $task->update($action['data']);$this->event($task,'recalculated','规则或起算日期变化',['before'=>$before,'after'=>$task->only(array_keys($action['data']))]);
            }else{
                $task=Followup::create($action['data']);
                $this->event($task,'generated');
            }
            $counts[$type]++;
        }
        return $counts;
    }
    /** Caller must already hold the customer row lock. */
    public function syncCustomerLocked(Customer $c,bool $syncSms=true): array
    {
        $counts=['create'=>0,'update'=>0,'cancel'=>0];
        if(!$this->customerAllowed($c)){if($syncSms)app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);return $counts;}
        foreach(FollowupRule::where('enabled',true)->where('pending_rebuild',false)->orderBy('id')->get() as $r){
            $n=$this->apply($this->actions($r,$c));foreach($n as $k=>$v)$counts[$k]+=$v;
        }
        if($syncSms)app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
        return $counts;
    }
    public function stopCustomer(Customer $c,string $reason): void
    {
        foreach(Followup::where('customer_id',$c->id)->where('status','pending')->lockForUpdate()->get() as $task)$this->cancel($task,$reason);
    }
    public function stopProject(CustomerProject $p,string $reason): void
    {
        foreach(Followup::where('customer_project_id',$p->id)->where('status','pending')->lockForUpdate()->get() as $task)$this->cancel($task,$reason);
    }
    public function syncAll(bool $syncSms=true): array
    {
        $counts=['create'=>0,'update'=>0,'cancel'=>0];
        Customer::select('id')->orderBy('id')->chunkById(100,function($rows)use(&$counts,$syncSms){
            foreach($rows as $row){
                $n=DB::transaction(fn()=>$this->syncCustomerLocked(Customer::lockForUpdate()->findOrFail($row->id),$syncSms));
                foreach($n as $k=>$v)$counts[$k]+=$v;
            }
        });
        return $counts;
    }
    public function preview(FollowupRule $r): array
    {
        $counts=['create'=>0,'update'=>0,'cancel'=>0];$sample=[];
        Customer::orderBy('id')->chunkById(100,function($rows)use($r,&$counts,&$sample){
            foreach($rows as $c)foreach($this->actions($r,$c) as $action){
                $counts[$action['type']]++;
                if(count($sample)<25)$sample[]=['type'=>$action['type'],'customer'=>$c->name,
                    'from'=>isset($action['task'])?$action['task']->due_on->toDateString():null,'to'=>$action['data']['due_on']??null,
                    'reason'=>$action['reason']??null];
            }
        });
        return compact('counts','sample');
    }
    public function rebuild(FollowupRule $rule,int $revision): array
    {
        $counts=['create'=>0,'update'=>0,'cancel'=>0];
        // Remain frozen until the entire rebuild finishes. Customer -> rule order on each operation.
        Customer::select('id')->orderBy('id')->chunkById(100,function($rows)use($rule,$revision,&$counts){
            foreach($rows as $row){
                $n=DB::transaction(function()use($row,$rule,$revision){
                    $c=Customer::lockForUpdate()->findOrFail($row->id);
                    $r=FollowupRule::lockForUpdate()->findOrFail($rule->id);
                    abort_if($r->revision!==$revision,409,'规则已修改，请再次预览。');
                    return $this->apply($this->actions($r,$c));
                });
                foreach($n as $k=>$v)$counts[$k]+=$v;
            }
        });
        FollowupRule::whereKey($rule->id)->where('revision',$revision)->update(['pending_rebuild'=>false]);
        app(\App\Health\Services\Sms\SmsPlanner::class)->syncAll();
        return $counts;
    }
}
