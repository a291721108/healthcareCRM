@extends('rui-health.layouts.app')
@section('title','客户管理')
@section('content')
<div class="pagehead"><div><h1>客户管理</h1><p>一人一档，先建档后分配中心和负责人。</p></div><div class="hstack"><a class="btn" href="{{ route('health.imports.index') }}">批量导入</a><a class="btn" href="{{ route('health.customers.export',array_merge($filter,['format'=>'csv'])) }}">导出 CSV</a><a class="btn" href="{{ route('health.customers.export',array_merge($filter,['format'=>'xlsx'])) }}">导出 Excel</a><a class="btn primary" href="{{ route('health.customers.create') }}">＋ 新增客户</a></div></div>
<div class="grid4" style="margin-bottom:18px">
    @foreach(\App\Health\Models\Customer::SERVICES as $key=>$label)
        <a class="metric {{ $key==='paused'?'warn':($key==='deceased'?'red':'') }}" href="{{ route('health.customers.index',array_merge(request()->except('page'),['service_status'=>$key])) }}" style="color:inherit">
            <div class="metric-head">{{ $label }}<span class="symbol">{{ $key==='active'?'✓':'Ⅱ' }}</span></div><div class="value">{{ $counts[$key]??0 }}</div><small>{{ $key==='active'?'可安排服务（随访冻结需核对后恢复）':'停止后续提醒' }}</small>
        </a>
    @endforeach
</div>
<section class="panel">
    <form class="filters" action="{{ route('health.customers.index') }}" method="GET">
        <input class="grow" name="q" value="{{ $filter['q']??'' }}" placeholder="姓名、手机号、档案编号" aria-label="客户查询">
        <select name="center_id" aria-label="所属中心"><option value="">全部中心</option><option value="unassigned" @selected(($filter['center_id']??'')==='unassigned')>未分配</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)($filter['center_id']??'')===(string)$center->id)>{{ $center->name }}{{ $center->enabled?'':'（停用）' }}</option>@endforeach</select>
        <select name="staff_id" aria-label="负责人"><option value="">全部负责人</option><option value="unassigned" @selected(($filter['staff_id']??'')==='unassigned')>未分配</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected((string)($filter['staff_id']??'')===(string)$person->id)>{{ $person->name }}{{ $person->enabled?'':'（停用）' }}</option>@endforeach</select>
        <select name="source" aria-label="客户来源"><option value="">全部来源</option>@foreach(\App\Health\Models\Customer::SOURCES as $key=>$label)<option value="{{ $key }}" @selected(($filter['source']??'')===$key)>{{ $label }}</option>@endforeach</select>
        <select name="deal_status" aria-label="成交状态"><option value="">全部成交状态</option>@foreach(\App\Health\Models\Customer::DEALS as $key=>$label)<option value="{{ $key }}" @selected(($filter['deal_status']??'')===$key)>{{ $label }}</option>@endforeach</select>
        <select name="service_status" aria-label="服务状态"><option value="">全部服务状态</option>@foreach(\App\Health\Models\Customer::SERVICES as $key=>$label)<option value="{{ $key }}" @selected(($filter['service_status']??'')===$key)>{{ $label }}</option>@endforeach</select>
        <button class="btn primary" type="submit">查询</button>
        <a class="btn" href="{{ route('health.customers.index') }}">重置</a>
    </form>
    <div class="tablewrap"><table class="table">
        <thead><tr><th>客户姓名 / 编号</th><th>性别 / 年龄</th><th>手机号</th><th>中心</th><th>负责人</th><th>客户来源</th><th>成交状态</th><th>服务状态</th><th>操作</th></tr></thead>
        <tbody>
            @forelse($customers as $c)
                <tr>
                    <td><a class="name" href="{{ route('health.customers.show',$c) }}">{{ $c->name }}</a><span class="code">{{ $c->code }}</span></td>
                    <td>{{ \App\Health\Models\Customer::SEXES[$c->sex]??'未填' }} / {{ $c->display_age===null?'—':$c->display_age.'岁' }}</td>
                    <td>{{ $c->phone?:'—' }}</td>
                    <td>{{ $c->center?->name??'未分配' }}</td>
                    <td>{{ $c->staff?->name??'未分配' }}</td>
                    <td>{{ \App\Health\Models\Customer::SOURCES[$c->source]??'待补充' }}</td>
                    <td>@include('rui-health.partials.deal-badge',['status'=>$c->deal_status])</td>
                    <td>@include('rui-health.partials.service-badge',['status'=>$c->service_status])</td>
                    <td><div class="actions"><a class="link" href="{{ route('health.customers.show',$c) }}">详情</a><a class="link" href="{{ route('health.customers.edit',$c) }}">编辑</a></div></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">没有找到客户记录。</td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $customers->links('rui-health.partials.pagination') }}
</section>
@endsection
