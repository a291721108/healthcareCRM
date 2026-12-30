@extends('rui-health.layouts.app')
@section('title','操作记录')
@section('content')
<div class="pagehead"><div><h1>操作记录</h1><p>单管理员模式下的业务操作、导入和导出历史。</p></div><a class="btn" href="{{ route('health.base.home') }}">返回基础设置</a></div>
<section class="panel">
    <form class="filters stats-filters" method="GET">
        <label class="wide">客户<input name="q" value="{{ $f['q']??'' }}" placeholder="姓名 / 编号"></label>
        <label>开始日<input type="date" name="from" value="{{ $f['from']??'' }}"></label>
        <label>结束日<input type="date" name="to" value="{{ $f['to']??'' }}"></label>
        <label>操作类型<select name="action"><option value="">全部操作</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(($f['action']??'')===$action)>{{ $labels[$action]??$action }}</option>@endforeach</select></label>
        <button class="btn primary">查询</button><a class="btn" href="{{ route('health.logs.index') }}">重置</a>
    </form>
    <div class="tablewrap"><table class="table"><thead><tr><th>记录号</th><th>时间</th><th>客户</th><th>操作</th><th>详情</th></tr></thead><tbody>
    @forelse($rows as $r)
    <tr><td>{{ $r->id }}</td><td>{{ $r->created_at?->format('Y-m-d H:i:s') }}</td><td>@if($r->customer)<a class="name" href="{{ route('health.customers.show',$r->customer_id) }}">{{ $r->customer->name }}</a><span class="code">{{ $r->customer->code }}</span>@else 系统 / 基础资料 @endif</td><td>{{ $labels[$r->action]??$r->action }}</td><td>@if($r->details)<details><summary class="link">查看操作信息</summary><pre class="log-details">{{ json_encode($r->details,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) }}</pre></details>@else — @endif</td></tr>
    @empty<tr><td colspan="5" class="empty">没有符合条件的操作记录。</td></tr>@endforelse
    </tbody></table></div>{{ $rows->links('rui-health.partials.pagination') }}
</section>
<div class="alert">当前为单管理员使用，日志记录动作和时间，不区分人员登录身份；短信请求及回执明细仍在短信提醒模块查看。</div>
@endsection
