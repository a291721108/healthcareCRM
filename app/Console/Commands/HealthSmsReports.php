<?php
namespace App\Console\Commands;
use App\Health\Services\Sms\SmsDispatcher;
use Illuminate\Console\Command;
class HealthSmsReports extends Command
{
    protected $signature='health:sms:reports';
    protected $description='拉取联麓已受理短信的送达回执（只查询，不发送短信）';
    public function handle(SmsDispatcher $dispatcher): int
    {
        foreach($dispatcher->poll() as $status=>$count)$this->info($status.'：'.$count);
        return 0;
    }
}
