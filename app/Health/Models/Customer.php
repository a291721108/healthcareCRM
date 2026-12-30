<?php

namespace App\Health\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = ['code','name','sex','age','birthday','phone','source','center_id','staff_id','deal_status','service_status','sms_opt_in','sms_consent_at','status_on','deceased_on','status_reason','note'];

    public const SERVICES = ['active'=>'正常服务','paused'=>'暂停服务','terminated'=>'终止服务','deceased'=>'已故'];
    public const DEALS = ['lead'=>'未成交','converted'=>'已成交'];
    public const SOURCES = ['self_paid'=>'自付','gift'=>'赠送','family'=>'家人','unknown'=>'待补充'];
    public const SEXES = ['male'=>'男','female'=>'女','other'=>'其他','unknown'=>'未填写'];

    protected function casts(): array
    {
        return ['age'=>'integer','sms_opt_in'=>'boolean','followup_hold'=>'boolean','birthday'=>'date','status_on'=>'date','deceased_on'=>'date','sms_consent_at'=>'datetime'];
    }

    public function center() { return $this->belongsTo(Center::class); }
    public function staff() { return $this->belongsTo(Staff::class); }
    public function logs() { return $this->hasMany(OperationLog::class); }

    public function isActive(): bool { return $this->service_status === 'active'; }

    public function mayReceiveCustomerSms(): bool
    {
        return $this->isActive() && $this->sms_opt_in && filled($this->phone);
    }

    public function getDisplayAgeAttribute(): ?int
    {
        return $this->birthday ? (int) $this->birthday->age : $this->age;
    }
}
