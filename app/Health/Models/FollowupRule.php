<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class FollowupRule extends Model
{
    public const TRIGGERS=['customer_created'=>'客户建档','scheme_confirmed'=>'方案确认','project_purchase'=>'项目购买','project_start'=>'项目开始','session_completed'=>'单次实际完成','project_completed'=>'整个项目全部完成','report_date'=>'检测报告日期'];
    public const PATTERNS=['offsets'=>'指定日期偏移','interval'=>'固定重复间隔','weekday'=>'指定星期'];
    public const TARGETS=['staff'=>'工作人员','customer'=>'客户','both'=>'双方'];
    public const UNITS=['day'=>'天','week'=>'周','month'=>'月','year'=>'年'];
    public const DEALS=['any'=>'不限','lead'=>'未成交','converted'=>'已成交'];
    protected $guarded=['id'];
    protected function casts(): array{return ['offsets'=>'array','enabled'=>'boolean','pending_rebuild'=>'boolean','after_interval'=>'boolean','stop_on_project_end'=>'boolean','stop_on'=>'date','revision'=>'integer','interval_value'=>'integer','delay_days'=>'integer','max_occurrences'=>'integer','weekday'=>'integer'];}
    public function catalog(){return $this->belongsTo(Catalog::class);}
    public function tasks(){return $this->hasMany(Followup::class,'rule_id');}
}
