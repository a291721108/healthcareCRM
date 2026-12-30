@extends('rui-health.layouts.app')
@section('title','工作台')
@section('content')
<div class="pagehead">
    <div><h1>工作台</h1><p>客户信息与基础资料总览</p></div>
    <div class="hstack"><a class="btn" href="{{ route('health.records.index') }}">健康档案</a><a class="btn primary" href="{{ route('health.customers.create') }}">＋ 新增客户</a></div>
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
            <div class="body"><span class="badge green">第二批</span><p>客户健康报告、指标及历次对比已开放。</p><p class="muted">治疗预约和待随访统计将在后续批次接入；本批次没有短信发送任务。</p></div>
        </section>
    </div>
</div>
@endsection
