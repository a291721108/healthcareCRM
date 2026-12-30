<?php
namespace App\Console\Commands;
use App\Health\Services\Sms\{SmsPlanner,SmsDispatcher,SmsClock};
use App\Health\Services\FollowupEngine;
use Illuminate\Console\Command;
class HealthSmsRun extends Command
{
    protected $signature='health:sms:run {--sync-only : 仅生成或重算，不提交任何短信}';
    protected $description='同步业务待办及短信通知，按配置提交当天短信';
    public function handle(FollowupEngine $followups,SmsPlanner $planner,SmsDispatcher $dispatcher): int
    {
        $followups->syncAll(false);
        $r=$planner->syncAll();
        $this->info('运行模式：'.SmsClock::mode().'；新增 '.$r['created'].'，更新 '.$r['updated'].'，取消 '.$r['canceled']);
        if($this->option('sync-only'))return 0;
        foreach($dispatcher->automatic() as $status=>$count)$this->info($status.'：'.$count);
        return 0;
    }
}
