<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class SmsNotice extends Model
{
    protected $table='health_sms_notices';
    protected $guarded=['id'];
    public const STATUSES=['pending'=>'待发送','blocked'=>'条件不满足','review'=>'待人工确认','sending'=>'发送中','submitted'=>'平台已受理','delivered'=>'已送达','failed'=>'明确提交失败','delivery_failed'=>'送达失败','unknown'=>'结果待核实','canceled'=>'已取消','simulated'=>'模拟发送'];
    public const KINDS=['appointment'=>'预约通知','followup'=>'沟通随访'];
    public const RECIPIENTS=['customer'=>'客户','staff'=>'工作人员'];
    public const MUTABLE=['pending','blocked','review','failed'];
    public const PROTECTED=['sending','submitted','delivered','delivery_failed','unknown','simulated'];
    protected function casts(): array{return ['notice_on'=>'date','items'=>'array','extra_items'=>'array','manual_cancel'=>'boolean','manual_only'=>'boolean','attempt_count'=>'integer','reserved_at'=>'datetime','next_attempt_at'=>'datetime','submitted_at'=>'datetime','delivered_at'=>'datetime','last_report_at'=>'datetime'];}
    public function customer(){return $this->belongsTo(Customer::class);}
    public function attempts(){return $this->hasMany(SmsAttempt::class,'notice_id');}
    public function events(){return $this->hasMany(SmsEvent::class,'notice_id');}
    public function maskedPhone(): string{return $this->phone?substr($this->phone,0,3).'****'.substr($this->phone,-4):'未填写';}
}
