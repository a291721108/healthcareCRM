@extends('rui-health.layouts.app')
@section('title','追加疗程')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.projects.show',[$customer,$project]) }}">← 返回项目详情</a></div>
<div class="pagehead"><div><h1>追加第 {{ $project->planned_count+1 }} 次疗程</h1><p>{{ $customer->name }} · {{ $project->project_name }}</p></div></div>
<section class="panel form-limit"><div class="phead"><h2>人工确认追加安排</h2></div>
    <form method="post" action="{{ route('health.projects.append.store',[$customer,$project]) }}">
    @csrf
    <div class="body formgrid">
        @if($suggestion)<div class="field full"><div class="alert">按已登记间隔推算的参考日期：{{ $suggestion }}。请核对后人工填写，不自动增加疗程。</div></div>@endif
        <div class="field"><label>预约日期（未确定可留空）</label><input type="date" name="planned_on" value="{{ old('planned_on') }}"></div>
        <div class="field"><label>预约时间</label><input type="time" name="planned_time" value="{{ old('planned_time') }}"></div>
        <div class="field full"><label>追加原因 *</label><textarea name="reason" maxlength="500" required rows="3">{{ old('reason') }}</textarea></div>
        <div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required @checked(old('confirm'))> 已由工作人员核对方案，确认增加一次</label></div>
    </div>
    <div class="submitbar"><a class="btn" href="{{ route('health.projects.show',[$customer,$project]) }}">取消</a><button class="btn primary">追加疗程</button></div>
    </form>
</section>
@endsection
