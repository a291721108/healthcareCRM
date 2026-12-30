<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class Catalog extends Model
{
    protected $fillable=['kind','name','category','sub_category','sample','period_label','unit','enabled','followup_key'];
    protected function casts(): array {return ['enabled'=>'boolean'];}
    public const CATEGORIES=['检测','细胞治疗','外泌体治疗','肠道菌群调理','待确认分类'];
}
