@extends('rui-health.layouts.app')
@section('title','随访任务详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.followups.customer',$customer) }}">← {{ $customer->name }} · 随访</a></div>
<div class="pagehead"><div><h1>{{ $task->title }}</h1><p>{{ $customer->name }} · 到期 {{ $task->due_on->toDateString() }} · {{ $task->label() }} · 负责人 {{ $task->staff?->name??'未分配' }}</p></div>@if($active)<a class="btn primary" href="{{ route('health.followups.edit',[$customer,$task]) }}">改期 / 调整负责人</a>@endif</div>
<section class="panel"><div class="phead"><h2>任务信息</h2></div><div class="body details-grid">
@foreach(['项目'=>$task->project?->project_name,'来源规则'=>$task->rule?->name??'人工任务','起算日期'=>$task->anchor_on?->toDateString(),'提醒对象'=>\App\Health\Models\FollowupRule::TARGETS[$task->target],'预设时段'=>$task->send_time,'备注'=>$task->note,'取消原因'=>$task->cancel_reason] as $label=>$value)<div class="kv"><span class="muted">{{ $label }}</span><div class="v">{{ $value??'—' }}</div></div>@endforeach
@if($task->project)<div class="kv"><a class="link" href="{{ route('health.projects.show',[$customer,$task->project]) }}">项目详情</a></div>@endif
</div></section>
@if($active)
<section class="panel"><div class="phead"><div><h2>录入本次沟通</h2><p>患者感受、身体反应及负责人员反馈均人工录入。</p></div></div>
<form method="post" action="{{ route('health.followups.log',[$customer,$task]) }}">@csrf<input type="hidden" name="request_key" value="{{ old('request_key',$requestKey) }}"><input type="hidden" name="completed" value="0">
<div class="body formgrid">
<div class="field"><label>沟通日期 *</label><input type="date" name="communicated_on" max="{{ today()->toDateString() }}" required value="{{ old('communicated_on',today()->toDateString()) }}"></div>
<div class="field"><label>沟通时间</label><input type="time" name="communicated_time" value="{{ old('communicated_time') }}"></div>
<div class="field"><label>实际沟通工作人员</label><select name="staff_id"><option value="">未记录</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((string)old('staff_id',$task->staff_id)===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label>沟通方式 *</label><select name="method">@foreach(\App\Health\Models\FollowupRecord::METHODS as $key=>$label)<option value="{{ $key }}" @selected(old('method')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field full"><label>回输感受 / 客户反馈</label><textarea name="feelings" rows="3" maxlength="5000">{{ old('feelings') }}</textarea></div>
<div class="field full"><label>身体反应</label><textarea name="body_response" rows="3" maxlength="5000">{{ old('body_response') }}</textarea></div>
<div class="field full"><label>沟通结果 *</label><textarea name="outcome" required rows="3" maxlength="5000">{{ old('outcome') }}</textarea></div><div class="field full"><label>备注</label><textarea name="note" rows="2" maxlength="3000">{{ old('note') }}</textarea></div>
<div class="field"><label>人工指定下一次日期（完成本次后选填）</label><input type="date" name="next_on" min="{{ today()->toDateString() }}" value="{{ old('next_on') }}"></div><div class="field full"><label class="checkrow"><input type="checkbox" name="completed" value="1" @checked(old('completed'))> 工作人员确认本次沟通已完成（未勾选只追加沟通记录）</label></div>
</div><div class="submitbar"><button class="btn primary">保存沟通记录</button></div></form></section>
@endif
<section class="panel"><div class="phead"><h2>历次沟通记录</h2></div><div class="body">
@forelse($task->records->sortByDesc('id') as $record)<div class="plan-event"><strong>{{ $record->communicated_on->toDateString() }} {{ $record->communicated_time?substr($record->communicated_time,0,5):'' }} · {{ \App\Health\Models\FollowupRecord::METHODS[$record->method] }} · {{ $record->staff?->name??'未记录' }}</strong> <span class="badge {{ $record->completed?'green':'orange' }}">{{ $record->completed?'已完成':'仅记录' }}</span><div class="details-grid">@foreach(['回输感受'=>$record->feelings,'身体反应'=>$record->body_response,'沟通结果'=>$record->outcome,'下一次日期'=>$record->next_on?->toDateString(),'备注'=>$record->note] as $label=>$value)<div class="kv"><span class="muted">{{ $label }}</span><div class="v">{{ $value??'—' }}</div></div>@endforeach</div></div>
@empty<p class="muted">尚未录入沟通记录。</p>@endforelse</div></section>
<section class="panel"><div class="phead"><h2>任务操作历史</h2></div><div class="body">@forelse($task->events->sortByDesc('id') as $event)<div class="plan-event"><strong>{{ ['generated'=>'规则生成','manual_created'=>'人工创建','edited'=>'人工调整','recalculated'=>'规则重算','logged'=>'追加沟通','completed'=>'确认完成','canceled'=>'取消'][$event->type]??$event->type }}</strong> <span class="muted">{{ $event->created_at->format('Y-m-d H:i') }}</span><div>{{ $event->reason }}</div>@if(isset($event->changes['before']['due_on']))<div class="muted">原日期：{{ $event->changes['before']['due_on'] }} → 新日期：{{ $event->changes['after']['due_on']??'—' }}</div>@endif</div>@empty<p class="muted">暂无操作历史。</p>@endforelse</div></section>
@if($task->status==='pending')
<section class="panel"><div class="phead"><h2>取消本次随访</h2></div><form class="body" method="post" action="{{ route('health.followups.cancel',[$customer,$task]) }}">@csrf @method('PUT')<div class="hstack"><input name="reason" required maxlength="500" placeholder="取消原因"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 确认取消</label><button class="btn danger">取消待办</button></div></form></section>
@endif
@endsection
