<?php
namespace App\Health\Models;

use Illuminate\Database\Eloquent\Model;

class HealthRecord extends Model
{
    protected $fillable=['customer_id','catalog_id','title','report_date','test_date','source','institution','result_label','result_tag','history','physical_condition','abnormal_summary','note'];
    public const SOURCES=['self'=>'客户自带','company'=>'公司安排检测'];
    public const LABELS=['pending'=>'待人工确认','normal'=>'正常（人工确认）','abnormal'=>'异常（人工确认）','other'=>'其他（人工确认）'];
    protected function casts(): array {return ['report_date'=>'date','test_date'=>'date'];}
    public function customer(){return $this->belongsTo(Customer::class);}
    public function catalog(){return $this->belongsTo(Catalog::class);}
    public function items(){return $this->hasMany(HealthReportItem::class);}
    public function attachments(){return $this->hasMany(HealthAttachment::class);}
    public function revisions(){return $this->hasMany(HealthRecordRevision::class);}
    public function effectiveDate(): string {return ($this->test_date ?? $this->report_date)->toDateString();}
    public function dateKind(): string {return $this->test_date ? '检测日期' : '报告日期';}
}
