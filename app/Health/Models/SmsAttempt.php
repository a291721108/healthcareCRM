<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class SmsAttempt extends Model
{
    protected $table='health_sms_attempts';
    protected $guarded=['id'];
    protected function casts(): array{return ['params'=>'array','attempt_no'=>'integer'];}
}
