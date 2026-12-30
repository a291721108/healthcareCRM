<?php

namespace App\Health\Services;

use App\Health\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function create(array $input,bool $holdFollowups=false): Customer
    {
        return DB::transaction(function() use ($input,$holdFollowups) {
            DB::table('health_import_guard')->where('id',1)->lockForUpdate()->first();
            $input['code']='RZ'.strtoupper((string)Str::ulid());
            $input['service_status']='active';
            $input['sms_opt_in']=(bool)($input['sms_opt_in']??false);
            $input['sms_consent_at']=$input['sms_opt_in']?now():null;
            $customer=new Customer($input);
            if($holdFollowups){$customer->followup_hold=true;$customer->sms_opt_in=false;$customer->sms_consent_at=null;}
            $customer->save();
            Audit::add($customer->id,'customer_created',[
                'center_id'=>$customer->center_id,
                'staff_id'=>$customer->staff_id,
                'source'=>$customer->source,
                'deal_status'=>$customer->deal_status,
            ]);
            if(!$holdFollowups)app(FollowupEngine::class)->syncCustomerLocked($customer);
            return $customer;
        });
    }

    public function update(Customer $customer,array $input): Customer
    {
        return DB::transaction(function() use ($customer,$input) {
            DB::table('health_import_guard')->where('id',1)->lockForUpdate()->first();
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $old=$c->only(['center_id','staff_id','source','deal_status','sms_opt_in','phone']);
            $input['sms_opt_in']=(bool)($input['sms_opt_in']??false);
            // A new phone requires explicit authorization on this submitted form.
            $input['sms_consent_at']=$input['sms_opt_in']
                ? (($c->sms_opt_in && $c->phone===($input['phone']??null))?$c->sms_consent_at:now())
                : null;
            if (in_array($c->service_status,['terminated','deceased'],true)) {
                $input['sms_opt_in']=false;
                $input['sms_consent_at']=null;
            }
            $c->fill($input)->save();
            $new=$c->only(['center_id','staff_id','source','deal_status','sms_opt_in','phone']);
            // Keep change history without copying the raw phone or health data into the log.
            $changes=[];
            foreach (['center_id','staff_id','source','deal_status','sms_opt_in'] as $field) {
                if ($old[$field]!==$new[$field]) $changes[$field]=['from'=>$old[$field],'to'=>$new[$field]];
            }
            if ($old['phone']!==$new['phone']) $changes['phone_changed']=true;
            Audit::add($c->id,'customer_updated',['changes'=>$changes]);
            app(FollowupEngine::class)->syncCustomerLocked($c);
            return $c;
        });
    }

    public function transition(Customer $customer,array $input): Customer
    {
        return DB::transaction(function() use ($customer,$input) {
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $from=$c->service_status;
            $to=$input['service_status'];
            if ($from===$to) {
                throw ValidationException::withMessages(['service_status'=>'请选择与当前状态不同的新状态。']);
            }
            $oldDeceasedOn=$c->deceased_on?->toDateString();
            $c->service_status=$to;
            $c->status_on=$input['status_on'];
            $c->status_reason=$input['reason'];
            $c->deceased_on=$to==='deceased'?($input['deceased_on']??null):null;
            if (in_array($to,['terminated','deceased'],true)) {
                $c->sms_opt_in=false;
                $c->sms_consent_at=null;
            }
            if($to!=='active')$c->followup_hold=true;
            $c->save();
            // 客户状态与项目暂停/停止同事务。恢复客户状态绝不自动恢复项目。
            app(TreatmentSchedule::class)->freezeForCustomer($c,$to,$input['reason']);
            if($to!=='active')app(FollowupEngine::class)->stopCustomer($c,'客户服务暂停或停止：'.$input['reason']);
            if($to!=='active')app(\App\Health\Services\Sms\SmsPlanner::class)->stopCustomer($c,'客户服务停止：'.$input['reason']);
            // 恢复客户状态不自动重启项目、随访或过期通知。
            Audit::add($c->id,'service_status_changed',[
                'from'=>$from,'to'=>$to,'status_on'=>$input['status_on'],
                'reason'=>$input['reason'],
                'previous_deceased_on'=>$oldDeceasedOn,
                'deceased_on'=>$c->deceased_on?->toDateString(),
                'customer_notice_allowed'=>$c->isActive(),
            ]);
            return $c;
        });
    }
}
