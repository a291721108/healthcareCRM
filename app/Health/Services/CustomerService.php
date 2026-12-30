<?php

namespace App\Health\Services;

use App\Health\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function create(array $input): Customer
    {
        return DB::transaction(function() use ($input) {
            $input['code']='RZ'.strtoupper((string)Str::ulid());
            $input['service_status']='active';
            $input['sms_opt_in']=(bool)($input['sms_opt_in']??false);
            $input['sms_consent_at']=$input['sms_opt_in']?now():null;
            $customer=Customer::create($input);
            Audit::add($customer->id,'customer_created',[
                'center_id'=>$customer->center_id,
                'staff_id'=>$customer->staff_id,
                'source'=>$customer->source,
                'deal_status'=>$customer->deal_status,
            ]);
            return $customer;
        });
    }

    public function update(Customer $customer,array $input): Customer
    {
        return DB::transaction(function() use ($customer,$input) {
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
            $c->save();
            // 第一批没有疗程或短信队列。后续停发与发送任务必须复用这里的客户行锁，
            // 并以 service_status=active 作为生成、排队、重试及重发的前置校验。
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
