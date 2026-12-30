@extends('rui-health.layouts.app')
@section('title','预约待办')
@section('content')
<div class="pagehead"><div><h1>预约待办</h1><p>仅展示客户及项目均正常执行的未完成疗程。</p></div><a class="btn" href="{{ route('health.projects.index') }}">全部项目</a><a class="btn" href="{{ route('health.sms.index',['kind'=>'appointment']) }}">预约短信</a></div>
<div class="grid4">
    @foreach(['today'=>'今日预约','upcoming'=>'今日及未来','overdue'=>'逾期未完成','pending'=>'日期待确定'] as $key=>$label)
        <a class="metric plan-metric {{ $scope===$key?'selected':'' }}" href="{{ route('health.appointments.index',['scope'=>$key]) }}"><div class="metric-head">{{ $label }}</div><div class="value">{{ $counts[$key] }}</div></a>
    @endforeach
</div>
<section class="panel">
    <form class="filters" action="{{ route('health.appointments.index') }}" method="get">
        <input class="grow" name="q" value="{{ $filter['q']??'' }}" placeholder="项目 / 客户姓名">
        <select name="scope">@foreach(['today'=>'今日预约','upcoming'=>'今日及未来','overdue'=>'逾期未完成','pending'=>'日期待确定','all'=>'全部未完成'] as $key=>$label)<option value="{{ $key }}" @selected($scope===$key)>{{ $label }}</option>@endforeach</select>
        <select name="center_id"><option value="">全部中心</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)($filter['center_id']??'')===(string)$center->id)>{{ $center->name }}</option>@endforeach</select>
        <button class="btn primary">查询</button><a class="btn" href="{{ route('health.appointments.index') }}">重置</a>
    </form>
    <div class="tablewrap"><table class="table"><thead><tr><th>客户 / 中心</th><th>项目 / 次数</th><th>预约日期及时间</th><th>提前一天提醒日期</th><th>负责人</th><th>状态</th><th>操作</th></tr></thead><tbody>
        @forelse($plans as $row)
        <tr><td><a class="name" href="{{ route('health.customers.show',$row->project->customer) }}">{{ $row->project->customer->name }}</a><div class="muted">{{ $row->project->customer->center?->name??'未分配' }}</div></td>
        <td><strong>{{ $row->project->project_name }}</strong><div class="muted">第 {{ $row->sequence }} 次</div></td>
        <td>{{ $row->planned_on?->toDateString()??'待确认' }}<div class="muted">{{ $row->planned_time?substr($row->planned_time,0,5):'' }}</div></td>
        <td>{{ $row->previewNoticeDate()??'—' }}</td><td>{{ $row->project->staff?->name??'未分配' }}</td><td><span class="badge {{ $row->effectiveLabel()==='逾期未完成'?'orange':'green' }}">{{ $row->effectiveLabel() }}</span></td>
        <td><a class="link" href="{{ route('health.projects.show',[$row->project->customer,$row->project]) }}">项目详情</a> <a class="link" href="{{ route('health.executions.show',[$row->project->customer,$row->project,$row]) }}">出库 / 回输</a> <a class="link" href="{{ route('health.projects.plans.action',[$row->project->customer,$row->project,$row,'reschedule']) }}">改期</a></td></tr>
        @empty <tr><td colspan="7" class="empty">暂无符合条件的正常预约。</td></tr> @endforelse
    </tbody></table></div>
    {{ $plans->links('rui-health.partials.pagination') }}
</section>
<p class="muted">提前一天为预览日期，本批不生成短信任务，不实际发送。</p>
@endsection
