<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
final class CustomerImport extends Model
{
    protected $table='health_customer_imports';
    protected $guarded=['id'];
    protected $hidden=['payload','session_hash'];
    protected function casts(): array{return ['payload'=>'encrypted:array','summary'=>'array','expires_at'=>'datetime','completed_at'=>'datetime'];}
}
