@extends('rui-health.layouts.app')
@section('title','客户详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.customers.index') }}">← 返回客户列表</a></div>
<div class="pagehead"><div><h1>{{ $customer->name }}</h1><p>档案编号：{{ $customer->code }}　·　{{ $customer->center?->name??'未分配中心' }}</p></div><div class="hstack"><a class="btn" href="{{ route('health.records.customer',$customer) }}">健康档案</a><a class="btn" href="{{ route('health.records.compare',$customer) }}">指标对比</a><a class="btn primary" href="{{ route('health.customers.edit',$customer) }}">编辑客户档案</a></div></div>
@if($similar>0)<div class="alert orange">该电话号码还关联 {{ $similar }} 位客户，请核对是否为家庭共用号码或重复建档。</div>@endif
<div class="servicepanel {{ $customer->isActive()?'':'stopped' }}">
    <div>
        <div class="servicelabel">客户服务状态</div>
        <div class="servicetitle">@include('rui-health.partials.service-badge',['status'=>$customer->service_status]) <span>{{ $customer->isActive()?'正常服务':'已停止服务提醒' }}</span></div>
        <p class="muted">{{ $customer->isActive()?'客户状态正常；短信功能将在第五批接入。':'本状态将作为后续所有疗程和提醒的全局停用条件。' }}</p>
        @if($customer->status_reason)<p class="stopreason">确认日期：{{ $customer->status_on?->toDateString()??'—' }}　原因：{{ $customer->status_reason }}</p>@endif
    </div>
    <div class="statusactions">
        <a class="btn" href="{{ route('health.customers.status.edit',$customer) }}">变更服务状态</a>
        @if($customer->service_status!=='deceased')
            <a class="btn danger" href="{{ route('health.customers.status.edit',['customer'=>$customer,'next'=>'deceased']) }}">标记已故</a>
        @endif
    </div>
</div>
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
        @foreach([['治疗方案 / 疗程','plans','第三批：多个项目独立排期'],['回输与沟通随访','followups','第四、五批：执行记录和提醒任务']] as $item)
            <a class="stage-item" href="{{ route('health.stage',$item[1]) }}"><h3>{{ $item[0] }}</h3><p>{{ $item[2] }}</p></a>
        @endforeach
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
                    <td>{{ ['customer_created'=>'建档','customer_updated'=>'编辑档案','service_status_changed'=>'服务状态变更','health_record_created'=>'新增健康报告','health_record_corrected'=>'更正健康报告','health_item_created'=>'录入报告指标','health_item_corrected'=>'更正报告指标','health_attachments_added'=>'上传报告附件'][$log->action]??$log->action }}</td>
                    <td>
                        @if($log->action==='service_status_changed')
                            {{ \App\Health\Models\Customer::SERVICES[$log->details['from']??'']??'—' }} → {{ \App\Health\Models\Customer::SERVICES[$log->details['to']??'']??'—' }}
                            <div class="muted">确认日期：{{ $log->details['status_on']??'—' }}　{{ $log->details['reason']??'' }}</div>
                        @elseif($log->action==='customer_updated')
                            保存基本资料@if(!empty($log->details['changes']['deal_status']))，成交状态：{{ \App\Health\Models\Customer::DEALS[$log->details['changes']['deal_status']['from']]??'—' }} → {{ \App\Health\Models\Customer::DEALS[$log->details['changes']['deal_status']['to']]??'—' }}@endif
                        @elseif(str_starts_with($log->action,'health_')) <a class="link" href="{{ route('health.records.customer',$customer) }}">查看健康档案</a> @else 客户档案已建立 @endif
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
