<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class Staff extends Model
{
    protected $table='staff';
    protected $fillable=['name','center_id','phone','note','enabled'];
    protected function casts(): array { return ['enabled'=>'boolean']; }
    public function center(){return $this->belongsTo(Center::class);}
    public function customers(){return $this->hasMany(Customer::class);}
}
