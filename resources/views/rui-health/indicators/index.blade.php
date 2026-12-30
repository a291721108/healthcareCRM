@extends('rui-health.layouts.app')
@section('title','检测指标字典')
@section('content')
<div class="pagehead"><div><h1>检测指标字典</h1><p>统一标准指标和原报告别名；实际单位和参考范围由每次报告人工填写。</p></div><div class="hstack"><a class="btn" href="{{ route('health.base.index','tests') }}">检测及服务项目</a><a class="btn primary" href="{{ route('health.indicators.create') }}">＋ 新增指标</a></div></div>
<section class="panel">
    <form class="filters" method="get" action="{{ route('health.indicators.index') }}"><input class="grow" name="q" value="{{ $filter['q']??'' }}" placeholder="搜索名称、编码、别名"><select name="enabled"><option value="">全部状态</option><option value="1" @selected(($filter['enabled']??'')==='1')>已启用</option><option value="0" @selected(($filter['enabled']??'')==='0')>已停用</option></select><button class="btn primary">查询</button><a class="btn" href="{{ route('health.indicators.index') }}">重置</a></form>
    <div class="tablewrap"><table class="table"><thead><tr><th>标准编码</th><th>名称</th><th>分类</th><th>别名</th><th>建议单位</th><th>关联明细</th><th>状态</th><th>操作</th></tr></thead><tbody>
    @forelse($rows as $indicator)
    <tr><td>{{ $indicator->code }}</td><td class="name">{{ $indicator->name }}</td><td>{{ $indicator->category?:'—' }}</td><td>{{ $indicator->aliases?:'—' }}</td><td>{{ $indicator->suggested_unit?:'—' }}</td><td>{{ $indicator->items_count }}</td><td><span class="badge {{ $indicator->enabled?'green':'orange' }}">{{ $indicator->enabled?'启用':'停用' }}</span></td><td><a class="link" href="{{ route('health.indicators.edit',$indicator) }}">编辑</a></td></tr>
    @empty
    <tr><td class="empty" colspan="8">暂无指标。</td></tr>
    @endforelse
    </tbody></table></div>
    {{ $rows->links('rui-health.partials.pagination') }}
</section>
@endsection
