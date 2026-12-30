@extends('rui-health.layouts.app')
@section('title','疗程管理')
@section('content')
@if($customer)<div class="breadcrumb"><a href="{{ route('health.customers.show',$customer) }}">← 返回客户详情</a></div>@endif
<div class="pagehead">
    <div><h1>{{ $customer?$customer->name.' · 治疗方案与疗程':'治疗方案与疗程' }}</h1><p>同一客户的各个项目独立排期，已完成记录与预约日期分别保存。</p></div>
    <div class="hstack"><a class="btn" href="{{ route('health.appointments.index') }}">预约待办</a>
    @if($customer && $customer->isActive())<a class="btn primary" href="{{ route('health.projects.create',$customer) }}">＋ 新增项目方案</a>
    @elseif(!$customer)<a class="btn primary" href="{{ route('health.customers.index') }}">选择客户新增</a>@endif</div>
</div>
@if($customer && !$customer->isActive())<div class="stopalert">客户当前不处于正常服务状态，仅可查看及补正历史，不能新建、执行或恢复排期。</div>@endif
<section class="panel">
    @if(!$customer)
    <form class="filters" method="get" action="{{ route('health.projects.index') }}">
        <input name="q" class="grow" placeholder="客户姓名 / 档案编号 / 项目名称" value="{{ $filter['q']??'' }}">
        <select name="center_id"><option value="">全部中心</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)($filter['center_id']??'')===(string)$center->id)>{{ $center->name }}</option>@endforeach</select>
        <select name="status"><option value="">全部项目状态</option>@foreach(\App\Health\Models\CustomerProject::STATUSES as $key=>$name)<option value="{{ $key }}" @selected(($filter['status']??'')===$key)>{{ $name }}</option>@endforeach</select>
        <button class="btn primary">查询</button><a class="btn" href="{{ route('health.projects.index') }}">重置</a>
    </form>
    @endif
    <div class="tablewrap"><table class="table">
    <thead><tr>@if(!$customer)<th>客户 / 中心</th>@endif<th>项目 / 方案日期</th><th>排期方式</th><th>完成 / 计划次数</th><th>当前状态</th><th>下次未完成预约</th><th>负责人</th><th>操作</th></tr></thead>
    <tbody>
    @forelse($projects as $p)
    <tr>
        @if(!$customer)<td><a class="name" href="{{ route('health.customers.show',$p->customer) }}">{{ $p->customer->name }}</a><div class="muted">{{ $p->customer->center?->name??'未分配' }}</div></td>@endif
        <td><strong>{{ $p->project_name }}</strong><div class="muted">{{ $p->business_category??'—' }} · {{ $p->confirmed_on->toDateString() }}</div></td>
        <td>{{ \App\Health\Models\CustomerProject::MODES[$p->schedule_mode] }}@if($p->interval_days)<div class="muted">{{ $p->interval_days }} 天</div>@endif</td>
        <td><strong>{{ $p->completed_count }} / {{ $p->planned_count }}</strong><div class="muted">未完成 {{ $p->remaining_count }} · 已取消 {{ $p->canceled_count }}</div></td>
        <td><span class="badge {{ $p->status==='completed'?'green':($p->maySchedule()?'green':'orange') }}">{{ \App\Health\Models\CustomerProject::STATUSES[$p->status] }}</span></td>
        <td>{{ $p->maySchedule()?($p->next_planned_on??'待确认'):'—' }}</td>
        <td>{{ $p->staff?->name??'未分配' }}</td>
        <td><a class="link" href="{{ route('health.projects.show',[$p->customer,$p]) }}">项目详情</a></td>
    </tr>
    @empty
    <tr><td colspan="{{ $customer?7:8 }}" class="empty">暂无项目方案。先选择客户，再录入已由专业人员确认的方案。</td></tr>
    @endforelse
    </tbody></table></div>
    {{ $projects->links('rui-health.partials.pagination') }}
</section>
@endsection
