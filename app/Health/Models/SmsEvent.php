<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class SmsEvent extends Model
{
    protected $table='health_sms_events';
    protected $guarded=['id'];
    protected function casts(): array{return ['changes'=>'array'];}
}
