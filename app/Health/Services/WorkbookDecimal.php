<?php
namespace App\Health\Services;
/** Explicit numeric export value; high-precision values remain exact text in XLSX. */
final class WorkbookDecimal
{
    public function __construct(public readonly string $value){}
    public function excelNumeric(): bool
    {
        if(!preg_match('/^-?\d+(?:\.\d+)?$/D',$this->value))return false;
        $digits=ltrim(str_replace(['-','.'],'',$this->value),'0');
        return strlen(rtrim($digits,'0'))<=15;
    }
    public function __toString(): string{return $this->value;}
}
