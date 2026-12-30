<?php
namespace App\Health\Services;

use App\Health\Models\{Customer,CustomerProject,ServicePlan,Catalog,Staff,HealthRecord};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TreatmentSchedule
{
    private const LIMIT=100;
    public static function day(string $date,int $offset=0): string
    {
        $d=CarbonImmutable::createFromFormat('!Y-m-d',$date,config('app.timezone'))->addDays($offset)->toDateString();
        if($d<'1900-01-01'||$d>'2099-12-31') self::fail('planned_on','排期计算超出支持范围（1900—2099）。');
        return $d;
    }
    private static function distance(string $from,string $to): int
    {
        return (int)CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to),false);
    }
    private static function fail(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
    private function locked(Customer $customer,CustomerProject $project,callable $action)
    {
        return DB::transaction(function()use($customer,$project,$action){
            // Lock order is shared with CustomerService: customer -> project -> plans.
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $p=CustomerProject::where('customer_id',$c->id)->lockForUpdate()->findOrFail($project->id);
            $p->setRelation('customer',$c);
            $plans=$p->plans()->orderBy('sequence')->lockForUpdate()->get();
            $result=$action($c,$p,$plans);
            app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
            return $result;
        });
    }
    private function assertActive(Customer $c,CustomerProject $p): void
    {
        if(!$c->isActive()||!$p->isOpen()) self::fail('status','当前客户或项目已停止执行，须先核实并恢复项目。');
    }
    private function plan(Collection $plans,ServicePlan $target): ServicePlan
    {
        return $plans->firstWhere('id',$target->id)??abort(404);
    }
    private function assertOpen(ServicePlan $plan): void
    {
        if(!$plan->isOpen()) self::fail('status','该疗程已完成或取消，不能按普通预约修改。');
    }
    private function verifyRelated(Customer $c,array $data,?CustomerProject $p=null): void
    {
        if(isset($data['staff_id']) && (int)$data['staff_id']!==(int)($p?->staff_id??0)
            && !Staff::whereKey($data['staff_id'])->where('enabled',true)->exists())
            self::fail('staff_id','该工作人员已停用。');
        if(isset($data['health_record_id']) && !HealthRecord::whereKey($data['health_record_id'])->where('customer_id',$c->id)->exists())
            self::fail('health_record_id','关联报告不属于本客户。');
    }
    private function event(CustomerProject $p,string $type,?string $reason,array $changes=[],?ServicePlan $plan=null): void
    {
        $p->events()->create(['service_plan_id'=>$plan?->id,'type'=>$type,'reason'=>$reason,'changes'=>$changes]);
        Audit::add($p->customer_id,'project_'.$type,['project_id'=>$p->id,'plan_id'=>$plan?->id]);
    }
    private function planDates(ServicePlan $plan): array
    {
        return ['date'=>$plan->planned_on?->toDateString(),'time'=>$plan->planned_time?substr($plan->planned_time,0,5):null,'status'=>$plan->status];
    }
    private function actualDates(ServicePlan $plan): array
    {
        return ['date'=>$plan->actual_on?->toDateString(),'time'=>$plan->actual_time?substr($plan->actual_time,0,5):null,'note'=>$plan->completion_note];
    }
    private function changePlan(ServicePlan $plan,?string $date,?string $time,array &$changes): void
    {
        $before=$this->planDates($plan);
        $after=['date'=>$date,'time'=>$date?$time:null,'status'=>$date?'scheduled':'pending'];
        if($before===$after) return;
        $plan->planned_on=$date;
        $plan->planned_time=$after['time'];
        $plan->status=$after['status'];
        $plan->revision_count=(int)$plan->revision_count+1;
        $changes[]=['sequence'=>$plan->sequence,'plan_id'=>$plan->id,'before'=>$before,'after'=>$after];
    }
    private function ensureOrder(iterable $plans): void
    {
        $last=null;
        foreach($plans as $row){
            if($row->status==='canceled')continue;
            $date=($row->status==='completed'?$row->actual_on:$row->planned_on)?->toDateString();
            if($date===null) continue;
            if($last!==null && $date<$last) self::fail('planned_on','排期与已执行日期顺序冲突，请先核对相邻疗程日期；系统不会调整已完成疗程。');
            $last=$date;
        }
    }
    private function saveChanges(Collection $plans): void
    {
        foreach($plans as $plan) if($plan->isDirty())$plan->save();
    }
    private function synchronize(CustomerProject $p, Collection $plans): void
    {
        $open=$plans->filter(fn($plan)=>$plan->isOpen())->count();
        $complete=$plans->where('status','completed')->count();
        if($open===0) {
            $p->status=$complete===$plans->count()?'completed':($complete>0?'closed':'canceled');
        }elseif($p->isOpen())$p->status=$complete>0?'in_progress':'pending';
        if($p->isDirty('status'))$p->status_changed_at=now();
        $p->save();
    }
    public function create(Customer $customer,array $meta,array $schedule): CustomerProject
    {
        return DB::transaction(function()use($customer,$meta,$schedule){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            if(!$c->isActive()) self::fail('status','客户服务已暂停或停止，不能新增执行项目。');
            $catalog=Catalog::whereKey($meta['catalog_id'])->where('enabled',true)->lockForUpdate()->first();
            if(!$catalog)self::fail('catalog_id','请先核对并启用该项目。');
            $this->verifyRelated($c,$meta);
            $count=(int)$schedule['planned_count'];
            $days=$meta['schedule_mode']==='fixed'?(int)$meta['interval_days']:null;
            if($count<1||$count>self::LIMIT)self::fail('planned_count','疗程次数须为 1—100。');
            $slots=[];
            for($n=1;$n<=$count;$n++){
                if($days!==null){
                    if($days<1||empty($schedule['first_date']))self::fail('first_date','固定排期必须填写首次日期及间隔天数。');
                    $date=self::day($schedule['first_date'],($n-1)*$days);
                    $time=$schedule['first_time']??null;
                }else{
                    $entry=$schedule['sessions'][$n-1]??[];
                    $date=$entry['date']??null;
                    $time=$date?($entry['time']??null):null;
                }
                $slots[]=new ServicePlan(['sequence'=>$n,'original_planned_on'=>$date,'original_planned_time'=>$time,'planned_on'=>$date,'planned_time'=>$time,'status'=>$date?'scheduled':'pending']);
            }
            $this->ensureOrder($slots);
            $p=CustomerProject::create($meta+['customer_id'=>$c->id,'project_name'=>$catalog->name,'business_category'=>$catalog->category,'planned_count'=>$count,'status'=>'pending','status_changed_at'=>now()]);
            $p->plans()->saveMany($slots);
            $this->event($p,'created',null,['mode'=>$meta['schedule_mode'],'count'=>$count,'dates'=>array_map(fn($s)=>$this->planDates($s),$slots)]);
            app(FollowupEngine::class)->syncCustomerLocked($c);
            return $p;
        });
    }
    public function update(Customer $customer,CustomerProject $project,array $meta,string $reason): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($meta,$reason){
            // Metadata changes do not activate or replan stopped projects.
            $this->verifyRelated($c,$meta,$p);
            $before=$p->only(array_keys($meta));
            $p->fill($meta)->save();
            $this->event($p,'updated',$reason,['before'=>$before,'after'=>$p->only(array_keys($meta))]);
            app(FollowupEngine::class)->syncCustomerLocked($c);
        });
    }
    public function reschedule(Customer $customer,CustomerProject $project,ServicePlan $target,array $data): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($target,$data){
            $this->assertActive($c,$p);$plan=$this->plan($plans,$target);$this->assertOpen($plan);
            if((int)$data['revision']!==$plan->revision_count)self::fail('revision','预约已被更新，请刷新后重试。');
            $old=$plan->planned_on?->toDateString();$new=$data['planned_on'];$changes=[];
            $this->changePlan($plan,$new,$data['planned_time']??null,$changes);
            if($data['shift_following'] && $old!==null){
                $delta=self::distance($old,$new);
                foreach($plans as $row) if($row->sequence>$plan->sequence && $row->isOpen() && $row->planned_on)
                    $this->changePlan($row,self::day($row->planned_on->toDateString(),$delta),$row->planned_time?substr($row->planned_time,0,5):null,$changes);
            }elseif($data['shift_following'] && $old===null && $p->schedule_mode==='fixed' && $p->interval_days>0){
                $this->adjustAfterActual($p,$plans,$plan,$new,null,$changes);
            }
            if(!$changes)self::fail('planned_on','没有日期或时间变更。');
            $this->ensureOrder($plans);$this->saveChanges($plans);
            $this->event($p,'rescheduled',$data['reason'],['changes'=>$changes,'shift_following'=>$data['shift_following'],'reason_no_shift'=>$old===null&&$p->schedule_mode==='custom'?'原预约无日期，未推算自定义后续日期':null],$plan);
        });
    }
    private function adjustAfterActual(CustomerProject $p,Collection $plans,ServicePlan $plan,string $new,?string $base,array &$changes): void
    {
        foreach($plans as $row){
            if($row->sequence<=$plan->sequence||!$row->isOpen())continue;
            if($p->schedule_mode==='fixed' && $p->interval_days>0)
                $date=self::day($new,($row->sequence-$plan->sequence)*$p->interval_days);
            elseif($base!==null && $row->planned_on)
                $date=self::day($row->planned_on->toDateString(),self::distance($base,$new));
            else continue;
            $this->changePlan($row,$date,$row->planned_time?substr($row->planned_time,0,5):null,$changes);
        }
    }
    public function complete(Customer $customer,CustomerProject $project,ServicePlan $target,array $data): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($target,$data){
            $this->assertActive($c,$p);$plan=$this->plan($plans,$target);$this->assertOpen($plan);
            if($plans->first(fn($r)=>$r->isOpen())?->id!==$plan->id)self::fail('actual_on','请先处理本项目较早的未完成疗程。');
            if((int)$data['revision']!==$plan->revision_count)self::fail('revision','预约已被修改，请刷新后确认。');
            $base=$plan->planned_on?->toDateString();
            $plan->fill(['status'=>'completed','actual_on'=>$data['actual_on'],'actual_time'=>$data['actual_time']??null,'completion_note'=>$data['completion_note']??null,'completed_at'=>now()]);
            $changes=[];
            if($data['shift_following'])$this->adjustAfterActual($p,$plans,$plan,$data['actual_on'],$base,$changes);
            $this->ensureOrder($plans);$this->saveChanges($plans);$this->synchronize($p,$plans);
            $this->event($p,'completed_session',null,['actual'=>$this->actualDates($plan),'changes'=>$changes,'shift_following'=>$data['shift_following']],$plan);
            app(ServiceExecution::class)->completion($c,$p,$plan,$data,false);
            app(FollowupEngine::class)->syncCustomerLocked($c);
        });
    }
    public function correct(Customer $customer,CustomerProject $project,ServicePlan $target,array $data): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($target,$data){
            $plan=$this->plan($plans,$target);
            if($plan->status!=='completed')self::fail('status','仅可更正已完成疗程的实际记录。');
            if(isset($data['revision'])&&(int)$data['revision']!==$plan->revision_count)self::fail('revision','预约已被修改，请刷新后确认。');
            $before=$this->actualDates($plan);
            $plan->fill(['actual_on'=>$data['actual_on'],'actual_time'=>$data['actual_time']??null,'completion_note'=>$data['completion_note']??null]);
            $changes=[];
            if($data['shift_following']){
                $this->assertActive($c,$p);
                if($plans->contains(fn($r)=>$r->sequence>$plan->sequence&&$r->status==='completed'))
                    self::fail('shift_following','存在后续已完成疗程，不得从该次记录重新计算后续排期。');
                $this->adjustAfterActual($p,$plans,$plan,$data['actual_on'],$before['date'],$changes);
            }
            $this->ensureOrder($c->isActive()&&$p->isOpen()?$plans:$plans->where('status','completed'));$this->saveChanges($plans);
            $this->event($p,'corrected_session',$data['reason'],['before'=>$before,'after'=>$this->actualDates($plan),'changes'=>$changes],$plan);
            app(ServiceExecution::class)->completion($c,$p,$plan,$data,true);
            app(FollowupEngine::class)->syncCustomerLocked($c);
        });
    }
    public function append(Customer $customer,CustomerProject $project,array $data): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($data){
            $this->assertActive($c,$p);
            if($plans->count()>=self::LIMIT)self::fail('planned_on','单项目最多 100 次疗程（含已取消历史）。');
            $date=$data['planned_on']??null;$time=$date?($data['planned_time']??null):null;
            $row=new ServicePlan(['sequence'=>(int)$plans->max('sequence')+1,'original_planned_on'=>$date,'original_planned_time'=>$time,'planned_on'=>$date,'planned_time'=>$time,'status'=>$date?'scheduled':'pending']);
            $plans->push($row);$this->ensureOrder($plans);
            $p->plans()->save($row);$p->planned_count=$plans->count();$p->save();
            $this->event($p,'appended',$data['reason'],['sequence'=>$row->sequence,'date'=>$date,'time'=>$time],$row);
        });
    }
    private function cancelPlan(ServicePlan $row,string $reason): array
    {
        $before=$this->planDates($row);
        $row->fill(['status'=>'canceled','canceled_at'=>now(),'cancel_reason'=>$reason])->save();
        return ['sequence'=>$row->sequence,'plan_id'=>$row->id,'before'=>$before,'after'=>$this->planDates($row)];
    }
    public function cancelSession(Customer $customer,CustomerProject $project,ServicePlan $target,string $reason): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($target,$reason){
            $this->assertActive($c,$p);$row=$this->plan($plans,$target);$this->assertOpen($row);
            $change=$this->cancelPlan($row,$reason);$this->synchronize($p,$plans);
            $this->event($p,'canceled_session',$reason,['changes'=>[$change]],$row);
            if($p->status==='canceled')app(FollowupEngine::class)->stopProject($p,'项目已取消');
            app(FollowupEngine::class)->syncCustomerLocked($c);
        });
    }
    public function changeStatus(Customer $customer,CustomerProject $project,array $data): void
    {
        $this->locked($customer,$project,function($c,$p,$plans)use($data){
            $from=$p->status;$action=$data['action'];$reason=$data['reason'];$changes=[];
            if($action==='pause'){
                $this->assertActive($c,$p);$p->status='paused';$type='paused';
            }elseif($action==='cancel'){
                if(!in_array($from,['pending','in_progress','paused','stopped'],true))self::fail('action','已结束项目不可重复取消。');
                foreach($plans as $row)if($row->isOpen())$changes[]=$this->cancelPlan($row,$reason);
                $p->status='canceled';$type='canceled';
            }elseif($action==='resume'){
                if(!$c->isActive()||!in_array($from,['paused','stopped'],true))self::fail('action','只有正常服务客户的暂停或停止项目可以人工恢复。');
                $open=$plans->filter(fn($r)=>$r->isOpen());
                $submitted=$data['resume_slots']??[];
                if($open->isEmpty()||$open->count()!==count($submitted))self::fail('resume_slots','请刷新并核对全部未完成疗程。');
                foreach($open as $row){
                    if(!array_key_exists($row->id,$submitted))self::fail('resume_slots','请核对全部未完成疗程。');
                    $slot=$submitted[$row->id];
                    if((int)($slot['revision']??-1)!==$row->revision_count)self::fail('resume_slots','疗程已变更，请刷新。');
                    $date=$slot['date']??null;
                    if($date!==null && $date<today()->toDateString())self::fail('resume_slots','恢复时不得保留过期预约，请更新日期或留空待预约。');
                    $this->changePlan($row,$date,$slot['time']??null,$changes);
                }
                $this->ensureOrder($plans);$this->saveChanges($plans);
                $p->status=$plans->contains(fn($r)=>$r->status==='completed')?'in_progress':'pending';$type='resumed';
            }else self::fail('action','无效状态操作。');
            $p->status_reason=$reason;$p->status_changed_at=now();$p->save();
            $this->event($p,$type,$reason,['from'=>$from,'to'=>$p->status,'changes'=>$changes]);
            if(in_array($action,['pause','cancel'],true))app(FollowupEngine::class)->stopProject($p,'项目暂停或取消：'.$reason);
            app(FollowupEngine::class)->syncCustomerLocked($c);
        });
    }
    /** Called only while CustomerService holds the customer row lock. Never auto-reopen. */
    public function freezeForCustomer(Customer $customer,string $to,string $reason): void
    {
        if($to==='active') return;
        $statuses=$to==='paused'?CustomerProject::OPEN:array_merge(CustomerProject::OPEN,['paused']);
        $projects=CustomerProject::where('customer_id',$customer->id)->whereIn('status',$statuses)->orderBy('id')->lockForUpdate()->get();
        foreach($projects as $p){
            $from=$p->status;$p->status=$to==='paused'?'paused':'stopped';$p->status_reason=$reason;$p->status_changed_at=now();$p->save();
            $this->event($p,$to==='paused'?'customer_paused':'customer_stopped',$reason,['from'=>$from,'to'=>$p->status]);
        }
    }
}
