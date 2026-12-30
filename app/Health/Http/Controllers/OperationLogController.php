<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\OperationLog;
use Illuminate\Http\Request;

final class OperationLogController
{
    public const LABELS=['customer_created'=>'新增客户','customer_updated'=>'编辑客户','service_status_changed'=>'服务状态变更','customer_imported'=>'批量新增客户','customers_imported'=>'批量导入','customers_exported'=>'客户档案导出','statistics_exported'=>'统计报表导出','directory_created'=>'新增基础资料','directory_updated'=>'编辑基础资料','health_record_created'=>'新增健康报告','health_record_corrected'=>'更正健康报告','health_item_created'=>'新增检测指标','health_item_corrected'=>'更正检测指标','project_created'=>'建立项目','project_updated'=>'编辑项目','project_rescheduled'=>'预约改期','project_completed_session'=>'确认实际完成','execution_outbound'=>'出库登记','execution_completed'=>'实际服务确认','execution_corrected'=>'更正实际服务','followup_generated'=>'生成随访','followup_recalculated'=>'随访重算','followup_canceled'=>'取消随访','followup_completed'=>'完成随访','followup_resumed'=>'恢复随访','followup_rule_created'=>'新增随访规则','followup_rule_updated'=>'修改随访规则','sms_settings_updated'=>'短信配置更新'];
    public function index(Request $request)
    {
        $f=$request->validate(['q'=>['nullable','string','max:100'],'action'=>['nullable','string','max:80'],
            'from'=>['nullable','date_format:Y-m-d'],'to'=>array_merge(['nullable','date_format:Y-m-d'],$request->filled('from')?['after_or_equal:from']:[])]);
        $q=OperationLog::with('customer');
        if(filled($f['q']??null)){$term='%'.$f['q'].'%';$q->whereHas('customer',fn($q)=>$q->where('name','like',$term)->orWhere('code','like',$term));}
        if(filled($f['action']??null))$q->where('action',$f['action']);
        if(filled($f['from']??null))$q->where('created_at','>=',$f['from'].' 00:00:00');
        if(filled($f['to']??null))$q->where('created_at','<=',$f['to'].' 23:59:59');
        $rows=$q->latest('id')->paginate(25)->withQueryString();
        $actions=OperationLog::select('action')->distinct()->orderBy('action')->pluck('action');
        $labels=self::LABELS;
        return view('rui-health.statistics.logs',compact('rows','f','actions','labels'));
    }
}
