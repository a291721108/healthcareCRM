@extends('rui-health.layouts.app')
@section('title','工作台')
@section('content')
<div class="pagehead">
    <div><h1>工作台</h1><p>客户信息与基础资料总览</p></div>
    <div class="hstack"><a class="btn" href="{{ route('health.reports.index') }}">统计报表</a><a class="btn" href="{{ route('health.records.index') }}">健康档案</a><a class="btn" href="{{ route('health.appointments.index') }}">预约待办</a><a class="btn primary" href="{{ route('health.customers.create') }}">＋ 新增客户</a></div>
</div>
<div class="grid4">
    @foreach([
        ['客户总数',$stats['customers'],'人','全部客户'],
        ['正常服务',$stats['active'],'✓','可正常安排后续服务'],
        ['已成交客户',$stats['converted'],'✓','包含历史成交客户'],
        ['已停用服务',$stats['stopped'],'Ⅱ','暂停、终止、已故'],
    ] as $item)
        <div class="metric"><div class="metric-head">{{ $item[0] }}<span class="symbol">{{ $item[2] }}</span></div><div class="value">{{ $item[1] }}</div><small>{{ $item[3] }}</small></div>
    @endforeach
</div>
<section class="panel" style="margin-top:18px">
    <div class="phead"><h2>疗程预约待办</h2><a class="link" href="{{ route('health.appointments.index') }}">全部预约</a></div>
    <div class="body grid4">
        @foreach([['今日预约',$stats['today_appointments'],'today'],['未来预约',$stats['future_appointments'],'upcoming'],['逾期未完成',$stats['overdue_appointments'],'overdue'],['日期待确定',$stats['pending_appointments'],'pending']] as $item)
        <a href="{{ route('health.appointments.index',['scope'=>$item[2]]) }}" class="metric plan-metric"><div class="metric-head">{{ $item[0] }}</div><div class="value">{{ $item[1] }}</div></a>
        @endforeach
    </div>
</section>
<section class="panel">
    <div class="phead"><h2>沟通随访待办</h2><a class="link" href="{{ route('health.followups.index') }}">全部随访</a></div>
    <div class="body grid4">
        @foreach([['今日随访',$stats['today_followups'],'today'],['未来随访',$stats['future_followups'],'future'],['逾期未沟通',$stats['overdue_followups'],'overdue']] as $item)
        <a href="{{ route('health.followups.index',['scope'=>$item[2]]) }}" class="metric plan-metric"><div class="metric-head">{{ $item[0] }}</div><div class="value">{{ $item[1] }}</div></a>
        @endforeach
    </div>
</section>
<section class="panel"><div class="phead"><h2>短信提醒</h2><a class="link" href="{{ route('health.sms.index') }}">查看提醒</a></div><div class="body grid4">
@foreach([['今日待发送',$stats['sms_today']],['待人工核对',$stats['sms_review']],['待联麓回执',$stats['sms_submitted']]] as $item)<a class="metric plan-metric" href="{{ route('health.sms.index') }}"><div class="metric-head">{{ $item[0] }}</div><div class="value">{{ $item[1] }}</div></a>@endforeach
</div></section>
<div class="layout2">
    <section class="panel">
        <div class="phead"><div><h2>最近建档客户</h2><p>当前数据库实际记录</p></div><a class="link" href="{{ route('health.customers.index') }}">全部客户</a></div>
        <div class="tablewrap"><table class="table">
            <thead><tr><th>客户姓名</th><th>所属中心</th><th>客户来源</th><th>服务状态</th><th>操作</th></tr></thead>
            <tbody>
                @forelse($recent as $c)
                    <tr><td><a class="name" href="{{ route('health.customers.show',$c) }}">{{ $c->name }}</a><span class="code">{{ $c->code }}</span></td><td>{{ $c->center?->name??'未分配' }}</td><td>{{ \App\Health\Models\Customer::SOURCES[$c->source]??'待补充' }}</td><td>@include('rui-health.partials.service-badge',['status'=>$c->service_status])</td><td><a class="link" href="{{ route('health.customers.show',$c) }}">详情</a></td></tr>
                @empty
                    <tr><td colspan="5" class="empty">暂无客户记录，点击「新增客户」开始建档。</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    <div>
        <section class="panel">
            <div class="phead"><h2>基础资料</h2><a class="link" href="{{ route('health.base.home') }}">管理</a></div>
            <div class="body">
                @foreach([['分中心',$stats['centers'],'centers'],['工作人员',$stats['staff'],'staff'],['检测项目',$stats['tests'],'tests']] as $row)
                    <div class="schedrow"><div class="info"><strong>{{ $row[0] }}</strong></div><b>{{ $row[1] }}</b><a class="link" href="{{ route('health.base.index',$row[2]) }}">查看</a></div>
                @endforeach
                <div class="schedrow"><div class="info"><strong>待分配中心</strong></div><b>{{ $stats['unassigned'] }}</b><a class="link" href="{{ route('health.customers.index',['center_id'=>'unassigned']) }}">处理</a></div>
            </div>
        </section>
        <section class="panel">
            <div class="phead"><h2>当前批次</h2></div>
            <div class="body"><span class="badge green">第六批</span><p>客户年度出库统计及 Excel 导入导出已接入。</p><p class="muted">短信正式启用前仍需完成第五批联调。</p></div>
        </section>
    </div>
</div>
@endsection
