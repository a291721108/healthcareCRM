<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class FollowupRecord extends Model
{
    public const METHODS=['phone'=>'电话','wechat'=>'微信','visit'=>'面谈','other'=>'其他'];
    protected $guarded=['id'];
    protected function casts(): array{return ['communicated_on'=>'date','next_on'=>'date','completed'=>'boolean'];}
    public function staff(){return $this->belongsTo(Staff::class);}
}
