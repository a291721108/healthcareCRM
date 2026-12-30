<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class Followup extends Model
{
    public const STATUSES=['pending'=>'待处理','completed'=>'已完成','canceled'=>'已取消'];
    protected $guarded=['id'];
    protected function casts(): array{return ['anchor_on'=>'date','due_on'=>'date','manual_override'=>'boolean','completed_at'=>'datetime','canceled_at'=>'datetime','rule_revision'=>'integer','occurrence'=>'integer'];}
    public function customer(){return $this->belongsTo(Customer::class);}
    public function project(){return $this->belongsTo(CustomerProject::class,'customer_project_id');}
    public function plan(){return $this->belongsTo(ServicePlan::class,'service_plan_id');}
    public function report(){return $this->belongsTo(HealthRecord::class,'health_record_id');}
    public function rule(){return $this->belongsTo(FollowupRule::class,'rule_id');}
    public function staff(){return $this->belongsTo(Staff::class);}
    public function records(){return $this->hasMany(FollowupRecord::class);}
    public function events(){return $this->hasMany(FollowupEvent::class);}
    public function scopeOperational($q)
    {
        return $q->where('followups.status','pending')->whereHas('customer',fn($c)=>$c->where('service_status','active')->where('followup_hold',false))
            ->where(fn($p)=>$p->whereNull('customer_project_id')->orWhereHas('project',fn($pr)=>$pr->whereIn('status',['pending','in_progress','completed','closed'])))
            ->where(fn($r)=>$r->whereNull('rule_id')->orWhereHas('rule',fn($rule)=>$rule->where('enabled',true)->where('pending_rebuild',false)->whereColumn('followup_rules.revision','followups.rule_revision')));
    }
    public function label(): string
    {
        if($this->status!=='pending')return self::STATUSES[$this->status];
        if(!self::operational()->whereKey($this->id)->exists())return '已冻结 / 待重算';
        return $this->due_on->toDateString()<today()->toDateString()?'已逾期':'待处理';
    }
}
