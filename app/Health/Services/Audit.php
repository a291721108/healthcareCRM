<?php
namespace App\Health\Services;
use App\Health\Models\OperationLog;
final class Audit {
 public static function add(?int $customerId,string $action,array $details=[]): void {
   OperationLog::create(['customer_id'=>$customerId,'action'=>$action,'details'=>$details]);
 }
}
