<?php
namespace App\Console\Commands;
use App\Health\Models\CustomerImport;
use Illuminate\Console\Command;

final class HealthImportPurge extends Command
{
    protected $signature='health:imports:purge';
    protected $description='清理已过期的加密导入预览及孤立的私有导出临时文件';
    public function handle(): int
    {
        $n=CustomerImport::where('expires_at','<',now())->whereNotNull('payload')->update(['payload'=>null]);
        // Retain only non-sensitive batch metadata and audit history.
        $dir=storage_path('app/private/rui-health/exports');$files=0;
        foreach(glob($dir.'/health-*')?:[] as $p){
            if(!is_link($p)&&is_file($p)&&filemtime($p)<time()-86400&&@unlink($p))$files++;
        }
        $this->info("已清理 {$n} 个过期预览，{$files} 个超24小时临时文件。");
        return self::SUCCESS;
    }
}
