@extends('rui-health.layouts.app')
@php($title=['reschedule'=>'调整疗程日期','complete'=>'人工确认实际完成','correct'=>'更正实际完成记录','cancel'=>'取消单次疗程'][$action])
@section('title',$title)
@section('content')
<div class="breadcrumb"><a href="{{ route('health.projects.show',[$customer,$project]) }}">← 返回项目详情</a></div>
<div class="pagehead"><div><h1>{{ $title }}</h1><p>{{ $customer->name }} · {{ $project->project_name }} · 第 {{ $plan->sequence }} 次</p></div></div>
<section class="panel form-limit">
    <div class="phead"><h2>当前预约：{{ $plan->planned_on?->toDateString()??'待预约' }} {{ $plan->planned_time?substr($plan->planned_time,0,5):'' }}</h2></div>
    <form method="post" action="{{ route('health.projects.plans.action.update',[$customer,$project,$plan,$action]) }}">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $plan->revision_count }}">
        <input type="hidden" name="shift_following" value="0">
        <div class="body formgrid">
        @if($action==='reschedule')
            <div class="field"><label>新预约日期 *</label><input name="planned_on" type="date" required value="{{ old('planned_on',$plan->planned_on?->toDateString()) }}"></div>
            <div class="field"><label>新预约时间（可选）</label><input name="planned_time" type="time" value="{{ old('planned_time',$plan->planned_time?substr($plan->planned_time,0,5):null) }}"></div>
            <div class="field full"><label class="checkrow"><input name="shift_following" type="checkbox" value="1" @checked(old('shift_following',true))> 同项目后续未完成且有日期的疗程一起顺延或提前（保留原有日期间隔）</label><p class="help">原日期待定时，固定间隔方式从新日期重新推算，逐次指定方式不猜测后续间隔。其他项目保持不变。</p></div>
        @elseif(in_array($action,['complete','correct']))
            <div class="field"><label>实际服务完成日期 *</label><input type="date" name="actual_on" required max="{{ today()->toDateString() }}" value="{{ old('actual_on',$plan->actual_on?->toDateString()??today()->toDateString()) }}"></div>
            <div class="field"><label>实际完成时间</label><input type="time" name="actual_time" value="{{ old('actual_time',$plan->actual_time?substr($plan->actual_time,0,5):null) }}"></div>
            <div class="field full"><label>完成备注（选填）</label><textarea name="completion_note" rows="3" maxlength="2000">{{ old('completion_note',$plan->completion_note) }}</textarea></div>
            @if($project->maySchedule() && $following->isNotEmpty())
            <div class="field full"><label class="checkrow"><input type="checkbox" name="shift_following" value="1" @checked(old('shift_following',$action==='complete'))> 根据本次实际完成日期更新同项目后续未完成疗程</label>
                <p class="help">{{ $project->schedule_mode==='fixed'?'固定排期按所填间隔天数重新推算后续次数。':'逐次指定排期按实际日期与原预约日期的差值平移后续已有日期；原预约日期待定时不推算。' }} 已完成或取消的疗程不改变。</p>
            </div>
            @endif
            <div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required @checked(old('confirm'))> {{ $action==='complete'?'已人工核实实际服务确已完成（非仅预约或出库）':'已核对实际服务历史更正内容' }}</label></div>
        @else
            <div class="field full"><p class="stopalert">取消该次预约，不计为已完成，不改变其他项目。原预约历史保留。</p><label class="checkrow"><input name="confirm" type="checkbox" value="1" required @checked(old('confirm'))> 确认取消本次疗程</label></div>
        @endif
        @if($action!=='complete')
        <div class="field full"><label>{{ $action==='reschedule'?'改期':($action==='cancel'?'取消':'更正') }}原因 *</label><textarea name="reason" required maxlength="500" rows="3">{{ old('reason') }}</textarea></div>
        @endif
        @if($following->isNotEmpty() && in_array($action,['reschedule','complete','correct']))
        <div class="field full"><label>现有后续未完成预约（仅本项目）</label><div class="schedule-preview">@foreach($following as $row)<div>第 {{ $row->sequence }} 次　{{ $row->planned_on?->toDateString()??'待定' }} {{ $row->planned_time?substr($row->planned_time,0,5):'' }}</div>@endforeach</div></div>
        @endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.projects.show',[$customer,$project]) }}">返回</a><button class="btn {{ $action==='cancel'?'danger':'primary' }}">确认{{ $action==='reschedule'?'改期':($action==='cancel'?'取消':($action==='complete'?'已完成':'更正')) }}</button></div>
    </form>
</section>
@endsection
