<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceRecord extends Model
{
    public const OUTBOUND=['none'=>'未登记','scheduled'=>'待出库','issued'=>'已出库','canceled'=>'出库取消'];
    protected $guarded=['id'];
    protected function casts(): array{return ['outbound_on'=>'date','outbound_quantity'=>'decimal:8','actual_quantity'=>'decimal:8','issued_at'=>'datetime','execution_confirmed_at'=>'datetime'];}
    public function customer(){return $this->belongsTo(Customer::class);}
    public function project(){return $this->belongsTo(CustomerProject::class,'customer_project_id');}
    public function plan(){return $this->belongsTo(ServicePlan::class,'service_plan_id');}
    public function center(){return $this->belongsTo(Center::class);}
    public function events(){return $this->hasMany(ServiceRecordEvent::class);}
}
