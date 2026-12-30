<?php
namespace App\Health\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerProject extends Model
{
    public const STATUSES=['pending'=>'待开始','in_progress'=>'进行中','paused'=>'已暂停','stopped'=>'客户级停止 / 待核实','completed'=>'已完成','closed'=>'已结束（含取消）','canceled'=>'已取消'];
    public const OPEN=['pending','in_progress'];
    public const MODES=['fixed'=>'固定间隔','custom'=>'逐次指定'];
    protected $fillable=['customer_id','catalog_id','health_record_id','staff_id','project_name','business_category','confirmed_on','purchased_on','start_on','confirmed_by','scheme','quantity','unit','planned_count','schedule_mode','interval_days','status','status_reason','status_changed_at','note','appointment_target','appointment_send_time'];
    protected function casts(): array
    {
        return ['confirmed_on'=>'date','purchased_on'=>'date','start_on'=>'date','quantity'=>'decimal:8',
            'planned_count'=>'integer','interval_days'=>'integer','status_changed_at'=>'datetime'];
    }
    public function customer(){return $this->belongsTo(Customer::class);}
    public function staff(){return $this->belongsTo(Staff::class);}
    public function healthRecord(){return $this->belongsTo(HealthRecord::class,'health_record_id');}
    public function catalog(){return $this->belongsTo(Catalog::class);}
    public function plans(){return $this->hasMany(ServicePlan::class);}
    public function events(){return $this->hasMany(HealthProjectEvent::class);}
    public function attachments(){return $this->hasMany(HealthProjectAttachment::class);}
    public function isOpen(): bool {return in_array($this->status,self::OPEN,true);}
    public function maySchedule(): bool {return $this->isOpen() && $this->customer?->isActive();}
    public function scopeOperational($query)
    {
        return $query->whereIn('status',self::OPEN)->whereHas('customer',fn($q)=>$q->where('service_status','active'));
    }
}
