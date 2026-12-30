<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;

class HealthIndicator extends Model
{
    protected $fillable=['code','name','category','aliases','suggested_unit','enabled'];
    protected function casts(): array {return ['enabled'=>'boolean'];}
    public function items(){return $this->hasMany(HealthReportItem::class,'indicator_id');}
}
