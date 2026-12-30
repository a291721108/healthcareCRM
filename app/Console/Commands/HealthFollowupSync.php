<?php
namespace App\Console\Commands;
use App\Health\Services\FollowupEngine;
use Illuminate\Console\Command;
class HealthFollowupSync extends Command
{
    protected $signature='health:followups:sync';
    protected $description='同步到期沟通待办（仅业务待办，不发送短信）';
    public function handle(FollowupEngine $engine): int
    {
        $r=$engine->syncAll();
        $this->info('新增 '.$r['create'].'，更新 '.$r['update'].'，取消 '.$r['cancel'].'；未发送任何短信。');
        return 0;
    }
}
