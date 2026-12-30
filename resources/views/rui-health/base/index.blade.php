@extends('rui-health.layouts.app')
@section('title','基础设置')
@section('content')
@php($tabs=\App\Health\Http\Controllers\DirectoryController::TABS)
<div class="pagehead"><div><h1>基础设置</h1><p>总部和分中心统一维护客户归属以及项目基础字典。</p></div><div class="hstack"><a class="btn" href="{{ route('health.logs.index') }}">操作记录</a><a class="btn" href="{{ route('health.imports.index') }}">客户导入</a><a class="btn" href="{{ route('health.indicators.index') }}">检测指标字典</a><a class="btn" href="{{ route('health.rules.index') }}">随访规则</a><a class="btn" href="{{ route('health.sms.settings') }}">短信配置</a><a class="btn primary" href="{{ route('health.base.create',$kind) }}">＋ 新增{{ $tabs[$kind] }}</a></div></div>
<div class="grid4" style="margin-bottom:18px">
    @foreach($tabs as $key=>$label)
        <a href="{{ route('health.base.index',$key) }}" class="metric" style="color:inherit"><div class="metric-head">{{ $label }}<span class="symbol">▤</span></div><div class="value">{{ $counts[$key] }}</div><small>{{ $kind===$key?'当前列表':'查看字典' }}</small></a>
    @endforeach
</div>
<section class="panel">
    <div class="body" style="padding-bottom:5px"><div class="pillbar">@foreach($tabs as $key=>$label)<a class="{{ $kind===$key?'active':'' }}" href="{{ route('health.base.index',$key) }}">{{ $label }}</a>@endforeach</div></div>
    <form method="GET" action="{{ route('health.base.index',$kind) }}" class="filters">
        <input class="grow" name="q" value="{{ $filter['q']??'' }}" placeholder="搜索{{ $tabs[$kind] }}名称" aria-label="名称查询">
        <select name="enabled" aria-label="启用状态"><option value="">全部状态</option><option value="1" @selected(($filter['enabled']??'')==='1')>已启用</option><option value="0" @selected(($filter['enabled']??'')==='0')>已停用</option></select>
        <button class="btn primary" type="submit">查询</button><a class="btn" href="{{ route('health.base.index',$kind) }}">重置</a>
    </form>
    <div class="tablewrap">
        <table class="table base-table">
            <thead>
                <tr><th>名称</th>
                    @if($kind==='centers')<th>联系人</th><th>电话</th><th>工作人员数</th><th>客户数</th>
                    @elseif($kind==='staff')<th>所属组织</th><th>电话</th><th>负责客户数</th>
                    @else<th>业务板块</th><th>样本要求</th><th>检测/服务周期</th><th>单位</th>
                    @endif
                    <th>状态</th><th>操作</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $item)
                <tr>
                    <td class="name">{{ $item->name }}</td>
                    @if($kind==='centers')<td>{{ $item->contact?:'—' }}</td><td>{{ $item->phone?:'—' }}</td><td>{{ $item->staff_count }}</td><td>{{ $item->customers_count }}</td>
                    @elseif($kind==='staff')<td>{{ $item->center?->name??'总部' }}</td><td>{{ $item->phone?:'—' }}</td><td>{{ $item->customers_count }}</td>
                    @else<td>{{ $item->category?:'待确认分类' }} @if($item->sub_category)<div class="muted">{{ $item->sub_category }}</div>@endif</td><td>{{ $item->sample?:'—' }}</td><td>{{ $item->period_label?:'—' }}</td><td>{{ $item->unit?:'—' }}</td>
                    @endif
                    <td><span class="badge {{ $item->enabled?'green':'orange' }}">{{ $item->enabled?'已启用':'已停用' }}</span></td>
                    <td><a class="link" href="{{ route('health.base.edit',['kind'=>$kind,'id'=>$item->id]) }}">编辑</a></td>
                </tr>
                @empty
                    <tr><td colspan="{{ $kind==='staff'?6:7 }}" class="empty">暂无符合条件的资料。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rows->links('rui-health.partials.pagination') }}
</section>
@if($kind==='tests'||$kind==='services')
    <div class="alert">此处维护服务项目字典，不包含价格。检测项目不等于报告中的具体检测指标；指标字典及自动对比已在健康档案中开放。新 PDF 中未确认的服务分类可由管理员人工维护。</div>
@endif
@endsection
