<?php
namespace App\Health\Services\Sms;
use App\Health\Models\{Customer,Staff,FollowupRule,SmsNotice,SmsSetting,SmsAttempt};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SmsDispatcher
{
    public function __construct(private SmsPlanner $planner,private LianluGateway $gateway){}
    private function retryCodes(): array{return array_filter(array_map('trim',explode(',',(string)config('rui_health_sms.retry_codes'))));}
    private function reject(SmsNotice $n,SmsSetting $s,bool $manual): ?string
    {
        if(!in_array($n->status,['pending','review','failed',...($manual?['delivery_failed']:[])],true))return '当前状态不能发送';
        if($n->manual_cancel||$n->mode!==SmsClock::mode())return '任务已取消或运行模式不符';
        $day=$n->notice_on->toDateString();
        if($day>SmsClock::today())return '尚未到提醒日期';
        if(!$manual){
            if(!$s->automaticEnabled())return '自动发送已关闭';
            if($day!==SmsClock::today()||$n->manual_only||$n->status==='review'||SmsClock::now()->lt(SmsClock::due($day,$n->send_time)))return '不在自动发送条件内';
            if($n->attempt_count>0&&$n->status!=='failed')return '有历史尝试，请人工确认';
            if($n->status==='failed'&&(!$n->next_attempt_at||now()->lt($n->next_attempt_at)||!in_array($n->provider_code,$this->retryCodes(),true)))return '不符合自动重试条件';
        }
        if($n->attempt_count>=$s->max_attempts)return '已达到尝试上限';
        return $this->gateway->ready($n,$s);
    }
    /** Reserve durably before network I/O. A crash leaves an ambiguous row, never an automatic duplicate. */
    public function dispatch(int $id,bool $manual=false,?string $reason=null): string
    {
        $customerId=SmsNotice::whereKey($id)->value('customer_id');if(!$customerId)return '任务不存在';
        $reservation=DB::transaction(function()use($id,$customerId,$manual,$reason){
            $c=Customer::lockForUpdate()->findOrFail($customerId);
            $this->planner->syncCustomerLocked($c);
            $n=SmsNotice::where('customer_id',$c->id)->lockForUpdate()->findOrFail($id);$s=SmsSetting::current();
            if(!$c->isActive())return '客户服务已停止';
            if($error=$this->reject($n,$s,$manual))return $error;
            $group=$this->planner->currentGroup($c,$s,$n);
            if(!$group||$group['blocked_reason']||$group['items']!=$n->items)return '业务事项已经改变，请先同步并人工核对';
            $tag=(string)Str::uuid();$attempt=$n->attempt_count+1;
            $n->attempts()->create(['attempt_no'=>$attempt,'tag'=>$tag,'status'=>'sending','template_id'=>$n->mode==='mock'?'MOCK':$s->template($n->kind,$n->recipient),
                'params'=>$this->gateway->params($n),'phone_masked'=>$n->maskedPhone(),'reason'=>$manual?$reason:null]);
            $n->update(['status'=>'sending','attempt_count'=>$attempt,'reserved_at'=>now(),'reason'=>null,'next_attempt_at'=>null,'provider_task_id'=>null,'provider_code'=>null]);
            $this->planner->event($n,'reserved',$manual?'人工确认：'.$reason:'自动发送预约');
            return ['tag'=>$tag,'attempt'=>$attempt,'settings_revision'=>$s->revision];
        });
        if(is_string($reservation))return $reservation;
        // Holding customer and source/config locks until synchronous HTTP result closes the stop/send race.
        // Do not configure automatic transaction retries around an external side effect.
        try{
            return DB::transaction(function()use($id,$customerId,$reservation,$manual){
                $c=Customer::lockForUpdate()->findOrFail($customerId);
                $n=SmsNotice::where('customer_id',$c->id)->lockForUpdate()->findOrFail($id);
                if($n->status!=='sending'||$n->attempt_count!==$reservation['attempt'])return '发送预约已撤销或状态变化';
                $s=SmsSetting::lockForUpdate()->findOrFail(1);
                $rules=array_values(array_filter(array_unique(array_column($n->items,'rule_id'))));
                if($rules)FollowupRule::whereIn('id',$rules)->orderBy('id')->lockForUpdate()->get();
                $staff=array_values(array_filter(array_unique(array_column($n->items,'staff_id'))));
                if($staff)Staff::whereIn('id',$staff)->orderBy('id')->lockForUpdate()->get();
                $g=$this->planner->currentGroup($c,$s,$n);
                if(!$c->isActive()||!$g||$g['blocked_reason']||$g['items']!=$n->items||$s->revision!==$reservation['settings_revision']
                    ||(!$manual&&(!$s->automaticEnabled()||$n->notice_on->toDateString()!==SmsClock::today()))||$this->gateway->ready($n,$s)){
                    $this->planner->abandonReservation($n,'提交前复核失败，客户/预约/对象/授权/配置已变化；未调用接口');
                    return '发送前状态已变化，已拦截';
                }
                $result=$this->gateway->submit($n,$s,$reservation['tag']);
                $status=$result['status'];$code=$result['code'];$task=$result['task_id'];
                $note=match($status){'submitted'=>'联麓已受理，待回执','simulated'=>'仅本地模拟，未请求联麓','failed'=>'联麓明确拒绝请求','unknown'=>'网络或平台结果不明，请先核对，禁止直接重发',default=>'未知状态'};
                $next=$status==='failed'&&$n->attempt_count<$s->max_attempts&&in_array($code,$this->retryCodes(),true)?now()->addMinutes($s->retry_minutes):null;
                $values=['status'=>$status,'provider_code'=>$code,'provider_task_id'=>$task,'reason'=>$note,'reserved_at'=>null,'next_attempt_at'=>$next];
                if($status==='submitted')$values['submitted_at']=now();
                $n->update($values);
                $n->attempts()->where('attempt_no',$reservation['attempt'])->update(['status'=>$status,'provider_code'=>$code,'provider_task_id'=>$task,'reason'=>$note]);
                $this->planner->event($n,$status,$note);
                return SmsNotice::STATUSES[$status];
            },1);
        }catch(\Throwable $e){
            // Commit/DB failure after external I/O cannot be safely retried. Attempt to persist ambiguity.
            try{DB::transaction(function()use($customerId,$id,$reservation){
                Customer::lockForUpdate()->findOrFail($customerId);
                $n=SmsNotice::lockForUpdate()->findOrFail($id);
                if($n->status==='sending'&&$n->attempt_count===$reservation['attempt'])$this->planner->unknownReservation($n,'提交阶段意外中断，需平台核实');
            });}catch(\Throwable $ignored){}
            return '提交阶段异常，禁止盲目重试；请检查任务状态';
        }
    }
    public function automatic(): array
    {
        $s=SmsSetting::current();if(!$s->automaticEnabled())return [];
        $today=SmsClock::today();$time=SmsClock::now()->format('H:i:s');
        $ids=SmsNotice::where('mode',SmsClock::mode())->whereDate('notice_on',$today)->where('send_time','<=',$time)
            ->where('attempt_count','<',$s->max_attempts)->where('manual_only',false)->where(fn($q)=>$q->where('status','pending')->orWhere(fn($f)=>$f->where('status','failed')->whereNotNull('next_attempt_at')->where('next_attempt_at','<=',now())))
            ->orderBy('send_time')->orderBy('id')->limit(100)->pluck('id');
        $counts=[];foreach($ids as $id){$r=$this->dispatch((int)$id);$counts[$r]=($counts[$r]??0)+1;}
        return $counts;
    }
    public function pull(int $id): string
    {
        $customerId=SmsNotice::whereKey($id)->value('customer_id');if(!$customerId)return '任务不存在';
        return DB::transaction(function()use($id,$customerId){
            Customer::lockForUpdate()->findOrFail($customerId);
            $n=SmsNotice::lockForUpdate()->findOrFail($id);
            if(!in_array($n->status,['submitted','unknown'],true)||!$n->provider_task_id||$n->mode!=='lianlu')return '无可查询的联麓任务ID';
            // This is a read-only provider query; it never sends or reactivates the customer.
            $result=$this->gateway->report($n);
            $data=['last_report_at'=>now()];
            if(in_array($result['status'],['delivered','delivery_failed'],true)){
                $data+=['status'=>$result['status'],'provider_code'=>$result['code'],'reason'=>$result['status']==='delivered'?'联麓回执确认送达':'联麓回执确认失败（不自动补发）'];
                if($result['status']==='delivered')$data['delivered_at']=now();
                $n->attempts()->where('attempt_no',$n->attempt_count)->update(['status'=>$result['status'],'provider_code'=>$result['code'],'reason'=>$data['reason']]);
                $this->planner->event($n,$result['status'],$data['reason']);
            }
            $n->update($data);
            return $result['status']==='unchanged'?'暂无确定回执（'.$result['code'].'）':SmsNotice::STATUSES[$result['status']];
        },1);
    }
    public function poll(): array
    {
        if(!config('rui_health_sms.allow_live'))return [];
        $ids=SmsNotice::where('mode','lianlu')->whereIn('status',['submitted','unknown'])->whereNotNull('provider_task_id')
            ->where(fn($q)=>$q->whereNull('last_report_at')->orWhere('last_report_at','<',now()->subMinutes(5)))
            ->orderBy('last_report_at')->orderBy('id')->limit(50)->pluck('id');
        $counts=[];foreach($ids as $id){$r=$this->pull((int)$id);$counts[$r]=($counts[$r]??0)+1;}return $counts;
    }
}
