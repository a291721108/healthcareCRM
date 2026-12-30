<?php
namespace App\Health\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePlan extends Model
{
    public const OPEN=['pending','scheduled'];
    public const STATUSES=['pending'=>'待预约','scheduled'=>'已预约','completed'=>'已完成','canceled'=>'已取消'];
    protected $fillable=['sequence','original_planned_on','original_planned_time','planned_on','planned_time','status','revision_count','actual_on','actual_time','completion_note','completed_at','canceled_at','cancel_reason'];
    protected function casts(): array
    {
        return ['original_planned_on'=>'date','planned_on'=>'date','actual_on'=>'date','completed_at'=>'datetime',
            'canceled_at'=>'datetime','sequence'=>'integer','revision_count'=>'integer'];
    }
    public function project(){return $this->belongsTo(CustomerProject::class,'customer_project_id');}
    public function isOpen(): bool {return in_array($this->status,self::OPEN,true);}
    public function scopeOperational($query)
    {
        return $query->whereIn('status',self::OPEN)->whereHas('project',fn($q)=>$q->operational());
    }
    public function previewNoticeDate(): ?string
    {
        return $this->isOpen() && $this->planned_on && $this->project?->maySchedule()
            ? $this->planned_on->copy()->subDay()->toDateString():null;
    }
    public function effectiveLabel(): string
    {
        if(!$this->isOpen()) return self::STATUSES[$this->status]??$this->status;
        if(!$this->project?->maySchedule()) return '已停止 / 暂停';
        if($this->planned_on && $this->planned_on->toDateString()<today()->toDateString()) return '逾期未完成';
        if($this->revision_count>0 && $this->planned_on) return '已改期';
        return self::STATUSES[$this->status]??$this->status;
    }
}
