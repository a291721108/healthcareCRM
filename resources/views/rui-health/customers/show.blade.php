@extends('rui-health.layouts.app')
@section('title','客户详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.customers.index') }}">← 返回客户列表</a></div>
<div class="pagehead"><div><h1>{{ $customer->name }}</h1><p>档案编号：{{ $customer->code }}　·　{{ $customer->center?->name??'未分配中心' }}</p></div><div class="hstack"><a class="btn" href="{{ route('health.records.customer',$customer) }}">健康档案</a><a class="btn" href="{{ route('health.records.compare',$customer) }}">指标对比</a><a class="btn" href="{{ route('health.projects.customer',$customer) }}">治疗方案</a><a class="btn" href="{{ route('health.followups.customer',$customer) }}">沟通随访</a><a class="btn" href="{{ route('health.sms.index',['customer_id'=>$customer->id]) }}">短信历史</a><a class="btn primary" href="{{ route('health.customers.edit',$customer) }}">编辑客户档案</a></div></div>
@if($similar>0)<div class="alert orange">该电话号码还关联 {{ $similar }} 位客户，请核对是否为家庭共用号码或重复建档。</div>@endif
<div class="servicepanel {{ $customer->isActive()?'':'stopped' }}">
    <div>
        <div class="servicelabel">客户服务状态</div>
        <div class="servicetitle">@include('rui-health.partials.service-badge',['status'=>$customer->service_status]) <span>{{ $customer->isActive()?'正常服务':'已停止服务提醒' }}</span></div>
        <p class="muted">{{ $customer->isActive()?'客户状态正常；短信仍须核对授权、对象及任务状态。':'本状态已冻结项目预约、沟通随访和未提交短信；恢复客户后仍须人工核对并恢复项目和随访。' }}</p>
        @if($customer->status_reason)<p class="stopreason">确认日期：{{ $customer->status_on?->toDateString()??'—' }}　原因：{{ $customer->status_reason }}</p>@endif
    </div>
    <div class="statusactions">
        <a class="btn" href="{{ route('health.customers.status.edit',$customer) }}">变更服务状态</a>
        @if($customer->service_status!=='deceased')
            <a class="btn danger" href="{{ route('health.customers.status.edit',['customer'=>$customer,'next'=>'deceased']) }}">标记已故</a>
        @endif
    </div>
</div>
@if($customer->isActive()&&$customer->followup_hold)<div class="alert orange">该客户随访处于冻结状态（批量导入或服务恢复后）。<a class="link" href="{{ route('health.followups.customer',$customer) }}">核对后恢复随访</a></div>@endif
<section class="panel">
    <div class="phead"><h2>基本资料</h2><div class="hstack">@include('rui-health.partials.deal-badge',['status'=>$customer->deal_status])</div></div>
    <div class="body details-grid">
        @php($fields=[
            '姓名'=>$customer->name,
            '性别'=>\App\Health\Models\Customer::SEXES[$customer->sex]??'未填写',
            '年龄'=>$customer->display_age===null?'—':$customer->display_age.'岁',
            '出生日期'=>$customer->birthday?->toDateString()??'—',
            '联系方式'=>$customer->phone?:'未填写',
            '客户来源'=>\App\Health\Models\Customer::SOURCES[$customer->source]??'待补充',
            '所属中心'=>$customer->center?->name??'未分配',
            '负责人'=>$customer->staff?->name??'未分配',
            '客户短信授权'=>$customer->sms_opt_in?'已记录授权':'未授权',
            '建档时间'=>$customer->created_at?->format('Y-m-d H:i')??'—',
            '去世日期'=>$customer->deceased_on?->toDateString()??'—',
            '客户备注'=>$customer->note?:'—',
        ])
        @foreach($fields as $label=>$value)
            <div class="kv {{ $label==='客户备注'?'full':'' }}"><span class="muted">{{ $label }}</span><div class="v">{{ $value }}</div></div>
        @endforeach
    </div>
</section>
<section class="panel">
    <div class="phead"><h2>健康与服务档案</h2></div>
    <div class="body stage-list">
        <a class="stage-item" href="{{ route('health.records.customer',$customer) }}"><h3>健康档案 / 体检报告</h3><p>管理历次报告、指标及原始附件</p></a>
        <a class="stage-item" href="{{ route('health.records.compare',$customer) }}"><h3>自动指标对比及趋势</h3><p>选择历次报告查看客观变化</p></a>
        <a class="stage-item" href="{{ route('health.projects.customer',$customer) }}"><h3>治疗方案 / 疗程</h3><p>独立项目、自动排期、改期与完成记录</p></a>
        <a class="stage-item" href="{{ route('health.followups.customer',$customer) }}"><h3>回输与沟通随访</h3><p>随访待办、客户反馈、实际沟通记录（回输在疗程详情登记）</p></a>
    </div>
</section>
<section class="panel">
    <div class="phead"><h2>档案操作历史</h2><span class="muted">状态变更保留，不删除历史</span></div>
    <div class="tablewrap"><table class="table">
        <thead><tr><th>操作时间</th><th>操作类型</th><th>记录</th></tr></thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ ['customer_created'=>'建档','customer_imported'=>'批量导入','customer_updated'=>'编辑档案','service_status_changed'=>'服务状态变更','health_record_created'=>'新增健康报告','health_record_corrected'=>'更正健康报告','health_item_created'=>'录入报告指标','health_item_corrected'=>'更正报告指标','health_attachments_added'=>'上传报告附件','project_created'=>'建立项目','project_updated'=>'修改方案','project_rescheduled'=>'调整预约','project_completed_session'=>'确认实际完成','project_corrected_session'=>'更正实际记录','project_appended'=>'追加疗程','project_canceled_session'=>'取消单次疗程','project_paused'=>'暂停项目','project_resumed'=>'恢复项目','project_canceled'=>'取消项目','project_customer_paused'=>'客户暂停项目','project_customer_stopped'=>'客户停止项目','project_attachments_added'=>'上传方案附件','execution_outbound'=>'出库登记','execution_completed'=>'实际服务确认','execution_corrected'=>'实际服务更正','followup_generated'=>'生成随访','followup_recalculated'=>'随访重算','followup_canceled'=>'取消随访','followup_manual_created'=>'人工追加随访','followup_edited'=>'修改随访','followup_completed'=>'沟通完成','followup_logged'=>'沟通记录','followup_resumed'=>'恢复随访'][$log->action]??$log->action }}</td>
                    <td>
                        @if($log->action==='service_status_changed')
                            {{ \App\Health\Models\Customer::SERVICES[$log->details['from']??'']??'—' }} → {{ \App\Health\Models\Customer::SERVICES[$log->details['to']??'']??'—' }}
                            <div class="muted">确认日期：{{ $log->details['status_on']??'—' }}　{{ $log->details['reason']??'' }}</div>
                        @elseif($log->action==='customer_updated')
                            保存基本资料@if(!empty($log->details['changes']['deal_status']))，成交状态：{{ \App\Health\Models\Customer::DEALS[$log->details['changes']['deal_status']['from']]??'—' }} → {{ \App\Health\Models\Customer::DEALS[$log->details['changes']['deal_status']['to']]??'—' }}@endif
                        @elseif(str_starts_with($log->action,'project_')) <a class="link" href="{{ route('health.projects.customer',$customer) }}">查看疗程记录</a> @elseif(str_starts_with($log->action,'followup_')) <a class="link" href="{{ route('health.followups.customer',$customer) }}">查看随访</a> @elseif(str_starts_with($log->action,'execution_')) <a class="link" href="{{ route('health.projects.customer',$customer) }}">查看执行记录</a> @elseif(str_starts_with($log->action,'health_')) <a class="link" href="{{ route('health.records.customer',$customer) }}">查看健康档案</a> @else 客户档案已建立 @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">暂无操作历史。</td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $logs->links('rui-health.partials.pagination') }}
</section>
@endsection
