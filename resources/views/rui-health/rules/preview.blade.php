@extends('rui-health.layouts.app')
@section('title','规则重算预览')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.rules.index') }}">← 返回规则列表</a></div>
<div class="pagehead"><div><h1>重算预览</h1><p>{{ $rule->name }} · 版本 {{ $rule->revision }} · {{ $rule->enabled?'启用':'停用' }}</p></div><a class="btn" href="{{ route('health.rules.edit',$rule) }}">继续编辑</a></div>
<div class="grid4">@foreach(['create'=>'预计新增','update'=>'预计更新','cancel'=>'预计取消'] as $k=>$label)<div class="metric"><div class="metric-head">{{ $label }}</div><div class="value">{{ $preview['counts'][$k] }}</div></div>@endforeach</div>
<div class="alert">预览不写入待办。重算时重新检查客户及项目状态，保留已完成和历史记录；已手动改期的仍适用任务保留人工日期，不补生成过去的待办。</div>
<section class="panel"><div class="phead"><h2>影响示例（最多25条）</h2></div><div class="tablewrap"><table class="table"><thead><tr><th>客户</th><th>操作</th><th>原日期</th><th>新日期</th><th>原因</th></tr></thead><tbody>
@forelse($preview['sample'] as $row)<tr><td>{{ $row['customer'] }}</td><td>{{ ['create'=>'新增','update'=>'更新','cancel'=>'取消'][$row['type']] }}</td><td>{{ $row['from']??'—' }}</td><td>{{ $row['to']??'—' }}</td><td>{{ $row['reason']??'规则匹配' }}</td></tr>@empty<tr><td class="empty" colspan="5">当前没有需要调整的待办。</td></tr>@endforelse
</tbody></table></div><div class="body"><form class="hstack" method="post" action="{{ route('health.rules.rebuild',$rule) }}">@csrf<input type="hidden" name="revision" value="{{ $rule->revision }}"><label class="checkrow"><input type="checkbox" name="confirm" required value="1"> 人工确认执行重算</label><button class="btn primary">确认重算</button></form></div></section>
@endsection
