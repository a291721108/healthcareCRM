<?php
namespace App\Health\Models;
use App\Health\Services\HealthDecimal;
use Illuminate\Database\Eloquent\Model;

class HealthReportItem extends Model
{
    protected $fillable=['indicator_id','raw_name','raw_result','numeric_value','unit','unit_key','reference_low','reference_high','reference_text','note'];
    protected function casts(): array {return ['numeric_value'=>'decimal:8','reference_low'=>'decimal:8','reference_high'=>'decimal:8'];}
    public function record(){return $this->belongsTo(HealthRecord::class,'health_record_id');}
    public function indicator(){return $this->belongsTo(HealthIndicator::class);}
    public function revisions(){return $this->hasMany(HealthReportItemRevision::class,'item_id');}
    public function flag(): string
    {
        $v=HealthDecimal::parse($this->numeric_value);
        $low=HealthDecimal::parse($this->reference_low);
        $high=HealthDecimal::parse($this->reference_high);
        if($v===null || ($low===null && $high===null) || ($low!==null && $high!==null && $low>$high)) return 'unknown';
        if($low!==null && $v<$low) return 'low';
        if($high!==null && $v>$high) return 'high';
        return 'within';
    }
    public function flagLabel(): string {
        return ['unknown'=>'待核对','low'=>'偏低 ↓','high'=>'偏高 ↑','within'=>'未越录入界限'][$this->flag()];
    }
    public function bounds(): string
    {
        if($this->reference_low===null && $this->reference_high===null) return '未录入数值界限';
        return ($this->reference_low===null?'—':HealthDecimal::clean($this->reference_low)).' ~ '.($this->reference_high===null?'—':HealthDecimal::clean($this->reference_high));
    }
}
