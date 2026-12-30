<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class Center extends Model
{
    protected $fillable=['name','contact','phone','note','enabled'];
    protected function casts(): array {return ['enabled'=>'boolean'];}
    public function staff(){return $this->hasMany(Staff::class);}
    public function customers(){return $this->hasMany(Customer::class);}
}
