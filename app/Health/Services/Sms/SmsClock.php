<?php
namespace App\Health\Services\Sms;
use Carbon\CarbonImmutable;
final class SmsClock
{
    public static function now(): CarbonImmutable{return CarbonImmutable::now(config('rui_health_sms.timezone','Asia/Shanghai'));}
    public static function today(): string{return self::now()->toDateString();}
    public static function date(string $day,int $delta=0): string{return CarbonImmutable::parse($day,config('rui_health_sms.timezone','Asia/Shanghai'))->addDays($delta)->toDateString();}
    public static function due(string $day,string $time): CarbonImmutable{return CarbonImmutable::parse($day.' '.substr($time,0,5),config('rui_health_sms.timezone','Asia/Shanghai'));}
    public static function mode(): string{return config('rui_health_sms.mode')==='lianlu'?'lianlu':'mock';}
    public static function phone(?string $raw): ?string
    {
        $p=preg_replace('/[\s()\-]/u','',trim((string)$raw));
        if(str_starts_with($p,'+86'))$p=substr($p,3);
        elseif(strlen($p)===13&&str_starts_with($p,'86'))$p=substr($p,2);
        return preg_match('/^1[3-9][0-9]{9}$/D',$p)?$p:null;
    }
}
