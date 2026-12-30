@extends('rui-health.layouts.app')
@section('title','沟通随访')
@section('content')
@if($customer)<div class="breadcrumb"><a href="{{ route('health.customers.show',$customer) }}">← 返回客户详情</a></div>@endif
<div class="pagehead"><div><h1>{{ $customer?$customer->name.' · 沟通随访':'沟通随访' }}</h1><p>业务待办与实际沟通、短信状态独立。</p></div><div class="hstack">
<a class="btn" href="{{ route('health.rules.index') }}">随访规则</a><a class="btn" href="{{ $customer?route('health.sms.index',['customer_id'=>$customer->id]):route('health.sms.index') }}">短信提醒</a>
@if($customer&&$customer->isActive()&&!$customer->followup_hold)<a class="btn primary" href="{{ route('health.followups.create',$customer) }}">＋ 人工追加</a>
@elseif(!$customer)<form method="post" action="{{ route('health.followups.sync') }}">@csrf<button class="btn primary">同步规则待办</button></form>@endif
</div></div>
@if($customer&&(!$customer->isActive()||$customer->followup_hold))
<div class="stopalert">客户随访已冻结，历史保留。@if($customer->isActive())<form method="post" action="{{ route('health.followups.resume',$customer) }}" class="hstack">@csrf<input name="reason" required maxlength="500" placeholder="人工恢复原因"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 确认恢复随访</label><button class="btn">恢复并同步未来待办</button></form>@endif</div>
@endif
<div class="grid4">@foreach(['today'=>'今日待沟通','future'=>'未来随访','overdue'=>'逾期待处理'] as $key=>$label)<a class="metric plan-metric {{ $scope===$key?'selected':'' }}" href="{{ $customer?route('health.followups.customer',['customer'=>$customer,'scope'=>$key]):route('health.followups.index',['scope'=>$key]) }}"><div class="metric-head">{{ $label }}</div><div class="value">{{ $counts[$key] }}</div></a>@endforeach</div>
<section class="panel"><form class="filters" method="get" action="{{ $customer?route('health.followups.customer',$customer):route('health.followups.index') }}"><input name="q" class="grow" placeholder="客户 / 项目 / 待办名称" value="{{ $filter['q']??'' }}"><select name="scope">@foreach(['today'=>'今日','future'=>'未来','overdue'=>'逾期','pending'=>'全部有效待办','completed'=>'已完成','canceled'=>'已取消','all'=>'全部历史'] as $key=>$label)<option value="{{ $key }}" @selected($scope===$key)>{{ $label }}</option>@endforeach</select>@if(!$customer)<select name="center_id"><option value="">全部中心</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)($filter['center_id']??'')===(string)$center->id)>{{ $center->name }}</option>@endforeach</select>@endif<button class="btn primary">查询</button></form>
<div class="tablewrap"><table class="table"><thead><tr>@if(!$customer)<th>客户 / 中心</th>@endif<th>沟通事项</th><th>到期日期</th><th>负责人</th><th>提醒对象</th><th>业务状态</th><th>操作</th></tr></thead><tbody>
@forelse($tasks as $task)<tr>@if(!$customer)<td><a class="name" href="{{ route('health.customers.show',$task->customer) }}">{{ $task->customer->name }}</a><div class="muted">{{ $task->customer->center?->name??'未分配' }}</div></td>@endif<td><strong>{{ $task->title }}</strong><div class="muted">{{ $task->project?->project_name??($task->rule_id?'规则待办':'人工待办') }}</div></td><td>{{ $task->due_on->toDateString() }}</td><td>{{ $task->staff?->name??'未分配' }}</td><td>{{ \App\Health\Models\FollowupRule::TARGETS[$task->target] }}</td><td><span class="badge {{ $task->status==='completed'?'green':'orange' }}">{{ $task->label() }}</span></td><td><a class="link" href="{{ route('health.followups.show',[$task->customer,$task]) }}">沟通 / 详情</a></td></tr>
@empty<tr><td colspan="{{ $customer?6:7 }}" class="empty">暂无符合条件的随访事项。可查看未来随访或同步规则待办。</td></tr>@endforelse
</tbody></table></div>{{ $tasks->links('rui-health.partials.pagination') }}</section>
@endsection
