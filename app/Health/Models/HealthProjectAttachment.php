<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class HealthProjectAttachment extends Model
{
    protected $fillable=['original_name','path','mime','size'];
    public function project(){return $this->belongsTo(CustomerProject::class,'customer_project_id');}
}
