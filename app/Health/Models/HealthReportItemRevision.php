<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class HealthReportItemRevision extends Model
{
    protected $fillable=['previous_data','reason'];
    protected function casts(): array {return ['previous_data'=>'array'];}
}
