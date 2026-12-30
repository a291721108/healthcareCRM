<?php
namespace App\Health\Services\Sms;
use App\Health\Models\{Customer,ServicePlan,Followup,Staff,SmsNotice,SmsSetting};
use Illuminate\Support\Facades\DB;

final class SmsPlanner
{
    public const TARGETS=['staff'=>'工作人员','customer'=>'客户','both'=>'双方','none'=>'不发送'];
    private function key(array $parts): string{return hash('sha256',json_encode($parts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
    private function roles(string $target): array{return match($target){'both'=>['customer','staff'],'staff','customer'=>[$target],default=>[]};}
    public function groupKey(Customer $c,string $kind,string $role,?string $phone,?int $staff,string $on,string $time): string
    {
        return $this->key([$c->id,SmsClock::mode(),$kind,$role,$phone??('missing:'.($staff??0)),$on,$time]);
    }
    public function itemKey(SmsNotice|array $n,array $item): string
    {
        $role=$n instanceof SmsNotice?$n->recipient:$n['recipient'];
        $phone=$n instanceof SmsNotice?$n->phone:$n['phone'];
        return $this->key([$item['kind'],$item['source_id'],$item['business_on'],$role,$phone]);
    }
    /** Read the current eligible business source, not old SMS snapshots. Call under customer lock. */
    public function groups(Customer $c,SmsSetting $s,array $oldFollowupIds=[]): array
    {
        if(!$c->isActive())return [];
        $today=SmsClock::today();$limit=SmsClock::date($today,30);$groups=[];$staffCache=[];
        $push=function(array $item,string $target,?int $staffId,string $date,string $time)use($c,&$groups,&$staffCache){
            $time=substr($time,0,5);
            foreach($this->roles($target) as $role){
                $person=null;$reason=null;
                if($role==='customer'){
                    $phone=SmsClock::phone($c->phone);
                    if(!$c->sms_opt_in||!$c->sms_consent_at)$reason='未记录客户短信授权';
                    elseif(!$phone)$reason='客户手机号缺失或无效';
                }else{
                    if($staffId&&!array_key_exists($staffId,$staffCache))$staffCache[$staffId]=Staff::find($staffId);
                    $person=$staffCache[$staffId]??null;$phone=SmsClock::phone($person?->phone);
                    if(!$person||!$person->enabled)$reason='负责人未分配或已停用';
                    elseif(!$phone)$reason='工作人员手机号缺失或无效';
                }
                $key=$this->groupKey($c,$item['kind'],$role,$phone,$role==='staff'?$staffId:null,$date,$time);
                if(!isset($groups[$key]))$groups[$key]=['customer_id'=>$c->id,'business_key'=>$key,'mode'=>SmsClock::mode(),'kind'=>$item['kind'],'recipient'=>$role,'phone'=>$phone,
                    'notice_on'=>$date,'send_time'=>$time,'items'=>[],'blocked_reason'=>$reason,'late_source'=>false];
                $copy=$item;$copy['staff_id']=$role==='staff'?$staffId:null;
                $groups[$key]['items'][]=$copy;
                if($reason)$groups[$key]['blocked_reason']=$reason;
                if($item['updated_epoch']>SmsClock::due($date,$time)->timestamp)$groups[$key]['late_source']=true;
            }
        };
        $plans=ServicePlan::operational()->whereHas('project',fn($p)=>$p->where('customer_id',$c->id))
            ->whereBetween('planned_on',[$today,SmsClock::date($limit,1)])->with('project')->orderBy('id')->get();
        foreach($plans as $p){
            $project=$p->project;$day=$p->planned_on->toDateString();
            $push(['kind'=>'appointment','source_id'=>$p->id,'project_id'=>$project->id,'title'=>$project->project_name.' 第'.$p->sequence.'次','business_on'=>$day,
                'business_time'=>$p->planned_time?substr($p->planned_time,0,5):null,'rule_id'=>null,'revision'=>$p->revision_count,
                'updated_epoch'=>max($p->updated_at?->timestamp??0,$project->updated_at?->timestamp??0,$c->updated_at?->timestamp??0)],
                $project->appointment_target??'staff',$project->staff_id??$c->staff_id,SmsClock::date($day,-1),$project->appointment_send_time??$s->appointment_time);
        }
        if(!$c->followup_hold){
            $tasks=Followup::operational()->where('customer_id',$c->id)->whereDate('due_on','<=',$limit)
                ->where(fn($q)=>$q->whereDate('due_on','>=',$today)->orWhereIn('id',$oldFollowupIds))->orderBy('id')->get();
            foreach($tasks as $t){
                $day=$t->due_on->toDateString();
                $push(['kind'=>'followup','source_id'=>$t->id,'project_id'=>$t->customer_project_id,'title'=>$t->title,'business_on'=>$day,
                    'business_time'=>null,'rule_id'=>$t->rule_id,'revision'=>$t->rule_revision,'updated_epoch'=>max($t->updated_at?->timestamp??0,$c->updated_at?->timestamp??0)],
                    $t->target,$t->staff_id,$day,$t->send_time??$s->followup_time);
            }
        }
        foreach($groups as &$g){
            usort($g['items'],fn($a,$b)=>$a['source_id']<=>$b['source_id']);
            // Timestamps only determine late creation; do not make snapshots change on unrelated edits.
            foreach($g['items'] as &$item)unset($item['updated_epoch']);
            unset($item);
        }unset($g);
        return $groups;
    }
    public function event(SmsNotice $n,string $type,?string $reason=null,array $changes=[]): void
    {
        $n->events()->create(['type'=>$type,'reason'=>$reason===null?null:mb_substr($reason,0,500),'changes'=>$changes]);
    }
    public function cancel(SmsNotice $n,string $reason,bool $manual=false): void
    {
        if(!in_array($n->status,SmsNotice::MUTABLE,true))return;
        $reason=mb_substr($reason,0,500);
        $n->update(['status'=>'canceled','reason'=>$reason,'manual_cancel'=>$manual||$n->manual_cancel,'next_attempt_at'=>null]);
        $this->event($n,'canceled',$reason);
    }
    public function abandonReservation(SmsNotice $n,string $reason): void
    {
        $n->update(['status'=>'canceled','reason'=>$reason,'reserved_at'=>null,'next_attempt_at'=>null]);
        $n->attempts()->where('attempt_no',$n->attempt_count)->where('status','sending')->update(['status'=>'canceled','reason'=>$reason]);
        $this->event($n,'canceled',$reason);
    }
    public function unknownReservation(SmsNotice $n,string $reason): void
    {
        $reason=mb_substr($reason,0,500);
        $n->update(['status'=>'unknown','reason'=>$reason,'reserved_at'=>null,'next_attempt_at'=>null]);
        $n->attempts()->where('attempt_no',$n->attempt_count)->where('status','sending')->update(['status'=>'unknown','reason'=>$reason]);
        $this->event($n,'unknown',$reason);
    }
    public function stopCustomer(Customer $c,string $reason): void
    {
        foreach(SmsNotice::where('customer_id',$c->id)->whereIn('status',[...SmsNotice::MUTABLE,'sending'])->lockForUpdate()->get() as $n){
            if($n->status==='sending')$this->unknownReservation($n,$reason.'；可能已提交，禁止重试');
            else $this->cancel($n,$reason);
        }
    }
    /** Called inside an existing transaction holding the customer row lock. */
    public function syncCustomerLocked(Customer $c): array
    {
        $counts=['created'=>0,'updated'=>0,'canceled'=>0];
        if(!$c->isActive()){$this->stopCustomer($c,'客户服务已停止，拦截所有未提交通知');return $counts;}
        $s=SmsSetting::current();$mode=SmsClock::mode();
        $rows=SmsNotice::where('customer_id',$c->id)->where('mode',$mode)->orderBy('id')->lockForUpdate()->get();
        $oldIds=[];$protected=[];
        foreach($rows as $n){
            if($n->status==='sending'&&$n->reserved_at&&$n->reserved_at->lt(now()->subMinutes(10)))$this->unknownReservation($n,'发送进程异常中断，结果未核实');
            if(in_array($n->status,SmsNotice::MUTABLE,true)&&$n->kind==='followup')foreach($n->items as $item)$oldIds[]=$item['source_id'];
            if(in_array($n->status,SmsNotice::PROTECTED,true))foreach($n->items as $item)$protected[$this->itemKey($n,$item)]=true;
        }
        $groups=$this->groups($c,$s,array_values(array_unique($oldIds)));
        $byKey=$rows->keyBy('business_key');
        foreach($groups as $key=>$g){
            $row=$byKey->get($key);
            $items=array_values(array_filter($g['items'],fn($i)=>!isset($protected[$this->itemKey($g,$i)])));
            if($row&&in_array($row->status,SmsNotice::PROTECTED,true)){
                // A group already submitted/ambiguous is immutable. New same-slot items require manual contact.
                if(($row->extra_items??[])!=$items){$row->update(['extra_items'=>$items]);$this->event($row,'extra_items','本时段已有发送或结果未明，新增事项不自动重复发送',['items'=>$items]);}
                continue;
            }
            if(!$items){if($row&&in_array($row->status,SmsNotice::MUTABLE,true)){$this->cancel($row,'相关事项已有提交记录，不重复发送');$counts['canceled']++;}continue;}
            if($row&&$row->manual_cancel)continue;
            // After suspension, never resurrect past notices, even if a source is still present.
            if($row&&$row->status==='canceled'&&$g['notice_on']<SmsClock::today())continue;
            $changed=$row&&$row->items!=$items;
            $past=SmsClock::now()->gt(SmsClock::due($g['notice_on'],$g['send_time']));
            $missed=$g['notice_on']<SmsClock::today()||($past&&(!$row||$changed||$g['late_source']));
            $manual=(bool)($row?->manual_only)||$missed||($row&&$row->attempt_count>0&&($changed||$row->status!=='failed'));
            $blocked=$g['blocked_reason']??app(LianluGateway::class)->ready(new SmsNotice(['mode'=>$mode,'kind'=>$g['kind'],'recipient'=>$g['recipient'],'phone'=>$g['phone']]),$s);
            $state=$blocked?'blocked':($manual?'review':'pending');
            $reason=$blocked??($manual?'提醒时间已过或内容发生变化，请人工核对':null);
            // A definite failed submit remains failed until retry or explicit business change.
            if($row&&$row->status==='failed'&&!$changed&&!$blocked&&!$manual){$state='failed';$reason=$row->reason;}
            $data=array_intersect_key($g,array_flip(['customer_id','business_key','mode','kind','recipient','phone','notice_on','send_time']));
            $data+=['items'=>$items,'status'=>$state,'reason'=>$reason,'manual_only'=>$manual];
            if(!$row){
                $row=SmsNotice::create($data);$this->event($row,'generated');$counts['created']++;
            }else{
                // Compare meaningful values; time/date casts differ from database text.
                if($row->status!==$state||$changed||$row->reason!==$reason||$row->manual_only!==$manual){
                    $before=['status'=>$row->status,'items'=>$row->items];$row->update($data);
                    $this->event($row,'recalculated',$reason,['before'=>$before,'after'=>['status'=>$state,'items'=>$items]]);$counts['updated']++;
                }
            }
        }
        foreach($rows as $n)if(!isset($groups[$n->business_key])){
            if(in_array($n->status,SmsNotice::MUTABLE,true)){$this->cancel($n,'预约、随访、对象或发送时段已变化，不再适用');$counts['canceled']++;}
            elseif(in_array($n->status,SmsNotice::PROTECTED,true)&&!empty($n->extra_items)){$n->update(['extra_items'=>[]]);$this->event($n,'extra_items','新增事项已不再适用，保留前次历史');}
        }
        return $counts;
    }
    public function syncAll(): array
    {
        $counts=['created'=>0,'updated'=>0,'canceled'=>0];
        Customer::select('id')->chunkById(100,function($rows)use(&$counts){
            foreach($rows as $row){
                $n=DB::transaction(fn()=>$this->syncCustomerLocked(Customer::lockForUpdate()->findOrFail($row->id)));
                foreach($n as $k=>$v)$counts[$k]+=$v;
            }
        });
        return $counts;
    }
    /** Live group without already submitted items, except those reserved by the current task. */
    public function currentGroup(Customer $c,SmsSetting $s,SmsNotice $n): ?array
    {
        $old=$n->kind==='followup'?array_column($n->items,'source_id'):[];
        $g=$this->groups($c,$s,$old)[$n->business_key]??null;
        if(!$g)return null;
        $protected=[];
        foreach(SmsNotice::where('customer_id',$c->id)->where('mode',$n->mode)->where('id','!=',$n->id)->whereIn('status',SmsNotice::PROTECTED)->get() as $other)
            foreach($other->items as $item)$protected[$this->itemKey($other,$item)]=true;
        $g['items']=array_values(array_filter($g['items'],fn($i)=>!isset($protected[$this->itemKey($g,$i)])));
        return $g;
    }
}
