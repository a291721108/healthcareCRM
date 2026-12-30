<?php
namespace App\Health\Models;
use Illuminate\Database\Eloquent\Model;
class SmsSetting extends Model
{
    protected $table='health_sms_settings';
    protected $guarded=['id'];
    protected function casts(): array{return ['auto_enabled'=>'boolean','max_attempts'=>'integer','retry_minutes'=>'integer','revision'=>'integer'];}
    public static function current(): self{return static::findOrFail(1);}
    public function automaticEnabled(): bool{return $this->auto_enabled&&$this->auto_mode===\App\Health\Services\Sms\SmsClock::mode();}
    public function template(string $kind,string $recipient): ?string{return $this->{$kind.'_'.$recipient.'_template'};}
}
