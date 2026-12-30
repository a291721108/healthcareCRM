<?php
namespace App\Health\Services;

/** Exact fixed-scale calculation for up to 10 integral and 8 fractional digits; 64-bit PHP. */
final class HealthDecimal
{
    private const SCALE=100000000;
    public static function parse(?string $value): ?int
    {
        if($value===null || PHP_INT_SIZE<8) return null;
        $value=trim($value);
        if(!preg_match('/^([+-]?)([0-9]{1,10})(?:\.([0-9]{1,8}))?$/D',$value,$m)) return null;
        $n=(int)$m[2]*self::SCALE+(int)str_pad($m[3]??'',8,'0');
        return ($m[1]??'')==='-'?-$n:$n;
    }
    public static function format(int $value): string
    {
        $absolute=abs($value);
        $whole=intdiv($absolute,self::SCALE);
        $fraction=rtrim(str_pad((string)($absolute%self::SCALE),8,'0',STR_PAD_LEFT),'0');
        return ($value<0?'-':'').$whole.($fraction!==''?'.'.$fraction:'');
    }
    public static function clean(?string $value): ?string
    {
        $parsed=self::parse($value);
        return $parsed===null?null:self::format($parsed);
    }
}
