@extends('rui-health.layouts.app')
@section('title','随访规则')
@section('content')
<div class="pagehead"><div><h1>随访规则</h1><p>按建档、方案、实际执行或检测报告设置沟通周期。</p></div><div class="hstack"><a class="btn" href="{{ route('health.followups.index') }}">沟通随访</a><a class="btn primary" href="{{ route('health.rules.create') }}">＋ 新建规则</a></div></div>
<div class="alert">默认仅启用部分工作人员沟通模板；候选规则须人工核对。修改规则后，相关旧待办会冻结，预览并确认重算后恢复。规则更新本身不发送短信；短信由提醒管理及定时任务处理。</div>
<section class="panel">
<form class="filters" method="get"><input class="grow" name="q" placeholder="规则名称" value="{{ $filter['q']??'' }}"><select name="enabled"><option value="">全部</option><option value="1" @selected((string)($filter['enabled']??'')==='1')>已启用</option><option value="0" @selected((string)($filter['enabled']??'')==='0')>未启用</option></select><button class="btn primary">查询</button></form>
<div class="tablewrap"><table class="table"><thead><tr><th>规则名称 / 项目</th><th>起算条件</th><th>周期</th><th>对象</th><th>状态</th><th>操作</th></tr></thead><tbody>
@forelse($rules as $rule)
<tr><td><strong>{{ $rule->name }}</strong><div class="muted">{{ $rule->catalog?->name??($rule->category?:'不限项目') }}</div></td><td>{{ \App\Health\Models\FollowupRule::TRIGGERS[$rule->trigger] }}<div class="muted">{{ \App\Health\Models\FollowupRule::DEALS[$rule->deal_condition] }}</div></td><td>
@if($rule->pattern==='offsets'){{ collect($rule->offsets??[])->map(fn($o)=>$o['value'].\App\Health\Models\FollowupRule::UNITS[$o['unit']])->implode(' / ')?:'待填写' }}
@elseif($rule->pattern==='weekday')每 {{ $rule->interval_value }} 周 · 星期{{ ['','一','二','三','四','五','六','日'][$rule->weekday]??'?' }}
@else 每 {{ $rule->interval_value }} {{ \App\Health\Models\FollowupRule::UNITS[$rule->interval_unit]??'' }}@endif
@if($rule->max_occurrences)<div class="muted">最多 {{ $rule->max_occurrences }} 次</div>@endif
</td><td>{{ \App\Health\Models\FollowupRule::TARGETS[$rule->target] }}</td><td><span class="badge {{ $rule->enabled&&!$rule->pending_rebuild?'green':'orange' }}">{{ $rule->pending_rebuild?'待重算':($rule->enabled?'已启用':'未启用') }}</span><div class="muted">{{ $rule->pending_count }} 条未处理</div></td><td><a class="link" href="{{ route('health.rules.edit',$rule) }}">编辑</a>　<a class="link" href="{{ route('health.rules.preview',$rule) }}">预览 / 重算</a></td></tr>
@empty<tr><td colspan="6" class="empty">暂无规则，请导入初始模板或新建规则。</td></tr>@endforelse
</tbody></table></div>{{ $rules->links('rui-health.partials.pagination') }}</section>
@endsection
