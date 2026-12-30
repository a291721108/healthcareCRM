<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class OperationLog extends Model {
 protected $table='operation_logs';
 protected $guarded=['id'];
 protected function casts(): array { return ['details'=>'array']; }
 public function customer(){return $this->belongsTo(Customer::class);}
}
