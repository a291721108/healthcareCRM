<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class HealthAttachment extends Model
{
    protected $fillable=['original_name','path','mime','size'];
    public function record(){return $this->belongsTo(HealthRecord::class,'health_record_id');}
}
