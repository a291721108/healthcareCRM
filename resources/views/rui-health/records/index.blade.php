@extends('rui-health.layouts.app')
@section('title','健康档案')
@section('content')
@if($customer)
<div class="breadcrumb"><a href="{{ route('health.customers.show',$customer) }}">← 返回客户详情</a></div>
@endif
<div class="pagehead">
    <div><h1>{{ $customer ? $customer->name.' · 健康档案' : '健康档案' }}</h1><p>{{ $customer ? '历次报告独立保存，查看原报告及检测明细。' : '汇总已有报告；新增报告请先进入客户档案。' }}</p></div>
    <div class="hstack">
        @if($customer)
        <a class="btn" href="{{ route('health.records.compare',$customer) }}">历次指标对比</a>
        <a class="btn primary" href="{{ route('health.records.create',$customer) }}">＋ 新增报告</a>
        @else
        <a class="btn primary" href="{{ route('health.customers.index') }}">选择客户建档</a>
        @endif
    </div>
</div>
<section class="panel">
    @if(!$customer)
    <form class="filters" method="get" action="{{ route('health.records.index') }}">
        <input class="grow" name="q" value="{{ $filter['q']??'' }}" placeholder="客户姓名 / 电话 / 报告 / 机构">
        <select name="source"><option value="">全部来源</option>@foreach(\App\Health\Models\HealthRecord::SOURCES as $key=>$label)<option value="{{ $key }}" @selected(($filter['source']??'')===$key)>{{ $label }}</option>@endforeach</select>
        <input type="date" name="from" aria-label="开始报告日期" value="{{ $filter['from']??'' }}">
        <input type="date" name="to" aria-label="结束报告日期" value="{{ $filter['to']??'' }}">
        <button class="btn primary">查询</button><a class="btn" href="{{ route('health.records.index') }}">重置</a>
    </form>
    @endif
    <div class="tablewrap"><table class="table">
        <thead><tr>@if(!$customer)<th>客户</th>@endif<th>报告日期 / 标题</th><th>检测项目</th><th>来源 / 机构</th><th>结果分类</th><th>指标 / 附件</th><th>操作</th></tr></thead>
        <tbody>
        @forelse($records as $record)
            <tr>
                @if(!$customer)<td><a class="name" href="{{ route('health.customers.show',$record->customer) }}">{{ $record->customer->name }}</a><div class="muted">{{ $record->customer->center?->name??'未分配' }}</div></td>@endif
                <td><strong>{{ $record->title }}</strong><div class="muted">{{ $record->report_date->toDateString() }}</div></td>
                <td>{{ $record->catalog?->name??'未关联' }}</td>
                <td>{{ \App\Health\Models\HealthRecord::SOURCES[$record->source]??'—' }}<div class="muted">{{ $record->institution??'未填写机构' }}</div></td>
                <td>{{ \App\Health\Models\HealthRecord::LABELS[$record->result_label]??'待确认' }}</td>
                <td>{{ $record->items_count }} 项 / {{ $record->attachments_count }} 份</td>
                <td><a class="link" href="{{ route('health.records.show',[$record->customer,$record]) }}">详情</a> @if(!$customer)<a class="link" href="{{ route('health.records.customer',$record->customer) }}">历次报告</a>@endif</td>
            </tr>
        @empty
            <tr><td class="empty" colspan="{{ $customer?6:7 }}">暂无报告记录。</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $records->links('rui-health.partials.pagination') }}
</section>
@endsection
