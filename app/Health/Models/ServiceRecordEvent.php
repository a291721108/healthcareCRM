<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceRecordEvent extends Model
{
    protected $fillable=['type','reason','changes'];
    protected function casts(): array{return ['changes'=>'array'];}
}
