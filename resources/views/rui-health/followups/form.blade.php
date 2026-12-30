@extends('rui-health.layouts.app')
@section('title',$task->exists?'调整随访':'新增人工随访')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.followups.customer',$customer) }}">← 返回客户随访</a></div>
<div class="pagehead"><div><h1>{{ $task->exists?'调整随访':'新增人工随访' }}</h1><p>{{ $customer->name }}</p></div></div>
<section class="panel form-limit"><div class="phead"><h2>沟通任务</h2></div>
<form method="post" action="{{ $task->exists?route('health.followups.update',[$customer,$task]):route('health.followups.store',$customer) }}">@csrf @if($task->exists) @method('PUT') @endif
<div class="body formgrid"><div class="field full"><label>沟通事项 *</label><input name="title" required maxlength="150" value="{{ old('title',$task->title) }}"></div>
@if(!$task->exists)<div class="field"><label>关联项目（可选）</label><select name="customer_project_id"><option value="">客户整体沟通</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected((string)old('customer_project_id')===(string)$p->id)>{{ $p->project_name }} · {{ $p->confirmed_on->toDateString() }}</option>@endforeach</select></div>@endif
<div class="field"><label>沟通到期日期 *</label><input type="date" name="due_on" required value="{{ old('due_on',$task->due_on?->toDateString()) }}"></div>
<div class="field"><label>负责人</label><select name="staff_id"><option value="">未分配</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((string)old('staff_id',$task->staff_id)===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label>提醒对象</label><select name="target">@foreach(\App\Health\Models\FollowupRule::TARGETS as $key=>$label)<option value="{{ $key }}" @selected(old('target',$task->target)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>提醒时段（可选）</label><input type="time" name="send_time" value="{{ old('send_time',$task->send_time?substr($task->send_time,0,5):null) }}"></div>
<div class="field full"><label>备注</label><textarea name="note" rows="3" maxlength="3000">{{ old('note',$task->note) }}</textarea></div><div class="field full"><label>新增 / 修改原因 *</label><input name="reason" maxlength="500" required value="{{ old('reason') }}"></div>
</div><div class="submitbar"><a class="btn" href="{{ route('health.followups.customer',$customer) }}">取消</a><button class="btn primary">保存待办</button></div></form></section>
@endsection
