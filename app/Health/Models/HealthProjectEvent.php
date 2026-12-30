<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class HealthProjectEvent extends Model
{
    protected $fillable=['service_plan_id','type','reason','changes'];
    protected function casts(): array {return ['changes'=>'array'];}
    public const LABELS=['created'=>'建立项目及排期','updated'=>'修改方案资料','rescheduled'=>'调整预约','completed_session'=>'确认实际完成','corrected_session'=>'更正实际记录','appended'=>'追加疗程','canceled_session'=>'取消单次疗程','paused'=>'暂停项目','resumed'=>'核对排期后恢复','canceled'=>'取消项目','customer_paused'=>'客户暂停服务','customer_stopped'=>'客户停止服务','attachments_added'=>'新增方案附件'];
}
